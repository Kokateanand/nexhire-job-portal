<?php
/**
 * NexHire - Base API Controller
 * Foundational controller for all versioned RESTful API endpoints.
 * Enforces standardized JSON envelope, stateless authentication, input validation, and HTTP standards.
 */

namespace App\Controllers\Api;

use Controller;
use ApiToken;
use Session;
use Throwable;

class BaseApiController extends Controller {
    protected ?array $authenticatedUser = null;
    protected ?array $tokenRecord = null;

    public function __construct() {
        // Enforce JSON headers and CORS for all API controller actions
        $this->applyApiHeaders();
    }

    /**
     * Set standard API headers (JSON Content-Type, CORS, Cache-Control, Security)
     */
    protected function applyApiHeaders(?string $cacheControl = null): void {
        if (!headers_sent()) {
            require_once APP_PATH . '/Core/SecurityHeaders.php';
            if ($cacheControl !== null) {
                \App\Core\SecurityHeaders::sendApiHeaders($cacheControl);
            } else {
                \App\Core\SecurityHeaders::sendApiHeaders();
            }

            require_once APP_PATH . '/Core/CorsService.php';
            $allowed = \App\Core\CorsService::applyHeaders(false, $_SERVER['REQUEST_URI'] ?? '/api/');
            if (!$allowed && !empty($_SERVER['HTTP_ORIGIN'])) {
                $this->respond([
                    'success' => false,
                    'error'   => 'CORS policy: The origin is not authorized to access this resource.',
                    'code'    => 'CORS_ORIGIN_DENIED',
                ], 403);
            }
        }
    }

    /**
     * Send standard JSON response with HTTP ETag & 304 Not Modified validation for GET requests.
     */
    protected function respond(array $payload, int $statusCode = 200, array $headers = []): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        // HTTP ETag & Conditional 304 Not Modified validation for GET requests
        if ($statusCode === 200 && (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET')) {
            $etag = '"' . md5($json) . '"';
            if (!headers_sent()) {
                header('ETag: ' . $etag);
            }
            if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
                if (!headers_sent()) {
                    http_response_code(304);
                }
                if (!defined('TESTING') || !TESTING) {
                    exit;
                }
                return;
            }
        }

        if (!headers_sent()) {
            foreach ($headers as $header => $value) {
                header("{$header}: {$value}");
            }
            \sendHttpStatus($statusCode);
        }

        echo $json;
        if (!defined('TESTING') || !TESTING) {
            exit;
        }
    }

    /**
     * Standard Success Response Envelope (HTTP 200 OK)
     */
    protected function respondSuccess(mixed $data = null, string $message = 'Success', array $meta = [], int $statusCode = 200, array $headers = []): void {
        $payload = [
            'success' => true,
            'code'    => $statusCode,
            'message' => $message,
            'data'    => $data,
        ];

        if (!empty($meta)) {
            $payload['meta'] = $meta;
        }

        $this->respond($payload, $statusCode, $headers);
    }

    /**
     * Cache-enabled Success Response Envelope
     * Emits public Cache-Control headers with ETag validation and Stale-While-Revalidate
     */
    protected function respondCached(mixed $data = null, int $ttl = 300, string $message = 'Success', array $meta = [], int $staleWhileRevalidate = 600): void {
        $headers = [
            'Cache-Control' => "public, max-age={$ttl}, stale-while-revalidate={$staleWhileRevalidate}",
        ];
        $this->respondSuccess($data, $message, $meta, 200, $headers);
    }

    /**
     * Resource Created Response Envelope (HTTP 201 Created)
     */
    protected function respondCreated(mixed $data = null, string $message = 'Resource created successfully', array $meta = []): void {
        $this->respondSuccess($data, $message, $meta, 201);
    }

    /**
     * No Content Response (HTTP 204 No Content)
     */
    protected function respondNoContent(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        http_response_code(204);
        exit;
    }

    /**
     * Standard Error Response Envelope
     */
    protected function respondError(string $message = 'Bad Request', int $statusCode = 400, array $errors = [], ?string $errorCode = 'BAD_REQUEST', array $headers = []): void {
        $payload = [
            'success'    => false,
            'code'       => $statusCode,
            'error'      => $message,
            'error_code' => $errorCode ?: 'ERROR',
        ];

        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }

        $this->respond($payload, $statusCode, $headers);
    }

    /**
     * Unauthorized Error Envelope (HTTP 401 Unauthorized)
     */
    protected function respondUnauthorized(string $message = 'Authentication required. Please provide a valid Bearer token.', string $errorCode = 'UNAUTHORIZED'): void {
        $this->respondError($message, 401, [], $errorCode, ['WWW-Authenticate' => 'Bearer realm="NexHire API"']);
    }

    /**
     * Forbidden Error Envelope (HTTP 403 Forbidden)
     */
    protected function respondForbidden(string $message = 'Forbidden. You do not have permission to access this resource.', string $errorCode = 'FORBIDDEN', array $details = []): void {
        if (class_exists('App\\Services\\AuditService')) {
            \App\Services\AuditService::logForbidden(
                $_SERVER['REQUEST_URI'] ?? '',
                $message,
                $this->currentUserId ?? ($this->authenticatedUser['id'] ?? null),
                $this->currentUserRole ?? ($this->authenticatedUser['role'] ?? null),
                array_merge(['error_code' => $errorCode], $details)
            );
        }
        $this->respondError($message, 403, $details, $errorCode);
    }

    /**
     * Not Found Error Envelope (HTTP 404 Not Found)
     */
    protected function respondNotFound(string $message = 'The requested resource was not found.', string $errorCode = 'NOT_FOUND'): void {
        $this->respondError($message, 404, [], $errorCode);
    }

    /**
     * Method Not Allowed Error Envelope (HTTP 405 Method Not Allowed)
     */
    protected function respondMethodNotAllowed(string $message = 'HTTP method not allowed for this route.', array $allowedMethods = []): void {
        $headers = [];
        if (!empty($allowedMethods)) {
            $headers['Allow'] = implode(', ', $allowedMethods);
        }
        $this->respondError($message, 405, [], 'METHOD_NOT_ALLOWED', $headers);
    }

    /**
     * Validation Error Envelope (HTTP 422 Unprocessable Entity)
     */
    protected function respondValidationError(array $errors, string $message = 'Validation failed.'): void {
        $this->respondError($message, 422, $errors, 'VALIDATION_ERROR');
    }

    /**
     * Rate Limited Error Envelope (HTTP 429 Too Many Requests)
     */
    protected function respondRateLimited(string $message = 'Rate limit exceeded. Please wait before retrying.', int $retryAfter = 60, int $limit = 10): void {
        $headers = [
            'Retry-After'           => (string)$retryAfter,
            'X-RateLimit-Limit'     => (string)$limit,
            'X-RateLimit-Remaining' => '0',
            'X-RateLimit-Reset'     => (string)(time() + $retryAfter),
        ];
        $this->respondError($message, 429, [], 'RATE_LIMIT_EXCEEDED', $headers);
    }

    /**
     * Internal Server Error Envelope (HTTP 500 Internal Server Error)
     */
    protected function respondServerError(string $message = 'An unexpected server error occurred.', ?Throwable $e = null): void {
        $isProduction = (defined('APP_ENV') && in_array(strtolower(APP_ENV), ['production', 'prod', 'live'], true)) || (!defined('APP_DEBUG') || !APP_DEBUG);
        $isDebug = !$isProduction;
        $errorMessage = ($isDebug && $e) ? $e->getMessage() : $message;

        $errors = [];
        if ($isDebug && $e) {
            $errors['exception'] = get_class($e);
            $errors['file'] = $e->getFile() . ':' . $e->getLine();
        }

        $this->respondError($errorMessage, 500, $errors, 'INTERNAL_SERVER_ERROR');
    }

    /**
     * Parse incoming JSON request body safely.
     *
     * @return array Decoded JSON array
     */
    protected function getJsonBody(): array {
        $raw = file_get_contents('php://input');
        if (empty($raw)) {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->respondError('Malformed JSON payload: ' . json_last_error_msg(), 400, [], 'INVALID_JSON');
        }

        if (!is_array($decoded)) {
            return [];
        }

        return $this->sanitizeJsonValue($decoded);
    }

    /**
     * Recursively sanitize decoded JSON input (stripping null bytes and control characters)
     */
    protected function sanitizeJsonValue(mixed $value): mixed {
        if (is_array($value)) {
            $clean = [];
            foreach ($value as $k => $v) {
                $cleanKey = is_string($k) ? str_replace("\0", '', trim($k)) : $k;
                $clean[$cleanKey] = $this->sanitizeJsonValue($v);
            }
            return $clean;
        }
        if (is_string($value)) {
            $value = str_replace(chr(0), '', trim($value));
            $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
            return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }
        return $value;
    }

    /**
     * Get validated, length-bounded string from JSON payload
     */
    protected function getJsonString(array $data, string $key, string $default = '', int $maxLength = 10000): string {
        $val = $data[$key] ?? $default;
        if (!is_scalar($val)) {
            return $default;
        }
        $str = (string)$val;
        if ($maxLength > 0 && mb_strlen($str) > $maxLength) {
            $str = mb_substr($str, 0, $maxLength);
        }
        return $str;
    }

    /**
     * Get validated integer from JSON payload with optional range constraints
     */
    protected function getJsonInt(array $data, string $key, int $default = 0, ?int $min = null, ?int $max = null): int {
        $val = $data[$key] ?? null;
        if ($val === null || is_array($val) || filter_var($val, FILTER_VALIDATE_INT) === false) {
            return $default;
        }
        $intVal = (int)$val;
        if ($min !== null && $intVal < $min) return $min;
        if ($max !== null && $intVal > $max) return $max;
        return $intVal;
    }

    /**
     * Get validated boolean from JSON payload
     */
    protected function getJsonBool(array $data, string $key, bool $default = false): bool {
        $val = $data[$key] ?? null;
        if ($val === null) return $default;
        return in_array($val, [true, 1, '1', 'true', 'yes'], true);
    }

    /**
     * Get validated array from JSON payload with item count bound
     */
    protected function getJsonArray(array $data, string $key, array $default = [], int $maxItems = 100): array {
        $val = $data[$key] ?? $default;
        if (!is_array($val)) return $default;
        if (count($val) > $maxItems) {
            $val = array_slice($val, 0, $maxItems);
        }
        return $val;
    }

    /**
     * Enforce scoped token ability (PAT / JWT abilities claim).
     */
    protected function requireAbility(string $ability): bool {
        if (!is_array($this->tokenRecord)) {
            return true; // First-party browser session has full user scope
        }
        $abilities = $this->tokenRecord['abilities'] ?? ['*'];
        if (is_string($abilities)) {
            $decoded = json_decode($abilities, true);
            $abilities = is_array($decoded) ? $decoded : ['*'];
        }
        if (!class_exists('ApiToken') && defined('APP_PATH') && file_exists(APP_PATH . '/Models/ApiToken.php')) {
            require_once APP_PATH . '/Models/ApiToken.php';
        }
        $allowed = false;
        if (class_exists('ApiToken')) {
            $allowed = \ApiToken::can(['abilities' => $abilities], $ability);
        } else {
            $allowed = in_array('*', $abilities, true) || in_array($ability, $abilities, true);
        }
        if (!$allowed) {
            $this->respondForbidden("Token lacks required ability '{$ability}'.", 'INSUFFICIENT_SCOPE', ['required_ability' => $ability]);
            return false;
        }
        return true;
    }

    /**
     * Extract Bearer token from HTTP Authorization header.
     */
    protected function getBearerToken(): ?string {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (empty($header) && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            $header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }

        if (!empty($header) && preg_match('/Bearer\s+(.*)$/i', trim($header), $matches)) {
            return trim($matches[1]);
        }

        // Support HttpOnly cookie authentication (mitigates localStorage token storage)
        if (!empty($_COOKIE['nexhire_jwt'])) {
            return trim((string)$_COOKIE['nexhire_jwt']);
        }
        if (!empty($_COOKIE['nexhire_token'])) {
            return trim((string)$_COOKIE['nexhire_token']);
        }

        return null;
    }

    /**
     * Resolve the current authenticated user via Bearer token or active Session.
     */
    protected function getAuthenticatedUser(): ?array {
        if ($this->authenticatedUser !== null) {
            return $this->authenticatedUser;
        }

        // 1. Try Bearer Token
        $token = $this->getBearerToken();
        if ($token) {
            // Check for JWT format first (starts with eyJ and contains two dots)
            if (str_starts_with($token, 'eyJ') && substr_count($token, '.') === 2) {
                require_once APP_PATH . '/Core/JWTService.php';
                $verifyRes = \App\Core\JWTService::verify($token);
                if ($verifyRes['valid'] && !empty($verifyRes['payload']['sub'])) {
                    $userId = (int)$verifyRes['payload']['sub'];
                    require_once APP_PATH . '/Models/User.php';
                    $userRecord = (new \User())->find($userId);
                    $tokenSv = $verifyRes['payload']['sv'] ?? null;
                    $svValid = $tokenSv === null || (int)$tokenSv === (int)($userRecord['session_version'] ?? 1);
                    if ($userRecord && ($userRecord['status'] ?? '') === 'active' && empty($userRecord['deleted_at']) && $svValid) {
                        $this->tokenRecord = [
                            'token_id'  => 0,
                            'name'      => 'JWT Token',
                            'abilities' => $verifyRes['payload']['abilities'] ?? ['*'],
                        ];
                        $this->authenticatedUser = [
                            'id'        => (int)$userRecord['id'],
                            'full_name' => $userRecord['full_name'],
                            'email'     => $userRecord['email'],
                            'mobile'    => $userRecord['mobile'] ?? '',
                            'role'      => $userRecord['role'],
                            'status'    => $userRecord['status'],
                        ];
                        return $this->authenticatedUser;
                    }
                }
            } elseif (class_exists('ApiToken') || file_exists(APP_PATH . '/Models/ApiToken.php')) {
                require_once APP_PATH . '/Models/ApiToken.php';
                $apiTokenModel = new ApiToken();
                $record = $apiTokenModel->findValidToken($token);
                if ($record) {
                    $this->tokenRecord = $record;
                    $this->authenticatedUser = [
                        'id'        => (int)$record['user_id'],
                        'full_name' => $record['full_name'],
                        'email'     => $record['email'],
                        'mobile'    => $record['mobile'],
                        'role'      => $record['role'],
                        'status'    => $record['status'],
                    ];
                    return $this->authenticatedUser;
                }
            }
        }

        // 2. Fall back to active session (for first-party SPA / in-browser AJAX)
        if (class_exists('Session') && Session::isLoggedIn()) {
            $sessionUid = (int)Session::userId();
            if ($sessionUid <= 0) {
                return null;
            }
            if (!class_exists('User') && defined('APP_PATH') && file_exists(APP_PATH . '/Models/User.php')) {
                require_once APP_PATH . '/Models/User.php';
            }
            $sessionUser = class_exists('User') ? (new \User())->find($sessionUid) : null;
            if ($sessionUser !== null && (($sessionUser['status'] ?? '') !== 'active' || !empty($sessionUser['deleted_at']))) {
                return null;
            }
            $this->authenticatedUser = [
                'id'        => $sessionUid,
                'full_name' => $sessionUser['full_name'] ?? Session::get('user_name', ''),
                'email'     => $sessionUser['email'] ?? Session::get('user_email', ''),
                'role'      => $sessionUser['role'] ?? Session::userRole(),
                'status'    => 'active',
            ];
            return $this->authenticatedUser;
        }

        return null;
    }

    /**
     * Enforce authentication and optional role restrictions.
     * Exits immediately with 401 or 403 JSON envelope if unauthorized.
     *
     * @param array $allowedRoles Array of allowed roles, e.g. ['admin', 'recruiter']
     * @return array Authenticated user record
     */
    protected function requireAuthenticatedUser(array $allowedRoles = []): array {
        $user = $this->getAuthenticatedUser();

        if (!$user) {
            $this->respondUnauthorized();
        }

        if (!empty($allowedRoles) && !in_array($user['role'], $allowedRoles, true)) {
            $this->respondForbidden("This endpoint requires one of the following roles: " . implode(', ', $allowedRoles));
        }

        // CSRF Defense for Cookie-Authenticated API Requests:
        // If user was authenticated via cookie (not via Authorization header), and method is state-changing,
        // strictly enforce CSRF token validation to prevent cross-site request forgery.
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (in_array($method, ['POST', 'PUT', 'DELETE', 'PATCH'], true) && $this->isCookieAuthenticated()) {
            if (!$this->validateCsrf()) {
                $this->respondError('Security token expired or invalid (CSRF mismatch). Please refresh the page and try again.', 419, [], 'CSRF_MISMATCH');
            }
        }

        return $user;
    }

    /**
     * Determine if current request was authenticated via ambient cookies
     */
    protected function isCookieAuthenticated(): bool {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (empty($authHeader) && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }
        $hasBearerHeader = !empty($authHeader) && preg_match('/Bearer\s+\S+/i', trim($authHeader));
        if ($hasBearerHeader) {
            return false;
        }

        return !empty($_COOKIE['nexhire_jwt']) 
            || !empty($_COOKIE['nexhire_token']) 
            || (class_exists('Session') && Session::isLoggedIn());
    }

    /**
     * Validate CSRF token in API requests
     */
    protected function validateCsrf(): bool {
        $token = $this->input(defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf_token')
            ?? $this->input('csrf_token')
            ?? $this->input('_token')
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? $_SERVER['HTTP_X_XSRF_TOKEN']
            ?? '';

        if (empty($token)) {
            $body = $this->getJsonBody();
            $token = $body[defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf_token']
                ?? $body['_csrf_token']
                ?? $body['csrf_token']
                ?? $body['_token']
                ?? '';
        }

        return Session::validateCsrf($token);
    }

    /**
     * Format pagination metadata array.
     */
    protected function paginationMeta(int $total, int $page, int $perPage): array {
        $totalPages = (int)ceil($total / max(1, $perPage));
        return [
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'total_pages'  => max(1, $totalPages),
            'has_next'     => $page < $totalPages,
            'has_prev'     => $page > 1,
        ];
    }
}
