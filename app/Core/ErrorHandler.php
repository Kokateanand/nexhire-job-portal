<?php
/**
 * NexHire - Centralized Application Error & Exception Handler
 *
 * Implements CWE-209 / CWE-532 compliant error handling:
 * 1. Generates a unique, high-entropy Error Reference ID for every error/exception.
 * 2. In production, hides all internal stack traces, paths, SQL queries, and secrets from users.
 * 3. Shows a generic user-friendly message paired with the Error Reference ID.
 * 4. Logs full diagnostic details (including Reference ID, URL, IP, user, sanitized trace)
 *    strictly to server logs for developer inspection.
 */

declare(strict_types=1);

namespace App\Core;

use Throwable;

class ErrorHandler {
    /**
     * Track if error handler has already been registered
     */
    private static bool $registered = false;

    /**
     * Unique Request ID for correlating all logs emitted during a single request
     */
    private static ?string $requestId = null;

    /**
     * Last generated Error Reference ID for the current request
     */
    private static ?string $lastReferenceId = null;

    /**
     * Optional override for production mode testing
     */
    private static ?bool $forceProduction = null;

    /**
     * Whether renderErrorResponse should call exit
     */
    private static bool $exitOnRender = true;

    /**
     * Override production mode check (useful for unit testing)
     */
    public static function setProductionMode(?bool $isProd): void {
        self::$forceProduction = $isProd;
    }

    /**
     * Configure whether to exit after rendering error response
     */
    public static function setExitOnRender(bool $exit): void {
        self::$exitOnRender = $exit;
    }

    /**
     * Generate a unique, cryptographically random Error Reference ID
     */
    public static function generateReferenceId(): string {
        try {
            $bytes = random_bytes(5);
            $hex = strtoupper(bin2hex($bytes));
        } catch (Throwable $e) {
            $hex = strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 10));
        }
        self::$lastReferenceId = 'ERR-' . $hex;
        return self::$lastReferenceId;
    }

    /**
     * Get the last generated Reference ID
     */
    public static function getLastReferenceId(): ?string {
        return self::$lastReferenceId;
    }

    /**
     * Return (and initialize if needed) the unique per-request correlation ID (REQ-...).
     */
    public static function getRequestId(): string {
        if (self::$requestId !== null) {
            return self::$requestId;
        }
        $hdr = trim((string)($_SERVER['HTTP_X_REQUEST_ID'] ?? ''));
        if ($hdr !== '' && preg_match('/^[A-Za-z0-9\-_.]{6,48}$/', $hdr)) {
            self::$requestId = $hdr;
        } else {
            try {
                self::$requestId = 'REQ-' . strtoupper(bin2hex(random_bytes(6)));
            } catch (Throwable $e) {
                self::$requestId = 'REQ-' . strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 12));
            }
        }
        if (!headers_sent() && PHP_SAPI !== 'cli') {
            header('X-Request-Id: ' . self::$requestId);
        }
        return self::$requestId;
    }

    /**
     * Write a structured application log entry to the central writable/logs files.
     *
     * @param array<string, mixed> $context
     */
    public static function logMessage(string $level, string $message, array $context = []): string {
        $reqId = self::getRequestId();
        $refId = self::generateReferenceId();
        $logDir = self::getLogDirectory();
        $safeMsg = function_exists('redactSensitiveSecrets') ? redactSensitiveSecrets($message) : $message;
        $ctxStr = '';
        if (!empty($context)) {
            $ctxJson = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($ctxJson !== false) {
                $ctxStr = ' | Context: ' . (function_exists('redactSensitiveSecrets') ? redactSensitiveSecrets($ctxJson) : $ctxJson);
            }
        }
        $entry = sprintf(
            "[%s] [%s] [Req: %s] [Ref: %s] %s%s\n",
            date('Y-m-d H:i:s'),
            strtoupper(trim($level)),
            $reqId,
            $refId,
            $safeMsg,
            $ctxStr
        );
        self::safeAppendFile($logDir . '/error.log', $entry);
        self::safeAppendFile($logDir . '/error-' . date('Y-m-d') . '.log', $entry);
        error_log(sprintf("[NexHire %s %s/%s] %s", strtoupper(trim($level)), $reqId, $refId, $safeMsg));
        return $refId;
    }

    /**
     * Log a caught Throwable cleanly without aborting execution.
     */
    public static function logWarningThrowable(Throwable $e, string $contextLabel = 'Handled Exception'): string {
        $reqId = self::getRequestId();
        $refId = self::generateReferenceId();
        self::logThrowable($refId, $e, $contextLabel . ' [Req:' . $reqId . ']');
        return $refId;
    }

    /**
     * Enumerate available .log files inside writable/logs/ cleanly.
     *
     * @return array<int, array{name: string, size: int, size_human: string, modified: string}>
     */
    public static function getLogFiles(): array {
        $dir = self::getLogDirectory();
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || !preg_match('/^[A-Za-z0-9_.\-]+\.log$/', $entry)) {
                continue;
            }
            $full = $dir . '/' . $entry;
            if (!is_file($full)) {
                continue;
            }
            $sz = (int)(filesize($full) ?: 0);
            $out[] = [
                'name'       => $entry,
                'size'       => $sz,
                'size_human' => $sz >= 1048576 ? round($sz / 1048576, 2) . ' MB' : ($sz >= 1024 ? round($sz / 1024, 1) . ' KB' : $sz . ' B'),
                'modified'   => date('Y-m-d H:i:s', (int)(filemtime($full) ?: time())),
            ];
        }
        usort($out, static fn($a, $b) => strcmp($b['name'], $a['name']));
        return $out;
    }

    /**
     * Validate a basename log file inside writable/logs/.
     */
    public static function resolveSafeLogPath(string $filename): ?string {
        $clean = basename(trim($filename));
        if ($clean === '' || !preg_match('/^[A-Za-z0-9_.\-]+\.log$/', $clean)) {
            return null;
        }
        $dir = realpath(self::getLogDirectory());
        $full = realpath(self::getLogDirectory() . '/' . $clean);
        if (!$dir || !$full || !str_starts_with($full, $dir) || !is_file($full)) {
            return null;
        }
        return $full;
    }

    /**
     * Read newest structured entries from a log file with search & severity filtering.
     *
     * @return array{
     *   file: string,
     *   total_lines: int,
     *   matched_lines: int,
     *   entries: array<int, array{timestamp: string, level: string, request_id: string, ref_id: string, message: string, raw: string}>,
     *   size: int,
     *   modified_at: int|false|null
     * }
     */
    public static function readLogTail(string $filename, int $maxLines = 250, string $search = '', string $severity = ''): array {
        $empty = [
            'file' => basename($filename),
            'total_lines' => 0,
            'matched_lines' => 0,
            'entries' => [],
            'size' => 0,
            'modified_at' => null,
        ];
        $path = self::resolveSafeLogPath($filename);
        if ($path === null) {
            return $empty;
        }
        $maxLines = max(10, min(1000, $maxLines));
        $fp = fopen($path, 'rb');
        if (!$fp) {
            return $empty;
        }
        $ring = [];
        $totalLines = 0;
        $matchedLines = 0;
        $searchLow = strtolower(trim($search));
        $sevLow = strtolower(trim($severity));
        try {
            while (!feof($fp)) {
                $line = fgets($fp);
                if ($line === false) {
                    break;
                }
                $lineTrim = rtrim($line, "\r\n");
                if ($lineTrim === '') {
                    continue;
                }
                $totalLines++;
                if ($searchLow !== '' && !str_contains(strtolower($lineTrim), $searchLow)) {
                    continue;
                }
                if ($sevLow !== '' && !str_contains(strtolower($lineTrim), $sevLow)) {
                    continue;
                }
                $matchedLines++;
                $ring[] = $lineTrim;
                if (count($ring) > $maxLines) {
                    array_shift($ring);
                }
            }
        } finally {
            fclose($fp);
        }

        $entries = [];
        foreach (array_reverse($ring) as $rawLine) {
            $timestamp = '';
            $level = 'INFO';
            $reqId = '';
            $refId = '';
            $msg = $rawLine;

            if (preg_match('/^\[(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\]\s*(.*)$/', $rawLine, $tm)) {
                $timestamp = $tm[1];
                $msg = trim($tm[2]);
            }
            if (preg_match('/\[(REQ-[A-F0-9]+)\]/i', $rawLine, $rqm)) {
                $reqId = strtoupper($rqm[1]);
            } elseif (preg_match('/\[Req:\s*(REQ-[A-F0-9]+)\]/i', $rawLine, $rqm2)) {
                $reqId = strtoupper($rqm2[1]);
            }
            if (preg_match('/\[Ref:\s*(ERR-[A-F0-9]+)\]/i', $rawLine, $rfm)) {
                $refId = strtoupper($rfm[1]);
            }

            $lowRaw = strtolower($rawLine);
            if (str_contains($lowRaw, '[critical]') || str_contains($lowRaw, 'fatal')) {
                $level = 'CRITICAL';
            } elseif (str_contains($lowRaw, 'exception')) {
                $level = 'EXCEPTION';
            } elseif (str_contains($lowRaw, '[warning]') || str_contains($lowRaw, 'warning')) {
                $level = 'WARNING';
            } elseif (str_contains($lowRaw, '[error]') || str_contains($lowRaw, 'php severity:')) {
                $level = 'ERROR';
            }

            $cleanMsg = preg_replace('/^(?:\[(?:ERROR|WARNING|CRITICAL|INFO|FATAL|Req:\s*REQ-[A-F0-9]+|Ref:\s*ERR-[A-F0-9]+|PHP Severity:\s*\d+|Fatal Shutdown)\]\s*)+/i', '', $msg);
            $entries[] = [
                'timestamp' => $timestamp,
                'level' => $level,
                'request_id' => $reqId,
                'ref_id' => $refId,
                'message' => trim((string)$cleanMsg) ?: $msg,
                'raw' => $rawLine,
            ];
        }

        clearstatcache(true, $path);
        return [
            'file' => basename($path),
            'total_lines' => $totalLines,
            'matched_lines' => $matchedLines,
            'entries' => $entries,
            'size' => is_file($path) ? (int)(filesize($path) ?: 0) : 0,
            'modified_at' => is_file($path) ? (filemtime($path) ?: null) : null,
        ];
    }

    /**
     * Clear/truncate a validated log file cleanly.
     */
    public static function clearLogFile(string $filename): bool {
        $path = self::resolveSafeLogPath($filename);
        if ($path === null) {
            return false;
        }
        return file_put_contents($path, '') !== false;
    }

    /**
     * Determine if running in production mode
     */
    public static function isProduction(): bool {
        if (self::$forceProduction !== null) {
            return self::$forceProduction;
        }

        if (defined('APP_ENV')) {
            $env = strtolower((string)APP_ENV);
            if (in_array($env, ['production', 'prod', 'live'], true)) {
                return true;
            }
        }
        if (defined('APP_DEBUG') && APP_DEBUG === false) {
            return true;
        }
        if (function_exists('env')) {
            $envVal = env('APP_ENV');
            if (is_string($envVal) && in_array(strtolower($envVal), ['production', 'prod', 'live'], true)) {
                return true;
            }
            if (env('APP_DEBUG') === false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Detect if the incoming request expects a JSON / API response
     */
    public static function isJsonRequest(): bool {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xReq = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';

        if (strtolower($xReq) === 'xmlhttprequest') {
            return true;
        }
        if (str_contains($accept, 'application/json')) {
            return true;
        }
        if (str_starts_with($uri, '/api/') || str_starts_with($uri, '/webhook/') || str_starts_with($uri, '/webhooks/')) {
            return true;
        }
        return false;
    }

    /**
     * Register global exception, error, and shutdown handlers
     */
    public static function register(): void {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        self::getRequestId();

        $isProd = self::isProduction();

        // Configure PHP error reporting flags (keep error_reporting non-zero so handleError/log_errors still log warnings)
        if ($isProd) {
            error_reporting(E_ALL & ~E_DEPRECATED);
            ini_set('display_errors', '0');
            ini_set('display_startup_errors', '0');
            ini_set('html_errors', '0');
            ini_set('log_errors', '1');
            if (empty((string) ini_get('error_log'))) {
                ini_set('error_log', self::getLogDirectory() . '/php_errors.log');
            }
        } else {
            error_reporting(E_ALL);
            ini_set('display_errors', '1');
            ini_set('display_startup_errors', '1');
            ini_set('log_errors', '1');
        }

        // Register Global Exception Handler
        set_exception_handler([self::class, 'handleException']);

        // Register Global PHP Error Handler
        set_error_handler([self::class, 'handleError']);

        // Register Fatal Shutdown Handler
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    /**
     * Centralized Uncaught Exception Handler
     */
    public static function handleException(Throwable $e): void {
        $refId = self::generateReferenceId();
        self::logThrowable($refId, $e, 'Uncaught Exception');
        self::renderErrorResponse($refId, $e);
    }

    /**
     * Centralized PHP Non-Fatal Error Handler
     */
    public static function handleError(int $severity, string $message, string $file, int $line): bool {
        // Respect error suppression operator (@)
        if (!(error_reporting() & $severity)) {
            return false;
        }

        $refId = self::generateReferenceId();
        $logDir = self::getLogDirectory();
        $timestamp = date('Y-m-d H:i:s');
        $safeMsg = function_exists('redactSensitiveSecrets') ? redactSensitiveSecrets($message) : $message;

        $entry = sprintf(
            "[%s] [Req: %s] [Ref: %s] [PHP Severity: %d] %s in %s:%d\n",
            $timestamp,
            self::getRequestId(),
            $refId,
            $severity,
            $safeMsg,
            $file,
            $line
        );

        self::safeAppendFile($logDir . '/error.log', $entry);
        self::safeAppendFile($logDir . '/error-' . date('Y-m-d') . '.log', $entry);
        error_log("[NexHire PHP Error " . self::getRequestId() . "/{$refId}] " . $safeMsg);

        // For severe E_USER_ERROR, terminate with generic message
        if ($severity === E_USER_ERROR) {
            self::renderErrorResponse($refId, null, 500, $safeMsg);
        }

        // In local debug mode allow PHP's native error display for warnings/notices while still logging above
        if (!self::isProduction() && defined('APP_DEBUG') && APP_DEBUG) {
            return false;
        }

        return true;
    }

    /**
     * Centralized Fatal Shutdown Handler
     */
    public static function handleShutdown(): void {
        $lastError = error_get_last();
        if ($lastError && in_array($lastError['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            $refId = self::generateReferenceId();
            $logDir = self::getLogDirectory();
            $timestamp = date('Y-m-d H:i:s');
            $safeMsg = function_exists('redactSensitiveSecrets') ? redactSensitiveSecrets($lastError['message']) : $lastError['message'];

            $entry = sprintf(
                "[%s] [Req: %s] [Ref: %s] [Fatal Shutdown] Type %d: %s in %s:%d\n\n",
                $timestamp,
                self::getRequestId(),
                $refId,
                $lastError['type'],
                $safeMsg,
                $lastError['file'],
                $lastError['line']
            );

            self::safeAppendFile($logDir . '/error.log', $entry);
            self::safeAppendFile($logDir . '/error-' . date('Y-m-d') . '.log', $entry);
            error_log("[NexHire Fatal Shutdown " . self::getRequestId() . "/{$refId}] " . $safeMsg);

            self::renderErrorResponse($refId, null, 500, 'Fatal engine error');
        }
    }

    /**
     * Write full diagnostic log to server logs with Error Reference ID
     */
    public static function logThrowable(string $refId, Throwable $e, string $type = 'Uncaught Exception'): void {
        $logDir = self::getLogDirectory();
        $timestamp = date('Y-m-d H:i:s');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        $userId = class_exists('\Session') ? (\Session::userId() ?: 'guest') : 'unknown';
        $userRole = class_exists('\Session') ? (\Session::userRole() ?: 'none') : 'none';

        $safeMsg = function_exists('redactSensitiveSecrets') ? redactSensitiveSecrets($e->getMessage()) : $e->getMessage();
        $safeTrace = function_exists('formatSafeStackTrace') ? formatSafeStackTrace($e) : $e->getTraceAsString();

        // Sanitize and redact POST data if present
        $sanitizedPost = '';
        if (!empty($_POST)) {
            $sanitized = $_POST;
            $sensitiveKeys = ['password', 'passwd', 'pwd', 'confirm_password', 'secret', 'token', 'key', 'card', 'cvv', 'cvc'];
            array_walk_recursive($sanitized, function(&$val, $k) use ($sensitiveKeys) {
                foreach ($sensitiveKeys as $sk) {
                    if (str_contains(strtolower((string)$k), $sk)) {
                        $val = '[REDACTED]';
                        break;
                    }
                }
            });
            $sanitizedPost = "\nPOST Payload: " . json_encode($sanitized);
        }

        $logMessage = sprintf(
            "[%s] [Req: %s] [Ref: %s] [Type: %s] [IP: %s] [%s %s] [User: %s (Role: %s)]\nException: %s: %s\nLocation: %s:%d%s\nTrace:\n%s\n--------------------------------------------------------------------------------\n",
            $timestamp,
            self::getRequestId(),
            $refId,
            $type,
            $ip,
            $method,
            $uri,
            $userId,
            $userRole,
            get_class($e),
            $safeMsg,
            $e->getFile(),
            $e->getLine(),
            $sanitizedPost,
            $safeTrace
        );

        self::safeAppendFile($logDir . '/error.log', $logMessage);
        self::safeAppendFile($logDir . '/error-' . date('Y-m-d') . '.log', $logMessage);
        error_log(sprintf("[NexHire %s %s/%s] %s in %s:%d", $type, self::getRequestId(), $refId, $safeMsg, $e->getFile(), $e->getLine()));
    }

    /**
     * Render the HTTP response (JSON for APIs, HTML for web requests)
     */
    public static function renderErrorResponse(string $refId, ?Throwable $e = null, int $httpCode = 500, string $fallbackMsg = ''): void {
        // Handle ValidationException (RFC 7807 / 422 Unprocessable Entity)
        if ($e instanceof \App\Core\ValidationException) {
            $httpCode = 422;
            if (!headers_sent()) {
                http_response_code(422);
            }
            if (self::isJsonRequest()) {
                if (!headers_sent()) {
                    header('Content-Type: application/json; charset=utf-8');
                    header('X-Content-Type-Options: nosniff');
                }
                echo json_encode([
                    'success' => false,
                    'error'   => 'Validation failed',
                    'errors'  => $e->getErrors(),
                    'code'    => 422
                ], JSON_UNESCAPED_SLASHES);
                if (self::$exitOnRender) exit;
                return;
            }
        }

        if (!headers_sent()) {
            http_response_code($httpCode);
        }

        $isProd = self::isProduction();
        $isJson = self::isJsonRequest();

        // 1. JSON / API Response
        if ($isJson) {
            if (!headers_sent()) {
                if (class_exists('\\App\\Core\\SecurityHeaders')) {
                    \App\Core\SecurityHeaders::sendApiHeaders();
                } else {
                    header('Content-Type: application/json; charset=utf-8');
                    header('X-Content-Type-Options: nosniff');
                    header('X-Frame-Options: DENY');
                    header('Referrer-Policy: no-referrer');
                }
            }

            $response = [
                'success'      => false,
                'error'        => $isProd 
                    ? 'An unexpected server error occurred. Please contact support with this Reference ID.' 
                    : ($e ? $e->getMessage() : ($fallbackMsg ?: 'Server error')),
                'reference_id' => $refId,
                'code'         => $httpCode
            ];

            // In local development debug mode only, attach diagnostic details
            if (!$isProd && $e && defined('APP_DEBUG') && APP_DEBUG) {
                $response['debug'] = [
                    'class' => get_class($e),
                    'file'  => $e->getFile(),
                    'line'  => $e->getLine(),
                    'trace' => explode("\n", $e->getTraceAsString())
                ];
            }

            echo json_encode($response, JSON_UNESCAPED_SLASHES);
            if (self::$exitOnRender) exit;
            return;
        }

        // 2. HTML Web Response (Development Debug Mode)
        if (!headers_sent()) {
            if (class_exists('\\App\\Core\\SecurityHeaders')) {
                \App\Core\SecurityHeaders::send();
            } else {
                header('X-Content-Type-Options: nosniff');
                header('X-Frame-Options: SAMEORIGIN');
                header('Referrer-Policy: strict-origin-when-cross-origin');
            }
        }

        if (!$isProd && $e && defined('APP_DEBUG') && APP_DEBUG) {
            echo '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif; padding:30px; background:#1e1e2f; color:#ff6b6b; border-radius:12px; margin:20px; box-shadow:0 8px 30px rgba(0,0,0,0.3)">';
            echo '<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px">';
            $brandErrName = htmlspecialchars(function_exists('siteBrandName') ? siteBrandName() : 'Application', ENT_QUOTES, 'UTF-8');
            echo '<h2 style="margin:0; font-size:22px">' . $brandErrName . ' Application Error (Debug Mode)</h2>';
            echo '<span style="background:#ef4444; color:#fff; padding:4px 10px; border-radius:6px; font-weight:700; font-size:12px">REF: ' . htmlspecialchars($refId, ENT_QUOTES, 'UTF-8') . '</span>';
            echo '</div>';
            echo '<p style="font-size:16px; color:#fff; word-break:break-word"><strong>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</strong></p>';
            echo '<p style="color:#aaa; font-size:14px">File: ' . htmlspecialchars($e->getFile(), ENT_QUOTES, 'UTF-8') . ' : Line ' . $e->getLine() . '</p>';
            echo '<pre style="background:#111; color:#00ff9d; padding:15px; border-radius:8px; overflow-x:auto; font-size:13px; line-height:1.5">' . htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8') . '</pre>';
            echo '</div>';
            if (self::$exitOnRender) exit;
            return;
        }

        // 3. HTML Web Response (Production Generic Mode with Reference ID)
        $errorRefId = $refId;
        $viewsPath = defined('VIEWS_PATH') ? VIEWS_PATH : (defined('ROOT_PATH') ? ROOT_PATH . '/app/Views' : dirname(__DIR__, 2) . '/app/Views');
        $errView = $viewsPath . '/errors/500.php';

        if (file_exists($errView)) {
            require $errView;
        } else {
            $nonceAttr = class_exists(\App\Core\SecurityHeaders::class) ? \App\Core\SecurityHeaders::nonceAttr() : '';
            echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>500 Internal Server Error</title><style' . $nonceAttr . '>body{font-family:sans-serif;text-align:center;padding:50px;background:#f8fafc;color:#0f172a;}code{background:#f1f5f9;color:#ef4444;padding:4px 8px;border-radius:4px;font-weight:700;}</style></head><body><h1>500 Internal Server Error</h1><p>A temporary platform error occurred. Our engineers have been notified.</p><p>Error Reference: <code>' . htmlspecialchars($refId, ENT_QUOTES, 'UTF-8') . '</code></p><p><a href="/">Return to Home</a></p></body></html>';
        }
        if (self::$exitOnRender) exit;
    }

    private static function safeAppendFile(string $path, string $content): void {
        set_error_handler(static fn (): bool => true);
        try {
            file_put_contents($path, $content, FILE_APPEND | LOCK_EX);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Get or create writable log directory
     */
    private static function getLogDirectory(): string {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $logDir = $root . '/writable/logs';
        if (!is_dir($logDir)) {
            set_error_handler(static fn (): bool => true);
            try {
                mkdir($logDir, 0755, true);
            } finally {
                restore_error_handler();
            }
        }
        return $logDir;
    }
}
