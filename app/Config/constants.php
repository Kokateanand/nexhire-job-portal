<?php
/**
 * NexHire - Application Constants
 */

// Centralized Environment Loader
require_once dirname(__DIR__) . '/Core/Env.php';
\App\Core\Env::load();

// Application Timezone (respect APP_TIMEZONE if configured & valid; fallback Asia/Kolkata)
$configuredTz = trim((string) env('APP_TIMEZONE', 'Asia/Kolkata'));
if ($configuredTz === '' || !in_array($configuredTz, timezone_identifiers_list(), true)) {
    $configuredTz = 'Asia/Kolkata';
}
if (!defined('APP_TIMEZONE')) define('APP_TIMEZONE', $configuredTz);
date_default_timezone_set($configuredTz);

// App Info
if (!defined('APP_NAME')) define('APP_NAME', 'NexHire');
if (!defined('APP_TAGLINE')) define('APP_TAGLINE', 'Your Next Career Starts Here');
if (!defined('APP_VERSION')) define('APP_VERSION', '2.2.4');

// Environment — read from .env; default to production-safe values
$rawEnv = (string) env('APP_ENV', defined('APP_ENV') ? APP_ENV : 'production');
$isProdEnv = in_array(strtolower($rawEnv), ['production', 'prod', 'live'], true);
$appEnv = $isProdEnv ? 'production' : $rawEnv;

// Debug Mode Enforcement: Strictly and unconditionally disabled in production
// Visitors will never see stack traces, debug pages, or verbose internal error messages
$appDebug = $isProdEnv ? false : filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN);

if (!defined('APP_ENV')) define('APP_ENV', $appEnv);
if (!defined('APP_DEBUG')) define('APP_DEBUG', $appDebug);

// In production, suppress browser/stdout error display while keeping error_reporting active for server logs
if ($isProdEnv) {
    error_reporting(E_ALL & ~E_DEPRECATED);
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('html_errors', '0');
    ini_set('log_errors', '1');
    if (empty((string) ini_get('error_log'))) {
        $prodLogDir = dirname(__DIR__, 2) . '/writable/logs';
        if (!is_dir($prodLogDir)) {
            set_error_handler(static fn (): bool => true);
            try {
                is_dir($prodLogDir) || mkdir($prodLogDir, 0755, true);
            } finally {
                restore_error_handler();
            }
        }
        ini_set('error_log', $prodLogDir . '/php_errors.log');
    }
}

// In production, strictly enforce strong, non-default APP_KEY & JWT_SECRET (exempt pre-install setup wizard boot)
$rawKey = (string) env('APP_KEY', defined('APP_KEY') ? APP_KEY : '');
$isPlaceholderKey = ($rawKey === 'change_this_to_cryptographically_secure_random_64_char_hex_string');
$isInstallerBoot = defined('NEXHIRE_INSTALLER_ACTIVE') && NEXHIRE_INSTALLER_ACTIVE === true;

if (!defined('APP_KEY') && !empty($rawKey) && !($isInstallerBoot && $isPlaceholderKey)) {
    if (!defined('APP_KEY')) define('APP_KEY', $rawKey);
}
$rawJwtSecret = (string) env('JWT_SECRET', defined('JWT_SECRET') ? JWT_SECRET : '');
$isPlaceholderJwt = ($rawJwtSecret === 'change_this_to_cryptographically_secure_random_64_char_hex_string');
if (!defined('JWT_SECRET') && !empty($rawJwtSecret) && !($isInstallerBoot && $isPlaceholderJwt)) {
    if (!defined('JWT_SECRET')) define('JWT_SECRET', $rawJwtSecret);
}
if ($appEnv === 'production' && !$isInstallerBoot) {
    if (empty($rawKey) || strlen($rawKey) < 32 || $isPlaceholderKey) {
        throw new RuntimeException("Security Configuration Error: In production environment, APP_KEY must be configured with at least 32 characters of high-entropy key material.");
    }
    if (!empty($rawJwtSecret) && (strlen($rawJwtSecret) < 32 || $isPlaceholderJwt)) {
        throw new RuntimeException("Security Configuration Error: In production environment, JWT_SECRET must be configured with at least 32 characters of high-entropy key material.");
    }
}

// Cryptographic Per-Request CSP Nonce
if (!defined('CSP_NONCE')) {
    if (!defined('CSP_NONCE')) define('CSP_NONCE', base64_encode(random_bytes(16)));
}

// Paths
if (!defined('ROOT_PATH')) define('ROOT_PATH', dirname(__DIR__, 2));
if (!defined('APP_PATH')) define('APP_PATH', ROOT_PATH . '/app');
if (!defined('PUBLIC_PATH')) define('PUBLIC_PATH', ROOT_PATH . '/public');
if (!defined('VIEWS_PATH')) define('VIEWS_PATH', APP_PATH . '/Views');
if (!defined('UPLOAD_PATH')) define('UPLOAD_PATH', PUBLIC_PATH . '/uploads');

// Base URL & HTTPS Detection (supports Cloudflare, Hostinger Reverse Proxies, and Load Balancers)
$host = $_SERVER['HTTP_HOST'] ?? '';
$isLocalHost = !empty($host) && (str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1'));
$isHttpsRequest = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    || (isset($_SERVER['HTTP_CF_VISITOR']) && str_contains($_SERVER['HTTP_CF_VISITOR'], 'https'))
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (defined('APP_ENV') && APP_ENV === 'production' && !$isLocalHost);

if (!defined('COOKIE_SECURE')) {
    if (!defined('COOKIE_SECURE')) define('COOKIE_SECURE', $isHttpsRequest);
}
if (!defined('COOKIE_HTTPONLY')) {
    if (!defined('COOKIE_HTTPONLY')) define('COOKIE_HTTPONLY', true);
}
if (!defined('COOKIE_SAMESITE')) {
    if (!defined('COOKIE_SAMESITE')) define('COOKIE_SAMESITE', 'Lax');
}
$protocol = $isHttpsRequest ? 'https' : 'http';
$_appUrlFromEnv = (string) (env('APP_URL') ?: env('BASE_URL', ''));

if ($isLocalHost) {
    $rawScript = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    if (php_sapi_name() === 'cli-server' && !str_ends_with($rawScript, '.php')) {
        $scriptDir = '';
    } else {
        $scriptDir = str_replace('\\', '/', dirname($rawScript));
    }
    if (preg_match('#^[A-Za-z]:#', $scriptDir) || !str_starts_with($scriptDir, '/')) {
        $scriptDir = '';
    }
    $scriptDir = ($scriptDir === '/' || $scriptDir === '.') ? '' : rtrim($scriptDir, '/');
    if (!defined('BASE_URL')) define('BASE_URL', $protocol . '://' . $host . $scriptDir);
} elseif (!empty($_appUrlFromEnv)) {
    if (!defined('BASE_URL')) define('BASE_URL', rtrim($_appUrlFromEnv, '/'));
} elseif (!empty($host) && preg_match('/^[a-zA-Z0-9.\-:]+$/', $host)) {
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    if (preg_match('#^[A-Za-z]:#', $scriptDir) || !str_starts_with($scriptDir, '/')) {
        $scriptDir = '';
    }
    $scriptDir = ($scriptDir === '/' || $scriptDir === '.') ? '' : rtrim($scriptDir, '/');
    if (!defined('BASE_URL')) define('BASE_URL', $protocol . '://' . $host . $scriptDir);
} else {
    if (!defined('BASE_URL')) define('BASE_URL', 'http://localhost:8000');
}

// CDN Configuration (Cloudflare / Hostinger CDN / External Static Asset Storage)
if (!defined('CDN_URL')) {
    $_cdnUrlFromEnv = (string) env('CDN_URL', '');
    if (!defined('CDN_URL')) define('CDN_URL', !empty($_cdnUrlFromEnv) ? rtrim($_cdnUrlFromEnv, '/') : '');
}

$staticBaseUrl = (!empty(CDN_URL)) ? CDN_URL : BASE_URL;
if (!defined('ASSETS_URL')) define('ASSETS_URL', $staticBaseUrl . '/css');
if (!defined('JS_URL')) define('JS_URL', $staticBaseUrl . '/js');
if (!defined('IMAGES_URL')) define('IMAGES_URL', $staticBaseUrl . '/images');
if (!defined('UPLOADS_URL')) define('UPLOADS_URL', BASE_URL . '/uploads'); // Uploads remain on origin to preserve private file ACLs

// Asset Minification Selection (Automatically prefer minified CSS/JS in production & high-performance environments)
if (!defined('PREFER_MINIFIED_ASSETS')) {
    define('PREFER_MINIFIED_ASSETS', (bool) env('PREFER_MINIFIED_ASSETS', true));
}

// User Roles
if (!defined('ROLE_JOBSEEKER')) define('ROLE_JOBSEEKER', 'jobseeker');
if (!defined('ROLE_RECRUITER')) define('ROLE_RECRUITER', 'recruiter');
if (!defined('ROLE_ADMIN')) define('ROLE_ADMIN', 'admin');

// User Account Statuses
if (!defined('USER_STATUS_ACTIVE')) define('USER_STATUS_ACTIVE', 'active');
if (!defined('USER_STATUS_SUSPENDED')) define('USER_STATUS_SUSPENDED', 'suspended');
if (!defined('USER_STATUS_BANNED')) define('USER_STATUS_BANNED', 'banned');
if (!defined('USER_STATUS_DELETED')) define('USER_STATUS_DELETED', 'deleted');
if (!defined('USER_STATUS_UNVERIFIED')) define('USER_STATUS_UNVERIFIED', 'unverified');
if (!defined('USER_STATUS_PENDING')) define('USER_STATUS_PENDING', 'pending');
if (!defined('USER_STATUS_PENDING_VERIFICATION')) define('USER_STATUS_PENDING_VERIFICATION', 'pending_verification');

// Company & Recruiter KYC Verification Statuses
if (!defined('KYC_STATUS_PENDING')) define('KYC_STATUS_PENDING', 'pending');
if (!defined('KYC_STATUS_VERIFIED')) define('KYC_STATUS_VERIFIED', 'verified');
if (!defined('KYC_STATUS_REJECTED')) define('KYC_STATUS_REJECTED', 'rejected');

// Application Statuses
if (!defined('APP_STATUS_APPLIED')) define('APP_STATUS_APPLIED', 'applied');
if (!defined('APP_STATUS_UNDER_REVIEW')) define('APP_STATUS_UNDER_REVIEW', 'under_review');
if (!defined('APP_STATUS_SHORTLISTED')) define('APP_STATUS_SHORTLISTED', 'shortlisted');
if (!defined('APP_STATUS_INTERVIEW')) define('APP_STATUS_INTERVIEW', 'interview');
if (!defined('APP_STATUS_OFFERED')) define('APP_STATUS_OFFERED', 'offered');
if (!defined('APP_STATUS_REJECTED')) define('APP_STATUS_REJECTED', 'rejected');
if (!defined('APP_STATUS_WITHDRAWN')) define('APP_STATUS_WITHDRAWN', 'withdrawn');
if (!defined('APP_STATUS_SELECTED')) define('APP_STATUS_SELECTED', 'selected');
if (!defined('APP_STATUS_HIRED')) define('APP_STATUS_HIRED', 'hired');
if (!defined('APP_STATUS_JOINED')) define('APP_STATUS_JOINED', 'joined');

// Job Statuses
if (!defined('JOB_STATUS_DRAFT')) define('JOB_STATUS_DRAFT', 'draft');
if (!defined('JOB_STATUS_ACTIVE')) define('JOB_STATUS_ACTIVE', 'active');
if (!defined('JOB_STATUS_PAUSED')) define('JOB_STATUS_PAUSED', 'paused');
if (!defined('JOB_STATUS_EXPIRED')) define('JOB_STATUS_EXPIRED', 'expired');
if (!defined('JOB_STATUS_CLOSED')) define('JOB_STATUS_CLOSED', 'closed');

// File Upload Limits
if (!defined('MAX_RESUME_SIZE')) define('MAX_RESUME_SIZE', 5 * 1024 * 1024); // 5MB
if (!defined('MAX_IMAGE_SIZE')) define('MAX_IMAGE_SIZE', 2 * 1024 * 1024);  // 2MB
if (!defined('MAX_AVATAR_SIZE')) define('MAX_AVATAR_SIZE', 2 * 1024 * 1024); // 2MB
if (!defined('MAX_LOGO_SIZE')) define('MAX_LOGO_SIZE', 2 * 1024 * 1024);     // 2MB
if (!defined('MAX_DOC_SIZE')) define('MAX_DOC_SIZE', 5 * 1024 * 1024);       // 5MB
if (!defined('MAX_FILE_UPLOAD_CEILING')) define('MAX_FILE_UPLOAD_CEILING', 10 * 1024 * 1024); // 10MB
if (!defined('ALLOWED_RESUME_TYPES')) define('ALLOWED_RESUME_TYPES', ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
if (!defined('ALLOWED_IMAGE_TYPES')) define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/webp', 'image/x-icon', 'image/vnd.microsoft.icon']);
if (!defined('ALLOWED_RESUME_EXTENSIONS')) define('ALLOWED_RESUME_EXTENSIONS', ['pdf', 'doc', 'docx']);
if (!defined('ALLOWED_IMAGE_EXTENSIONS')) define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp', 'ico']);

// Security
if (!defined('OTP_EXPIRY_MINUTES')) define('OTP_EXPIRY_MINUTES', 10);
if (!defined('OTP_LENGTH')) define('OTP_LENGTH', 6);
if (!defined('MAX_LOGIN_ATTEMPTS')) define('MAX_LOGIN_ATTEMPTS', 5);
if (!defined('LOCKOUT_DURATION_MINUTES')) define('LOCKOUT_DURATION_MINUTES', 15);
if (!defined('CSRF_TOKEN_NAME')) define('CSRF_TOKEN_NAME', '_csrf_token');
if (!defined('SESSION_NAME')) {
    if (!defined('SESSION_NAME')) define('SESSION_NAME', (string)env('SESSION_NAME', 'nexhire_session'));
}
if (!defined('SESSION_LIFETIME')) {
    $_envLifetime = env('SESSION_LIFETIME');
    if (!empty($_envLifetime)) {
        $_envLifetime = (int)$_envLifetime;
        $_lifetimeSecs = ($_envLifetime <= 1440) ? ($_envLifetime * 60) : $_envLifetime;
    } else {
        $_lifetimeSecs = 7200; // 2 hours in seconds
    }
    if (!defined('SESSION_LIFETIME')) define('SESSION_LIFETIME', $_lifetimeSecs);
}
if (!defined('REMEMBER_ME_DAYS')) define('REMEMBER_ME_DAYS', 30);

// Pagination
if (!defined('ITEMS_PER_PAGE')) define('ITEMS_PER_PAGE', 6);
if (!defined('ADMIN_ITEMS_PER_PAGE')) define('ADMIN_ITEMS_PER_PAGE', 20);

// Supported Languages & Default Currency Fallback
if (!defined('SUPPORTED_LANGUAGES')) define('SUPPORTED_LANGUAGES', ['en' => 'English']);
if (!defined('DEFAULT_LANGUAGE')) define('DEFAULT_LANGUAGE', 'en');
if (!defined('DEFAULT_CURRENCY_CODE')) define('DEFAULT_CURRENCY_CODE', 'INR');
if (!defined('DEFAULT_CURRENCY_SYMBOL')) define('DEFAULT_CURRENCY_SYMBOL', '₹');

// High-Scale In-Memory Redis Session Clustering (Engineered for 50L+ Users)
if (!defined('REDIS_ENABLED')) define('REDIS_ENABLED', (bool) env('REDIS_ENABLED', false));
if (!defined('REDIS_HOST')) define('REDIS_HOST', (string) env('REDIS_HOST', '127.0.0.1'));
if (!defined('REDIS_PORT')) define('REDIS_PORT', (int) env('REDIS_PORT', 6379));
if (!defined('REDIS_PASSWORD')) define('REDIS_PASSWORD', env('REDIS_PASSWORD') ?? env('REDIS_PASS') ?? null);

