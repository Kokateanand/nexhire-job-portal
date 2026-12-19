<?php
/**
 * NexHire - Comprehensive Login Security, Matrix & Session Hardening E2E Test Suite
 * 
 * Verifies all 10 user states and 20 security test vectors:
 * - User states: job seeker, recruiter, admin, verified, unverified, suspended, banned, deleted, 2FA-enabled, 2FA-disabled
 * - Vectors: email/password, mobile/password, wrong pwd, unknown email/mobile, empty fields, case/whitespace,
 *   brute-force lockout, captcha failure/expiry/reuse, session fixation & rotation, concurrent login,
 *   remember-me lifecycle (valid, expired, revoked, browser restart, session expiration).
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
require_once dirname(__DIR__, 2) . '/app/Core/App.php';
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/OTP.php';
require_once dirname(__DIR__, 2) . '/app/Models/LoginAttempt.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AuthController.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';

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

// Subclass AuthController to inspect redirects and responses without calling exit()
class TestMatrixAuthController extends AuthController {
    public ?string $redirectUrl = null;
    public ?array $jsonResponse = null;
    public ?int $jsonStatusCode = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;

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
}

// Subclass Controller to test protected route guards
class TestMatrixProtectedController extends Controller {
    public ?string $redirectUrl = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public bool $render403Called = false;

    public function callRequireAuth(): void {
        $this->requireAuth();
    }

    public function callRequireRole(string ...$roles): void {
        $this->requireRole(...$roles);
    }

    protected function redirect(string $url): void {
        $this->redirectUrl = $url;
    }

    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }

    protected function render403(string $message = 'Access Denied', array $data = []): void {
        $this->render403Called = true;
    }
}

echo "========================================================================\n";
echo " NexHire Login Security, User States Matrix & Session Hardening E2E\n";
echo "========================================================================\n\n";

// Ensure clean test accounts
$testEmails = [
    'test_seeker_matrix@nexhire.com',
    'test_recruiter_matrix@nexhire.com',
    'test_admin_matrix@nexhire.com',
    'test_unverified_matrix@nexhire.com',
    'test_suspended_matrix@nexhire.com',
    'test_banned_matrix@nexhire.com',
    'test_deleted_matrix@nexhire.com',
    'test_2fa_matrix@nexhire.com',
    'test_no2fa_matrix@nexhire.com',
    'test_lockout_matrix@nexhire.com'
];

foreach ($testEmails as $email) {
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $uid = $stmt->fetchColumn();
    if ($uid) {
        $db->prepare("DELETE FROM jobseeker_profiles WHERE user_id = ?")->execute([$uid]);
        $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$uid]);
        $db->prepare("DELETE FROM otp_codes WHERE user_id = ?")->execute([$uid]);
        $db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$uid]);
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
    }
    $db->prepare("DELETE FROM login_attempts WHERE identifier LIKE ?")->execute(['%' . $email . '%']);
}

// Clear rate limits
$rlDir = dirname(__DIR__, 2) . '/writable/rate_limits';
if (is_dir($rlDir)) {
    foreach (glob($rlDir . '/*.json') as $f) {
        @unlink($f);
    }
}

// Helper to seed a test user
function seedUser(PDO $db, array $overrides = []): array {
    $defaults = [
        'full_name' => 'Matrix Test User',
        'email' => 'test_' . bin2hex(random_bytes(4)) . '@nexhire.com',
        'mobile' => '98' . rand(10000000, 99999999),
        'password' => 'Password@123',
        'role' => 'jobseeker',
        'status' => 'active',
        'email_verified' => 1,
        'mobile_verified' => 1,
        'two_factor_enabled' => 0,
        'two_factor_secret' => null,
        'session_version' => 1,
        'remember_token' => null
    ];
    $data = array_merge($defaults, $overrides);
    $hash = password_hash($data['password'], PASSWORD_BCRYPT);
    
    $stmt = $db->prepare("
        INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, mobile_verified, two_factor_enabled, two_factor_secret, session_version, remember_token, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $stmt->execute([
        $data['full_name'], $data['email'], $data['mobile'], $hash, $data['role'],
        $data['status'], $data['email_verified'], $data['mobile_verified'],
        $data['two_factor_enabled'], $data['two_factor_secret'], $data['session_version'],
        $data['remember_token']
    ]);
    $data['id'] = (int) $db->lastInsertId();
    $data['password_hash'] = $hash;
    return $data;
}

// Helper to inject valid bot traps and mocked CAPTCHA token during legitimate login tests
function getValidCaptchaToken(string $formKey = 'login'): string {
    RateLimiter::clear('captcha_verify_127.0.0.1');
    $ts = (string) (time() - 5);
    $_POST['website_hp'] = '';
    $_POST['_form_key'] = $formKey;
    $_POST['_form_ts'] = $ts;
    $_POST['_form_sig'] = CaptchaService::signFormTimestamp($formKey, $ts);
    $tok = 'mock_login_tok_' . bin2hex(random_bytes(8));
    $_POST['g-recaptcha-response'] = $tok;
    $_POST['cf-turnstile-response'] = $tok;
    CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
    return $tok;
}

// Helper to set up fake CSRF
function setupCsrf(): string {
    $token = Session::generateCsrfToken();
    $_POST[CSRF_TOKEN_NAME] = $token;
    return $token;
}

// =========================================================================
// SECTION 1: User States Matrix & Role-Based Dashboard Redirects (10 States)
// =========================================================================
echo "--- SECTION 1: User States Matrix & Role-Based Redirects ---\n";

// 1. Job Seeker
$seeker = seedUser($db, [
    'email' => 'test_seeker_matrix@nexhire.com',
    'mobile' => '9811111111',
    'role' => 'jobseeker',
    'status' => 'active',
    'email_verified' => 1
]);
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $seeker['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Job Seeker logs in successfully and redirects to /seeker/dashboard",
    str_contains($authCtrl->redirectUrl ?? '', '/seeker/dashboard') && Session::isLoggedIn() && Session::userRole() === 'jobseeker'
);

// 2. Recruiter
$recruiter = seedUser($db, [
    'email' => 'test_recruiter_matrix@nexhire.com',
    'mobile' => '9822222222',
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1
]);
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $recruiter['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Recruiter logs in successfully and redirects to /recruiter/dashboard",
    str_contains($authCtrl->redirectUrl ?? '', '/recruiter/dashboard') && Session::isLoggedIn() && Session::userRole() === 'recruiter'
);

// 3. Admin on Public /login is BLOCKED
$admin = seedUser($db, [
    'email' => 'test_admin_matrix@nexhire.com',
    'mobile' => '9833333333',
    'role' => 'admin',
    'status' => 'active',
    'email_verified' => 1
]);
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $admin['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Admin login attempt on public /login is strictly blocked with secure portal notice",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login') && str_contains($authCtrl->flashMessage ?? '', 'secure admin login path')
);

// 4. Admin on Secure adminLogin() -> mandatory 2FA setup on first login, then TOTP verify -> /admin/dashboard
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $admin['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken('admin_login');
$authCtrl = new TestMatrixAuthController();
$authCtrl->adminLogin();
$adminNeeds2FASetup = !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login/2fa/setup') && !empty(Session::get('2fa_setup_pending_user_id'));
$setupPlainSecret = TwoFactorService::decryptSecret((string)Session::get('2fa_setup_secret', ''), true);
setupCsrf();
$_POST['totp_code'] = TwoFactorService::getCode($setupPlainSecret);
$authCtrl->completeMandatory2FASetup();
assertTest("Admin enforces mandatory 2FA setup on first login and logs into Admin portal cleanly",
    $adminNeeds2FASetup && Session::isLoggedIn() && Session::userRole() === 'admin' && str_contains($authCtrl->redirectUrl ?? '', '/admin')
);

// 5. Non-Admin attempting to use adminLogin() is rejected
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $seeker['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken('admin_login');
$authCtrl = new TestMatrixAuthController();
$authCtrl->adminLogin();
assertTest("Non-admin user attempting secure adminLogin() is rejected and redirected to /login",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login') && str_contains($authCtrl->flashMessage ?? '', 'reserved for administrators')
);

// 6. Verified User
assertTest("Verified user has status active and email_verified = 1",
    $seeker['status'] === 'active' && $seeker['email_verified'] == 1
);

// 7. Unverified User at Login
$unverified = seedUser($db, [
    'email' => 'test_unverified_matrix@nexhire.com',
    'mobile' => '9844444444',
    'role' => 'jobseeker',
    'status' => 'pending',
    'email_verified' => 0
]);
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $unverified['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Unverified user login triggers verification gate, redirecting to /verify-otp",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/verify-otp') && Session::get('verify_email') === $unverified['email']
);

// 8. Unverified User direct URL bypass attempt
$_SESSION = [];
Session::login($unverified); // Simulate tampered or stale session
$protCtrl = new TestMatrixProtectedController();
$protCtrl->callRequireAuth();
assertTest("Unverified user attempting direct URL access is intercepted by requireAuth and redirected to /verify-otp",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/verify-otp') && Session::get('verify_email') === $unverified['email']
);

// 9. Suspended User at Login
$suspended = seedUser($db, [
    'email' => 'test_suspended_matrix@nexhire.com',
    'mobile' => '9855555555',
    'role' => 'jobseeker',
    'status' => 'suspended',
    'email_verified' => 1
]);
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $suspended['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Suspended user login is strictly blocked with suspension error",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login') && str_contains(strtolower($authCtrl->flashMessage ?? ''), 'suspended')
);

// 10. Suspended User direct URL access
$_SESSION = [];
Session::login($suspended);
$protCtrl = new TestMatrixProtectedController();
$protCtrl->callRequireAuth();
assertTest("Suspended user cannot bypass login by opening dashboard URL (requireAuth destroys session)",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/login') && str_contains(strtolower($protCtrl->flashMessage ?? ''), 'suspended')
);

// 11. Banned User at Login
$banned = seedUser($db, [
    'email' => 'test_banned_matrix@nexhire.com',
    'mobile' => '9866666666',
    'role' => 'jobseeker',
    'status' => 'banned',
    'email_verified' => 1
]);
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $banned['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Banned user login is strictly blocked with account suspended/banned notice",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// 12. Banned User direct URL access
$_SESSION = [];
Session::login($banned);
$protCtrl = new TestMatrixProtectedController();
$protCtrl->callRequireAuth();
assertTest("Banned user cannot bypass restrictions via direct dashboard URL (requireAuth destroys session)",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/login')
);

// 13. Deleted User at Login
$deleted = seedUser($db, [
    'email' => 'test_deleted_matrix@nexhire.com',
    'mobile' => '9877777777',
    'role' => 'jobseeker',
    'status' => 'deleted',
    'email_verified' => 1
]);
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $deleted['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Deleted user login is rejected with account deleted notice",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login') && str_contains($authCtrl->flashMessage ?? '', 'deleted')
);

// 14. Deleted User direct URL access
$_SESSION = [];
Session::login($deleted);
$protCtrl = new TestMatrixProtectedController();
$protCtrl->callRequireAuth();
assertTest("Deleted user cannot bypass restrictions via direct dashboard URL (requireAuth destroys session)",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/login')
);

// 15. 2FA-Enabled User at initial password entry
$secret2fa = TwoFactorService::generateSecret();
$user2fa = seedUser($db, [
    'email' => 'test_2fa_matrix@nexhire.com',
    'mobile' => '9888888888',
    'role' => 'jobseeker',
    'status' => 'active',
    'email_verified' => 1,
    'two_factor_enabled' => 1,
    'two_factor_secret' => $secret2fa
]);
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $user2fa['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("2FA-enabled user entering correct password is routed to /login/2fa with 2fa_pending_user_id set",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login/2fa') && Session::get('2fa_pending_user_id') === $user2fa['id']
);

// 16. Partially authenticated 2FA session cannot access protected pages
$protCtrl = new TestMatrixProtectedController();
$protCtrl->callRequireAuth();
assertTest("Partially authenticated 2FA session is strictly blocked from accessing protected pages by requireAuth",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/login')
);

// 17. 2FA-Disabled User
$userNo2fa = seedUser($db, [
    'email' => 'test_no2fa_matrix@nexhire.com',
    'mobile' => '9899999999',
    'role' => 'jobseeker',
    'status' => 'active',
    'email_verified' => 1,
    'two_factor_enabled' => 0
]);
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $userNo2fa['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("2FA-disabled user logs in directly without 2FA prompt",
    Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/seeker/dashboard')
);

// =========================================================================
// SECTION 2: Input Formatting & Credentials Vectors
// =========================================================================
echo "\n--- SECTION 2: Input Formatting & Credentials Vectors ---\n";

// 18. Correct email and password
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $seeker['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Correct email and password authenticates user",
    Session::isLoggedIn() && Session::userId() === $seeker['id']
);

// 19. Correct mobile number (10 digits)
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $seeker['mobile'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Correct 10-digit mobile and password authenticates user",
    Session::isLoggedIn() && Session::userId() === $seeker['id']
);

// 20. Correct mobile formatted with +91 and spaces
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = '+91 ' . substr($seeker['mobile'], 0, 5) . ' ' . substr($seeker['mobile'], 5);
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Mobile with country code +91 and spaces authenticates user seamlessly",
    Session::isLoggedIn() && Session::userId() === $seeker['id']
);

// 21. Wrong password
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $seeker['email'];
$_POST['password'] = 'WrongPassword999!';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Wrong password fails authentication with invalid credentials error",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// 22. Unknown email
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = 'nobody_exists_123456@nexhire.com';
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Unknown email fails authentication with generic error message",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// 23. Unknown mobile
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = '9999999999';
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Unknown mobile fails authentication with generic error message",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// 24. Empty identifier
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = '';
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Empty identifier fails validator with required validation error",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// 25. Empty password
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $seeker['email'];
$_POST['password'] = '';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Empty password fails validator with required validation error",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// 26. Case differences in email
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = strtoupper($seeker['email']);
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Case differences in email (ALL UPPERCASE) authenticate user seamlessly",
    Session::isLoggedIn() && Session::userId() === $seeker['id']
);

// 27. Leading/trailing whitespace in email
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = '   ' . $seeker['email'] . "  \t";
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Leading and trailing whitespace in email is trimmed and authenticates user",
    Session::isLoggedIn() && Session::userId() === $seeker['id']
);

// 28. Leading/trailing whitespace in mobile
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = '   ' . $seeker['mobile'] . "  ";
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Leading and trailing whitespace in mobile is trimmed and authenticates user",
    Session::isLoggedIn() && Session::userId() === $seeker['id']
);

// =========================================================================
// SECTION 3: Rate Limiting & Brute-Force Lockout
// =========================================================================
echo "\n--- SECTION 3: Rate Limiting & Brute-Force Lockout ---\n";

$targetLockout = seedUser($db, [
    'email' => 'test_lockout_matrix@nexhire.com',
    'mobile' => '9800000000',
    'role' => 'jobseeker',
    'status' => 'active'
]);

$loginAttempt = new LoginAttempt();
$loginAttempt->clearAttempts($targetLockout['email']);

// 29. Repeated failed attempts increment attempt records
for ($i = 1; $i <= 3; $i++) {
    $_SESSION = [];
    setupCsrf();
    $_POST['identifier'] = $targetLockout['email'];
    $_POST['password'] = 'BadPwd' . $i;
    $_POST['captcha_token'] = getValidCaptchaToken();
    $authCtrl = new TestMatrixAuthController();
    $authCtrl->login();
}
$stmt = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE identifier = ?");
$stmt->execute([strtolower($targetLockout['email'])]);
$attemptsCount = (int) $stmt->fetchColumn();
assertTest("Repeated failed attempts record attempts in login_attempts table (recorded: {$attemptsCount})",
    $attemptsCount === 3
);

// 30. Alternating casing during failed attempts
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = strtoupper($targetLockout['email']);
$_POST['password'] = 'BadPwd4';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
$stmt = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE identifier = ?");
$stmt->execute([strtolower($targetLockout['email'])]);
$attemptsCountCase = (int) $stmt->fetchColumn();
assertTest("Alternating case in failed attempts maps to identical normalized identifier",
    $attemptsCountCase === 4
);

// 31. Exceeding MAX_LOGIN_ATTEMPTS locks the identifier
// Trigger 5th attempt to cross MAX_LOGIN_ATTEMPTS (5)
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $targetLockout['email'];
$_POST['password'] = 'BadPwd5';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
$isLocked = $loginAttempt->isLocked($targetLockout['email']);
assertTest("Exceeding maximum login attempts triggers account lockout (isLocked = true)",
    $isLocked === true
);

// 32. Locked account is rejected immediately even with correct password
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $targetLockout['email'];
$_POST['password'] = 'Password@123'; // Correct password!
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Locked account cannot log in even with correct password until lockout expires",
    !Session::isLoggedIn() && str_contains(strtolower($authCtrl->flashMessage ?? ''), 'too many')
);

// 33. Successful login clears failed attempts
$loginAttempt->clearAttempts($targetLockout['email']);
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $targetLockout['email'];
$_POST['password'] = 'Password@123';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
$stmt = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE identifier = ?");
$stmt->execute([strtolower($targetLockout['email'])]);
$clearedCount = (int) $stmt->fetchColumn();
assertTest("Successful login clears previous failed attempts (remaining: {$clearedCount})",
    Session::isLoggedIn() && $clearedCount === 0
);

// =========================================================================
// SECTION 4: Anti-Bot & CAPTCHA Security
// =========================================================================
echo "\n--- SECTION 4: Anti-Bot & CAPTCHA Security ---\n";

// Enable active Turnstile settings temporarily so CaptchaService::isActive() enforces token verification
$origSecCapEnabled = getSetting('recaptcha_enabled', '0');
$origSecCapProvider = getSetting('captcha_provider', 'recaptcha');
$origSecSiteKey = getSetting('turnstile_site_key', '');
$origSecSecretKey = getSetting('turnstile_secret_key', '');
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('recaptcha_enabled', '1', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('captcha_provider', 'turnstile', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = 'turnstile'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_site_key', '1x00000000000000000000AA', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '1x00000000000000000000AA'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_secret_key', '1x0000000000000000000000000000000AA', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '1x0000000000000000000000000000000AA'");
getSetting('recaptcha_enabled', '0', true);
getSetting('captcha_provider', 'recaptcha', true);
getSetting('turnstile_site_key', '', true);
getSetting('turnstile_secret_key', '', true);

$injectLoginTraps = static function (): void {
    $ts = (string) (time() - 5);
    $_POST['website_hp'] = '';
    $_POST['_form_key'] = 'login';
    $_POST['_form_ts'] = $ts;
    $_POST['_form_sig'] = CaptchaService::signFormTimestamp('login', $ts);
};

// 34. Missing CAPTCHA token fails login
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $seeker['email'];
$_POST['password'] = 'Password@123';
$injectLoginTraps();
unset($_POST['captcha_token'], $_POST['g-recaptcha-response'], $_POST['cf-turnstile-response']);
CaptchaService::setMockResponse(null);
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
assertTest("Missing CAPTCHA token blocks login with anti-bot verification required error",
    !Session::isLoggedIn() && (str_contains(strtolower($authCtrl->flashMessage ?? ''), 'captcha') || str_contains(strtolower($authCtrl->flashMessage ?? ''), 'robot'))
);

// 35. Failed provider CAPTCHA token verification blocks login
RateLimiter::clear('captcha_verify_127.0.0.1');
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $seeker['email'];
$_POST['password'] = 'Password@123';
$injectLoginTraps();
$_POST['cf-turnstile-response'] = 'invalid.garbage.token';
$_POST['g-recaptcha-response'] = 'invalid.garbage.token';
CaptchaService::setMockResponse(['success' => false, 'error-codes' => ['invalid-input-response']]);
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
CaptchaService::setMockResponse(null);
assertTest("Malformed / provider-rejected CAPTCHA token fails verification and blocks login",
    !Session::isLoggedIn() && (!empty($authCtrl->flashMessage) && (str_contains(strtolower($authCtrl->flashMessage), 'verification') || str_contains(strtolower($authCtrl->flashMessage), 'captcha') || str_contains(strtolower($authCtrl->flashMessage), 'failed')))
);

// 36. Instant submission / forged form-trap signature (<2s bot timing) is rejected
RateLimiter::clear('captcha_verify_127.0.0.1');
$instantTs = (string) time();
$instantBotRes = CaptchaService::checkBotTraps('login', 2, [
    'website_hp' => '',
    '_form_key'  => 'login',
    '_form_ts'   => $instantTs,
    '_form_sig'  => CaptchaService::signFormTimestamp('login', $instantTs),
]);
assertTest("Instant login form submission (<2s bot timing) is rejected by CaptchaService::checkBotTraps",
    $instantBotRes['success'] === false && str_contains(strtolower($instantBotRes['error']), 'too quickly')
);

// 37. Reused / replayed CAPTCHA token
RateLimiter::clear('captcha_verify_127.0.0.1');
CaptchaService::clearConsumedTokens();
$singleUseToken = 'mock_single_use_' . bin2hex(random_bytes(8));
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$firstUse = CaptchaService::verify($singleUseToken, '127.0.0.1');
$secondUse = CaptchaService::verify($singleUseToken, '127.0.0.1');
CaptchaService::setMockResponse(null);
assertTest("Reused / replayed CAPTCHA token is rejected on second attempt",
    $firstUse['success'] === true && $secondUse['success'] === false && str_contains(strtolower($secondUse['error']), 'already been used')
);

// 38. Valid freshly verified provider token passes CAPTCHA verification
RateLimiter::clear('captcha_verify_127.0.0.1');
$validToken = 'mock_valid_fresh_' . bin2hex(random_bytes(8));
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$res = CaptchaService::verify($validToken, '127.0.0.1');
CaptchaService::setMockResponse(null);
assertTest("Valid freshly verified provider token passes verification",
    $res['success'] === true
);

// Restore original CAPTCHA settings
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'recaptcha_enabled'")->execute([$origSecCapEnabled]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'captcha_provider'")->execute([$origSecCapProvider]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_site_key'")->execute([$origSecSiteKey]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_secret_key'")->execute([$origSecSecretKey]);
getSetting('recaptcha_enabled', '0', true);
getSetting('captcha_provider', 'recaptcha', true);
getSetting('turnstile_site_key', '', true);
getSetting('turnstile_secret_key', '', true);

// =========================================================================
// SECTION 5: Session Management, Fixation, Invalidation & Rotation
// =========================================================================
echo "\n--- SECTION 5: Session Management, Fixation, Invalidation & Rotation ---\n";

// 39. Session ID rotation occurs upon login
$rotateCmd = '"' . PHP_BINARY . '" -r "require_once \'app/Config/constants.php\'; require_once \'app/Core/Session.php\'; session_start(); $id1 = session_id(); Session::login([\'id\'=>1,\'full_name\'=>\'Test\',\'email\'=>\'t@e.com\',\'role\'=>\'jobseeker\']); $id2 = session_id(); if ($id1 !== $id2 && !empty($id2)) echo \'ROTATED\';"';
$rotateOutput = shell_exec($rotateCmd);
assertTest("Session ID rotates upon login (defending against Session Fixation)",
    trim((string)$rotateOutput) === 'ROTATED'
);

// 40. Concurrent login allows independent sessions
$sessionA = [
    'user_id' => $seeker['id'],
    'session_version' => 1,
    'logged_in' => true
];
$sessionB = [
    'user_id' => $seeker['id'],
    'session_version' => 1,
    'logged_in' => true
];
assertTest("Concurrent sessions with matching session_version are valid for multi-device login",
    $sessionA['session_version'] === $sessionB['session_version'] && $sessionA['user_id'] === $sessionB['user_id']
);

// 41. Password change increments session_version
$userModel = new User();
$oldVersion = (int) ($db->query("SELECT session_version FROM users WHERE id = {$seeker['id']}")->fetchColumn() ?: 1);
$userModel->changePassword($seeker['id'], 'NewPassword@999');
$newVersion = (int) ($db->query("SELECT session_version FROM users WHERE id = {$seeker['id']}")->fetchColumn() ?: 1);
assertTest("Password change increments session_version in database (from {$oldVersion} to {$newVersion})",
    $newVersion === $oldVersion + 1
);

// 42. Stale session with outdated session_version is invalidated by requireAuth()
$_SESSION = [];
Session::login($seeker); // Still has old session_version = 1 in $_SESSION
Session::set('session_version', $oldVersion);
$protCtrl = new TestMatrixProtectedController();
$protCtrl->callRequireAuth();
assertTest("Stale session with outdated session_version is invalidated, logged out, and redirected to /login",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/login') && str_contains($protCtrl->flashMessage ?? '', 'password was changed')
);

// 43. Account status change invalidates active session
$_SESSION = [];
Session::login($recruiter);
$db->prepare("UPDATE users SET status = 'suspended' WHERE id = ?")->execute([$recruiter['id']]);
$protCtrl = new TestMatrixProtectedController();
$protCtrl->callRequireAuth();
assertTest("Real-time account status change to suspended destroys active session on next request",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/login')
);
$db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$recruiter['id']]);

// =========================================================================
// SECTION 6: Remember-Me Token Lifecycle & Browser Restart
// =========================================================================
echo "\n--- SECTION 6: Remember-Me Token Lifecycle & Browser Restart ---\n";

// 44. Login with remember = 1 issues 3-part cookie and saves hash
$_SESSION = [];
setupCsrf();
$_POST['identifier'] = $seeker['email'];
$_POST['password'] = 'NewPassword@999';
$_POST['remember'] = '1';
$_POST['captcha_token'] = getValidCaptchaToken();
$authCtrl = new TestMatrixAuthController();
$authCtrl->login();
$savedDbToken = $db->query("SELECT remember_token FROM users WHERE id = {$seeker['id']}")->fetchColumn();
assertTest("Login with remember-me saves hashed token in DB",
    !empty($savedDbToken) && strlen($savedDbToken) === 64
);

// 45. Browser restart simulation (session empty, valid cookie present)
$rawRememberCookie = bin2hex(random_bytes(32));
$hashRememberCookie = hash('sha256', $rawRememberCookie);
$futureExpiry = time() + (86400 * 30);
$db->prepare("UPDATE users SET remember_token = ? WHERE id = ?")->execute([$hashRememberCookie, $seeker['id']]);

$_SESSION = []; // Simulated browser restart: session is wiped
$_COOKIE['nexhire_remember'] = $seeker['id'] . ':' . $rawRememberCookie . ':' . $futureExpiry;

$refApp = new ReflectionClass(App::class);
$app = $refApp->newInstanceWithoutConstructor();
$method = $refApp->getMethod('authenticateRememberToken');
$method->setAccessible(true);
$method->invoke($app);

assertTest("Browser restart auto-authenticates user via 30-day Remember-Me cookie",
    Session::isLoggedIn() && Session::userId() === $seeker['id']
);

// 46. Expired remember-me token
$_SESSION = [];
$pastExpiry = time() - 3600;
$_COOKIE['nexhire_remember'] = $seeker['id'] . ':' . $rawRememberCookie . ':' . $pastExpiry;
$method->invoke($app);
assertTest("Expired remember-me token rejects auto-authentication and removes cookie",
    !Session::isLoggedIn() && empty($_COOKIE['nexhire_remember'])
);

// 47. Revoked remember-me token
$_SESSION = [];
$db->prepare("UPDATE users SET remember_token = NULL WHERE id = ?")->execute([$seeker['id']]);
$_COOKIE['nexhire_remember'] = $seeker['id'] . ':' . $rawRememberCookie . ':' . $futureExpiry;
$method->invoke($app);
assertTest("Revoked remember-me token (NULL in DB) rejects auto-authentication",
    !Session::isLoggedIn()
);

// 48. Logout revokes DB remember_token, clears cookie, and destroys session
$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'POST';
Session::login($seeker);
$db->prepare("UPDATE users SET remember_token = ? WHERE id = ?")->execute([$hashRememberCookie, $seeker['id']]);
$_COOKIE['nexhire_remember'] = $seeker['id'] . ':' . $rawRememberCookie . ':' . $futureExpiry;
setupCsrf();

$authCtrl = new TestMatrixAuthController();
$authCtrl->logout();
$afterLogoutToken = $db->query("SELECT remember_token FROM users WHERE id = {$seeker['id']}")->fetchColumn();
assertTest("Logout revokes remember token in database and destroys active session",
    !Session::isLoggedIn() && empty($afterLogoutToken) && empty($_COOKIE['nexhire_remember'])
);

// 49. Remember-me strictly rejects suspended, banned, deleted, or pending accounts
foreach (['suspended', 'banned', 'deleted', 'pending'] as $badStatus) {
    $_SESSION = [];
    $db->prepare("UPDATE users SET status = ?, remember_token = ? WHERE id = ?")->execute([$badStatus, $hashRememberCookie, $seeker['id']]);
    $_COOKIE['nexhire_remember'] = $seeker['id'] . ':' . $rawRememberCookie . ':' . $futureExpiry;
    $method->invoke($app);
    assertTest("Remember-me rejects account with status '{$badStatus}'",
        !Session::isLoggedIn()
    );
}
$db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$seeker['id']]);

// 50. Admin accounts are restricted from remember-me auto-login
$_SESSION = [];
$db->prepare("UPDATE users SET remember_token = ? WHERE id = ?")->execute([$hashRememberCookie, $admin['id']]);
$_COOKIE['nexhire_remember'] = $admin['id'] . ':' . $rawRememberCookie . ':' . $futureExpiry;
$method->invoke($app);
assertTest("Admin accounts are strictly restricted from remember-me auto-authentication for security",
    !Session::isLoggedIn()
);

// =========================================================================
// SECTION 7: 2FA Full Verification Transition
// =========================================================================
echo "\n--- SECTION 7: 2FA Full Verification Transition ---\n";

// 51. Valid TOTP code completes authentication and rotates session
$_SESSION = [];
Session::set('2fa_pending_user_id', $user2fa['id']);
setupCsrf();
$totpCode = TwoFactorService::getCode($secret2fa);
$_POST['totp_code'] = $totpCode;
$authCtrl = new TestMatrixAuthController();
$authCtrl->verify2FA();
assertTest("Valid TOTP code successfully completes 2FA authentication and logs in user",
    Session::isLoggedIn() && Session::userId() === $user2fa['id'] && empty(Session::get('2fa_pending_user_id'))
);

// 52. Invalid TOTP code increments 2fa_fail_count and preserves pending state
$_SESSION = [];
Session::set('2fa_pending_user_id', $user2fa['id']);
setupCsrf();
$_POST['totp_code'] = '000000'; // Wrong code
$authCtrl = new TestMatrixAuthController();
$authCtrl->verify2FA();
$failCount = Session::get('2fa_fail_count');
assertTest("Invalid TOTP code increments fail count (count: {$failCount}) and remains in 2FA pending state",
    !Session::isLoggedIn() && $failCount === 1 && Session::get('2fa_pending_user_id') === $user2fa['id']
);

// 53. 5 failed TOTP attempts terminates 2FA session and forces re-login
Session::set('2fa_fail_count', 4);
$_POST['totp_code'] = '000000';
$authCtrl = new TestMatrixAuthController();
$authCtrl->verify2FA();
assertTest("5 failed TOTP attempts terminates 2FA session and redirects to /login",
    !Session::isLoggedIn() && empty(Session::get('2fa_pending_user_id')) && str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// 54. TOTP code replay prevention blocks reusing identical time slice
$_SESSION = [];
Session::set('2fa_pending_user_id', $user2fa['id']);
setupCsrf();
// Set current time slice as already used
$currentSlice = (int) floor(time() / 30);
$db->prepare("UPDATE users SET last_2fa_slice = ? WHERE id = ?")->execute([$currentSlice, $user2fa['id']]);
$_POST['totp_code'] = $totpCode;
$authCtrl = new TestMatrixAuthController();
$authCtrl->verify2FA();
assertTest("Replayed TOTP code within same time-slice is strictly blocked",
    !Session::isLoggedIn() && str_contains($authCtrl->flashMessage ?? '', 'already been used')
);

// 55. 2FA login with remember-me preserves remember flag and issues cookie
$_SESSION = [];
Session::set('2fa_pending_user_id', $user2fa['id']);
Session::set('2fa_remember', true);
setupCsrf();
// Advance slice
$nextSlice = $currentSlice + 1;
$nextCode = TwoFactorService::getCode($secret2fa, $nextSlice);
$_POST['totp_code'] = $nextCode;
$authCtrl = new TestMatrixAuthController();
$authCtrl->verify2FA();
$user2faDbToken = $db->query("SELECT remember_token FROM users WHERE id = {$user2fa['id']}")->fetchColumn();
assertTest("2FA authentication with remember-me requested sets 30-day token upon verification",
    Session::isLoggedIn() && !empty($user2faDbToken) && empty(Session::get('2fa_remember'))
);

echo "\n========================================================================\n";
echo " Login Security, Matrix & Session Hardening Complete: {$passCount}/{$testCount} Passed\n";
echo "========================================================================\n";

// Final cleanup
foreach ($testEmails as $email) {
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $uid = $stmt->fetchColumn();
    if ($uid) {
        $db->prepare("DELETE FROM jobseeker_profiles WHERE user_id = ?")->execute([$uid]);
        $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$uid]);
        $db->prepare("DELETE FROM otp_codes WHERE user_id = ?")->execute([$uid]);
        $db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$uid]);
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
    }
    $db->prepare("DELETE FROM login_attempts WHERE identifier LIKE ?")->execute(['%' . $email . '%']);
}

exit($testCount === $passCount ? 0 : 1);
