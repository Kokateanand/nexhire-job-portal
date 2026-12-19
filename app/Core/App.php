<?php
/**
 * NexHire - Application Bootstrap
 * Front controller that initializes all core components
 */

class App {
    protected Router $router;
    
    public function __construct() {
        // Enforce HTTPS redirect for non-secure requests on non-local hosts
        $this->enforceHttps();

        // Start session ONLY lazily on demand (never for bots, webhooks, APIs, or anonymous public GET pages)
        if (Session::shouldStartSessionForRequest()) {
            Session::start();
        }

        // Apply admin-configured portal timezone dynamically for all request timestamps
        if (function_exists('applyConfiguredTimezone')) {
            applyConfiguredTimezone();
        }

        // Initialize UTM tracking only when tracking query params or active session exist
        if (class_exists('UtmTrackingService') && (!empty($_GET) || Session::isActive())) {
            UtmTrackingService::init();
        }
        // Capture referral code globally (?ref=CODE) regardless of landing route when enabled
        if (PHP_SAPI !== 'cli' && !empty($_GET['ref']) && class_exists('ReferralService') && ReferralService::isEnabled()) {
            ReferralService::captureIncomingReferral((string)$_GET['ref']);
        }
        
        // Auto-authenticate via Remember-Me token ONLY when Remember-Me cookie exists and session isn't already logged in
        if (!empty($_COOKIE['nexhire_remember'])) {
            $this->authenticateRememberToken();
        }
        
        // Initialize Validator session flash data
        Validator::init();
        
        // Set security headers
        $this->setSecurityHeaders();
        
        // Initialize language
        Lang::init();
        
        // Initialize router
        $this->router = new Router();
        
        // Load routes
        require_once APP_PATH . '/Config/routes.php';
    }
    
    /**
     * Run the application
     */
    public function run(): void {
        try {
            $this->checkMaintenanceMode();

            $reqMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            $reqPath   = '/' . trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
            $isNonGetOrApi = ($reqMethod !== 'GET' && $reqMethod !== 'HEAD') || str_starts_with($reqPath, '/api/') || str_starts_with($reqPath, '/webhook');

            // 1. Intercept active 301/302 redirects before routing (GET/HEAD web routes only)
            if (!$isNonGetOrApi) {
                if (!class_exists('SeoService', false) && file_exists(__DIR__ . '/SeoService.php')) {
                    require_once __DIR__ . '/SeoService.php';
                }
                if (class_exists('SeoService', false)) {
                    SeoService::handleRedirects();

                    // 2. Register non-blocking search engine & AI bot tracker on shutdown
                    if (PHP_SAPI !== 'cli') {
                        register_shutdown_function(['SeoService', 'recordBotVisit']);
                    }
                }
            }

            $pageCachePolicy = class_exists('PageCache', false) ? PageCache::shouldCaptureCurrentRequest() : null;
            if ($pageCachePolicy !== null) {
                $captureNonce = function_exists('cspNonce') ? cspNonce() : '';
                $captureCsrf = function_exists('csrf_token') ? csrf_token() : '';
                ob_start();
                $this->router->dispatch();
                $capturedHtml = (string) ob_get_clean();
                PageCache::storeIfCacheable($pageCachePolicy, $capturedHtml, $captureNonce, $captureCsrf);
                if (!headers_sent()) {
                    header('X-Page-Cache: MISS');
                }
                echo $capturedHtml;
            } else {
                $this->router->dispatch();
            }
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }
    
    /**
     * Get the router instance
     */
    public function getRouter(): Router {
        return $this->router;
    }
    
    /**
     * Check if site is currently under maintenance mode (e.g. during database restore).
     * Non-admin visitors receive clean 503 "Back Soon" page while admin sessions continue smoothly.
    /**
     * Determine whether the current request/session is permitted while Maintenance Mode is active.
     * Prevents admin lock-out by allowing active admin sessions (via user_role) and admin login URLs.
     */
    public static function isRequestExemptFromMaintenance(?string $requestUri = null): bool {
        if (class_exists('Session') && (Session::isRole(ROLE_ADMIN) || Session::get('user_role') === ROLE_ADMIN || Session::get('role') === ROLE_ADMIN)) {
            return true;
        }

        $uriPath = (string)(parse_url($requestUri ?? ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        $basePath = defined('BASE_URL') ? (string)(parse_url(BASE_URL, PHP_URL_PATH) ?: '') : '';
        if ($basePath !== '' && $basePath !== '/' && str_starts_with($uriPath, rtrim($basePath, '/'))) {
            $uriPath = substr($uriPath, strlen(rtrim($basePath, '/')));
        }
        $uriPath = '/' . ltrim($uriPath, '/');

        $adminLoginSlug = function_exists('getSetting') ? ltrim((string)getSetting('admin_login_path', 'admin-login'), '/') : 'admin-login';
        $exemptPrefixes = [
            '/' . $adminLoginSlug,
            '/admin-login',
            '/login/2fa',
            '/logout',
            '/health',
        ];
        foreach ($exemptPrefixes as $prefix) {
            if ($uriPath === $prefix || str_starts_with($uriPath, rtrim($prefix, '/') . '/')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Enforce global site Maintenance Mode cleanly and uniformly.
     * Non-admin visitors receive clean 503 "Back Soon" page while admin sessions & admin login continue smoothly.
     */
    private function checkMaintenanceMode(): void {
        if (php_sapi_name() === 'cli' || (defined('TESTING') && TESTING === true)) {
            return;
        }

        $flagFile = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/writable/maintenance.flag';
        if (!file_exists($flagFile)) {
            return;
        }

        // Allow active admin session or admin login flow to bypass maintenance lockout
        if (self::isRequestExemptFromMaintenance()) {
            return;
        }

        if (!headers_sent()) {
            http_response_code(503);
            header('Retry-After: 60');
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }

        $viewsPath = defined('VIEWS_PATH') ? VIEWS_PATH : dirname(__DIR__) . '/Views';
        $maintenanceView = $viewsPath . '/errors/maintenance.php';
        if (file_exists($maintenanceView)) {
            require $maintenanceView;
        } else {
            echo '<!DOCTYPE html><html><head><title>System Maintenance</title></head><body><h1>Maintenance in progress. Back shortly.</h1></body></html>';
        }
        exit;
    }

    /**
     * Enforce HTTPS: Redirect HTTP requests to HTTPS with 301 Permanent Redirect
     */
    private function enforceHttps(): void {
        if (php_sapi_name() === 'cli' || (defined('TESTING') && TESTING === true)) {
            return;
        }

        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (empty($host) || (function_exists('isLocalhost') && isLocalhost())) {
            return;
        }
        if (str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1')) {
            return;
        }

        $isSecure = function_exists('isHttps') ? isHttps() : (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (isset($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
            || (isset($_SERVER['HTTP_CF_VISITOR']) && str_contains($_SERVER['HTTP_CF_VISITOR'], 'https'))
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        );

        if (!$isSecure) {
            $uri = $_SERVER['REQUEST_URI'] ?? '/';
            $httpsUrl = 'https://' . $host . $uri;
            if (!headers_sent()) {
                header('Location: ' . $httpsUrl, true, 301);
                header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
            }
            exit;
        }
    }

    /**
     * Set security headers (Delegated to centralized SecurityHeaders engine)
     */
    private function setSecurityHeaders(): void {
        require_once APP_PATH . '/Core/SecurityHeaders.php';
        \App\Core\SecurityHeaders::send();

        // Cache Control: Protect all dynamic, authenticated, and session-dependent pages from intermediate/CDN caching
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $requestPath = parse_url($uri, PHP_URL_PATH) ?? '/';
        $staticCacheablePaths = [
            '/about', '/privacy', '/privacy-policy', '/terms', '/terms-of-service', '/faqs', '/faq',
            '/pricing', '/salary-insights', '/govt-jobs', '/internships', '/interview-questions',
            '/tools', '/tools/pdf-compressor', '/tools/image-compressor', '/tools/typing-test',
            '/tools/age-calculator', '/tools/ats-checker', '/tools/linkedin-optimizer', '/tools/interview-practice'
        ];
        $isPublicStatic = in_array($requestPath, $staticCacheablePaths, true) 
                          && !Session::isLoggedIn();

        if ($isPublicStatic) {
            header('Cache-Control: public, max-age=300, s-maxage=600, stale-while-revalidate=1200');
            header('X-LiteSpeed-Cache-Control: public, max-age=300');
            header('X-LiteSpeed-Tag: public_static');
        } else {
            header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
            // Cloudflare and standard RFC 9213 CDN edge cache bypass directives
            header('CDN-Cache-Control: no-store');
            header('Cloudflare-CDN-Cache-Control: no-store');
            header('Surrogate-Control: no-store');
            // LiteSpeed server-level cache bypass directive
            header('X-LiteSpeed-Cache-Control: no-cache');
        }
    }
    
    /**
     * Auto-authenticate user from valid 30-day Remember-Me cookie
     */
    private function authenticateRememberToken(): void {
        if (Session::isLoggedIn() || empty($_COOKIE['nexhire_remember'])) {
            return;
        }

        $cookie = $_COOKIE['nexhire_remember'];
        if (!str_contains($cookie, ':')) {
            return;
        }

        $parts = explode(':', $cookie);
        $userId = (int) $parts[0];
        $rawToken = $parts[1] ?? '';
        $expiresAt = isset($parts[2]) ? (int) $parts[2] : null;

        if ($userId <= 0 || empty($rawToken)) {
            return;
        }

        // Check if token has expired
        if ($expiresAt !== null && $expiresAt < time()) {
            if (!headers_sent()) {
                setcookie('nexhire_remember', '', [
                    'expires'  => time() - 3600,
                    'path'     => '/',
                    'domain'   => '',
                    'secure'   => (function_exists('isHttps') ? isHttps() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')),
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            }
            unset($_COOKIE['nexhire_remember']);
            return;
        }

        try {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND status = 'active' LIMIT 1");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();

            if ($user && !empty($user['remember_token'])) {
                $hashed = hash('sha256', $rawToken);
                if (hash_equals($user['remember_token'], $hashed)) {
                    // Restrict remember-me auto-login to non-admin roles for security
                    if ($user['role'] !== ROLE_ADMIN) {
                        Session::login($user);
                        $remDays = function_exists('getRememberMeDays') ? getRememberMeDays() : (defined('REMEMBER_ME_DAYS') ? (int)REMEMBER_ME_DAYS : 30);
                        logActivity('login_remember_me', "User authenticated via {$remDays}-day Remember Me token", 'user', $user['id']);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log("[NexHire RememberMe Boot Error] " . $e->getMessage());
        }
    }

    /**
     * Handle exceptions and engine errors
     */
    private function handleException(Throwable $e): void {
        $isProduction = (defined('APP_ENV') && in_array(strtolower(APP_ENV), ['production', 'prod', 'live'], true)) || (defined('APP_DEBUG') && APP_DEBUG === false);

        if (file_exists(APP_PATH . '/Core/ErrorHandler.php')) {
            require_once APP_PATH . '/Core/ErrorHandler.php';
            \App\Core\ErrorHandler::handleException($e);
            return;
        }

        if (!$isProduction && defined('APP_DEBUG') && APP_DEBUG) {
            echo '<h1>Exception: ' . htmlspecialchars($e->getMessage()) . '</h1>';
            echo '<pre>' . htmlspecialchars($e->getTraceAsString()) . '</pre>';
            exit;
        }

        $err500 = defined('VIEWS_PATH') ? VIEWS_PATH . '/errors/500.php' : dirname(__DIR__) . '/Views/errors/500.php';
        if (file_exists($err500)) {
            require $err500;
        } else {
            http_response_code(500);
            echo '500 - Internal Server Error';
        }
        exit;
    }
}
