<?php
/**
 * NexHire - Comprehensive TOTP 2FA End-to-End Test Suite
 * 
 * Verifies RFC 6238 TOTP Two-Factor Authentication:
 * - Correct code verification
 * - Wrong code handling
 * - Expired code (>60s old, slice T-2 or older)
 * - Previous time-window code (<= last_2fa_slice)
 * - Replayed code (re-submitting identical code within same window)
 * - Repeated code submissions
 * - 5+ failures terminating 2FA pending session
 * - Persistent IP/account brute-force rate-limiting
 * - Session expiration during 2FA
 * - Refresh behavior on /login/2fa
 * - Back button navigation clearing pending 2FA state
 * - Multiple tabs concurrent submission and isolation
 * - Logout during pending 2FA
 * - Direct dashboard URL and protected API access while 2FA is pending
 * - Non-authenticated invariant during 2FA pending state
 * - Session ID rotation on successful 2FA
 * - Strict monotonic time-slice anti-replay enforcement
 * - Enable/Disable 2FA settings lifecycle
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
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Profile.php';
require_once dirname(__DIR__, 2) . '/app/Models/LoginAttempt.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AuthController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/RecruiterController.php';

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

// Subclass AuthController for testing responses and redirects without exit()
class Test2FAAuthController extends AuthController {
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

    protected function view(string $viewPath, array $data = [], string $layout = 'main'): void {
        // Suppress HTML template rendering in unit tests
    }

    protected function render419(string $message = ''): void {
        throw new \RuntimeException('Unexpected 419 CSRF rejection in Test2FAAuthController: ' . $message);
    }
}

// Subclass Controller to test protected route and API guards
class Test2FAProtectedController extends Controller {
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

    public function callRequireRole(string ...$roles): void {
        $this->requireRole(...$roles);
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

    protected function render419(string $message = ''): void {
        throw new \RuntimeException('Unexpected 419 CSRF rejection in Test2FAProtectedController: ' . $message);
    }
}

// Subclass RecruiterController to test enable/disable 2FA actions
class Test2FARecruiterController extends RecruiterController {
    public ?string $redirectUrl = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;

    protected function redirect(string $url): void {
        $this->redirectUrl = $url;
    }

    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }

    protected function render419(string $message = ''): void {
        throw new \RuntimeException('Unexpected 419 CSRF rejection in Test2FARecruiterController: ' . $message);
    }
}

echo "========================================================================\n";
echo " NexHire RFC 6238 TOTP Two-Factor Authentication (2FA) E2E Test Suite\n";
echo "========================================================================\n\n";

// Ensure clean test user
$testEmail = 'totp_test_user@nexhire.com';
$stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
$stmt->execute([$testEmail]);
$uid = $stmt->fetchColumn();
if ($uid) {
    $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$uid]);
    $db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$uid]);
    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
}

$secret = TwoFactorService::generateSecret(16);
$hash = password_hash('Password@123', PASSWORD_BCRYPT);
$stmt = $db->prepare("
    INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, two_factor_enabled, two_factor_secret, session_version, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'recruiter', 'active', 1, 1, ?, 1, NOW(), NOW())
");
$stmt->execute(['2FA Test Recruiter', $testEmail, '9812345678', $hash, $secret]);
$userId = (int) $db->lastInsertId();

// Helper to generate and inject CSRF token into session and POST
function setupCsrf(): string {
    $token = Session::generateCsrfToken();
    $_POST[CSRF_TOKEN_NAME] = $token;
    return $token;
}

// Helper to reset test session with 2fa_pending_user_id
function initPendingSession(int $userId): void {
    $_SESSION = [];
    Session::set('2fa_pending_user_id', $userId);
    setupCsrf();
    RateLimiter::clear('2fa_attempts_user_' . $userId);
    RateLimiter::clear('2fa_attempts_ip_127.0.0.1');
}

// -------------------------------------------------------------------------
// SECTION 1: Pending 2FA Authentication Status & Protected Access Guards
// -------------------------------------------------------------------------
echo "--- SECTION 1: Pending 2FA Status & Protected Access Guards ---\n";

initPendingSession($userId);

// Test 1: User is NOT considered fully authenticated while 2FA is pending
assertTest("User is NOT considered fully authenticated while in pending 2FA state (isLoggedIn = false)",
    Session::isLoggedIn() === false && Session::userId() === null && Session::userRole() === null
);

// Test 2: Direct web dashboard access while 2FA is pending is rejected
$protCtrl = new Test2FAProtectedController();
$protCtrl->setAjax(false);
$protCtrl->callRequireAuth();
assertTest("Direct web dashboard access while 2FA is pending is intercepted by requireAuth and redirected to /login",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/login')
);

// Test 3: Protected API / AJAX access while 2FA is pending returns 401 Unauthorized
$protCtrl = new Test2FAProtectedController();
$protCtrl->setAjax(true);
$protCtrl->callRequireAuth();
assertTest("Protected API / AJAX access while 2FA is pending returns HTTP 401 Unauthorized",
    $protCtrl->jsonStatusCode === 401 && ($protCtrl->jsonResponse['success'] ?? true) === false
);

// Test 4: Protected role-based action access while 2FA is pending is rejected
$protCtrl = new Test2FAProtectedController();
$protCtrl->setAjax(false);
$protCtrl->callRequireRole(ROLE_RECRUITER);
assertTest("Protected role-based action while 2FA is pending is rejected without granting access",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/login')
);

// -------------------------------------------------------------------------
// SECTION 2: Code Verification Vectors & Time Windows
// -------------------------------------------------------------------------
echo "\n--- SECTION 2: Code Verification Vectors & Time Windows ---\n";

// Test 5: Wrong code fails verification and increments fail count
initPendingSession($userId);
$_POST['totp_code'] = '000000'; // Wrong code
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
$failCount = Session::get('2fa_fail_count');
assertTest("Wrong 6-digit code fails verification and increments fail count (count = {$failCount})",
    !Session::isLoggedIn() && $failCount === 1 && str_contains($authCtrl->redirectUrl ?? '', '/login/2fa')
);

// Test 6: Non-numeric / malformed code fails verification
initPendingSession($userId);
$_POST['totp_code'] = 'ABCXYZ';
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
assertTest("Non-numeric / malformed TOTP code fails verification cleanly",
    !Session::isLoggedIn() && Session::get('2fa_fail_count') === 1
);

// Test 7: Expired code (>60s old / 2 time slices ago) is rejected
initPendingSession($userId);
$currentSlice = (int) floor(time() / 30);
$expiredSlice = $currentSlice - 2; // 2 windows ago (60s old)
$expiredCode = TwoFactorService::getCode($secret, $expiredSlice);
$_POST['totp_code'] = $expiredCode;
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
assertTest("Expired code (>60s old from slice T-2) is rejected as invalid",
    !Session::isLoggedIn() && str_contains(strtolower($authCtrl->flashMessage ?? ''), 'invalid')
);

// Test 8: Future code beyond discrepancy window (>60s ahead / slice T+2) is rejected
initPendingSession($userId);
$futureSlice = $currentSlice + 2;
$futureCode = TwoFactorService::getCode($secret, $futureSlice);
$_POST['totp_code'] = $futureCode;
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
assertTest("Future code beyond discrepancy window (slice T+2) is rejected as invalid",
    !Session::isLoggedIn() && str_contains(strtolower($authCtrl->flashMessage ?? ''), 'invalid')
);

// Test 9: Valid code at current time slice authenticates successfully
initPendingSession($userId);
$validCode = TwoFactorService::getCode($secret, $currentSlice);
$_POST['totp_code'] = $validCode;
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
$lastSliceInDb = (int) $db->query("SELECT last_2fa_slice FROM users WHERE id = {$userId}")->fetchColumn();
assertTest("Correct 6-digit code at current time slice authenticates user and updates last_2fa_slice in DB",
    Session::isLoggedIn() && Session::userId() === $userId && empty(Session::get('2fa_pending_user_id')) && $lastSliceInDb === $currentSlice
);

// -------------------------------------------------------------------------
// SECTION 3: Anti-Replay & Time-Window Monotonic Progression
// -------------------------------------------------------------------------
echo "\n--- SECTION 3: Anti-Replay & Time-Window Progression ---\n";

// Test 10: Replaying the exact same code within the same 30s window is strictly blocked
initPendingSession($userId);
$_POST['totp_code'] = $validCode; // Exact same code verified in Test 9
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
assertTest("Replaying exact same code within same 30s window is blocked by anti-replay logic",
    !Session::isLoggedIn() && str_contains($authCtrl->flashMessage ?? '', 'already been used')
);

// Test 11: Repeated submission of replayed code continues to be blocked
$_POST['totp_code'] = $validCode;
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
assertTest("Repeated submission of used code continues to be rejected",
    !Session::isLoggedIn() && str_contains($authCtrl->flashMessage ?? '', 'already been used')
);

// Test 12: Code from previous time-window (slice <= last_2fa_slice) is strictly blocked
initPendingSession($userId);
$previousCode = TwoFactorService::getCode($secret, $currentSlice - 1);
$_POST['totp_code'] = $previousCode;
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
assertTest("Code from previous time window (slice <= last_2fa_slice) is rejected by anti-replay",
    !Session::isLoggedIn()
);

// Test 13: Advancing to next time slice (strictly newer than last_2fa_slice) succeeds
initPendingSession($userId);
$nextSlice = $currentSlice + 1;
$nextCode = TwoFactorService::getCode($secret, $nextSlice);
$_POST['totp_code'] = $nextCode;
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
$updatedSliceInDb = (int) $db->query("SELECT last_2fa_slice FROM users WHERE id = {$userId}")->fetchColumn();
assertTest("Advancing to next time slice (slice > last_2fa_slice) successfully authenticates",
    Session::isLoggedIn() && Session::userId() === $userId && $updatedSliceInDb === $nextSlice
);

// -------------------------------------------------------------------------
// SECTION 4: Brute-Force Defense & 5+ Failures Lockout
// -------------------------------------------------------------------------
echo "\n--- SECTION 4: Brute-Force Defense & 5+ Failures Lockout ---\n";

// Test 14: 5 consecutive failed attempts terminates the pending 2FA session
initPendingSession($userId);
for ($i = 1; $i <= 4; $i++) {
    $_POST['totp_code'] = '11111' . $i;
    $authCtrl = new Test2FAAuthController();
    $authCtrl->verify2FA();
}
assertTest("4 failed attempts shows remaining attempts without terminating session",
    !Session::isLoggedIn() && Session::get('2fa_pending_user_id') === $userId && Session::get('2fa_fail_count') === 4
);

// Test 15: 5th failed attempt terminates the session and redirects to /login
$_POST['totp_code'] = '999999';
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
assertTest("5th failed attempt terminates 2FA session and forces user back to /login",
    !Session::isLoggedIn() && empty(Session::get('2fa_pending_user_id')) && str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// Test 16: Account-level persistent rate limiting blocks brute-force scripts across multiple sessions
initPendingSession($userId);
// Simulate 5 attempts recorded on the rate limiter key
$userRateKey = '2fa_attempts_user_' . $userId;
for ($i = 1; $i <= 5; $i++) {
    RateLimiter::check($userRateKey, 5, 900);
}
$_POST['totp_code'] = TwoFactorService::getCode($secret, $nextSlice + 1);
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
assertTest("Exceeding account-level rate limit (5 attempts / 15m) terminates session with lockout notice",
    !Session::isLoggedIn() && empty(Session::get('2fa_pending_user_id')) && str_contains(strtolower($authCtrl->flashMessage ?? ''), 'too many invalid 2fa attempts')
);

// -------------------------------------------------------------------------
// SECTION 5: Session Lifecycle, Navigation, Refresh, Back & Multi-Tabs
// -------------------------------------------------------------------------
echo "\n--- SECTION 5: Session Lifecycle, Navigation & Multi-Tabs ---\n";

// Test 17: Refreshing /login/2fa while pending preserves the pending state
initPendingSession($userId);
$authCtrl = new Test2FAAuthController();
$authCtrl->show2FA();
assertTest("Refreshing /login/2fa preserves pending session without error",
    Session::get('2fa_pending_user_id') === $userId && $authCtrl->redirectUrl === null
);

// Test 18: Session expiration during 2FA (2fa_pending_user_id missing) redirects to /login on show2FA
$_SESSION = []; // Session expired
$authCtrl = new Test2FAAuthController();
$authCtrl->show2FA();
assertTest("Visiting /login/2fa after session expiry redirects to /login",
    str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// Test 19: Session expiration during verify2FA submission redirects to /login
$_SESSION = [];
setupCsrf();
$_POST['totp_code'] = '123456';
$authCtrl = new Test2FAAuthController();
$authCtrl->verify2FA();
assertTest("Submitting 2FA code after session expiry redirects to /login without authenticating",
    !Session::isLoggedIn() && str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// Test 20: Back button navigation to /login clears pending 2FA state
initPendingSession($userId);
$authCtrl = new Test2FAAuthController();
$authCtrl->showLogin();
assertTest("Navigating back to main /login clears 2fa_pending_user_id, preventing stale bypass",
    empty(Session::get('2fa_pending_user_id')) && empty(Session::get('2fa_fail_count'))
);

// Test 21: Logout during pending 2FA state clears pending session
initPendingSession($userId);
$_SERVER['REQUEST_METHOD'] = 'GET';
$authCtrl = new Test2FAAuthController();
$authCtrl->logout();
assertTest("Visiting /logout during pending 2FA destroys pending session and redirects to /login",
    empty(Session::get('2fa_pending_user_id')) && str_contains($authCtrl->redirectUrl ?? '', '/login')
);

// Test 22: Multiple tabs concurrency: Tab 1 succeeds -> Tab 2 cannot reuse session
initPendingSession($userId);
$currRealSlice = (int) floor(time() / 30);
$db->prepare("UPDATE users SET last_2fa_slice = ? WHERE id = ?")->execute([$currRealSlice - 1, $userId]);
$tab1Code = TwoFactorService::getCode($secret, $currRealSlice);

// Tab 1 submits valid code
setupCsrf();
$_POST['totp_code'] = $tab1Code;
$tab1Ctrl = new Test2FAAuthController();
$tab1Ctrl->verify2FA();
assertTest("Tab 1 completes 2FA, establishes session, and clears 2fa_pending_user_id",
    Session::isLoggedIn() && Session::userId() === $userId && empty(Session::get('2fa_pending_user_id'))
);

// Tab 2 tries to submit afterwards (valid CSRF from refreshed page, but 2fa_pending_user_id is gone)
setupCsrf();
$_POST['totp_code'] = $tab1Code;
$tab2Ctrl = new Test2FAAuthController();
$tab2Ctrl->verify2FA();
assertTest("Tab 2 submitting afterwards is rejected and redirected to /login (2fa_pending_user_id gone)",
    str_contains($tab2Ctrl->redirectUrl ?? '', '/login')
);

// Test 23: Session ID rotation upon 2FA authentication
$rotateCmd = '"' . PHP_BINARY . '" -r "require_once \'app/Config/constants.php\'; require_once \'app/Core/Session.php\'; session_start(); $id1 = session_id(); Session::login([\'id\'=>1,\'full_name\'=>\'2FA User\',\'email\'=>\'u@2fa.com\',\'role\'=>\'recruiter\']); $id2 = session_id(); if ($id1 !== $id2 && !empty($id2)) echo \'ROTATED\';"';
$rotateOutput = shell_exec($rotateCmd);
assertTest("Session ID rotates upon successful 2FA authentication (defending against Session Fixation)",
    trim((string)$rotateOutput) === 'ROTATED'
);

// -------------------------------------------------------------------------
// SECTION 6: 2FA Enable & Disable Settings Lifecycle
// -------------------------------------------------------------------------
echo "\n--- SECTION 6: 2FA Enable & Disable Settings Lifecycle ---\n";

// Setup user with 2FA currently disabled
$newSecret = TwoFactorService::generateSecret(16);
$db->prepare("UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL WHERE id = ?")->execute([$userId]);

// Log in as recruiter to test settings
$_SESSION = [];
Session::login([
    'id' => $userId,
    'full_name' => '2FA Test Recruiter',
    'email' => $testEmail,
    'role' => 'recruiter',
    'status' => 'active'
]);

// Test 24: Enabling 2FA with invalid code is rejected
setupCsrf();
$_POST['secret'] = $newSecret;
$_POST['code'] = '000000'; // Invalid code
$recCtrl = new Test2FARecruiterController();
$recCtrl->enable2FA();
$is2faInDb = (int) $db->query("SELECT two_factor_enabled FROM users WHERE id = {$userId}")->fetchColumn();
assertTest("Enabling 2FA with invalid code is rejected and 2FA remains disabled in DB",
    $is2faInDb === 0 && str_contains($recCtrl->flashMessage ?? '', 'Invalid verification code')
);

// Test 25: Enabling 2FA with valid code successfully activates 2FA
setupCsrf();
$_POST['secret'] = $newSecret;
$currentSliceNew = (int) floor(time() / 30);
$_POST['code'] = TwoFactorService::getCode($newSecret, $currentSliceNew);
$recCtrl = new Test2FARecruiterController();
$recCtrl->enable2FA();
$userAfterEnable = $db->query("SELECT two_factor_enabled, two_factor_secret FROM users WHERE id = {$userId}")->fetch(PDO::FETCH_ASSOC);
$decryptedStored = TwoFactorService::decryptSecret($userAfterEnable['two_factor_secret'], true);
assertTest("Enabling 2FA with valid code activates 2FA and saves AES-256-GCM encrypted secret in database",
    (int)$userAfterEnable['two_factor_enabled'] === 1
    && str_starts_with((string)$userAfterEnable['two_factor_secret'], 'enc2:')
    && $userAfterEnable['two_factor_secret'] !== $newSecret
    && $decryptedStored === $newSecret
);

// Tampered ciphertext must fail-closed on both strict decryption and TOTP verification
$rawCipher = base64_decode(substr((string)$userAfterEnable['two_factor_secret'], 5), true);
$rawCipher[strlen($rawCipher) - 1] = chr(ord($rawCipher[strlen($rawCipher) - 1]) ^ 0xFF);
$tamperedCipher = 'enc2:' . base64_encode($rawCipher);
$tamperRejected = false;
try {
    TwoFactorService::decryptSecret($tamperedCipher, true);
} catch (RuntimeException $e) {
    $tamperRejected = true;
}
assertTest("Tampered 2FA ciphertext fails GCM authentication and code verification",
    $tamperRejected && !TwoFactorService::verifyCode($tamperedCipher, TwoFactorService::getCode($newSecret, $currentSliceNew))
);

// Test 26: Disabling 2FA with wrong password is rejected
setupCsrf();
$_POST['password'] = 'WrongPassword999';
$recCtrl = new Test2FARecruiterController();
$recCtrl->disable2FA();
$userAfterFailedDisable = $db->query("SELECT two_factor_enabled FROM users WHERE id = {$userId}")->fetchColumn();
assertTest("Disabling 2FA with incorrect password is rejected and 2FA remains active",
    (int)$userAfterFailedDisable === 1 && str_contains($recCtrl->flashMessage ?? '', 'Incorrect password')
);

// Test 27: Disabling 2FA with correct password successfully deactivates 2FA
setupCsrf();
$_POST['password'] = 'Password@123';
$recCtrl = new Test2FARecruiterController();
$recCtrl->disable2FA();
$userAfterSuccessDisable = $db->query("SELECT two_factor_enabled, two_factor_secret FROM users WHERE id = {$userId}")->fetch(PDO::FETCH_ASSOC);
assertTest("Disabling 2FA with correct password deactivates 2FA and wipes secret from DB",
    (int)$userAfterSuccessDisable['two_factor_enabled'] === 0 && empty($userAfterSuccessDisable['two_factor_secret'])
);

echo "\n========================================================================\n";
echo " TOTP 2FA Verification Complete: {$passCount}/{$testCount} Passed\n";
echo "========================================================================\n";

// Cleanup
$db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$userId]);
$db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$userId]);
$db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
RateLimiter::clear('2fa_attempts_user_' . $userId);
RateLimiter::clear('2fa_attempts_ip_127.0.0.1');

exit($testCount === $passCount ? 0 : 1);
