<?php
/**
 * NexHire - Router
 * Lightweight URL routing engine
 */

class Router {
    private array $routes = [];
    private array $namedRoutes = [];
    private ?array $lastRouteRef = null;
    private array $groupStack = [];
    
    /**
     * Register a GET route
     */
    public function get(string $path, string $controller, string $method, string $name = ''): self {
        return $this->addRoute('GET', $path, $controller, $method, $name);
    }
    
    /**
     * Register a POST route
     */
    public function post(string $path, string $controller, string $method, string $name = ''): self {
        return $this->addRoute('POST', $path, $controller, $method, $name);
    }

    /**
     * Register a PUT route
     */
    public function put(string $path, string $controller, string $method, string $name = ''): self {
        return $this->addRoute('PUT', $path, $controller, $method, $name);
    }

    /**
     * Register a PATCH route
     */
    public function patch(string $path, string $controller, string $method, string $name = ''): self {
        return $this->addRoute('PATCH', $path, $controller, $method, $name);
    }

    /**
     * Register a DELETE route
     */
    public function delete(string $path, string $controller, string $method, string $name = ''): self {
        return $this->addRoute('DELETE', $path, $controller, $method, $name);
    }

    /**
     * Register an OPTIONS route
     */
    public function options(string $path, string $controller, string $method, string $name = ''): self {
        return $this->addRoute('OPTIONS', $path, $controller, $method, $name);
    }
    
    /**
     * Register route for multiple REST verbs
     */
    public function any(string $path, string $controller, string $method, string $name = ''): self {
        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $verb) {
            $this->addRoute($verb, $path, $controller, $method, $name);
        }
        return $this;
    }

    /**
     * Register a group of routes sharing common attributes (prefix, middleware)
     *
     * @param array $attributes e.g. ['prefix' => '/api/v1', 'middleware' => ['api']]
     * @param callable $callback function(Router $router)
     */
    public function group(array $attributes, callable $callback): void {
        $this->groupStack[] = $attributes;
        $callback($this);
        array_pop($this->groupStack);
    }
    
    /**
     * Add a route to the collection with group prefix and middleware inheritance
     */
    private function addRoute(string $httpMethod, string $path, string $controller, string $method, string $name): self {
        $prefix = '';
        $groupMiddleware = [];

        foreach ($this->groupStack as $group) {
            if (!empty($group['prefix'])) {
                $prefix .= '/' . trim($group['prefix'], '/');
            }
            if (!empty($group['middleware'])) {
                $mws = is_array($group['middleware']) ? $group['middleware'] : [$group['middleware']];
                $groupMiddleware = array_merge($groupMiddleware, $mws);
            }
        }

        if ($prefix !== '') {
            $path = $prefix . '/' . ltrim($path, '/');
            $path = rtrim($path, '/') ?: '/';
        }

        $route = [
            'path'       => $path,
            'controller' => $controller,
            'method'     => $method,
            'name'       => $name,
            'middleware' => $groupMiddleware,
        ];
        $index = count($this->routes[$httpMethod] ?? []);
        $this->routes[$httpMethod][] = $route;
        if ($name) {
            $this->namedRoutes[$name] = $path;
        }
        $this->lastRouteRef = [$httpMethod, $index];
        return $this;
    }

    /**
     * Attach middleware to the last registered route
     */
    public function middleware(array|string $middleware): self {
        if ($this->lastRouteRef !== null) {
            [$method, $index] = $this->lastRouteRef;
            $items = is_array($middleware) ? $middleware : [$middleware];
            foreach ($items as $m) {
                $this->routes[$method][$index]['middleware'][] = trim($m);
            }
        }
        return $this;
    }

    /**
     * Get all registered routes
     */
    public function getRoutes(): array {
        return $this->routes;
    }

    /**
     * Match a given HTTP method and URI against registered routes
     */
    public function match(string $httpMethod, string $uri): ?array {
        $httpMethod = strtoupper($httpMethod);
        if (!isset($this->routes[$httpMethod])) {
            return null;
        }
        foreach ($this->routes[$httpMethod] as $route) {
            $params = $this->matchRoute($route['path'], $uri);
            if ($params !== false) {
                return array_merge($route, ['params' => $params]);
            }
        }
        return null;
    }
    
    /**
     * Dispatch the current request
     */
    public function dispatch(): void {
        $rawMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $requestMethod = ($rawMethod === 'HEAD') ? 'GET' : $rawMethod;

        // Support HTTP method spoofing for RESTful API clients via _method or X-HTTP-Method-Override
        if ($requestMethod === 'POST') {
            $override = $_POST['_method'] ?? $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? null;
            if ($override && in_array(strtoupper($override), ['PUT', 'PATCH', 'DELETE', 'OPTIONS'], true)) {
                $requestMethod = strtoupper($override);
            }
        }

        $uri = $this->getUri();

        // SEO & Security: Enforce X-Robots-Tag: noindex, nofollow, noarchive on all private / dashboard / admin / api / auth paths
        if (preg_match('#^/(admin|seeker|recruiter|user|api|checkout|payment|login|register|verify-otp|reset-password|forgot-password|auth|interview/room|uploads/(resumes|documents|kyc|reports)|storage|writable)(/|$)#i', $uri)) {
            if (!headers_sent()) {
                header('X-Robots-Tag: noindex, nofollow, noarchive');
            }
        } else {
            // Parameterized search, filter, and sort queries: index control (noindex, follow)
            $filterParams = ['sort', 'q', 'filter', 'search', 'keyword', 'order', 'by', 'salary_min', 'salary_max', 'exp_level', 'job_type', 'work_type', 'category', 'location'];
            foreach ($filterParams as $fp) {
                if (!empty($_GET[$fp])) {
                    if (!headers_sent()) {
                        header('X-Robots-Tag: noindex, follow');
                    }
                    break;
                }
            }
        }

        // Security: Block all direct requests for JavaScript / CSS source maps (CWE-540)
        if (preg_match('/\.map(\.js|\.css)?$/i', $uri)) {
            if (!headers_sent()) {
                http_response_code(404);
                header('Content-Type: text/plain; charset=utf-8');
                header('X-Content-Type-Options: nosniff');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                header_remove('SourceMap');
                header_remove('X-SourceMap');
            }
            echo 'Not Found';
            return;
        }

        // Automatic CORS preflight response for API endpoints and cross-origin requests
        if ($requestMethod === 'OPTIONS' && (str_starts_with($uri, '/api/') || !empty($_SERVER['HTTP_ORIGIN']))) {
            $this->handleCorsPreflight();
            return;
        }
        
        // Check if route is disabled by administrator
        $disabledMenu = $this->checkMenuDisabled($uri);
        if ($disabledMenu) {
            $this->showFeatureDisabledPage($disabledMenu);
            return;
        }
        
        // Check if route exists for this method
        if (isset($this->routes[$requestMethod])) {
            foreach ($this->routes[$requestMethod] as $route) {
                $params = $this->matchRoute($route['path'], $uri);
                if ($params !== false) {
                    // Global Feature Switch Guard: Block routes immediately when module is disabled
                    if (function_exists('disabledGlobalModuleForPath')) {
                        $disabledMod = disabledGlobalModuleForPath($uri);
                        if ($disabledMod !== null) {
                            $this->renderDisabledModuleResponse($uri, $disabledMod['label'] ?? 'This feature', $requestMethod);
                            return;
                        }
                    }

                    // Execute route middleware pipeline
                    if (!empty($route['middleware'])) {
                        if (!$this->runMiddlewarePipeline($route['middleware'])) {
                            return;
                        }
                    }

                    // Framework-Level CSRF Protection: Enforce on every state-changing request using cookie auth
                    if ($this->requiresCsrfProtection($requestMethod, $uri, $route)) {
                        if (!$this->verifyCsrfToken()) {
                            return;
                        }
                    }

                    $this->callAction($route['controller'], $route['method'], $params);
                    return;
                }
            }
        }

        // BUG-A03-03: Check if URI matches any other registered HTTP verb -> 405 Method Not Allowed
        $allowedMethods = $this->findAllowedMethodsForUri($uri);
        if (!empty($allowedMethods)) {
            $this->methodNotAllowed($allowedMethods, $uri);
            return;
        }

        $this->notFound();
    }

    /**
     * Handle CORS preflight OPTIONS request for APIs
     */
    private function handleCorsPreflight(): void {
        require_once APP_PATH . '/Core/CorsService.php';
        \App\Core\CorsService::handlePreflight($this->getUri());
    }

    /**
     * Determine if a state-changing request requires CSRF validation
     */
    private function requiresCsrfProtection(string $requestMethod, string $uri, array $route): bool {
        $stateChangingMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];
        $effectiveMethod = strtoupper($_POST['_method'] ?? $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? $requestMethod);
        
        if (!in_array($effectiveMethod, $stateChangingMethods, true)) {
            return false;
        }

        $cleanUri = parse_url($uri, PHP_URL_PATH) ?? $uri;

        // 1. Whitelisted server-to-server webhooks, initial token exchange & browser CSP violation beacons
        if (preg_match('#^/(api/)?(v1/)?webhooks?(/|$)#i', $cleanUri)
            || preg_match('#^/(api/)?(v1/)?auth/(token|login)(/|$)#i', $cleanUri)
            || preg_match('#^/csp-report/?$#i', $cleanUri)) {
            return false;
        }

        // Explicit body refresh_token carries proof-of-possession secret; only cookie-only refresh requires CSRF
        if (preg_match('#^/(api/)?(v1/)?auth/refresh/?$#i', $cleanUri)) {
            $explicitRefresh = trim((string)($_POST['refresh_token'] ?? ''));
            if ($explicitRefresh === '') {
                $rawBody = file_get_contents('php://input');
                if (is_string($rawBody) && $rawBody !== '') {
                    $parsedBody = json_decode($rawBody, true);
                    if (is_array($parsedBody)) {
                        $explicitRefresh = trim((string)($parsedBody['refresh_token'] ?? ''));
                    }
                }
            }
            if ($explicitRefresh !== '') {
                return false;
            }
        }

        // 2. Check if request has an explicit, non-cookie Bearer Authorization header
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (empty($authHeader) && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }
        $hasBearerHeader = !empty($authHeader) && preg_match('/Bearer\s+\S+/i', trim($authHeader));

        $isApiRoute = str_starts_with($cleanUri, '/api/') || in_array('api', $route['middleware'] ?? [], true);
        if ($isApiRoute && $hasBearerHeader) {
            // API request with explicit Authorization header does not rely on ambient cookie credentials
            return false;
        }

        // 3. For all web requests, or API requests relying on cookie auth, CSRF verification is mandatory
        $hasCookieAuth = !empty($_COOKIE[defined('SESSION_NAME') ? SESSION_NAME : 'nexhire_session'])
            || !empty($_COOKIE['nexhire_jwt'])
            || !empty($_COOKIE['nexhire_token'])
            || (class_exists('Session') && Session::isLoggedIn());

        if (!$isApiRoute || $hasCookieAuth) {
            return true;
        }

        return false;
    }

    /**
     * Verify CSRF token for state-changing requests
     */
    private function verifyCsrfToken(): bool {
        $token = $_POST[defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf_token']
            ?? $_POST['_csrf_token']
            ?? $_POST['csrf_token']
            ?? $_POST['_token']
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? $_SERVER['HTTP_X_XSRF_TOKEN']
            ?? '';

        if (empty($token) && !empty($_SERVER['CONTENT_TYPE']) && str_contains(strtolower($_SERVER['CONTENT_TYPE']), 'application/json')) {
            $rawJson = json_decode((string) file_get_contents('php://input'), true);
            if (is_array($rawJson)) {
                $token = $rawJson[defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf_token']
                    ?? $rawJson['_csrf_token']
                    ?? $rawJson['csrf_token']
                    ?? $rawJson['_token']
                    ?? '';
            }
        }

        if (!Session::validateCsrf($token)) {
            $isJson = (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
                   || (!empty($_SERVER['CONTENT_TYPE']) && str_contains(strtolower($_SERVER['CONTENT_TYPE']), 'application/json'))
                   || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
                   || str_starts_with($this->getUri(), '/api/');

            if (!headers_sent()) {
                \sendHttpStatus(419);
                header('X-Robots-Tag: noindex, nofollow');
            }

            if ($isJson) {
                if (!headers_sent()) {
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode([
                    'success'    => false,
                    'code'       => 419,
                    'error'      => 'Security token expired or invalid (CSRF mismatch). Please refresh the page and try again.',
                    'error_code' => 'CSRF_MISMATCH'
                ], JSON_UNESCAPED_SLASHES);
                exit;
            }

            if (file_exists(VIEWS_PATH . '/errors/419.php')) {
                include VIEWS_PATH . '/errors/419.php';
            } else {
                echo "<!DOCTYPE html><html><head><title>419 Page Expired</title></head><body style=\"font-family:sans-serif;text-align:center;padding:50px\"><h1>419 Page Expired</h1><p>Your security session token has expired or is invalid. Please refresh the page and try again.</p></body></html>";
            }
            exit;
        }

        return true;
    }

    private static array $customMiddlewares = [];

    /**
     * Register a custom middleware handler
     */
    public static function registerMiddleware(string $name, callable|string $handler): void {
        self::$customMiddlewares[strtolower(trim($name))] = $handler;
    }

    /**
     * Verify that an authenticated user account has not been suspended, banned, or deleted in real-time.
     */
    private function assertActiveAccount(): bool {
        if (!Session::isLoggedIn()) {
            return true;
        }
        $userId = (int) Session::userId();
        $userStatus = Session::get('user_status');
        $lastCheck = (int) Session::get('last_status_check', 0);

        // Periodically re-verify with database (at least every 30 seconds)
        if (time() - $lastCheck > 30) {
            try {
                $db = getDB();
                $stmt = $db->prepare("SELECT status, role, session_version FROM users WHERE id = ? LIMIT 1");
                $stmt->execute([$userId]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (!$row || in_array($row['status'], ['suspended', 'banned', 'deleted'], true)) {
                    return $this->denySuspendedAccount();
                }
                $userStatus = $row['status'];
                Session::set('user_status', $row['status']);
                Session::set('user_role', $row['role']);
                Session::set('role', $row['role']);
                Session::set('last_status_check', time());
            } catch (\Throwable $e) {
                error_log('[Router] Maintenance mode setting lookup failed: ' . $e->getMessage());
            }
        }

        if (in_array($userStatus, ['suspended', 'banned', 'deleted'], true)) {
            return $this->denySuspendedAccount();
        }

        return true;
    }

    /**
     * Terminate active session and emit HTTP 403 JSON or suspended redirect.
     */
    private function denySuspendedAccount(): bool {
        Session::logout();
        $isApi = (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
            || str_starts_with($this->getUri(), '/api/');
        if ($isApi) {
            if (!headers_sent()) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success'    => false,
                'code'       => 403,
                'error'      => 'Account access has been suspended, banned, or deleted.',
                'error_code' => 'FORBIDDEN',
            ], JSON_UNESCAPED_SLASHES);
            return false;
        }
        Session::start();
        Session::setFlash('error', 'Your account has been suspended, banned, or deleted. Access denied.');
        if (!headers_sent()) {
            header('Location: ' . url('/login?error=account_suspended'));
        }
        return false;
    }

    /**
     * Emit consistent HTTP 401 JSON or login redirect when authentication is required.
     */
    private function respondUnauthorized(bool $wantJson, string $apiMessage, bool $withBearerHeader = false): bool {
        if ($wantJson) {
            if (!headers_sent()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                if ($withBearerHeader) {
                    header('WWW-Authenticate: Bearer realm="NexHire API"');
                }
            }
            echo json_encode([
                'success'    => false,
                'code'       => 401,
                'error'      => $apiMessage,
                'error_code' => 'UNAUTHORIZED',
            ], JSON_UNESCAPED_SLASHES);
            return false;
        }
        Session::set('intended_url', $_SERVER['REQUEST_URI'] ?? '/');
        Session::setFlash('error', 'Please log in to access this page.');
        if (!headers_sent()) {
            $loginUrl = (str_starts_with($this->getUri(), '/admin') && function_exists('getSetting'))
                ? url('/' . getSetting('admin_login_path', 'admin-login'))
                : url('/login');
            header('Location: ' . $loginUrl);
        }
        return false;
    }

    /**
     * Execute middleware pipeline for matched route
     */
    private function runMiddlewarePipeline(array $middlewares): bool {
        foreach ($middlewares as $mw) {
            $parts = explode(':', $mw, 2);
            $name = strtolower(trim($parts[0]));
            $arg = $parts[1] ?? '';

            switch ($name) {
                case 'auth':
                    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
                    if (empty($authHeader) && function_exists('apache_request_headers')) {
                        $h = apache_request_headers();
                        $authHeader = $h['Authorization'] ?? $h['authorization'] ?? '';
                    }
                    if (empty($authHeader) && function_exists('getallheaders')) {
                        $gh = getallheaders();
                        $authHeader = $gh['Authorization'] ?? $gh['authorization'] ?? '';
                    }
                    $hasBearerHeader = !empty($authHeader) && preg_match('/Bearer\s+\S+/i', trim($authHeader));
                    $hasToken = $hasBearerHeader
                        || !empty($_COOKIE['nexhire_jwt'])
                        || !empty($_COOKIE['nexhire_token']);
                    $isApi = $arg === 'api' || str_starts_with($this->getUri(), '/api/')
                        || (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));

                    if ($isApi || $hasToken) {
                        $user = null;
                        $token = null;
                        if (!empty($authHeader) && preg_match('/Bearer\s+(.*)$/i', trim($authHeader), $matches)) {
                            $token = trim($matches[1]);
                        } elseif (!empty($_COOKIE['nexhire_jwt'])) {
                            $token = trim((string)$_COOKIE['nexhire_jwt']);
                        } elseif (!empty($_COOKIE['nexhire_token'])) {
                            $token = trim((string)$_COOKIE['nexhire_token']);
                        }

                        if (!empty($token)) {
                            // 1. Check for JWT format (starts with eyJ and contains two dots)
                            if (str_starts_with($token, 'eyJ') && substr_count($token, '.') === 2) {
                                require_once APP_PATH . '/Core/JWTService.php';
                                $verifyRes = \App\Core\JWTService::verify($token);
                                if ($verifyRes['valid'] && !empty($verifyRes['payload']['sub'])) {
                                    $userId = (int)$verifyRes['payload']['sub'];
                                    require_once APP_PATH . '/Models/User.php';
                                    $userRecord = (new User())->find($userId);
                                    $tokenSv = $verifyRes['payload']['sv'] ?? null;
                                    $svValid = $tokenSv === null || (int)$tokenSv === (int)($userRecord['session_version'] ?? 1);
                                    if ($userRecord && ($userRecord['status'] ?? '') === 'active' && empty($userRecord['deleted_at']) && $svValid) {
                                        $user = [
                                            'id'        => (int)$userRecord['id'],
                                            'user_id'   => (int)$userRecord['id'],
                                            'role'      => $userRecord['role'],
                                            'full_name' => $userRecord['full_name'],
                                            'email'     => $userRecord['email'],
                                            'status'    => 'active',
                                        ];
                                        $GLOBALS['api_user'] = $user;
                                        // Keep stateless /api/* routes session-free (no writable/session file flood),
                                        // while allowing verified Bearer JWTs to hydrate web controller sessions when needed.
                                        if (!$isApi) {
                                            if (session_status() !== PHP_SESSION_ACTIVE) {
                                                Session::start();
                                            }
                                            Session::login($userRecord);
                                        }
                                    }
                                }
                            } elseif (class_exists('ApiToken') || file_exists(APP_PATH . '/Models/ApiToken.php')) {
                                require_once APP_PATH . '/Models/ApiToken.php';
                                $tokenModel = new ApiToken();
                                $record = $tokenModel->findValidToken($token);
                                if ($record) {
                                    $resolvedUid = (int)($record['user_id'] ?? $record['id'] ?? 0);
                                    $user = array_merge($record, [
                                        'id'      => $resolvedUid,
                                        'user_id' => $resolvedUid,
                                    ]);
                                    $GLOBALS['api_user'] = $user;
                                    // Keep stateless /api/* routes session-free; hydrate web controller sessions when needed.
                                    if (!$isApi) {
                                        if (session_status() !== PHP_SESSION_ACTIVE) {
                                            Session::start();
                                        }
                                        Session::set('user_id', $resolvedUid);
                                        Session::set('user_role', $record['role']);
                                        Session::set('user_name', $record['full_name']);
                                        Session::set('user_email', $record['email']);
                                    }
                                }
                            }
                        }
                        if (!$user && Session::isLoggedIn()) {
                            $user = [
                                'user_id'   => Session::userId(),
                                'role'      => Session::userRole(),
                                'full_name' => Session::get('user_name', ''),
                                'email'     => Session::get('user_email', ''),
                                'status'    => 'active',
                            ];
                        }
                        if (!$user) {
                            $wantJson = $isApi || (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));
                            return $this->respondUnauthorized($wantJson, 'Authentication required. Please provide a valid Bearer token.', true);
                        }
                    } else {
                        if (!Session::isLoggedIn()) {
                            $wantJson = !empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json');
                            return $this->respondUnauthorized($wantJson, 'Authentication required.');
                        }
                        if (!$this->assertActiveAccount()) {
                            return false;
                        }
                    }
                    break;
                case 'role':
                    $isApi = str_starts_with($arg, 'api,') || $arg === 'api' || str_starts_with($this->getUri(), '/api/')
                        || (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));
                    $roleArg = str_starts_with($arg, 'api,') ? substr($arg, 4) : $arg;
                    $allowedRoles = array_map('trim', explode(',', $roleArg));

                    $apiUser = (!empty($GLOBALS['api_user']) && is_array($GLOBALS['api_user'])) ? $GLOBALS['api_user'] : null;
                    if (!$apiUser && !Session::isLoggedIn()) {
                        if ($isApi) {
                            if (!headers_sent()) {
                                http_response_code(401);
                                header('Content-Type: application/json; charset=utf-8');
                            }
                            echo json_encode([
                                'success'    => false,
                                'code'       => 401,
                                'error'      => 'Authentication required.',
                                'error_code' => 'UNAUTHORIZED',
                            ], JSON_UNESCAPED_SLASHES);
                            return false;
                        }
                        Session::set('intended_url', $_SERVER['REQUEST_URI'] ?? '/');
                        if (!headers_sent()) {
                            $loginUrl = (str_starts_with($this->getUri(), '/admin') && function_exists('getSetting'))
                                ? url('/' . getSetting('admin_login_path', 'admin-login'))
                                : url('/login');
                            header('Location: ' . $loginUrl);
                        }
                        return false;
                    }
                    if ($apiUser) {
                        if (($apiUser['status'] ?? 'active') !== 'active') {
                            return $this->respondUnauthorized($isApi, 'Your account is not active.', true);
                        }
                        $userRole = (string)($apiUser['role'] ?? '');
                        $actorUserId = (int)($apiUser['user_id'] ?? $apiUser['id'] ?? 0);
                    } else {
                        if (!$this->assertActiveAccount()) {
                            return false;
                        }
                        $userRole = Session::get('user_role');
                        $actorUserId = class_exists('Session') ? Session::userId() : null;
                    }

                    if (!in_array($userRole, $allowedRoles, true)) {
                        if (!headers_sent()) {
                            http_response_code(403);
                        }
                        if (class_exists('App\\Services\\AuditService')) {
                            \App\Services\AuditService::logForbidden(
                                $_SERVER['REQUEST_URI'] ?? '',
                                "RBAC Role Mismatch: user role '{$userRole}' does not match required roles (" . implode(',', $allowedRoles) . ")",
                                $actorUserId ?: null,
                                $userRole
                            );
                        }
                        if ($isApi) {
                            if (!headers_sent()) {
                                header('Content-Type: application/json; charset=utf-8');
                            }
                            echo json_encode([
                                'success'    => false,
                                'code'       => 403,
                                'error'      => 'Forbidden. Insufficient permissions for this resource.',
                                'error_code' => 'FORBIDDEN',
                            ], JSON_UNESCAPED_SLASHES);
                        } else {
                            if (!headers_sent()) {
                                header('X-Robots-Tag: noindex, nofollow');
                            }
                            $viewFile = VIEWS_PATH . '/errors/403.php';
                            if (file_exists($viewFile)) {
                                $pageTitle = 'Access Denied';
                                $metaDescription = 'You do not have permission to view this page.';
                                $metaRobots = 'noindex, nofollow';
                                $isErrorPage = true;
                                $requested_url = $_SERVER['REQUEST_URI'] ?? '/';
                                $required_roles = $allowedRoles;
                                ob_start();
                                include $viewFile;
                                $content = ob_get_clean();
                                $layoutFile = VIEWS_PATH . '/layouts/main.php';
                                if (file_exists($layoutFile)) {
                                    include $layoutFile;
                                } else {
                                    echo $content;
                                }
                            } else {
                                echo "Access Denied: You do not have permission to view this page.";
                            }
                        }
                        return false;
                    }
                    break;
                case 'guest':
                    if (Session::isLoggedIn()) {
                        $role = Session::get('user_role');
                        $dash = match($role) {
                            ROLE_RECRUITER => url('/recruiter/dashboard'),
                            ROLE_ADMIN     => url('/admin/dashboard'),
                            default        => url('/seeker/dashboard')
                        };
                        header('Location: ' . $dash);
                        return false;
                    }
                    break;
                case 'csrf':
                    $reqMethod = strtoupper($_POST['_method'] ?? $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? $_SERVER['REQUEST_METHOD'] ?? 'GET');
                    if (in_array($reqMethod, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                        $token = $_POST[defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf_token'] 
                            ?? $_POST['_csrf_token'] 
                            ?? $_POST['csrf_token'] 
                            ?? $_SERVER['HTTP_X_CSRF_TOKEN'] 
                            ?? $_SERVER['HTTP_X_XSRF_TOKEN'] 
                            ?? '';
                        if (empty($token)) {
                            $rawJson = json_decode((string) file_get_contents('php://input'), true);
                            if (is_array($rawJson)) {
                                $token = $rawJson['_csrf_token'] ?? $rawJson['csrf_token'] ?? $rawJson['_token'] ?? '';
                            }
                        }
                        if (!Session::validateCsrf($token)) {
                            $isJson = (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
                                   || (!empty($_SERVER['CONTENT_TYPE']) && str_contains(strtolower($_SERVER['CONTENT_TYPE']), 'application/json'))
                                   || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
                            if ($isJson) {
                                if (!headers_sent()) {
                                    \sendHttpStatus(419);
                                    header('Content-Type: application/json; charset=utf-8');
                                    header('X-Robots-Tag: noindex, nofollow');
                                }
                                echo json_encode([
                                    'success' => false,
                                    'error'   => 'Security token expired or invalid (CSRF mismatch). Please refresh the page and try again.',
                                    'code'    => 419
                                ]);
                                exit;
                            }
                            if (!headers_sent()) {
                                \sendHttpStatus(419);
                                header('X-Robots-Tag: noindex, nofollow');
                            }
                            $error419View = defined('VIEWS_PATH') ? VIEWS_PATH . '/errors/419.php' : dirname(__DIR__) . '/Views/errors/419.php';
                            if (file_exists($error419View)) {
                                require $error419View;
                                exit;
                            }
                            die("Page expired (CSRF verification failed). Please refresh and try again.");
                        }
                    }
                    break;
                case 'api':
                    if (!headers_sent()) {
                        require_once APP_PATH . '/Core/SecurityHeaders.php';
                        \App\Core\SecurityHeaders::sendApiHeaders();

                        require_once APP_PATH . '/Core/CorsService.php';
                        $allowed = \App\Core\CorsService::applyHeaders(false, $this->getUri());
                        if (!$allowed && !empty($_SERVER['HTTP_ORIGIN'])) {
                            return false;
                        }
                    }
                    break;
                case 'throttle':
                case 'rate_limit':
                    $limit = 60;
                    $window = 60;
                    if (!empty($arg)) {
                        $throttleParts = explode(',', $arg);
                        $limit = (int)$throttleParts[0];
                        $window = isset($throttleParts[1]) ? (int)$throttleParts[1] : 60;
                        if ($window <= 5) {
                            $window = $window * 60; // Convert minutes to seconds if small integer
                        }
                    }
                    $ip = class_exists('RateLimiter') ? RateLimiter::getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
                    $uri = $this->getUri();
                    
                    // Identify authenticated user if logged in (Session or API Token)
                    $userId = null;
                    if (class_exists('Session') && Session::isLoggedIn()) {
                        $userId = Session::userId();
                    } elseif (!empty($GLOBALS['api_user']['id'])) {
                        $userId = (int)$GLOBALS['api_user']['id'];
                    }

                    if (class_exists('RateLimiter')) {
                        $routeAction = 'route_' . md5($uri . '|' . $limit . '|' . $window);
                        $status = RateLimiter::statusUserOrIp($routeAction, $userId, $limit, $window, $ip);
                        
                        if (!headers_sent()) {
                            header("X-RateLimit-Limit: {$status['limit']}");
                            header("X-RateLimit-Remaining: {$status['remaining']}");
                            header("X-RateLimit-Reset: {$status['reset']}");
                        }

                        if (!$status['allowed']) {
                            if (!headers_sent()) {
                                http_response_code(429);
                                header('Retry-After: ' . $status['retry_in']);
                                header("X-RateLimit-Remaining: 0");
                            }
                            $isJson = (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
                                   || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
                                   || str_starts_with($uri, '/api/')
                                   || str_contains($uri, '/api/v1/');
                            if ($isJson) {
                                header('Content-Type: application/json; charset=utf-8');
                                echo json_encode([
                                    'success'     => false,
                                    'code'        => 429,
                                    'error'       => 'Too many requests. Rate limit exceeded. Please slow down and try again later.',
                                    'error_code'  => 'RATE_LIMIT_EXCEEDED',
                                    'retry_after' => $status['retry_in'],
                                ], JSON_UNESCAPED_SLASHES);
                            } else {
                                $viewFile = dirname(__DIR__, 2) . '/app/Views/errors/429.php';
                                if (file_exists($viewFile)) {
                                    $pageTitle = '429 - Too Many Requests';
                                    $errorMessage = 'Too many requests. Rate limit exceeded. Please wait a moment and try again.';
                                    $retrySeconds = $status['retry_in'];
                                    require $viewFile;
                                } else {
                                    echo "<!DOCTYPE html><html><head><title>429 - Too Many Requests</title></head><body><h1>429 - Too Many Requests</h1><p>You have exceeded the request rate limit. Please wait " . (int)$status['retry_in'] . " seconds and try again.</p></body></html>";
                                }
                            }
                            return false;
                        }
                    }
                    break;
                case 'cache':
                case 'cache_response':
                    $reqMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
                    if ($reqMethod === 'GET') {
                        $ttl = 60;
                        if (!empty($arg)) {
                            $cacheParts = explode(',', $arg);
                            $ttl = (int)$cacheParts[0];
                        }
                        $uri = $this->getUri();
                        $cacheKey = 'api_http_cache_' . md5($uri . '?' . http_build_query($_GET));
                        
                        if (class_exists('Cache')) {
                            $cached = \Cache::get($cacheKey);
                            if ($cached && is_array($cached) && isset($cached['payload'])) {
                                $etag = $cached['etag'] ?? ('"' . md5($cached['payload']) . '"');
                                if (!headers_sent()) {
                                    header('Content-Type: application/json; charset=utf-8');
                                    header('X-Content-Type-Options: nosniff');
                                    header('ETag: ' . $etag);
                                    header("Cache-Control: public, max-age={$ttl}, stale-while-revalidate=" . ($ttl * 2));
                                    header('X-Cache: HIT');
                                }
                                if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
                                    if (!headers_sent()) {
                                        http_response_code(304);
                                    }
                                    return false;
                                }
                                echo $cached['payload'];
                                return false;
                            }
                        }
                    }
                    break;
                default:
                    if (isset(self::$customMiddlewares[$name])) {
                        $handler = self::$customMiddlewares[$name];
                        if (is_callable($handler)) {
                            $res = call_user_func($handler, $arg);
                            if ($res === false) return false;
                        } elseif (is_string($handler) && class_exists($handler)) {
                            $instance = new $handler();
                            if (method_exists($instance, 'handle')) {
                                $res = $instance->handle($arg);
                                if ($res === false) return false;
                            }
                        }
                    }
                    break;
            }
        }
        return true;
    }
    
    /**
     * Match a route pattern against a URI
     */
    public function matchRoute(string $pattern, string $uri): array|false {
        // Convert route parameters {param} to regex
        $regex = preg_replace('/\{([a-zA-Z_]+)\}/', '(?P<$1>[^/]+)', $pattern);
        $regex = '#^' . $regex . '$#';
        
        if (preg_match($regex, $uri, $matches)) {
            // Filter to only named matches
            return array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
        }
        
        return false;
    }
    
    /**
     * Call controller action
     */
    private function callAction(string $controllerName, string $method, array $params): void {
        $normalized = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $controllerName);
        $controllerFile = APP_PATH . '/Controllers/' . $normalized . '.php';
        
        if (file_exists($controllerFile)) {
            require_once $controllerFile;
        }
        
        $resolvedClass = $controllerName;
        if (!class_exists($resolvedClass)) {
            $namespaced = 'App\\Controllers\\' . str_replace('/', '\\', $controllerName);
            if (class_exists($namespaced)) {
                $resolvedClass = $namespaced;
            } elseif (class_exists(basename($normalized))) {
                $resolvedClass = basename($normalized);
            } else {
                throw new Exception("Controller class not found: {$controllerName}");
            }
        }
        
        $controller = new $resolvedClass();
        
        if (!method_exists($controller, $method)) {
            throw new Exception("Method not found: {$resolvedClass}::{$method}");
        }
        
        call_user_func_array([$controller, $method], $params);
    }
    
    /**
     * Get clean URI from request
     */
    private function getUri(): string {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        
        // Remove query string
        if (($pos = strpos($uri, '?')) !== false) {
            $uri = substr($uri, 0, $pos);
        }
        
        // Remove base path (for subdirectory installations; in PHP cli-server dot-paths like .ics set SCRIPT_NAME to URI)
        $rawScript = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
        if (!(php_sapi_name() === 'cli-server' && !str_ends_with($rawScript, '.php'))) {
            $basePath = str_replace('\\', '/', dirname($rawScript));
            if ($basePath !== '/' && str_starts_with($uri, $basePath)) {
                $uri = substr($uri, strlen($basePath));
            }
        }
        
        // Clean up and normalize duplicate slashes
        $uri = preg_replace('#/{2,}#', '/', '/' . trim($uri, '/'));
        
        return $uri;
    }
    
    /**
     * Generate URL for a named route
     */
    public function url(string $name, array $params = []): string {
        if (!isset($this->namedRoutes[$name])) {
            return '#';
        }
        $url = $this->namedRoutes[$name];
        foreach ($params as $key => $value) {
            $url = str_replace('{' . $key . '}', $value, $url);
        }
        return BASE_URL . $url;
    }
    
    /**
     * Render HTTP 404 (or JSON/redirect for POST) when a route belongs to a globally disabled feature module.
     */
    private function renderDisabledModuleResponse(string $uri, string $moduleName, string $requestMethod): void {
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        $xhr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        $isApi = str_starts_with($uri, '/api/') || $xhr || str_contains($accept, 'application/json');
        if ($isApi) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error'   => $moduleName . ' is currently disabled by site administrator.',
                'code'    => 404,
            ]);
            return;
        }
        if (strtoupper($requestMethod) === 'POST') {
            if (class_exists('Session')) {
                Session::flash('error', $moduleName . ' is currently disabled by site administrator.');
            }
            header('Location: ' . url('/'));
            http_response_code(302);
            return;
        }
        $this->notFound();
    }

    /**
     * Find all registered HTTP methods matching a given URI path.
     *
     * @return string[]
     */
    private function findAllowedMethodsForUri(string $uri): array {
        $allowed = [];
        foreach ($this->routes as $verb => $routes) {
            foreach ($routes as $route) {
                if ($this->matchRoute($route['path'], $uri) !== false) {
                    $allowed[$verb] = true;
                    break;
                }
            }
        }
        if (isset($allowed['GET'])) {
            $allowed['HEAD'] = true;
        }
        $methods = array_keys($allowed);
        sort($methods);
        return $methods;
    }

    /**
     * Handle 405 Method Not Allowed
     *
     * @param string[] $allowedMethods
     */
    private function methodNotAllowed(array $allowedMethods, string $uri): void {
        $allowHeader = implode(', ', $allowedMethods);
        if (!headers_sent()) {
            http_response_code(405);
            header('Allow: ' . $allowHeader);
            header('X-Robots-Tag: noindex, nofollow');
        }

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json'))
            || (str_starts_with($uri, '/api/'));

        if ($isAjax) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success' => false,
                'error'   => 'Method Not Allowed',
                'code'    => 405,
            ], JSON_UNESCAPED_SLASHES);
            return;
        }

        $safeAllow = htmlspecialchars($allowHeader, ENT_QUOTES, 'UTF-8');
        $safeHomeUrl = htmlspecialchars(function_exists('url') ? url('/') : '/', ENT_QUOTES, 'UTF-8');
        $nonceAttr = class_exists(\App\Core\SecurityHeaders::class) ? \App\Core\SecurityHeaders::nonceAttr() : '';
        $pageTitle = '405 Method Not Allowed';
        $metaDescription = 'The requested HTTP method is not supported for this URL.';
        $metaRobots = 'noindex, nofollow';
        $isErrorPage = true;
        $content = '<section class="error-405-section">'
            . '<h1 class="error-405-title">405 &mdash; Method Not Allowed</h1>'
            . '<p class="error-405-desc">The requested HTTP method is not supported for this endpoint. Allowed methods: <code>' . $safeAllow . '</code>.</p>'
            . '<a href="' . $safeHomeUrl . '" class="btn btn-primary">Return Home</a>'
            . '</section>'
            . '<style' . $nonceAttr . '>'
            . '.error-405-section{padding:72px 20px;text-align:center;max-width:640px;margin:0 auto;}'
            . '.error-405-title{font-size:2rem;font-weight:800;margin:0 0 12px;}'
            . '.error-405-desc{color:var(--text-secondary,#64748b);margin:0 0 24px;line-height:1.6;}'
            . '</style>';

        $layoutFile = defined('VIEWS_PATH') ? VIEWS_PATH . '/layouts/main.php' : '';
        if ($layoutFile !== '' && file_exists($layoutFile)) {
            require $layoutFile;
        } else {
            echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>405 Method Not Allowed</title></head><body>' . $content . '</body></html>';
        }
    }

    /**
     * Handle 404
     */
    private function notFound(): void {
        $uri = $this->getUri();

        // 1. Check for active SEO redirects (preserving configured 301/302/307/308 status codes)
        if (class_exists('SeoService') || file_exists(__DIR__ . '/SeoService.php')) {
            require_once __DIR__ . '/SeoService.php';
            SeoService::handleRedirects();
            $redirectTarget = SeoService::checkRedirect($uri);
            if (!empty($redirectTarget)) {
                header("Location: " . $redirectTarget, true, 301);
                exit;
            }
            // 2. Automatically log 404 error event for SEO detection dashboard
            $ref = $_SERVER['HTTP_REFERER'] ?? null;
            $ua  = $_SERVER['HTTP_USER_AGENT'] ?? null;
            $ip  = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            SeoService::record404($uri, $ref, $ua, $ip);
        }

        http_response_code(404);
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json'))
            || (str_starts_with($uri, '/api/'));

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error'   => 'The requested resource or endpoint was not found.',
                'code'    => 404,
                'path'    => $uri,
            ]);
            return;
        }

        $viewFile = VIEWS_PATH . '/errors/404.php';
        if (file_exists($viewFile)) {
            if (!headers_sent()) {
                header('X-Robots-Tag: noindex, nofollow');
            }
            $pageTitle = 'Page Not Found';
            $metaDescription = 'The page you are looking for does not exist or has been moved.';
            $metaRobots = 'noindex, nofollow';
            $isErrorPage = true;
            $requested_url = $uri;
            
            ob_start();
            require $viewFile;
            $content = ob_get_clean();
            
            $layoutFile = VIEWS_PATH . '/layouts/main.php';
            if (file_exists($layoutFile)) {
                require $layoutFile;
            } else {
                echo $content;
            }
        } else {
            echo '<h1>404 - Page Not Found</h1>';
        }
    }
    
    private static ?array $disabledMenusCache = null;

    /**
     * Clear menu cache (e.g. after admin updates menus)
     */
    public static function clearMenuCache(): void {
        self::$disabledMenusCache = null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['_menu_cache']);
        }
    }

    /**
     * Check if a menu option is disabled by the admin
     */
    private function checkMenuDisabled(string $uri): ?string {
        if (Session::isLoggedIn() && Session::isRole(ROLE_ADMIN)) {
            return null; // Admins can always access all features
        }
        
        $normalizedUri = $uri;
        if (str_starts_with($normalizedUri, '/public/')) {
            $normalizedUri = '/' . substr($normalizedUri, 8);
        } else if ($normalizedUri === '/public') {
            $normalizedUri = '/';
        }

        if (self::$disabledMenusCache === null) {
            try {
                $fetchDisabledMenus = static function (): array {
                    $db = getDB();
                    $stmt = $db->query("SELECT label, link_path FROM menus WHERE is_active = 0");
                    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                };
                self::$disabledMenusCache = class_exists('Cache')
                    ? (array) Cache::remember('disabled_menus_list', 3600, $fetchDisabledMenus)
                    : $fetchDisabledMenus();
            } catch (Exception $e) {
                error_log('[Router::disabledMenus] ' . $e->getMessage());
                self::$disabledMenusCache = [];
            }
        }

        if (empty(self::$disabledMenusCache)) {
            return null;
        }

        foreach (self::$disabledMenusCache as $item) {
            $path = $item['link_path'] ?? '';
            if ($path !== '' && ($normalizedUri === $path || str_starts_with($normalizedUri, $path . '/') || str_starts_with($normalizedUri, $path . '?'))) {
                return $item['label'];
            }
        }

        return null;
    }
    
    /**
     * Show a clean feature-disabled placeholder page using layout
     */
    private function showFeatureDisabledPage(string $featureLabel): void {
        http_response_code(403);
        $pageTitle = $featureLabel . ' - Feature Offline';
        
        $nonceAttr = class_exists(\App\Core\SecurityHeaders::class) ? \App\Core\SecurityHeaders::nonceAttr() : '';
        $content = '
        <section class="feature-disabled-container">
            <div class="glass-card feat-off-card">
                <!-- Top decorative gradient line -->
                <div class="feat-off-topband"></div>
                
                <!-- Status Badge -->
                <div class="status-pulse-badge feat-off-badge">
                    <span class="pulse-dot feat-off-dot"></span>
                    Feature Offline
                </div>

                <!-- Animated Graphic Icon -->
                <div class="icon-wrapper feat-off-icon-wrap">
                    <i class="fas fa-rocket feat-off-icon"></i>
                </div>

                <!-- Heading -->
                <h1 class="feat-off-title">
                    ' . htmlspecialchars($featureLabel) . ' is <span class="feat-off-accent">Coming Soon</span>
                </h1>

                <!-- Subtitle/Description -->
                <p class="feat-off-desc">
                    This module has been temporarily deactivated by the site administrator or is currently undergoing scheduled upgrades. Please try again later.
                </p>

                <!-- Buttons -->
                <div class="feat-off-actions">
                    <a href="' . url('/dashboard') . '" class="btn btn-primary feat-off-btn">
                        <i class="fas fa-arrow-left"></i> Dashboard
                    </a>
                    <a href="' . url('/') . '" class="btn btn-outline feat-off-btn feat-off-btn-outline">
                        <i class="fas fa-home"></i> Return Home
                    </a>
                </div>
            </div>
        </section>
        <style' . $nonceAttr . '>
            .feature-disabled-container { min-height: 70vh; display: flex; align-items: center; justify-content: center; padding: 24px; box-sizing: border-box; }
            .feat-off-card { max-width: min(560px, 100%); width: 100%; padding: 40px 24px; background: var(--bg-secondary); border: 1px solid var(--border-color); border-radius: 20px; box-shadow: 0 12px 40px rgba(0, 0, 0, 0.04); text-align: center; position: relative; overflow: hidden; backdrop-filter: blur(10px); box-sizing: border-box; }
            .feat-off-topband { position: absolute; top: 0; left: 0; right: 0; height: 4px; background: linear-gradient(90deg, var(--primary) 0%, #b45309 100%); }
            .feat-off-badge { display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px; background: rgba(245, 158, 11, 0.14); border: 1px solid rgba(180, 83, 9, 0.25); border-radius: 30px; margin-bottom: 24px; color: #92400e; font-size: 0.85rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
            .feat-off-dot { width: 8px; height: 8px; border-radius: 50%; background: #b45309; display: inline-block; animation: pulseGlow 1.5s infinite; }
            .feat-off-icon-wrap { width: 88px; height: 88px; margin: 0 auto 24px; display: flex; align-items: center; justify-content: center; background: rgba(88, 86, 214, 0.06); border-radius: 50%; border: 1px solid rgba(88, 86, 214, 0.15); animation: floatAnimation 3s ease-in-out infinite; }
            .feat-off-icon { font-size: 2.5rem; color: var(--primary); }
            .feat-off-title { font-size: 2rem; font-weight: 800; color: var(--text-primary); margin: 0 0 12px 0; font-family: var(--font-heading, \'Outfit\', sans-serif); letter-spacing: -0.5px; line-height: 1.25; }
            .feat-off-accent { color: #92400e; }
            .feat-off-desc { font-size: 1.025rem; color: var(--text-secondary); line-height: 1.6; max-width: min(460px, 100%); margin: 0 auto 32px; font-family: var(--font-sans, \'Inter\', sans-serif); }
            .feat-off-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; max-width: min(380px, 100%); margin: 0 auto; }
            .feat-off-btn { flex: 1 1 min(100%, 150px); padding: 12px 20px; min-height: 44px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; gap: 8px; border-radius: 10px; transition: all 0.25s ease; }
            .feat-off-btn-outline { border: 1px solid var(--border-color); background: transparent; color: var(--text-primary); }
            @keyframes pulseGlow {
                0% { transform: scale(0.95); opacity: 0.5; box-shadow: 0 0 0 0 rgba(180, 83, 9, 0.6); }
                70% { transform: scale(1); opacity: 1; box-shadow: 0 0 0 6px rgba(180, 83, 9, 0); }
                100% { transform: scale(0.95); opacity: 0.5; box-shadow: 0 0 0 0 rgba(180, 83, 9, 0); }
            }
            @keyframes floatAnimation {
                0%, 100% { transform: translateY(0px) rotate(0deg); }
                50% { transform: translateY(-8px) rotate(3deg); }
            }
            .glass-card { transition: transform 0.3s ease, box-shadow 0.3s ease; }
            .glass-card:hover { transform: translateY(-4px); box-shadow: 0 16px 45px rgba(0, 0, 0, 0.08); }
            .btn-outline:hover { background: var(--bg-primary) !important; border-color: var(--text-muted) !important; }
        </style>';
        
        // Determine layout based on user session role
        $layout = 'main';
        if (Session::isLoggedIn()) {
            $layout = 'dashboard';
        }
        
        $layoutFile = VIEWS_PATH . '/layouts/' . $layout . '.php';
        if (file_exists($layoutFile)) {
            require $layoutFile;
        } else {
            echo $content;
        }
    }
}
