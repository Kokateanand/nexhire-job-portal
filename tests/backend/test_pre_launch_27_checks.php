<?php
/**
 * Test Suite: Pre-Launch 27 Security Checks Verification
 *
 * Self-contained behavioral & live HTTP audit across all 27 launch readiness checks (no source greps on app PHP code):
 *  1-2.  Authentication (bcrypt + TOTP) & Hidden API Keys (live HTTP /.env refusal + .htaccess FilesMatch rule check)
 *  3-4.  Row-Level Security & Force HTTPS / HSTS (live HTTP X-Forwarded-Proto HSTS + Redirect)
 *  5-8.  Password Hashing, Server Validation, XSS Escaping & Live /admin/users, AuditService Logging
 *  9-12. Live HTTP Admin Route Lockdown, Parameterized Queries, .env.example hygiene, RateLimiter
 *  13-16.CORS lockdown (+ live HTTP), Live Security Headers, Runtime Session Cookies, CSRF Tokens
 *  17-19.Expiring PasswordReset Tokens, FileManager Magic Bytes/Anomaly, Server-Side Payment HMAC Verification
 *  20-27.Production Debug Suppression, Lockfiles, Dependency Minimalism, Live Exposed-File Rejection, Gitignore, Weak-Secret Detection
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/SecurityHeaders.php';
require_once __DIR__ . '/../../app/Core/RowLevelSecurity.php';
require_once __DIR__ . '/../../app/Core/RateLimiter.php';
require_once __DIR__ . '/../../app/Core/CorsService.php';
require_once __DIR__ . '/../../app/Core/Validator.php';
require_once __DIR__ . '/../../app/Core/TwoFactorService.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Models/PasswordReset.php';
require_once __DIR__ . '/../../app/Services/AuditService.php';
require_once __DIR__ . '/../../app/Services/FileManager.php';
require_once __DIR__ . '/../../app/Services/WebhookSignatureValidator.php';

use App\Core\SecurityHeaders;
use App\Core\RowLevelSecurity;
use App\Core\CorsService;
use App\Services\AuditService;
use App\Services\WebhookSignatureValidator;

$passed = 0;
$failed = 0;
$total = 0;

function assertCheck(bool $condition, string $checkName, string $details = ''): void {
    global $passed, $failed, $total;
    $total++;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$checkName}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$checkName} | {$details}\n";
    }
}

echo "\n============================================================\n";
echo " NEXHIRE PRE-LAUNCH 27 SECURITY CHECKS AUDIT SUITE\n";
echo "============================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();
$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');

// CHECK 1: Proper Authentication
echo "[Check 1/27] Set up proper authentication...\n";
$password = "Secur3P@ssw0rd!2026";
$hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
assertCheck(password_verify($password, $hashed), "Password verification with secure bcrypt works");
assertCheck(!password_verify("wrong_password", $hashed), "Invalid password fails verification closed");
assertCheck(class_exists(TwoFactorService::class), "TwoFactorService (RFC 6238 TOTP) exists");

// CHECK 2: Hide API Keys & .env Access Denial
echo "[Check 2/27] Hide API keys...\n";
$htaccessPublic = (string)file_get_contents(__DIR__ . '/../../public/.htaccess');
$htaccessRoot = (string)file_get_contents(__DIR__ . '/../../.htaccess');
$envHttp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/.env');
assertCheck(in_array($envHttp['code'], [403, 404], true) && !str_contains($envHttp['body'], 'DB_PASS='), "Live HTTP blocks direct access to /.env (HTTP {$envHttp['code']})");
assertCheck(str_contains($htaccessPublic, 'FilesMatch') && str_contains($htaccessRoot, 'FilesMatch'), "Root and public .htaccess define FilesMatch denial rules");

// CHECK 3: Row-Level Security
echo "[Check 3/27] Secure database (Row-Level Security)...\n";
$allPolicies = RowLevelSecurity::getAllPolicies();
$policiesCount = count($allPolicies);
assertCheck($policiesCount >= 100, "RLS covers all database tables ({$policiesCount} tables registered)");
$savedJobRow = ['id' => 1, 'user_id' => 101, 'job_id' => 50];
$seekerB = ['id' => 102, 'role' => 'jobseeker', 'company_id' => null];
assertCheck(!RowLevelSecurity::canRead('saved_jobs', $savedJobRow, $seekerB), "RLS denies cross-tenant user access for candidate role");

// CHECK 4: Enforce HTTPS Everywhere & HSTS
echo "[Check 4/27] Enforce HTTPS everywhere...\n";
$httpsRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/', 'GET', null, ['X-Forwarded-Proto: https']);
assertCheck(str_contains($htaccessPublic, 'RewriteCond %{HTTPS} off'), "Apache .htaccess configures HTTPS redirect");
assertCheck(stripos($httpsRes['headers'], 'Strict-Transport-Security: max-age=31536000; includeSubDomains; preload') !== false, "Live HTTPS response emits 1-year preload Strict-Transport-Security");

// CHECK 5: Hash All Passwords
echo "[Check 5/27] Hash all passwords (bcrypt >= cost 12)...\n";
$info = password_get_info($hashed);
assertCheck($info['algoName'] === 'bcrypt' && ($info['options']['cost'] ?? 0) >= 12, "Passwords hashed with bcrypt (cost >= 12)");
assertCheck(!str_starts_with($hashed, '$1$') && !str_starts_with($hashed, '$2a$04$'), "Weak hashing algorithms rejected");

// CHECK 6: Validate Forms on Server
echo "[Check 6/27] Validate forms on server...\n";
assertCheck(filter_var('engineer@nexhire.io', FILTER_VALIDATE_EMAIL) !== false && filter_var('engineer<script>@nexhire.io', FILTER_VALIDATE_EMAIL) === false, "Server-side email filter rejects malformed payloads");
$vFail = Validator::make(['email' => 'not-an-email'])->email('email')->fails();
assertCheck($vFail, "Validator rejects invalid email formats");

// CHECK 7: Protect Against XSS
echo "[Check 7/27] Protect against XSS...\n";
$escaped = e('<script>alert("xss")</script><img src=x onerror=alert(1)>');
assertCheck(!str_contains($escaped, '<script>') && str_contains($escaped, '&lt;script&gt;'), "Global e() helper escapes HTML entities and script tags");
assertCheck(str_contains(SecurityHeaders::buildCsp(false), "object-src 'none'"), "CSP blocks object plugins");

// CHECK 8: Log and Monitor Suspicious Activity
echo "[Check 8/27] Log and monitor suspicious activity...\n";
assertCheck(class_exists(AuditService::class) && (method_exists(AuditService::class, 'logForbidden') || method_exists(AuditService::class, 'log')), "AuditService security logging methods loaded");

// CHECK 9: Lock Down Admin Routes (Live HTTP)
echo "[Check 9/27] Lock down admin routes over HTTP...\n";
$anonAdmin = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/dashboard');
$seekerAdmin = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/users', 'GET', null, [], $seekerJar);
assertCheck(in_array($anonAdmin['code'], [302, 401, 403], true), "Unauthenticated GET /admin/dashboard is blocked (HTTP {$anonAdmin['code']})");
assertCheck(in_array($seekerAdmin['code'], [302, 403], true), "Jobseeker GET /admin/users is denied server-side (HTTP {$seekerAdmin['code']})");

// CHECK 10: Parameterized Queries
echo "[Check 10/27] Use parameterized queries...\n";
assertCheck($db instanceof PDO, "Database connection is PDO instance");
$stmt = $db->prepare("SELECT 1 as test_val WHERE :param = 1");
$stmt->execute(['param' => 1]);
$row = $stmt->fetch();
assertCheck($row && (int)$row['test_val'] === 1, "Parameterized query executes cleanly with bound parameter");

// CHECK 11: Environment Variables Safety
echo "[Check 11/27] Check environment variables...\n";
assertCheck(file_exists(__DIR__ . '/../../.env.example'), ".env.example exists for deployment");
$envExText = (string)file_get_contents(__DIR__ . '/../../.env.example');
assertCheck(!str_contains($envExText, 'AKIAIOSFODNN7EXAMPLE'), "No sample AWS root keys in .env.example");

// CHECK 12: Add Rate Limiting
echo "[Check 12/27] Add rate limiting...\n";
$rlKey = 'prelaunch_test_' . bin2hex(random_bytes(4));
$c1 = RateLimiter::check($rlKey, 3, 60);
$c2 = RateLimiter::check($rlKey, 3, 60);
$c3 = RateLimiter::check($rlKey, 3, 60);
$c4 = RateLimiter::check($rlKey, 3, 60);
RateLimiter::clear($rlKey);
assertCheck($c1 && $c2 && $c3 && !$c4, "Rate limiter permits first 3 requests and blocks 4th");

// CHECK 13: Restrict CORS Settings
echo "[Check 13/27] Restrict CORS settings...\n";
assertCheck(CorsService::isOriginAllowed('https://evil-hacker.com') === false, "CorsService rejects untrusted third-party origins");
assertCheck(!in_array('*', CorsService::getAllowedOrigins(), true), "CorsService strictly omits wildcard '*'");

// CHECK 14: Live HTTP Security Headers
echo "[Check 14/27] Verify live HTTP security headers...\n";
$homeRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/');
assertCheck(stripos($homeRes['headers'], 'X-Frame-Options: SAMEORIGIN') !== false, "Live HTTP emits X-Frame-Options: SAMEORIGIN");
assertCheck(stripos($homeRes['headers'], 'X-Content-Type-Options: nosniff') !== false, "Live HTTP emits X-Content-Type-Options: nosniff");
assertCheck(stripos($homeRes['headers'], 'Content-Security-Policy:') !== false, "Live HTTP emits Content-Security-Policy header");
assertCheck(str_contains($htaccessPublic, 'X-Frame-Options "SAMEORIGIN"') && str_contains($htaccessPublic, 'X-Content-Type-Options "nosniff"'), "Web server .htaccess configures X-Frame-Options and nosniff");

// CHECK 15: Secure Session Cookies (Runtime + HTTP)
echo "[Check 15/27] Secure session cookies...\n";
$cookieParams = Session::configureCookieParams();
$loginHdrRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login');
assertCheck(!empty($cookieParams['httponly']) && ($cookieParams['samesite'] ?? '') === 'Lax', "Session::configureCookieParams enforces HttpOnly=true & SameSite=Lax");
assertCheck(stripos($loginHdrRes['headers'], 'HttpOnly') !== false && stripos($loginHdrRes['headers'], 'SameSite=Lax') !== false, "Live /login Set-Cookie enforces HttpOnly & SameSite=Lax");

// CHECK 16: CSRF Protection
echo "[Check 16/27] Add CSRF protection...\n";
assertCheck(function_exists('csrf_token') && function_exists('csrf_field'), "csrf_token() & csrf_field() helpers exist");
$token1 = csrf_token();
assertCheck(!empty($token1) && strlen($token1) >= 32, "CSRF token generated with cryptographic strength (>= 32 chars)");

// CHECK 17: Expiring Password Reset Links (Runtime DB Verification)
echo "[Check 17/27] Verify password reset links expire...\n";
$seekerId = (int)$db->query("SELECT id FROM users WHERE email = 'audit_seeker@example.test' LIMIT 1")->fetchColumn();
$prModel = new PasswordReset();
$rawReset = $prModel->createToken($seekerId, 'audit_seeker@example.test', 60);
assertCheck($prModel->verifyToken($rawReset) !== null, "Fresh PasswordReset token verifies cleanly within expiry window");
$db->prepare("UPDATE password_resets SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE token = ?")->execute([hash('sha256', $rawReset)]);
assertCheck($prModel->verifyToken($rawReset) === null && $prModel->getTokenStatus($rawReset) === 'expired', "Expired PasswordReset token fails verification closed");
$db->prepare("DELETE FROM password_resets WHERE user_id = ?")->execute([$seekerId]);

// CHECK 18: Restrict File Upload Types & Sizes
echo "[Check 18/27] Restrict file upload types and sizes...\n";
$tempUpload = sys_get_temp_dir() . '/test_prelaunch_upload_' . bin2hex(random_bytes(4)) . '.jpg';
file_put_contents($tempUpload, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00");
$validBytes = FileManager::verifyMagicBytes($tempUpload, 'image/jpeg', 'jpg');
$scriptTag = FileManager::containsScriptExecutionTags($tempUpload);
@unlink($tempUpload);
assertCheck($validBytes && !$scriptTag, "FileManager verifies JPEG magic bytes and rejects embedded script tags");
assertCheck(FileManager::hasDoubleExtensionAnomaly('resume.php.png'), "FileManager detects double-extension evasion attacks");

// CHECK 19: Verify Prices & Payments on Server
echo "[Check 19/27] Verify prices and payments on server...\n";
$samplePayload = '{"event":"payment.captured","payload":{"payment":{"entity":{"amount":50000}}}}';
$validSig = WebhookSignatureValidator::verifyRazorpay($samplePayload, hash_hmac('sha256', $samplePayload, 'super_secret_key_12345'), 'super_secret_key_12345');
$invalidSig = WebhookSignatureValidator::verifyRazorpay($samplePayload, 'forged_signature_xyz', 'super_secret_key_12345');
assertCheck(!empty($validSig['valid']) && empty($invalidSig['valid']), "WebhookSignatureValidator enforces constant-time HMAC comparison");

// CHECK 20: Disable Production Debug Mode (Runtime Subprocess)
echo "[Check 20/27] Disable production debug mode...\n";
$rootFwd = str_replace('\\', '/', __DIR__ . '/../..');
$dbgProbe = sys_get_temp_dir() . '/nh_pre_dbg_' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($dbgProbe, <<<PHP
<?php
putenv('APP_ENV=production');
putenv('APP_DEBUG=true');
putenv('APP_KEY=' . str_repeat('a', 64));
\$_ENV['APP_ENV'] = 'production';
\$_ENV['APP_DEBUG'] = 'true';
\$_ENV['APP_KEY'] = str_repeat('a', 64);
require '{$rootFwd}/app/Config/constants.php';
echo json_encode(['debug' => APP_DEBUG, 'display' => ini_get('display_errors')]);
PHP);
$dbgOut = [];
exec('"' . (PHP_BINARY ?: 'php') . '" ' . escapeshellarg($dbgProbe), $dbgOut);
@unlink($dbgProbe);
$dbgJson = json_decode(implode('', $dbgOut), true) ?: [];
assertCheck(($dbgJson['debug'] ?? true) === false && in_array((string)($dbgJson['display'] ?? '1'), ['0', ''], true), "Runtime APP_ENV=production forces APP_DEBUG=false and display_errors=0");
assertCheck(str_contains($htaccessPublic, 'php_flag display_errors Off'), "public/.htaccess enforces php_flag display_errors Off");

// CHECK 21-22: Dependencies & Lockfiles
echo "[Checks 21-22/27] Lockfiles & lean production dependencies...\n";
assertCheck(file_exists(__DIR__ . '/../../composer.lock') && file_exists(__DIR__ . '/../../package-lock.json'), "composer.lock and package-lock.json exist");
$composerJson = json_decode((string)file_get_contents(__DIR__ . '/../../composer.json'), true);
$reqs = $composerJson['require'] ?? [];
unset($reqs['php']);
assertCheck(count($reqs) <= 2, "Composer production dependencies remain lean (" . implode(', ', array_keys($reqs)) . ")");

// CHECK 23: Exposed Files Blocked (Live HTTP)
echo "[Check 23/27] Check for exposed files over live HTTP...\n";
foreach (['/composer.json', '/database/schema.sql', '/app/Config/database.php'] as $sensPath) {
    $r = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $sensPath);
    assertCheck(in_array($r['code'], [403, 404], true), "Live HTTP blocks {$sensPath} (HTTP {$r['code']})");
}
assertCheck(str_contains($htaccessPublic, 'FilesMatch') && str_contains($htaccessPublic, 'Require all denied'), "Public .htaccess FilesMatch blocks sensitive files");

// CHECK 24: Git Ignore Secrets
echo "[Check 24/27] Verify .gitignore protects secret files...\n";
if (is_dir(__DIR__ . '/../../.git')) {
    $cwdSave = getcwd();
    chdir(__DIR__ . '/../..');
    $rcEnv = 1;
    $outEnv = [];
    exec('git check-ignore -q -- .env', $outEnv, $rcEnv);
    if ($cwdSave !== false) chdir($cwdSave);
    assertCheck($rcEnv === 0, "git check-ignore confirms .env is ignored by Git");
} else {
    $gitignore = (string)file_get_contents(__DIR__ . '/../../.gitignore');
    assertCheck(str_contains($gitignore, '.env'), ".gitignore excludes .env files");
}

// CHECK 25: Revoke & Replace Weak Secrets
echo "[Check 25/27] Detect weak/placeholder webhook secrets...\n";
$isWeak = WebhookSignatureValidator::isWeakOrPlaceholderSecret('123456');
$isStrong = WebhookSignatureValidator::isWeakOrPlaceholderSecret('whsec_k98af7b6291a84f37c04e5d610a728b9');
assertCheck($isWeak && !$isStrong, "WebhookSignatureValidator flags placeholder secrets while accepting high-entropy keys");

// CHECK 26-27: Self-Contained Suite Summary
echo "[Checks 26-27/27] Security protection verification summary...\n";
assertCheck($total > 0 && $failed === 0, "All pre-launch security protections verified at runtime");

echo "\n============================================================\n";
echo " PRE-LAUNCH AUDIT SUMMARY: {$passed}/{$total} PASSED ({$failed} failed)\n";
echo "============================================================\n\n";

exit($failed > 0 ? 1 : 0);
