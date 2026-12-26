<?php
/**
 * NexHire - Base Controller
 * All controllers extend this class
 */

class Controller {
    
    /**
     * Render a view with a layout
     */
    protected function view(string $viewPath, array $data = [], string $layout = 'main'): void {
        // Extract data to make available in view
        extract($data);
        
        // Capture view content
        ob_start();
        $viewFile = VIEWS_PATH . '/' . str_replace('.', '/', $viewPath) . '.php';
        if (!file_exists($viewFile)) {
            // Support consistent kebab-case and snake_case naming conventions
            $kebabFile = VIEWS_PATH . '/' . str_replace(['.', '_'], ['/', '-'], $viewPath) . '.php';
            $snakeFile = VIEWS_PATH . '/' . str_replace(['.', '-'], ['/', '_'], $viewPath) . '.php';
            if (file_exists($kebabFile)) {
                $viewFile = $kebabFile;
            } elseif (file_exists($snakeFile)) {
                $viewFile = $snakeFile;
            } else {
                throw new Exception("View not found: {$viewPath}");
            }
        }
        try {
            require $viewFile;
            $content = ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            error_log("[NexHire View Render Error in {$viewPath}]: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            throw $e;
        }

        // Check if Turbo/PJAX fragment mode requested for dashboard
        $isPjax = isset($_SERVER['HTTP_X_PJAX']) 
            || isset($_SERVER['HTTP_X_FRAGMENT']) 
            || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest' && (isset($_SERVER['HTTP_X_TAB_NAV']) || isset($_GET['_fragment'])));
        
        if ($isPjax && $layout === 'dashboard') {
            $pjaxSiteName = function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : APP_NAME;
            $resolvedTitle = ($pageTitle ?? ($title ?? 'Dashboard')) . ' | ' . $pjaxSiteName;
            
            // Send PJAX headers
            header('X-PJAX: true');
            header('X-PJAX-Fragment: 1');
            header('X-PJAX-Title: ' . $resolvedTitle);
            header('X-PJAX-URL: ' . ($_SERVER['REQUEST_URI'] ?? ''));

            // Output toasts if any
            if (Session::hasFlash()) {
                echo '<div class="toast-container pjax-toasts" style="position:fixed; top:20px; right:20px; z-index:99999; display:flex; flex-direction:column; gap:10px">';
                foreach (Session::getFlash() as $type => $messages) {
                    foreach ($messages as $msg) {
                        $icon = match($type) { 'success' => 'fa-check-circle', 'error' => 'fa-exclamation-circle', 'warning' => 'fa-exclamation-triangle', default => 'fa-info-circle' };
                        echo '<div class="toast nh-toast-fluid alert-' . htmlspecialchars($type) . '" data-dismiss-self="1">';
                        echo '<i class="alert-icon fas ' . $icon . '"></i><span>' . htmlspecialchars($msg) . '</span></div>';
                    }
                }
                echo '</div>';
            }

            // Output title element and metadata for reliable extraction
            echo '<title>' . htmlspecialchars($resolvedTitle, ENT_QUOTES, 'UTF-8') . '</title>';
            echo '<div id="pjax-meta" data-title="' . htmlspecialchars($resolvedTitle, ENT_QUOTES, 'UTF-8') . '" data-url="' . htmlspecialchars($_SERVER['REQUEST_URI'] ?? '', ENT_QUOTES, 'UTF-8') . '" style="display:none;"></div>';
            
            // Output view content
            echo $content;

            // Include any extra JS if specified
            if (!empty($extraJs)) {
                $nonceAttr = class_exists(\App\Core\SecurityHeaders::class) ? \App\Core\SecurityHeaders::nonceAttr() : '';
                foreach ($extraJs as $js) {
                    echo '<script' . $nonceAttr . ' src="' . asset('js/' . $js) . '"></script>';
                }
            }

            // Close session after view rendering
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            return;
        }

        // Load layout
        $layoutFile = VIEWS_PATH . '/layouts/' . $layout . '.php';
        if (file_exists($layoutFile)) {
            if (($layout === 'dashboard' || $layout === 'auth') && !headers_sent()) {
                header('X-Robots-Tag: noindex, nofollow');
            }
            // Provide dashboard layout completeness data cleanly without view-level queries
            if ($layout === 'dashboard' && Session::isLoggedIn()) {
                if (!isset($showCompletenessWarning) || !isset($completenessPct)) {
                    $compData = self::resolveDashboardCompleteness();
                    $showCompletenessWarning = $compData['show'];
                    $completenessPct = $compData['pct'];
                    $completenessLink = $compData['link'];
                }
            }
            require $layoutFile;
        } else {
            echo $content;
        }

        // Close session after view and layout have consumed and persisted flash/tokens
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /**
     * Compute profile completeness for dashboard header safely without view-level queries
     */
    protected static function resolveDashboardCompleteness(): array {
        $res = ['show' => false, 'pct' => 100, 'link' => ''];
        $userId = Session::userId();
        if (!$userId) return $res;

        return Cache::remember('dash_comp_' . $userId, 180, function() use ($userId, $res) {
            try {
                $db = getDB();
                if (Session::isRole(ROLE_JOBSEEKER)) {
                    $stmt = $db->prepare("SELECT profile_completion FROM jobseeker_profiles WHERE user_id = ? LIMIT 1");
                    $stmt->execute([$userId]);
                    $pct = (int)$stmt->fetchColumn();
                    if ($pct < 100) {
                        return ['show' => true, 'pct' => $pct, 'link' => url('/seeker/profile')];
                    }
                } elseif (Session::isRole(ROLE_RECRUITER)) {
                    $stmt = $db->prepare("
                        SELECT rp.designation, rp.phone, c.logo_path, c.website, c.description,
                               c.address, c.pincode, c.industry, c.employee_count, rp.account_type
                        FROM recruiter_profiles rp
                        LEFT JOIN companies c ON rp.company_id = c.id AND c.deleted_at IS NULL
                        WHERE rp.user_id = ? LIMIT 1
                    ");
                    $stmt->execute([$userId]);
                    $c = $stmt->fetch();
                    if ($c) {
                        $rpPhone = !empty($c['phone']) ? \App\Core\Crypto::decryptField((string)$c['phone'], 'recruiter_profiles.phone', false) : '';
                        $compAddr = !empty($c['address']) ? \App\Core\Crypto::decryptField((string)$c['address'], 'companies.address', false) : '';
                        $score = 0;
                        if (!empty($c['designation'])) $score += 15;
                        if (!empty($rpPhone)) $score += 15;
                        if (!empty($c['logo_path'])) $score += 15;
                        if (!empty($c['website'])) $score += 15;
                        if (!empty($c['description'])) $score += 20;
                        if (!empty($compAddr) && !empty($c['pincode'])) $score += 10;
                        if (!empty($c['industry']) && !empty($c['employee_count'])) {
                            $score += 10;
                        } elseif (($c['account_type'] ?? 'company') !== 'company') {
                            $score += 10;
                        }
                        if ($score < 100) {
                            return ['show' => true, 'pct' => $score, 'link' => url('/recruiter/company')];
                        }
                    }
                }
            } catch (\Throwable $e) {
                error_log("Dashboard completeness check error: " . $e->getMessage());
            }

            return $res;
        });
    }
    
    /**
     * Render a view without layout
     */
    protected function partial(string $viewPath, array $data = []): void {
        extract($data);
        $viewFile = VIEWS_PATH . '/' . str_replace('.', '/', $viewPath) . '.php';
        if (file_exists($viewFile)) {
            require $viewFile;
        }
    }
    
    /**
     * Return JSON response with automatic ETag and 304 Not Modified cache support for GET requests
     */
    protected function json(array $data, int $statusCode = 200): void {
        $headers = func_num_args() > 2 && is_array(func_get_arg(2)) ? func_get_arg(2) : [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($statusCode === 200 && (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET')) {
            $etag = '"' . md5($json) . '"';
            header('ETag: ' . $etag);
            if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
                http_response_code(304);
                exit;
            }
        }
        if (!headers_sent()) {
            \sendHttpStatus($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            foreach ($headers as $header => $value) {
                header("{$header}: {$value}");
            }
            if (class_exists('\\App\\Core\\CorsService')) {
                \App\Core\CorsService::applyHeaders(false, $_SERVER['REQUEST_URI'] ?? '/');
            }
        }
        echo $json;
        if (!defined('TESTING') || !TESTING) {
            exit;
        }
    }

    /**
     * Standardized success JSON response
     *
     * @param mixed $data Payload to return
     * @param string $message User-facing or API message
     * @param int $statusCode HTTP status code (default: 200)
     * @param array $extra Additional top-level keys to merge
     */
    protected function success(mixed $data = [], string $message = 'Success', int $statusCode = 200, array $extra = []): void {
        $payload = array_merge([
            'success' => true,
            'message' => $message,
            'data'    => $data,
        ], $extra);
        $this->json($payload, $statusCode);
    }

    /**
     * Standardized legacy AJAX JSON helper used by location & admin panels
     */
    protected function ajaxResponse(bool $success, string $message = '', array $data = [], int $statusCode = 200): void {
        if (headers_sent()) {
            return;
        }
        $this->json([
            'success' => $success,
            'message' => $message,
            'data'    => $data,
        ], $statusCode);
    }

    /**
     * Standardized error JSON response
     *
     * @param string $message User-facing error message
     * @param int $statusCode HTTP status code (default: 400)
     * @param array $errors Field-specific validation or diagnostic errors
     * @param array $extra Additional top-level keys to merge
     */
    protected function error(string $message = 'An error occurred', int $statusCode = 400, array $errors = [], array $extra = []): void {
        $payload = array_merge([
            'success' => false,
            'error'   => $message,
            'errors'  => $errors,
            'code'    => $statusCode,
        ], $extra);
        $this->json($payload, $statusCode);
    }

    /**
     * Unified response handler: automatically branches to JSON for AJAX/API requests
     * or session flash + redirect for standard HTTP browser requests.
     *
     * @param bool $success Whether the operation succeeded
     * @param string $message Message to present or flash
     * @param array $data Data for AJAX response
     * @param string|null $redirectUrl Target URL for browser redirect (defaults to back())
     * @param int $statusCode HTTP status code for AJAX responses (default: 200 for success, 400 for error)
     */
    protected function respondWith(bool $success, string $message, array $data = [], ?string $redirectUrl = null, int $statusCode = 0): void {
        if ($statusCode === 0) {
            $statusCode = $success ? 200 : 400;
        }

        if ($this->isAjax()) {
            if ($success) {
                $this->success($data, $message, $statusCode);
            } else {
                $this->error($message, $statusCode, $data);
            }
            return;
        }

        $flashType = $success ? 'success' : ($statusCode >= 500 ? 'error' : ($statusCode === 400 ? 'error' : 'warning'));
        $this->flash($flashType, $message);

        if ($redirectUrl !== null) {
            $this->redirect($redirectUrl);
        } else {
            $this->back();
        }
    }

    /**
     * Compute and normalize pagination parameters across controllers
     *
     * @param int $total Total item count
     * @param int $defaultPerPage Default items per page (default: 15)
     * @param int $maxPerPage Maximum allowed items per page (default: 100)
     * @param string $pageParam Query parameter name for current page (default: 'page')
     * @return array
     */
    protected function paginate(int $total, int $defaultPerPage = 15, int $maxPerPage = 100, string $pageParam = 'page'): array {
        $page = max(1, $this->inputInt($pageParam, 1));
        $perPage = max(1, min($maxPerPage, $this->inputInt('per_page', $defaultPerPage)));
        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages && $total > 0) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        return [
            'page'       => $page,
            'perPage'    => $perPage,
            'offset'     => $offset,
            'total'      => $total,
            'totalPages' => $totalPages,
            'hasPrev'    => $page > 1,
            'hasNext'    => $page < $totalPages,
            'prevPage'   => $page > 1 ? $page - 1 : null,
            'nextPage'   => $page < $totalPages ? $page + 1 : null,
        ];
    }
    
    /**
     * Redirect to a URL with CRLF injection and open redirect prevention
     */
    protected function redirect(string $url): void {
        $this->performInternalRedirect($url, 302);
    }

    /**
     * Permanent HTTP 301 redirect reusing internal redirect validation.
     */
    protected function redirectPermanent(string $url): void {
        $this->performInternalRedirect($url, 301);
    }

    /**
     * Core internal redirect helper with CRLF injection and open redirect prevention.
     */
    private function performInternalRedirect(string $url, int $statusCode = 302): void {
        $cleanUrl = trim(str_replace(["\r", "\n", "%0d", "%0a", "%0D", "%0A"], '', $url));
        // Neutralize protocol-relative open redirect attacks like //evil.com or /\evil.com
        if (str_starts_with($cleanUrl, '//') || str_starts_with($cleanUrl, '/\\') || str_starts_with($cleanUrl, '\\')) {
            $cleanUrl = '/' . ltrim($cleanUrl, '/\\');
        }
        // Neutralize dangerous pseudo-protocols like javascript: or data:
        if (preg_match('/^\s*(javascript|data|vbscript):/i', $cleanUrl)) {
            $cleanUrl = url('/dashboard');
        }

        // If an absolute URL is passed, verify it points to our application host
        if (preg_match('/^https?:\/\//i', $cleanUrl)) {
            $destHost = parse_url($cleanUrl, PHP_URL_HOST);
            $appBase = defined('BASE_URL') ? BASE_URL : (defined('APP_URL') ? APP_URL : 'http://localhost');
            $appHost = parse_url($appBase, PHP_URL_HOST);
            $serverHost = $_SERVER['HTTP_HOST'] ?? $appHost;
            if ($serverHost && str_contains($serverHost, ':')) {
                $serverHost = explode(':', $serverHost)[0];
            }
            if ($destHost && strtolower($destHost) !== strtolower((string)$appHost) && strtolower($destHost) !== strtolower((string)$serverHost)) {
                // External host detected in redirect — sanitize to safe dashboard
                $cleanUrl = url('/dashboard');
            }
        }

        if (!headers_sent()) {
            header("Location: {$cleanUrl}", true, $statusCode);
        }
        if (!defined('TESTING') || !TESTING) {
            exit;
        }
    }

    /**
     * Redirect to an external URL (used for advertisements, OAuth providers, payment gateways)
     */
    protected function redirectExternal(string $url): void {
        $cleanUrl = str_replace(["\r", "\n", "%0d", "%0a", "%0D", "%0A"], '', $url);
        // Neutralize dangerous pseudo-protocols like javascript: or data:
        if (preg_match('/^\s*(javascript|data|vbscript):/i', $cleanUrl)) {
            $cleanUrl = url('/jobs');
        }
        // Neutralize protocol-relative open redirect attacks like //evil.com
        if (str_starts_with($cleanUrl, '//') || str_starts_with($cleanUrl, '/\\')) {
            $cleanUrl = '/' . ltrim($cleanUrl, '/\\');
        }
        if (!preg_match('/^https?:\/\//i', $cleanUrl) && !str_starts_with($cleanUrl, '/')) {
            $cleanUrl = 'https://' . $cleanUrl;
        } elseif (str_starts_with($cleanUrl, '/')) {
            $cleanUrl = url($cleanUrl);
        }
        if (!headers_sent()) {
            header("Location: {$cleanUrl}");
        }
        if (!defined('TESTING') || !TESTING) {
            exit;
        }
    }
    
    /**
     * Redirect back to previous page safely, strictly validating against application host
     */
    protected function back(): void {
        $referer = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        $fallbackUrl = url('/dashboard');

        if ($referer === '') {
            $this->redirect($fallbackUrl);
            return;
        }

        // Safe relative path support (must start with '/' but not '//' or '/\', no CRLF)
        if (str_starts_with($referer, '/') && !str_starts_with($referer, '//') && !str_starts_with($referer, '/\\') && !preg_match('/[\r\n]/', $referer)) {
            $this->redirect(url($referer));
            return;
        }

        $refHost = parse_url($referer, PHP_URL_HOST);
        $appBase = defined('BASE_URL') ? BASE_URL : (defined('APP_URL') ? APP_URL : 'http://localhost');
        $appHost = parse_url($appBase, PHP_URL_HOST);
        $serverHost = $_SERVER['HTTP_HOST'] ?? $appHost;
        if ($serverHost && str_contains($serverHost, ':')) {
            $serverHost = explode(':', $serverHost)[0];
        }

        // Only allow redirect if referer host matches application host or server host
        if ($refHost && (strtolower($refHost) === strtolower((string)$appHost) || strtolower($refHost) === strtolower((string)$serverHost))) {
            $this->redirect($referer);
            return;
        }

        $this->redirect($fallbackUrl);
    }
    
    /**
     * Set flash message
     */
    protected function flash(string $type, string $message): void {
        Session::setFlash($type, $message);
    }
    
    /**
     * Get all incoming request inputs (merged $_GET, $_POST, and parsed JSON body)
     */
    protected function all(): array {
        $data = array_merge($_GET, $_POST);
        
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains(strtolower($contentType), 'application/json')) {
            $rawBody = file_get_contents('php://input');
            if ($rawBody) {
                $decoded = json_decode($rawBody, true);
                if (is_array($decoded)) {
                    $data = array_merge($data, $decoded);
                }
            }
        }
        
        return $data;
    }

    /**
     * Declarative Server-Side Schema Validation (Zod-Equivalent for PHP)
     * Validates input against an App\Core\ObjectSchema.
     * Automatically rejects unallowed types, lengths, ranges, and unknown fields.
     *
     * @param mixed $schema
     * @param array|null $data
     * @return array Validated, type-cast, and sanitized data
     * @throws \App\Core\ValidationException
     */
    protected function validate(mixed $schema, ?array $data = null): array {
        $input = $data ?? $this->all();

        if ($schema instanceof \App\Core\ObjectSchema) {
            $res = $schema->safeParse($input);
            if (!$res['success']) {
                if ($this->isAjax() || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
                    $this->json([
                        'success' => false,
                        'error'   => 'Validation failed: The provided payload is invalid.',
                        'errors'  => $res['errors'],
                        'code'    => 422
                    ], 422);
                    exit;
                }

                // Web form handling: Flash errors and previous input to session and redirect back
                Session::set('_validation_errors', $res['errors']);
                $safeOld = [];
                foreach ($input as $k => $v) {
                    if (is_string($k) && !preg_match('/(password|token|secret|otp)/i', $k)) {
                        $safeOld[$k] = $v;
                    }
                }
                Session::set('_old_input', $safeOld);

                $firstError = 'Please correct the highlighted form errors.';
                foreach ($res['errors'] as $errs) {
                    if (!empty($errs)) {
                        $firstError = $errs[0];
                        break;
                    }
                }
                $this->flash('error', $firstError);
                $this->back();
                exit;
            }
            return $res['data'];
        }

        return $input;
    }

    /**
     * Get POST/GET data with recursive sanitization and XSS protection
     */
    protected function input(string $key, $default = null, bool $allowHtml = false): mixed {
        $value = $_POST[$key] ?? $_GET[$key] ?? $default;
        return $this->sanitizeInputValue($value, $allowHtml);
    }

    /**
     * Get validated, length-bounded string input
     */
    protected function inputString(string $key, string $default = '', int $maxLength = 10000, bool $allowHtml = false): string {
        $val = $this->input($key, $default, $allowHtml);
        if (is_array($val)) {
            $val = reset($val);
        }
        if (!is_scalar($val)) {
            return $default;
        }
        $str = trim((string)$val);
        if ($maxLength > 0 && mb_strlen($str) > $maxLength) {
            $str = mb_substr($str, 0, $maxLength);
        }
        return $str;
    }

    /**
     * Get validated integer input with optional range constraints
     */
    protected function inputInt(string $key, int $default = 0, ?int $min = null, ?int $max = null): int {
        $val = $_POST[$key] ?? $_GET[$key] ?? null;
        if ($val === null || is_array($val) || filter_var($val, FILTER_VALIDATE_INT) === false) {
            return $default;
        }
        $intVal = (int)$val;
        if ($min !== null && $intVal < $min) {
            return $min;
        }
        if ($max !== null && $intVal > $max) {
            return $max;
        }
        return $intVal;
    }

    /**
     * Get validated float input with optional range constraints
     */
    protected function inputFloat(string $key, float $default = 0.0, ?float $min = null, ?float $max = null): float {
        $val = $_POST[$key] ?? $_GET[$key] ?? null;
        if ($val === null || is_array($val) || filter_var($val, FILTER_VALIDATE_FLOAT) === false) {
            return $default;
        }
        $floatVal = (float)$val;
        if ($min !== null && $floatVal < $min) {
            return $min;
        }
        if ($max !== null && $floatVal > $max) {
            return $max;
        }
        return $floatVal;
    }

    /**
     * Get validated boolean input
     */
    protected function inputBool(string $key, bool $default = false): bool {
        $val = $_POST[$key] ?? $_GET[$key] ?? null;
        if ($val === null) {
            return $default;
        }
        return in_array($val, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    /**
     * Get validated array input with item count bound
     */
    protected function inputArray(string $key, array $default = [], int $maxItems = 100): array {
        $val = $_POST[$key] ?? $_GET[$key] ?? $default;
        if (!is_array($val)) {
            return $default;
        }
        if (count($val) > $maxItems) {
            $val = array_slice($val, 0, $maxItems);
        }
        return $this->sanitizeInputValue($val, false);
    }

    /**
     * Get validated SEO slug (alphanumeric and single hyphens)
     */
    protected function inputSlug(string $key, string $default = '', int $maxLength = 100): string {
        $val = $this->inputString($key, $default, $maxLength);
        $clean = preg_replace('/[^a-z0-9\-]/', '-', strtolower($val));
        $clean = trim(preg_replace('/-+/', '-', $clean), '-');
        return $clean ?: $default;
    }

    /**
     * Get validated email address
     */
    protected function inputEmail(string $key, string $default = ''): string {
        $val = strtolower(trim($this->inputString($key, $default, 254)));
        if (!filter_var($val, FILTER_VALIDATE_EMAIL)) {
            return $default;
        }
        return $val;
    }

    /**
     * Get validated person/entity name (letters, spaces, dots, hyphens, apostrophes)
     */
    protected function inputName(string $key, string $default = '', int $maxLength = 100): string {
        $val = $this->inputString($key, $default, $maxLength);
        $clean = preg_replace('/[^\p{L}\s\.\'\-]/u', '', $val);
        $clean = preg_replace('/\s+/', ' ', trim($clean));
        return $clean ?: $default;
    }

    /**
     * Sanitize input values recursively to prevent XSS, null bytes, and control character injection
     */
    protected function sanitizeInputValue(mixed $value, bool $allowHtml = false): mixed {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = $this->sanitizeInputValue($v, $allowHtml);
            }
            return $value;
        }
        if (is_string($value)) {
            // Strip null bytes and non-printable control characters except \r, \n, \t
            $value = str_replace(chr(0), '', trim($value));
            $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
            // Neutralize dangerous unicode bidirectional override characters
            $value = str_replace(["\xE2\x80\xAE", "\xE2\x80\xAD", "\xE2\x80\xAC"], '', $value);
            // Ensure clean valid UTF-8
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');

            if ($allowHtml) {
                return $this->sanitizeRichTextHtml($value);
            } else {
                $value = preg_replace('/<(script|style)\b[^>]*>(.*?)<\/\1>/is', '', $value);
                return strip_tags($value);
            }
        }
        return $value;
    }

    /**
     * DOMDocument-based strict HTML sanitizer with whitelist enforcement
     */
    protected function sanitizeRichTextHtml(string $html): string {
        return function_exists('sanitizeHtml') ? sanitizeHtml($html) : strip_tags($html);
    }
    
    /**
     * Get all POST data
     */
    protected function allInput(): array {
        return array_merge($_GET, $_POST);
    }
    
    /**
     * Check if request is POST
     */
    protected function isPost(): bool {
        return $_SERVER['REQUEST_METHOD'] === 'POST';
    }
    
    /**
     * Check if request is AJAX
     */
    protected function isAjax(): bool {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $isPjaxFragment = (isset($_SERVER['HTTP_X_PJAX']) || isset($_SERVER['HTTP_X_FRAGMENT']) || isset($_SERVER['HTTP_X_TAB_NAV']))
            && !str_contains($accept, 'application/json');
        if ($isPjaxFragment) {
            return false;
        }
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
            strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            return true;
        }
        if (str_contains($accept, 'application/json')) {
            return true;
        }
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains(strtolower($contentType), 'application/json')) {
            return true;
        }
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        $path = parse_url($requestUri, PHP_URL_PATH) ?? '';
        return str_starts_with($path, '/api/');
    }
    
    /**
     * Validate CSRF token supporting form inputs, custom headers, and raw JSON bodies
     */
    protected function validateCsrf(): bool {
        $token = func_num_args() > 0 ? func_get_arg(0) : null;
        if (empty($token)) {
            $token = $this->input(defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf_token');
        }
        if (empty($token)) {
            $token = $this->input('csrf_token') ?? $this->input('_token');
        }
        if (empty($token)) {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_SERVER['HTTP_X_XSRF_TOKEN'] ?? '';
        }
        if (empty($token) && !empty($_SERVER['CONTENT_TYPE']) && str_contains(strtolower($_SERVER['CONTENT_TYPE']), 'application/json')) {
            $rawInput = file_get_contents('php://input');
            if ($rawInput) {
                $jsonData = json_decode((string) $rawInput, true);
                if (is_array($jsonData)) {
                    $token = $jsonData[defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf_token']
                          ?? $jsonData['csrf_token']
                          ?? $jsonData['_token']
                          ?? '';
                }
            }
        }
        if (!Session::validateCsrfToken($token)) {
            if ($this->isAjax()) {
                $this->json([
                    'success' => false,
                    'error'   => 'Security token expired or invalid (CSRF mismatch). Please refresh the page and try again.',
                    'code'    => 419
                ], 419);
                return false;
            }
            $this->render419('Invalid or missing security token (CSRF). Please refresh the page and try again.');
            return false;
        }
        return true;
    }
    
    /**
     * Require authentication
     */
    protected function requireAuth(): void {
        if (!Session::isLoggedIn()) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => __('auth.login_required')], 401);
                return;
            }
            Session::set('intended_url', $_SERVER['REQUEST_URI'] ?? '/');
            $this->flash('warning', __('auth.login_required'));
            
            // Check if requesting an admin path
            $requestUri = $_SERVER['REQUEST_URI'] ?? '';
            $parsedPath = parse_url($requestUri, PHP_URL_PATH) ?? '';
            $subPath = str_replace(dirname($_SERVER['SCRIPT_NAME']), '', $parsedPath);
            $subPath = '/' . ltrim($subPath, '/');
            
            if (str_starts_with($subPath, '/admin')) {
                $adminLoginPath = getSetting('admin_login_path', 'admin-login');
                $this->redirect(url('/' . $adminLoginPath));
            } else {
                $this->redirect(url('/login'));
            }
            return;
        }
        
        // Enforce instant active session invalidation for suspended or deleted accounts
        // and synchronize session role with database in real-time
        $userId = (int) Session::userId();
        if (self::$cachedCurrentUser === null || (int)(self::$cachedCurrentUser['id'] ?? 0) !== $userId) {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $rawUser = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            self::$cachedCurrentUser = $rawUser
                ? (class_exists('User')
                    ? User::decryptRecord($rawUser)
                    : \App\Core\Crypto::decryptRow($rawUser, ['mobile' => 'users.mobile'], false))
                : null;
        }
        $userRecord = self::$cachedCurrentUser;

        if (!$userRecord || !empty($userRecord['deleted_at']) || in_array($userRecord['status'], ['suspended', 'banned', 'deleted'])) {
            self::$cachedCurrentUser = null;
            Session::logout();
            if ($this->isAjax()) {
                $this->json([
                    'success' => false,
                    'account_suspended' => true,
                    'message' => 'Your account access has been suspended, banned, or deleted.'
                ], 403);
                return;
            }
            $this->flash('error', 'Your account has been suspended, banned, or deleted. Access denied.');
            $this->redirect(url('/login'));
            return;
        }

        // Enforce limited session for unverified users
        if (in_array($userRecord['status'], ['unverified', 'pending'])) {
            $currentUri = $_SERVER['REQUEST_URI'] ?? '';
            $parsedPath = parse_url($currentUri, PHP_URL_PATH) ?? '';
            $subPath = str_replace(dirname($_SERVER['SCRIPT_NAME']), '', $parsedPath);
            $subPath = '/' . ltrim($subPath, '/');

            // Whitelisted paths for unverified session:
            $isWhitelisted = str_starts_with($subPath, '/verify-account') || 
                             str_starts_with($subPath, '/verify-otp') || 
                             str_starts_with($subPath, '/resend-otp') || 
                             str_starts_with($subPath, '/logout') || 
                             str_starts_with($subPath, '/api/verify-account');

            if (!$isWhitelisted) {
                $email  = $userRecord['email'];
                $mobile = $userRecord['mobile'] ?? '';
                $userId = $userRecord['id'];

                Session::remove('user_id');
                Session::remove('logged_in');
                Session::remove('user_role');
                Session::remove('role');
                Session::remove('user_status');
                self::$cachedCurrentUser = null;

                Session::set('verify_email',   $email);
                Session::set('verify_mobile',  $mobile);
                Session::set('verify_user_id', $userId);
                Session::set('otp_type',       'registration');

                if ($this->isAjax()) {
                    $this->json([
                        'success' => false,
                        'unverified' => true,
                        'message' => 'Account verification required. Please complete verification to access this feature.',
                        'redirect' => url('/verify-otp')
                    ], 403);
                    return;
                }
                $this->flash('warning', 'Please complete your account verification to access this feature.');
                $this->redirect(url('/verify-otp'));
                return;
            }
        }

        // Global session invalidation across all devices if password was changed/reset
        $sessionVersion = Session::get('session_version');
        $dbSessionVersion = (int)($userRecord['session_version'] ?? 1);
        if ($sessionVersion !== null && (int)$sessionVersion !== $dbSessionVersion) {
            self::$cachedCurrentUser = null;
            Session::logout();
            if ($this->isAjax()) {
                $this->json([
                    'success' => false,
                    'session_expired' => true,
                    'message' => 'Your session has expired due to a password change. Please log in again.'
                ], 401);
                return;
            }
            $this->flash('warning', 'Your password was changed on another device. Please log in again.');
            $this->redirect(url('/login'));
            return;
        }

        // Keep session role and status synchronized in real-time
        if (!empty($userRecord['role']) && $userRecord['role'] !== Session::get('user_role')) {
            Session::set('user_role', $userRecord['role']);
            Session::set('role', $userRecord['role']);
        }
        if (!empty($userRecord['status']) && $userRecord['status'] !== Session::get('user_status')) {
            Session::set('user_status', $userRecord['status']);
        }
    }
    
    /**
     * Require specific role
     */
    protected function requireRole(string ...$roles): void {
        $this->requireAuth();
        if (!Session::isLoggedIn()) {
            return;
        }
        $userRole = Session::get('user_role');
        if (!in_array($userRole, $roles)) {
            $currentUri = $_SERVER['REQUEST_URI'] ?? '';
            $userName = Session::get('user_name') ?? 'Unknown User';
            $userId = Session::userId() ?: 0;
            $requiredRolesStr = implode(', ', $roles);

            logActivity(
                'access_denied_403',
                "Access Denied (403): User #{$userId} ({$userName}) with role '{$userRole}' attempted to access '{$currentUri}' (requires: [{$requiredRolesStr}]).",
                'security',
                $userId
            );

            $this->render403(__('auth.access_denied'), [
                'current_role'   => $userRole,
                'required_roles' => $roles,
                'requested_url'  => $currentUri,
                'user_name'      => $userName,
                'user_id'        => $userId,
                'already_logged' => true
            ]);
            return;
        }

        if ($userRole === ROLE_ADMIN && PHP_SAPI !== 'cli' && !defined('IN_UNIT_TEST')) {
            $activeAdmin = $this->currentUser();
            if (!$activeAdmin || empty($activeAdmin['two_factor_enabled']) || empty($activeAdmin['two_factor_secret'])) {
                $uid = (int) ($activeAdmin['id'] ?? Session::userId() ?? 0);
                if ($this->isAjax()) {
                    $this->json([
                        'success' => false,
                        'error'   => 'Mandatory Two-Factor Authentication setup is required for administrator accounts.',
                        'redirect' => url('/login/2fa/setup'),
                    ], 403);
                    exit;
                }
                Session::destroy();
                Session::start();
                if ($uid > 0 && class_exists('TwoFactorService')) {
                    $plainSecret = TwoFactorService::generateSecret(16);
                    Session::set('2fa_setup_pending_user_id', $uid);
                    Session::set('2fa_setup_secret', TwoFactorService::encryptSecret($plainSecret));
                }
                Session::flash('info', 'Two-Factor Authentication is mandatory for administrator accounts. Complete setup to access the Admin panel.');
                $this->redirect(url('/login/2fa/setup'));
                exit;
            }
        }
    }

    /**
     * Assert that the current authenticated user owns the specified resource or has administrator privileges.
     * Prevents IDOR (Insecure Direct Object References) and unauthorized cross-tenant data tampering.
     */
    protected function requireOwnership(int|string|null $resourceOwnerId, string $resourceName = 'record'): bool {
        $this->requireAuth();
        $userId = (int) Session::userId();
        $ownerId = (int) $resourceOwnerId;
        $userRole = Session::get('user_role');

        // Administrators hold platform-wide override governance
        if ($userRole === ROLE_ADMIN) {
            return true;
        }

        if ($ownerId <= 0 || $userId !== $ownerId) {
            $currentUri = $_SERVER['REQUEST_URI'] ?? '';
            logActivity(
                'ownership_violation_403',
                "Ownership Violation (403): User #{$userId} attempted unauthorized access to {$resourceName} owned by #{$ownerId} at '{$currentUri}'.",
                'security',
                $userId
            );

            if ($this->isAjax()) {
                $this->json([
                    'success'    => false,
                    'error'      => "Unauthorized access: You do not own this {$resourceName}.",
                    'error_code' => 'FORBIDDEN'
                ], 403);
                exit;
            }

            $this->render403("You do not have permission to access or modify this {$resourceName}.", [
                'current_role'   => $userRole,
                'user_id'        => $userId,
                'requested_url'  => $currentUri,
                'already_logged' => true
            ]);
            exit;
        }

        return true;
    }

    /**
     * Verify that the current recruiter's associated company has passed KYC moderation.
     * Prevents unverified companies from posting jobs, messaging candidates, or searching talent.
     */
    protected function assertCompanyVerified(string $action = 'post jobs'): bool {
        $userId = Session::userId();
        if (!$userId) {
            $this->redirect(url('/login'));
            return false;
        }

        $db = getDB();
        $stmt = $db->prepare("
            SELECT c.id, c.name, c.is_verified, c.kyc_status, c.status as company_status, rp.account_type
            FROM recruiter_profiles rp
            JOIN companies c ON rp.company_id = c.id
            WHERE rp.user_id = ? LIMIT 1
        ");
        $stmt->execute([$userId]);
        $company = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$company || (int)$company['is_verified'] !== 1) {
            $msg = "Company verification pending KYC approval. You cannot {$action} until your company documents have been reviewed and verified by an administrator.";
            if ($this->isAjax()) {
                $this->json([
                    'success' => false,
                    'kyc_pending' => true,
                    'error' => $msg,
                    'redirect' => url('/recruiter/company')
                ], 403);
                return false;
            }
            $this->flash('warning', $msg);
            $this->redirect(url('/recruiter/company'));
            return false;
        }

        return true;
    }

    /**
     * Render standardized 403 Access Denied page
     */
    protected function render403(string $message = 'Access Denied', array $context = []): void {
        if (!headers_sent()) {
            http_response_code(403);
            header('X-Robots-Tag: noindex, nofollow');
        }
        $currentUri = $_SERVER['REQUEST_URI'] ?? '';
        $userRole = Session::get('user_role') ?? 'guest';
        $userId = Session::userId() ?: 0;
        $userName = Session::get('user_name') ?? '';

        if (empty($context['already_logged'])) {
            if (class_exists('App\\Services\\AuditService')) {
                \App\Services\AuditService::logForbidden($currentUri, $message, $userId ?: null, $userRole, $context);
            } else {
                logActivity(
                    'access_denied_403',
                    "Access Denied (403): '{$currentUri}'. Message: {$message}. Role: '{$userRole}'.",
                    'security',
                    $userId
                );
            }
        }

        if ($this->isAjax()) {
            $this->json(['success' => false, 'error' => $message, 'context' => $context], 403);
            return;
        }

        $viewData = array_merge([
            'pageTitle'      => 'Access Denied',
            'errorMessage'   => $message,
            'current_role'   => $userRole,
            'required_roles' => [],
            'requested_url'  => $currentUri,
            'user_name'      => $userName,
            'user_id'        => $userId
        ], $context);

        $this->view('errors.403', $viewData);
        if (!defined('TESTING') || !TESTING) {
            exit;
        }
    }

    /**
     * Render a custom 419 Page Expired response for CSRF failures
     */
    protected function render419(string $message = 'Your security token has expired or is invalid. Please refresh the page and try again.'): void {
        if (!headers_sent()) {
            \sendHttpStatus(419);
            header('X-Robots-Tag: noindex, nofollow');
        }

        if ($this->isAjax()) {
            $this->json([
                'success' => false,
                'error'   => $message,
                'code'    => 419
            ], 419);
            return;
        }

        $viewFile = defined('VIEWS_PATH') ? VIEWS_PATH . '/errors/419.php' : dirname(__DIR__) . '/Views/errors/419.php';
        if (file_exists($viewFile)) {
            $errorMessage = $message;
            include $viewFile;
        } else {
            echo '<h1>419 - Page Expired</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
        }
        if (!defined('TESTING') || !TESTING) {
            exit;
        }
    }

    /**
     * Render a custom 429 Too Many Requests response with RateLimit headers
     */
    protected function render429(string $message = 'Too Many Requests', array $status = []): void {
        $retryAfter = max(1, (int)($status['retry_in'] ?? $status['retry_after'] ?? 60));
        $limit = max(1, (int)($status['limit'] ?? 10));
        $reset = (int)($status['reset'] ?? (time() + $retryAfter));

        if (!headers_sent()) {
            http_response_code(429);
            header("Retry-After: {$retryAfter}");
            header("X-RateLimit-Limit: {$limit}");
            header("X-RateLimit-Remaining: 0");
            header("X-RateLimit-Reset: {$reset}");
            header('X-Robots-Tag: noindex, nofollow');
        }

        if ($this->isAjax() || (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) || (isset($_SERVER['REQUEST_URI']) && (str_starts_with($_SERVER['REQUEST_URI'], '/api/') || str_contains($_SERVER['REQUEST_URI'], '/api/v1/')))) {
            $this->json([
                'success'     => false,
                'code'        => 429,
                'error'       => $message,
                'error_code'  => 'RATE_LIMIT_EXCEEDED',
                'retry_after' => $retryAfter,
            ], 429);
            return;
        }

        $viewFile = defined('VIEWS_PATH') ? VIEWS_PATH . '/errors/429.php' : dirname(__DIR__) . '/Views/errors/429.php';
        if (file_exists($viewFile)) {
            $pageTitle = '429 - Too Many Requests';
            $errorMessage = $message;
            $retrySeconds = $retryAfter;
            $requested_url = $_SERVER['REQUEST_URI'] ?? '';
            include $viewFile;
        } else {
            echo '<h1>429 - Too Many Requests</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
        }
        if (!defined('TESTING') || !TESTING) {
            exit;
        }
    }
    
    /**
     * Render a custom 404 Not Found error page
     */
    protected function render404(): void {
        $args = func_get_args();
        $title = (isset($args[0]) && is_string($args[0])) ? $args[0] : 'Page Not Found';
        $message = (isset($args[1]) && is_string($args[1])) ? $args[1] : '';
        $context = (isset($args[2]) && is_array($args[2])) ? $args[2] : [];
        if (!headers_sent()) {
            http_response_code(404);
            header('X-Robots-Tag: noindex, nofollow');
        }
        $currentUri = $_SERVER['REQUEST_URI'] ?? '';
        
        if ($this->isAjax()) {
            $this->json(['success' => false, 'error' => $message ?: $title], 404);
            return;
        }

        $viewData = array_merge([
            'pageTitle'       => $title,
            'metaDescription' => $message ?: 'The page you are looking for does not exist or has been moved.',
            'errorMessage'    => $message,
            'requested_url'   => $currentUri,
        ], $context);

        $this->view('errors.404', $viewData);
        if (!defined('TESTING') || !TESTING) {
            exit;
        }
    }
    
    /**
     * Request-level memoized authenticated user
     */
    protected static ?array $cachedCurrentUser = null;

    /**
     * Clear per-request cached current user so live status/role changes are re-queried immediately.
     */
    public static function clearCachedCurrentUser(): void {
        self::$cachedCurrentUser = null;
    }

    /**
     * Get current authenticated user (with per-request memoization)
     */
    protected function currentUser(): ?array {
        if (!Session::isLoggedIn()) return null;
        $userId = (int) Session::get('user_id');
        if (self::$cachedCurrentUser !== null && (int)(self::$cachedCurrentUser['id'] ?? 0) === $userId) {
            return self::$cachedCurrentUser;
        }
        $userModel = new User();
        return self::$cachedCurrentUser = $userModel->findById($userId);
    }
    
    /**
     * Get uploaded file info
     */
    protected function file(string $key): ?array {
        return $_FILES[$key] ?? null;
    }

    /**
     * Sanitize experience value: clamp to [0, 70], enforce max ≥ min.
     * @param mixed $value  The experience value to sanitize
     * @param mixed $minRef If provided, ensures $value >= $minRef (for max field)
     * @return float|null
     */
    protected function sanitizeExp($value, $minRef = null): ?float {
        if ($value === null || $value === '') return null;
        $v = (float) $value;
        $v = max(0, min(70, $v));
        // If this is the max field, ensure it's >= the min value
        if ($minRef !== null && $minRef !== '') {
            $minV = max(0, min(70, (float) $minRef));
            if ($v < $minV) $v = $minV;
        }
        return $v;
    }

    protected function sanitizeUrl(?string $url): ?string {
        $url = trim($url ?? '');
        if ($url === '') return null;
        if (!filter_var($url, FILTER_VALIDATE_URL)) return null;
        $parsed = parse_url($url);
        if (empty($parsed['scheme']) || !in_array(strtolower($parsed['scheme']), ['http', 'https'], true) || empty($parsed['host'])) {
            return null;
        }
        return $url;
    }


    /**
     * Sanitize salary value: respects Admin-configured minimum floor (default 10,000), enforces max >= min.
     * @param mixed $value  The salary value
     * @param mixed $minRef If provided, ensures $value >= $minRef (for max field)
     * @return float|null
     */
    protected function sanitizeSalary($value, $minRef = null): ?float {
        if ($value === null || $value === '') return null;
        $v = (float) $value;
        if ($v <= 0) return null;
        $minFloor = max(0.0, (float) getSetting('min_job_salary', 10000));
        if ($minFloor > 0 && $v < $minFloor) {
            $v = $minFloor;
        }
        if ($minRef !== null && $minRef !== '') {
            $minV = (float) $minRef;
            if ($minFloor > 0 && $minV < $minFloor) {
                $minV = $minFloor;
            }
            if ($v < $minV) $v = $minV;
        }
        return $v;
    }

    /**
     * Guard a route/action behind a dynamic Admin feature module setting.
     * Returns true when enabled; otherwise responds cleanly with 404/JSON and returns false.
     */
    protected function requireModuleEnabled(string $settingKey, string $moduleName = 'This feature'): bool {
        if (function_exists('isModuleEnabled') ? isModuleEnabled($settingKey) : ((string)getSetting($settingKey, '1') !== '0')) {
            return true;
        }
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        $xhr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        $isPost = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
        if ($xhr || str_contains($accept, 'application/json')) {
            $this->json(['success' => false, 'error' => $moduleName . ' is currently disabled by site administrator.'], 404);
            return false;
        }
        if ($isPost) {
            $this->flash('error', $moduleName . ' is currently disabled by site administrator.');
            $this->redirect(url('/'));
            return false;
        }
        $this->render404();
        return false;
    }

    /**
     * Validate an uploaded CSV/TXT file against allowed extensions, double-extension tricks, and script tags.
     *
     * @return string|null Validated temporary file path, or null after flashing error & redirecting.
     */
    protected function validateUploadedCsvFile(string $fieldName, string $redirectUrl, string $contextLabel = 'import'): ?string {
        if (empty($_FILES[$fieldName]['tmp_name']) || (int)($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->flash('error', 'Please upload a valid CSV file.');
            $this->redirect(url($redirectUrl));
            return null;
        }

        $origName = (string)($_FILES[$fieldName]['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'txt'], true)) {
            $this->flash('error', "Only CSV or plain text files are allowed for {$contextLabel}.");
            $this->redirect(url($redirectUrl));
            return null;
        }

        $tmpFile = (string)$_FILES[$fieldName]['tmp_name'];
        if (class_exists('FileManager') && (FileManager::hasDoubleExtensionAnomaly($origName) || FileManager::containsScriptExecutionTags($tmpFile))) {
            $this->flash('error', 'Malicious code or disguised executable detected in uploaded file.');
            $this->redirect(url($redirectUrl));
            return null;
        }

        return $tmpFile;
    }

    /**
     * Optimistic concurrency guard: verifies client-submitted `expected_updated_at`
     * against current DB row timestamp before saving admin/entity edits.
     */
    protected function assertOptimisticLock(
        \PDO $db,
        string $table,
        int $id,
        string $redirectUrl = '',
        string $itemLabel = 'record',
        bool $allowJson = true
    ): bool {
        $expected = trim((string)$this->input('expected_updated_at', ''));
        if ($expected === '' || $id <= 0) {
            return true;
        }
        $allowedTables = ['blogs', 'pages', 'jobs', 'companies', 'users', 'subscription_plans', 'jobseeker_profiles'];
        if (!in_array($table, $allowedTables, true)) {
            return false;
        }

        $stmt = $db->prepare("SELECT updated_at FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $current = $stmt->fetchColumn();
        if ($current === false) {
            return true;
        }

        $currentStr = trim((string)$current);
        if ($currentStr !== '' && $currentStr !== $expected) {
            logActivity(
                'concurrent_edit_conflict',
                "Optimistic lock conflict on {$table}#{$id}: expected updated_at '{$expected}', current '{$currentStr}'",
                $table,
                $id
            );
            $msg = "Edit conflict: This {$itemLabel} was updated by another administrator while you were editing. Please reload to review the latest changes before saving.";
            if ($allowJson && $this->isAjax()) {
                $this->json(['success' => false, 'error' => $msg, 'conflict' => true], 409);
                return false;
            }
            $this->flash('error', $msg);
            if ($redirectUrl !== '') {
                $this->redirect(url($redirectUrl));
            } else {
                $this->back();
            }
            return false;
        }

        return true;
    }
}
