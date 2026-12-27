<?php
declare(strict_types=1);

use App\Services\InstallerService;

/**
 * Self-Locking Web Installer Controller (/install).
 * Strictly returns HTTP 404 for every /install URL once writable/installed.lock exists or an active admin exists.
 */
class InstallController {

    private string $rootPath;

    public function __construct(?string $rootPath = null) {
        if (PHP_SAPI !== 'cli') {
            ini_set('display_errors', '0');
            ini_set('html_errors', '0');
        }
        $this->rootPath = InstallerService::resolveRootPath($rootPath);
        if (!class_exists('App\\Services\\InstallerService')) {
            require_once $this->rootPath . '/app/Services/InstallerService.php';
        }
    }

    /**
     * Render /install setup wizard or return HTTP 404 if already installed.
     */
    public function index(): void {
        if (InstallerService::isInstalled($this->rootPath)) {
            $this->denyInstalledAccess(false);
            return;
        }
        if (!defined('NEXHIRE_INSTALLER_ACTIVE')) {
            define('NEXHIRE_INSTALLER_ACTIVE', true);
        }
        if (!$this->enforceInstallerRateLimit('index', 60, 60, false)) {
            return;
        }
        try {
            $this->startInstallerSession();

            $reqs = InstallerService::getSystemRequirements($this->rootPath);
            $csrfToken = $this->getCsrfToken();
            $nonce = $this->getNonce();
            $this->sendSecurityHeaders();
            $detectedUrl = $this->detectCurrentBaseUrl();
            $existingEnv = InstallerService::parseEnvFile($this->rootPath . '/.env');
            $totpSetupSecret = $this->getOrCreate2FASetupSecret();
            $timezones = \DateTimeZone::listIdentifiers();

            $viewPath = $this->rootPath . '/app/Views/install/wizard.php';
            require $viewPath;
        } catch (\Throwable $e) {
            $this->sendSafeServerError(false);
        }
    }

    /**
     * AJAX endpoint: test MySQL/MariaDB database credentials before running install.
     */
    public function testDb(): void {
        if (InstallerService::isInstalled($this->rootPath)) {
            $this->denyInstalledAccess(true);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
            return;
        }
        if (!$this->enforceInstallerRateLimit('test_db', 15, 60, true)) {
            return;
        }
        try {
            $this->startInstallerSession();
            if (!$this->validateInstallerCsrf()) {
                $this->jsonResponse(['success' => false, 'error' => 'Invalid CSRF token. Reload page and try again.'], 403);
                return;
            }

            $res = InstallerService::testDatabaseConnection([
                'app_env' => $_POST['app_env'] ?? 'production',
                'db_host' => $_POST['db_host'] ?? '127.0.0.1',
                'db_port' => $_POST['db_port'] ?? '3306',
                'db_name' => $_POST['db_name'] ?? '',
                'db_user' => $_POST['db_user'] ?? '',
                'db_pass' => $_POST['db_pass'] ?? '',
            ]);
            $this->jsonResponse($res, !empty($res['success']) ? 200 : 422);
        } catch (\Throwable $e) {
            $this->sendSafeServerError(true);
        }
    }

    /**
     * AJAX endpoint: test SMTP delivery during setup before completing install.
     */
    public function testEmail(): void {
        if (InstallerService::isInstalled($this->rootPath)) {
            $this->denyInstalledAccess(true);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
            return;
        }
        if (!$this->enforceInstallerRateLimit('test_email', 8, 60, true)) {
            return;
        }
        try {
            $this->startInstallerSession();
            if (!$this->validateInstallerCsrf()) {
                $this->jsonResponse(['success' => false, 'error' => 'Invalid CSRF token. Reload page and try again.'], 403);
                return;
            }

            $res = InstallerService::sendTestEmail($_POST, $this->rootPath);
            $this->jsonResponse($res, !empty($res['success']) ? 200 : 422);
        } catch (\Throwable $e) {
            $this->sendSafeServerError(true);
        }
    }

    /**
     * Execute full site setup, optional backup migration, Super Admin creation, and installer lock.
     */
    public function setup(): void {
        if (InstallerService::isInstalled($this->rootPath)) {
            $this->denyInstalledAccess(true);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
            return;
        }
        if (!$this->enforceInstallerRateLimit('setup', 12, 60, true)) {
            return;
        }
        try {
            $this->startInstallerSession();
            if (!$this->validateInstallerCsrf()) {
                $this->jsonResponse(['success' => false, 'error' => 'Invalid CSRF token. Reload page and retry.'], 403);
                return;
            }

            $payload = $_POST;
            if (!empty($payload['enable_2fa']) && !empty($_SESSION['_installer_2fa_secret'])) {
                $payload['totp_secret'] = (string)$_SESSION['_installer_2fa_secret'];
            }

            $uploadedBackup = null;
            if (!empty($_FILES['backup_archive']['tmp_name']) && (int)($_FILES['backup_archive']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $uploadedBackup = $_FILES['backup_archive'];
            }

            $res = InstallerService::runSetup($payload, $uploadedBackup, $this->rootPath);
            if (!empty($res['success'])) {
                unset($_SESSION['_installer_csrf'], $_SESSION['_installer_2fa_secret']);
                $appUrlBase = rtrim(trim((string)($payload['app_url'] ?? '')), '/');
                $rawAdminSlug = trim((string)($res['admin_login_path'] ?? ''), '/');
                $adminSlug = $rawAdminSlug !== '' ? $rawAdminSlug : 'admin-login';
                $res['login_url'] = ($appUrlBase !== '' ? $appUrlBase : $this->detectCurrentBaseUrl()) . '/' . $adminSlug;
            }
            $this->jsonResponse($res, !empty($res['success']) ? 200 : 422);
        } catch (\Throwable $e) {
            $this->sendSafeServerError(true);
        }
    }

    /**
     * Enforce HTTP 404 for every /install* path once setup is complete or admin exists.
     */
    public function denyIfInstalled(string $reqPath): void {
        $clean = rtrim($reqPath, '/');
        $asJson = $this->isJsonRequest()
            || in_array($clean, ['/install/test-db', '/install/test-email', '/install/setup'], true);
        $this->denyInstalledAccess($asJson);
    }

    public function notFound(): void {
        $this->denyInstalledAccess($this->isJsonRequest());
    }

    private function denyInstalledAccess(bool $asJson): void {
        if (!headers_sent()) {
            http_response_code(404);
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            header('X-Robots-Tag: noindex, nofollow');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }
        if ($asJson) {
            $this->jsonResponse(['success' => false, 'error' => 'Not Found'], 404);
            return;
        }
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>404 - Not Found</title></head>'
           . '<body style="font-family:system-ui,sans-serif;max-width:560px;margin:80px auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px;">'
           . '<h1 style="margin-top:0;color:#0f172a;">404 — Not Found</h1>'
           . '<p>The requested page does not exist or is disabled.</p>'
           . '<p><a href="/" style="color:#4f46e5;font-weight:600;">Return to Home</a></p>'
           . '</body></html>';
    }

    private function enforceInstallerRateLimit(string $action, int $maxHits, int $windowSec, bool $asJson): bool {
        $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1')) ?: '127.0.0.1';
        $dir = $this->rootPath . '/writable/rate_limits';
        if (!is_dir($dir) || !is_writable($dir)) {
            $dir = rtrim(sys_get_temp_dir(), '/\\') . '/nh_inst_rl';
            if (!is_dir($dir)) {
                set_error_handler(static fn (): bool => true);
                try {
                    mkdir($dir, 0755, true);
                } finally {
                    restore_error_handler();
                }
            }
        }
        $file = $dir . '/inst_' . hash('sha256', $action . '|' . $ip) . '.json';
        $now = time();
        $allowed = true;
        $retryAfter = $windowSec;

        set_error_handler(static fn (): bool => true);
        try {
            $fh = fopen($file, 'c+');
            if ($fh) {
                if (flock($fh, LOCK_EX)) {
                    $raw = stream_get_contents($fh);
                    $data = ($raw !== false && $raw !== '') ? json_decode($raw, true) : null;
                    $hits = (is_array($data) && isset($data['hits']) && is_array($data['hits'])) ? $data['hits'] : [];
                    $hits = array_values(array_filter($hits, static fn($t): bool => is_int($t) && ($now - $t) < $windowSec));
                    if (count($hits) >= $maxHits) {
                        $allowed = false;
                        $oldest = (int)min($hits);
                        $retryAfter = max(1, $windowSec - ($now - $oldest));
                    } else {
                        $hits[] = $now;
                    }
                    ftruncate($fh, 0);
                    rewind($fh);
                    fwrite($fh, json_encode(['hits' => $hits]));
                    fflush($fh);
                    flock($fh, LOCK_UN);
                }
                fclose($fh);
            }
        } finally {
            restore_error_handler();
        }

        if (!$allowed) {
            if (!headers_sent()) {
                http_response_code(429);
                header('Retry-After: ' . $retryAfter);
                header('X-Content-Type-Options: nosniff');
            }
            if ($asJson) {
                $this->jsonResponse(['success' => false, 'error' => "Too many installer requests. Retry in {$retryAfter} seconds."], 429);
            } else {
                header('Content-Type: text/html; charset=utf-8');
                echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>429 Too Many Requests</title></head><body><h1>429 Too Many Requests</h1><p>Please wait before retrying.</p></body></html>';
            }
            return false;
        }
        return true;
    }

    private function sendSafeServerError(bool $asJson): void {
        if (!headers_sent()) {
            http_response_code(500);
            header('X-Content-Type-Options: nosniff');
        }
        if ($asJson) {
            $this->jsonResponse(['success' => false, 'error' => 'An internal installer error occurred. Check server permissions cleanly.'], 500);
            return;
        }
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Installer temporarily unavailable. Verify PHP server permissions.';
    }

    private function startInstallerSession(): void {
        if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli' && !headers_sent()) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
            session_set_cookie_params([
                'lifetime' => 3600,
                'path' => '/',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    private function getCsrfToken(): string {
        if (empty($_SESSION['_installer_csrf'])) {
            $_SESSION['_installer_csrf'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['_installer_csrf'];
    }

    private function getOrCreate2FASetupSecret(): string {
        if (empty($_SESSION['_installer_2fa_secret'])) {
            $twoFaPath = $this->rootPath . '/app/Core/TwoFactorService.php';
            if (is_file($twoFaPath)) {
                require_once $twoFaPath;
                $_SESSION['_installer_2fa_secret'] = \TwoFactorService::generateSecret(16);
            } else {
                $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
                $sec = '';
                for ($i = 0; $i < 16; $i++) {
                    $sec .= $alphabet[random_int(0, 31)];
                }
                $_SESSION['_installer_2fa_secret'] = $sec;
            }
        }
        return (string)$_SESSION['_installer_2fa_secret'];
    }

    private function validateInstallerCsrf(): bool {
        $posted = (string)($_POST['_installer_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        $sess = (string)($_SESSION['_installer_csrf'] ?? '');
        return $sess !== '' && $posted !== '' && hash_equals($sess, $posted);
    }

    private function getNonce(): string {
        static $nonce = null;
        if ($nonce === null) {
            $nonce = defined('CSP_NONCE') ? (string)CSP_NONCE : base64_encode(random_bytes(16));
        }
        return $nonce;
    }

    private function sendSecurityHeaders(): void {
        if (headers_sent()) {
            return;
        }
        $nonce = $this->getNonce();
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'nonce-{$nonce}'; object-src 'none'; frame-ancestors 'none'; base-uri 'self';");
    }

    private function detectCurrentBaseUrl(): string {
        $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') ? 'https' : 'http';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost:8000'));
        if (!preg_match('/^[a-zA-Z0-9.\-:]+$/', $host)) {
            $host = 'localhost:8000';
        }
        return $scheme . '://' . $host;
    }

    private function isJsonRequest(): bool {
        return (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    private function jsonResponse(array $payload, int $status = 200): void {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    }
}
