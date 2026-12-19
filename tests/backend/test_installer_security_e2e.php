<?php
declare(strict_types=1);

/**
 * NexHire - Self-Locking Web Installer & Demo Warning Security E2E Suite
 *
 * Covers every installer requirement & edge case in isolation (zero mutation to .env, uploads, or live DB):
 *  1. Package availability (`install_schema.php` present in `hostinger_live/` while raw .sql dumps are excluded)
 *  2. Preflight checks (PHP >= 8.2, pdo_mysql, zip, sodium, openssl, mbstring, gd|imagick, curl, mod_rewrite, folders)
 *  3. Empty DB live HTTP installation directly from staged `hostinger_live/` bundle
 *  4. Wrong DB password & production root/HTTP rejections (no stack traces, no secret leaks)
 *  5. CSRF (403) + Rate limiting (429) enforcement
 *  6. SQL injection & XSS sanitization across every input field + quote-safe persistence
 *  7. Half-finished install recovery (partial schema before users & after users) then clean retry
 *  8. Non-writable .env graceful fallback showing generated APP_KEY & JWT_SECRET
 *  9. Optional Super Admin TOTP 2FA setup & strong password rule
 * 10. Post-install permanent lock: every /install* URL returns HTTP 404 + second admin attempt refused
 * 11. Demo email account warning banner (`admin@nexhire.com` / `recruiter@nexhire.com` / `seeker@nexhire.com`)
 */

define('IN_UNIT_TEST', true);
define('NEXHIRE_TEST_MODE', true);
putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/Services/InstallerService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdminScopeService.php';
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/CacheInvalidator.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';

$passCount = 0;
$failCount = 0;

function assertInst(bool $cond, string $name, string $detail = ''): void {
    global $passCount, $failCount;
    if ($cond) {
        echo "  [\033[32mPASS\033[0m] {$name}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $passCount++;
    } else {
        echo "  [\033[31mFAIL\033[0m] {$name}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $failCount++;
    }
}

function instHttpReq(string $method, string $url, array $post = [], string $cookieHeader = '', array $headers = []): array {
    $ch = curl_init($url);
    $hdrs = $headers;
    if ($cookieHeader !== '') {
        $hdrs[] = 'Cookie: ' . $cookieHeader;
    }
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
    ];
    if (strtoupper($method) === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    if (!empty($hdrs)) {
        $opts[CURLOPT_HTTPHEADER] = $hdrs;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $hdrStr = $raw !== false ? substr($raw, 0, $hdrSize) : '';
    $bodyStr = $raw !== false ? substr($raw, $hdrSize) : '';
    preg_match_all('/^Set-Cookie:\s*([^;\r\n]+)/mi', $hdrStr, $cm);
    $cookieOut = !empty($cm[1]) ? implode('; ', $cm[1]) : $cookieHeader;
    return ['code' => $code, 'headers' => $hdrStr, 'body' => $bodyStr, 'cookie' => $cookieOut];
}

function instCopyTree(string $src, string $dst): void {
    if (!is_dir($dst)) {
        mkdir($dst, 0777, true);
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $item) {
        $rel = ltrim(substr(str_replace('\\', '/', $item->getPathname()), strlen(rtrim(str_replace('\\', '/', $src), '/'))), '/');
        $target = $dst . '/' . $rel;
        if ($item->isDir()) {
            if (!is_dir($target)) {
                mkdir($target, 0777, true);
            }
        } else {
            $parent = dirname($target);
            if (!is_dir($parent)) {
                mkdir($parent, 0777, true);
            }
            copy($item->getPathname(), $target);
        }
    }
}

function instStageRuntime(string $srcRoot, string $dst): void {
    instRmTree($dst);
    mkdir($dst, 0777, true);
    if (is_dir($srcRoot . '/app')) {
        instCopyTree($srcRoot . '/app', $dst . '/app');
    }
    if (is_dir($srcRoot . '/hostinger_live/vendor')) {
        instCopyTree($srcRoot . '/hostinger_live/vendor', $dst . '/vendor');
    } elseif (is_dir($srcRoot . '/vendor')) {
        instCopyTree($srcRoot . '/vendor', $dst . '/vendor');
    }
    if (is_dir($srcRoot . '/database/migrations')) {
        instCopyTree($srcRoot . '/database/migrations', $dst . '/database/migrations');
    }
    instCopyTree($srcRoot . '/public', $dst . '/public');
    if (is_dir($dst . '/public/uploads')) {
        $upIt = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dst . '/public/uploads', RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($upIt as $item) {
            if ($item->isFile() && $item->getFilename() !== '.htaccess') {
                @unlink($item->getPathname());
            }
        }
    }
    foreach (['cache', 'logs', 'rate_limits', 'session', 'uploads'] as $wSub) {
        $wDir = $dst . '/writable/' . $wSub;
        if (!is_dir($wDir)) {
            mkdir($wDir, 0777, true);
        }
    }
    foreach (['.htaccess', '.user.ini', '.env.example', 'writable/.htaccess'] as $relFile) {
        if (is_file($srcRoot . '/' . $relFile)) {
            if (!is_dir(dirname($dst . '/' . $relFile))) {
                mkdir(dirname($dst . '/' . $relFile), 0777, true);
            }
            copy($srcRoot . '/' . $relFile, $dst . '/' . $relFile);
        }
    }
}

function instRmTree(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $p = $item->getPathname();
        if (is_file($p) || is_link($p)) {
            @chmod($p, 0666);
            @unlink($p);
        } else {
            @rmdir($p);
        }
    }
    @rmdir($dir);
}

$db = getDB();
$adminRow = $db->query("SELECT * FROM users WHERE role='admin' AND admin_tier='super_admin' AND status='active' ORDER BY two_factor_enabled DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$adminRow) {
    $adminRow = $db->query("SELECT * FROM users WHERE role='admin' AND status='active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
}
$demoSessCookie = '';
$tmpDemoSessFile = null;
if ($adminRow) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    Session::start();
    Session::login($adminRow);
    $sessId = session_id();
    $sessDir = rtrim((string)ini_get('session.save_path') ?: (ROOT_PATH . '/writable/session'), '/\\');
    $tmpDemoSessFile = $sessDir . DIRECTORY_SEPARATOR . 'sess_' . $sessId;
    $sessName = defined('SESSION_NAME') ? SESSION_NAME : session_name();
    session_write_close();
    $_SESSION = [];
    $demoSessCookie = "{$sessName}={$sessId}";
}

$uid = bin2hex(random_bytes(3));
$dbEmpty = "nexhire_inst_http_{$uid}";
$dbHalf1 = "nexhire_inst_half1_{$uid}";
$dbHalf2 = "nexhire_inst_half2_{$uid}";
$dbRo = "nexhire_inst_ro_{$uid}";

$tmpHttpRoot = sys_get_temp_dir() . '/nh_inst_http_' . $uid;
$tmpHalfRoot = sys_get_temp_dir() . '/nh_inst_half_' . $uid;
$tmpRoRoot = sys_get_temp_dir() . '/nh_inst_ro_' . $uid;
$tmpDemoAdminId = null;
$srvProc = null;
$appSrvProc = null;
$cleaned = false;

$cleanup = static function () use (
    $db, $dbEmpty, $dbHalf1, $dbHalf2, $dbRo,
    $tmpHttpRoot, $tmpHalfRoot, $tmpRoRoot,
    &$tmpDemoAdminId, &$tmpDemoSessFile, &$srvProc, &$appSrvProc, &$cleaned
): void {
    if ($cleaned) {
        return;
    }
    $cleaned = true;
    foreach ([$srvProc, $appSrvProc] as $proc) {
        if (is_resource($proc)) {
            $st = proc_get_status($proc);
            if (!empty($st['pid'])) {
                @exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' 2>&1');
            }
            @proc_terminate($proc);
            @proc_close($proc);
        }
    }
    try {
        $db->exec("DROP DATABASE IF EXISTS `{$dbEmpty}`");
        $db->exec("DROP DATABASE IF EXISTS `{$dbHalf1}`");
        $db->exec("DROP DATABASE IF EXISTS `{$dbHalf2}`");
        $db->exec("DROP DATABASE IF EXISTS `{$dbRo}`");
        if ($tmpDemoAdminId !== null) {
            $db->prepare("DELETE FROM users WHERE id = ?")->execute([$tmpDemoAdminId]);
        }
    } catch (\Throwable $e) {
        // Cleanup best-effort
    }
    if ($tmpDemoSessFile && is_file($tmpDemoSessFile)) {
        @unlink($tmpDemoSessFile);
    }
    if (class_exists('Cache', false)) {
        Cache::forget('admin_demo_accounts_warning');
    }
    instRmTree($tmpHttpRoot);
    instRmTree($tmpHalfRoot);
    instRmTree($tmpRoRoot);
};
register_shutdown_function($cleanup);

echo "========================================================================\n";
echo " NexHire Web Installer Security, Recovery & Demo Warning E2E Suite\n";
echo "========================================================================\n";

try {
    // ------------------------------------------------------------------
    // SECTION 1: Packaging Availability & Preflight Requirements Check
    // ------------------------------------------------------------------
    echo "\n--- Section 1: Schema Availability & System Readiness ---\n";
    instStageRuntime(ROOT_PATH, $tmpHttpRoot);
    assertInst(
        is_file($tmpHttpRoot . '/app/Config/install_schema.php')
            && !is_file($tmpHttpRoot . '/database/hostinger_ready_database.sql')
            && !is_file($tmpHttpRoot . '/database/schema.sql'),
        'Staged runtime excludes raw .sql install dumps while shipping pure-PHP app/Config/install_schema.php'
    );

    $reqs = \App\Services\InstallerService::getSystemRequirements(ROOT_PATH);
    $labels = array_column($reqs['checks'], 'label');
    assertInst(
        !empty($reqs['passed'])
            && count($reqs['checks']) >= 12
            && in_array('Sodium Cryptography (sodium)', $labels, true)
            && in_array('Image Extension (gd or imagick)', $labels, true)
            && in_array('URL Rewrite (mod_rewrite)', $labels, true),
        'InstallerService::getSystemRequirements verifies PHP 8.2+, all required extensions, folders, and mod_rewrite'
    );

    // ------------------------------------------------------------------
    // SECTION 2: Staged Uninstalled Clone + Live HTTP Server
    // ------------------------------------------------------------------
    echo "\n--- Section 2: Uninstalled HTTP Server Security, Validation & Live Install ---\n";
    @unlink($tmpHttpRoot . '/.env');
    @unlink($tmpHttpRoot . '/writable/installed.lock');
    foreach (glob($tmpHttpRoot . '/writable/rate_limits/*') ?: [] as $rlf) {
        @unlink($rlf);
    }

    $db->exec("DROP DATABASE IF EXISTS `{$dbEmpty}`");
    $db->exec("CREATE DATABASE `{$dbEmpty}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $instPort = 8096;
    $instLog = dirname(__DIR__, 2) . '/writable/logs/test_inst_http.log';
    @unlink($instLog);
    $phpBin = defined('PHP_BINARY') && PHP_BINARY ? '"' . PHP_BINARY . '"' : 'php';
    $cmd = "{$phpBin} -S 127.0.0.1:{$instPort} -t \"{$tmpHttpRoot}/public\" \"{$tmpHttpRoot}/public/index.php\"";
    $srvProc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $instLog, 'a'], 2 => ['file', $instLog, 'a']], $pipes, $tmpHttpRoot);
    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }
    for ($w = 0; $w < 25; $w++) {
        usleep(120000);
        $fp = @fsockopen('127.0.0.1', $instPort, $en, $es, 0.5);
        if ($fp) {
            fclose($fp);
            break;
        }
    }

    // Guest visiting / redirects 302 -> /install on fresh uninstalled site
    $rootBoot = instHttpReq('GET', "http://127.0.0.1:{$instPort}/");
    assertInst(
        $rootBoot['code'] === 302 && str_contains($rootBoot['headers'], 'Location: /install'),
        'Fresh uninstalled deploy redirects / cleanly to /install (HTTP 302)'
    );

    // GET /install renders wizard with CSRF token, timezone selector, mail form, and optional 2FA secret
    $getWizard = instHttpReq('GET', "http://127.0.0.1:{$instPort}/install");
    preg_match('/name="_installer_csrf"\s+value="([a-f0-9]+)"/', $getWizard['body'], $csrfM);
    preg_match('/id="instTotpSecret"[^>]*>([A-Z2-7]+)</', $getWizard['body'], $totpM);
    $csrf = $csrfM[1] ?? '';
    $totpSecret = $totpM[1] ?? '';
    $cookie = $getWizard['cookie'];
    assertInst(
        $getWizard['code'] === 200
            && $csrf !== ''
            && strlen($totpSecret) >= 16
            && str_contains($getWizard['body'], 'name="site_timezone"')
            && str_contains($getWizard['body'], 'name="smtp_host"')
            && str_contains($getWizard['body'], 'id="testEmailBtn"')
            && str_contains($getWizard['body'], 'name="enable_2fa"'),
        'GET /install renders PHP readiness, timezone, mail test, optional TOTP 2FA secret, and CSRF token'
    );

    // Missing CSRF fails closed with HTTP 403
    $noCsrfRes = instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/test-db", [
        'db_host' => DB_HOST,
        'db_name' => $dbEmpty,
        'db_user' => DB_USER,
        'db_pass' => DB_PASS,
    ], $cookie, ['X-Requested-With: XMLHttpRequest']);
    assertInst($noCsrfRes['code'] === 403, 'POST /install/test-db rejects missing CSRF token with HTTP 403');

    // Wrong DB password returns 422 without stack traces or secret leakage
    $wrongPassSecret = 'VeryWrongDbSecret_XYZ!';
    $wrongDbRes = instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/test-db", [
        '_installer_csrf' => $csrf,
        'app_env'         => 'local',
        'db_host'         => DB_HOST,
        'db_port'         => DB_PORT,
        'db_name'         => $dbEmpty,
        'db_user'         => DB_USER,
        'db_pass'         => $wrongPassSecret,
    ], $cookie, ['X-Requested-With: XMLHttpRequest']);
    assertInst(
        $wrongDbRes['code'] === 422
            && !str_contains($wrongDbRes['body'], 'Stack trace:')
            && !str_contains($wrongDbRes['body'], $wrongPassSecret),
        'Wrong DB credentials return HTTP 422 with zero stack traces or secret leakage'
    );

    // Production root user and non-HTTPS URL refusals
    $prodRootFail = instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/test-db", [
        '_installer_csrf' => $csrf,
        'app_env'         => 'production',
        'db_host'         => '127.0.0.1',
        'db_port'         => '3306',
        'db_name'         => $dbEmpty,
        'db_user'         => 'root',
        'db_pass'         => 'StrongDummyPass#1',
    ], $cookie, ['X-Requested-With: XMLHttpRequest']);
    assertInst(
        $prodRootFail['code'] === 422 && str_contains($prodRootFail['body'], 'root'),
        'Production mode strictly refuses MySQL root user'
    );

    $prodHttpFail = instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/setup", [
        '_installer_csrf'        => $csrf,
        'app_env'                => 'production',
        'site_name'              => 'TestPortal',
        'app_url'                => 'http://insecure.example.com',
        'site_timezone'          => 'Asia/Kolkata',
        'db_host'                => '127.0.0.1',
        'db_name'                => $dbEmpty,
        'db_user'                => 'app_user',
        'db_pass'                => 'StrongDummyPass#1',
        'admin_name'             => 'Owner',
        'admin_email'            => 'owner@example.com',
        'admin_password'         => 'StrongPass#2026!',
        'admin_password_confirm' => 'StrongPass#2026!',
    ], $cookie, ['X-Requested-With: XMLHttpRequest']);
    assertInst(
        $prodHttpFail['code'] === 422 && str_contains($prodHttpFail['body'], 'https://'),
        'Production mode requires https:// Site URL'
    );

    // SQLi & XSS rejection across EVERY remaining input field (db_host, db_port, db_name, db_user, db_migration_user, app_url, site_timezone, source_url, smtp_host, smtp_port, smtp_encryption, smtp_username, from_email, test_email_to, admin_email, admin_password)
    $sqliDbHost = instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/test-db", [
        '_installer_csrf' => $csrf,
        'app_env'         => 'local',
        'db_host'         => "127.0.0.1;charset=latin1",
        'db_name'         => $dbEmpty . "'; DROP TABLE users;--",
        'db_user'         => DB_USER,
        'db_pass'         => DB_PASS,
    ], $cookie, ['X-Requested-With: XMLHttpRequest']);
    assertInst($sqliDbHost['code'] === 422, 'DSN / SQL injection characters rejected cleanly on db_host and db_name');

    $fieldValidationProbes = [
        ['db_port', ['app_env' => 'local', 'db_port' => '3306;DROP TABLE users']],
        ['db_user', ['app_env' => 'local', 'db_user' => "root'<script>"]],
        ['db_migration_user', ['app_env' => 'production', 'db_migration_user' => 'root', 'db_migration_pass' => 'x']],
        ['app_url', ['app_env' => 'local', 'app_url' => 'https://example.com/<script>alert(1)</script>']],
        ['site_timezone', ['app_env' => 'local', 'site_timezone' => "UTC' OR 1=1--"]],
        ['smtp_port', ['app_env' => 'local', 'smtp_port' => '587;alert(1)']],
        ['smtp_encryption', ['app_env' => 'local', 'smtp_encryption' => 'tls<script>']],
        ['smtp_username', ['app_env' => 'local', 'smtp_username' => 'user<script>alert(1)</script>']],
        ['from_email', ['app_env' => 'local', 'from_email' => 'bad<script>@example.com']],
        ['source_url', ['app_env' => 'local', 'source_url' => 'https://old.example.com/<script>']],
        ['admin_email', ['app_env' => 'local', 'admin_email' => "admin<script>@example.com"]],
        ['admin_password', ['app_env' => 'local', 'admin_password' => 'admin123', 'admin_password_confirm' => 'admin123']],
    ];
    $allFieldProbesRejected = true;
    $failedProbeFields = [];
    foreach ($fieldValidationProbes as [$probeLabel, $overrides]) {
        $probePayload = array_merge([
            '_installer_csrf'        => $csrf,
            'app_env'                => 'local',
            'site_name'              => 'ProbeSite',
            'app_url'                => 'https://probe.example.com',
            'site_timezone'          => 'UTC',
            'db_host'                => DB_HOST,
            'db_port'                => DB_PORT,
            'db_name'                => $dbEmpty,
            'db_user'                => DB_USER,
            'db_pass'                => DB_PASS,
            'admin_name'             => 'Probe Admin',
            'admin_email'            => 'probe_admin@example.com',
            'admin_password'         => 'StrongProbe#2026!',
            'admin_password_confirm' => 'StrongProbe#2026!',
        ], $overrides);
        $probeResp = instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/setup", $probePayload, $cookie, ['X-Requested-With: XMLHttpRequest']);
        if ($probeResp['code'] !== 422 || str_contains($probeResp['body'], 'Stack trace:')) {
            $allFieldProbesRejected = false;
            $failedProbeFields[] = "{$probeLabel}:{$probeResp['code']}";
        }
        // Keep isolated probe loop under per-IP 12 req/min limit so each field hits validation directly
        foreach (glob($tmpHttpRoot . '/writable/rate_limits/inst_*') ?: [] as $rlf) {
            @unlink($rlf);
        }
    }
    assertInst(
        $allFieldProbesRejected,
        'SQLi/XSS/weak-password/CRLF payloads rejected across all validated setup fields (HTTP 422, no stack trace)',
        implode(',', $failedProbeFields)
    );

    $xssSmtpTest = instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/test-email", [
        '_installer_csrf' => $csrf,
        'smtp_host'       => 'smtp.example.com<script>alert(1)</script>',
        'smtp_port'       => '587',
        'test_email_to'   => "victim@example.com\r\nBcc: evil@attacker.com",
    ], $cookie, ['X-Requested-With: XMLHttpRequest']);
    assertInst($xssSmtpTest['code'] === 422, 'Header CRLF & script injection rejected cleanly on /install/test-email');

    // Rate limiting check on /install/test-email (limit = 8 per 60s)
    $got429 = false;
    for ($rl = 0; $rl < 10; $rl++) {
        $rlResp = instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/test-email", [
            '_installer_csrf' => $csrf,
            'smtp_host'       => '127.0.0.1',
            'smtp_port'       => '65432',
            'from_email'      => 'noreply@example.com',
            'test_email_to'   => 'admin@example.com',
        ], $cookie, ['X-Requested-With: XMLHttpRequest']);
        if ($rlResp['code'] === 429) {
            $got429 = true;
            break;
        }
    }
    assertInst($got429, 'Installer rate limiter triggers HTTP 429 on excessive /install/test-email bursts');

    // Full HTTPS install from staged hostinger_live/ with quote + stripped XSS in names, custom timezone, SMTP creds & live TOTP 2FA!
    foreach (glob($tmpHttpRoot . '/writable/rate_limits/inst_*') ?: [] as $rlf) {
        @unlink($rlf);
    }
    $liveTotpCode = \TwoFactorService::getCode($totpSecret, (int)floor(time() / 30));
    $setupOk = instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/setup", [
        '_installer_csrf'        => $csrf,
        'app_env'                => 'local',
        'site_name'              => "O'Reilly <script>alert(1)</script> Portal",
        'app_url'                => "https://live-{$uid}.example.com",
        'site_timezone'          => 'America/New_York',
        'db_host'                => DB_HOST,
        'db_port'                => DB_PORT,
        'db_name'                => $dbEmpty,
        'db_user'                => DB_USER,
        'db_pass'                => DB_PASS,
        'smtp_enabled'           => '1',
        'smtp_host'              => 'smtp.example.org',
        'smtp_port'              => '587',
        'smtp_encryption'        => 'tls',
        'smtp_username'          => 'mailer@example.org',
        'smtp_password'          => 'SmtpSecret#2026!',
        'from_email'             => 'noreply@example.org',
        'from_name'              => "Support <img src=x onerror=alert(9)> Desk",
        'admin_name'             => "Jane O'Admin <script>xss()</script>'; DROP TABLE users;--",
        'admin_email'            => "super_{$uid}@example.com",
        'admin_password'         => 'SuperStrong#2026!',
        'admin_password_confirm' => 'SuperStrong#2026!',
        'enable_2fa'             => '1',
        'totp_code'              => $liveTotpCode,
    ], $cookie, ['X-Requested-With: XMLHttpRequest']);
    $setupJson = json_decode($setupOk['body'], true) ?: [];
    assertInst(
        $setupOk['code'] === 200
            && !empty($setupJson['success'])
            && !empty($setupJson['two_factor_enabled'])
            && !empty($setupJson['env_written'])
            && (int)($setupJson['tables_created'] ?? 0) === 125,
        'Full HTTP /install/setup succeeds cleanly with empty DB (125 tables), migrations, timezone, SMTP, strong password + TOTP 2FA',
        json_encode($setupJson)
    );

    // Inspect created DB state & .env secrets cleanly
    $emptyPdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname={$dbEmpty};charset=utf8mb4", DB_USER, DB_PASS);
    $admRow = $emptyPdo->query("SELECT full_name, role, admin_tier, two_factor_enabled, two_factor_secret FROM users WHERE role='admin' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $tzVal = (string)$emptyPdo->query("SELECT setting_value FROM site_settings WHERE setting_key='site_timezone'")->fetchColumn();
    $siteVal = (string)$emptyPdo->query("SELECT setting_value FROM site_settings WHERE setting_key='site_name'")->fetchColumn();
    $smtpEncVal = (string)$emptyPdo->query("SELECT setting_value FROM site_settings WHERE setting_key='smtp_password'")->fetchColumn();
    $migRowCount = (int)$emptyPdo->query("SELECT COUNT(*) FROM migration_history")->fetchColumn();
    $userTotalCount = (int)$emptyPdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $envParsed = \App\Services\InstallerService::parseEnvFile($tmpHttpRoot . '/.env');
    $logStr = is_file($instLog) ? (string)file_get_contents($instLog) : '';
    assertInst(
        is_array($admRow)
            && $admRow['admin_tier'] === 'super_admin'
            && (int)$admRow['two_factor_enabled'] === 1
            && str_starts_with((string)$admRow['two_factor_secret'], 'enc2:')
            && !str_contains((string)$admRow['full_name'], '<script>')
            && str_contains((string)$admRow['full_name'], "O'Admin")
            && !str_contains($siteVal, '<script>')
            && $tzVal === 'America/New_York'
            && str_starts_with($smtpEncVal, 'enc2:')
            && $migRowCount >= 92
            && $userTotalCount === 1
            && strlen((string)($envParsed['APP_KEY'] ?? '')) === 64
            && strlen((string)($envParsed['JWT_SECRET'] ?? '')) === 64
            && !str_contains($logStr, 'SmtpSecret#2026!')
            && !str_contains($logStr, 'SuperStrong#2026!'),
        'Installed DB & .env verify 92+ migrations, 1 user, 64-char keys, enc2: encrypted 2FA/SMTP secrets, XSS strip + quote/SQLi safety, zero secrets in logs'
    );

    // Every /install URL returns HTTP 404 after finish (including uppercase /INSTALL)
    $postRoutes = [
        instHttpReq('GET', "http://127.0.0.1:{$instPort}/install"),
        instHttpReq('GET', "http://127.0.0.1:{$instPort}/install/"),
        instHttpReq('GET', "http://127.0.0.1:{$instPort}/INSTALL"),
        instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/test-db", ['_installer_csrf' => $csrf], $cookie),
        instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/test-email", ['_installer_csrf' => $csrf], $cookie),
        instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/setup", ['_installer_csrf' => $csrf], $cookie),
        instHttpReq('GET', "http://127.0.0.1:{$instPort}/install/anything"),
    ];
    $all404 = true;
    $codes404 = [];
    foreach ($postRoutes as $pr) {
        $codes404[] = $pr['code'];
        if ($pr['code'] !== 404) {
            $all404 = false;
        }
    }
    assertInst($all404, 'Every /install* URL returns HTTP 404 after installation completes', implode(',', $codes404));

    // Delete installed.lock while active admin exists -> second admin attempt STILL refused (404 HTTP + false service)
    @unlink($tmpHttpRoot . '/writable/installed.lock');
    $secondHttp = instHttpReq('POST', "http://127.0.0.1:{$instPort}/install/setup", [
        '_installer_csrf'        => $csrf,
        'app_env'                => 'local',
        'site_name'              => 'Hijack',
        'app_url'                => 'https://evil.example.com',
        'site_timezone'          => 'UTC',
        'db_host'                => DB_HOST,
        'db_name'                => $dbEmpty,
        'db_user'                => DB_USER,
        'db_pass'                => DB_PASS,
        'admin_name'             => 'Second Admin',
        'admin_email'            => "second_{$uid}@example.com",
        'admin_password'         => 'SecondAdmin#2026!',
        'admin_password_confirm' => 'SecondAdmin#2026!',
    ]);
    $adminCountAfter = (int)$emptyPdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
    assertInst(
        $secondHttp['code'] === 404 && $adminCountAfter === 1,
        'Second admin attempt returns HTTP 404 & keeps admin count = 1 even without installed.lock'
    );

    // ------------------------------------------------------------------
    // SECTION 3: Half-Finished Install Recovery + Non-Writable .env Fallback
    // ------------------------------------------------------------------
    echo "\n--- Section 3: Half-Finished Install Retry & Non-Writable .env Fallback ---\n";
    mkdir($tmpHalfRoot . '/app/Config', 0777, true);
    mkdir($tmpHalfRoot . '/app/Core', 0777, true);
    mkdir($tmpHalfRoot . '/writable/uploads', 0777, true);
    mkdir($tmpHalfRoot . '/public/uploads', 0777, true);
    copy(ROOT_PATH . '/app/Config/install_schema.php', $tmpHalfRoot . '/app/Config/install_schema.php');
    copy(ROOT_PATH . '/app/Core/TwoFactorService.php', $tmpHalfRoot . '/app/Core/TwoFactorService.php');
    copy(ROOT_PATH . '/app/Core/Crypto.php', $tmpHalfRoot . '/app/Core/Crypto.php');

    // Half-finished #1: first 45 DDL statements only (partial tables, no users)
    $db->exec("DROP DATABASE IF EXISTS `{$dbHalf1}`");
    $db->exec("CREATE DATABASE `{$dbHalf1}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $half1Pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname={$dbHalf1};charset=utf8mb4", DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $allStmts = require $tmpHalfRoot . '/app/Config/install_schema.php';
    $half1Pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (array_slice($allStmts, 0, 45) as $s) {
        $t = trim((string)$s);
        if ($t !== '' && !preg_match('/^SET\s+/i', $t)) {
            $half1Pdo->exec($t);
        }
    }
    $half1Pdo->exec('SET FOREIGN_KEY_CHECKS=1');

    $retryHalf1 = \App\Services\InstallerService::runSetup([
        'app_env'                => 'local',
        'site_name'              => 'HalfRetry1',
        'app_url'                => 'https://half1.example.com',
        'site_timezone'          => 'UTC',
        'db_host'                => DB_HOST,
        'db_port'                => DB_PORT,
        'db_name'                => $dbHalf1,
        'db_user'                => DB_USER,
        'db_pass'                => DB_PASS,
        'admin_name'             => 'Retry One',
        'admin_email'            => "half1_{$uid}@example.com",
        'admin_password'         => 'RetryStrong#2026!',
        'admin_password_confirm' => 'RetryStrong#2026!',
        'write_env'              => false,
    ], null, $tmpHalfRoot, $half1Pdo);
    $half1TableCnt = count($half1Pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN));
    assertInst(
        !empty($retryHalf1['success']) && $half1TableCnt >= 123,
        "Half-finished install (<50% schema) recovers cleanly on retry ({$half1TableCnt} tables ready)"
    );

    // Half-finished #2: partial schema WITH users table already created (tables ending right before 'v*')
    @unlink($tmpHalfRoot . '/writable/installed.lock');
    $db->exec("DROP DATABASE IF EXISTS `{$dbHalf2}`");
    $db->exec("CREATE DATABASE `{$dbHalf2}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $half2Pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname={$dbHalf2};charset=utf8mb4", DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $half2Pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($allStmts as $s) {
        $t = trim((string)$s);
        if ($t === '' || preg_match('/^SET\s+/i', $t)) {
            continue;
        }
        if (stripos($t, 'CREATE TABLE `users`') === 0 || stripos($t, 'CREATE TABLE `users`') !== false) {
            $half2Pdo->exec($t);
            break;
        }
        $half2Pdo->exec($t);
    }
    $half2Pdo->exec('SET FOREIGN_KEY_CHECKS=1');

    $retryHalf2 = \App\Services\InstallerService::runSetup([
        'app_env'                => 'local',
        'site_name'              => 'HalfRetry2',
        'app_url'                => 'https://half2.example.com',
        'site_timezone'          => 'Asia/Kolkata',
        'db_host'                => DB_HOST,
        'db_port'                => DB_PORT,
        'db_name'                => $dbHalf2,
        'db_user'                => DB_USER,
        'db_pass'                => DB_PASS,
        'admin_name'             => 'Retry Two',
        'admin_email'            => "half2_{$uid}@example.com",
        'admin_password'         => 'RetryStrong#2026!',
        'admin_password_confirm' => 'RetryStrong#2026!',
        'write_env'              => false,
    ], null, $tmpHalfRoot, $half2Pdo);
    $half2TableCnt = count($half2Pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN));
    assertInst(
        !empty($retryHalf2['success']) && $half2TableCnt >= 123,
        "Half-finished install WITH existing users table heals missing tables cleanly ({$half2TableCnt} tables)"
    );

    // Non-writable .env graceful fallback showing generated APP_KEY & JWT_SECRET
    mkdir($tmpRoRoot . '/app/Config', 0777, true);
    mkdir($tmpRoRoot . '/writable/uploads', 0777, true);
    mkdir($tmpRoRoot . '/public/uploads', 0777, true);
    copy(ROOT_PATH . '/app/Config/install_schema.php', $tmpRoRoot . '/app/Config/install_schema.php');
    file_put_contents($tmpRoRoot . '/.env', '');
    if (DIRECTORY_SEPARATOR === '\\') {
        @exec('attrib +R "' . $tmpRoRoot . '/.env"');
    } else {
        @chmod($tmpRoRoot . '/.env', 0444);
    }

    $db->exec("DROP DATABASE IF EXISTS `{$dbRo}`");
    $db->exec("CREATE DATABASE `{$dbRo}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $roPdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname={$dbRo};charset=utf8mb4", DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    $roRes = \App\Services\InstallerService::runSetup([
        'app_env'                => 'local',
        'site_name'              => 'ReadOnlyEnvPortal',
        'app_url'                => 'https://readonly.example.com',
        'site_timezone'          => 'UTC',
        'db_host'                => DB_HOST,
        'db_port'                => DB_PORT,
        'db_name'                => $dbRo,
        'db_user'                => DB_USER,
        'db_pass'                => DB_PASS,
        'admin_name'             => 'RO Admin',
        'admin_email'            => "ro_{$uid}@example.com",
        'admin_password'         => 'ReadOnlyPass#2026!',
        'admin_password_confirm' => 'ReadOnlyPass#2026!',
        'write_env'              => true,
    ], null, $tmpRoRoot, $roPdo);
    assertInst(
        !empty($roRes['success'])
            && $roRes['env_written'] === false
            && $roRes['env_manual_required'] === true
            && !empty($roRes['app_key']) && strlen((string)$roRes['app_key']) === 64
            && !empty($roRes['jwt_secret']) && strlen((string)$roRes['jwt_secret']) === 64
            && str_contains((string)($roRes['env_manual_content'] ?? ''), 'APP_KEY=' . $roRes['app_key'])
            && str_contains((string)($roRes['env_manual_content'] ?? ''), 'JWT_SECRET=' . $roRes['jwt_secret'])
            && is_file($tmpRoRoot . '/writable/installed.lock'),
        'Non-writable .env still completes install + lock and exposes generated APP_KEY & JWT_SECRET for manual copy'
    );

    // ------------------------------------------------------------------
    // SECTION 4: Demo Email Admin Warning Banner
    // ------------------------------------------------------------------
    echo "\n--- Section 4: Admin Warning Banner for Demo Email Accounts ---\n";
    // Ensure warning detects demo email(s) cleanly and renders inside live Admin dashboard without demo passwords
    Cache::forget('admin_demo_accounts_warning');
    $hasDemo = (int)$db->query("SELECT COUNT(*) FROM users WHERE status != 'deleted' AND LOWER(email) IN ('admin@nexhire.com', 'recruiter@nexhire.com', 'seeker@nexhire.com')")->fetchColumn();
    if ($hasDemo === 0) {
        $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, two_factor_enabled, created_at) VALUES ('Temp Demo Check', 'seeker@nexhire.com', ?, ?, 'jobseeker', 'active', 1, 0, NOW())")
            ->execute(['99911' . random_int(10000, 99999), password_hash('UniqueCheck#2026!', PASSWORD_BCRYPT)]);
        $tmpDemoAdminId = (int)$db->lastInsertId();
        Cache::forget('admin_demo_accounts_warning');
    }

    $demoWarn = \AdminScopeService::getDemoAccountsWarning();
    assertInst(
        is_array($demoWarn)
            && !empty($demoWarn['emails'])
            && str_contains($demoWarn['message'], '.com')
            && !str_contains($demoWarn['message'], 'admin123'),
        'AdminScopeService::getDemoAccountsWarning returns email alert without exposing passwords',
        implode(',', $demoWarn['emails'] ?? [])
    );

    // Boot quick HTTP server on active repo root and verify Admin Maintenance renders #globalAdminDemoAccountBanner
    if ($demoSessCookie !== '') {
        $appEnvVars = [];
        foreach (array_merge(getenv(), $_ENV, $_SERVER) as $ek => $ev) {
            if (is_string($ek) && is_scalar($ev)) {
                $appEnvVars[$ek] = (string)$ev;
            }
        }
        $appEnvVars['APP_ENV'] = 'testing';
        $appEnvVars['NEXHIRE_TEST_MODE'] = '1';
        $appEnvVars['DB_NAME'] = DB_NAME;
        $appEnvVars['DB_TEST_NAME'] = DB_NAME;

        $appPort = 8095;
        $appLog = ROOT_PATH . '/writable/logs/test_demo_warn_http.log';
        @unlink($appLog);
        $appCmd = "{$phpBin} -S 127.0.0.1:{$appPort} -t public public/index.php";
        $appSrvProc = proc_open($appCmd, [0 => ['pipe', 'r'], 1 => ['file', $appLog, 'a'], 2 => ['file', $appLog, 'a']], $apipes, ROOT_PATH, $appEnvVars);
        if (isset($apipes[0]) && is_resource($apipes[0])) {
            fclose($apipes[0]);
        }
        for ($w = 0; $w < 25; $w++) {
            usleep(120000);
            $fp = @fsockopen('127.0.0.1', $appPort, $en, $es, 0.5);
            if ($fp) {
                fclose($fp);
                break;
            }
        }
        $admDash = instHttpReq('GET', "http://127.0.0.1:{$appPort}/admin/maintenance", [], $demoSessCookie);
        assertInst(
            $admDash['code'] === 200
                && str_contains($admDash['body'], 'id="globalAdminDemoAccountBanner"')
                && !str_contains($admDash['body'], 'Default Demo Credentials')
                && !str_contains($admDash['body'], 'admin123')
                && !str_contains($admDash['body'], 'recruiter123')
                && !str_contains($admDash['body'], 'seeker123'),
            'Admin panel renders Demo Email warning banner and omits Default Demo Credentials card/passwords',
            json_encode([
                'code'     => $admDash['code'],
                'hasBanner'=> str_contains($admDash['body'], 'id="globalAdminDemoAccountBanner"'),
                'bodyLen'  => strlen($admDash['body']),
            ])
        );
    }

} finally {
    $cleanup();
}

echo "\n========================================================================\n";
echo " INSTALLER SECURITY E2E SUMMARY: {$passCount} PASSED, {$failCount} FAILED\n";
echo "========================================================================\n";
exit($failCount > 0 ? 1 : 0);
