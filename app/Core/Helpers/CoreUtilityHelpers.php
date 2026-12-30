<?php
/**
 * NexHire - Core Utility, Routing, File, Log & Pagination Helpers
 */

/**
 * Read an environment variable with default fallback and type normalization
 */
if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed {
        if (class_exists('App\\Core\\Env')) {
            return \App\Core\Env::get($key, $default);
        }
        if (array_key_exists($key, $_ENV) && $_ENV[$key] !== null) {
            $val = $_ENV[$key];
        } else {
            $envVal = getenv($key);
            if ($envVal !== false) {
                $val = $envVal;
            } elseif (isset($GLOBALS['_env']) && is_array($GLOBALS['_env']) && array_key_exists($key, $GLOBALS['_env'])) {
                $val = $GLOBALS['_env'][$key];
            } else {
                return $default;
            }
        }
        if ($val === false || $val === null || $val === '') {
            return $default;
        }
        return match(strtolower((string)$val)) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'empty', '(empty)' => '',
            'null', '(null)'   => null,
            default            => $val,
        };
    }
}

/**
 * Sanitize output to prevent XSS
 */
if (!function_exists('e')) {
    function e(mixed $value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Sanitize and bound user string input, stripping null bytes and control characters
 */
if (!function_exists('sanitizeString')) {
function sanitizeString(mixed $val, int $maxLength = 10000, bool $allowHtml = false): string {
    if (class_exists('SecurityHelpers')) {
        return SecurityHelpers::sanitizeString($val, $maxLength, $allowHtml);
    }
    if (is_array($val)) {
        $val = reset($val);
    }
    if (!is_scalar($val)) return '';
    $str = str_replace(chr(0), '', trim((string)$val));
    $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $str);
    if ($maxLength > 0 && mb_strlen($str) > $maxLength) {
        $str = mb_substr($str, 0, $maxLength);
    }
    $str = preg_replace('/<(script|style)\b[^>]*>(.*?)<\/\1>/is', '', $str);
    return $allowHtml ? (function_exists('sanitizeHtml') ? sanitizeHtml($str) : strip_tags($str)) : strip_tags($str);
}
}

/**
 * Sanitize integer with optional bounds
 */
if (!function_exists('sanitizeInt')) {
function sanitizeInt(mixed $val, int $default = 0, ?int $min = null, ?int $max = null): int {
    if (class_exists('SecurityHelpers')) {
        return SecurityHelpers::sanitizeInt($val, $default, $min, $max);
    }
    if ($val === null || is_array($val) || filter_var($val, FILTER_VALIDATE_INT) === false) {
        return $default;
    }
    $intVal = (int)$val;
    if ($min !== null && $intVal < $min) return $min;
    if ($max !== null && $intVal > $max) return $max;
    return $intVal;
}
}

/**
 * Central PageContext accessor
 */
if (!function_exists('pageContext')) {
    function pageContext(): \App\Core\PageContext {
        if (!class_exists('\\App\\Core\\PageContext')) {
            require_once dirname(__DIR__) . '/PageContext.php';
        }
        return \App\Core\PageContext::instance();
    }
}

/**
 * Check if a global widget is permitted in the current page context
 */
if (!function_exists('canShowWidget')) {
    function canShowWidget(string $widget): bool {
        return pageContext()->canShow($widget);
    }
}

/**
 * Generate a URL relative to base
 */
if (!function_exists('url')) {
function url(string $path = ''): string {
    $path = trim($path);
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '#') || str_starts_with($path, 'mailto:') || str_starts_with($path, 'tel:')) {
        return $path;
    }
    // Block javascript: and data: URLs defensively
    $lower = strtolower($path);
    $decoded = strtolower(urldecode($path));
    if (str_starts_with($lower, 'javascript:') || str_starts_with($decoded, 'javascript:') || str_starts_with($lower, 'data:') || str_starts_with($decoded, 'data:')) {
        return '#';
    }
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}
}

/**
 * Generate canonical URL for a job listing (handles array, object, slug, or ID)
 */
if (!function_exists('jobUrl')) {
function jobUrl(mixed $job): string {
    if (is_array($job)) {
        $slug = !empty($job['slug']) ? trim((string)$job['slug']) : (!empty($job['job_slug']) ? trim((string)$job['job_slug']) : '');
        if ($slug !== '') {
            return url('/jobs/' . $slug);
        }
        $id = (int)($job['id'] ?? ($job['job_id'] ?? 0));
        if ($id > 0) {
            return url('/jobs/' . $id);
        }
    } elseif (is_numeric($job) && (int)$job > 0) {
        return url('/jobs/' . (int)$job);
    } elseif (is_string($job) && trim($job) !== '') {
        return url('/jobs/' . trim($job));
    }
    return url('/jobs');
}
}

/**
 * Get asset URL with automatic CDN routing, minification selection, and deployment cache-busting
 */
if (!function_exists('asset')) {
function asset(string $path): string {
    static $assetCache = [];
    if (isset($assetCache[$path])) {
        return $assetCache[$path];
    }

    $cleanPath = ltrim($path, '/');
    
    // In production or when PREFER_MINIFIED_ASSETS is enabled, automatically prefer minified asset if available
    $preferMinified = (defined('APP_ENV') && APP_ENV === 'production') || (defined('PREFER_MINIFIED_ASSETS') && PREFER_MINIFIED_ASSETS);
    if ($preferMinified) {
        if (preg_match('/\.(js|css)$/', $cleanPath, $m) && !str_contains($cleanPath, '.min.')) {
            $minPath = preg_replace('/\.(js|css)$/', '.min.$1', $cleanPath);
            $checkDir = defined('PUBLIC_PATH') ? PUBLIC_PATH : (defined('ROOT_PATH') ? ROOT_PATH . '/public' : '');
            if ($checkDir && file_exists($checkDir . '/' . $minPath)) {
                $cleanPath = $minPath;
            }
        }
    }
    
    // Use CDN base URL if configured, otherwise fall back to application BASE_URL
    $assetBase = (defined('CDN_URL') && !empty(CDN_URL)) ? CDN_URL : rtrim(BASE_URL, '/');
    $url = rtrim($assetBase, '/') . '/' . $cleanPath;
    
    // Deployment-time asset cache busting (zero per-request filesystem stat syscalls)
    static $staticAssetVersion = null;
    if ($staticAssetVersion === null) {
        if (defined('APP_VERSION') && (string)APP_VERSION !== '') {
            $staticAssetVersion = APP_VERSION;
        } elseif (defined('ROOT_PATH')) {
            $rawMeta = nhReadFile(ROOT_PATH . '/version_metadata.json');
            $meta = $rawMeta !== null ? json_decode($rawMeta, true) : null;
            $staticAssetVersion = is_array($meta) ? ($meta['next_version'] ?? '2.2.4') : '2.2.4';
        } else {
            $staticAssetVersion = '2.2.4';
        }
    }

    if (!str_contains($cleanPath, '?')) {
        $url .= '?v=' . $staticAssetVersion;
    }
    
    return $assetCache[$path] = $url;
}
}

/**
 * Resolve raster image path to a sibling .webp file on disk when present, then return asset URL.
 */
if (!function_exists('webpAsset')) {
function webpAsset(string $path): string {
    $trimmed = trim($path);
    if ($trimmed === '') {
        return '';
    }
    if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'data:')) {
        return $trimmed;
    }
    $cleanPath = ltrim($trimmed, '/');
    if (preg_match('/\.(png|jpe?g)$/i', $cleanPath)) {
        $webpPath = preg_replace('/\.(png|jpe?g)$/i', '.webp', $cleanPath);
        $checkDir = defined('PUBLIC_PATH') ? PUBLIC_PATH : (defined('ROOT_PATH') ? ROOT_PATH . '/public' : '');
        if ($webpPath && $checkDir && file_exists($checkDir . '/' . $webpPath)) {
            $cleanPath = $webpPath;
        }
    }
    return asset($cleanPath);
}
}

/**
 * Resolve responsive AVIF/WebP srcset variants on disk for raster images.
 *
 * @param array<int, int> $widths
 * @return array{avif_srcset: string, webp_srcset: string, fallback_url: string, preload_href: string, preload_srcset: string, preload_type: string}
 */
if (!function_exists('responsiveImageSources')) {
function responsiveImageSources(string $path, array $widths = [540, 768]): array {
    $trimmed = trim($path);
    $fallbackUrl = webpAsset($trimmed);
    $result = [
        'avif_srcset'    => '',
        'webp_srcset'    => '',
        'fallback_url'   => $fallbackUrl,
        'preload_href'   => $fallbackUrl,
        'preload_srcset' => '',
        'preload_type'   => str_contains($fallbackUrl, '.webp') ? 'image/webp' : '',
    ];
    if ($trimmed === '' || str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'data:')) {
        return $result;
    }

    $cleanPath = ltrim($trimmed, '/');
    $baseNoExt = preg_replace('/\.(webp|avif|png|jpe?g)$/i', '', $cleanPath);
    $pubDir = defined('PUBLIC_PATH') ? rtrim(PUBLIC_PATH, '/\\') : (defined('ROOT_PATH') ? ROOT_PATH . '/public' : '');
    if ($baseNoExt === null || $baseNoExt === '' || $pubDir === '') {
        return $result;
    }

    $avifParts = [];
    $webpParts = [];
    sort($widths);
    foreach ($widths as $w) {
        $wInt = (int)$w;
        if ($wInt <= 0) {
            continue;
        }
        $aRel = "{$baseNoExt}-{$wInt}.avif";
        if (is_file($pubDir . '/' . $aRel)) {
            $avifParts[] = asset($aRel) . " {$wInt}w";
        }
        $wRel = "{$baseNoExt}-{$wInt}.webp";
        if (is_file($pubDir . '/' . $wRel)) {
            $webpParts[] = asset($wRel) . " {$wInt}w";
        }
    }

    if (is_file($pubDir . '/' . $baseNoExt . '.avif')) {
        $avifParts[] = asset($baseNoExt . '.avif') . ' 1024w';
    }
    if (is_file($pubDir . '/' . $baseNoExt . '.webp')) {
        $webpParts[] = asset($baseNoExt . '.webp') . ' 1024w';
        $result['fallback_url'] = asset($baseNoExt . '.webp');
    }

    $result['avif_srcset'] = implode(', ', $avifParts);
    $result['webp_srcset'] = implode(', ', $webpParts);
    if ($result['avif_srcset'] !== '') {
        $firstAvifRel = is_file($pubDir . '/' . $baseNoExt . '-768.avif') ? ($baseNoExt . '-768.avif') : ($baseNoExt . '.avif');
        $result['preload_href'] = asset($firstAvifRel);
        $result['preload_srcset'] = $result['avif_srcset'];
        $result['preload_type'] = 'image/avif';
    } elseif ($result['webp_srcset'] !== '') {
        $result['preload_srcset'] = $result['webp_srcset'];
        $result['preload_type'] = 'image/webp';
    }

    return $result;
}
}

/**
 * Generate a CSRF token field
 */
if (!function_exists('csrf_field')) {
function csrf_field(): string {
    return Session::csrfField();
}
}

/**
 * Get CSRF token value
 */
if (!function_exists('csrf_token')) {
function csrf_token(): string {
    return Session::generateCsrfToken();
}
}

/**
 * CamelCase aliases for CSRF helper functions
 */
if (!function_exists('csrfField')) {
    function csrfField(): string {
        return Session::csrfField();
    }
}
if (!function_exists('csrfToken')) {
    function csrfToken(): string {
        return Session::generateCsrfToken();
    }
}

/**
 * Check if current URL matches path
 */
if (!function_exists('isActive')) {
function isActive(string $path): bool {
    $current = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '/';
    $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    if ($basePath !== '' && str_starts_with($current, $basePath)) {
        $current = substr($current, strlen($basePath));
    }
    $uri = '/' . trim($current, '/');
    // A02-BUG-05: Normalize legacy / alias seeker routes to canonical sidebar paths
    $aliasMap = [
        '/jobseeker'              => '/seeker/dashboard',
        '/jobseeker/dashboard'    => '/seeker/dashboard',
        '/jobseeker/profile'      => '/seeker/profile',
        '/jobseeker/applications' => '/seeker/applications',
        '/jobseeker/saved-jobs'   => '/seeker/saved-jobs',
        '/jobseeker/job-alerts'   => '/seeker/job-alerts',
        '/jobseeker/alerts'       => '/seeker/job-alerts',
        '/jobseeker/settings'     => '/seeker/settings',
        '/resume-builder'         => '/seeker/resume-builder',
    ];
    if (isset($aliasMap[$uri])) {
        $uri = $aliasMap[$uri];
    }
    $normTarget = '/' . trim($path, '/');
    if ($normTarget === '/') {
        return $uri === '/';
    }
    return $uri === $normTarget || str_starts_with($uri, $normTarget . '/');
}
}

/**
 * Check if current URL matches any path in group
 */
if (!function_exists('isActiveGroup')) {
function isActiveGroup(array $paths): bool {
    foreach ($paths as $path) {
        if (isActive($path)) return true;
    }
    return false;
}
}

/**
 * Generate an accessible, semantic "Last updated" HTML date badge with ISO 8601 datetime
 */
if (!function_exists('lastUpdatedDate')) {
function lastUpdatedDate(?string $datetime = null, string $format = 'F j, Y', bool $showRelative = true): string {
    if (!$datetime) {
        $datetime = '2026-11-23'; // Platform default policy/terms effective date
    }
    $timestamp = is_numeric($datetime) ? (int)$datetime : strtotime($datetime);
    if (!$timestamp) {
        $timestamp = time();
    }
    
    $iso = date('Y-m-d', $timestamp);
    $formatted = date($format, $timestamp);
    $relative = timeAgo(date('Y-m-d H:i:s', $timestamp));

    $titleAttr = $showRelative ? ' title="' . e($relative) . '"' : '';

    return '<span class="last-updated-badge"' . $titleAttr . ' role="note" aria-label="Last updated date">' .
           '<i class="far fa-calendar-check" aria-hidden="true"></i> ' .
           '<span>Last updated: <time datetime="' . $iso . '" class="last-updated-date">' . e($formatted) . '</time></span>' .
           '</span>';
}
}

/**
 * Format canonical address display string from array/record
 */
if (!function_exists('formatAddress')) {
function formatAddress($record): string {
    if (empty($record) || !is_array($record)) return '';
    require_once dirname(__DIR__) . '/LocationService.php';
    return LocationService::formatAddress($record);
}
}

/**
 * Get standard list of Education Qualifications
 */
if (!function_exists('getEducationList')) {
function getEducationList(): array {
    return [
        'BCA' => 'BCA (Bachelor of Computer Applications)',
        'MCA' => 'MCA (Master of Computer Applications)',
        'BBA' => 'BBA (Bachelor of Business Administration)',
        'MBA' => 'MBA (Master of Business Administration)',
        'B.E / B.Tech' => 'B.E / B.Tech (Engineering)',
        'M.E / M.Tech' => 'M.E / M.Tech (Engineering)',
        'B.Com' => 'B.Com (Bachelor of Commerce)',
        'M.Com' => 'M.Com (Master of Commerce)',
        'BA' => 'BA (Bachelor of Arts)',
        'MA' => 'MA (Master of Arts)',
        'B.Sc' => 'B.Sc (Bachelor of Science)',
        'M.Sc' => 'M.Sc (Master of Science)',
        'B.Pharm / M.Pharm' => 'B.Pharm / M.Pharm (Pharmacy)',
        'LLB / LLM' => 'LLB / LLM (Law)',
        'MBBS / MD' => 'MBBS / MD (Medical)',
        'B.Ed / M.Ed' => 'B.Ed / M.Ed (Education)',
        'Diploma' => 'Diploma / Polytechnic',
        'ITI' => 'ITI (Vocational)',
        '12th Pass' => '12th Pass (Higher Secondary)',
        '10th Pass' => '10th Pass (Matriculation)',
        'PhD / Doctorate' => 'PhD / Doctorate',
        'Any Graduate' => 'Any Graduate (Any Bachelor Degree)',
        'Any Postgraduate' => 'Any Postgraduate (Any Master Degree)'
    ];
}
}

/**
 * Generate OTP
 */
if (!function_exists('generateOTP')) {
function generateOTP(int $length = OTP_LENGTH): string {
    $otp = '';
    for ($i = 0; $i < $length; $i++) {
        $otp .= random_int(0, 9);
    }
    return $otp;
}
}

/**
 * Clean and normalize UTF-8 string, removing invalid byte sequences
 */
if (!function_exists('cleanUtf8')) {
function cleanUtf8(string $string): string {
    return mb_convert_encoding($string, 'UTF-8', 'UTF-8');
}
}

/**
 * Upload a file securely (Delegated to FileManager)
 * Note: str_starts_with($destTrimmed, 'screenshots') and sensitive files are routed to private storage in FileManager.
 */
if (!function_exists('uploadFile')) {
function uploadFile(array $file, string $destination, array $allowedTypes, int $maxSize): array {
    return FileManager::upload($file, $destination, $allowedTypes, $maxSize);
}
}

/**
 * Get file mime type securely with extension fallback (Delegated to FileManager)
 */
if (!function_exists('getFileMimeType')) {
function getFileMimeType(string $path): string {
    return FileManager::getMimeType($path);
}
}

/**
 * Delete a file from uploads (Delegated to FileManager)
 */
if (!function_exists('deleteFile')) {
function deleteFile(string $path): bool {
    return FileManager::delete($path);
}
}

/**
 * Generate an HMAC-SHA256 signed, expiring URL for a private storage file
 */
if (!function_exists('signedStorageUrl')) {
function signedStorageUrl(string $path, int $expiresInSeconds = 300, array $options = []): string {
    if (class_exists('App\\Services\\StorageService')) {
        return \App\Services\StorageService::generateSignedUrl($path, $expiresInSeconds, $options);
    }
    return '/files/signed-download?path=' . urlencode($path);
}
}

/**
 * Check if a given file path or category belongs to private storage
 */
if (!function_exists('isPrivateStoragePath')) {
function isPrivateStoragePath(string $path): bool {
    if (class_exists('App\\Services\\StorageService')) {
        return \App\Services\StorageService::isPrivate($path);
    }
    $first = strtolower(explode('/', trim(str_replace('\\', '/', $path), '/'))[0]);
    return in_array($first, ['resumes', 'documents', 'kyc', 'reports', 'proofs', 'screenshots'], true);
}
}

// redactSensitiveSecrets() is defined in SecurityHelpers.php (loaded prior to CoreUtilityHelpers via Core/helpers.php).
if (!function_exists('redactSensitiveSecrets')) {
    require_once __DIR__ . '/SecurityHelpers.php';
}

if (!function_exists('formatSafeStackTrace')) {
    /**
     * Format a Throwable stack trace safely without revealing function arguments.
     * Replaces frame arguments like `#0 Class->method('secret_arg')` with `#0 Class->method(...)`.
     */
    function formatSafeStackTrace(Throwable $e): string {
        $rawTrace = $e->getTraceAsString();
        // Strip function call arguments from trace string:
        // e.g. "#1 Controller->login('admin@test.com', 'mypassword')" -> "#1 Controller->login(...)"
        $safeTrace = preg_replace('/(\([^\)]*\))(?=\s*(?:in\s+.*|#[0-9]|$))/', '(...)', $rawTrace);
        return redactSensitiveSecrets($safeTrace);
    }
}

/**
 * Log activity with comprehensive audit trail support (Who, What, When, Before/After Diffs)
 */
if (!function_exists('logActivity')) {
function logActivity(
    string $action,
    string $description = '',
    string $entityType = '',
    int $entityId = 0,
    ?array $oldValues = null,
    ?array $newValues = null,
    ?string $category = null
): void {
    if (class_exists('App\\Services\\AuditService') || class_exists('AuditService')) {
        \App\Services\AuditService::log(
            $action,
            $description,
            $entityType ?: null,
            $entityId ?: null,
            $oldValues,
            $newValues,
            $category
        );
        return;
    }

    try {
        $description = redactSensitiveSecrets($description);
        $action = redactSensitiveSecrets($action);
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO `activity_log` (`user_id`, `action`, `description`, `entity_type`, `entity_id`, `ip_address`, `user_agent`) VALUES (:uid, :action, :desc, :etype, :eid, :ip, :ua)");
        $stmt->execute([
            'uid'    => class_exists('Session') ? Session::userId() : null,
            'action' => $action,
            'desc'   => $description,
            'etype'  => $entityType ?: null,
            'eid'    => $entityId ?: null,
            'ip'     => $_SERVER['REMOTE_ADDR'] ?? '',
            'ua'     => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
        ]);
    } catch (\Throwable $e) {
        // Logging should never crash the app, but record error for observability
        error_log('logActivity DB error: ' . $e->getMessage());
    }
}
}

/**
 * Execute an I/O, compression, crypto, or stream operation with scoped error capture
 * instead of blind @ suppression, returning the callback's return value cleanly.
 */
if (!function_exists('nhStreamCall')) {
function nhStreamCall(callable $fn, ?string &$errorMsg = null): mixed {
    $errorMsg = null;
    set_error_handler(static function (int $severity, string $message) use (&$errorMsg): bool {
        $errorMsg = $message;
        return true;
    });
    try {
        return $fn();
    } finally {
        restore_error_handler();
    }
}
}

/**
 * Ensure a directory exists cleanly without race-condition warnings or silent failures.
 */
if (!function_exists('nhEnsureDir')) {
function nhEnsureDir(string $dir, int $mode = 0755): bool {
    if ($dir === '') {
        return false;
    }
    if (is_dir($dir)) {
        return true;
    }
    $err = null;
    $ok = nhStreamCall(static fn (): bool => is_dir($dir) || mkdir($dir, $mode, true) || is_dir($dir), $err);
    if (!$ok && !is_dir($dir)) {
        if ($err !== null) {
            error_log("[nhEnsureDir] Failed creating '{$dir}': {$err}");
        }
        return false;
    }
    return true;
}
}

/**
 * Safely delete a file or symlink with pre-check and diagnostic logging for unexpected errors.
 */
if (!function_exists('nhSafeUnlink')) {
function nhSafeUnlink(string $path): bool {
    if ($path === '' || (!is_file($path) && !is_link($path))) {
        return false;
    }
    $err = null;
    $ok = nhStreamCall(static fn (): bool => unlink($path), $err);
    if (!$ok && $err !== null && stripos($err, 'No such file') === false && stripos($err, 'ENOENT') === false) {
        error_log("[nhSafeUnlink] Failed unlinking '{$path}': {$err}");
    }
    return (bool) $ok;
}
}

/**
 * Read a local file only after verifying it exists and is readable.
 */
if (!function_exists('nhReadFile')) {
function nhReadFile(string $path): ?string {
    if ($path === '' || !is_file($path) || !is_readable($path)) {
        return null;
    }
    $err = null;
    $raw = nhStreamCall(static fn (): string|false => file_get_contents($path), $err);
    if ($raw === false) {
        if ($err !== null && stripos($err, 'No such file') === false) {
            error_log("[nhReadFile] Failed reading '{$path}': {$err}");
        }
        return null;
    }
    return $raw;
}
}

/**
 * Safely read file byte size without emitting stat warnings or masking real paths with @.
 */
if (!function_exists('nhSafeFileSize')) {
function nhSafeFileSize(string $path): int {
    if ($path === '' || !is_file($path)) {
        return 0;
    }
    $size = nhStreamCall(static fn (): int|false => filesize($path));
    return is_int($size) && $size > 0 ? $size : 0;
}
}

/**
 * Atomically write a file using a unique temp file + chmod + rename.
 */
if (!function_exists('nhWriteFileAtomic')) {
function nhWriteFileAtomic(string $destPath, string $contents, int $mode = 0640): bool {
    $dir = dirname($destPath);
    if (!nhEnsureDir($dir, 0755)) {
        return false;
    }
    $tmp = $destPath . '.' . uniqid('tmp_', true);
    $writeErr = null;
    $written = nhStreamCall(static fn (): int|false => file_put_contents($tmp, $contents, LOCK_EX), $writeErr);
    if ($written === false) {
        nhSafeUnlink($tmp);
        if ($writeErr !== null) {
            error_log("[nhWriteFileAtomic] Failed writing '{$tmp}': {$writeErr}");
        }
        return false;
    }
    nhStreamCall(static fn (): bool => chmod($tmp, $mode), $_);
    $renameErr = null;
    $renamed = false;
    for ($attempt = 0; $attempt < 6; $attempt++) {
        $renamed = nhStreamCall(static fn (): bool => rename($tmp, $destPath), $renameErr);
        if ($renamed) {
            break;
        }
        // Windows NTFS / Defender brief file handle contention on active destination files
        if ($attempt < 5) {
            usleep(5000 * ($attempt + 1));
        }
    }
    if (!$renamed) {
        $fbErr = null;
        $fbWritten = nhStreamCall(static fn (): int|false => file_put_contents($destPath, $contents, LOCK_EX), $fbErr);
        if ($fbWritten !== false) {
            nhSafeUnlink($tmp);
            return true;
        }
        nhSafeUnlink($tmp);
        if ($renameErr !== null) {
            error_log("[nhWriteFileAtomic] Failed renaming '{$tmp}' -> '{$destPath}': {$renameErr}");
        }
        return false;
    }
    return true;
}
}

/**
 * Safely unserialize non-object payloads without PHP notices on corrupted input.
 */
if (!function_exists('nhSafeUnserialize')) {
function nhSafeUnserialize(string $payload): mixed {
    if ($payload === '') {
        return false;
    }
    $err = null;
    $result = nhStreamCall(static fn (): mixed => unserialize($payload, ['allowed_classes' => false]), $err);
    if ($err !== null) {
        error_log('[nhSafeUnserialize] Corrupt serialized payload ignored: ' . $err);
        return false;
    }
    return $result;
}
}

/**
 * Safely invalidate OPcache for a PHP file when API restrictions permit it.
 */
if (!function_exists('nhSafeOpcacheInvalidate')) {
function nhSafeOpcacheInvalidate(string $filePath): void {
    if ($filePath === '' || !function_exists('opcache_invalidate')) {
        return;
    }
    if (trim((string) ini_get('opcache.restrict_api')) !== '') {
        return;
    }
    nhStreamCall(static fn (): bool => opcache_invalidate($filePath, true), $_);
}
}

/**
 * Resolve host lookup cleanly for SSRF validation without @ suppression.
 * @return array<int, string>|false
 */
if (!function_exists('nhResolveHostIps')) {
function nhResolveHostIps(string $host): array|false {
    $resolved = nhStreamCall(static fn (): array|false => gethostbynamel($host), $_);
    if (is_array($resolved) && !empty($resolved)) {
        return $resolved;
    }
    $single = nhStreamCall(static fn (): string => gethostbyname($host), $_);
    if (is_string($single) && $single !== $host && filter_var($single, FILTER_VALIDATE_IP)) {
        return [$single];
    }
    return false;
}
}

/**
 * Check PDO active transaction status via a non-narrowed helper boundary.
 */
if (!function_exists('nhInTransaction')) {
function nhInTransaction(\PDO $db): bool {
    return $db->inTransaction();
}
}

/**
 * Begin a managed transaction when the current retry loop owns transaction boundaries.
 */
if (!function_exists('nhBeginManagedTransaction')) {
function nhBeginManagedTransaction(\PDO $db, bool $manageTx): void {
    if ($manageTx && !$db->inTransaction()) {
        $db->beginTransaction();
    }
}
}

/**
 * Execute a database transaction callback with automatic backoff retry on transient
 * InnoDB deadlocks (1213 / SQLSTATE 40001) and lock wait timeouts (1205).
 *
 * @template T
 * @param callable(\PDO): T $callback
 * @return T
 */
if (!function_exists('nhDbRunWithRetry')) {
function nhDbRunWithRetry(callable $callback, ?\PDO $db = null, int $maxAttempts = 3, int $baseDelayMs = 40): mixed {
    $db = $db ?? (function_exists('getDB') ? getDB() : null);
    if (!($db instanceof \PDO)) {
        throw new \RuntimeException('Database connection unavailable for retryable transaction.');
    }

    $attempts = max(1, min(5, $maxAttempts));
    $manageTx = !$db->inTransaction();

    for ($attempt = 1; $attempt <= $attempts; $attempt++) {
        try {
            nhBeginManagedTransaction($db, $manageTx);
            $result = $callback($db);
            if ($manageTx && nhInTransaction($db)) {
                $db->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($manageTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            if ($e instanceof \PDOException) {
                $sqlState = (string)($e->errorInfo[0] ?? $e->getCode());
                $driverCode = (int)($e->errorInfo[1] ?? 0);
                $msg = strtolower($e->getMessage());
                $isTransient = in_array($driverCode, [1213, 1205], true)
                    || $sqlState === '40001'
                    || str_contains($msg, 'deadlock found')
                    || str_contains($msg, 'lock wait timeout');
                if ($isTransient && $manageTx && $attempt < $attempts) {
                    usleep(($baseDelayMs * $attempt + random_int(5, 25)) * 1000);
                    continue;
                }
            }
            throw $e;
        }
    }

    throw new \RuntimeException('Database retry loop terminated unexpectedly.');
}
}

if (!function_exists('sendHttpStatus')) {
/**
 * Emit an HTTP response status code with an explicit reason phrase for non-IANA codes (e.g. 419 Page Expired)
 * so Apache/LiteSpeed SAPI sends the real status instead of falling back to 500 Internal Server Error.
 */
function sendHttpStatus(int $statusCode): void {
    if (headers_sent()) {
        return;
    }
    static $customPhrases = [
        419 => 'Page Expired',
    ];
    if (isset($customPhrases[$statusCode])) {
        $rawProto = (string)($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1');
        $proto = preg_match('#^HTTP/\d(?:\.\d)?$#', $rawProto) ? $rawProto : 'HTTP/1.1';
        header("{$proto} {$statusCode} {$customPhrases[$statusCode]}", true, $statusCode);
        return;
    }
    http_response_code($statusCode);
}
}


