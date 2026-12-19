<?php

namespace App\Services;

use PDO;
use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;

/**
 * NexHire - Image Optimizer & Compression Service
 * 
 * Provides automated WebP compression, intelligent downscaling, EXIF stripping,
 * batch processing for existing images, and real-time optimization tracking.
 */
class ImageOptimizerService {

    /**
     * Maximum dimension bounds by category/directory name
     */
    private const DIMENSION_LIMITS = [
        'avatars'     => 600,
        'logos'       => 800,
        'thumbnails'  => 400,
        'icons'       => 400,
        'ads'         => 1200,
        'banners'     => 1920,
        'blogs'       => 1600,
        'communities' => 1200,
        'default'     => 1920,
    ];

    /**
     * Compress a single image file on disk.
     *
     * @param string $filePath Full absolute or relative path to image file
     * @param int $quality Compression quality (default: 82)
     * @param bool $convertToWebp Whether to convert PNG/JPG to WebP (default: true)
     * @return array Result array with size comparison and status
     */
    public static function compressImage(string $filePath, int $quality = 82, bool $convertToWebp = true): array {
        if (!file_exists($filePath) || !is_file($filePath)) {
            return ['success' => false, 'error' => 'File does not exist: ' . $filePath];
        }

        if (!extension_loaded('gd')) {
            return ['success' => false, 'error' => 'GD library extension is not installed on this server.'];
        }

        $origSize = (int)filesize($filePath);
        if ($origSize <= 0) {
            return ['success' => false, 'error' => 'File is empty: ' . $filePath];
        }

        $imageInfo = nhStreamCall(static fn () => getimagesize($filePath), $_);
        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            return ['success' => false, 'error' => 'Invalid or corrupted image: ' . $filePath];
        }

        $mime = $imageInfo['mime'] ?? '';
        $srcWidth = (int)$imageInfo[0];
        $srcHeight = (int)$imageInfo[1];
        $origExt = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        // Skip non-compressible formats like SVG or ICO
        if (in_array($origExt, ['ico', 'svg', 'gif'], true)) {
            return [
                'success' => true,
                'status'  => 'skipped',
                'message' => 'Format skipped (non-compressible)',
                'original_size' => $origSize,
                'compressed_size' => $origSize,
                'saved_bytes' => 0,
                'saved_percent' => 0.0,
                'format' => $origExt,
                'file_path' => $filePath
            ];
        }

        // 1. Create GD image resource based on MIME
        $image = null;
        if ($mime === 'image/jpeg' || $mime === 'image/jpg' || in_array($origExt, ['jpg', 'jpeg'], true)) {
            $image = nhStreamCall(static fn () => imagecreatefromjpeg($filePath), $_);
        } elseif ($mime === 'image/png' || $origExt === 'png') {
            $image = nhStreamCall(static fn () => imagecreatefrompng($filePath), $_);
        } elseif ($mime === 'image/webp' || $origExt === 'webp') {
            $image = nhStreamCall(static fn () => imagecreatefromwebp($filePath), $_);
        }

        if (!$image) {
            return ['success' => false, 'error' => 'Failed to load image resource into memory.'];
        }

        // 2. Determine max dimension for directory context
        $maxDim = self::DIMENSION_LIMITS['default'];
        $normalizedPath = str_replace('\\', '/', $filePath);
        foreach (self::DIMENSION_LIMITS as $folder => $limit) {
            if (str_contains($normalizedPath, '/' . $folder . '/') || str_contains($normalizedPath, '/' . $folder)) {
                $maxDim = $limit;
                break;
            }
        }

        // 3. Resample / Downscale if dimensions exceed ceiling
        if ($srcWidth > $maxDim || $srcHeight > $maxDim) {
            if ($srcWidth > $srcHeight) {
                $newWidth = $maxDim;
                $newHeight = (int)round($srcHeight * ($maxDim / $srcWidth));
            } else {
                $newHeight = $maxDim;
                $newWidth = (int)round($srcWidth * ($maxDim / $srcHeight));
            }

            $resized = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $srcWidth, $srcHeight);
            imagedestroy($image);
            $image = $resized;
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        // 4. Output optimized image
        $targetPath = $filePath;
        $targetFormat = $origExt;

        if ($convertToWebp && $origExt !== 'webp') {
            // Replace with or save as WebP
            $webpTarget = preg_replace('/\.(png|jpe?g)$/i', '.webp', $filePath);
            $writeOk = nhStreamCall(static fn (): bool => imagewebp($image, $webpTarget, $quality), $_);

            if ($writeOk && file_exists($webpTarget)) {
                $compressedSize = (int)filesize($webpTarget);
                // If WebP is smaller or equal, replace original or keep WebP
                if ($compressedSize <= $origSize || $origExt === 'png') {
                    $targetPath = $webpTarget;
                    $targetFormat = 'webp';
                    if ($webpTarget !== $filePath) {
                        nhSafeUnlink($filePath); // remove unoptimized PNG/JPG
                    }
                } else {
                    // Fall back to optimized original format if WebP happened to be larger
                    nhSafeUnlink($webpTarget);
                    if ($origExt === 'png') {
                        nhStreamCall(static fn (): bool => imagepng($image, $filePath, 9), $_);
                    } else {
                        nhStreamCall(static fn (): bool => imagejpeg($image, $filePath, $quality), $_);
                    }
                }
            }
        } else {
            // Optimize in-place
            if ($origExt === 'webp') {
                nhStreamCall(static fn (): bool => imagewebp($image, $filePath, $quality), $_);
                $targetFormat = 'webp';
            } elseif ($origExt === 'png') {
                nhStreamCall(static fn (): bool => imagepng($image, $filePath, 9), $_);
                $targetFormat = 'png';
            } else {
                nhStreamCall(static fn (): bool => imagejpeg($image, $filePath, $quality), $_);
                $targetFormat = 'jpeg';
            }
        }

        imagedestroy($image);

        $finalSize = is_file($targetPath) ? (int)filesize($targetPath) : 0;
        $savedBytes = max(0, $origSize - $finalSize);
        $savedPercent = round(($savedBytes / $origSize) * 100, 2);

        // 5. Store/Update in optimized_images database table
        self::recordOptimization($targetPath, $origSize, $finalSize, $savedBytes, $savedPercent, $targetFormat);

        return [
            'success'         => true,
            'status'          => 'compressed',
            'file_path'       => $targetPath,
            'original_size'   => $origSize,
            'compressed_size' => $finalSize,
            'saved_bytes'     => $savedBytes,
            'saved_percent'   => $savedPercent,
            'format'          => $targetFormat
        ];
    }

    /**
     * Record an optimization record in the database
     */
    public static function recordOptimization(string $fullPath, int $originalSize, int $compressedSize, int $savedBytes, float $savedPercent, string $format): void {
        try {
            if (!function_exists('getDB')) {
                return;
            }
            $db = getDB();

            $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
            $normalizedRoot = str_replace('\\', '/', $root);
            $normalizedFile = str_replace('\\', '/', $fullPath);
            $relPath = ltrim(str_replace($normalizedRoot, '', $normalizedFile), '/');

            // Strip leading 'public/' for standard database matching
            $dbPath = preg_replace('#^public/#', '', $relPath);

            $stmt = $db->prepare("
                INSERT INTO optimized_images (file_path, original_size, compressed_size, saved_bytes, saved_percent, format, is_compressed, optimized_at)
                VALUES (:path, :orig, :comp, :saved, :pct, :fmt, 1, NOW())
                ON DUPLICATE KEY UPDATE
                    original_size = VALUES(original_size),
                    compressed_size = VALUES(compressed_size),
                    saved_bytes = VALUES(saved_bytes),
                    saved_percent = VALUES(saved_percent),
                    format = VALUES(format),
                    is_compressed = 1,
                    optimized_at = NOW()
            ");

            $stmt->execute([
                'path'  => $dbPath,
                'orig'  => $originalSize,
                'comp'  => $compressedSize,
                'saved' => $savedBytes,
                'pct'   => $savedPercent,
                'fmt'   => $format
            ]);
        } catch (\Throwable $e) {
            error_log("ImageOptimizerService::recordOptimization error: " . $e->getMessage());
        }
    }

    /**
     * Scan and compress all images across target application directories.
     *
     * @param array $dirs Directories to inspect
     * @param int $quality WebP compression quality
     * @return array Aggregate metrics and itemized summary
     */
    public static function compressAllImages(array $dirs = [], int $quality = 82): array {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        if (empty($dirs)) {
            $dirs = [
                $root . '/public/uploads',
                $root . '/public/images',
                $root . '/writable/uploads'
            ];
        }

        $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
        $processed = 0;
        $totalSavedBytes = 0;
        $totalOriginalBytes = 0;
        $totalCompressedBytes = 0;
        $results = [];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) continue;

            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($it as $file) {
                if ($file->isFile()) {
                    $ext = strtolower($file->getExtension());
                    if (in_array($ext, $allowedExts, true)) {
                        $fullPath = str_replace('\\', '/', $file->getPathname());

                        // Check if file is already recorded as compressed
                        $res = self::compressImage($fullPath, $quality, true);
                        if (!empty($res['success'])) {
                            $processed++;
                            $totalOriginalBytes += $res['original_size'] ?? 0;
                            $totalCompressedBytes += $res['compressed_size'] ?? 0;
                            $totalSavedBytes += $res['saved_bytes'] ?? 0;
                            $results[] = $res;
                        }
                    }
                }
            }
        }

        $overallSavingsPercent = $totalOriginalBytes > 0 
            ? round(($totalSavedBytes / $totalOriginalBytes) * 100, 2) 
            : 0.0;

        return [
            'success'               => true,
            'total_processed'       => $processed,
            'total_original_bytes'  => $totalOriginalBytes,
            'total_compressed_bytes'=> $totalCompressedBytes,
            'total_saved_bytes'     => $totalSavedBytes,
            'saved_percent'         => $overallSavingsPercent,
            'items'                 => $results
        ];
    }

    /**
     * Get system-wide image optimization statistics for the admin dashboard.
     */
    public static function getOptimizationStats(): array {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $dirs = [
            $root . '/public/uploads',
            $root . '/public/images',
            $root . '/writable/uploads'
        ];

        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $totalImagesOnDisk = 0;
        $totalDiskBytes = 0;
        $diskImages = [];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) continue;
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $ext = strtolower($file->getExtension());
                    if (in_array($ext, $allowedExts, true)) {
                        $totalImagesOnDisk++;
                        $size = $file->getSize();
                        $totalDiskBytes += $size;
                        $path = str_replace('\\', '/', $file->getPathname());
                        $diskImages[$path] = [
                            'size' => $size,
                            'ext'  => $ext,
                            'time' => $file->getMTime()
                        ];
                    }
                }
            }
        }

        // Query database table
        $dbRecords = [];
        $totalDbSavedBytes = 0;
        try {
            if (function_exists('getDB')) {
                $db = getDB();
                $rows = $db->query("SELECT * FROM optimized_images")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $dbRecords[$r['file_path']] = $r;
                    $totalDbSavedBytes += (int)($r['saved_bytes'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            error_log("ImageOptimizerService::getOptimizationStats DB error: " . $e->getMessage());
        }

        $compressedCount = 0;
        $uncompressedCount = 0;

        foreach ($diskImages as $p => $info) {
            $rel = str_replace(rtrim(str_replace('\\', '/', $root), '/') . '/', '', $p);
            $cleanRel = preg_replace('#^(public|writable)/#', '', $rel);
            $isOpt = isset($dbRecords[$cleanRel]) || isset($dbRecords[$rel]) || $info['ext'] === 'webp';
            if ($isOpt) {
                $compressedCount++;
            } else {
                $uncompressedCount++;
            }
        }

        $compressionRatio = $totalImagesOnDisk > 0 
            ? round(($compressedCount / $totalImagesOnDisk) * 100, 1) 
            : 100.0;

        return [
            'total_images'          => $totalImagesOnDisk,
            'compressed_count'      => $compressedCount,
            'uncompressed_count'    => $uncompressedCount,
            'compression_ratio'     => $compressionRatio,
            'total_disk_bytes'      => $totalDiskBytes,
            'total_saved_bytes'     => $totalDbSavedBytes,
            'db_records'            => $dbRecords
        ];
    }
}
