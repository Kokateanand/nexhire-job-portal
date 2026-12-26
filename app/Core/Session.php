<?php
/**
 * NexHire - Session Manager
 * Secure session handling with flash messages and CSRF
 */

class Session {

    /**
     * Check whether PHP has an active initialized session.
     */
    public static function isActive(): bool {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    /**
     * Check whether an incoming session cookie points to a real active session file
     * (prevents public GET routes/prefetchers carrying a rotated/stale cookie ID from
     * regenerating a blank session cookie that clobbers a concurrent login).
     */
    private static function hasValidExistingFileSession(): bool {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }
        if (defined('REDIS_ENABLED') && REDIS_ENABLED && extension_loaded('redis')) {
            return self::hasIncomingSessionCookie();
        }
        $sessName = defined('SESSION_NAME') ? SESSION_NAME : (function_exists('session_name') ? session_name() : 'nexhire_session');
        $sid = '';
        if (!empty($_COOKIE[$sessName]) && is_string($_COOKIE[$sessName])) {
            $sid = $_COOKIE[$sessName];
        } elseif (!empty($_COOKIE['PHPSESSID']) && is_string($_COOKIE['PHPSESSID'])) {
            $sid = $_COOKIE['PHPSESSID'];
        }
        if ($sid === '' || !preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $sid)) {
            return false;
        }
        $sessionDir = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/writable/session';
        $path = $sessionDir . '/sess_' . $sid;
        return is_file($path) && (filesize($path) ?: 0) > 0;
    }

    /**
     * Check whether request carried an existing session cookie from client.
     */
    public static function hasIncomingSessionCookie(): bool {
        $sessName = defined('SESSION_NAME') ? SESSION_NAME : (function_exists('session_name') ? session_name() : 'nexhire_session');
        return (!empty($_COOKIE[$sessName]) && is_string($_COOKIE[$sessName]))
            || (!empty($_COOKIE['PHPSESSID']) && is_string($_COOKIE['PHPSESSID']));
    }

    /**
     * Detect automated search engine & AI crawlers so they never create PHP sessions.
     */
    public static function isCrawlerUserAgent(): bool {
        $ua = strtolower(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')));
        if ($ua === '') {
            return false;
        }
        return (bool)preg_match(
            '/(googlebot|bingbot|slurp|duckduckbot|baiduspider|yandexbot|applebot|semrushbot|ahrefsbot|mj12bot|dotbot|petalbot|bytespider|gptbot|claudebot|chatgpt-user|perplexitybot|ccbot|google-extended|facebookexternalhit|twitterbot|linkedinbot|scrapy|python-requests|aiohttp|go-http-client|libwww-perl|wget\/)/i',
            $ua
        );
    }

    /**
     * True for payment/ATS/GitHub webhooks and Bearer-authenticated or stateless API requests.
     */
    public static function isWebhookOrStatelessApi(): bool {
        $rawUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = '/' . trim((string)parse_url($rawUri, PHP_URL_PATH), '/');
        if (preg_match('#^/(api/)?(v1/)?webhooks?(/|$)#i', $path)) {
            return true;
        }
        if (str_starts_with($path, '/api/') || $path === '/api') {
            $authHdr = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
            if ($authHdr !== '' && stripos($authHdr, 'Bearer ') !== false) {
                return true;
            }
            if (!self::hasIncomingSessionCookie()) {
                return true;
            }
        }
        return false;
    }

    /**
     * Determine whether this request genuinely needs a server-side session on boot.
     * Skips sessions for bots, static assets, webhooks, stateless APIs, 404 probes, and public GET pages.
     */
    public static function shouldStartSessionForRequest(): bool {
        if (PHP_SAPI === 'cli') {
            return false;
        }
        if (self::isWebhookOrStatelessApi()) {
            return false;
        }
        if (self::isCrawlerUserAgent() && !self::hasIncomingSessionCookie()) {
            return false;
        }
        if (self::hasIncomingSessionCookie() && self::hasValidExistingFileSession()) {
            return true;
        }

        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'GET' && $method !== 'HEAD') {
            // Valid existing sessions already returned true above. Never create new
            // session files on cookie-less or forged-cookie POST/PUT/PATCH/DELETE requests.
            return false;
        }

        $rawUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = '/' . trim((string)parse_url($rawUri, PHP_URL_PATH), '/');

        // Interactive / stateful / authenticated routes + public pages hosting live CSRF forms (tools & blog comments)
        $statefulPattern = '#^/(login|admin-login|admin/login|seeker/login|recruiter/login|register|forgot-password|reset-password|verify-otp|verify-account|contact|logout|install|admin|seeker|recruiter|dashboard|messages|notifications|interview|checkout|payment)(/|$)|^/tools/(resume-checker|linkedin-optimizer|mock-interview)(/|$)|^/blogs?/[^/]+(/comment)?/?$#i';
        if (preg_match($statefulPattern, $path)) {
            return true;
        }

        if (function_exists('getSetting')) {
            $customAdminPath = '/' . ltrim(trim((string)getSetting('admin_login_path', 'admin-login')), '/');
            if ($customAdminPath !== '/' && ($path === $customAdminPath || str_starts_with($path, $customAdminPath . '/'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lazily start an existing session ONLY when client sent an incoming session cookie.
     */
    private static function ensureStartedIfHasCookie(): bool {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }
        if (PHP_SAPI === 'cli' && isset($_SESSION)) {
            return true;
        }
        if (self::hasIncomingSessionCookie() && !self::isWebhookOrStatelessApi() && self::hasValidExistingFileSession()) {
            self::start();
            return session_status() === PHP_SESSION_ACTIVE;
        }
        return false;
    }
    
    /**
     * Configure session cookie parameters with strict security flags (Secure, HttpOnly, SameSite=Lax)
     */
    public static function configureCookieParams(): array {
        $isSecureConnection = function_exists('isHttps') ? isHttps() : (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
            || (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (defined('COOKIE_SECURE') && COOKIE_SECURE === true)
        );

        $sessionLifetime = (function_exists('getDB') && function_exists('getSessionTimeoutSeconds'))
            ? getSessionTimeoutSeconds()
            : (defined('SESSION_LIFETIME') ? (int)SESSION_LIFETIME : 7200);

        $params = [
            'lifetime' => $sessionLifetime,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isSecureConnection,
            'httponly' => true,
            'samesite' => 'Lax',
        ];

        if (!headers_sent()) {
            ini_set('session.cookie_httponly', '1');
            ini_set('session.cookie_samesite', 'Lax');
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_trans_sid', '0');
            ini_set('session.sid_length', '48');
            ini_set('session.sid_bits_per_character', '6');
            ini_set('session.gc_maxlifetime', (string)$sessionLifetime);
            if ($isSecureConnection) {
                ini_set('session.cookie_secure', '1');
            }
            if (session_status() !== PHP_SESSION_ACTIVE) {
                session_set_cookie_params($params);
            }
            if (defined('SESSION_NAME')) {
                session_name(SESSION_NAME);
            }
        }

        return $params;
    }

    /**
     * Start session with secure configuration
     */
    public static function start(): void {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        
        self::configureCookieParams();
        
        // High-scale Redis Session Clustering support (for 50,000+ concurrent sessions)
        if (defined('REDIS_ENABLED') && REDIS_ENABLED && extension_loaded('redis')) {
            $redisHost = defined('REDIS_HOST') ? REDIS_HOST : '127.0.0.1';
            $redisPort = defined('REDIS_PORT') ? REDIS_PORT : 6379;
            $redisPass = defined('REDIS_PASSWORD') ? REDIS_PASSWORD : null;
            $savePath = "tcp://{$redisHost}:{$redisPort}";
            if (!empty($redisPass)) {
                $savePath .= "?auth=" . urlencode($redisPass);
            }
            if (!headers_sent()) {
                ini_set('session.save_handler', 'redis');
                ini_set('session.save_path', $savePath);
            }
        } else {
            $sessionDir = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/writable/session';
            if (!is_dir($sessionDir)) {
                set_error_handler(static fn (): bool => true);
                try {
                    is_dir($sessionDir) || mkdir($sessionDir, 0755, true);
                } finally {
                    restore_error_handler();
                }
            }
            if (!headers_sent() && is_dir($sessionDir) && is_writable($sessionDir)) {
                ini_set('session.save_path', $sessionDir);
                $htPath = $sessionDir . '/.htaccess';
                if (!file_exists($htPath)) {
                    file_put_contents($htPath, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order Deny,Allow\n    Deny from all\n</IfModule>\n", LOCK_EX);
                }
            }
            if (mt_rand(1, 50) === 1) {
                self::maybeAutoCleanupDirectory();
            }
        }
        
        if (session_status() === PHP_SESSION_NONE) {
            if (!headers_sent()) {
                session_start();
            } elseif (PHP_SAPI === 'cli') {
                set_error_handler(static fn (): bool => true);
                try {
                    session_start();
                } finally {
                    restore_error_handler();
                }
            }
        }

        // Issue un-encrypted XSRF-TOKEN cookie for JavaScript AJAX/SPA auto-binding (Angular, Axios, Fetch)
        if (!headers_sent()) {
            $sec = function_exists('isHttps') ? isHttps() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            $xsrfLifetime = (function_exists('getDB') && function_exists('getSessionTimeoutSeconds'))
                ? getSessionTimeoutSeconds()
                : (defined('SESSION_LIFETIME') ? (int)SESSION_LIFETIME : 7200);
            setcookie('XSRF-TOKEN', self::generateCsrfToken(), [
                'expires'  => time() + $xsrfLifetime,
                'path'     => '/',
                'domain'   => '',
                'secure'   => $sec,
                'httponly' => false,
                'samesite' => 'Lax'
            ]);
        }
        
        // Drain flash messages into request memory only on full HTML/PJAX document requests so
        // speculative prefetches, concurrent background API polls, or static/bot requests never steal pending flashes.
        $flashReqPath = '/' . trim((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
        $isPrefetchReq = isset($_SERVER['HTTP_X_PREFETCH'])
            || strtolower((string)($_SERVER['HTTP_PURPOSE'] ?? '')) === 'prefetch'
            || strtolower((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? '')) === 'prefetch';
        $isPjaxDoc = !$isPrefetchReq && (isset($_SERVER['HTTP_X_PJAX']) || isset($_SERVER['HTTP_X_FRAGMENT']) || isset($_SERVER['HTTP_X_TAB_NAV']) || isset($_GET['_fragment']));
        $isNonDocumentResource = preg_match('#^/(favicon\.ico|robots\.txt|(\.well-known/)?llms\.txt|sitemap(-[a-z-]+)?\.xml|site\.webmanifest|manifest\.json|sw\.js|service-worker\.js|cron/)#i', $flashReqPath) === 1
            || preg_match('#\.(css|js|mjs|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|eot|pdf|xml|json)$#i', $flashReqPath) === 1;
        $isBackgroundApiOrFetch = $isPrefetchReq || (!$isPjaxDoc && (
            $isNonDocumentResource
            || str_starts_with($flashReqPath, '/api/')
            || str_starts_with($flashReqPath, '/admin/api/')
            || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
        ));
        if (!$isBackgroundApiOrFetch && isset($_SESSION['_flash']) && is_array($_SESSION['_flash'])) {
            foreach ($_SESSION['_flash'] as $fType => $fMsgs) {
                if (is_array($fMsgs)) {
                    foreach ($fMsgs as $fMsg) {
                        self::$flashMessages[$fType][] = $fMsg;
                    }
                }
            }
            unset($_SESSION['_flash']);
        }

        // Enforce session idle timeout (default 7200s / 2 hours; configurable in Admin Security Shield)
        $idleTimeout = (function_exists('getDB') && function_exists('getSessionTimeoutSeconds'))
            ? getSessionTimeoutSeconds()
            : (defined('SESSION_LIFETIME') ? (int)SESSION_LIFETIME : 7200);
        if (isset($_SESSION['_last_activity']) && (time() - $_SESSION['_last_activity'] > $idleTimeout)) {
            // Session expired due to inactivity: clear session and assign fresh ID
            self::destroy();
            self::configureCookieParams();
            if (session_status() === PHP_SESSION_NONE) {
                if (!headers_sent()) {
                    session_start();
                } elseif (PHP_SAPI === 'cli') {
                    set_error_handler(static fn (): bool => true);
                    try {
                        session_start();
                    } finally {
                        restore_error_handler();
                    }
                }
            }
        }
        $_SESSION['_last_activity'] = time();
        
        // Regenerate session ID periodically (every 30 minutes)
        if (!isset($_SESSION['_last_regenerate'])) {
            $_SESSION['_last_regenerate'] = time();
        } elseif (time() - $_SESSION['_last_regenerate'] > 1800) {
            if (!headers_sent()) {
                session_regenerate_id(true);
            }
            $_SESSION['_last_regenerate'] = time();
        }
    }
    
    /**
     * Set a session value
     */
    public static function set(string $key, mixed $value): void {
        if (session_status() !== PHP_SESSION_ACTIVE && !(PHP_SAPI === 'cli' && isset($_SESSION))) {
            if (self::isWebhookOrStatelessApi() || self::isCrawlerUserAgent()) {
                return;
            }
            if (PHP_SAPI === 'cli') {
                $_SESSION = [];
            } elseif (!headers_sent()) {
                self::start();
            } else {
                return;
            }
        }
        $_SESSION[$key] = $value;
    }
    
    /**
     * Get a session value
     */
    public static function get(string $key, mixed $default = null): mixed {
        if (session_status() !== PHP_SESSION_ACTIVE && !(PHP_SAPI === 'cli' && isset($_SESSION))) {
            if (!self::ensureStartedIfHasCookie()) {
                return $default;
            }
        }
        if ($key === 'user_role') {
            if (!empty($_SESSION['user_role'])) {
                return $_SESSION['user_role'];
            }
            if (!empty($_SESSION['role'])) {
                $_SESSION['user_role'] = $_SESSION['role'];
                return $_SESSION['role'];
            }
            if (self::userId() && function_exists('getDB')) {
                try {
                    $db = getDB();
                    $stmt = $db->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
                    $stmt->execute([self::userId()]);
                    $dbRole = $stmt->fetchColumn() ?: null;
                    if ($dbRole) {
                        $_SESSION['user_role'] = $dbRole;
                        $_SESSION['role'] = $dbRole;
                        return $dbRole;
                    }
                } catch (\Throwable $e) {
                    error_log("Session: DB fallback lookup failed for user_role: " . $e->getMessage());
                }
            }
        }
        if ($key === 'role') {
            if (!empty($_SESSION['role'])) {
                return $_SESSION['role'];
            }
            if (!empty($_SESSION['user_role'])) {
                $_SESSION['role'] = $_SESSION['user_role'];
                return $_SESSION['user_role'];
            }
            if (self::userId() && function_exists('getDB')) {
                try {
                    $db = getDB();
                    $stmt = $db->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
                    $stmt->execute([self::userId()]);
                    $dbRole = $stmt->fetchColumn() ?: null;
                    if ($dbRole) {
                        $_SESSION['user_role'] = $dbRole;
                        $_SESSION['role'] = $dbRole;
                        return $dbRole;
                    }
                } catch (\Throwable $e) {
                    error_log("Session: DB fallback lookup failed for role: " . $e->getMessage());
                }
            }
        }
        if ($key === 'user_mobile' && empty($_SESSION['user_mobile']) && self::userId() && function_exists('getDB')) {
            try {
                $db = getDB();
                $stmt = $db->prepare("SELECT mobile FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1");
                $stmt->execute([self::userId()]);
                $dbMobile = $stmt->fetchColumn() ?: null;
                if ($dbMobile) {
                    $dbMobile = \App\Core\Crypto::decryptField((string)$dbMobile, 'users.mobile', false);
                    $_SESSION['user_mobile'] = $dbMobile;
                    return $dbMobile;
                }
            } catch (\Throwable $e) {
                error_log("Session: DB fallback lookup failed for user_mobile: " . $e->getMessage());
            }
        }
        return $_SESSION[$key] ?? $default;
    }
    
    /**
     * Check if session key exists
     */
    public static function has(string $key): bool {
        if (session_status() !== PHP_SESSION_ACTIVE && !(PHP_SAPI === 'cli' && isset($_SESSION))) {
            if (!self::ensureStartedIfHasCookie()) {
                return false;
            }
        }
        return isset($_SESSION[$key]);
    }
    
    /**
     * Remove a session value
     */
    public static function remove(string $key): void {
        if (session_status() !== PHP_SESSION_ACTIVE && !(PHP_SAPI === 'cli' && isset($_SESSION))) {
            return;
        }
        unset($_SESSION[$key]);
    }
    
    /**
     * Delete a session value (alias of remove)
     */
    public static function delete(string $key): void {
        if (session_status() !== PHP_SESSION_ACTIVE && !(PHP_SAPI === 'cli' && isset($_SESSION))) {
            return;
        }
        unset($_SESSION[$key]);
    }

    /**
     * Regenerate session ID
     */
    public static function regenerate(bool $deleteOldSession = true): bool {
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!headers_sent()) {
                $_SESSION['_last_regenerate'] = time();
                return session_regenerate_id($deleteOldSession);
            }
            if (PHP_SAPI === 'cli') {
                $_SESSION['_last_regenerate'] = time();
                set_error_handler(static fn (): bool => true);
                try {
                    return session_regenerate_id($deleteOldSession);
                } finally {
                    restore_error_handler();
                }
            }
        }
        return false;
    }
    
    /**
     * Destroy session completely
     */
    public static function destroy(): void {
        $_SESSION = [];
        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            $sec = $params['secure'];
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $sec,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
    
    private static array $flashMessages = [];

    /**
     * Set flash message (available for next request only)
     */
    public static function setFlash(string $type, string $message): void {
        if (session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli' && !headers_sent() && !self::isWebhookOrStatelessApi() && !self::isCrawlerUserAgent()) {
            self::start();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_flash'][$type][] = $message;
        } else {
            self::$flashMessages[$type][] = $message;
        }
    }
    
    /**
     * Alias for setFlash
     */
    public static function flash(string $type, string $message): void {
        self::setFlash($type, $message);
    }
    
    /**
     * Read flash messages without clearing them
     */
    public static function peekFlash(string $type = ''): array {
        if ($type !== '') {
            $mem = is_array(self::$flashMessages[$type] ?? null) ? self::$flashMessages[$type] : [];
            $sess = is_array($_SESSION['_flash'][$type] ?? null) ? $_SESSION['_flash'][$type] : [];
            return array_merge($mem, $sess);
        }
        $messages = self::$flashMessages;
        if (!empty($_SESSION['_flash']) && is_array($_SESSION['_flash'])) {
            foreach ($_SESSION['_flash'] as $t => $msgs) {
                foreach ((array)$msgs as $m) {
                    $messages[$t][] = $m;
                }
            }
        }
        return $messages;
    }

    /**
     * Get and clear flash messages
     */
    public static function getFlash(string $type = ''): array {
        if ($type) {
            $messages = self::$flashMessages[$type] ?? ($_SESSION['_flash'][$type] ?? []);
            unset(self::$flashMessages[$type]);
            if (isset($_SESSION['_flash'][$type])) unset($_SESSION['_flash'][$type]);
            return $messages;
        }
        $messages = self::$flashMessages;
        if (!empty($_SESSION['_flash']) && is_array($_SESSION['_flash'])) {
            foreach ($_SESSION['_flash'] as $t => $msgs) {
                foreach ((array)$msgs as $m) {
                    $messages[$t][] = $m;
                }
            }
            unset($_SESSION['_flash']);
        }
        self::$flashMessages = [];
        return $messages;
    }
    
    /**
     * Check if flash messages exist
     */
    public static function hasFlash(string $type = ''): bool {
        if ($type) {
            return !empty(self::$flashMessages[$type]) || !empty($_SESSION['_flash'][$type]);
        }
        return !empty(self::$flashMessages) || !empty($_SESSION['_flash']);
    }

    /**
     * Clear all flash messages completely
     */
    public static function clearFlash(): void {
        self::$flashMessages = [];
        if (isset($_SESSION['_flash'])) {
            unset($_SESSION['_flash']);
        }
    }
    
    /**
     * Generate CSRF token
     */
    public static function generateCsrfToken(): string {
        if (session_status() !== PHP_SESSION_ACTIVE && !(PHP_SAPI === 'cli' && isset($_SESSION))) {
            if (PHP_SAPI === 'cli') {
                $_SESSION = [];
            } elseif (!self::shouldStartSessionForRequest()) {
                return '';
            } else {
                self::start();
            }
        }
        if (!isset($_SESSION[CSRF_TOKEN_NAME])) {
            $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
        }
        return $_SESSION[CSRF_TOKEN_NAME];
    }

    /**
     * Regenerate CSRF token (called upon authentication / privilege escalation)
     */
    public static function regenerateCsrfToken(): string {
        if (session_status() !== PHP_SESSION_ACTIVE && !(PHP_SAPI === 'cli' && isset($_SESSION))) {
            self::start();
        }
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
        return $_SESSION[CSRF_TOKEN_NAME];
    }
    
    /**
     * Alias for generateCsrfToken
     */
    public static function csrfToken(): string {
        return self::generateCsrfToken();
    }
    
    /**
     * Validate CSRF token
     */
    public static function validateCsrfToken(?string $token): bool {
        if (empty($token) || empty($_SESSION[CSRF_TOKEN_NAME])) {
            return false;
        }
        return hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
    }
    
    /**
     * Alias for validateCsrfToken
     */
    public static function validateCsrf(?string $token): bool {
        return self::validateCsrfToken($token);
    }
    
    /**
     * Get CSRF hidden input HTML
     */
    public static function csrfField(): string {
        $token = self::generateCsrfToken();
        return '<input type="hidden" name="' . CSRF_TOKEN_NAME . '" value="' . htmlspecialchars($token) . '">';
    }
    
    /**
     * Login user - store session data
     */
    public static function login(array $user): void {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            self::start();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!headers_sent()) {
                session_regenerate_id(true);
            } elseif (PHP_SAPI === 'cli') {
                set_error_handler(static fn (): bool => true);
                try {
                    session_regenerate_id(true);
                } finally {
                    restore_error_handler();
                }
            }
        }
        // Regenerate CSRF token on authentication to prevent CSRF token fixation attacks
        self::regenerateCsrfToken();
        self::set('user_id', $user['id']);
        self::set('user_name', $user['full_name'] ?? $user['name'] ?? '');
        self::set('user_email', $user['email']);
        self::set('user_mobile', $user['mobile'] ?? null);
        self::set('user_role', $user['role']);
        self::set('role', $user['role']);
        self::set('user_photo', $user['profile_photo'] ?? null);
        self::set('user_status', $user['status'] ?? 'active');
        self::set('session_version', (int)($user['session_version'] ?? 1));
        self::set('logged_in', true);
        self::set('login_time', time());
        self::set('_last_activity', time());
        self::set('_last_regenerate', time());
    }
    
    /**
     * Logout user
     */
    public static function logout(): void {
        self::destroy();
    }
    
    /**
     * Check if user is logged in
     */
    public static function isLoggedIn(): bool {
        if (session_status() !== PHP_SESSION_ACTIVE && !(PHP_SAPI === 'cli' && isset($_SESSION))) {
            if (!self::ensureStartedIfHasCookie()) {
                return false;
            }
        }
        return !empty($_SESSION['user_id']) && (isset($_SESSION['logged_in']) ? $_SESSION['logged_in'] === true : true);
    }
    
    /**
     * Check user role
     */
    public static function isRole(string $role): bool {
        return self::userRole() === $role;
    }
    
    /**
     * Get current user role
     */
    public static function userRole(): ?string {
        return self::get('user_role');
    }
    
    /**
     * Get current user ID
     */
    public static function userId(): ?int {
        return self::get('user_id');
    }

    /**
     * Get current user name
     */
    public static function userName(): ?string {
        return self::get('user_name') ?: self::get('name');
    }

    /**
     * Get current user email
     */
    public static function userEmail(): ?string {
        return self::get('user_email') ?: self::get('email');
    }

    /**
     * Get current user account status
     */
    public static function userStatus(): ?string {
        return self::get('user_status');
    }

    /**
     * Check if current user is unverified
     */
    public static function isUnverified(): bool {
        return in_array(self::get('user_status'), ['unverified', 'pending']);
    }

    /**
     * Check if current user is active
     */
    public static function isFullyActive(): bool {
        return self::get('user_status') === 'active';
    }

    /**
     * Lightweight opportunistic bounded session cleanup (non-blocking lock).
     */
    private static function maybeAutoCleanupDirectory(): void {
        $sessionDir = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/writable/session';
        if (!is_dir($sessionDir)) {
            return;
        }
        $lockPath = $sessionDir . '/cleanup.lock';
        set_error_handler(static fn (): bool => true);
        try {
            $lf = fopen($lockPath, 'c+');
            if (!$lf) {
                return;
            }
            if (!flock($lf, LOCK_EX | LOCK_NB)) {
                fclose($lf);
                return;
            }
            try {
                $lifetime = (int)(ini_get('session.gc_maxlifetime') ?: 7200);
                self::cleanupDirectory(400, 3000, max(1800, $lifetime));
            } finally {
                flock($lf, LOCK_UN);
                fclose($lf);
            }
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Clean up expired session files in writable/session and enforce a bounded file cap.
     *
     * @return array{scanned: int, deleted_expired: int, deleted_overflow: int, remaining: int}
     */
    public static function cleanupDirectory(int $limit = 500, int $maxFiles = 3000, int $maxAgeSeconds = 7200): array {
        $sessionDir = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/writable/session';
        if (!is_dir($sessionDir)) {
            return ['scanned' => 0, 'deleted_expired' => 0, 'deleted_overflow' => 0, 'remaining' => 0];
        }
        $files = glob($sessionDir . '/sess_*');
        if (!$files) {
            return ['scanned' => 0, 'deleted_expired' => 0, 'deleted_overflow' => 0, 'remaining' => 0];
        }
        $now = time();
        $scanned = 0;
        $deletedExpired = 0;
        $deletedOverflow = 0;
        $survivors = [];

        set_error_handler(static fn (): bool => true);
        try {
            foreach ($files as $file) {
                if (!is_file($file)) {
                    continue;
                }
                if ($scanned >= $limit && count($files) <= $maxFiles) {
                    $survivors[] = $file;
                    continue;
                }
                $scanned++;
                $mtime = filemtime($file) ?: 0;
                $size  = filesize($file);
                // Delete expired sessions or empty stale artifacts (>10 min)
                if (($mtime > 0 && ($now - $mtime) > $maxAgeSeconds) || ($size === 0 && $mtime > 0 && ($now - $mtime) > 600)) {
                    if (unlink($file)) {
                        $deletedExpired++;
                    }
                } else {
                    $survivors[] = $file;
                }
            }

            if ($maxFiles > 0 && count($survivors) > $maxFiles) {
                usort($survivors, static fn (string $a, string $b): int => (is_file($a) ? (filemtime($a) ?: 0) : 0) <=> (is_file($b) ? (filemtime($b) ?: 0) : 0));
                $excess = count($survivors) - $maxFiles;
                for ($i = 0; $i < $excess; $i++) {
                    if (is_file($survivors[$i]) && unlink($survivors[$i])) {
                        $deletedOverflow++;
                    }
                }
                $remaining = count($survivors) - $deletedOverflow;
            } else {
                $remaining = count($survivors);
            }
        } finally {
            restore_error_handler();
        }

        return [
            'scanned'          => $scanned,
            'deleted_expired'  => $deletedExpired,
            'deleted_overflow' => $deletedOverflow,
            'remaining'        => max(0, $remaining),
        ];
    }
}
