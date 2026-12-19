<?php
/**
 * NexHire - Verification Test Script for Authentication Flows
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
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Profile.php';
require_once dirname(__DIR__, 2) . '/app/Models/OTP.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AuthController.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';

// Mock Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = [];
Lang::init();

// Subclass AuthController to bypass exit calls
class TestAuthController extends AuthController {
    public $redirectUrl = null;
    public $jsonResponse = null;
    public $jsonStatusCode = null;
    public $flashType = null;
    public $flashMessage = null;
    public $backCalled = false;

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

    protected function back(): void {
        $this->backCalled = true;
    }
}

echo "=== NexHire Authentication Flow Test Suite ===\n\n";

$db = getDB();
$testSeekerEmail = 'auth_test_seeker@nexhire.com';
$testRecruiterEmail = 'auth_test_recruiter@nexhire.com';
$testAdminEmail = 'auth_test_admin@nexhire.com';

// Cleanup function to restore database state
function cleanupTestData($db, $emails) {
    foreach ($emails as $email) {
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user) {
            $db->prepare("DELETE FROM jobseeker_profiles WHERE user_id = ?")->execute([$user['id']]);
            $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$user['id']]);
            $db->prepare("DELETE FROM otp_codes WHERE user_id = ?")->execute([$user['id']]);
            $db->prepare("DELETE FROM login_attempts WHERE identifier = ? OR identifier = ?")->execute([$email, $user['id']]);
            $db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$user['id']]);
            $db->prepare("DELETE FROM users WHERE id = ?")->execute([$user['id']]);
        }
    }
    
    // Clear rate limits file cache for the testing session
    $rlDir = dirname(__DIR__, 2) . '/writable/rate_limits';
    if (is_dir($rlDir)) {
        $files = glob($rlDir . '/*.json');
        foreach ($files as $file) {
            @unlink($file);
        }
    }
}

// Ensure clean start
cleanupTestData($db, [$testSeekerEmail, $testRecruiterEmail, $testAdminEmail]);

try {
    $auth = new TestAuthController();

    // ── TEST 1: CSRF Protection ──
    echo "1. Testing CSRF Validation...\n";
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = [
        'full_name' => 'Test Seeker',
        'email' => $testSeekerEmail,
        'mobile' => '9900112233',
        'password' => 'Pass123!',
        'confirm_password' => 'Pass123!',
        'role' => 'jobseeker'
    ];
    
    // Call register without token (should redirect back)
    $auth->register();
    if ($auth->flashType !== 'error' || !str_contains(strtolower($auth->flashMessage), 'token')) {
        throw new Exception("Bypassed CSRF checks on register.");
    }
    echo "   ✅ Pass: CSRF token block works.\n";

    // Set correct CSRF Token
    $csrfToken = Session::generateCsrfToken();
    $_POST[CSRF_TOKEN_NAME] = $csrfToken;

    // ── TEST 2: Validation Failures ──
    echo "\n2. Testing Form Field Validations...\n";
    
    // Test password mismatch
    $_POST['confirm_password'] = 'Mismatch123!';
    $auth->flashType = null;
    $auth->register();
    if ($auth->flashType !== 'error') {
        throw new Exception("Bypassed mismatched passwords check.");
    }
    echo "   ✅ Pass: Password matching validator works.\n";

    // Restore matching password
    $_POST['confirm_password'] = 'Pass123!';

    // ── TEST 3: Successful Registration ──
    echo "\n3. Testing Successful Job Seeker Registration...\n";
    $auth->flashType = null;
    $auth->redirectUrl = null;
    
    // Clear rate limits
    $storageDir = dirname(__DIR__) . '/writable/rate_limits';
    if (is_dir($storageDir)) {
        array_map('unlink', glob("$storageDir/*.json"));
    }

    $auth->register();
    if ($auth->flashType !== 'success' || !str_contains($auth->redirectUrl, 'verify-otp')) {
        throw new Exception("Failed registration execution: " . $auth->flashMessage);
    }

    // Verify user insertion in database
    $stmt = $db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$testSeekerEmail]);
    $seeker = $stmt->fetch();
    if (!$seeker || $seeker['status'] !== 'pending') {
        throw new Exception("User was not created in pending status.");
    }
    
    // Verify jobseeker profile stub was created
    $profStmt = $db->prepare("SELECT * FROM jobseeker_profiles WHERE user_id = ? LIMIT 1");
    $profStmt->execute([$seeker['id']]);
    if (!$profStmt->fetch()) {
        throw new Exception("Jobseeker profile stub was not created.");
    }
    echo "   ✅ Pass: Seeker registered in pending state and profile stub generated.\n";

    // ── TEST 4: OTP Verification ──
    echo "\n4. Testing OTP Activation...\n";
    
    // Verify invalid OTP failure
    $_POST['otp'] = '111111'; // wrong OTP
    $auth->flashType = null;
    $auth->verifyOtp();
    if ($auth->flashType !== 'error') {
        throw new Exception("Invalid OTP was accepted.");
    }

    // Get correct OTP from session/DB
    $devOtp = Session::get('dev_otp');
    if (!$devOtp) {
        $otpStmt = $db->prepare("SELECT code FROM otps WHERE user_id = ? AND type = 'registration' LIMIT 1");
        $otpStmt->execute([$seeker['id']]);
        $devOtp = $otpStmt->fetch()['code'] ?? null;
    }
    if (!$devOtp) {
        throw new Exception("Registration OTP code not found.");
    }

    $_POST['otp'] = $devOtp;
    $auth->flashType = null;
    $auth->redirectUrl = null;
    $auth->verifyOtp();

    if ($auth->flashType !== 'success' || !str_contains($auth->redirectUrl, 'dashboard')) {
        throw new Exception("Valid OTP verification failed: " . $auth->flashMessage);
    }

    // Check status updated to active
    $stmt->execute([$testSeekerEmail]);
    $seeker = $stmt->fetch();
    if ($seeker['status'] !== 'active') {
        throw new Exception("User status was not activated after OTP verification.");
    }
    echo "   ✅ Pass: OTP validation activated account and set logged_in session.\n";

    // ── TEST 5: Duplicate registration checks ──
    echo "\n5. Testing Unique Constraints (Duplicate Email/Mobile Checks)...\n";
    
    // Try to register seeker with same email
    $_POST = [
        'full_name' => 'Duplicate Seeker',
        'email' => $testSeekerEmail,
        'mobile' => '9900112244',
        'password' => 'Pass123!',
        'confirm_password' => 'Pass123!',
        'role' => 'jobseeker',
        CSRF_TOKEN_NAME => $csrfToken
    ];
    // Reset rate limiter for this request
    if (is_dir($storageDir)) {
        array_map('unlink', glob("$storageDir/*.json"));
    }
    
    $auth->flashType = null;
    $auth->register();
    if ($auth->flashType !== 'error' || !str_contains($auth->flashMessage, 'email')) {
        throw new Exception("Bypassed unique email check.");
    }

    // Try to register seeker with same mobile
    $_POST['email'] = 'new_email@nexhire.com';
    $_POST['mobile'] = $seeker['mobile'];
    if (is_dir($storageDir)) {
        array_map('unlink', glob("$storageDir/*.json"));
    }

    $auth->flashType = null;
    $auth->register();
    if ($auth->flashType !== 'error' || !str_contains($auth->flashMessage, 'mobile')) {
        throw new Exception("Bypassed unique mobile check.");
    }
    echo "   ✅ Pass: Email and mobile duplicate constraints rejected correctly.\n";

    // ── TEST 6: Public portal login blocks Admin role ──
    echo "\n6. Testing Public Login Portal restrictions...\n";
    
    // Seed test Admin user
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified) VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute(['Test Admin', $testAdminEmail, '7770001111', password_hash('AdminPass123!', PASSWORD_BCRYPT), ROLE_ADMIN, 'active', 1]);
    $adminId = $db->lastInsertId();

    // Reset rate limiter and mock login inputs
    if (is_dir($storageDir)) {
        array_map('unlink', glob("$storageDir/*.json"));
    }
    
    Session::set('captcha_passed', true);
    $_POST = [
        'identifier' => $testAdminEmail,
        'password' => 'AdminPass123!',
        CSRF_TOKEN_NAME => $csrfToken
    ];
    $auth->flashType = null;
    $auth->redirectUrl = null;
    
    // Try public login endpoint
    $auth->login();
    if ($auth->flashType !== 'error' || !str_contains($auth->flashMessage, 'Admin accounts must log in via the secure admin login path')) {
        throw new Exception("Bypassed admin block on public login page.");
    }
    echo "   ✅ Pass: Admins are blocked from public login interface.\n";

    // ── TEST 7: Secure Admin Portal Login ──
    echo "\n7. Testing Secure Admin Portal Auth...\n";
    
    $auth->flashType = null;
    $auth->redirectUrl = null;
    
    // Use secure admin login action -> must require mandatory 2FA setup on first login
    $auth->adminLogin();
    if (!str_contains($auth->redirectUrl ?? '', '/login/2fa/setup') || Session::isLoggedIn()) {
        throw new Exception("Mandatory admin 2FA setup did not trigger on first admin login: " . ($auth->redirectUrl ?? 'none'));
    }
    $setupSecretEnc = (string) Session::get('2fa_setup_secret', '');
    $setupSecret = TwoFactorService::decryptSecret($setupSecretEnc, true);
    $_POST = [
        'totp_code' => TwoFactorService::getCode($setupSecret),
        CSRF_TOKEN_NAME => Session::generateCsrfToken(),
    ];
    $auth->flashType = null;
    $auth->redirectUrl = null;
    $auth->completeMandatory2FASetup();
    if ($auth->flashType !== 'success' || !Session::isLoggedIn() || !str_contains($auth->redirectUrl ?? '', '/admin/profile')) {
        throw new Exception("Mandatory admin 2FA setup completion failed: " . ($auth->flashMessage ?? ''));
    }
    echo "   ✅ Pass: Admin completed mandatory 2FA setup and logged in cleanly.\n";

    // Clean up
    cleanupTestData($db, [$testSeekerEmail, $testRecruiterEmail, $testAdminEmail]);
    echo "\n🎉 ALL AUTHENTICATION FLOW TESTS PASSED SUCCESSFULLY! 🎉\n";

} catch (Exception $e) {
    echo "❌ TEST RUN FAILED: " . $e->getMessage() . "\n";
    cleanupTestData($db, [$testSeekerEmail, $testRecruiterEmail, $testAdminEmail]);
    exit(1);
}
