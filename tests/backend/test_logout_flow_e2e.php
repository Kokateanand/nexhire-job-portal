<?php
/**
 * NexHire - Comprehensive Logout Lifecycle & Session Invalidation E2E Test Suite
 * 
 * Verifies complete logout flow and security invariants:
 * - Normal logout via POST with CSRF
 * - Double logout handling (already unauthenticated)
 * - Logout from multiple tabs (session terminated in another tab)
 * - Logout followed by browser back (dashboard URL navigation)
 * - Logout followed by protected API / AJAX request
 * - Remember-me token revocation in database and cookie expiration
 * - Subsequent remember-me auto-login refusal after logout
 * - Expired session logout
 * - State-changing CSRF protection (GET confirmation gate, POST CSRF enforcement)
 * - AJAX / API logout returning JSON
 * - Pending 2FA session cleanup on logout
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
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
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

// Subclass AuthController to inspect responses without terminating process
class TestLogoutAuthController extends AuthController {
    public ?string $redirectUrl = null;
    public ?array $jsonResponse = null;
    public ?int $jsonStatusCode = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public string $renderedView = '';
    public bool $isAjaxRequest = false;
    public bool $rendered403 = false;
    public bool $rendered419 = false;

    public function setAjax(bool $isAjax): void {
        $this->isAjaxRequest = $isAjax;
    }

    protected function isAjax(): bool {
        return $this->isAjaxRequest;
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
        parent::flash($type, $message);
    }

    protected function view(string $viewPath, array $data = [], string $layout = 'main'): void {
        $this->renderedView = $viewPath;
    }

    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->rendered403 = true;
    }

    protected function render419(string $message = 'Your session or security token expired. Please go back and try again.'): void {
        $this->rendered419 = true;
    }
}

// Subclass Controller to test protected route and API guards
class TestLogoutProtectedController extends Controller {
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

// Helper to inject valid CSRF token
function setValidCsrf(): string {
    $token = Session::generateCsrfToken();
    $_POST[CSRF_TOKEN_NAME] = $token;
    return $token;
}

echo "========================================================================\n";
echo " NexHire Complete Logout Verification & Session Invalidation E2E Suite\n";
echo "========================================================================\n\n";

// Setup Test User
$testEmail = 'logout_tester@nexhire.com';
$stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
$stmt->execute([$testEmail]);
$existingId = $stmt->fetchColumn();
if ($existingId) {
    $db->prepare("DELETE FROM payments WHERE user_id = ?")->execute([$existingId]);
    $db->prepare("DELETE FROM user_subscriptions WHERE user_id = ?")->execute([$existingId]);
    $db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$existingId]);
    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$existingId]);
}

$hash = password_hash('Password@123', PASSWORD_BCRYPT);
$stmt = $db->prepare("
    INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, session_version, created_at, updated_at)
    VALUES (?, ?, '9877001122', ?, 'recruiter', 'active', 1, 1, NOW(), NOW())
");
$stmt->execute(['Logout Tester', $testEmail, $hash]);
$userId = (int) $db->lastInsertId();

$testUserData = [
    'id' => $userId,
    'full_name' => 'Logout Tester',
    'email' => $testEmail,
    'role' => 'recruiter',
    'status' => 'active',
    'session_version' => 1
];

// -------------------------------------------------------------------------
// SECTION 1: Normal Logout via POST with CSRF
// -------------------------------------------------------------------------
echo "--- SECTION 1: Normal Logout via POST with CSRF ---\n";

// Log in user
$_SESSION = [];
Session::login($testUserData);
setValidCsrf();
$_SERVER['REQUEST_METHOD'] = 'POST';

$ctrl = new TestLogoutAuthController();
$ctrl->logout();

// Test 1: Session is completely destroyed
assertTest("POST /logout destroys active session (isLoggedIn = false, userId = null)",
    Session::isLoggedIn() === false && Session::userId() === null && Session::userRole() === null
);

// Test 2: Redirects to /login with success flash message
assertTest("POST /logout redirects to /login with logout_success flash message",
    str_contains($ctrl->redirectUrl ?? '', '/login') && str_contains($ctrl->flashMessage ?? '', 'logged out')
);

// -------------------------------------------------------------------------
// SECTION 2: Double Logout & Multi-Tab Isolation
// -------------------------------------------------------------------------
echo "\n--- SECTION 2: Double Logout & Multi-Tab Isolation ---\n";

// Test 3: Submitting POST /logout when already logged out succeeds gracefully
$_SERVER['REQUEST_METHOD'] = 'POST';
$ctrl = new TestLogoutAuthController();
$ctrl->logout();
assertTest("Double logout (POST /logout when unauthenticated) succeeds without crashing",
    !Session::isLoggedIn() && str_contains($ctrl->redirectUrl ?? '', '/login')
);

// Test 4: Multi-tab logout concurrency: Tab 1 logs out -> Tab 2 submitting stale token is handled gracefully
$_SESSION = [];
Session::login($testUserData);
$tab1Token = setValidCsrf();

// Tab 1 logs out
$_SERVER['REQUEST_METHOD'] = 'POST';
$tab1Ctrl = new TestLogoutAuthController();
$tab1Ctrl->logout();

// Tab 2 submits with stale token from before Tab 1's logout
$_POST[CSRF_TOKEN_NAME] = 'stale_token_from_tab2';
$_SERVER['REQUEST_METHOD'] = 'POST';
$tab2Ctrl = new TestLogoutAuthController();
$tab2Ctrl->logout();
assertTest("Tab 2 submitting logout after Tab 1 already logged out redirects to /login without 403 error",
    !Session::isLoggedIn() && str_contains($tab2Ctrl->redirectUrl ?? '', '/login') && !$tab2Ctrl->rendered403
);

// -------------------------------------------------------------------------
// SECTION 3: Post-Logout Protected Page & API Inaccessibility
// -------------------------------------------------------------------------
echo "\n--- SECTION 3: Post-Logout Protected Page & API Inaccessibility ---\n";

// Test 5: Browser back / direct dashboard URL navigation is intercepted by requireAuth
$protCtrl = new TestLogoutProtectedController();
$protCtrl->setAjax(false);
$protCtrl->callRequireAuth();
assertTest("Navigating back to protected dashboard URL after logout is intercepted and redirected to /login",
    !Session::isLoggedIn() && str_contains($protCtrl->redirectUrl ?? '', '/login')
);

// Test 6: Protected API / AJAX requests after logout return HTTP 401 Unauthorized
$apiCtrl = new TestLogoutProtectedController();
$apiCtrl->setAjax(true);
$apiCtrl->callRequireAuth();
assertTest("Calling protected API / AJAX after logout immediately returns HTTP 401 Unauthorized",
    !Session::isLoggedIn() && ($apiCtrl->jsonStatusCode === 401) && ($apiCtrl->jsonResponse['success'] ?? true) === false
);

// -------------------------------------------------------------------------
// SECTION 4: Remember-Me Token Revocation on Logout
// -------------------------------------------------------------------------
echo "\n--- SECTION 4: Remember-Me Token Revocation on Logout ---\n";

// Log in user with remember-me
$_SESSION = [];
Session::login($testUserData);
$rawRememberToken = bin2hex(random_bytes(32));
$hashedRememberToken = hash('sha256', $rawRememberToken);
$expiresAt = time() + 86400 * 30;

// Save remember token in DB and set cookie
$db->prepare("UPDATE users SET remember_token = ? WHERE id = ?")->execute([$hashedRememberToken, $userId]);
$_COOKIE['nexhire_remember'] = "{$userId}:{$rawRememberToken}:{$expiresAt}";

// Perform logout
setValidCsrf();
$_SERVER['REQUEST_METHOD'] = 'POST';
$ctrl = new TestLogoutAuthController();
$ctrl->logout();

// Test 7: Remember-Me token in database is set to NULL
$tokenInDb = $db->query("SELECT remember_token FROM users WHERE id = {$userId}")->fetchColumn();
assertTest("POST /logout revokes remember_token in database (set to NULL)",
    empty($tokenInDb)
);

// Test 8: Remember-Me cookie is cleared from cookie array
assertTest("POST /logout clears nexhire_remember cookie",
    empty($_COOKIE['nexhire_remember'])
);

// Test 9: Subsequent request presenting the old remember-me cookie cannot auto-login
$_SESSION = [];
$_COOKIE['nexhire_remember'] = "{$userId}:{$rawRememberToken}:{$expiresAt}";
// Simulate App::authenticateRememberToken
$parsedCookie = explode(':', $_COOKIE['nexhire_remember']);
$cookieUid = (int)$parsedCookie[0];
$cookieRaw = $parsedCookie[1];
$dbUser = (new User())->findById($cookieUid);
$canAutoLogin = !empty($dbUser['remember_token']) && hash_equals($dbUser['remember_token'], hash('sha256', $cookieRaw));

assertTest("Subsequent request presenting revoked remember cookie is refused auto-login",
    $canAutoLogin === false && !Session::isLoggedIn()
);

// -------------------------------------------------------------------------
// SECTION 5: State-Changing CSRF Protection & GET Confirmation
// -------------------------------------------------------------------------
echo "\n--- SECTION 5: State-Changing CSRF Protection & GET Confirmation ---\n";

// Log in user
$_SESSION = [];
Session::login($testUserData);

// Test 10: GET /logout when authenticated renders confirmation form without destroying session
$_SERVER['REQUEST_METHOD'] = 'GET';
$ctrl = new TestLogoutAuthController();
$ctrl->logout();
assertTest("GET /logout while authenticated renders confirmation view without destroying session",
    Session::isLoggedIn() === true && $ctrl->renderedView === 'auth.logout-confirm'
);

// Test 11: POST /logout without CSRF token while authenticated is blocked with 419
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = []; // Missing CSRF
$ctrl = new TestLogoutAuthController();
$ctrl->logout();
assertTest("POST /logout without CSRF token while authenticated is blocked with 419",
    Session::isLoggedIn() === true && ($ctrl->rendered419 === true || $ctrl->rendered403 === true)
);

// Test 12: POST /logout with forged CSRF token while authenticated is blocked with 419
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST[CSRF_TOKEN_NAME] = 'forged_csrf_token_attack';
$ctrl = new TestLogoutAuthController();
$ctrl->logout();
assertTest("POST /logout with forged CSRF token while authenticated is blocked with 419",
    Session::isLoggedIn() === true && ($ctrl->rendered419 === true || $ctrl->rendered403 === true)
);

// -------------------------------------------------------------------------
// SECTION 6: AJAX / API Logout Support & Pending 2FA Cleanup
// -------------------------------------------------------------------------
echo "\n--- SECTION 6: AJAX / API Logout Support & Pending 2FA Cleanup ---\n";

// Test 13: AJAX POST /logout returns HTTP 200 JSON with success message
$_SESSION = [];
Session::login($testUserData);
setValidCsrf();
$_SERVER['REQUEST_METHOD'] = 'POST';
$ajaxCtrl = new TestLogoutAuthController();
$ajaxCtrl->setAjax(true);
$ajaxCtrl->logout();
assertTest("AJAX POST /logout destroys session and returns HTTP 200 JSON response",
    !Session::isLoggedIn() && ($ajaxCtrl->jsonStatusCode === 200) && ($ajaxCtrl->jsonResponse['success'] ?? false) === true
);

// Test 14: Pending 2FA session cleanup on logout
$_SESSION = [];
Session::set('2fa_pending_user_id', $userId);
Session::set('2fa_remember', 1);
Session::set('2fa_fail_count', 3);

$_SERVER['REQUEST_METHOD'] = 'GET';
$ctrl = new TestLogoutAuthController();
$ctrl->logout();
assertTest("Visiting /logout during pending 2FA destroys pending 2FA variables and redirects to /login",
    empty(Session::get('2fa_pending_user_id')) && empty(Session::get('2fa_remember')) && empty(Session::get('2fa_fail_count')) && str_contains($ctrl->redirectUrl ?? '', '/login')
);

// Test 15: Expired session logout cleans up and redirects to /login
$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'POST';
$ctrl = new TestLogoutAuthController();
$ctrl->logout();
assertTest("Posting to /logout after session expiry safely redirects to /login",
    !Session::isLoggedIn() && str_contains($ctrl->redirectUrl ?? '', '/login')
);

echo "\n========================================================================\n";
echo " Logout Flow Verification Complete: {$passCount}/{$testCount} Passed\n";
echo "========================================================================\n";

// Cleanup
$db->prepare("DELETE FROM payments WHERE user_id = ?")->execute([$userId]);
$db->prepare("DELETE FROM user_subscriptions WHERE user_id = ?")->execute([$userId]);
$db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$userId]);
$db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);

exit($testCount === $passCount ? 0 : 1);
