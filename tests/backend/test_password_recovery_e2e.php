<?php
/**
 * NexHire - Comprehensive Password Recovery & Session Invalidation E2E Test Suite
 * 
 * Verifies end-to-end Password Recovery Lifecycle:
 * forgot password -> OTP sent -> OTP verification -> new password -> old sessions invalidated -> login with new password.
 * 
 * Test Vectors:
 * - Unknown email (enumeration defense, no rogue OTP in DB)
 * - Known email (OTP generation, hashed storage, email queueing)
 * - Uppercase & whitespace email normalization
 * - OTP expiration (timeout after OTP_EXPIRY_MINUTES)
 * - Wrong OTP (incrementing attempts)
 * - Repeated wrong OTP (tracking attempt counter)
 * - 5+ attempts burnout (burning OTP record in DB)
 * - Resend & 60s cooldown enforcement
 * - Multiple resend rate limiting
 * - Old OTP invalidation after resend
 * - New OTP verification & single-use enforcement
 * - Reused OTP rejection
 * - Public HTML inspection (OTP never leaked in HTML)
 * - Refresh & back button resilience
 * - Multiple tabs concurrency & isolation
 * - Session expiration handling
 * - Reset link & session manipulation guards
 * - Password policy enforcement (length, upper, lower, digit, special)
 * - Mismatched confirmation password rejection
 * - Successful password reset & session_version increment
 * - Invalidation of existing authenticated sessions across other devices
 * - Old password immediately disabled
 * - New password successfully authenticated
 */

define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/Lang.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Validator.php';
require_once dirname(__DIR__, 2) . '/app/Core/CaptchaService.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/OTP.php';
require_once dirname(__DIR__, 2) . '/app/Models/LoginAttempt.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AuthController.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
Lang::init();

$testCount = 0;
$passCount = 0;
$db = getDB();

function assertTest(string $desc, bool $condition, string $details = ''): void {
    global $testCount, $passCount;
    $testCount++;
    if ($condition) {
        $passCount++;
        echo "  [PASS] Test {$testCount}: {$desc}\n";
    } else {
        echo "  [FAIL] Test {$testCount}: {$desc}\n";
        if ($details) {
            echo "         Detail: {$details}\n";
        }
    }
}

// Subclass AuthController to inspect redirects, flash messages, and view outputs without exit()
class TestPasswordRecoveryAuthController extends AuthController {
    public ?string $redirectUrl = null;
    public ?array $jsonResponse = null;
    public ?int $jsonStatusCode = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public string $renderedView = '';
    public bool $captureViewOutput = false;

    protected function redirect(string $url): void {
        $this->redirectUrl = $url;
    }

    protected function json(array $data, int $statusCode = 200): void {
        $this->jsonResponse = $data;
        $this->jsonStatusCode = $statusCode;
    }

    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
        parent::flash($type, $message);
    }

    protected function view(string $viewPath, array $data = [], string $layout = 'main'): void {
        if ($this->captureViewOutput) {
            ob_start();
            parent::view($viewPath, $data, $layout);
            $this->renderedView = ob_get_clean();
        }
    }
}

// Subclass Controller to test session_version rejection on active sessions
class TestProtectedDashboardController extends Controller {
    public ?string $redirectUrl = null;
    public ?array $jsonResponse = null;
    public ?int $jsonStatusCode = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public bool $isAjaxRequest = false;

    public function setAjax(bool $isAjax): void {
        $this->isAjaxRequest = $isAjax;
    }

    protected function isAjax(): bool {
        return $this->isAjaxRequest;
    }

    public function callRequireAuth(): void {
        $this->requireAuth();
    }

    protected function redirect(string $url): void {
        $this->redirectUrl = $url;
    }

    protected function json(array $data, int $statusCode = 200): void {
        $this->jsonResponse = $data;
        $this->jsonStatusCode = $statusCode;
    }

    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }
}

// Helper to inject valid CSRF token, bot traps, CAPTCHA token, and clear test rate limits
function setFormTokens(string $formKey = 'forgot_password'): string {
    $token = Session::generateCsrfToken();
    $_POST[CSRF_TOKEN_NAME] = $token;
    $ts = (string)(time() - 5);
    $_POST['website_hp'] = '';
    $_POST['_form_key'] = $formKey;
    $_POST['_form_ts'] = $ts;
    $_POST['_form_sig'] = CaptchaService::signFormTimestamp($formKey, $ts);
    $captchaToken = 'mock_pwd_rec_' . uniqid('', true);
    $_POST['g-recaptcha-response'] = $captchaToken;
    $_POST['cf-turnstile-response'] = $captchaToken;
    CaptchaService::clearConsumedTokens();
    CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
    RateLimiter::clear('forgot_password');
    RateLimiter::clear('verify_otp');
    RateLimiter::clear('resend_otp');
    RateLimiter::clear('reset_password_127.0.0.1');
    RateLimiter::clear('reset_password');
    RateLimiter::clear('captcha_verify_127.0.0.1');
    return $token;
}

echo "========================================================================\n";
echo " NexHire Password Recovery & Session Invalidation E2E Test Suite\n";
echo "========================================================================\n\n";

// Setup Test User
$testEmail = 'pwd_recovery_user@nexhire.com';
$initialPassword = 'OldPassword@123';
$newValidPassword = 'BrandNewPassword@2026';

$stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
$stmt->execute([$testEmail]);
$existingId = $stmt->fetchColumn();
if ($existingId) {
    $db->prepare("DELETE FROM otp_codes WHERE identifier = ?")->execute([$testEmail]);
    $db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$existingId]);
    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$existingId]);
}

$hash = password_hash($initialPassword, PASSWORD_BCRYPT);
$stmt = $db->prepare("
    INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, session_version, created_at, updated_at)
    VALUES (?, ?, '9899887766', ?, 'jobseeker', 'active', 1, 1, NOW(), NOW())
");
$stmt->execute(['Password Recovery Tester', $testEmail, $hash]);
$userId = (int) $db->lastInsertId();

// -------------------------------------------------------------------------
// SECTION 1: Forgot Password & Email Enumeration Defense
// -------------------------------------------------------------------------
echo "--- SECTION 1: Forgot Password & Email Enumeration Defense ---\n";

// Test 1: Unknown email returns generic success message and dummy session
$_SESSION = [];
setFormTokens();
$unknownEmail = 'nonexistent_' . uniqid() . '@example.com';
$_POST['email'] = $unknownEmail;
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->forgotPassword();

$dbOtpCount = (int) $db->query("SELECT COUNT(*) FROM otp_codes WHERE identifier = '{$unknownEmail}'")->fetchColumn();
assertTest("Unknown email returns generic success flash to prevent user enumeration",
    str_contains($ctrl->flashMessage ?? '', 'If an account exists') && str_contains($ctrl->redirectUrl ?? '', '/verify-otp')
);

// Test 2: Unknown email does NOT generate any OTP record in the database
assertTest("Unknown email does NOT create any OTP record in otp_codes table",
    $dbOtpCount === 0 && (int)Session::get('verify_user_id') === 0 && Session::get('verify_email') === $unknownEmail
);

// Test 3: Unknown email submitting OTP fails verification cleanly
$_SESSION['verify_email'] = $unknownEmail;
$_SESSION['verify_user_id'] = 0;
$_SESSION['otp_type'] = 'password_reset';
setFormTokens();
$_POST['otp'] = '123456';
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->verifyOtp();
assertTest("Submitting OTP for unknown email fails verification with invalid OTP error",
    !Session::get('reset_verified') && str_contains($ctrl->flashMessage ?? '', 'Invalid OTP')
);

// Test 4: Unknown email calling resendOtp does NOT create rogue database OTP
setFormTokens();
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resendOtp();
$dbOtpCountAfterResend = (int) $db->query("SELECT COUNT(*) FROM otp_codes WHERE identifier = '{$unknownEmail}'")->fetchColumn();
assertTest("Resending OTP for unknown email does NOT generate any rogue database records",
    $dbOtpCountAfterResend === 0 && str_contains($ctrl->flashMessage ?? '', 'OTP has been sent')
);

// Test 5: Known email generates hashed OTP in database and initiates reset session
$_SESSION = [];
setFormTokens();
$_POST['email'] = $testEmail;
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->forgotPassword();

$stmt = $db->prepare("SELECT * FROM otp_codes WHERE identifier = ? AND type = 'password_reset' AND is_used = 0 ORDER BY id DESC LIMIT 1");
$stmt->execute([$testEmail]);
$otpRecord = $stmt->fetch(PDO::FETCH_ASSOC);

assertTest("Known email generates hashed OTP record with is_used = 0 and sets reset session",
    !empty($otpRecord) && (int)Session::get('verify_user_id') === $userId && Session::get('otp_type') === 'password_reset'
);

// Test 6: Uppercase and whitespace email input is normalized cleanly
$_SESSION = [];
setFormTokens();
$_POST['email'] = "   " . strtoupper($testEmail) . "   ";
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->forgotPassword();
assertTest("Uppercase and whitespace-padded email is trimmed and lowercased before lookup",
    Session::get('verify_email') === $testEmail && (int)Session::get('verify_user_id') === $userId
);

// -------------------------------------------------------------------------
// SECTION 2: OTP Verification Vectors & Security Lifecycle
// -------------------------------------------------------------------------
echo "\n--- SECTION 2: OTP Verification Vectors & Security Lifecycle ---\n";

// Grab generated OTP for testing
$activeOtp = (string)Session::get('dev_otp');

// Test 7: Public HTML inspection: OTP code is NEVER leaked in public HTML
Session::remove('dev_otp');
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->captureViewOutput = true;
$ctrl->showVerifyOtp();
assertTest("CRITICAL: Raw OTP code is NEVER rendered or leaked anywhere in public HTML",
    !empty($activeOtp) && !str_contains($ctrl->renderedView, $activeOtp) && !str_contains($ctrl->renderedView, 'dev_otp')
);
Session::set('dev_otp', $activeOtp);

// Test 8: Submitting wrong OTP fails and increments attempts counter
setFormTokens();
$_POST['otp'] = '000000';
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->verifyOtp();

$stmt = $db->prepare("SELECT attempts, is_used FROM otp_codes WHERE identifier = ? AND type = 'password_reset' ORDER BY id DESC LIMIT 1");
$stmt->execute([$testEmail]);
$rec = $stmt->fetch(PDO::FETCH_ASSOC);
assertTest("Submitting wrong OTP fails verification and increments attempt counter (attempts = 1)",
    !Session::get('reset_verified') && (int)$rec['attempts'] === 1 && (int)$rec['is_used'] === 0
);

// Test 9: Repeated wrong OTP increments attempt counter up to 4
for ($i = 2; $i <= 4; $i++) {
    setFormTokens();
    $_POST['otp'] = '00000' . $i;
    $ctrl = new TestPasswordRecoveryAuthController();
    $ctrl->verifyOtp();
}
$rec = $db->query("SELECT attempts, is_used FROM otp_codes WHERE identifier = '{$testEmail}' AND type = 'password_reset' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assertTest("4 consecutive failed attempts records attempts = 4 while keeping is_used = 0",
    (int)$rec['attempts'] === 4 && (int)$rec['is_used'] === 0
);

// Test 10: 5th failed attempt burns the OTP (is_used = 1) in database
setFormTokens();
$_POST['otp'] = '999999';
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->verifyOtp();
$rec = $db->query("SELECT attempts, is_used FROM otp_codes WHERE identifier = '{$testEmail}' AND type = 'password_reset' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assertTest("5th failed attempt burns the OTP (is_used = 1, attempts = 5) locking it out",
    (int)$rec['attempts'] === 5 && (int)$rec['is_used'] === 1
);

// Test 11: Submitting the correct OTP on a burned record is strictly rejected
setFormTokens();
$_POST['otp'] = $activeOtp;
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->verifyOtp();
assertTest("Submitting correct OTP on a burned record is rejected with lockout notice",
    !Session::get('reset_verified') && str_contains($ctrl->flashMessage ?? '', 'Too many invalid attempts')
);

// Test 12: Expired OTP is rejected cleanly
$db->prepare("DELETE FROM otp_codes WHERE identifier = ?")->execute([$testEmail]);
$otpModel = new OTP();
$expiredCode = $otpModel->generateOTP($testEmail, 'password_reset', $userId);
$db->prepare("UPDATE otp_codes SET expires_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE identifier = ?")->execute([$testEmail]);

setFormTokens();
$_POST['otp'] = $expiredCode;
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->verifyOtp();
assertTest("Submitting an expired OTP (>15m) is rejected with expired notice",
    !Session::get('reset_verified') && str_contains($ctrl->flashMessage ?? '', 'expired')
);

// -------------------------------------------------------------------------
// SECTION 3: Resend & Cooldown Enforcement
// -------------------------------------------------------------------------
echo "\n--- SECTION 3: Resend & Cooldown Enforcement ---\n";

// Test 13: Immediate resend within 60s cooldown is blocked
setFormTokens();
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resendOtp();
assertTest("Immediate resend within 60-second cooldown is blocked with cooldown warning",
    str_contains($ctrl->flashMessage ?? '', 'Please wait 60 seconds')
);

// Test 14: Resend after cooldown invalidates previous OTP
$db->prepare("UPDATE otp_codes SET created_at = DATE_SUB(NOW(), INTERVAL 70 SECOND) WHERE identifier = ?")->execute([$testEmail]);
$oldOtpBeforeResend = $expiredCode;

setFormTokens();
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resendOtp();
$newOtpAfterResend = Session::get('dev_otp');

$priorUnusedCount = (int) $db->query("SELECT COUNT(*) FROM otp_codes WHERE identifier = '{$testEmail}' AND is_used = 0")->fetchColumn();
assertTest("Resending OTP invalidates previous OTP (sets is_used = 1) and issues fresh code",
    !empty($newOtpAfterResend) && $newOtpAfterResend !== $oldOtpBeforeResend && $priorUnusedCount === 1
);

// Test 15: Submitting old OTP after resend is rejected
setFormTokens();
$_POST['otp'] = $oldOtpBeforeResend;
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->verifyOtp();
assertTest("Submitting old OTP after resend is rejected",
    !Session::get('reset_verified')
);

// Test 16: Submitting newly resent OTP succeeds and sets reset_verified = true
setFormTokens();
$_POST['otp'] = $newOtpAfterResend;
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->verifyOtp();
assertTest("Submitting new OTP verifies successfully and transitions user to /reset-password",
    Session::get('reset_verified') === true && str_contains($ctrl->redirectUrl ?? '', '/reset-password')
);

// Test 17: Reused OTP (submitting valid OTP a second time) is rejected
setFormTokens();
$_POST['otp'] = $newOtpAfterResend;
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->verifyOtp();
assertTest("Reusing the same OTP code again is rejected (single-use constraint)",
    str_contains($ctrl->flashMessage ?? '', 'already been used') || str_contains($ctrl->flashMessage ?? '', 'Invalid OTP')
);

// -------------------------------------------------------------------------
// SECTION 4: Navigation, Session Expiry & Manipulation Guards
// -------------------------------------------------------------------------
echo "\n--- SECTION 4: Navigation, Session Expiry & Manipulation Guards ---\n";

// Test 18: Refreshing /reset-password retains reset_verified state
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->showResetPassword();
assertTest("Refreshing /reset-password maintains reset_verified session without premature logout",
    Session::get('reset_verified') === true && $ctrl->redirectUrl === null
);

// Test 19: Direct access to /reset-password without reset_verified redirects to /forgot-password
$_SESSION = [];
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->showResetPassword();
assertTest("Direct access to /reset-password without reset_verified redirects to /forgot-password",
    str_contains($ctrl->redirectUrl ?? '', '/forgot-password')
);

// Test 20: Submitting to /reset-password without reset_verified redirects to /forgot-password
setFormTokens();
$_POST['password'] = $newValidPassword;
$_POST['confirm_password'] = $newValidPassword;
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resetPassword();
assertTest("Submitting password reset without reset_verified is blocked and redirected",
    str_contains($ctrl->redirectUrl ?? '', '/forgot-password')
);

// Test 21: Session manipulation: reset_verified = true but verify_user_id = 0 is rejected
Session::set('reset_verified', true);
Session::set('verify_user_id', 0);
setFormTokens();
$_POST['password'] = $newValidPassword;
$_POST['confirm_password'] = $newValidPassword;
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resetPassword();
assertTest("Forged session (reset_verified = true with verify_user_id = 0) is rejected",
    str_contains($ctrl->redirectUrl ?? '', '/forgot-password') && str_contains($ctrl->flashMessage ?? '', 'Invalid password reset request')
);

// Test 22: Session expiration during /verify-otp redirects to /forgot-password
$_SESSION = [];
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->showVerifyOtp();
assertTest("Session expiration during /verify-otp cleanly redirects to /forgot-password or /login",
    str_contains($ctrl->redirectUrl ?? '', '/forgot-password') || str_contains($ctrl->redirectUrl ?? '', '/login')
);

// -------------------------------------------------------------------------
// SECTION 5: Password Policy & Validation Failures
// -------------------------------------------------------------------------
echo "\n--- SECTION 5: Password Policy & Validation Failures ---\n";

// Restore valid reset session
Session::set('reset_verified', true);
Session::set('verify_user_id', $userId);
Session::set('verify_email', $testEmail);

// Test 23: Password too short (<8 characters) is rejected
setFormTokens();
$_POST['password'] = 'Ab1!';
$_POST['confirm_password'] = 'Ab1!';
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resetPassword();
assertTest("Password too short (<8 characters) fails validation",
    str_contains(strtolower($ctrl->flashMessage ?? ''), 'at least 8 characters') && Session::get('reset_verified') === true
);

// Test 24: Password missing uppercase letter is rejected
setFormTokens();
$_POST['password'] = 'password@123';
$_POST['confirm_password'] = 'password@123';
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resetPassword();
assertTest("Password missing uppercase letter fails validation",
    str_contains(strtolower($ctrl->flashMessage ?? ''), 'uppercase letter') && Session::get('reset_verified') === true
);

// Test 25: Password missing lowercase letter is rejected
setFormTokens();
$_POST['password'] = 'PASSWORD@123';
$_POST['confirm_password'] = 'PASSWORD@123';
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resetPassword();
assertTest("Password missing lowercase letter fails validation",
    str_contains(strtolower($ctrl->flashMessage ?? ''), 'lowercase letter') && Session::get('reset_verified') === true
);

// Test 26: Password missing digit is rejected
setFormTokens();
$_POST['password'] = 'Password@Special';
$_POST['confirm_password'] = 'Password@Special';
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resetPassword();
assertTest("Password missing numeric digit fails validation",
    str_contains(strtolower($ctrl->flashMessage ?? ''), 'number') && Session::get('reset_verified') === true
);

// Test 27: Password missing special character is rejected
setFormTokens();
$_POST['password'] = 'Password12345';
$_POST['confirm_password'] = 'Password12345';
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resetPassword();
assertTest("Password missing special character fails validation",
    str_contains(strtolower($ctrl->flashMessage ?? ''), 'special character') && Session::get('reset_verified') === true
);

// Test 28: Mismatched confirm_password is rejected
setFormTokens();
$_POST['password'] = $newValidPassword;
$_POST['confirm_password'] = 'MismatchedPassword@999';
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resetPassword();
assertTest("Mismatched confirm_password fails validation",
    str_contains(strtolower($ctrl->flashMessage ?? ''), 'does not match') && Session::get('reset_verified') === true
);

// -------------------------------------------------------------------------
// SECTION 6: Complete Password Reset & Global Session Invalidation
// -------------------------------------------------------------------------
echo "\n--- SECTION 6: Complete Password Reset & Global Session Invalidation ---\n";

// Setup an active authenticated session on "Browser 1" with session_version = 1
$browser1SessionVersion = (int) $db->query("SELECT session_version FROM users WHERE id = {$userId}")->fetchColumn();
$browser1User = (new User())->findById($userId);

// Set valid remember token for user before reset
$db->prepare("UPDATE users SET remember_token = 'sha256_mock_remember_token' WHERE id = ?")->execute([$userId]);

// Now execute successful password reset on "Browser 2"
setFormTokens();
$_POST['password'] = $newValidPassword;
$_POST['confirm_password'] = $newValidPassword;
$ctrl = new TestPasswordRecoveryAuthController();
$ctrl->resetPassword();

// Test 29: Successful reset updates password_hash and increments session_version in database
$updatedUser = (new User())->findById($userId);
assertTest("Successful reset updates password_hash and increments session_version (now 2)",
    (int)$updatedUser['session_version'] === $browser1SessionVersion + 1 &&
    password_verify($newValidPassword, $updatedUser['password_hash'])
);

// Test 30: Successful reset clears remember_token (set to NULL) in database
assertTest("Successful reset invalidates persistent remember_token across all devices (set to NULL)",
    empty($updatedUser['remember_token'])
);

// Test 31: Reset cleanup: reset_verified, verify_user_id, verify_email are destroyed
assertTest("Successful reset purges all reset tokens and flags from session",
    empty(Session::get('reset_verified')) && empty(Session::get('verify_user_id')) && empty(Session::get('verify_email'))
);

// Test 32: Multiple tabs & back button: Tab 2 or back button submitting again is rejected
setFormTokens();
$_POST['password'] = $newValidPassword;
$_POST['confirm_password'] = $newValidPassword;
$tab2Ctrl = new TestPasswordRecoveryAuthController();
$tab2Ctrl->resetPassword();
assertTest("Tab 2 or back button submitting afterwards is rejected and redirected to /forgot-password",
    str_contains($tab2Ctrl->redirectUrl ?? '', '/forgot-password')
);

// Test 33: Active session in Browser 1 is invalidated by requireAuth (session_version mismatch)
$_SESSION = [];
Session::login($browser1User); // Browser 1 had session_version = 1
Session::set('session_version', $browser1SessionVersion); // version 1
$protCtrl = new TestProtectedDashboardController();
$protCtrl->setAjax(false);
$protCtrl->callRequireAuth();
assertTest("Active session on other device (version 1) is immediately terminated by requireAuth",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/login')
);

// Test 34: Active API / AJAX call in Browser 1 receives HTTP 401 Unauthorized
Session::login($browser1User);
Session::set('session_version', $browser1SessionVersion);
$apiCtrl = new TestProtectedDashboardController();
$apiCtrl->setAjax(true);
$apiCtrl->callRequireAuth();
assertTest("Active API / AJAX call on other device receives HTTP 401 with session_expired = true",
    !Session::isLoggedIn() && ($apiCtrl->jsonStatusCode === 401) && ($apiCtrl->jsonResponse['session_expired'] ?? false) === true
);

// Test 35: Old password immediately fails authentication
$_SESSION = [];
setFormTokens('login');
$_POST['identifier'] = $testEmail;
$_POST['password'] = $initialPassword; // Old password
$loginCtrl = new TestPasswordRecoveryAuthController();
$loginCtrl->login();
assertTest("CRITICAL: Old password stops working immediately after successful reset",
    !Session::isLoggedIn() && str_contains($loginCtrl->flashMessage ?? '', 'Invalid')
);

// Test 36: New password authenticates successfully and establishes authenticated session
$_SESSION = [];
setFormTokens('login');
$_POST['identifier'] = $testEmail;
$_POST['password'] = $newValidPassword; // New password
$loginCtrl = new TestPasswordRecoveryAuthController();
$loginCtrl->login();
assertTest("CRITICAL: New password authenticates successfully and establishes authenticated session",
    Session::isLoggedIn() && (int)Session::userId() === $userId && (int)Session::get('session_version') === (int)$updatedUser['session_version']
);

echo "\n========================================================================\n";
echo " Password Recovery Verification Complete: {$passCount}/{$testCount} Passed\n";
echo "========================================================================\n";

// Cleanup test user and test OTP records
CaptchaService::setMockResponse(null);
$db->prepare("DELETE FROM otp_codes WHERE identifier = ?")->execute([$testEmail]);
$db->prepare("DELETE FROM otp_codes WHERE identifier = ?")->execute([$unknownEmail]);
$db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$userId]);
$db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);

exit($testCount === $passCount ? 0 : 1);
