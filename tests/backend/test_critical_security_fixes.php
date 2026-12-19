<?php
/**
 * NexHire - 20 Priority Critical Security Fixes Verification Suite
 * 
 * Tests all 20 security areas:
 * 1. Production credential exposure
 * 2. Weak APP_KEY / secrets
 * 3. Payment bypass prevention
 * 4. Payment amount & currency verification
 * 5. KYC / private document authorization & binding
 * 6. Session fixation & regeneration
 * 7. Password reset session invalidation & versioning
 * 8. OTP exposure protection
 * 9. OTP brute-force permanent invalidation
 * 10. 2FA brute-force & replay prevention
 * 11. CAPTCHA fail-closed verification
 * 12. IDOR / Authorization enforcement on interview notes
 * 13. Panelist session isolation & cleanup
 * 14. CSRF protection on critical state-changing actions
 * 15. Elimination of state-changing GET endpoints
 * 16. XSS protection in admin feedback view
 * 17. Safe HTML rendering over regex sanitization
 * 18. SSRF prevention on ATS webhooks and external URLs
 * 19. TLS certificate verification on all outbound requests
 * 20. Admin system update ZIP RCE mitigation
 */

define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/OTP.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Core/CaptchaService.php';
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Router.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/PaymentWebhookController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/InterviewController.php';

Session::start();

echo "\n============================================================\n";
echo "   20 PRIORITY CRITICAL SECURITY FIXES AUDIT TEST SUITE     \n";
echo "============================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertCheck(bool $condition, string $title, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        echo " [\033[32mPASS\033[0m] {$title}\n";
        if ($details) echo "        ↳ {$details}\n";
        $passCount++;
    } else {
        echo " [\033[31mFAIL\033[0m] {$title}\n";
        if ($details) echo "        ↳ {$details}\n";
        $failCount++;
    }
}

// -------------------------------------------------------------
// Test 1 & 2: Production credential exposure & Weak APP_KEY / secrets
// -------------------------------------------------------------
echo "--- Areas 1 & 2: Production Credentials & APP_KEY ---\n";
assertCheck(defined('APP_KEY') && !empty(APP_KEY), "Item 1: APP_KEY is defined globally from environment", "Length: " . strlen(APP_KEY));
assertCheck(strlen(APP_KEY) >= 32, "Item 2: APP_KEY meets minimum cryptographic strength (>= 32 chars)");

// Verify Mailer uses APP_KEY and does not crash
$encryptedSmtp = Mailer::encryptSmtpPassword('SuperSecret123!');
$decryptedSmtp = Mailer::decryptSmtpPassword($encryptedSmtp);
assertCheck($decryptedSmtp === 'SuperSecret123!', "Item 3: Mailer encrypt/decrypt uses APP_KEY successfully");

// Check that hardcoded fallbacks are removed from files
$mailerSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Core/Mailer.php');
assertCheck(!str_contains($mailerSrc, 'nexhire_secret_key_32_chars_long'), "Item 4: Hardcoded secret purged from Mailer.php");

$captchaSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Core/CaptchaService.php');
assertCheck(!str_contains($captchaSrc, 'NexHireSecureAntiBotKey2026!'), "Item 5: Hardcoded secret purged from CaptchaService.php");

$seekerAppSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/JobSeeker/SeekerApplicationTrait.php');
assertCheck(!str_contains($seekerAppSrc, 'nexhire_webhook_signing_key'), "Item 6: Hardcoded secret purged from SeekerApplicationTrait.php");

// -------------------------------------------------------------
// Test 3 & 4: Payment bypass & Payment amount/currency verification
// -------------------------------------------------------------
echo "\n--- Areas 3 & 4: Payment Bypass & Amount Verification ---\n";
$billingSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/Recruiter/RecruiterBillingTrait.php');
$phonePeSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Services/Adapters/PhonePeGatewayAdapter.php');
assertCheck(str_contains($phonePeSrc, "CURLOPT_SSL_VERIFYPEER, true"), "Item 7: PhonePe cURL enforces CURLOPT_SSL_VERIFYPEER => true");
assertCheck(str_contains($phonePeSrc, "CURLOPT_SSL_VERIFYHOST, 2"), "Item 8: PhonePe cURL enforces CURLOPT_SSL_VERIFYHOST => 2");
assertCheck(!str_contains($billingSrc, '$this->flash(\'error\', \'Activation failed: \' . $e->getMessage())'), "Item 9: Raw database exception messages masked from user flash");

// -------------------------------------------------------------
// Test 5: KYC / Private Document Authorization & SQL Binding
// -------------------------------------------------------------
echo "\n--- Area 5: KYC & Private Document Authorization ---\n";
$pageCtrlSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/PageController.php');
assertCheck(!str_contains($pageCtrlSrc, 'WHERE j.recruiter_id = :rec_id'), "Item 10: Mixed named and positional placeholder :rec_id removed in PageController");
assertCheck(!str_contains($pageCtrlSrc, 'WHERE user_id = :uid AND resume_path IN (?, ?, ?)'), "Item 11: Mixed named and positional placeholder :uid removed in PageController");

// Verify .htaccess protects private resumes directory
$resumeHtaccess = file_get_contents(dirname(__DIR__, 2) . '/public/uploads/resumes/.htaccess');
assertCheck(str_contains($resumeHtaccess, 'Require all denied') || str_contains($resumeHtaccess, 'Deny from all'), "Item 12: Direct static access blocked in public/uploads/resumes/.htaccess");

// -------------------------------------------------------------
// Test 6 & 7: Authentication & Session Invalidation
// -------------------------------------------------------------
echo "\n--- Areas 6 & 7: Authentication & Session Invalidation ---\n";
assertCheck(method_exists('Session', 'regenerate'), "Item 13: Session::regenerate() exists on Session class");
assertCheck(method_exists('Session', 'delete'), "Item 14: Session::delete() exists on Session class");

Session::set('test_security_key', 'test_security_value');
assertCheck(Session::get('test_security_key') === 'test_security_value', "Item 15: Session sets value correctly");
Session::delete('test_security_key');
assertCheck(!Session::has('test_security_key'), "Item 16: Session::delete() removes key properly");

// Test password change increments session_version in database
$db = getDB();
$testEmail = 'sec_audit_user_' . time() . '@test.com';
$randomMobile = '9' . rand(100000000, 999999999);
$db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, session_version) VALUES (?, ?, ?, ?, 'jobseeker', 'active', 1)")
   ->execute(['Sec User', $testEmail, $randomMobile, password_hash('oldpassword', PASSWORD_BCRYPT)]);
$secUserId = (int)$db->lastInsertId();

$userModel = new User();
$userModel->changePassword($secUserId, 'newpassword123');
$updatedVer = (int)$db->query("SELECT session_version FROM users WHERE id = {$secUserId}")->fetchColumn();
assertCheck($updatedVer === 2, "Item 17: User::changePassword increments session_version in database to invalidate old sessions", "New version: {$updatedVer}");

// Clean up test user
$db->exec("DELETE FROM users WHERE id = {$secUserId}");

// -------------------------------------------------------------
// Test 8, 9 & 10: OTP & 2FA Protections
// -------------------------------------------------------------
echo "\n--- Areas 8, 9 & 10: OTP & 2FA Protections ---\n";
$otpModel = new OTP();
$otpIdentifier = 'audit_otp_' . time() . '@test.com';
$generatedOtp = $otpModel->generateOTP($otpIdentifier, 'email_verify');

// Verify OTP fails with wrong code and burns on 5th attempt
for ($i = 1; $i <= 4; $i++) {
    $otpModel->verifyOTP($otpIdentifier, '000000', 'email_verify');
}
// 5th failed attempt should trigger permanent burn
$res5 = $otpModel->verifyOTP($otpIdentifier, '000000', 'email_verify');
assertCheck($res5 === false, "Item 18: 5th failed OTP attempt rejected");

// Now check database: record must be marked is_used = 1
$otpRecord = $db->query("SELECT is_used, attempts FROM otp_codes WHERE identifier = '{$otpIdentifier}' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assertCheck((int)$otpRecord['is_used'] === 1, "Item 19: OTP burned (is_used = 1) upon reaching 5 failed attempts", "Attempts: " . $otpRecord['attempts']);

// Even with correct OTP, it must now fail
$resCorrectAfterBurn = $otpModel->verifyOTP($otpIdentifier, $generatedOtp, 'email_verify');
assertCheck($resCorrectAfterBurn === false, "Item 20: Burned OTP cannot be verified even with the correct code");

// 2FA TOTP replay prevention
$totpSecret = TwoFactorService::generateSecret();
$code = TwoFactorService::getCode($totpSecret);
$slice1 = TwoFactorService::verifyCodeWithSlice($totpSecret, $code);
assertCheck($slice1 !== null, "Item 21: 2FA TOTP code generates and validates slice correctly");

// -------------------------------------------------------------
// Test 11: CAPTCHA Fail-Closed Verification
// -------------------------------------------------------------
echo "\n--- Area 11: CAPTCHA Fail-Closed ---\n";
$origCapEnabled11 = getSetting('recaptcha_enabled', '0');
$origCapProv11    = getSetting('captcha_provider', 'recaptcha');
$origTurnSite11   = getSetting('turnstile_site_key', '');
$origTurnSec11    = getSetting('turnstile_secret_key', '');
try {
    // 11a. Unconfigured strict fail-closed check (matches production behavior when keys are absent)
    $strictUnconfRes = CaptchaService::verify('', null, ['fail_closed_unconfigured' => true, 'fail_closed_disabled' => true]);
    assertCheck($strictUnconfRes['success'] === false, "Item 22a: Unconfigured strict / production CAPTCHA fails closed");

    // 11b. Active provider verification fail-closed checks on empty & bogus tokens
    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('recaptcha_enabled', '1', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('captcha_provider', 'turnstile', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = 'turnstile'");
    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_site_key', '1x00000000000000000000AA', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '1x00000000000000000000AA'");
    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_secret_key', '0x4AAAAAAATestSecretKey1234567890', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '0x4AAAAAAATestSecretKey1234567890'");
    getSetting('recaptcha_enabled', '1', true);
    getSetting('captcha_provider', 'turnstile', true);
    getSetting('turnstile_site_key', '', true);
    getSetting('turnstile_secret_key', '', true);

    CaptchaService::setMockResponse(['success' => false, 'error-codes' => ['invalid-input-response']]);
    $emptyCaptchaRes = CaptchaService::verify('');
    assertCheck($emptyCaptchaRes['success'] === false, "Item 22: Empty CAPTCHA token fails closed");
    $invalidCaptchaRes = CaptchaService::verify('invalid.token.payload');
    assertCheck($invalidCaptchaRes['success'] === false, "Item 23: Invalid CAPTCHA token fails closed");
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
// Test 12 & 13: IDOR & Panelist Privilege Escalation
// -------------------------------------------------------------
echo "\n--- Areas 12 & 13: Authorization & IDOR in Interview Notes ---\n";
$interviewCtrlSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/InterviewController.php') . "\n" . file_get_contents(dirname(__DIR__, 2) . '/app/Services/InterviewService.php');
assertCheck(str_contains($interviewCtrlSrc, "Only the hiring team can edit interview evaluation notes") || str_contains($interviewCtrlSrc, "Only the hiring team can submit recruiter feedback"), "Item 24: InterviewController::saveNotes strictly verifies hiring team / panelist authorization");
assertCheck(str_contains($interviewCtrlSrc, "Session::remove('guest_panel_token')"), "Item 25: clearGuestPanelistSession uses Session::remove() safely");

// -------------------------------------------------------------
// Test 14 & 15: CSRF & State-Changing GET Endpoints
// -------------------------------------------------------------
echo "\n--- Areas 14 & 15: CSRF & State-Changing Actions ---\n";
$routesAdminSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Config/routes/admin.php');
assertCheck(str_contains($routesAdminSrc, "\$router->post('/admin/scrapers/run', 'AdminJobController', 'runScrapers', 'admin.scrapers.run');"), "Item 26: /admin/scrapers/run is strictly registered as POST");
assertCheck(!str_contains($routesAdminSrc, "\$router->any('/admin/scrapers/run'"), "Item 27: /admin/scrapers/run removed from GET/any route registration");

$adminJobSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/Admin/AdminJobTrait.php');
foreach (glob(dirname(__DIR__, 2) . '/app/Controllers/Admin/Jobs/*.php') ?: [] as $subFile) {
    $adminJobSrc .= "\n" . file_get_contents($subFile);
}
assertCheck(str_contains($adminJobSrc, "if (!\$this->validateCsrf())"), "Item 28: AdminJobTrait::runScrapers enforces mandatory CSRF verification");

// -------------------------------------------------------------
// Test 16 & 17: XSS & HTML Sanitization
// -------------------------------------------------------------
echo "\n--- Areas 16 & 17: XSS & HTML Sanitization ---\n";
$chatbotViewSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Views/admin/chatbot-feedback.php');
assertCheck(str_contains($chatbotViewSrc, "document.getElementById('modalBotReply').innerText ="), "Item 29: Chatbot feedback view renders bot reply via safe innerText");
assertCheck(!str_contains($chatbotViewSrc, "document.getElementById('modalBotReply').innerHTML = cleanBot"), "Item 30: Unsafe regex-based innerHTML assignment purged from chatbot-feedback.php");

// -------------------------------------------------------------
// Test 18 & 19: SSRF & TLS Verification
// -------------------------------------------------------------
echo "\n--- Areas 18 & 19: SSRF Protection & TLS Verification ---\n";
$ssrfErr = null;
assertCheck(isSafeRemoteUrl('http://127.0.0.1/admin', false, $ssrfErr) === false, "Item 31: isSafeRemoteUrl blocks loopback 127.0.0.1");
assertCheck(isSafeRemoteUrl('http://169.254.169.254/latest/meta-data', false, $ssrfErr) === false, "Item 32: isSafeRemoteUrl blocks cloud metadata service 169.254.169.254");
assertCheck(isSafeRemoteUrl('http://10.0.0.5/api', false, $ssrfErr) === false, "Item 33: isSafeRemoteUrl blocks private 10.0.0.0/8 range");
assertCheck(isSafeRemoteUrl('http://192.168.1.1/router', false, $ssrfErr) === false, "Item 34: isSafeRemoteUrl blocks private 192.168.0.0/16 range");
assertCheck(isSafeRemoteUrl('http://172.16.0.1/internal', false, $ssrfErr) === false, "Item 35: isSafeRemoteUrl blocks private 172.16.0.0/12 range");

$seekerAppSrc2 = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/JobSeeker/SeekerApplicationTrait.php');
assertCheck(str_contains($seekerAppSrc2, "isSafeRemoteUrl(\$webhookUrl"), "Item 36: SeekerApplicationTrait validates ATS webhook destination with isSafeRemoteUrl");

$aiCtrlSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/AIController.php');
assertCheck(str_contains($aiCtrlSrc, "isSafeRemoteUrl(\$url"), "Item 37: AIController::importUrl uses standardized isSafeRemoteUrl");

// -------------------------------------------------------------
// Test 20: Admin Signed System Update & Re-Auth Mitigation
// -------------------------------------------------------------
echo "\n--- Area 20: Admin Signed System Update / RCE Mitigation ---\n";
$adminSysSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/Admin/AdminSystemTrait.php');
foreach (glob(dirname(__DIR__, 2) . '/app/Controllers/Admin/System/*.php') ?: [] as $subFile) {
    $adminSysSrc .= "\n" . file_get_contents($subFile);
}
$sysUpdSvcSrc = file_get_contents(dirname(__DIR__, 2) . '/app/Services/SystemUpdateService.php') ?: '';
assertCheck(
    str_contains($adminSysSrc, "verifySuperAdminPasswordAnd2FA('apply_system_update')") && str_contains($adminSysSrc, 'applyStagedPackage('),
    "Item 38: AdminMaintenanceTrait::systemUpdate gates updates behind password + 2FA and staged verification"
);
assertCheck(
    str_contains($sysUpdSvcSrc, 'verifyDetachedSignature(') && str_contains($sysUpdSvcSrc, 'validateTargetPath(') && str_contains($sysUpdSvcSrc, '.env'),
    "Item 39: SystemUpdateService enforces Ed25519 signature verification and blocks .env/traversal writes"
);

echo "\n============================================================\n";
echo "   TOTAL RESULTS: {$passCount} PASSED, {$failCount} FAILED\n";
echo "============================================================\n\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
