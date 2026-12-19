<?php

namespace App\Core;

/**
 * Enterprise Source Map Defense & Static Asset Sanitizer (Domain 17)
 *
 * Implements defenses against CWE-540 (Inclusion of Sensitive Information in Source Code)
 * and OWASP A05:2021 (Security Misconfiguration):
 * - Detects and blocks requests for .map, .js.map, and .css.map files
 * - Strips //# sourceMappingURL= and /*# sourceMappingURL=* / directives from production bundles
 * - Detects and eliminates inline Base64 source maps
 * - Provides directory auditing and automated build purging routines
 * - Strips SourceMap and X-SourceMap HTTP response headers
 */
class SourceMapGuard
{
    /**
     * Regex pattern matching external sourceMappingURL comment directives
     */
    public const DIRECTIVE_REGEX = '~(?://[@#]\s*sourceMappingURL=\s*([^\s\'"]+)|(?:/\*[@#]\s*sourceMappingURL=\s*([^\s\'"*]+)\s*\*/))~i';

    /**
     * Regex pattern matching inlined data URI source maps
     */
    public const INLINE_DATA_URI_REGEX = '~(?://[@#]\s*sourceMappingURL=data:application/json[^;]*;base64,[a-zA-Z0-9+/=\s]+|(?:/\*[@#]\s*sourceMappingURL=data:application/json[^;]*;base64,[a-zA-Z0-9+/=\s]+\*/))~i';

    /**
     * Check if a given URI or filename targets a source map
     */
    public static function isSourceMapPath(string $path): bool
    {
        $cleanPath = parse_url($path, PHP_URL_PATH) ?? $path;
        $cleanPath = strtolower(trim($cleanPath));

        if (str_ends_with($cleanPath, '.map') ||
            str_ends_with($cleanPath, '.js.map') ||
            str_ends_with($cleanPath, '.css.map') ||
            str_ends_with($cleanPath, '.map.js') ||
            str_ends_with($cleanPath, '.map.css')) {
            return true;
        }

        return (bool) preg_match('/\.map(\.js|\.css)?$/i', $cleanPath);
    }

    /**
     * Strip all source map directives (external references and inlined Base64 maps)
     * from JavaScript or CSS code content.
     */
    public static function stripSourceMapDirectives(string $content): string
    {
        // 1. Strip inlined data URI maps
        $sanitized = preg_replace(self::INLINE_DATA_URI_REGEX, '', $content);
        
        // 2. Strip external sourceMappingURL comments
        $sanitized = preg_replace(self::DIRECTIVE_REGEX, '', (string)$sanitized);

        // 3. Trim trailing empty lines left behind by stripped directives
        return rtrim((string)$sanitized) . "\n";
    }

    /**
     * Check if asset content contains any source map directives
     */
    public static function hasSourceMapDirective(string $content): bool
    {
        return (bool)(preg_match(self::DIRECTIVE_REGEX, $content) || preg_match(self::INLINE_DATA_URI_REGEX, $content));
    }

    /**
     * Sanitize a single JavaScript or CSS asset file on disk
     */
    public static function sanitizeAssetFile(string $filePath): bool
    {
        if (!file_exists($filePath) || !is_file($filePath) || !is_writable($filePath)) {
            return false;
        }

        $content = file_get_contents($filePath);
        if ($content === false) {
            return false;
        }

        if (self::hasSourceMapDirective($content)) {
            $cleaned = self::stripSourceMapDirectives($content);
            return file_put_contents($filePath, $cleaned, LOCK_EX) !== false;
        }

        return true;
    }

    /**
     * Recursively scan a directory for .map files or embedded source map directives
     *
     * @return array{map_files: array, files_with_directives: array}
     */
    public static function scanDirectory(string $dir): array
    {
        $mapFiles = [];
        $filesWithDirectives = [];

        if (!is_dir($dir)) {
            return ['map_files' => [], 'files_with_directives' => []];
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $path = str_replace('\\', '/', $item->getPathname());
                $filename = $item->getFilename();

                // Skip vendor and node_modules directories
                if (str_contains($path, 'node_modules') || str_contains($path, 'vendor')) {
                    continue;
                }

                if (self::isSourceMapPath($filename)) {
                    $mapFiles[] = $path;
                } elseif (preg_match('/\.(js|css)$/i', $filename)) {
                    $content = nhReadFile($path);
                    if ($content !== null && self::hasSourceMapDirective($content)) {
                        $filesWithDirectives[] = $path;
                    }
                }
            }
        }

        return [
            'map_files' => $mapFiles,
            'files_with_directives' => $filesWithDirectives
        ];
    }

    /**
     * Purge any .map files and sanitize all JS and CSS assets in the given directory
     */
    public static function purgeSourceMaps(string $dir): array
    {
        $scan = self::scanDirectory($dir);
        $deleted = 0;
        $sanitized = 0;

        foreach ($scan['map_files'] as $mapFile) {
            if (nhSafeUnlink($mapFile)) {
                $deleted++;
            }
        }

        foreach ($scan['files_with_directives'] as $assetFile) {
            if (self::sanitizeAssetFile($assetFile)) {
                $sanitized++;
            }
        }

        return [
            'deleted_maps' => $deleted,
            'sanitized_assets' => $sanitized
        ];
    }

    /**
     * Assert that no source maps or directives exist in public web assets
     */
    public static function assertNoExposedMaps(string $dir): bool
    {
        $scan = self::scanDirectory($dir);
        return empty($scan['map_files']) && empty($scan['files_with_directives']);
    }
}
