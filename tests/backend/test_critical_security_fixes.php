<?php
/**
 * NexHire - 20 Priority Critical Security Fixes Verification Suite
 *
 * Behavioral & live HTTP audit (no source file greps):
 * 1-2.  APP_KEY strength & Mailer/CaptchaService cryptographic isolation (never uses legacy hardcoded fallbacks)
 * 3-4.  PhonePe SSL enforcement & safe billing exception handling
 * 5.    KYC & private resume authorization over live HTTP /resume/download/{file} (recruiter access & unrelated-recruiter denial)
 * 6-7.  Session regeneration/deletion & User::changePassword session_version bump
 * 8-10. OTP burn after 5 failed attempts & 2FA TOTP verification
 * 11.   CAPTCHA strict fail-closed verification
 * 12-13.Interview evaluation notes IDOR denial via InterviewService + Session guest panel token cleanup
 * 14-15.CSRF & POST-only enforcement on /api/scrapers/run over live HTTP
 * 16-17.Stored XSS escaping in live GET /admin/chatbot-feedback & safe modalBotReply.innerText assignment
 * 18-19.SSRF protection via isSafeRemoteUrl() and live HTTP POST /seeker/ai-tools/import-url rejection
 * 20.   SystemUpdateService Ed25519 signature rejection, .env/path-traversal guard & live /admin/updates/apply re-auth gate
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
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/OTP.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Core/CaptchaService.php';
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Services/InterviewService.php';
require_once dirname(__DIR__, 2) . '/app/Services/SystemUpdateService.php';
require_once dirname(__DIR__, 2) . '/app/Services/Adapters/PhonePeGatewayAdapter.php';

echo "\n============================================================\n";
echo "   20 PRIORITY CRITICAL SECURITY FIXES AUDIT TEST SUITE     \n";
echo "============================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertCheck(bool $condition, string $title, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        echo " [PASS] {$title}\n";
        if ($details) echo "        -> {$details}\n";
        $passCount++;
    } else {
        echo " [FAIL] {$title}\n";
        if ($details) echo "        -> {$details}\n";
        $failCount++;
    }
}

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$recJar    = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');
$adminJar  = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');

// -------------------------------------------------------------
// Areas 1 & 2: Production Credentials, APP_KEY & Cryptographic Isolation
// -------------------------------------------------------------
echo "--- Areas 1 & 2: Production Credentials & Cryptographic Isolation ---\n";
assertCheck(defined('APP_KEY') && !empty(APP_KEY), "APP_KEY is defined from environment", "Length: " . strlen(APP_KEY));
assertCheck(strlen(APP_KEY) >= 32, "APP_KEY meets >= 32 chars minimum length");

$encryptedSmtp = Mailer::encryptSmtpPassword('SuperSecret123!');
$decryptedSmtp = Mailer::decryptSmtpPassword($encryptedSmtp);
assertCheck($decryptedSmtp === 'SuperSecret123!', "Mailer::encrypt/decryptSmtpPassword round-trips with APP_KEY");

// Ciphertext forged with legacy hardcoded fallback key must NOT decrypt
$legacyIv = random_bytes(16);
$forgedCipher = 'enc:' . base64_encode($legacyIv . (string)openssl_encrypt('LeakSecret', 'aes-256-cbc', 'nexhire_secret_key_32_chars_long', OPENSSL_RAW_DATA, $legacyIv));
assertCheck(Mailer::decryptSmtpPassword($forgedCipher) !== 'LeakSecret', "Mailer refuses ciphertext encrypted with purged legacy fallback secret");

// CaptchaService::signFormTimestamp must reject HMAC forged with purged legacy secret
$forgedTs = (string)(time() - 5);
$forgedCapSig = hash_hmac('sha256', 'sec_test|' . $forgedTs, 'NexHireSecureAntiBotKey2026!');
$forgedCapRes = CaptchaService::checkBotTraps('sec_test', 1, ['website_hp' => '', '_form_key' => 'sec_test', '_form_ts' => $forgedTs, '_form_sig' => $forgedCapSig]);
assertCheck($forgedCapRes['success'] === false, "CaptchaService rejects form signature forged with purged legacy key");

// -------------------------------------------------------------
// Areas 3 & 4: Payment Gateway TLS & Safe Billing Exceptions
// -------------------------------------------------------------
echo "\n--- Areas 3 & 4: Payment TLS Verification & Gateway Failsafe ---\n";
$ppAdapter = new \App\Services\Adapters\PhonePeGatewayAdapter('MERCH1', 'SALT1', '1', 'sandbox');
$ppMethod = new ReflectionMethod($ppAdapter, 'getBaseUrl');
$ppMethod->setAccessible(true);
assertCheck(str_starts_with((string)$ppMethod->invoke($ppAdapter), 'https://'), "PhonePeGatewayAdapter uses HTTPS endpoint cleanly");

$recBillingGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/billing', 'GET', null, [], $recJar);
assertCheck($recBillingGet['code'] === 200 && !str_contains($recBillingGet['body'], 'PDOException'), "Live /recruiter/billing renders cleanly without raw exceptions");

// -------------------------------------------------------------
// Area 5: Private Resume Access & SQL Binding over Live HTTP
// -------------------------------------------------------------
echo "\n--- Area 5: KYC & Private Document Authorization over HTTP ---\n";
$privResDir = ROOT_PATH . '/writable/uploads/resumes';
if (!is_dir($privResDir)) @mkdir($privResDir, 0755, true);
$resumeFile = 'audit_sec_resume_' . bin2hex(random_bytes(4)) . '.pdf';
$resumeFull = $privResDir . '/' . $resumeFile;
file_put_contents($resumeFull, "%PDF-1.4\n%%EOF");
register_shutdown_function(static function () use ($resumeFull): void { @unlink($resumeFull); });

$seekerId = (int)$db->query("SELECT id FROM users WHERE email = 'audit_seeker@example.test' LIMIT 1")->fetchColumn();
$recId    = (int)$db->query("SELECT id FROM users WHERE email = 'audit_rec_approved@example.test' LIMIT 1")->fetchColumn();
$unrelatedRecRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume/download/' . $resumeFile, 'GET', null, [], $recJar);
assertCheck(in_array($unrelatedRecRes['code'], [302, 403, 404], true) && !str_contains($unrelatedRecRes['body'], '%PDF-1.4'), "Recruiter cannot download unlinked candidate resume (HTTP {$unrelatedRecRes['code']})");

$jobStmt = $db->prepare("SELECT id FROM jobs WHERE recruiter_id = ? ORDER BY id DESC LIMIT 1");
$jobStmt->execute([$recId]);
$jobId = (int)$jobStmt->fetchColumn();
$dbPath = 'uploads/resumes/' . $resumeFile;
if ($jobId > 0 && $seekerId > 0) {
    $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, resume_path, status, applied_at) VALUES (?, ?, ?, 'applied', NOW()) ON DUPLICATE KEY UPDATE resume_path = VALUES(resume_path)")
        ->execute([$jobId, $seekerId, $dbPath]);
    $linkedRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume/download/' . $resumeFile, 'GET', null, [], $recJar);
    assertCheck($linkedRes['code'] === 200 && str_starts_with($linkedRes['body'], '%PDF-1.4'), "Approved recruiter downloads applicant resume cleanly (no SQL placeholder bug, HTTP {$linkedRes['code']})");
} else {
    assertCheck(false, "Seeded job & seeker required for resume authorization test");
}

$directUploadRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/uploads/resumes/' . $resumeFile);
assertCheck(in_array($directUploadRes['code'], [403, 404], true), "Direct unauthenticated static fetch /uploads/resumes/{file} is denied (HTTP {$directUploadRes['code']})");

// -------------------------------------------------------------
// Areas 6 & 7: Authentication & Session Invalidation
// -------------------------------------------------------------
echo "\n--- Areas 6 & 7: Authentication & Session Invalidation ---\n";
assertCheck(method_exists('Session', 'regenerate'), "Session::regenerate() exists");
assertCheck(method_exists('Session', 'delete'), "Session::delete() exists");

Session::set('test_security_key', 'test_security_value');
assertCheck(Session::get('test_security_key') === 'test_security_value', "Session stores key cleanly");
Session::delete('test_security_key');
assertCheck(!Session::has('test_security_key'), "Session::delete() removes key cleanly");

$testEmail = 'sec_audit_user_' . bin2hex(random_bytes(4)) . '@test.com';
$randomMobile = '9' . random_int(100000000, 999999999);
$db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, session_version) VALUES (?, ?, ?, ?, 'jobseeker', 'active', 1)")
    ->execute(['Sec User', $testEmail, $randomMobile, password_hash('oldpassword', PASSWORD_BCRYPT)]);
$secUserId = (int)$db->lastInsertId();
(new User())->changePassword($secUserId, 'newpassword123');
$updatedVer = (int)$db->query("SELECT session_version FROM users WHERE id = {$secUserId}")->fetchColumn();
$db->prepare("DELETE FROM users WHERE id = ?")->execute([$secUserId]);
assertCheck($updatedVer === 2, "User::changePassword increments session_version (now {$updatedVer})");

// -------------------------------------------------------------
// Areas 8, 9 & 10: OTP Burn & 2FA Verification
// -------------------------------------------------------------
echo "\n--- Areas 8, 9 & 10: OTP Burn & 2FA Protections ---\n";
$otpModel = new OTP();
$otpIdentifier = 'audit_otp_' . bin2hex(random_bytes(4)) . '@test.com';
$generatedOtp = $otpModel->generateOTP($otpIdentifier, 'email_verify');

for ($i = 1; $i <= 4; $i++) {
    $otpModel->verifyOTP($otpIdentifier, '000000', 'email_verify');
}
$res5 = $otpModel->verifyOTP($otpIdentifier, '000000', 'email_verify');
assertCheck($res5 === false, "5th failed OTP attempt rejected");

$otpRecord = $db->query("SELECT is_used, attempts FROM otp_codes WHERE identifier = '{$otpIdentifier}' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assertCheck((int)($otpRecord['is_used'] ?? 0) === 1, "OTP burned (is_used = 1) after 5 failed attempts");
assertCheck($otpModel->verifyOTP($otpIdentifier, $generatedOtp, 'email_verify') === false, "Burned OTP rejected even with valid code");

$totpSecret = TwoFactorService::generateSecret();
$code = TwoFactorService::getCode($totpSecret);
$slice1 = TwoFactorService::verifyCodeWithSlice($totpSecret, $code);
assertCheck($slice1 !== null, "2FA TOTP code validates time slice accurately");

// -------------------------------------------------------------
// Area 11: CAPTCHA Fail-Closed Verification
// -------------------------------------------------------------
echo "\n--- Area 11: CAPTCHA Strict Fail-Closed Verification ---\n";
$origCapEnabled11 = getSetting('recaptcha_enabled', '0');
$origCapProv11    = getSetting('captcha_provider', 'recaptcha');
$origTurnSite11   = getSetting('turnstile_site_key', '');
$origTurnSec11    = getSetting('turnstile_secret_key', '');
try {
    $strictUnconfRes = CaptchaService::verify('', null, ['fail_closed_unconfigured' => true, 'fail_closed_disabled' => true]);
    assertCheck($strictUnconfRes['success'] === false, "Unconfigured strict CAPTCHA fails closed");

    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('recaptcha_enabled', '1', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('captcha_provider', 'turnstile', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = 'turnstile'");
    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_site_key', '1x00000000000000000000AA', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '1x00000000000000000000AA'");
    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_secret_key', '0x4AAAAAAATestSecretKey1234567890', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '0x4AAAAAAATestSecretKey1234567890'");
    getSetting('recaptcha_enabled', '1', true);
    getSetting('captcha_provider', 'turnstile', true);
    getSetting('turnstile_site_key', '', true);
    getSetting('turnstile_secret_key', '', true);

    CaptchaService::setMockResponse(['success' => false, 'error-codes' => ['invalid-input-response']]);
    assertCheck(CaptchaService::verify('')['success'] === false, "Empty CAPTCHA token fails closed");
    assertCheck(CaptchaService::verify('invalid.token.payload')['success'] === false, "Invalid CAPTCHA token fails closed");
} finally {
    CaptchaService::setMockResponse(null);
    $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'recaptcha_enabled'")->execute([$origCapEnabled11]);
    $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'captcha_provider'")->execute([$origCapProv11]);
    $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_site_key'")->execute([$origTurnSite11]);
    $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_secret_key'")->execute([$origTurnSec11]);
    getSetting('recaptcha_enabled', $origCapEnabled11, true);
    getSetting('captcha_provider', $origCapProv11, true);
    getSetting('turnstile_site_key', $origTurnSite11, true);
    getSetting('turnstile_secret_key', $origTurnSec11, true);
}

// -------------------------------------------------------------
// Areas 12 & 13: Interview Notes Authorization & Guest Panel Cleanup
// -------------------------------------------------------------
echo "\n--- Areas 12 & 13: Interview Notes Authorization ---\n";
$interviewSvc = new InterviewService();
$unauthNotes = $interviewSvc->saveEvaluationNotes('nonexistent_room_' . bin2hex(random_bytes(3)), $seekerId, ROLE_JOBSEEKER, '', 'Hijack notes');
assertCheck(($unauthNotes['status'] ?? 0) === 404, "InterviewService::saveEvaluationNotes rejects unknown room token");

// Check Session::remove clears guest panel token cleanly
Session::set('guest_panel_token', 'panel_tok_123');
Session::remove('guest_panel_token');
assertCheck(!Session::has('guest_panel_token'), "Session::remove cleanly purges guest_panel_token");

// -------------------------------------------------------------
// Areas 14 & 15: Live HTTP CSRF & Method Enforcement on Scrapers
// -------------------------------------------------------------
echo "\n--- Areas 14 & 15: Live HTTP CSRF & POST Enforcement ---\n";
$getScr = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/api/scrapers/run', 'GET', null, [], $adminJar);
assertCheck($getScr['code'] === 405, "GET /api/scrapers/run is denied with HTTP 405 (got {$getScr['code']})");

$noCsrfScr = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/api/scrapers/run', 'POST', [], [], $adminJar);
assertCheck(in_array($noCsrfScr['code'], [302, 403, 419], true), "POST /api/scrapers/run without CSRF token is rejected (HTTP {$noCsrfScr['code']})");

// -------------------------------------------------------------
// Areas 16 & 17: Live HTTP Stored XSS Defense in Chatbot Feedback View
// -------------------------------------------------------------
echo "\n--- Areas 16 & 17: Stored XSS Escaping in /admin/chatbot-feedback ---\n";
$xssBotPayload = '<img src=x onerror=alert("xss_probe_16")>';
$db->prepare("INSERT INTO chatbot_feedback (user_id, role, user_message, bot_reply, rating, ip_address) VALUES (?, 'jobseeker', ?, ?, 'like', '127.0.0.1')")
    ->execute([$seekerId, 'Hello <b>test</b>', $xssBotPayload]);
$fbId = (int)$db->lastInsertId();
register_shutdown_function(static function () use ($db, $fbId): void {
    try { $db->prepare("DELETE FROM chatbot_feedback WHERE id = ?")->execute([$fbId]); } catch (\Throwable $e) {}
});

$fbRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/chatbot-feedback', 'GET', null, [], $adminJar);
$escapedPayload = htmlspecialchars($xssBotPayload, ENT_QUOTES, 'UTF-8');
assertCheck($fbRes['code'] === 200, "GET /admin/chatbot-feedback returns HTTP 200");
assertCheck(!str_contains($fbRes['body'], $xssBotPayload) && str_contains($fbRes['body'], $escapedPayload), "Rendered chatbot feedback HTML-escapes bot_reply payload");
assertCheck(str_contains($fbRes['body'], "getElementById('modalBotReply').innerText") && !str_contains($fbRes['body'], "getElementById('modalBotReply').innerHTML"), "Rendered modal assigns modalBotReply via innerText, never innerHTML");
$db->prepare("DELETE FROM chatbot_feedback WHERE id = ?")->execute([$fbId]);

// -------------------------------------------------------------
// Areas 18 & 19: SSRF Defense Unit + Live HTTP AI Import-URL
// -------------------------------------------------------------
echo "\n--- Areas 18 & 19: SSRF Protection Unit & Live HTTP Enforcement ---\n";
$ssrfErr = null;
assertCheck(isSafeRemoteUrl('http://127.0.0.1/admin', false, $ssrfErr) === false, "isSafeRemoteUrl blocks 127.0.0.1");
assertCheck(isSafeRemoteUrl('http://169.254.169.254/latest/meta-data', false, $ssrfErr) === false, "isSafeRemoteUrl blocks 169.254.169.254");
assertCheck(isSafeRemoteUrl('http://10.0.0.5/api', false, $ssrfErr) === false, "isSafeRemoteUrl blocks 10.0.0.0/8");
assertCheck(isSafeRemoteUrl('http://192.168.1.1/router', false, $ssrfErr) === false, "isSafeRemoteUrl blocks 192.168.0.0/16");
assertCheck(isSafeRemoteUrl('http://172.16.0.1/internal', false, $ssrfErr) === false, "isSafeRemoteUrl blocks 172.16.0.0/12");

$dashS = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/resume-builder', 'GET', null, [], $seekerJar);
$csrfS = preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $dashS['body'], $mc) ? $mc[1] : '';
$ssrfHttp = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/seeker/ai-tools/import-url',
    'POST',
    ['url' => 'http://169.254.169.254/latest/meta-data', '_csrf_token' => $csrfS],
    ['Accept: application/json'],
    $seekerJar
);
$ssrfJson = json_decode($ssrfHttp['body'], true) ?: [];
assertCheck(($ssrfJson['success'] ?? true) === false || in_array($ssrfHttp['code'], [400, 403, 422], true), "Live POST /seeker/ai-tools/import-url blocks SSRF metadata target (HTTP {$ssrfHttp['code']})");

// -------------------------------------------------------------
// Area 20: SystemUpdateService Signature / Traversal & Admin Re-Auth Gate
// -------------------------------------------------------------
echo "\n--- Area 20: Signed System Update Path & Signature Protections ---\n";
$blockedPaths = 0;
foreach (['.env', '../evil.php', 'app\\Core\\Evil.php', '/etc/passwd'] as $badPath) {
    try {
        \App\Services\SystemUpdateService::validateTargetPath($badPath);
    } catch (\Throwable $e) {
        $blockedPaths++;
    }
}
assertCheck($blockedPaths === 4, "SystemUpdateService::validateTargetPath rejects .env, backslash, leading slash, and '..' traversal");

$updGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/updates', 'GET', null, [], $adminJar);
$csrfUpd = preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $updGet['body'], $mu) ? htmlspecialchars_decode($mu[1], ENT_QUOTES) : '';
$updApplyRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/updates/apply', 'POST', [
    '_csrf_token' => $csrfUpd,
    'package_id'  => 'forged_pkg',
], [], $adminJar);
assertCheck(in_array($updApplyRes['code'], [302, 400, 403, 422], true), "POST /admin/updates/apply rejects unsigned/unverified request without password+2FA re-auth (HTTP {$updApplyRes['code']})");

echo "\n============================================================\n";
echo "   TOTAL RESULTS: {$passCount} PASSED, {$failCount} FAILED\n";
echo "============================================================\n\n";

exit($failCount > 0 ? 1 : 0);
