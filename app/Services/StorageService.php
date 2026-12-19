<?php
namespace App\Services;

use Throwable;

/**
 * NexHire - Private Storage & Signed URL Service
 * 
 * Enforces strict isolation between Public and Private storage buckets:
 * - Public Bucket: public assets (avatars, logos, blog images, ads, thumbnails, icons)
 *   stored in public/uploads/ and accessible directly via public URL.
 * - Private Bucket: sensitive documents (candidate resumes, KYC files, reports, screenshots)
 *   stored in writable/uploads/ (outside web root) and strictly served via HMAC-SHA256
 *   signed, expiring URLs.
 */
class StorageService {

    public const DISK_PUBLIC  = 'public';
    public const DISK_PRIVATE = 'private';

    /**
     * Categories explicitly designated as public assets
     */
    protected static array $publicCategories = [
        'avatars', 'logos', 'images', 'blogs', 'ads', 'thumbnails', 'icons', 'banners', 'categories'
    ];

    /**
     * Categories strictly designated as private, sensitive assets
     */
    protected static array $privateCategories = [
        'resumes', 'documents', 'kyc', 'reports', 'proofs', 'screenshots', 'contracts', 'invoices'
    ];

    /**
     * Determine whether a category or relative path belongs to the private storage bucket
     */
    public static function isPrivate(string $pathOrCategory): bool {
        $clean = self::normalizePath($pathOrCategory);
        $firstSegment = strtolower(explode('/', $clean)[0]);

        if (in_array($firstSegment, self::$privateCategories, true)) {
            return true;
        }

        // Subcategory checks (e.g., 'reports/proofs')
        foreach (self::$privateCategories as $privCat) {
            if (str_starts_with($clean, $privCat . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine storage disk ('public' or 'private') for a given path or category
     */
    public static function getDisk(string $pathOrCategory): string {
        return self::isPrivate($pathOrCategory) ? self::DISK_PRIVATE : self::DISK_PUBLIC;
    }

    /**
     * Get root path for private bucket (outside web root)
     */
    public static function getPrivateRoot(): string {
        return defined('ROOT_PATH') ? ROOT_PATH . '/writable/uploads' : dirname(__DIR__, 2) . '/writable/uploads';
    }

    /**
     * Get root path for public bucket
     */
    public static function getPublicRoot(): string {
        return defined('UPLOAD_PATH') ? UPLOAD_PATH : (defined('ROOT_PATH') ? ROOT_PATH . '/public/uploads' : dirname(__DIR__, 2) . '/public/uploads');
    }

    /**
     * Generate an HMAC-SHA256 signed, expiring URL for a private file
     *
     * @param string $path Relative path within private storage (e.g., 'resumes/abc.pdf')
     * @param int $expiresInSeconds Expiration lifetime in seconds (default 300 = 5 minutes)
     * @param array $options Additional options: ['download' => bool, 'disposition' => 'inline'|'attachment']
     * @return string Fully qualified or relative signed URL
     */
    public static function generateSignedUrl(string $path, int $expiresInSeconds = 300, array $options = []): string {
        $cleanPath = self::normalizePath($path);
        
        // Bounded expiration lifetime: minimum 10 seconds, maximum 24 hours (86400 seconds)
        $expiresIn = max(10, min(86400, $expiresInSeconds));
        $expires = time() + $expiresIn;

        $isDownload = !empty($options['download']) ? '1' : '0';
        $signature = self::computeSignature($cleanPath, $expires, $isDownload);

        $params = [
            'path'    => $cleanPath,
            'expires' => $expires,
            'sig'     => $signature,
        ];
        if ($isDownload === '1') {
            $params['download'] = '1';
        }

        $query = http_build_query($params);

        if (function_exists('url')) {
            return url('/files/signed-download?' . $query);
        }

        return '/files/signed-download?' . $query;
    }

    /**
     * Validate a signed URL request parameters
     *
     * @param string $path
     * @param int $expires
     * @param string $signature
     * @param array $options
     * @return array ['valid' => bool, 'error' => ?string, 'status' => int, 'file_path' => ?string, 'filename' => ?string, 'mime' => ?string, 'clean_path' => ?string]
     */
    public static function validateSignature(string $path, int $expires, string $signature, array $options = []): array {
        // 1. Anti-traversal & sanity checks
        if (empty($path) || empty($signature) || $expires <= 0) {
            return [
                'valid'  => false,
                'error'  => 'Missing required signed URL parameters (path, expires, sig).',
                'status' => 400
            ];
        }

        // Detect directory traversal and null byte injections
        if (str_contains($path, "\0") || str_contains($path, '..') || str_contains($path, '\\') || str_starts_with($path, '/') || str_starts_with($path, '~')) {
            return [
                'valid'  => false,
                'error'  => 'Directory traversal or malformed path sequence detected.',
                'status' => 403
            ];
        }

        // Reject stream wrappers or protocol schemes
        if (preg_match('/^[a-zA-Z0-9+\.\-]+:\/\//', $path)) {
            return [
                'valid'  => false,
                'error'  => 'Remote stream wrapper paths are prohibited.',
                'status' => 403
            ];
        }

        $cleanPath = self::normalizePath($path);

        // 2. Expiration check
        if (time() > $expires) {
            return [
                'valid'  => false,
                'error'  => 'The signed file link has expired. Please request a new signed link.',
                'status' => 410 // 410 Gone / Expired
            ];
        }

        // 3. Cryptographic Signature Verification (HMAC-SHA256 with timing-attack prevention)
        $isDownload = !empty($options['download']) ? '1' : '0';
        $expectedSig = self::computeSignature($cleanPath, $expires, $isDownload);

        if (!hash_equals($expectedSig, $signature)) {
            return [
                'valid'  => false,
                'error'  => 'Invalid or tampered URL signature.',
                'status' => 403
            ];
        }

        // 4. Resolve file path in private storage with fallback
        $realFile = self::resolveFilePath($cleanPath);
        if (!$realFile || !is_file($realFile)) {
            return [
                'valid'  => false,
                'error'  => 'The requested private file does not exist on the server.',
                'status' => 404
            ];
        }

        // 5. Determine MIME type and safe download filename
        $mime = self::determineMimeType($realFile);
        $filename = basename($realFile);

        return [
            'valid'      => true,
            'error'      => null,
            'status'     => 200,
            'file_path'  => $realFile,
            'filename'   => $filename,
            'mime'       => $mime,
            'clean_path' => $cleanPath
        ];
    }

    /**
     * Serve a validated private file with security headers and chunked streaming
     *
     * @param string $filePath Absolute file path on disk
     * @param array $options ['download' => bool, 'filename' => string, 'mime' => string]
     */
    public static function serve(string $filePath, array $options = []): void {
        if (!is_file($filePath) || !is_readable($filePath)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'File not found or unreadable.';
            if (!defined('TESTING') || !TESTING) {
                exit;
            }
            return;
        }

        $filename = $options['filename'] ?? basename($filePath);
        $safeFilename = preg_replace('/[^\w.\-]/', '_', $filename);
        $mime = $options['mime'] ?? self::determineMimeType($filePath);
        $fileSize = filesize($filePath);

        $isDownload = !empty($options['download']);
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        // Inline preview is safe for PDF and images; attachment for other formats or when requested
        if ($isDownload || !in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'webp'], true)) {
            $disposition = 'attachment';
        } else {
            $disposition = 'inline';
        }

        // Clean any buffered output
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        // Security headers for private file streaming
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . $disposition . '; filename="' . addcslashes($safeFilename, '"\\') . '"');
        header('Content-Length: ' . (string)$fileSize);
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: default-src \'none\'; sandbox');
        header('X-Frame-Options: SAMEORIGIN');
        header('Cache-Control: private, no-cache, no-store, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');

        // Stream file safely in 8KB chunks
        $handle = is_readable($filePath) ? nhStreamCall(static fn () => fopen($filePath, 'rb'), $_) : false;
        if ($handle === false) {
            readfile($filePath);
        } else {
            while (!feof($handle) && !connection_aborted()) {
                echo fread($handle, 8192);
                flush();
            }
            fclose($handle);
        }

        if (!defined('TESTING') || !TESTING) {
            exit;
        }
    }

    /**
     * Compute HMAC-SHA256 signature for payload
     */
    public static function computeSignature(string $cleanPath, int $expires, string $isDownload = '0'): string {
        $secret = self::getSigningSecret();
        $payload = "path={$cleanPath}&expires={$expires}&download={$isDownload}";
        return hash_hmac('sha256', $payload, $secret);
    }

    /**
     * Retrieve application signing secret with fallback
     */
    protected static function getSigningSecret(): string {
        if (defined('APP_KEY') && !empty(APP_KEY)) {
            return APP_KEY;
        }
        if (function_exists('env')) {
            $key = env('APP_KEY');
            if (!empty($key)) {
                return (string)$key;
            }
            $jwtSecret = env('JWT_SECRET');
            if (!empty($jwtSecret)) {
                return (string)$jwtSecret;
            }
        }
        return 'nexhire_secure_storage_signing_secret_fallback_key_2026';
    }

    /**
     * Normalize a relative storage path safely
     */
    public static function normalizePath(string $path): string {
        $clean = trim($path);
        $clean = str_replace(['\\', "\0"], ['/', ''], $clean);
        $clean = preg_replace('#/+#', '/', $clean);
        $clean = trim($clean, '/');
        // Strip any attempts at '..'
        $clean = str_replace(['../', '..'], '', $clean);
        return trim($clean, '/');
    }

    /**
     * Safely resolve real file path in private storage with boundary confinement
     */
    public static function resolveFilePath(string $cleanPath): ?string {
        $clean = self::normalizePath($cleanPath);
        if (empty($clean)) {
            return null;
        }

        $candidates = [
            self::getPrivateRoot() . '/' . $clean,
            self::getPublicRoot() . '/' . $clean,
        ];

        // Also check if path lacks 'resumes/' or 'documents/' folder
        if (!str_contains($clean, '/')) {
            $candidates[] = self::getPrivateRoot() . '/resumes/' . $clean;
            $candidates[] = self::getPrivateRoot() . '/documents/' . $clean;
            $candidates[] = self::getPublicRoot() . '/resumes/' . $clean;
            $candidates[] = self::getPublicRoot() . '/documents/' . $clean;
        }

        $privateBase = realpath(self::getPrivateRoot());
        $publicBase = realpath(self::getPublicRoot());

        foreach ($candidates as $cand) {
            if (file_exists($cand) && is_file($cand)) {
                $realCand = realpath($cand);
                if (!$realCand) {
                    continue;
                }

                // Verify file is strictly confined inside private root or public root
                $inPrivate = $privateBase && (str_starts_with($realCand, $privateBase . DIRECTORY_SEPARATOR) || $realCand === $privateBase);
                $inPublic = $publicBase && (str_starts_with($realCand, $publicBase . DIRECTORY_SEPARATOR) || $realCand === $publicBase);

                if ($inPrivate || $inPublic) {
                    return $realCand;
                }
            }
        }

        return null;
    }

    /**
     * Determine accurate MIME type
     */
    protected static function determineMimeType(string $filePath): string {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $map = [
            'pdf'  => 'application/pdf',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'txt'  => 'text/plain',
        ];

        if (isset($map[$ext])) {
            return $map[$ext];
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $filePath);
            finfo_close($finfo);
            if ($mime && $mime !== 'application/x-empty') {
                return $mime;
            }
        }

        return 'application/octet-stream';
    }
}

// Global class alias for backward compatibility
if (!class_exists('StorageService', false)) {
    class_alias(StorageService::class, 'StorageService');
}
