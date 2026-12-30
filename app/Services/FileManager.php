<?php
/**
 * NexHire - Secure File Upload & Management Service
 * Upload validation defense against insecure file uploads, remote code execution (RCE),
 * polyglot exploits, double-extension bypasses, MIME-spoofing, and path traversal.
 */

class FileManager {

    /**
     * Dangerous extensions that must NEVER be allowed under any circumstance,
     * including in any segment of a filename (e.g., shell.php.png).
     */
    private static array $dangerousExtensions = [
        'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'pgif',
        'exe', 'com', 'bat', 'cmd', 'sh', 'bash', 'zsh', 'csh', 'bin', 'msi', 'vbs', 'vbe', 'wsf', 'wsh', 'ps1', 'psm1',
        'py', 'pyc', 'pyo', 'pl', 'cgi', 'fcgi', 'rb', 'jar', 'jsp', 'jspx', 'jsw', 'jsv', 'war', 'ear',
        'asp', 'aspx', 'cer', 'asa', 'asax', 'asx', 'axd', 'cfm', 'cfml',
        'htm', 'html', 'shtm', 'shtml', 'xhtml', 'svg', 'svgz', 'xml', 'js', 'json',
        'htaccess', 'htpasswd', 'ini', 'env', 'config', 'conf', 'inc', 'sql', 'bak', 'dll', 'so', 'dylib'
    ];

    /**
     * Categories strictly reserved for private, non-web-accessible storage (outside webroot)
     */
    private static array $privateCategories = [
        'resumes', 'documents', 'kyc', 'reports', 'proofs', 'screenshots', 'invoices', 'contracts'
    ];

    /**
     * Categories permitted for public static assets (outside application code)
     */
    private static array $publicCategories = [
        'avatars', 'logos', 'covers', 'blogs', 'communities', 'ads', 'images', 'settings', 'temp', 'test_opt'
    ];

    /**
     * Category-specific strict extension allowlists.
     */
    private static array $categoryAllowedExtensions = [
        'resumes'     => ['pdf', 'doc', 'docx'],
        'documents'   => ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'],
        'kyc'         => ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'],
        'reports'     => ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'],
        'proofs'      => ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'],
        'screenshots' => ['jpg', 'jpeg', 'png', 'webp'],
        'invoices'    => ['pdf', 'doc', 'docx'],
        'contracts'   => ['pdf', 'doc', 'docx'],
        'avatars'     => ['jpg', 'jpeg', 'png', 'webp'],
        'logos'       => ['jpg', 'jpeg', 'png', 'webp'],
        'covers'      => ['jpg', 'jpeg', 'png', 'webp'],
        'blogs'       => ['jpg', 'jpeg', 'png', 'webp'],
        'communities' => ['jpg', 'jpeg', 'png', 'webp'],
        'ads'         => ['jpg', 'jpeg', 'png', 'webp'],
        'images'      => ['jpg', 'jpeg', 'png', 'webp', 'ico'],
        'settings'    => ['jpg', 'jpeg', 'png', 'webp', 'ico'],
        'temp'        => ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp', 'txt', 'csv'],
        'test_opt'    => ['jpg', 'jpeg', 'png', 'webp'],
    ];

    /**
     * MIME-to-extension whitelist mapping.
     */
    private static array $mimeToExtensions = [
        'image/jpeg'      => ['jpg', 'jpeg'],
        'image/jpg'       => ['jpg', 'jpeg'],
        'image/png'       => ['png'],
        'image/webp'      => ['webp'],
        'image/x-icon'    => ['ico'],
        'image/vnd.microsoft.icon' => ['ico'],
        'application/pdf' => ['pdf'],
        'application/msword' => ['doc'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'text/plain'      => ['txt', 'csv'],
        'text/csv'        => ['csv'],
    ];

    /**
     * Upload a file securely with multi-layer validation
     *
     * @param array  $file         $_FILES item
     * @param string $destination  Target relative subfolder
     * @param array  $allowedTypes Whitelist of permitted MIME types
     * @param int    $maxSize      Maximum permitted file size in bytes
     * @return array ['success' => bool, 'path' => string, 'error' => string, 'original_name' => string]
     */
    public static function upload(array $file, string $destination, array $allowedTypes, int $maxSize): array {
        $result = ['success' => false, 'path' => '', 'error' => '', 'original_name' => ''];

        // 1. Validate basic upload structure and status
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            $result['error'] = self::resolveUploadErrorMessage($file['error'] ?? UPLOAD_ERR_NO_FILE);
            return $result;
        }

        if (empty($file['tmp_name']) || !file_exists($file['tmp_name'])) {
            $result['error'] = 'Invalid upload payload or missing temporary file.';
            return $result;
        }

        $tmpName = realpath($file['tmp_name']) ?: $file['tmp_name'];
        if (PHP_SAPI !== 'cli' && !is_uploaded_file($tmpName)) {
            $result['error'] = 'Upload validation failed: unauthorized file source.';
            return $result;
        }

        // 2. Strict Server-Side Size Validation (Never trust client-reported size)
        $diskSize = is_file($tmpName) ? (int)filesize($tmpName) : 0;
        $claimedSize = (int)($file['size'] ?? 0);
        $fileSize = max($diskSize, $claimedSize);

        if ($diskSize <= 0 || $fileSize <= 0) {
            $result['error'] = 'Uploaded file is empty (0 bytes).';
            return $result;
        }

        $globalCeiling = defined('MAX_FILE_UPLOAD_CEILING') ? MAX_FILE_UPLOAD_CEILING : (10 * 1024 * 1024);
        $iniCeiling = (function_exists('getServerPhpUploadInfo') && function_exists('getDB'))
            ? (int) (getServerPhpUploadInfo()['effective_max_bytes'] ?? $globalCeiling)
            : $globalCeiling;
        $effectiveMaxSize = min($maxSize, $globalCeiling, $iniCeiling > 0 ? $iniCeiling : $globalCeiling);

        if ($fileSize > $effectiveMaxSize) {
            $maxMbLabel = round($effectiveMaxSize / (1024 * 1024), 2);
            $result['error'] = "File size exceeds limit (max {$maxMbLabel} MB).";
            return $result;
        }

        // 3. Clean and sanitize original filename
        $rawOriginalName = (string)($file['name'] ?? 'upload');
        $cleanOriginalName = self::sanitizeFilename($rawOriginalName);
        $result['original_name'] = $cleanOriginalName;

        // 4. Extract and strictly validate file extension
        $ext = strtolower(pathinfo($cleanOriginalName, PATHINFO_EXTENSION));
        if (empty($ext)) {
            $result['error'] = 'File missing valid extension.';
            return $result;
        }

        // Check for double extension attacks (e.g. shell.php.png or exploit.phar.pdf)
        if (self::hasDoubleExtensionAnomaly($cleanOriginalName)) {
            $result['error'] = 'Disguised executable or unsafe file extension detected.';
            return $result;
        }

        if (in_array($ext, self::$dangerousExtensions, true)) {
            $result['error'] = 'Executable or unsafe file extensions are strictly prohibited.';
            return $result;
        }

        // 5. Inspect true MIME type via finfo magic bytes
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $tmpName);
        finfo_close($finfo);

        if (empty($mimeType) || !in_array($mimeType, $allowedTypes, true)) {
            $result['error'] = 'File type not allowed or invalid MIME signature.';
            return $result;
        }

        // 6. Verify destination and strictly prevent code directory storage
        $destTrimmed = preg_replace('/(\.\.[\/\\\\])+/', '', trim($destination, '/\\'));
        $destTrimmed = str_replace(['../', '..\\'], '', $destTrimmed);
        $destSegments = explode('/', str_replace('\\', '/', $destTrimmed));
        $categoryKey = strtolower($destSegments[0]);

        // Uploads must NEVER be stored in application code or system directories
        $forbiddenCodeDirs = ['app', 'vendor', 'database', 'core', 'config', 'tests', 'hostinger_live', 'routes', 'bin', 'scripts'];
        if (in_array($categoryKey, $forbiddenCodeDirs, true) || str_contains($destTrimmed, 'app/') || str_contains($destTrimmed, 'vendor/')) {
            $result['error'] = 'Unauthorized upload destination: uploads cannot be placed inside application code directories.';
            return $result;
        }

        $allAllowedCategories = array_merge(self::$privateCategories, self::$publicCategories);
        if (!in_array($categoryKey, $allAllowedCategories, true)) {
            $result['error'] = 'Invalid upload destination category: unauthorized folder target.';
            return $result;
        }

        $allowedExtensions = self::resolveAllowedExtensions($categoryKey, $mimeType, $allowedTypes);
        if (!in_array($ext, $allowedExtensions, true)) {
            $result['error'] = 'File extension does not match authorized types for this category.';
            return $result;
        }

        // 7. Verify deep magic byte headers
        if (!self::verifyMagicBytes($tmpName, $mimeType, $ext)) {
            $result['error'] = 'File content header does not match declared format signature.';
            return $result;
        }

        // 8. Content inspection: scan for embedded PHP/script execution tags
        if (self::containsScriptExecutionTags($tmpName)) {
            $result['error'] = 'Malicious code signature detected inside uploaded file content.';
            return $result;
        }

        // 9. Determine secure storage directory outside application code
        // Sensitive files (resumes, documents, kyc, reports, proofs, screenshots, invoices, contracts)
        // are stored in writable/uploads (outside web root, protected by Require all denied)
        if (in_array($categoryKey, self::$privateCategories, true)) {
            $baseUploadDir = ROOT_PATH . '/writable/uploads';
        } else {
            $baseUploadDir = UPLOAD_PATH;
        }

        $uploadDir = $baseUploadDir . '/' . $destTrimmed;

        // Final anti-code storage assertion: ensure uploadDir does NOT resolve into any code root
        $resolvedUploadDir = realpath(dirname($uploadDir)) ?: dirname($uploadDir);
        $blockedCodeRoots = [
            realpath(APP_PATH) ?: (ROOT_PATH . '/app'),
            realpath(ROOT_PATH . '/vendor') ?: (ROOT_PATH . '/vendor'),
            realpath(ROOT_PATH . '/database') ?: (ROOT_PATH . '/database'),
            realpath(ROOT_PATH . '/config') ?: (ROOT_PATH . '/config'),
            realpath(ROOT_PATH . '/tests') ?: (ROOT_PATH . '/tests'),
        ];
        foreach ($blockedCodeRoots as $codeRoot) {
            if (str_starts_with(str_replace('\\', '/', $resolvedUploadDir), str_replace('\\', '/', $codeRoot))) {
                $result['error'] = 'Critical Security Error: Upload destination resolves into protected application code directory.';
                return $result;
            }
        }

        nhEnsureDir($uploadDir, 0755);
        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            $result['error'] = 'Upload destination is not writable on the server.';
            return $result;
        }

        // Verify adequate free disk space (safety buffer of 25 MB + uploaded file size)
        $freeSpace = nhStreamCall(static fn (): float|false => disk_free_space($uploadDir), $_);
        $minRequired = max(25 * 1048576, $fileSize + (5 * 1048576));
        if (is_numeric($freeSpace) && (float)$freeSpace < (float)$minRequired) {
            error_log("[FileManager] Blocked upload to '{$uploadDir}': low disk space (" . round(((float)$freeSpace) / 1048576, 1) . " MB free).");
            $result['error'] = 'Server storage is currently low. Please try again later or contact support.';
            return $result;
        }

        // 10. Generate cryptographically secure unguessable filename
        $cryptoFilename = bin2hex(random_bytes(16)) . '.' . $ext;
        $filepath = $uploadDir . '/' . $cryptoFilename;

        // 11. Image Processing & Neutralization (GD)
        $isImage = str_starts_with($mimeType, 'image/');
        $optimizeEnabled = function_exists('getSetting') ? getSetting('image_optimize_enabled', '1') === '1' : true;
        $compressed = false;

        if ($isImage) {
            // Verify image integrity with getimagesize
            $imageInfo = nhStreamCall(static fn () => getimagesize($tmpName), $_);
            if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
                $result['error'] = 'Invalid, corrupted, or counterfeit image file.';
                return $result;
            }

            if ($optimizeEnabled && extension_loaded('gd') && $ext !== 'ico') {
                $image = null;
                if ($mimeType === 'image/jpeg' || $mimeType === 'image/jpg') {
                    $image = nhStreamCall(static fn () => imagecreatefromjpeg($tmpName), $_);
                } elseif ($mimeType === 'image/png') {
                    $image = nhStreamCall(static fn () => imagecreatefrompng($tmpName), $_);
                } elseif ($mimeType === 'image/webp') {
                    $image = nhStreamCall(static fn () => imagecreatefromwebp($tmpName), $_);
                }

                if ($image === false || $image === null) {
                    $result['error'] = 'Image rendering failed: file is corrupted or tampered.';
                    return $result;
                }

                $width = imagesx($image);
                $height = imagesy($image);

                $maxDim = 1920;
                if (str_contains($destTrimmed, 'avatars')) {
                    $maxDim = 600;
                } elseif (str_contains($destTrimmed, 'logos')) {
                    $maxDim = 800;
                } elseif (str_contains($destTrimmed, 'thumbnails') || str_contains($destTrimmed, 'icons')) {
                    $maxDim = 400;
                }

                $newWidth = $width;
                $newHeight = $height;

                if ($width > $maxDim || $height > $maxDim) {
                    if ($width > $height) {
                        $newWidth = $maxDim;
                        $newHeight = (int)round($height * ($maxDim / $width));
                    } else {
                        $newHeight = $maxDim;
                        $newWidth = (int)round($width * ($maxDim / $height));
                    }
                    $resized = imagecreatetruecolor($newWidth, $newHeight);
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                    imagedestroy($image);
                    $image = $resized;
                }

                $cryptoFilename = pathinfo($cryptoFilename, PATHINFO_FILENAME) . '.webp';
                $filepath = $uploadDir . '/' . $cryptoFilename;

                imagealphablending($image, false);
                imagesavealpha($image, true);

                $writeOk = nhStreamCall(static fn (): bool => imagewebp($image, $filepath, 82), $_);

                if ($writeOk && file_exists($filepath) && filesize($filepath) > 500 * 1024) {
                    nhStreamCall(static fn (): bool => imagewebp($image, $filepath, 72), $_);
                }

                imagedestroy($image);

                if ($writeOk && file_exists($filepath)) {
                    $compressed = true;
                    $relDbPath = $destTrimmed . '/' . $cryptoFilename;
                    $finalSize = is_file($filepath) ? (int)filesize($filepath) : 0;
                    $savedBytes = max(0, $fileSize - $finalSize);
                    $savedPercent = round(($savedBytes / $fileSize) * 100, 2);
                    try {
                        require_once __DIR__ . '/ImageOptimizerService.php';
                        \App\Services\ImageOptimizerService::recordOptimization(
                            $filepath,
                            $fileSize,
                            $finalSize,
                            $savedBytes,
                            $savedPercent,
                            'webp'
                        );
                    } catch (\Throwable $dbEx) {
                        error_log("FileManager: Failed to record optimized image {$relDbPath}: " . $dbEx->getMessage());
                    }
                }
            }
        }

        // 12. Move or Save File
        if ($compressed) {
            $result['success'] = true;
            $result['path'] = $destTrimmed . '/' . $cryptoFilename;
        } else {
            // If image optimization was skipped or not an image (e.g. PDF/DOCX)
            $uploaded = false;
            if (PHP_SAPI === 'cli') {
                $uploaded = nhStreamCall(static fn (): bool => copy($tmpName, $filepath), $_);
            } else {
                $uploaded = move_uploaded_file($tmpName, $filepath);
            }

            if ($uploaded && file_exists($filepath)) {
                $result['success'] = true;
                $result['path'] = $destTrimmed . '/' . $cryptoFilename;
            } else {
                $result['error'] = 'Failed to securely store uploaded file.';
                return $result;
            }
        }

        // 13. Set restrictive file permissions (read-only by server, no execution)
        nhStreamCall(static fn (): bool => chmod($filepath, 0644), $_);

        return $result;
    }

    /**
     * Delete an uploaded file safely, preventing directory traversal
     */
    public static function delete(string $path): bool {
        $clean = ltrim(str_replace(['../', '..\\'], '', $path), '/\\');
        if (empty($clean)) {
            return false;
        }

        $candidates = [
            ROOT_PATH . '/writable/uploads/' . $clean,
            UPLOAD_PATH . '/' . $clean,
        ];

        foreach ($candidates as $target) {
            if (file_exists($target) && is_file($target)) {
                $realTarget = realpath($target);
                $writableBase = realpath(ROOT_PATH . '/writable/uploads');
                $uploadBase = realpath(UPLOAD_PATH);

                $isAllowed = false;
                if ($writableBase && str_starts_with($realTarget, rtrim($writableBase, '/\\') . DIRECTORY_SEPARATOR)) {
                    $isAllowed = true;
                }
                if ($uploadBase && str_starts_with($realTarget, rtrim($uploadBase, '/\\') . DIRECTORY_SEPARATOR)) {
                    $isAllowed = true;
                }

                if ($isAllowed) {
                    return nhSafeUnlink($realTarget);
                }
            }
        }
        return false;
    }

    /**
     * Get file MIME type securely
     */
    public static function getMimeType(string $path): string {
        if (file_exists($path) && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $path);
            finfo_close($finfo);
            if ($mime) {
                return $mime;
            }
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimes = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
            'pdf'  => 'application/pdf',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'txt'  => 'text/plain',
            'csv'  => 'text/csv',
        ];
        return $mimes[$ext] ?? 'application/octet-stream';
    }

    /**
     * Verify binary magic bytes matching claimed MIME type and extension
     * Also detects and strictly rejects disguised executables (ELF, PE MZ, Java Class, Mach-O, shebangs).
     */
    public static function verifyMagicBytes(string $tmpPath, string $mimeType, string $ext): bool {
        $realPath = realpath($tmpPath) ?: $tmpPath;
        $handle = is_readable($realPath) ? nhStreamCall(static fn () => fopen($realPath, 'rb'), $_) : false;
        if (!$handle) {
            return false;
        }
        $bytes = fread($handle, 32);
        fclose($handle);

        if ($bytes === false || strlen($bytes) < 4) {
            return false;
        }

        // 1. Immediately block any disguised executable binaries or script headers
        // Linux ELF: \x7FELF
        if (str_starts_with($bytes, "\x7FELF")) {
            return false;
        }
        // Windows PE (EXE, DLL, SYS): MZ (\x4D\x5A)
        if (str_starts_with($bytes, "MZ")) {
            return false;
        }
        // Java Class bytecode: \xCA\xFE\xBA\xBE
        if (str_starts_with($bytes, "\xCA\xFE\xBA\xBE")) {
            return false;
        }
        // Mach-O binaries: \xFE\xED\xFA\xCE, \xFE\xED\xFA\xCF, \xCE\xFA\xED\xFE, \xCF\xFA\xED\xFE
        if (str_starts_with($bytes, "\xFE\xED\xFA\xCE") || str_starts_with($bytes, "\xFE\xED\xFA\xCF") ||
            str_starts_with($bytes, "\xCE\xFA\xED\xFE") || str_starts_with($bytes, "\xCF\xFA\xED\xFE")) {
            return false;
        }
        // Shebang executable scripts: #! (e.g. #!/bin/bash, #!/usr/bin/php)
        if (str_starts_with($bytes, "#!")) {
            return false;
        }

        // 2. Strict format verification
        // JPEG: \xFF\xD8\xFF
        if ($mimeType === 'image/jpeg' || $mimeType === 'image/jpg' || $ext === 'jpg' || $ext === 'jpeg') {
            return str_starts_with($bytes, "\xFF\xD8\xFF");
        }

        // PNG: \x89PNG\r\n\x1a\n
        if ($mimeType === 'image/png' || $ext === 'png') {
            return str_starts_with($bytes, "\x89PNG\r\n\x1a\n");
        }

        // WEBP: starts with 'RIFF' and bytes 8-11 are 'WEBP'
        if ($mimeType === 'image/webp' || $ext === 'webp') {
            return str_starts_with($bytes, 'RIFF') && (strlen($bytes) >= 12 && substr($bytes, 8, 4) === 'WEBP');
        }

        // PDF: %PDF-
        if ($mimeType === 'application/pdf' || $ext === 'pdf') {
            return str_starts_with($bytes, "%PDF-");
        }

        // DOCX: ZIP container PK\x03\x04
        if ($ext === 'docx' || $mimeType === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
            return str_starts_with($bytes, "PK\x03\x04");
        }

        // DOC: Microsoft Compound File Binary Format \xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1
        if ($ext === 'doc' || $mimeType === 'application/msword') {
            return str_starts_with($bytes, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1");
        }

        // ICO: \x00\x00\x01\x00
        if ($ext === 'ico' || $mimeType === 'image/x-icon' || $mimeType === 'image/vnd.microsoft.icon') {
            return str_starts_with($bytes, "\x00\x00\x01\x00");
        }

        // Plain text / CSV files
        if ($mimeType === 'text/plain' || $mimeType === 'text/csv' || $ext === 'txt' || $ext === 'csv') {
            return !str_contains($bytes, "\x00");
        }

        return false;
    }

    /**
     * Check if file content contains PHP/script execution tags or dangerous functions
     */
    public static function containsScriptExecutionTags(string $tmpPath): bool {
        $realPath = realpath($tmpPath) ?: $tmpPath;
        $size = is_file($realPath) ? filesize($realPath) : false;
        if ($size === false || $size === 0) {
            return false;
        }

        $handle = is_readable($realPath) ? nhStreamCall(static fn () => fopen($realPath, 'rb'), $_) : false;
        if (!$handle) {
            return false;
        }

        $content = '';
        if ($size <= 65536) {
            // Under 64KB: scan entire file contents
            $content = (string)fread($handle, $size);
        } else {
            // Over 64KB: scan head (32KB), middle (16KB), and tail (16KB)
            $head = (string)fread($handle, 32768);
            fseek($handle, (int)($size / 2) - 8192);
            $mid = (string)fread($handle, 16384);
            fseek($handle, max(0, $size - 16384));
            $tail = (string)fread($handle, 16384);
            $content = $head . "\n" . $mid . "\n" . $tail;
        }
        fclose($handle);

        $sample = strtolower($content);

        $signatures = [
            '<?php',
            '<?=',
            '<%',
            '<script language="php"',
            '<script language=\'php\'',
            '<script',
            '__halt_compiler()',
            'eval(',
            'base64_decode(',
            'system(',
            'passthru(',
            'shell_exec(',
            'exec(',
            'popen(',
            'proc_open(',
        ];

        foreach ($signatures as $sig) {
            if (str_contains($sample, $sig)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Detect double-extension evasion anomalies (e.g. avatar.php.png or test.phar.jpg)
     */
    public static function hasDoubleExtensionAnomaly(string $filename): bool {
        $clean = strtolower($filename);
        $parts = explode('.', $clean);
        if (count($parts) <= 2) {
            return false;
        }

        // Pop final extension
        array_pop($parts);

        // Inspect intermediate segments
        foreach ($parts as $segment) {
            if (in_array(trim($segment), self::$dangerousExtensions, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sanitize original filename removing null-bytes, path separators, and control characters
     */
    public static function sanitizeFilename(string $filename): string {
        $clean = str_replace(["\0", '%00', "\r", "\n"], '', $filename);
        $clean = basename($clean);
        $clean = preg_replace('/[^\p{L}\p{M}\p{N}\.\-\_]/u', '_', $clean);
        return substr(trim($clean, '._'), 0, 150) ?: 'upload';
    }

    /**
     * Resolve allowed extensions combining category, MIME whitelist, and Admin security policy
     */
    private static function resolveAllowedExtensions(string $category, string $mimeType, array $allowedTypes): array {
        $categoryExts = self::$categoryAllowedExtensions[$category] ?? [];
        $mimeExts = self::$mimeToExtensions[$mimeType] ?? [];
        $resolved = [];

        if (!empty($categoryExts) && !empty($mimeExts)) {
            $intersect = array_values(array_intersect($categoryExts, $mimeExts));
            if (!empty($intersect)) {
                $resolved = $intersect;
            }
        }

        if (empty($resolved) && !empty($categoryExts)) {
            $resolved = $categoryExts;
        } elseif (empty($resolved) && !empty($mimeExts)) {
            $resolved = $mimeExts;
        } elseif (empty($resolved)) {
            foreach ($allowedTypes as $m) {
                if (isset(self::$mimeToExtensions[$m])) {
                    $resolved = array_merge($resolved, self::$mimeToExtensions[$m]);
                }
            }
            $resolved = array_unique($resolved);
        }

        // Apply Admin-configured allowed_upload_extensions filter on standard user upload formats
        $policyGoverned = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'];
        if (function_exists('getAllowedUploadExtensions') && function_exists('getDB') && !empty($resolved)) {
            $adminAllowed = getAllowedUploadExtensions();
            $filtered = [];
            foreach ($resolved as $extItem) {
                if (!in_array($extItem, $policyGoverned, true) || in_array($extItem, $adminAllowed, true)) {
                    $filtered[] = $extItem;
                }
            }
            return $filtered;
        }

        return $resolved;
    }

    /**
     * Resolve human-readable upload error message
     */
    private static function resolveUploadErrorMessage(int $code): string {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE   => 'The uploaded file exceeds the upload_max_filesize directive in php.ini.',
            UPLOAD_ERR_FORM_SIZE  => 'The uploaded file exceeds the MAX_FILE_SIZE directive specified in HTML form.',
            UPLOAD_ERR_PARTIAL    => 'The uploaded file was only partially uploaded.',
            UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing a temporary folder for file uploads.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.',
            default               => 'Unknown upload error occurred.'
        };
    }

    /**
     * Clean up stale temporary files (.tmp, .part, incomplete chunk uploads) older than maxAgeSeconds.
     *
     * @return array{deleted: int, reclaimed_bytes: int, dirs_scanned: int}
     */
    public static function cleanupTempFiles(int $maxAgeSeconds = 3600): array {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $tempDirs = [
            $root . '/writable/uploads/tmp',
            $root . '/writable/uploads/chunks',
            $root . '/writable/cache/chunks',
        ];
        $cutoff = time() - max(60, $maxAgeSeconds);
        $deleted = 0;
        $reclaimed = 0;
        $dirsScanned = 0;

        foreach ($tempDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $dirsScanned++;
            foreach (scandir($dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || $entry === '.htaccess' || $entry === 'index.html') {
                    continue;
                }
                $fullPath = $dir . '/' . $entry;
                if (!is_file($fullPath)) {
                    continue;
                }
                $mtime = filemtime($fullPath) ?: time();
                if ($mtime <= $cutoff || str_ends_with($entry, '.tmp') || str_ends_with($entry, '.part')) {
                    if ($mtime <= $cutoff) {
                        $sz = (int)(filesize($fullPath) ?: 0);
                        if (nhSafeUnlink($fullPath)) {
                            $deleted++;
                            $reclaimed += $sz;
                        }
                    }
                }
            }
        }

        return [
            'deleted'         => $deleted,
            'reclaimed_bytes' => $reclaimed,
            'dirs_scanned'    => $dirsScanned,
        ];
    }
}
