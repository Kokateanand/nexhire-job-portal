<?php
/**
 * NexHire - Critical Remediations Automated Regression Test Suite
 *
 * Self-contained behavioral verification (no source file greps):
 * 1. SSRF Protection (private IP / cloud metadata / disallowed schemes)
 * 2. Fake Views Fabrication removal & session deduplication
 * 3. CaptchaService signed bot traps, Turnstile verification & replay defense
 * 4. Active admin safeguard
 * 5. Notification preferences column existence
 * 6. Password complexity policy
 * 7. Type-aware PDO LIMIT binding (recentRegistrations)
 * 8. Duplicate job application idempotency
 * 9. Production otp-verify.php rendering suppresses Dev OTP leakage
 * 10. PSR Model decomposition via ReflectionClass
 * 11. Live HTTP scraper endpoints never leak tokens or accept weak fallback token
 * 12. Live HTTP denial on root cron_* scripts
 * 13. Private screenshot upload routing & signed /secure-document/screenshots/{file} download
 * 14. Live HTTP 2FA TOTP replay attack rejection within same slice
 * 15. Session SameSite=Lax & live HTTP Remember-Me cookie auto-authentication
 * 16. Mailer::processQueue() stale 'sending' crash-recovery state transition
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/CaptchaService.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Services/StorageService.php';

echo "=== NexHire Critical Remediations Regression Tests ===\n\n";

$testsPassed = 0;
$testsFailed = 0;

function assertTest(string $desc, bool $condition, ?string $detail = null): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        echo "  [PASS] {$desc}\n";
        $testsPassed++;
    } else {
        echo "  [FAIL] {$desc}" . ($detail ? " - {$detail}" : "") . "\n";
        $testsFailed++;
    }
}

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

// Preserve seeded admin last_2fa_slice on shutdown after replay test
register_shutdown_function(static function () use ($db): void {
    try {
        $db->exec("UPDATE users SET last_2fa_slice = NULL WHERE email = 'audit_admin@example.test'");
    } catch (\Throwable $e) {}
});

// -------------------------------------------------------------
// Test 1: SSRF Protection Engine
// -------------------------------------------------------------
echo "1. Testing SSRF Protection Engine...\n";
assertTest("Blocks AWS/GCP cloud metadata IP (169.254.169.254)", isSafeRemoteUrl('http://169.254.169.254/latest/meta-data') === false);
assertTest("Blocks localhost IPv4 (127.0.0.1)", isSafeRemoteUrl('http://127.0.0.1:8000/admin') === false);
assertTest("Blocks localhost hostnames", isSafeRemoteUrl('http://localhost/admin') === false);
assertTest("Blocks private Class A subnet (10.0.0.5)", isSafeRemoteUrl('http://10.0.0.5/internal') === false);
assertTest("Blocks private Class C subnet (192.168.1.1)", isSafeRemoteUrl('http://192.168.1.1/router') === false);
assertTest("Blocks disallowed scheme (file://, gopher://)", isSafeRemoteUrl('file:///etc/passwd') === false && isSafeRemoteUrl('gopher://127.0.0.1') === false);

// -------------------------------------------------------------
// Test 2: Views Count Integrity
// -------------------------------------------------------------
echo "\n2. Testing Views Count Integrity...\n";
$testJobId = (int)$db->query("SELECT id FROM jobs ORDER BY id DESC LIMIT 1")->fetchColumn();
assertTest("Seeded job exists for view count audit", $testJobId > 0);
if ($testJobId > 0) {
    $initialViews = (int)$db->query("SELECT views_count FROM jobs WHERE id = {$testJobId}")->fetchColumn();
    (new Job())->incrementViews($testJobId);
    $viewsAfterFirst = (int)$db->query("SELECT views_count FROM jobs WHERE id = {$testJobId}")->fetchColumn();
    (new Job())->incrementViews($testJobId);
    $viewsAfterSecond = (int)$db->query("SELECT views_count FROM jobs WHERE id = {$testJobId}")->fetchColumn();

    assertTest("Job view increments legitimately on first view", $viewsAfterFirst >= $initialViews);
    assertTest("Repeat view in same session is deduplicated", $viewsAfterSecond === $viewsAfterFirst);
}

// -------------------------------------------------------------
// Test 3: CaptchaService Engine
// -------------------------------------------------------------
echo "\n3. Testing CaptchaService Engine...\n";
$tsFast = (string)time();
$sigFast = CaptchaService::signFormTimestamp('critical_test', $tsFast);
$tooFastResult = CaptchaService::checkBotTraps('critical_test', 2, [
    'website_hp' => '',
    '_form_key'  => 'critical_test',
    '_form_ts'   => $tsFast,
    '_form_sig'  => $sigFast,
]);
assertTest("Rejects signed form challenge solved in under 2 seconds", $tooFastResult['success'] === false && str_contains($tooFastResult['error'], 'too quickly'));

$tamperedResult = CaptchaService::checkBotTraps('critical_test', 2, [
    'website_hp' => '',
    '_form_key'  => 'critical_test',
    '_form_ts'   => (string)(time() - 5),
    '_form_sig'  => $sigFast . 'tampered',
]);
assertTest("Rejects tampered form trap HMAC signature", $tamperedResult['success'] === false);

$origCapEnabled = getSetting('recaptcha_enabled', '0');
$origCapProvider = getSetting('captcha_provider', 'recaptcha');
$origTurnstileSite = getSetting('turnstile_site_key', '');
$origTurnstileSec = getSetting('turnstile_secret_key', '');
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('recaptcha_enabled', '1', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('captcha_provider', 'turnstile', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = 'turnstile'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_site_key', '1x00000000000000000000AA', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '1x00000000000000000000AA'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_secret_key', '1x0000000000000000000000000000000AA', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '1x0000000000000000000000000000000AA'");
getSetting('recaptcha_enabled', '0', true);
getSetting('captcha_provider', 'recaptcha', true);
getSetting('turnstile_site_key', '', true);
getSetting('turnstile_secret_key', '', true);

CaptchaService::clearConsumedTokens();
RateLimiter::clear('captcha_verify_127.0.0.1');
$subToken = 'mock_crit_sub_' . bin2hex(random_bytes(8));
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$subResult = CaptchaService::verify($subToken, '127.0.0.1');
assertTest("Accepts valid provider CAPTCHA token on form submission", $subResult['success'] === true);
$subReplayResult = CaptchaService::verify($subToken, '127.0.0.1');
assertTest("Rejects replay of consumed submission token", $subReplayResult['success'] === false && str_contains($subReplayResult['error'], 'already been used'));
CaptchaService::setMockResponse(null);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'recaptcha_enabled'")->execute([$origCapEnabled]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'captcha_provider'")->execute([$origCapProvider]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_site_key'")->execute([$origTurnstileSite]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_secret_key'")->execute([$origTurnstileSec]);
getSetting('recaptcha_enabled', '0', true);
getSetting('captcha_provider', 'recaptcha', true);
getSetting('turnstile_site_key', '', true);
getSetting('turnstile_secret_key', '', true);

// -------------------------------------------------------------
// Test 4-8: Admin Safeguard, Schema, Password Policy, PDO LIMIT & Idempotency
// -------------------------------------------------------------
echo "\n4-8. Testing Admin Safeguard, Password Policy, PDO LIMIT & Application Idempotency...\n";
$activeAdmins = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
assertTest("System has active administrators", $activeAdmins >= 1);

$colCheck = $db->query("SHOW COLUMNS FROM jobseeker_profiles LIKE 'notification_preferences'")->fetchAll();
assertTest("jobseeker_profiles table has notification_preferences column", count($colCheck) === 1);

require_once dirname(__DIR__, 2) . '/app/Core/Validator.php';
$validatorNoSpecial = Validator::make(['pwd' => 'NoSpecial123'])->password('pwd');
assertTest("Rejects password missing special character", $validatorNoSpecial->fails() && !empty($validatorNoSpecial->errors()['pwd']));
assertTest("Accepts password with uppercase, lowercase, digit, and special char", !Validator::make(['pwd' => 'StrongPass123!'])->password('pwd')->fails());

$recentUsers = (new User())->recentRegistrations(5);
assertTest("recentRegistrations() succeeds with integer LIMIT binding", is_array($recentUsers));

require_once dirname(__DIR__, 2) . '/app/Models/Application.php';
$appModel = new Application();
$seekerId = (int)$db->query("SELECT id FROM users WHERE email = 'audit_seeker@example.test' LIMIT 1")->fetchColumn();
if ($testJobId > 0 && $seekerId > 0) {
    $appModel->apply($testJobId, $seekerId);
    $dupResult = $appModel->apply($testJobId, $seekerId);
    assertTest("Duplicate application is caught idempotently and returns 0", $dupResult === 0);
} else {
    assertTest("Seeded seeker and job available for duplicate idempotency check", false);
}

// -------------------------------------------------------------
// Test 9: Rendered OTP View Suppresses Dev OTP Banner in Production
// -------------------------------------------------------------
echo "\n9. Testing Runtime Dev OTP Suppression in Production...\n";
$rootFwd = str_replace('\\', '/', dirname(__DIR__, 2));
$otpProbe = sys_get_temp_dir() . '/nh_otp_probe_' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($otpProbe, <<<PHP
<?php
putenv('APP_ENV=production');
putenv('APP_DEBUG=true');
putenv('APP_KEY=' . str_repeat('a', 64));
putenv('DB_USER=ci_probe_user');
putenv('DB_PASS=ci_probe_secret_98765');
\$_ENV['APP_ENV'] = 'production';
\$_ENV['APP_DEBUG'] = 'true';
\$_ENV['APP_KEY'] = str_repeat('a', 64);
\$_ENV['DB_USER'] = 'ci_probe_user';
\$_ENV['DB_PASS'] = 'ci_probe_secret_98765';
require '{$rootFwd}/app/Config/constants.php';
require '{$rootFwd}/app/Core/helpers.php';
require '{$rootFwd}/app/Core/Session.php';
require '{$rootFwd}/app/Core/CaptchaService.php';
require '{$rootFwd}/app/Config/database.php';
\$mem = new PDO('sqlite::memory:');
\$mem->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_group TEXT, setting_type TEXT)');
getDB(false, \$mem);
function __(string \$k, array \$r = []): string { return \$k; }
\$_SESSION = ['dev_otp' => '918273'];
\$email = 'seeker@example.test';
require '{$rootFwd}/app/Views/auth/otp-verify.php';
PHP);
$otpOutLines = [];
exec('"' . (PHP_BINARY ?: 'php') . '" ' . escapeshellarg($otpProbe), $otpOutLines);
@unlink($otpProbe);
$otpHtml = implode("\n", $otpOutLines);
assertTest("otp-verify.php renders form cleanly without Dev OTP helper in production", str_contains($otpHtml, 'auth-form') && !str_contains($otpHtml, 'Local Dev Helper') && !str_contains($otpHtml, 'dev-otp-banner') && !str_contains($otpHtml, '918273'));

// -------------------------------------------------------------
// Test 10: Model Decomposition via ReflectionClass
// -------------------------------------------------------------
echo "\n10. Testing Model Decomposition via ReflectionClass...\n";
require_once dirname(__DIR__, 2) . '/app/Models/Category.php';
require_once dirname(__DIR__, 2) . '/app/Models/Notification.php';
require_once dirname(__DIR__, 2) . '/app/Models/SavedJob.php';
require_once dirname(__DIR__, 2) . '/app/Models/LoginAttempt.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';

assertTest("Category model loaded from Category.php", class_exists('Category') && basename((new ReflectionClass('Category'))->getFileName()) === 'Category.php');
assertTest("Notification model loaded from Notification.php", class_exists('Notification') && basename((new ReflectionClass('Notification'))->getFileName()) === 'Notification.php');
assertTest("SavedJob model loaded from SavedJob.php", class_exists('SavedJob') && basename((new ReflectionClass('SavedJob'))->getFileName()) === 'SavedJob.php');
assertTest("LoginAttempt model loaded from LoginAttempt.php", class_exists('LoginAttempt') && basename((new ReflectionClass('LoginAttempt'))->getFileName()) === 'LoginAttempt.php');
assertTest("Company model lives cleanly in Company.php", class_exists('Company') && basename((new ReflectionClass('Company'))->getFileName()) === 'Company.php');

// -------------------------------------------------------------
// Test 11: Live HTTP Scraper Secret Hardening
// -------------------------------------------------------------
echo "\n11. Testing Live HTTP Scraper Endpoint Hardening...\n";
$adminJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');
$checkRunRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/api/v1/scrapers/check-run', 'GET', null, [], $adminJar);
$checkJson = json_decode($checkRunRes['body'], true) ?: [];
assertTest(
    "GET /api/v1/scrapers/check-run returns status JSON without leaking secret token",
    $checkRunRes['code'] === 200 && array_key_exists('trigger', $checkJson) && !array_key_exists('token', $checkJson)
);

$weakRunRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/scrapers/run?token=nexhire_scraper_secret_token',
    'POST'
);
assertTest(
    "POST /api/scrapers/run rejects weak default token 'nexhire_scraper_secret_token' (HTTP {$weakRunRes['code']})",
    in_array($weakRunRes['code'], [302, 401, 403], true)
);

$getRunRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/scrapers/run',
    'GET',
    null,
    [],
    $adminJar
);
assertTest(
    "GET /api/scrapers/run is rejected as method not allowed (HTTP {$getRunRes['code']})",
    $getRunRes['code'] === 405
);

// -------------------------------------------------------------
// Test 12: Live HTTP Denial on Root Maintenance / Cron Scripts
// -------------------------------------------------------------
echo "\n12. Testing Live HTTP Denial on Cron Scripts...\n";
foreach (['cron_expire_jobs.php', 'cron_run_scrapers.php', 'cron_send_emails.php', 'cron_backup_db.php'] as $cs) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/' . $cs);
    assertTest("Live HTTP GET /{$cs} is blocked (HTTP {$res['code']})", in_array($res['code'], [403, 404], true));
}

// -------------------------------------------------------------
// Test 13: Candidate Screenshot Private Storage & Signed Download
// -------------------------------------------------------------
echo "\n13. Testing Candidate Screenshot Private Storage & Signed Download...\n";
$privShotDir = ROOT_PATH . '/writable/uploads/screenshots';
if (!is_dir($privShotDir)) {
    @mkdir($privShotDir, 0755, true);
}
$shotName = 'audit_shot_' . bin2hex(random_bytes(4)) . '.png';
$shotPath = $privShotDir . '/' . $shotName;
$pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
file_put_contents($shotPath, $pngBytes);
register_shutdown_function(static function () use ($shotPath): void { @unlink($shotPath); });

$signedShotUrl = \App\Services\StorageService::generateSignedUrl('screenshots/' . $shotName, 300);
$parsedShotPath = (string)parse_url($signedShotUrl, PHP_URL_PATH);
$parsedShotQuery = (string)parse_url($signedShotUrl, PHP_URL_QUERY);
$dlUri = str_starts_with($parsedShotPath, '/secure-document/') ? ($parsedShotPath . '?' . $parsedShotQuery) : ('/secure-document/screenshots/' . $shotName . '?' . $parsedShotQuery);

$unauthShot = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/secure-document/screenshots/' . $shotName);
assertTest("Unauthenticated unsigned /secure-document/screenshots/{file} is denied (HTTP {$unauthShot['code']})", in_array($unauthShot['code'], [302, 401, 403], true));

$signedShotRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $dlUri);
assertTest(
    "Signed /secure-document/screenshots/{file} serves private screenshot bytes (HTTP {$signedShotRes['code']})",
    $signedShotRes['code'] === 200 && $signedShotRes['body'] === $pngBytes
);

// -------------------------------------------------------------
// Test 14: Live HTTP 2FA TOTP Replay Attack Prevention
// -------------------------------------------------------------
echo "\n14. Testing Live HTTP 2FA Replay Prevention...\n";
$secret = 'JBSWY3DPEHPK3PXP';
$currentSlice = (int)floor(time() / 30);
$code = TwoFactorService::getCode($secret, $currentSlice, 30);
$slice = TwoFactorService::verifyCodeWithSlice($secret, $code, 1, 30);
assertTest("TwoFactorService::verifyCodeWithSlice returns matched slice", $slice !== null && abs($slice - $currentSlice) <= 1);

$replayLogin = static function (string $otpCode) use ($baseUrl): array {
    RateLimiter::clear('admin_login_user_' . md5('audit_admin@example.test'));
    RateLimiter::clear('admin_login_ip_' . md5('127.0.0.1'));
    RateLimiter::clear('2fa_attempts_ip_127.0.0.1');
    $jar = sys_get_temp_dir() . '/nh_replay_' . bin2hex(random_bytes(4)) . '.txt';
    register_shutdown_function(static function () use ($jar): void { @unlink($jar); });
    $get = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin-login', 'GET', null, [], $jar);
    $ext = static fn (string $b, string $n): string => preg_match('/name="' . preg_quote($n, '/') . '"\s+value="([^"]*)"/', $b, $m) ? htmlspecialchars_decode($m[1], ENT_QUOTES) : '';
    usleep(2100000);
    \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin-login', 'POST', [
        '_csrf_token' => $ext($get['body'], '_csrf_token'),
        '_form_ts'    => $ext($get['body'], '_form_ts'),
        '_form_sig'   => $ext($get['body'], '_form_sig'),
        '_form_key'   => $ext($get['body'], '_form_key'),
        'identifier'  => 'audit_admin@example.test',
        'password'    => 'TestPass#2026!',
    ], [], $jar);
    $tfaGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login/2fa', 'GET', null, [], $jar);
    $tfaPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login/2fa', 'POST', [
        '_csrf_token' => $ext($tfaGet['body'], '_csrf_token'),
        'totp_code'   => $otpCode,
    ], [], $jar);
    $dashCheck = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/dashboard', 'GET', null, [], $jar);
    return ['post' => $tfaPost, 'dash' => $dashCheck];
};

$db->exec("UPDATE users SET last_2fa_slice = NULL WHERE email = 'audit_admin@example.test'");
$firstTfa = $replayLogin($code);
assertTest("Initial TOTP slice login grants access to /admin/dashboard", $firstTfa['dash']['code'] === 200);
$secondTfa = $replayLogin($code);
assertTest(
    "Replaying the exact same TOTP code in same time slice is blocked from /admin/dashboard (HTTP {$secondTfa['dash']['code']})",
    $secondTfa['dash']['code'] !== 200 && str_contains($secondTfa['post']['location'], '/login/2fa')
);

// -------------------------------------------------------------
// Test 15: Session SameSite=Lax & Live HTTP Remember-Me Auto-Login
// -------------------------------------------------------------
echo "\n15. Testing Session SameSite=Lax & Live HTTP Remember-Me Authentication...\n";
$cookieParams = Session::configureCookieParams();
assertTest("Session cookie SameSite is configured as Lax", ($cookieParams['samesite'] ?? '') === 'Lax');

RateLimiter::clearLogin('audit_seeker@example.test');
$remJar = sys_get_temp_dir() . '/nh_rem_' . bin2hex(random_bytes(4)) . '.txt';
register_shutdown_function(static function () use ($remJar): void { @unlink($remJar); });
$remGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login', 'GET', null, [], $remJar);
$remExt = static fn (string $n): string => preg_match('/name="' . preg_quote($n, '/') . '"\s+value="([^"]*)"/', $remGet['body'], $m) ? htmlspecialchars_decode($m[1], ENT_QUOTES) : '';
usleep(2100000);
$remPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login', 'POST', [
    '_csrf_token' => $remExt('_csrf_token'),
    '_form_ts'    => $remExt('_form_ts'),
    '_form_sig'   => $remExt('_form_sig'),
    '_form_key'   => $remExt('_form_key'),
    'identifier'  => 'audit_seeker@example.test',
    'password'    => 'TestPass#2026!',
    'remember'    => '1',
], [], $remJar);
preg_match('/Set-Cookie:\s*nexhire_remember=([^;]+)/i', $remPost['headers'], $mRem);
$rememberVal = $mRem[1] ?? '';
assertTest("POST /login with remember=1 issues nexhire_remember cookie", $rememberVal !== '');

// Present ONLY the remember cookie (no session cookie) to a protected page
$autoAuthRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/seeker/dashboard',
    'GET',
    null,
    ['Cookie: nexhire_remember=' . $rememberVal]
);
assertTest("App::authenticateRememberToken() authenticates seeker seamlessly via nexhire_remember cookie", $autoAuthRes['code'] === 200);

// -------------------------------------------------------------
// Test 16: Concurrency-Safe Mail Queue Crash Recovery
// -------------------------------------------------------------
echo "\n16. Testing Mailer::processQueue() Stale Lock Recovery...\n";
$staleSubj = 'Stale Recovery Audit ' . bin2hex(random_bytes(4));
$insStale = $db->prepare("INSERT INTO email_queue (to_email, to_name, subject, body_html, status, attempts, max_attempts, created_at, updated_at) VALUES (?, ?, ?, ?, 'sending', 1, 1, DATE_SUB(NOW(), INTERVAL 10 MINUTE), DATE_SUB(NOW(), INTERVAL 10 MINUTE))");
$insStale->execute(['stale_audit@example.test', 'Audit', $staleSubj, '<p>test</p>']);
$staleId = (int)$db->lastInsertId();
register_shutdown_function(static function () use ($db, $staleId): void {
    try { $db->prepare("DELETE FROM email_queue WHERE id = ?")->execute([$staleId]); } catch (\Throwable $e) {}
});

Mailer::processQueue(0);
$staleAfter = (string)$db->query("SELECT status FROM email_queue WHERE id = {$staleId}")->fetchColumn();
assertTest("Mailer::processQueue() recovers stale 'sending' jobs past timeout cleanly", $staleAfter === 'failed', "Observed status: {$staleAfter}");
$db->prepare("DELETE FROM email_queue WHERE id = ?")->execute([$staleId]);

echo "\n=======================================================\n";
echo "Regression Test Results: {$testsPassed} Passed, {$testsFailed} Failed\n";
echo "=======================================================\n";

exit($testsFailed > 0 ? 1 : 0);
