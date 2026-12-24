<?php
/**
 * NexHire - Settings Encryption, Policy Thresholds, HTTPS & Cookie Helpers
 */

/**
 * Safely mask sensitive secrets or API keys for display in UI placeholders
 */
if (!function_exists('maskSecret')) {
function maskSecret(?string $secret, int $visibleTail = 4): string {
    if (empty($secret)) {
        return '';
    }
    $len = strlen($secret);
    if ($len <= $visibleTail) {
        return str_repeat('•', max(8, $len));
    }
    return str_repeat('•', 12) . substr($secret, -$visibleTail);
}
}

/**
 * Get site setting from DB with environment variable priority
 */
/**
 * Encrypt sensitive setting values at rest using APP_KEY (authenticated AES-256-GCM).
 */
if (!function_exists('encryptSettingSecret')) {
function encryptSettingSecret(string $plain): string {
    if ($plain === '' || str_starts_with($plain, 'enc2:')) {
        return $plain;
    }
    if (str_starts_with($plain, 'enc:')) {
        // Automatically upgrade legacy unauthenticated AES-256-CBC values into authenticated AES-256-GCM
        $upgradedPlain = decryptSettingSecret($plain);
        if ($upgradedPlain === '') {
            return $plain;
        }
        $plain = $upgradedPlain;
    }
    $appKey = defined('APP_KEY') && APP_KEY !== '' ? (string) APP_KEY : (function_exists('env') ? (string) env('APP_KEY', '') : '');
    if ($appKey === '' || !function_exists('openssl_encrypt')) {
        return $plain;
    }
    if (!class_exists(\App\Core\Crypto::class) && file_exists(dirname(__DIR__) . '/Crypto.php')) {
        require_once dirname(__DIR__) . '/Crypto.php';
    }
    if (class_exists(\App\Core\Crypto::class)) {
        try {
            return \App\Core\Crypto::encrypt($plain, 'setting');
        } catch (\Throwable $e) {
            error_log('[encryptSettingSecret GCM Error] ' . $e->getMessage());
            return $plain;
        }
    }
    return $plain;
}
}

/**
 * Decrypt sensitive setting values stored with 'enc2:' (AES-256-GCM) or legacy 'enc:' (AES-256-CBC).
 * Plaintext values without either prefix pass through untouched.
 */
if (!function_exists('decryptSettingSecret')) {
function decryptSettingSecret(string $stored): string {
    if ($stored === '') {
        return '';
    }
    $isGcm = str_starts_with($stored, 'enc2:');
    $isLegacyCbc = !$isGcm && str_starts_with($stored, 'enc:');
    if (!$isGcm && !$isLegacyCbc) {
        return $stored;
    }
    $appKey = defined('APP_KEY') && APP_KEY !== '' ? (string) APP_KEY : (function_exists('env') ? (string) env('APP_KEY', '') : '');
    if ($appKey === '' || !function_exists('openssl_decrypt')) {
        return '';
    }
    if ($isGcm) {
        if (!class_exists(\App\Core\Crypto::class) && file_exists(dirname(__DIR__) . '/Crypto.php')) {
            require_once dirname(__DIR__) . '/Crypto.php';
        }
        if (!class_exists(\App\Core\Crypto::class)) {
            error_log('[decryptSettingSecret Integrity Error] Crypto service unavailable.');
            return '';
        }
        try {
            return \App\Core\Crypto::decrypt($stored, 'setting', true);
        } catch (\Throwable $e) {
            error_log('[decryptSettingSecret Integrity Error] Authenticated AES-256-GCM tag/payload check failed: ' . $e->getMessage());
            return '';
        }
    }

    // Backward-compatible read of legacy 'enc:' AES-256-CBC values (log integrity failures clearly)
    $raw = base64_decode(substr($stored, 4), true);
    if ($raw === false || strlen($raw) <= 16) {
        error_log('[decryptSettingSecret Integrity Error] Malformed legacy encrypted setting payload.');
        return '';
    }
    $iv = substr($raw, 0, 16);
    $cipher = substr($raw, 16);
    $key = hash('sha256', $appKey, true);
    $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if ($plain === false) {
        error_log('[decryptSettingSecret Integrity Error] Legacy AES-256-CBC decryption failed or ciphertext was altered.');
        return '';
    }
    return $plain;
}
}

/**
 * Resolve a setting value:
 * 1. Explicit non-empty Admin Panel DB setting (automatically decrypting 'enc:' secrets)
 * 2. Environment variable fallback (.env) when DB setting is empty/unset
 * 3. Caller default
 */
if (!function_exists('clearSettingsStaticCache')) {
function clearSettingsStaticCache(): void {
    unset($GLOBALS['_nexhire_site_settings_cache']);
}
}

if (!function_exists('getSetting')) {
function getSetting(string $key, mixed $default = '', bool $forceRefresh = false): string {
    $defaultStr = ($default === null) ? '' : (string)$default;
    if (!function_exists('getDB')) {
        $envVal = function_exists('env') ? env(strtoupper($key)) : (getenv(strtoupper($key)) ?: ($_ENV[strtoupper($key)] ?? null));
        return ($envVal !== null && $envVal !== '') ? (string)$envVal : $defaultStr;
    }
    if (!class_exists('Cache')) {
        require_once dirname(__DIR__) . '/Cache.php';
    }
    $constDb = defined('DB_NAME') ? (string) constant('DB_NAME') : '';
    $dbScope = $constDb !== '' ? $constDb : 'default';
    if (!isset($GLOBALS['_nexhire_site_settings_cache']) || !is_array($GLOBALS['_nexhire_site_settings_cache'])) {
        $GLOBALS['_nexhire_site_settings_cache'] = [];
    }
    $settings =& $GLOBALS['_nexhire_site_settings_cache'][$dbScope];
    if ($forceRefresh || !is_array($settings) || !Cache::has('site_settings_all')) {
        if ($forceRefresh) {
            Cache::forget('site_settings_all');
        }
        $settings = Cache::remember('site_settings_all', 300, function() {
            try {
                $db = getDB();
                $stmt = $db->query("SELECT setting_key, setting_value FROM site_settings");
                $data = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $data[$row['setting_key']] = (string)$row['setting_value'];
                }
                return $data;
            } catch (\Throwable $e) {
                error_log("[getSetting DB Error] " . $e->getMessage());
                return [];
            }
        });
    }

    $val = $settings[$key] ?? null;
    if ($val !== null && $val !== '') {
        return decryptSettingSecret((string)$val);
    }

    // Fallback to environment variable when DB value is unset or empty
    $envVal = function_exists('env') ? env(strtoupper($key)) : (getenv(strtoupper($key)) ?: ($_ENV[strtoupper($key)] ?? null));
    if ($envVal !== null && $envVal !== '') {
        return (string)$envVal;
    }
    return $defaultStr;
}
}

/**
 * Report where a setting key is currently loaded from ('db', 'env', or 'none'). Never returns secrets.
 */
if (!function_exists('getSettingSource')) {
function getSettingSource(string $key): string {
    if (!class_exists('Cache')) {
        require_once dirname(__DIR__) . '/Cache.php';
    }
    $settings = Cache::get('site_settings_all');
    if (!is_array($settings)) {
        // Trigger load safely
        getSetting($key, '');
        $settings = Cache::get('site_settings_all') ?: [];
    }
    $dbVal = $settings[$key] ?? '';
    if ($dbVal !== '') {
        return 'db';
    }
    $envVal = function_exists('env') ? env(strtoupper($key)) : (getenv(strtoupper($key)) ?: ($_ENV[strtoupper($key)] ?? null));
    if ($envVal !== null && $envVal !== '') {
        return 'env';
    }
    return 'none';
}
}

/**
 * Check whether the current request is running on a local development host.
 */
if (!function_exists('isLocalhost')) {
    function isLocalhost(): bool {
        $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
        if (empty($host)) {
            return true;
        }
        $host = explode(':', $host)[0];
        return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.test');
    }
}

/**
 * Detect whether the current request is over HTTPS / TLS.
 * Supports native SSL, Cloudflare, Hostinger LiteSpeed reverse proxies, and load balancers.
 */
if (!function_exists('isHttps')) {
    function isHttps(): bool {
        // Direct TLS connection
        if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        // Reverse proxies & load balancers (Hostinger, AWS, Nginx, Cloudflare)
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
            $proto = explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0];
            if (strtolower(trim($proto)) === 'https') {
                return true;
            }
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
            return true;
        }
        if (!empty($_SERVER['HTTP_CF_VISITOR']) && str_contains($_SERVER['HTTP_CF_VISITOR'], 'https')) {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_SCHEME']) && strtolower($_SERVER['HTTP_X_FORWARDED_SCHEME']) === 'https') {
            return true;
        }
        if (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PORT']) && (int)$_SERVER['HTTP_X_FORWARDED_PORT'] === 443) {
            return true;
        }
        if (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && strtolower($_SERVER['HTTP_FRONT_END_HTTPS']) !== 'off') {
            return true;
        }
        return false;
    }
}

/**
 * Enforce HTTPS: Redirect HTTP requests to HTTPS with 301 Permanent Redirect
 * and add Strict-Transport-Security header.
 */
if (!function_exists('enforceHttps')) {
    function enforceHttps(): void {
        if (php_sapi_name() === 'cli' || (defined('TESTING') && TESTING === true) || (defined('NEXHIRE_TEST_MODE') && NEXHIRE_TEST_MODE)) {
            return;
        }

        $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
        if (empty($host) || isLocalhost()) {
            return;
        }

        if (!isHttps()) {
            $uri = $_SERVER['REQUEST_URI'] ?? '/';
            $httpsUrl = 'https://' . $host . $uri;
            if (!headers_sent()) {
                header('Location: ' . $httpsUrl, true, 301);
                header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
            }
            exit;
        }
    }
}

/**
 * Unified helper to set cookies with strict security defaults (Secure, HttpOnly, SameSite=Lax).
 *
 * @param string $name Cookie name
 * @param string $value Cookie value
 * @param array|int $options Options array or integer expiry timestamp
 * @return bool
 */
if (!function_exists('setSecureCookie')) {
    function setSecureCookie(string $name, string $value, array|int $options = []): bool {
        if (headers_sent()) {
            return false;
        }

        $isSecure = isHttps();

        $defaults = [
            'expires'  => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ];

        if (is_int($options)) {
            $cookieOptions = array_merge($defaults, ['expires' => $options]);
        } else {
            if (!isset($options['secure'])) {
                $options['secure'] = $isSecure;
            }
            if (!isset($options['httponly'])) {
                $options['httponly'] = true;
            }
            if (!isset($options['samesite'])) {
                $options['samesite'] = 'Lax';
            }
            if (!isset($options['path'])) {
                $options['path'] = '/';
            }
            $cookieOptions = array_merge($defaults, $options);
        }

        if (headers_sent()) {
            return false;
        }

        return setcookie($name, $value, $cookieOptions);
    }
}

// =========================================================================
// RUNTIME POLICY LIMIT HELPERS & ROLE / USER SIDEBAR VISIBILITY GOVERNANCE
// =========================================================================

if (!function_exists('getPolicyInt')) {
function getPolicyInt(string $key, int $default, int $min, int $max): int {
    $raw = trim((string) getSetting($key, ''));
    if ($raw === '' || !is_numeric($raw)) {
        return max($min, min($max, $default));
    }
    $val = (int) $raw;
    return max($min, min($max, $val));
}
}

if (!function_exists('getOtpExpiryMinutes')) {
function getOtpExpiryMinutes(): int {
    $def = defined('OTP_EXPIRY_MINUTES') ? (int) OTP_EXPIRY_MINUTES : 10;
    return getPolicyInt('otp_expiry_minutes', $def, 2, 60);
}
}

if (!function_exists('getSessionTimeoutMinutes')) {
function getSessionTimeoutMinutes(): int {
    $defSecs = defined('SESSION_LIFETIME') ? (int) SESSION_LIFETIME : 7200;
    $defMins = max(5, (int) round($defSecs / 60));
    return getPolicyInt('session_timeout_minutes', $defMins, 5, 1440);
}
}

if (!function_exists('getSessionTimeoutSeconds')) {
function getSessionTimeoutSeconds(): int {
    return getSessionTimeoutMinutes() * 60;
}
}

if (!function_exists('getRememberMeDays')) {
function getRememberMeDays(): int {
    $def = defined('REMEMBER_ME_DAYS') ? (int) REMEMBER_ME_DAYS : 30;
    return getPolicyInt('remember_me_days', $def, 1, 90);
}
}

if (!function_exists('getItemsPerPage')) {
function getItemsPerPage(): int {
    $def = defined('ITEMS_PER_PAGE') ? (int) ITEMS_PER_PAGE : 6;
    return getPolicyInt('items_per_page', $def, 4, 50);
}
}

if (!function_exists('getAdminItemsPerPage')) {
function getAdminItemsPerPage(): int {
    $def = defined('ADMIN_ITEMS_PER_PAGE') ? (int) ADMIN_ITEMS_PER_PAGE : 20;
    return getPolicyInt('admin_items_per_page', $def, 10, 100);
}
}

if (!function_exists('getAiRateLimitPerMin')) {
function getAiRateLimitPerMin(): int {
    return getPolicyInt('ai_rate_limit_per_min', 10, 2, 60);
}
}

if (!function_exists('getChatbotRateLimitPerMin')) {
function getChatbotRateLimitPerMin(): int {
    return getPolicyInt('chatbot_rate_limit_per_min', 30, 5, 120);
}
}

if (!function_exists('parsePhpIniSizeBytes')) {
function parsePhpIniSizeBytes(string $val): int {
    $clean = trim($val);
    if ($clean === '' || $clean === '-1' || $clean === '0') {
        return 0;
    }
    $num = (float) $clean;
    $unit = strtolower(substr($clean, -1));
    return match ($unit) {
        'g' => (int) ($num * 1024 * 1024 * 1024),
        'm' => (int) ($num * 1024 * 1024),
        'k' => (int) ($num * 1024),
        default => (int) $num,
    };
}
}

if (!function_exists('getServerPhpUploadInfo')) {
function getServerPhpUploadInfo(): array {
    $iniUpload = (string) (ini_get('upload_max_filesize') ?: '10M');
    $iniPost = (string) (ini_get('post_max_size') ?: '10M');
    $uBytes = parsePhpIniSizeBytes($iniUpload);
    $pBytes = parsePhpIniSizeBytes($iniPost);
    $ceilingConst = defined('MAX_FILE_UPLOAD_CEILING') ? (int) MAX_FILE_UPLOAD_CEILING : (10 * 1024 * 1024);

    $candidates = array_filter([$uBytes, $pBytes, $ceilingConst], static fn(int $b): bool => $b > 0);
    $effectiveBytes = min($candidates);

    return [
        'upload_max_filesize' => $iniUpload,
        'post_max_size'       => $iniPost,
        'effective_max_bytes' => $effectiveBytes,
        'effective_max_mb'    => max(1, (int) floor($effectiveBytes / (1024 * 1024))),
    ];
}
}

if (!function_exists('getMaxResumeMb')) {
function getMaxResumeMb(): int {
    $def = defined('MAX_RESUME_SIZE') ? max(1, (int) round(MAX_RESUME_SIZE / (1024 * 1024))) : 5;
    $mb = getPolicyInt('max_resume_mb', $def, 1, 20);
    $info = getServerPhpUploadInfo();
    return min($mb, max(1, $info['effective_max_mb']));
}
}

if (!function_exists('getMaxImageMb')) {
function getMaxImageMb(): int {
    $def = defined('MAX_IMAGE_SIZE') ? max(1, (int) round(MAX_IMAGE_SIZE / (1024 * 1024))) : 2;
    $mb = getPolicyInt('max_image_mb', $def, 1, 20);
    $info = getServerPhpUploadInfo();
    return min($mb, max(1, $info['effective_max_mb']));
}
}

if (!function_exists('getMaxDocMb')) {
function getMaxDocMb(): int {
    $def = defined('MAX_DOC_SIZE') ? max(1, (int) round(MAX_DOC_SIZE / (1024 * 1024))) : 5;
    $mb = getPolicyInt('max_doc_mb', $def, 1, 20);
    $info = getServerPhpUploadInfo();
    return min($mb, max(1, $info['effective_max_mb']));
}
}

if (!function_exists('getMaxResumeBytes')) {
function getMaxResumeBytes(): int {
    return getMaxResumeMb() * 1024 * 1024;
}
}

if (!function_exists('getMaxImageBytes')) {
function getMaxImageBytes(): int {
    return getMaxImageMb() * 1024 * 1024;
}
}

if (!function_exists('getMaxDocBytes')) {
function getMaxDocBytes(): int {
    return getMaxDocMb() * 1024 * 1024;
}
}

if (!function_exists('getAllowedUploadExtensions')) {
function getAllowedUploadExtensions(): array {
    $safeFloor = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp', 'ico'];
    $raw = trim((string) getSetting('allowed_upload_extensions', 'pdf,doc,docx,jpg,jpeg,png,webp'));
    if ($raw === '') {
        return ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'];
    }
    $parts = array_filter(array_map(static fn(string $s): string => strtolower(ltrim(trim($s), '.')), explode(',', $raw)));
    $allowed = array_values(array_unique(array_intersect($parts, $safeFloor)));
    return !empty($allowed) ? $allowed : ['pdf', 'jpg', 'jpeg', 'png'];
}
}

if (!function_exists('applyConfiguredTimezone')) {
function applyConfiguredTimezone(): string {
    $tz = trim((string) getSetting('site_timezone', 'Asia/Kolkata'));
    if ($tz === '' || !in_array($tz, DateTimeZone::listIdentifiers(), true)) {
        $tz = 'Asia/Kolkata';
    }
    date_default_timezone_set($tz);

    // Synchronize active MySQL session time_zone with PHP timezone across DST & custom timezones
    if (function_exists('getDB')) {
        try {
            $dt = new DateTimeImmutable('now', new DateTimeZone($tz));
            $offset = $dt->format('P'); // e.g. '+05:30', '-04:00'
            $db = getDB();
            if ($db instanceof PDO) {
                $stmt = $db->prepare("SET time_zone = ?");
                $stmt->execute([$offset]);
            }
        } catch (\Throwable $e) {
            error_log('applyConfiguredTimezone MySQL sync skipped: ' . $e->getMessage());
        }
    }

    return $tz;
}
}

