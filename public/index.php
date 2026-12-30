<?php
/**
 * NexHire - Entry Point
 * All HTTP requests are routed through this file
 */

// High-resolution request benchmark timer
$reqStartTime = microtime(true);

// Fail-closed security default: Disable error display before anything else runs
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('html_errors', '0');
ini_set('log_errors', '1');

$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

// Fast-path benign static assets in PHP built-in dev server before heavy PHP bootstrap
// Sensitive files, source maps, private upload buckets, core folders, dynamic SEO endpoints, and .php scripts fall through to full security enforcement below
if (php_sapi_name() === 'cli-server' && is_string($reqPath)) {
    $isAdminBackupRoute = preg_match('#^/admin/maintenance/backups/(download|inspect)(/[^/]+)?$#', $reqPath) === 1;
    $isSensitivePath = !$isAdminBackupRoute && preg_match('#(^|/)(\.git|\.env(\.[a-z0-9_.-]+)?|\.user\.ini|\.htaccess|\.htpasswd|composer\.(json|lock)|package(-lock)?\.json|phpunit\.xml|version_metadata\.json|.*\.(map|sql|dump|sqlite|db|bak|backup|old|orig|save|swp|zip|tar|gz|rar|7z|log|ini|conf|key|pem|cert|sh|bat|cmd|ps1|yml|yaml))($|/)#i', $reqPath) === 1;
    $isProtectedDir = !str_starts_with($reqPath, '/vendor/fontawesome/') && preg_match('#(^|/)(app|vendor|database|writable|scratch|tests|hostinger_live|version|bin|qa-report)(/|$)#i', $reqPath) === 1;
    $isPrivateUpload = preg_match('#^/uploads/(resumes|documents|kyc|reports|screenshots)(/|$)#i', $reqPath) === 1;
    $isDynamicSeo = preg_match('#^/(robots\.txt|(\.well-known/)?llms\.txt|sitemap(-[a-z-]+)?\.xml|site\.webmanifest|manifest\.json)$#i', $reqPath) === 1;
    $isPhpFile = preg_match('/\.php$/i', $reqPath) === 1;

    if (!$isSensitivePath && !$isProtectedDir && !$isPrivateUpload && !$isDynamicSeo && !$isPhpFile) {
        $file = realpath(__DIR__ . $reqPath);
        $publicRoot = realpath(__DIR__);
        if ($file && $publicRoot && str_starts_with($file, $publicRoot) && is_file($file)) {
            return false;
        }
    }
}

// Early HTTPS & canonical non-www 301 redirect check (single hop, exempt localhost/127.0.0.1)
require_once __DIR__ . '/../app/Core/SecurityHeaders.php';
$hostHeader = $_SERVER['HTTP_HOST'] ?? '';
$isLocalRequest = empty($hostHeader) || str_starts_with($hostHeader, 'localhost') || str_starts_with($hostHeader, '127.0.0.1');
if (!$isLocalRequest && php_sapi_name() !== 'cli') {
    $isHttpsReq = \App\Core\SecurityHeaders::isHttps();
    $targetHost = $hostHeader;
    $needsRedirect = !$isHttpsReq;
    if (stripos($hostHeader, 'www.') === 0) {
        $targetHost = substr($hostHeader, 4);
        $needsRedirect = true;
    }
    if ($needsRedirect) {
        if (!headers_sent()) {
            header('Location: https://' . $targetHost . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        }
        exit;
    }
}

// Security: Block direct requests to sensitive files, dotfiles, dumps, backups, source maps, and configs (CWE-200 / CWE-540)
$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$isAdminBackupMvcRoute = is_string($reqPath) && preg_match('#^/admin/maintenance/backups/(download|inspect)(/[^/]+)?$#', $reqPath) === 1;
if (is_string($reqPath) && !$isAdminBackupMvcRoute && preg_match('#(^|/)(\.git|\.env(\.[a-z0-9_.-]+)?|\.user\.ini|\.htaccess|\.htpasswd|composer\.(json|lock)|package(-lock)?\.json|phpunit\.xml|version_metadata\.json|.*\.(map|sql|dump|sqlite|db|bak|backup|old|orig|save|swp|zip|tar|gz|rar|7z|log|ini|conf|key|pem|cert|sh|bat|cmd|ps1|yml|yaml))($|/)#i', $reqPath)) {
    if (file_exists(__DIR__ . '/../app/Config/constants.php')) require_once __DIR__ . '/../app/Config/constants.php';
    if (file_exists(__DIR__ . '/../app/Core/helpers.php')) require_once __DIR__ . '/../app/Core/helpers.php';
    if (file_exists(__DIR__ . '/../app/Config/database.php')) require_once __DIR__ . '/../app/Config/database.php';
    if (file_exists(__DIR__ . '/../app/Services/AuditService.php')) require_once __DIR__ . '/../app/Services/AuditService.php';
    if (class_exists('App\\Services\\AuditService')) {
        \App\Services\AuditService::logForbidden($reqPath, 'Blocked direct access to sensitive file');
    }
    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: default-src 'none'");
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header_remove('SourceMap');
        header_remove('X-SourceMap');
    }
    echo 'Forbidden: Access to sensitive file is prohibited.';
    exit;
}

// Security: Block path traversal and direct access to protected core directories
if (is_string($reqPath) && !str_starts_with($reqPath, '/vendor/fontawesome/') && preg_match('#(^|/)(app|vendor|database|writable|scratch|tests|hostinger_live|version|bin|qa-report)(/|$)#i', $reqPath)) {
    if (file_exists(__DIR__ . '/../app/Config/constants.php')) require_once __DIR__ . '/../app/Config/constants.php';
    if (file_exists(__DIR__ . '/../app/Core/helpers.php')) require_once __DIR__ . '/../app/Core/helpers.php';
    if (file_exists(__DIR__ . '/../app/Config/database.php')) require_once __DIR__ . '/../app/Config/database.php';
    if (file_exists(__DIR__ . '/../app/Services/AuditService.php')) require_once __DIR__ . '/../app/Services/AuditService.php';
    if (class_exists('App\\Services\\AuditService')) {
        \App\Services\AuditService::logForbidden($reqPath, 'Blocked direct access to protected application directory');
    }
    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: default-src 'none'");
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
    echo 'Forbidden: Direct access to protected application directory is denied.';
    exit;
}

// Security: Block all source map requests immediately with HTTP 404 (CWE-540)
if (is_string($reqPath) && preg_match('/\.map(\.js|\.css)?$/i', $reqPath)) {
    if (!headers_sent()) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: default-src 'none'");
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header_remove('SourceMap');
        header_remove('X-SourceMap');
    }
    echo 'Not Found';
    exit;
}

// Security: Block direct HTTP access to private storage buckets (resumes, documents, kyc, reports, screenshots)
if (is_string($reqPath) && preg_match('#^/uploads/(resumes|documents|kyc|reports|screenshots)(/|$)#i', $reqPath)) {
    if (file_exists(__DIR__ . '/../app/Config/constants.php')) require_once __DIR__ . '/../app/Config/constants.php';
    if (file_exists(__DIR__ . '/../app/Core/helpers.php')) require_once __DIR__ . '/../app/Core/helpers.php';
    if (file_exists(__DIR__ . '/../app/Config/database.php')) require_once __DIR__ . '/../app/Config/database.php';
    if (file_exists(__DIR__ . '/../app/Services/AuditService.php')) require_once __DIR__ . '/../app/Services/AuditService.php';
    if (class_exists('App\\Services\\AuditService')) {
        \App\Services\AuditService::logForbidden($reqPath, 'Blocked direct access to private storage bucket');
    }
    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: default-src 'none'");
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
    echo 'Forbidden: Direct access to private storage is denied. Use signed expiring URLs.';
    exit;
}

// Route static files directly if using PHP built-in web server (excluding .map, sensitive configs, dynamic SEO endpoints, and extra .php scripts)
if (php_sapi_name() === 'cli-server') {
    if (is_string($reqPath)) {
        // Canonical 301 parity with public/.htaccess for /index.php, *.php, and trailing slashes (GET/HEAD only)
        $reqMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (in_array($reqMethod, ['GET', 'HEAD'], true)) {
            $qs = (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '') ? ('?' . $_SERVER['QUERY_STRING']) : '';
            if (strtolower($reqPath) === '/index.php') {
                header('Location: /' . $qs, true, 301);
                exit;
            }
            if (preg_match('#^/(.+)\.php$#i', $reqPath, $phpM) && !is_file(__DIR__ . $reqPath)) {
                header('Location: /' . $phpM[1] . $qs, true, 301);
                exit;
            }
            if ($reqPath !== '/' && str_ends_with($reqPath, '/') && !preg_match('#^/install(?:/|$)#i', $reqPath) && !is_dir(__DIR__ . $reqPath)) {
                $trimmedPath = rtrim($reqPath, '/') ?: '/';
                header('Location: ' . $trimmedPath . $qs, true, 301);
                exit;
            }
        }
        if (strtolower($reqPath) !== '/manifest.json' && !$isAdminBackupMvcRoute && preg_match('/\.(map|env|sql|git|log|ini|yml|yaml|json|lock|sh|bak)$/i', $reqPath)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Not Found';
            exit;
        }
        $dynamicSeoPaths = preg_match('#^/(robots\.txt|(\.well-known/)?llms\.txt|sitemap(-[a-z-]+)?\.xml|site\.webmanifest|manifest\.json)$#i', $reqPath) === 1;
        $isExtraPhp = preg_match('/\.php$/i', $reqPath) === 1 && strtolower($reqPath) !== '/index.php';
        $file = realpath(__DIR__ . $reqPath);
        $publicRoot = realpath(__DIR__);
        if (!$dynamicSeoPaths && !$isExtraPhp && $file && $publicRoot && str_starts_with($file, $publicRoot) && is_file($file)) {
            return false;
        }
    }
}

// Pre-boot self-locking Web Installer interceptor (/install or first-time fresh upload without .env)
$instRootDir = dirname(__DIR__);
$instReqPath = is_string($reqPath) ? ('/' . ltrim($reqPath, '/')) : '/';
$instReqLower = strtolower($instReqPath);
$isInstallRoute = ($instReqLower === '/install' || str_starts_with($instReqLower, '/install/'));
$lockMissing = !is_file($instRootDir . '/writable/installed.lock');
$envMissing = !is_file($instRootDir . '/.env');

if ($isInstallRoute || ($envMissing && $lockMissing)) {
    require_once $instRootDir . '/app/Services/InstallerService.php';
    require_once $instRootDir . '/app/Controllers/InstallController.php';
    $instCtrl = new InstallController($instRootDir);
    if (!\App\Services\InstallerService::isInstalled($instRootDir)) {
        if (!defined('NEXHIRE_INSTALLER_ACTIVE')) {
            define('NEXHIRE_INSTALLER_ACTIVE', true);
        }
        if (!$isInstallRoute) {
            if (!headers_sent()) {
                header('Location: /install', true, 302);
            }
            exit;
        }
        $cleanInstPath = rtrim($instReqLower, '/') ?: '/install';
        if ($cleanInstPath === '/install/test-db') {
            $instCtrl->testDb();
        } elseif ($cleanInstPath === '/install/test-email') {
            $instCtrl->testEmail();
        } elseif ($cleanInstPath === '/install/setup') {
            $instCtrl->setup();
        } elseif ($cleanInstPath === '/install') {
            $instCtrl->index();
        } else {
            $instCtrl->notFound();
        }
        exit;
    }
    if ($isInstallRoute) {
        $instCtrl->denyIfInstalled($instReqPath);
        exit;
    }
}

// Core constants + early anonymous guest PageCache (serves public GET pages before helpers/DB/router load)
require_once __DIR__ . '/../app/Config/constants.php';
require_once APP_PATH . '/Core/PageCache.php';
if (class_exists('PageCache', false)) {
    PageCache::tryServeEarly($reqStartTime);
}

// Full runtime bootstrap for cache misses & authenticated/API requests
require_once APP_PATH . '/Core/helpers.php';
require_once APP_PATH . '/Config/database.php';

if (function_exists('applyConfiguredTimezone')) {
    applyConfiguredTimezone();
}

// Emit baseline security headers early (Content-Security-Policy, X-Frame-Options, Strict-Transport-Security)
\App\Core\SecurityHeaders::send();

// Register centralized Error & Exception Handler (CWE-209 / CWE-532 compliant)
require_once APP_PATH . '/Core/ErrorHandler.php';
\App\Core\ErrorHandler::register();

$isProduction = (defined('APP_ENV') && in_array(strtolower(APP_ENV), ['production', 'prod', 'live'], true)) || (defined('APP_DEBUG') && APP_DEBUG === false);

set_exception_handler(function (Throwable $e) use ($isProduction) {
    if (class_exists('\\App\\Core\\ErrorHandler')) {
        \App\Core\ErrorHandler::handleException($e);
        return;
    }
    if (!$isProduction && defined('APP_DEBUG') && APP_DEBUG) {
        echo '<h1>Exception: ' . htmlspecialchars($e->getMessage()) . '</h1>';
        echo '<pre>' . htmlspecialchars($e->getTraceAsString()) . '</pre>';
    } else {
        http_response_code(500);
        $viewsPath = defined('VIEWS_PATH') ? VIEWS_PATH : dirname(__DIR__) . '/app/Views';
        $err500 = $viewsPath . '/errors/500.php';
        if (file_exists($err500)) {
            require $err500;
        } else {
            echo '500 - Internal Server Error';
        }
    }
    exit;
});

set_error_handler(function ($severity, $message, $file, int $line) use ($isProduction) {
    if (class_exists('\\App\\Core\\ErrorHandler')) {
        return \App\Core\ErrorHandler::handleError($severity, $message, $file, $line);
    }
    return true;
});

register_shutdown_function(function () use ($isProduction) {
    if (class_exists('\\App\\Core\\ErrorHandler')) {
        \App\Core\ErrorHandler::handleShutdown();
        return;
    }
});

// Enable transparent gzip compression on dynamic responses when not already handled
if (
    PHP_SAPI !== 'cli'
    && !headers_sent()
    && !ini_get('zlib.output_compression')
    && extension_loaded('zlib')
    && str_contains((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip')
    && !str_starts_with((string)$reqPath, '/api/realtime/stream')
    && !str_contains((string)$reqPath, '/export')
) {
    ob_start('ob_gzhandler');
}

// Core runtime classes (Services, Models, Contracts & Composer vendor packages autoload on demand)
require_once APP_PATH . '/Core/Session.php';
require_once APP_PATH . '/Core/Lang.php';
require_once APP_PATH . '/Core/Router.php';
require_once APP_PATH . '/Core/Controller.php';
require_once APP_PATH . '/Core/Model.php';
require_once APP_PATH . '/Core/Cache.php';
require_once APP_PATH . '/Core/Validator.php';

// Load & run application
require_once APP_PATH . '/Core/App.php';

$GLOBALS['app'] = new App();
$GLOBALS['app']->run();

if (!headers_sent()) {
    header('X-Response-Time: ' . round((microtime(true) - $reqStartTime) * 1000, 2) . 'ms');
}
