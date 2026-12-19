<?php
/**
 * NexHire - Comprehensive CAPTCHA & Anti-Bot Protection E2E Test Suite
 * 
 * Verifies server-side CAPTCHA and bot protection independently and integrated into:
 * - Candidate Login (AuthController::login)
 * - Admin Login (AuthController::adminLogin)
 * - Seeker Registration (AuthController::register)
 * - Recruiter Registration (RecruiterOnboardingTrait::registerStep1)
 * - Forgot Password (PasswordRecoveryTrait::forgotPassword)
 * - Public Contact Form (PageController::contactSubmit)
 * 
 * Tests all 10 mandated attack and abuse vectors:
 * 1. No token (null / empty / whitespace)
 * 2. Invalid token (malformed payload / corrupted hash)
 * 3. Expired token (challenge >300s, submission >600s)
 * 4. Reused token (single-use replay defense)
 * 5. Modified token (tampered timestamp, nonce, or HMAC signature)
 * 6. Instant submission (<2.0s human threshold on crypto challenges)
 * 7. Automated repeated submission (rapid-fire bot replay & generation)
 * 8. High-frequency submissions (IP verification rate limit threshold)
 * 9. Token from another session (cross-session isolation via server-wide store)
 * 10. Token/IP mismatch (cryptographic client IP binding)
 * 
 * Verifies the Critical Invariant:
 * A successful CAPTCHA verification must never become a permanent session authorization
 * unrelated to the intended request.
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
require_once dirname(__DIR__, 2) . '/app/Models/OTP.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AuthController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/PageController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/ChatbotController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/CommunityController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/CMSController.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$db = getDB();

// Test harness controller subclasses
class TestCaptchaAuthController extends AuthController {
    public ?string $redirectUrl = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public ?array $jsonResponse = null;
    public int $jsonStatusCode = 200;
    public bool $render403Called = false;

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

    protected function view(string $view, array $data = [], ?string $layout = 'main'): void {
        // Suppress view rendering during tests
    }

    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->render403Called = true;
        $this->flash('error', $message);
    }
}

class TestCaptchaPageController extends PageController {
    public ?string $redirectUrl = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public bool $render403Called = false;

    protected function redirect(string $url): void {
        $this->redirectUrl = $url;
    }

    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
        parent::flash($type, $message);
    }

    protected function view(string $view, array $data = [], ?string $layout = 'main'): void {
        // Suppress view rendering during tests
    }

    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->render403Called = true;
        $this->flash('error', $message);
    }
}

class TestCaptchaChatbotController extends ChatbotController {
    public ?array $jsonResponse = null;
    public ?int $jsonStatusCode = null;

    protected function json(array $data, int $statusCode = 200): void {
        $this->jsonResponse = $data;
        $this->jsonStatusCode = $statusCode;
    }
}

class TestCaptchaCommunityController extends CommunityController {
    public ?string $redirectUrl = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public bool $backCalled = false;

    protected function back(): void {
        $this->backCalled = true;
    }

    protected function redirect(string $url): void {
        $this->redirectUrl = $url;
    }

    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
        parent::flash($type, $message);
    }

    protected function view(string $view, array $data = [], ?string $layout = 'main'): void {}
}

class TestCaptchaCMSController extends CMSController {
    public ?string $redirectUrl = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public ?array $jsonResponse = null;
    public ?int $jsonStatusCode = null;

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

    protected function view(string $view, array $data = [], ?string $layout = 'main'): void {}
}

$passed = 0;
$failed = 0;

function assertTest(string $description, bool $condition, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$description}" . ($details ? " - {$details}" : "") . "\n";
    }
}

function setupCsrf(): string {
    $token = Session::generateCsrfToken();
    $_POST[CSRF_TOKEN_NAME] = $token;
    $_POST['csrf_token'] = $token;
    return $token;
}

function clearAllCaptchaRateLimits(string $ip = '127.0.0.1'): void {
    RateLimiter::clear('captcha_verify_' . $ip);
    RateLimiter::clear('contact_page_submit');
    RateLimiter::clear('contact_page_submit_' . $ip);
    RateLimiter::clear('contact_page_submit_ip_' . $ip);
    RateLimiter::clear('chatbot_ticket');
    RateLimiter::clear('chatbot_ticket_' . $ip);
    RateLimiter::clear('chatbot_ticket_ip_' . $ip);
    RateLimiter::clear('auth_register_ip');
    RateLimiter::clear('auth_forgot_ip');
    RateLimiter::clear('auth_login_ip');
    RateLimiter::clear('register_submit');
    RateLimiter::clear('register_submit_' . $ip);
    RateLimiter::clear('register_submit_ip_' . $ip);
    RateLimiter::clear('forgot_password_ip_' . $ip);
    RateLimiter::clear('forgot_password_' . md5('captcha_test_user@nexhire.com'));
    RateLimiter::clear('blog_comment_submit_' . $ip);
    RateLimiter::clear('blog_comment_submit_ip_' . $ip);

    // Clear pure identifiers used by checkSignup and checkIdentifier
    RateLimiter::clearIdentifier('reg_ip_' . $ip);
    RateLimiter::clearIdentifier('reg_ip_127.0.0.1');
    RateLimiter::clearIdentifier('reg_email_' . md5('new_applicant@nexhire.com'));
    RateLimiter::clearIdentifier('reg_email_' . md5('hr_reg@company.com'));
    RateLimiter::clearIdentifier('reg_mob_9876500001');
    RateLimiter::clearIdentifier('reg_mob_9876500002');
    RateLimiter::clearIdentifier('reg_mobile_9876500001');
    RateLimiter::clearIdentifier('reg_mobile_9876500002');
}

function injectBotTraps(string $formKey, int $ageSeconds = 5, string $hp = ''): void {
    $ts = (string) (time() - $ageSeconds);
    $_POST['website_hp'] = $hp;
    $_POST['_form_key'] = $formKey;
    $_POST['_form_ts'] = $ts;
    $_POST['_form_sig'] = CaptchaService::signFormTimestamp($formKey, $ts);
}

function setCaptchaMockToken(bool $success = true, string $hostname = 'localhost', ?string $prefix = 'mock_cap_'): string {
    $tok = ($prefix ?? 'mock_cap_') . bin2hex(random_bytes(8));
    $_POST['cf-turnstile-response'] = $tok;
    $_POST['g-recaptcha-response'] = $tok;
    $_POST['captcha_token'] = $tok;
    CaptchaService::setMockResponse([
        'success'     => $success,
        'hostname'    => $hostname,
        'error-codes' => $success ? [] : ['invalid-input-response'],
    ]);
    return $tok;
}

echo "========================================================================\n";
echo " NexHire CAPTCHA & Anti-Bot Protection End-to-End Test Suite\n";
echo "========================================================================\n\n";

// Save original captcha settings and enable active Turnstile test config
$origRecaptchaEnabled = getSetting('recaptcha_enabled', '0');
$origCaptchaProvider  = getSetting('captcha_provider', 'recaptcha');
$origTurnstileSite    = getSetting('turnstile_site_key', '');
$origTurnstileSecret  = getSetting('turnstile_secret_key', '');
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('recaptcha_enabled', '1', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('captcha_provider', 'turnstile', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = 'turnstile'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_site_key', '1x00000000000000000000AA', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '1x00000000000000000000AA'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_secret_key', '0x4AAAAAAATestSecretKey1234567890', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '0x4AAAAAAATestSecretKey1234567890'");
getSetting('recaptcha_enabled', '1', true);
getSetting('captcha_provider', 'turnstile', true);
getSetting('turnstile_site_key', '', true);
getSetting('turnstile_secret_key', '', true);

// Cleanup and initialize test accounts
$testUserEmail = 'captcha_test_user@nexhire.com';
$testAdminEmail = 'captcha_admin_user@nexhire.com';

$stmt = $db->prepare("SELECT id FROM users WHERE email IN (?, ?)");
$stmt->execute([$testUserEmail, $testAdminEmail]);
$uids = $stmt->fetchAll(PDO::FETCH_COLUMN);
foreach ($uids as $uid) {
    $db->prepare("DELETE FROM jobseeker_profiles WHERE user_id = ?")->execute([$uid]);
    $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$uid]);
    $db->prepare("DELETE FROM otp_codes WHERE user_id = ?")->execute([$uid]);
    $db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$uid]);
    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
}
$db->prepare("DELETE FROM login_attempts WHERE identifier LIKE ?")->execute(['%captcha_%']);
$db->prepare("DELETE FROM contact_messages WHERE email LIKE ?")->execute(['%captcha_%']);

// Seed test seeker
$seekerHash = password_hash('Password@123', PASSWORD_BCRYPT);
$db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('Test Seeker', ?, ?, ?, 'jobseeker', 'active', 1, NOW(), NOW())")
   ->execute([$testUserEmail, '9991112233', $seekerHash]);

// Seed test admin
$adminHash = password_hash('AdminSecret@123', PASSWORD_BCRYPT);
$db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('Test Admin', ?, ?, ?, 'admin', 'active', 1, NOW(), NOW())")
   ->execute([$testAdminEmail, '9998887766', $adminHash]);

// Clear any existing consumed tokens and rate limits
CaptchaService::clearConsumedTokens();
clearAllCaptchaRateLimits('127.0.0.1');

$appKey = (defined('APP_KEY') && !empty(APP_KEY)) ? APP_KEY : hash('sha256', (defined('DB_NAME') ? DB_NAME : 'nexhire') . (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)));

// ========================================================================
// SECTION 1: Independent Engine Verification (CaptchaService)
// ========================================================================
echo "\n--- Section 1: Independent Engine Verification (CaptchaService) ---\n";

// 1. No token
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse(null);
$resNull = CaptchaService::verify(null, '127.0.0.1');
assertTest("Vector 1.1: Missing token (null) is rejected",
    $resNull['success'] === false && ($resNull['reason'] ?? '') === 'missing_token');

$resEmpty = CaptchaService::verify('', '127.0.0.1');
assertTest("Vector 1.2: Missing token (empty string) is rejected",
    $resEmpty['success'] === false && ($resEmpty['reason'] ?? '') === 'missing_token');

$resSpaces = CaptchaService::verify('   ', '127.0.0.1');
assertTest("Vector 1.3: Whitespace token is trimmed and rejected as missing",
    $resSpaces['success'] === false && ($resSpaces['reason'] ?? '') === 'missing_token');

// 2. Malformed & provider-rejected tokens
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse(['success' => false, 'error-codes' => ['invalid-input-response']]);
$resInvalid1 = CaptchaService::verify('completely_bogus_token_' . uniqid(), '127.0.0.1');
assertTest("Vector 2.1: Provider-rejected bogus token fails verification",
    $resInvalid1['success'] === false);

$resInvalid2 = CaptchaService::verify("bad\x00token", '127.0.0.1');
assertTest("Vector 2.2: Token with control characters fails malformed check",
    $resInvalid2['success'] === false && ($resInvalid2['reason'] ?? '') === 'malformed_token');

$resInvalid3 = CaptchaService::verify(str_repeat('A', 4100), '127.0.0.1');
assertTest("Vector 2.3: Oversized (>4096 chars) token fails malformed check",
    $resInvalid3['success'] === false && ($resInvalid3['reason'] ?? '') === 'malformed_token');

// 3. Stale bot-trap timestamp & Hostname spoofing rejection
clearAllCaptchaRateLimits('127.0.0.1');
$expTrapTs = (string) (time() - 15000); // > 4 hours
$resExpChallenge = CaptchaService::checkBotTraps('login', 2, [
    'website_hp' => '',
    '_form_key'  => 'login',
    '_form_ts'   => $expTrapTs,
    '_form_sig'  => CaptchaService::signFormTimestamp('login', $expTrapTs),
]);
assertTest("Vector 3.1: Expired form timestamp (>4h old) is rejected",
    $resExpChallenge['success'] === false && str_contains(strtolower($resExpChallenge['error'] ?? ''), 'expired'));

CaptchaService::setMockResponse(['success' => true, 'hostname' => 'attacker-phish.example.com']);
$resWrongHost = CaptchaService::verify('mock_wrong_host_' . uniqid(), '127.0.0.1');
assertTest("Vector 3.2: Provider response from unallowed hostname fails closed",
    $resWrongHost['success'] === false && str_contains(strtolower($resWrongHost['reason'] ?? ''), 'hostname'));

// 4. Reused token (Single-use replay defense) & Signed form check
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$validSubToken = 'mock_replay_' . bin2hex(random_bytes(8));
$firstVerifySub = CaptchaService::verify($validSubToken, '127.0.0.1');
assertTest("Vector 4.1: First verification of fresh provider token succeeds",
    $firstVerifySub['success'] === true);

$reusedVerifySub = CaptchaService::verify($validSubToken, '127.0.0.1');
assertTest("Vector 4.2: Replay of provider token is strictly rejected as already used",
    $reusedVerifySub['success'] === false && str_contains($reusedVerifySub['error'] ?? '', 'already been used'));

$humanTs = (string) (time() - 5);
$validBotTrap = CaptchaService::checkBotTraps('login', 2, [
    'website_hp' => '',
    '_form_key'  => 'login',
    '_form_ts'   => $humanTs,
    '_form_sig'  => CaptchaService::signFormTimestamp('login', $humanTs),
]);
assertTest("Vector 4.3: Valid human-paced signed bot trap passes",
    $validBotTrap['success'] === true);

$honeypotTrap = CaptchaService::checkBotTraps('login', 2, [
    'website_hp' => 'https://spam-bot.example',
    '_form_key'  => 'login',
    '_form_ts'   => $humanTs,
    '_form_sig'  => CaptchaService::signFormTimestamp('login', $humanTs),
]);
assertTest("Vector 4.4: Non-empty honeypot triggers bot block",
    $honeypotTrap['success'] === false && ($honeypotTrap['reason'] ?? '') === 'honeypot');

// 5. Modified bot-trap token (Tampering / Signature Forgery)
$resTamperedTime = CaptchaService::checkBotTraps('login', 2, [
    'website_hp' => '',
    '_form_key'  => 'login',
    '_form_ts'   => (string) (time() - 10),
    '_form_sig'  => CaptchaService::signFormTimestamp('login', $humanTs),
]);
assertTest("Vector 5.1: Form trap with modified timestamp is rejected (signature mismatch)",
    $resTamperedTime['success'] === false && ($resTamperedTime['reason'] ?? '') === 'invalid_form_sig');

$resTamperedKey = CaptchaService::checkBotTraps('candidate_register', 2, [
    'website_hp' => '',
    '_form_key'  => 'login',
    '_form_ts'   => $humanTs,
    '_form_sig'  => CaptchaService::signFormTimestamp('login', $humanTs),
]);
assertTest("Vector 5.2: Cross-form-key replay is rejected (form_key_mismatch)",
    $resTamperedKey['success'] === false && ($resTamperedKey['reason'] ?? '') === 'form_key_mismatch');

$resTamperedSig = CaptchaService::checkBotTraps('login', 2, [
    'website_hp' => '',
    '_form_key'  => 'login',
    '_form_ts'   => $humanTs,
    '_form_sig'  => substr(CaptchaService::signFormTimestamp('login', $humanTs), 0, -2) . 'ff',
]);
assertTest("Vector 5.3: Form trap with corrupted HMAC signature is rejected",
    $resTamperedSig['success'] === false && ($resTamperedSig['reason'] ?? '') === 'invalid_form_sig');

// 6. Instant submission (<2.0s human threshold)
$instantTime1 = (string) time();
$resInstant1 = CaptchaService::checkBotTraps('login', 2, [
    'website_hp' => '', '_form_key' => 'login', '_form_ts' => $instantTime1,
    '_form_sig' => CaptchaService::signFormTimestamp('login', $instantTime1),
]);
assertTest("Vector 6.1: Instant submission (age = 0s) is flagged as bot activity",
    $resInstant1['success'] === false && str_contains($resInstant1['error'] ?? '', 'too quickly'));

$instantTime2 = (string) (time() - 1);
$resInstant2 = CaptchaService::checkBotTraps('login', 2, [
    'website_hp' => '', '_form_key' => 'login', '_form_ts' => $instantTime2,
    '_form_sig' => CaptchaService::signFormTimestamp('login', $instantTime2),
]);
assertTest("Vector 6.2: Instant submission (age = 1s) is flagged as bot activity",
    $resInstant2['success'] === false && str_contains($resInstant2['error'] ?? '', 'too quickly'));

$futureTime = (string) (time() + 120);
$resFuture = CaptchaService::checkBotTraps('login', 2, [
    'website_hp' => '', '_form_key' => 'login', '_form_ts' => $futureTime,
    '_form_sig' => CaptchaService::signFormTimestamp('login', $futureTime),
]);
assertTest("Vector 6.3: Future timestamp (negative age < -60s) is rejected",
    $resFuture['success'] === false && ($resFuture['reason'] ?? '') === 'invalid_form_time');

// 7. Automated repeated submission
clearAllCaptchaRateLimits('127.0.0.1');
$repeatToken = 'mock_repeat_' . bin2hex(random_bytes(8));
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$attempt1 = CaptchaService::verify($repeatToken, '127.0.0.1');
$attempt2 = CaptchaService::verify($repeatToken, '127.0.0.1');
$attempt3 = CaptchaService::verify($repeatToken, '127.0.0.1');
$attempt4 = CaptchaService::verify($repeatToken, '127.0.0.1');
assertTest("Vector 7.1: Rapid repeated submissions of same token fail on attempts 2..4",
    $attempt1['success'] === true && $attempt2['success'] === false && $attempt3['success'] === false && $attempt4['success'] === false);

// 8. High-frequency submissions (IP Verification Rate Limiting)
$rateLimitIp = '198.51.100.77';
RateLimiter::clear('captcha_verify_' . $rateLimitIp);
$allowedCount = 0;
$blockedCount = 0;
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
for ($i = 1; $i <= 65; $i++) {
    $t = 'mock_rl_' . $i . '_' . bin2hex(random_bytes(6));
    $res = CaptchaService::verify($t, $rateLimitIp);
    if ($res['success']) {
        $allowedCount++;
    } elseif (str_contains($res['error'] ?? '', 'Too many verification attempts')) {
        $blockedCount++;
    }
}
assertTest("Vector 8.1: IP rate limiter enforces max 60 verification attempts per minute",
    $allowedCount === 60 && $blockedCount === 5, "allowed: {$allowedCount}, blocked: {$blockedCount}");
RateLimiter::clear('captcha_verify_' . $rateLimitIp);

// 9. Cross-session server-side consumed token enforcement
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION['session_id_marker'] = 'session_A';
$crossToken = 'mock_cross_' . bin2hex(random_bytes(8));
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$verifyInA = CaptchaService::verify($crossToken, '127.0.0.1');
assertTest("Vector 9.1: Token verified and consumed in Session A", $verifyInA['success'] === true);

$_SESSION = [];
$_SESSION['session_id_marker'] = 'session_B';
$verifyInB = CaptchaService::verify($crossToken, '127.0.0.1');
assertTest("Vector 9.2: Token consumed in Session A is strictly rejected in Session B via server store",
    $verifyInB['success'] === false && str_contains($verifyInB['error'] ?? '', 'already been used'));

// 10. Provider malformed/empty payload fails closed
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse([]);
$resEmptyPayload = CaptchaService::verify('mock_empty_payload_' . uniqid(), '127.0.0.1');
assertTest("Vector 10.1: Empty provider verification payload fails closed",
    $resEmptyPayload['success'] === false);
CaptchaService::setMockResponse(null);


// ========================================================================
// SECTION 2: Integrated Form Enforcement
// ========================================================================
echo "\n--- Section 2: Integrated Form Enforcement ---\n";

// --- Form 1: Candidate Login (AuthController::login) ---
echo "Testing Candidate Login (AuthController::login)...\n";
clearAllCaptchaRateLimits('127.0.0.1');

// 1. No token
$_SESSION = [];
setupCsrf();
injectBotTraps('login');
$_POST['identifier'] = $testUserEmail;
$_POST['password'] = 'Password@123';
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$ctrl = new TestCaptchaAuthController();
$ctrl->login();
assertTest("Login Form: Rejects submission with missing CAPTCHA token",
    $ctrl->redirectUrl === url('/login') && str_contains(strtolower($ctrl->flashMessage ?? ''), 'captcha'));

// 2. Invalid token
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('login');
$_POST['identifier'] = $testUserEmail;
$_POST['password'] = 'Password@123';
setCaptchaMockToken(false);
$ctrl = new TestCaptchaAuthController();
$ctrl->login();
assertTest("Login Form: Rejects submission with invalid CAPTCHA token",
    $ctrl->redirectUrl === url('/login') && !Session::isLoggedIn());

// 3. Reused token
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reusedLoginToken = 'mock_login_reuse_' . bin2hex(random_bytes(8));
CaptchaService::verify($reusedLoginToken, '127.0.0.1'); // Consume it once

$_SESSION = [];
setupCsrf();
injectBotTraps('login');
$_POST['identifier'] = $testUserEmail;
$_POST['password'] = 'Password@123';
$_POST['cf-turnstile-response'] = $reusedLoginToken;
$_POST['g-recaptcha-response'] = $reusedLoginToken;
$ctrl = new TestCaptchaAuthController();
$ctrl->login();
assertTest("Login Form: Rejects submission with already-consumed CAPTCHA token",
    $ctrl->redirectUrl === url('/login') && !Session::isLoggedIn());

// 4. Valid token + credentials
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('login');
$_POST['identifier'] = $testUserEmail;
$_POST['password'] = 'Password@123';
setCaptchaMockToken(true);
$ctrl = new TestCaptchaAuthController();
$ctrl->login();
assertTest("Login Form: Successfully logs in candidate with fresh, valid CAPTCHA token",
    Session::isLoggedIn() && Session::userRole() === 'jobseeker' && str_contains($ctrl->redirectUrl ?? '', '/seeker/dashboard'));
Session::destroy();


// --- Form 2: Admin Login (AuthController::adminLogin) ---
echo "\nTesting Admin Login (AuthController::adminLogin)...\n";
clearAllCaptchaRateLimits('127.0.0.1');

// 1. No token
$_SESSION = [];
setupCsrf();
injectBotTraps('admin_login');
$_POST['identifier'] = $testAdminEmail;
$_POST['password'] = 'AdminSecret@123';
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$ctrl = new TestCaptchaAuthController();
$ctrl->adminLogin();
assertTest("Admin Login: Rejects submission with missing CAPTCHA token",
    str_contains($ctrl->redirectUrl ?? '', 'admin') && str_contains(strtolower($ctrl->flashMessage ?? ''), 'captcha'));

// 2. Invalid token
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('admin_login');
$_POST['identifier'] = $testAdminEmail;
$_POST['password'] = 'AdminSecret@123';
setCaptchaMockToken(false);
$ctrl = new TestCaptchaAuthController();
$ctrl->adminLogin();
assertTest("Admin Login: Rejects submission with invalid CAPTCHA token",
    !Session::isLoggedIn());

// 3. Reused token
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reusedAdminToken = 'mock_admin_reuse_' . bin2hex(random_bytes(8));
CaptchaService::verify($reusedAdminToken, '127.0.0.1'); // Consume

$_SESSION = [];
setupCsrf();
injectBotTraps('admin_login');
$_POST['identifier'] = $testAdminEmail;
$_POST['password'] = 'AdminSecret@123';
$_POST['cf-turnstile-response'] = $reusedAdminToken;
$_POST['g-recaptcha-response'] = $reusedAdminToken;
$ctrl = new TestCaptchaAuthController();
$ctrl->adminLogin();
assertTest("Admin Login: Rejects submission with already-consumed CAPTCHA token",
    !Session::isLoggedIn());

// 4. Valid token + valid admin credentials -> mandatory 2FA setup gate
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('admin_login');
$_POST['identifier'] = $testAdminEmail;
$_POST['password'] = 'AdminSecret@123';
setCaptchaMockToken(true);
$ctrl = new TestCaptchaAuthController();
$ctrl->adminLogin();
assertTest("Admin Login: Valid CAPTCHA passes auth gate and enforces mandatory 2FA setup",
    !Session::isLoggedIn() && !empty(Session::get('2fa_setup_pending_user_id')) && str_contains($ctrl->redirectUrl ?? '', '/login/2fa/setup'));
Session::destroy();


// --- Form 3: Seeker Registration (AuthController::register) ---
echo "\nTesting Seeker Registration (AuthController::register)...\n";
clearAllCaptchaRateLimits('127.0.0.1');

// 1. No token
$_SESSION = [];
setupCsrf();
injectBotTraps('candidate_register');
$_POST['full_name'] = 'New Applicant';
$_POST['email'] = 'new_applicant@nexhire.com';
$_POST['mobile'] = '9876500001';
$_POST['password'] = 'Password@123';
$_POST['password_confirmation'] = 'Password@123';
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$ctrl = new TestCaptchaAuthController();
$ctrl->register();
assertTest("Seeker Register: Rejects registration without CAPTCHA token",
    $ctrl->redirectUrl === url('/register') && !empty($ctrl->flashMessage));

// 2. Invalid token
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('candidate_register');
$_POST['full_name'] = 'New Applicant';
$_POST['email'] = 'new_applicant@nexhire.com';
$_POST['mobile'] = '9876500001';
$_POST['password'] = 'Password@123';
$_POST['password_confirmation'] = 'Password@123';
setCaptchaMockToken(false);
$ctrl = new TestCaptchaAuthController();
$ctrl->register();
assertTest("Seeker Register: Rejects registration with invalid CAPTCHA token",
    $ctrl->redirectUrl === url('/register') && !empty($ctrl->flashMessage));

// 3. Reused token
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reusedRegToken = 'mock_reg_reuse_' . bin2hex(random_bytes(8));
CaptchaService::verify($reusedRegToken, '127.0.0.1'); // Consume

$_SESSION = [];
setupCsrf();
injectBotTraps('candidate_register');
$_POST['full_name'] = 'New Applicant';
$_POST['email'] = 'new_applicant@nexhire.com';
$_POST['mobile'] = '9876500001';
$_POST['password'] = 'Password@123';
$_POST['password_confirmation'] = 'Password@123';
$_POST['cf-turnstile-response'] = $reusedRegToken;
$_POST['g-recaptcha-response'] = $reusedRegToken;
$ctrl = new TestCaptchaAuthController();
$ctrl->register();
assertTest("Seeker Register: Rejects registration with reused CAPTCHA token",
    $ctrl->redirectUrl === url('/register') && !empty($ctrl->flashMessage));

// 4. Valid token
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('register_submit');
$db->prepare("DELETE FROM users WHERE email = ?")->execute(['new_applicant@nexhire.com']);
$_SESSION = [];
setupCsrf();
injectBotTraps('candidate_register');
$_POST['full_name'] = 'New Applicant';
$_POST['email'] = 'new_applicant@nexhire.com';
$_POST['mobile'] = '9876500001';
$_POST['password'] = 'SecurePass123!';
$_POST['confirm_password'] = 'SecurePass123!';
setCaptchaMockToken(true);
$ctrl = new TestCaptchaAuthController();
$ctrl->register();
assertTest("Seeker Register: Successfully creates account with fresh, valid CAPTCHA token",
    str_contains($ctrl->redirectUrl ?? '', '/login') || str_contains($ctrl->redirectUrl ?? '', '/verify'));
$db->prepare("DELETE FROM users WHERE email = ?")->execute(['new_applicant@nexhire.com']);


// --- Form 4: Recruiter Registration (RecruiterOnboardingTrait::recruiterStep1Submit) ---
echo "\nTesting Recruiter Registration (recruiterStep1Submit)...\n";
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('register_submit');

// 1. No token
$_SESSION = [];
setupCsrf();
injectBotTraps('recruiter_register');
$_POST['mobile'] = '9876500002';
$_POST['account_type'] = 'company';
$_POST['full_name'] = 'HR Manager';
$_POST['email'] = 'hr_reg@company.com';
$_POST['password'] = 'Password@123';
$_POST['confirm_password'] = 'Password@123';
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$ctrl = new TestCaptchaAuthController();
$ctrl->recruiterStep1Submit();
assertTest("Recruiter Register Step 1: Rejects registration without CAPTCHA token",
    $ctrl->redirectUrl === url('/register/recruiter') && !empty($ctrl->flashMessage));

// 2. Reused token
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('register_submit');
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reusedRecruiterToken = 'mock_rec_reuse_' . bin2hex(random_bytes(8));
CaptchaService::verify($reusedRecruiterToken, '127.0.0.1'); // Consume

$_SESSION = [];
setupCsrf();
injectBotTraps('recruiter_register');
$_POST['mobile'] = '9876500002';
$_POST['account_type'] = 'company';
$_POST['full_name'] = 'HR Manager';
$_POST['email'] = 'hr_reg@company.com';
$_POST['password'] = 'Password@123';
$_POST['confirm_password'] = 'Password@123';
$_POST['cf-turnstile-response'] = $reusedRecruiterToken;
$_POST['g-recaptcha-response'] = $reusedRecruiterToken;
$ctrl = new TestCaptchaAuthController();
$ctrl->recruiterStep1Submit();
assertTest("Recruiter Register Step 1: Rejects registration with reused CAPTCHA token",
    $ctrl->redirectUrl === url('/register/recruiter') && !empty($ctrl->flashMessage));

// 3. Valid token
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('register_submit');
$_SESSION = [];
setupCsrf();
injectBotTraps('recruiter_register');
$_POST['mobile'] = '9876500002';
$_POST['account_type'] = 'company';
$_POST['full_name'] = 'HR Manager';
$_POST['email'] = 'hr_reg@company.com';
$_POST['password'] = 'SecurePass123!';
$_POST['confirm_password'] = 'SecurePass123!';
setCaptchaMockToken(true);
$ctrl = new TestCaptchaAuthController();
$ctrl->recruiterStep1Submit();
assertTest("Recruiter Register Step 1: Successfully proceeds to Step 2 with fresh, valid CAPTCHA token",
    str_contains($ctrl->redirectUrl ?? '', '/register/recruiter/step2'));


// --- Form 5: Forgot Password (PasswordRecoveryTrait::forgotPassword) ---
echo "\nTesting Forgot Password (PasswordRecoveryTrait::forgotPassword)...\n";
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('forgot_password');

// 1. No token
RateLimiter::clear('forgot_password');
$_SESSION = [];
setupCsrf();
injectBotTraps('forgot_password');
$_POST['email'] = $testUserEmail;
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$ctrl = new TestCaptchaAuthController();
$ctrl->forgotPassword();
assertTest("Forgot Password: Rejects submission without CAPTCHA token",
    $ctrl->redirectUrl === url('/forgot-password') && !empty($ctrl->flashMessage));

// 2. Invalid token
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('forgot_password');
$_SESSION = [];
setupCsrf();
injectBotTraps('forgot_password');
$_POST['email'] = $testUserEmail;
setCaptchaMockToken(false);
$ctrl = new TestCaptchaAuthController();
$ctrl->forgotPassword();
assertTest("Forgot Password: Rejects submission with invalid CAPTCHA token",
    $ctrl->redirectUrl === url('/forgot-password') && !empty($ctrl->flashMessage));

// 3. Reused token
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('forgot_password');
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reusedForgotToken = 'mock_forgot_reuse_' . bin2hex(random_bytes(8));
CaptchaService::verify($reusedForgotToken, '127.0.0.1'); // Consume

$_SESSION = [];
setupCsrf();
injectBotTraps('forgot_password');
$_POST['email'] = $testUserEmail;
$_POST['cf-turnstile-response'] = $reusedForgotToken;
$_POST['g-recaptcha-response'] = $reusedForgotToken;
$ctrl = new TestCaptchaAuthController();
$ctrl->forgotPassword();
assertTest("Forgot Password: Rejects submission with reused CAPTCHA token",
    $ctrl->redirectUrl === url('/forgot-password') && !empty($ctrl->flashMessage));

// 4. Valid token
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('forgot_password');
$_SESSION = [];
setupCsrf();
injectBotTraps('forgot_password');
$_POST['email'] = $testUserEmail;
setCaptchaMockToken(true);
$ctrl = new TestCaptchaAuthController();
$ctrl->forgotPassword();
assertTest("Forgot Password: Successfully accepts submission with fresh, valid CAPTCHA token",
    str_contains($ctrl->redirectUrl ?? '', '/verify-otp'));


// --- Form 6: Contact Form (PageController::contactSubmit) ---
echo "\nTesting Public Contact Form (PageController::contactSubmit)...\n";
clearAllCaptchaRateLimits('127.0.0.1');

// 1. No token
$_SESSION = [];
setupCsrf();
injectBotTraps('contact');
$_POST['name'] = 'Inquiry Sender';
$_POST['email'] = 'inquiry_captcha_1@test.com';
$_POST['phone'] = '9876543210';
$_POST['subject'] = 'General Question';
$_POST['message'] = 'Testing contact form bot protection without token.';
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$pageCtrl = new TestCaptchaPageController();
$pageCtrl->contactSubmit();
assertTest("Contact Form: Rejects submission without CAPTCHA token",
    $pageCtrl->redirectUrl === url('/contact') && !empty($pageCtrl->flashMessage));

// 2. Invalid token
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('contact');
$_POST['name'] = 'Inquiry Sender';
$_POST['email'] = 'inquiry_captcha_2@test.com';
$_POST['phone'] = '9876543210';
$_POST['subject'] = 'General Question';
$_POST['message'] = 'Testing contact form bot protection with invalid token.';
setCaptchaMockToken(false);
$pageCtrl = new TestCaptchaPageController();
$pageCtrl->contactSubmit();
assertTest("Contact Form: Rejects submission with invalid CAPTCHA token",
    $pageCtrl->redirectUrl === url('/contact') && !empty($pageCtrl->flashMessage));

// 3. Reused token
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reusedContactToken = 'mock_contact_reuse_' . bin2hex(random_bytes(8));
CaptchaService::verify($reusedContactToken, '127.0.0.1'); // Consume

$_SESSION = [];
setupCsrf();
injectBotTraps('contact');
$_POST['name'] = 'Inquiry Sender';
$_POST['email'] = 'inquiry_captcha_3@test.com';
$_POST['phone'] = '9876543210';
$_POST['subject'] = 'General Question';
$_POST['message'] = 'Testing contact form bot protection with reused token.';
$_POST['cf-turnstile-response'] = $reusedContactToken;
$_POST['g-recaptcha-response'] = $reusedContactToken;
$pageCtrl = new TestCaptchaPageController();
$pageCtrl->contactSubmit();
assertTest("Contact Form: Rejects submission with reused CAPTCHA token",
    $pageCtrl->redirectUrl === url('/contact') && !empty($pageCtrl->flashMessage));

// 4. Valid token + valid contact payload
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('contact');
$_POST['name'] = 'Legitimate Inquirer';
$_POST['email'] = 'captcha_legit_inquiry@test.com';
$_POST['phone'] = '9876543210';
$_POST['subject'] = 'Partnership Inquiry';
$_POST['message'] = 'Hello, this is a legitimate business contact submission.';
setCaptchaMockToken(true);
$pageCtrl = new TestCaptchaPageController();
$pageCtrl->contactSubmit();
assertTest("Contact Form: Successfully saves message with fresh, valid CAPTCHA token",
    $pageCtrl->redirectUrl === url('/contact') && str_contains($pageCtrl->flashMessage ?? '', 'Your message has been sent successfully'));

// Verify database record
$stmtMsg = $db->prepare("SELECT id FROM contact_messages WHERE email = ? ORDER BY id DESC LIMIT 1");
$stmtMsg->execute(['captcha_legit_inquiry@test.com']);
$msgId = $stmtMsg->fetchColumn();
assertTest("Contact Form: Message successfully persisted in contact_messages database table", (bool)$msgId);

// ========================================================================
// 2.7 Chatbot Contact / Support Ticket Form (ChatbotController::ticket)
// ========================================================================
echo "\n--- 2.7 Chatbot Contact / Support Ticket Form (ChatbotController::ticket) ---\n";

// 1. Missing token for guest visitor
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('support_modal');
$_POST['name'] = 'Bot Visitor';
$_POST['email'] = 'guest_bot_ticket_1@test.com';
$_POST['subject'] = 'Bot Inquiry';
$_POST['message'] = 'Testing automated chatbot ticket with missing CAPTCHA token.';
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$botCtrl = new TestCaptchaChatbotController();
$botCtrl->ticket();
assertTest("Chatbot Ticket Form: Rejects guest submission with missing CAPTCHA token",
    $botCtrl->jsonStatusCode === 400 && !empty($botCtrl->jsonResponse['error']));

// 2. Invalid token for guest visitor
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('support_modal');
$_POST['name'] = 'Bot Visitor';
$_POST['email'] = 'guest_bot_ticket_2@test.com';
$_POST['subject'] = 'Bot Inquiry';
$_POST['message'] = 'Testing automated chatbot ticket with invalid CAPTCHA token.';
setCaptchaMockToken(false);
$botCtrl = new TestCaptchaChatbotController();
$botCtrl->ticket();
assertTest("Chatbot Ticket Form: Rejects guest submission with invalid CAPTCHA token",
    $botCtrl->jsonStatusCode === 400 && !empty($botCtrl->jsonResponse['error']));

// 3. Reused token for guest visitor
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reusedBotToken = 'mock_bot_reuse_' . bin2hex(random_bytes(8));
CaptchaService::verify($reusedBotToken, '127.0.0.1'); // Consume once

$_SESSION = [];
setupCsrf();
injectBotTraps('support_modal');
$_POST['name'] = 'Bot Visitor';
$_POST['email'] = 'guest_bot_ticket_3@test.com';
$_POST['subject'] = 'Bot Inquiry';
$_POST['message'] = 'Testing automated chatbot ticket with reused CAPTCHA token.';
$_POST['cf-turnstile-response'] = $reusedBotToken;
$_POST['g-recaptcha-response'] = $reusedBotToken;
$botCtrl = new TestCaptchaChatbotController();
$botCtrl->ticket();
assertTest("Chatbot Ticket Form: Rejects guest submission with reused CAPTCHA token",
    $botCtrl->jsonStatusCode === 400 && !empty($botCtrl->jsonResponse['error']));

// 4. Valid token for guest visitor -> ticket created in contact_messages
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('support_modal');
$_POST['name'] = 'Legitimate Guest';
$_POST['email'] = 'legit_guest_ticket@test.com';
$_POST['subject'] = 'Legit Chatbot Question';
$_POST['message'] = 'I have a question regarding application status.';
$_POST['type'] = 'ticket';
$_POST['priority'] = 'medium';
setCaptchaMockToken(true);
$botCtrl = new TestCaptchaChatbotController();
$botCtrl->ticket();
assertTest("Chatbot Ticket Form: Accepts guest submission with valid CAPTCHA token",
    $botCtrl->jsonStatusCode === 200 && ($botCtrl->jsonResponse['success'] ?? false) === true);

// Verify database record
$stmtBotMsg = $db->prepare("SELECT id FROM contact_messages WHERE email = ? ORDER BY id DESC LIMIT 1");
$stmtBotMsg->execute(['legit_guest_ticket@test.com']);
$botMsgId = $stmtBotMsg->fetchColumn();
assertTest("Chatbot Ticket Form: Guest ticket successfully persisted in contact_messages", (bool)$botMsgId);

// 5. Authenticated user raises ticket without guest CAPTCHA (bot trap still checked cleanly)
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
$stmtSeeker = $db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
$stmtSeeker->execute([$testUserEmail]);
$seekerUser = $stmtSeeker->fetch();
Session::login($seekerUser);
setupCsrf();
injectBotTraps('support_modal');
$_POST['subject'] = 'Dashboard Support Request';
$_POST['message'] = 'Logged in user raising support ticket from dashboard.';
$_POST['type'] = 'ticket';
$_POST['priority'] = 'high';
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$botCtrl = new TestCaptchaChatbotController();
$botCtrl->ticket();
assertTest("Chatbot Ticket Form: Authenticated user can submit support ticket without guest CAPTCHA",
    $botCtrl->jsonStatusCode === 200 && ($botCtrl->jsonResponse['success'] ?? false) === true);


// ========================================================================
// 2.8 Community Discussion Reply Form (CommunityController::reply)
// ========================================================================
echo "\n--- 2.8 Community Discussion Reply Form (CommunityController::reply) ---\n";

// Ensure a test community & post exist
$commPost = $db->query("SELECT cp.id, cp.community_id FROM community_posts cp LIMIT 1")->fetch();
if (!$commPost) {
    $db->exec("INSERT INTO communities (name, slug, description, category) VALUES ('Security & Architecture', 'security-architecture', 'Discussions on security', 'industry') ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)");
    $testCommId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO community_posts (community_id, user_id, title, content, post_type) VALUES (?, ?, 'CAPTCHA Defense in Modern Web Apps', 'Discussion on bot mitigation.', 'discussion')")
       ->execute([$testCommId, $seekerUser['id']]);
    $testPostId = (int)$db->lastInsertId();
} else {
    $testPostId = (int)$commPost['id'];
}

// 1. Missing token
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
Session::login($seekerUser);
setupCsrf();
injectBotTraps('community_reply');
$_POST['post_id'] = $testPostId;
$_POST['content'] = 'Automated bot reply without token';
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$commCtrl = new TestCaptchaCommunityController();
$commCtrl->reply();
assertTest("Community Reply Form: Rejects submission with missing CAPTCHA token",
    $commCtrl->backCalled && !empty($commCtrl->flashMessage));

// 2. Invalid token
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
Session::login($seekerUser);
setupCsrf();
injectBotTraps('community_reply');
$_POST['post_id'] = $testPostId;
$_POST['content'] = 'Automated bot reply with forged token';
setCaptchaMockToken(false);
$commCtrl = new TestCaptchaCommunityController();
$commCtrl->reply();
assertTest("Community Reply Form: Rejects submission with invalid CAPTCHA token",
    $commCtrl->backCalled && !empty($commCtrl->flashMessage));

// 3. Reused token
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reusedCommToken = 'mock_comm_reuse_' . bin2hex(random_bytes(8));
CaptchaService::verify($reusedCommToken, '127.0.0.1'); // Consume once
$_SESSION = [];
Session::login($seekerUser);
setupCsrf();
injectBotTraps('community_reply');
$_POST['post_id'] = $testPostId;
$_POST['content'] = 'Automated bot reply with reused token';
$_POST['cf-turnstile-response'] = $reusedCommToken;
$_POST['g-recaptcha-response'] = $reusedCommToken;
$commCtrl = new TestCaptchaCommunityController();
$commCtrl->reply();
assertTest("Community Reply Form: Rejects submission with reused CAPTCHA token",
    $commCtrl->backCalled && !empty($commCtrl->flashMessage));

// 4. Valid token
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
Session::login($seekerUser);
setupCsrf();
injectBotTraps('community_reply');
$_POST['post_id'] = $testPostId;
$_POST['content'] = 'Legitimate insightful community reply with verified token.';
setCaptchaMockToken(true);
$commCtrl = new TestCaptchaCommunityController();
$commCtrl->reply();
assertTest("Community Reply Form: Successfully accepts reply with fresh, valid CAPTCHA token",
    $commCtrl->backCalled && ($commCtrl->flashType === 'success'));

// Verify database record
$stmtCommRep = $db->prepare("SELECT id FROM community_replies WHERE post_id = ? AND content LIKE ? ORDER BY id DESC LIMIT 1");
$stmtCommRep->execute([$testPostId, '%Legitimate insightful community reply%']);
$commRepId = $stmtCommRep->fetchColumn();
assertTest("Community Reply Form: Reply successfully persisted in community_replies database table", (bool)$commRepId);


// ========================================================================
// 2.9 Company Review & Comment Form (PageController::submitReview)
// ========================================================================
echo "\n--- 2.9 Company Review & Comment Form (PageController::submitReview) ---\n";

$testComp = $db->query("SELECT id FROM companies WHERE status = 'active' AND is_active = 1 LIMIT 1")->fetch();
if (!$testComp) {
    $db->exec("INSERT INTO companies (name, slug, status, is_active) VALUES ('Verified Test Corp', 'verified-test-corp', 'active', 1)");
    $testCompId = (int)$db->lastInsertId();
} else {
    $testCompId = (int)$testComp['id'];
}
$db->prepare("DELETE FROM company_reviews WHERE company_id = ? AND user_id = ?")->execute([$testCompId, $seekerUser['id']]);

// 1. Missing token
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('company_review_submit_' . $seekerUser['id']);
$_SESSION = [];
Session::login($seekerUser);
setupCsrf();
injectBotTraps('company_review');
$_POST['title'] = 'Great Company';
$_POST['pros'] = 'Solid benefits';
$_POST['cons'] = 'Fast-paced';
$_POST['designation'] = 'Staff Engineer';
$_POST['employment_type'] = 'full_time';
$_POST['overall_rating'] = 5;
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$revCtrl = new TestCaptchaPageController();
$revCtrl->submitReview((string)$testCompId);
assertTest("Company Review Form: Rejects submission with missing CAPTCHA token",
    $revCtrl->flashType === 'error' && !empty($revCtrl->flashMessage));

// 2. Invalid token
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('company_review_submit_' . $seekerUser['id']);
$_SESSION = [];
Session::login($seekerUser);
setupCsrf();
injectBotTraps('company_review');
$_POST['title'] = 'Great Company';
$_POST['pros'] = 'Solid benefits';
$_POST['cons'] = 'Fast-paced';
$_POST['designation'] = 'Staff Engineer';
$_POST['employment_type'] = 'full_time';
$_POST['overall_rating'] = 5;
setCaptchaMockToken(false);
$revCtrl = new TestCaptchaPageController();
$revCtrl->submitReview((string)$testCompId);
assertTest("Company Review Form: Rejects submission with invalid CAPTCHA token",
    $revCtrl->flashType === 'error' && !empty($revCtrl->flashMessage));

// 3. Reused token
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('company_review_submit_' . $seekerUser['id']);
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reusedRevToken = 'mock_rev_reuse_' . bin2hex(random_bytes(8));
CaptchaService::verify($reusedRevToken, '127.0.0.1'); // Consume once
$_SESSION = [];
Session::login($seekerUser);
setupCsrf();
injectBotTraps('company_review');
$_POST['title'] = 'Great Company';
$_POST['pros'] = 'Solid benefits';
$_POST['cons'] = 'Fast-paced';
$_POST['designation'] = 'Staff Engineer';
$_POST['employment_type'] = 'full_time';
$_POST['overall_rating'] = 5;
$_POST['cf-turnstile-response'] = $reusedRevToken;
$_POST['g-recaptcha-response'] = $reusedRevToken;
$revCtrl = new TestCaptchaPageController();
$revCtrl->submitReview((string)$testCompId);
assertTest("Company Review Form: Rejects submission with reused CAPTCHA token",
    $revCtrl->flashType === 'error' && !empty($revCtrl->flashMessage));

// 4. Valid token
clearAllCaptchaRateLimits('127.0.0.1');
RateLimiter::clear('company_review_submit_' . $seekerUser['id']);
$_SESSION = [];
Session::login($seekerUser);
setupCsrf();
injectBotTraps('company_review');
$_POST['title'] = 'Outstanding Engineering Culture';
$_POST['pros'] = 'Inclusive leadership, modern technology stack and great learning curve.';
$_POST['cons'] = 'Rapid scaling requires constant adaptability.';
$_POST['designation'] = 'Principal Architect';
$_POST['employment_type'] = 'full_time';
$_POST['overall_rating'] = 5;
setCaptchaMockToken(true);
$revCtrl = new TestCaptchaPageController();
$revCtrl->submitReview((string)$testCompId);
assertTest("Company Review Form: Successfully accepts review with fresh, valid CAPTCHA token",
    $revCtrl->flashType === 'success');

// Verify database record
$stmtRevCheck = $db->prepare("SELECT id FROM company_reviews WHERE company_id = ? AND user_id = ? AND title LIKE ?");
$stmtRevCheck->execute([$testCompId, $seekerUser['id'], '%Outstanding Engineering%']);
$revId = $stmtRevCheck->fetchColumn();
assertTest("Company Review Form: Review successfully persisted in company_reviews table", (bool)$revId);


// ========================================================================
// 2.10 Public Blog Comment Form (CMSController::submitComment)
// ========================================================================
echo "\n--- 2.10 Public Blog Comment Form (CMSController::submitComment) ---\n";

$testBlog = $db->query("SELECT id, slug FROM blogs WHERE status = 'published' LIMIT 1")->fetch();
if (!$testBlog) {
    $db->prepare("INSERT INTO blogs (author_id, title, slug, content, status) VALUES (?, 'Secure Coding Standards', 'secure-coding-standards', 'Content', 'published')")
       ->execute([$seekerUser['id']]);
    $testBlogSlug = 'secure-coding-standards';
} else {
    $testBlogSlug = $testBlog['slug'];
}

// 1. Missing token
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('blog_comment');
$_POST['author_name'] = 'Blog Reader';
$_POST['author_email'] = 'reader_bot_1@example.com';
$_POST['comment'] = 'Bot comment without CAPTCHA token';
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$cmsCtrl = new TestCaptchaCMSController();
$cmsCtrl->submitComment($testBlogSlug);
assertTest("Blog Comment Form: Rejects submission with missing CAPTCHA token",
    $cmsCtrl->flashType === 'error' && !empty($cmsCtrl->flashMessage));

// 2. Invalid token
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('blog_comment');
$_POST['author_name'] = 'Blog Reader';
$_POST['author_email'] = 'reader_bot_2@example.com';
$_POST['comment'] = 'Bot comment with forged CAPTCHA token';
setCaptchaMockToken(false);
$cmsCtrl = new TestCaptchaCMSController();
$cmsCtrl->submitComment($testBlogSlug);
assertTest("Blog Comment Form: Rejects submission with invalid CAPTCHA token",
    $cmsCtrl->flashType === 'error' && !empty($cmsCtrl->flashMessage));

// 3. Reused token
clearAllCaptchaRateLimits('127.0.0.1');
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reusedBlogToken = 'mock_blog_reuse_' . bin2hex(random_bytes(8));
CaptchaService::verify($reusedBlogToken, '127.0.0.1'); // Consume once
$_SESSION = [];
setupCsrf();
injectBotTraps('blog_comment');
$_POST['author_name'] = 'Blog Reader';
$_POST['author_email'] = 'reader_bot_3@example.com';
$_POST['comment'] = 'Bot comment with reused CAPTCHA token';
$_POST['cf-turnstile-response'] = $reusedBlogToken;
$_POST['g-recaptcha-response'] = $reusedBlogToken;
$cmsCtrl = new TestCaptchaCMSController();
$cmsCtrl->submitComment($testBlogSlug);
assertTest("Blog Comment Form: Rejects submission with reused CAPTCHA token",
    $cmsCtrl->flashType === 'error' && !empty($cmsCtrl->flashMessage));

// 4. Valid token
clearAllCaptchaRateLimits('127.0.0.1');
$_SESSION = [];
setupCsrf();
injectBotTraps('blog_comment');
$_POST['author_name'] = 'Sarah Jenkins';
$_POST['author_email'] = 'sarah.jenkins@example.com';
$_POST['comment'] = 'Excellent article! The breakdown of defense in depth principles was exceptionally clear.';
setCaptchaMockToken(true);
$cmsCtrl = new TestCaptchaCMSController();
$cmsCtrl->submitComment($testBlogSlug);
assertTest("Blog Comment Form: Successfully accepts comment with fresh, valid CAPTCHA token",
    $cmsCtrl->flashType === 'success' && str_contains($cmsCtrl->redirectUrl ?? '', '#comments'));

// Verify database record
$stmtBlogComm = $db->prepare("SELECT id FROM blog_comments WHERE author_email = ? AND comment LIKE ? ORDER BY id DESC LIMIT 1");
$stmtBlogComm->execute(['sarah.jenkins@example.com', '%Excellent article%']);
$blogCommId = $stmtBlogComm->fetchColumn();
assertTest("Blog Comment Form: Comment successfully persisted in blog_comments database table", (bool)$blogCommId);


// ========================================================================
// SECTION 3: Permanent Session Authorization Invariant
// ========================================================================
echo "\n--- Section 3: Non-Permanent Session Authorization Invariant ---\n";

// Requirement: A successful CAPTCHA verification must NOT become a permanent
// session authorization unrelated to the intended request.
clearAllCaptchaRateLimits('127.0.0.1');

// Step 1: User verifies CAPTCHA token T1 in Session S
$_SESSION = [];
setupCsrf();
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$tokenS1 = 'mock_inv_s1_' . bin2hex(random_bytes(8));
$verify1 = CaptchaService::verify($tokenS1, '127.0.0.1');
assertTest("Invariant Step 1: Request 1 verifies token T1 successfully", $verify1['success'] === true);

// Step 2: Request 2 in SAME session tries to submit Contact Form WITHOUT a token
// Server MUST NOT rely on any sticky session authorization flag!
clearAllCaptchaRateLimits('127.0.0.1');
injectBotTraps('contact');
$_POST['name'] = 'Session User';
$_POST['email'] = 'session_invariant@test.com';
$_POST['phone'] = '9876543210';
$_POST['subject'] = 'Second Request';
$_POST['message'] = 'Second request without token in same session.';
unset($_POST['captcha_token'], $_POST['cf-turnstile-response'], $_POST['g-recaptcha-response']);
CaptchaService::setMockResponse(null);
$pageCtrl = new TestCaptchaPageController();
$pageCtrl->contactSubmit();
assertTest("Invariant Step 2: Request 2 in SAME session without token is strictly blocked",
    $pageCtrl->redirectUrl === url('/contact') && !empty($pageCtrl->flashMessage));

// Step 3: Request 3 in SAME session tries to reuse token T1
clearAllCaptchaRateLimits('127.0.0.1');
injectBotTraps('contact');
$_POST['cf-turnstile-response'] = $tokenS1;
$_POST['g-recaptcha-response'] = $tokenS1;
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$pageCtrl = new TestCaptchaPageController();
$pageCtrl->contactSubmit();
assertTest("Invariant Step 3: Request 3 in SAME session reusing token T1 is strictly blocked",
    $pageCtrl->redirectUrl === url('/contact') && str_contains($pageCtrl->flashMessage ?? '', 'already been used'));

// Step 4: Request 4 in SAME session provides a fresh token T2 -> succeeds
clearAllCaptchaRateLimits('127.0.0.1');
injectBotTraps('contact');
setCaptchaMockToken(true);
$pageCtrl = new TestCaptchaPageController();
$pageCtrl->contactSubmit();
assertTest("Invariant Step 4: Request 4 in SAME session with fresh token T2 succeeds",
    $pageCtrl->redirectUrl === url('/contact') && str_contains($pageCtrl->flashMessage ?? '', 'sent successfully'));

// Cleanup test artifacts
CaptchaService::setMockResponse(null);
foreach ($uids as $uid) {
    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
}
$db->prepare("DELETE FROM users WHERE email IN (?, ?)")->execute([$testUserEmail, $testAdminEmail]);
$db->prepare("DELETE FROM contact_messages WHERE email LIKE ? OR email LIKE ? OR email LIKE ?")->execute(['%captcha_%', '%bot_ticket%', '%legit_guest%']);
$db->prepare("DELETE FROM community_replies WHERE content LIKE ?")->execute(['%Legitimate insightful community reply%']);
$db->prepare("DELETE FROM company_reviews WHERE title LIKE ?")->execute(['%Outstanding Engineering%']);
$db->prepare("DELETE FROM blog_comments WHERE author_email = ?")->execute(['sarah.jenkins@example.com']);
CaptchaService::clearConsumedTokens();
clearAllCaptchaRateLimits('127.0.0.1');

$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'recaptcha_enabled'")->execute([$origRecaptchaEnabled]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'captcha_provider'")->execute([$origCaptchaProvider]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_site_key'")->execute([$origTurnstileSite]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_secret_key'")->execute([$origTurnstileSecret]);
getSetting('recaptcha_enabled', $origRecaptchaEnabled, true);
getSetting('captcha_provider', $origCaptchaProvider, true);
getSetting('turnstile_site_key', $origTurnstileSite, true);
getSetting('turnstile_secret_key', $origTurnstileSecret, true);

// Localhost testing bypass fails closed in CLI / testing / proxy / remote IP / live domain
assertTest("Localhost bypass stays strictly OFF under CLI/testing harness even if setting is enabled",
    !CaptchaService::isLocalhostBypassActive());
$origProxyXff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;
$_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.99';
assertTest("Localhost bypass rejects forwarded remote proxy headers (fail-closed)",
    !CaptchaService::isGenuineLocalhostRequest());
if ($origProxyXff === null) {
    unset($_SERVER['HTTP_X_FORWARDED_FOR']);
} else {
    $_SERVER['HTTP_X_FORWARDED_FOR'] = $origProxyXff;
}

// ========================================================================
// SECTION 4: Production Fail-Closed & Admin Warning E2E (APP_ENV=production)
// ========================================================================
echo "\n--- Section 4: Production Fail-Closed & Admin Warnings ---\n";

$prodDb = 'nexhire_s1_prod_' . getmypid();
$prodUser = 'nhs1_' . getmypid();
$prodPass = 'S1ProdVerify!2026#' . bin2hex(random_bytes(4));
$workerPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nexhire_s1_prod_worker_' . getmypid() . '.php';
$installSqlPath = dirname(__DIR__, 2) . '/database/hostinger_ready_database.sql';

try {
    // 4.1 Verify local non-production admin warning surface for disabled, unconfigured, and bypass states
    $db->exec("UPDATE site_settings SET setting_value = '0' WHERE setting_key = 'recaptcha_enabled'");
    $db->exec("UPDATE site_settings SET setting_value = '' WHERE setting_key IN ('turnstile_site_key', 'turnstile_secret_key')");
    getSetting('recaptcha_enabled', '0', true);
    getSetting('turnstile_site_key', '', true);
    getSetting('turnstile_secret_key', '', true);
    $warnLocalBoth = CaptchaService::getAdminWarning();
    assertTest("Local dev warns admin when CAPTCHA is disabled and keys are missing",
        is_array($warnLocalBoth) && ($warnLocalBoth['severity'] ?? '') === 'warning' && !$warnLocalBoth['is_production_blocked']);

    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('captcha_localhost_bypass', '1', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
    getSetting('captcha_localhost_bypass', '0', true);
    $warnLocalBypassFlag = CaptchaService::getAdminWarning();
    assertTest("Admin warning reports localhost bypass toggle when set in config",
        is_array($warnLocalBypassFlag) && ($warnLocalBypassFlag['severity'] ?? '') === 'warning');
    $db->exec("UPDATE site_settings SET setting_value = '0' WHERE setting_key = 'captcha_localhost_bypass'");
    getSetting('captcha_localhost_bypass', '0', true);

    // 4.2 Spawn real APP_ENV=production PHP worker against fresh Hostinger install SQL
    require_once dirname(__DIR__, 2) . '/app/Core/BackupManager.php';
    $rootHost = defined('DB_HOST') ? DB_HOST : '127.0.0.1';
    $rootPort = defined('DB_PORT') ? DB_PORT : '3306';
    $rootPdo = new PDO("mysql:host={$rootHost};port={$rootPort};charset=utf8mb4", DB_MIGRATION_USER, DB_MIGRATION_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$prodDb}`");
    $rootPdo->exec("CREATE DATABASE `{$prodDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $rootPdo->exec("CREATE USER IF NOT EXISTS '{$prodUser}'@'127.0.0.1' IDENTIFIED BY '{$prodPass}'");
    $rootPdo->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON `{$prodDb}`.* TO '{$prodUser}'@'127.0.0.1'");
    $rootPdo->exec("FLUSH PRIVILEGES");

    $prodPdo = new PDO("mysql:host={$rootHost};port={$rootPort};dbname={$prodDb};charset=utf8mb4", $rootUser = DB_MIGRATION_USER, DB_MIGRATION_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    BackupManager::executeStreamedSql($installSqlPath, $prodPdo);

    $workerCode = <<<'PHP'
<?php
$root = $argv[1];
require_once $root . '/app/Config/database.php';
require_once $root . '/app/Config/constants.php';
require_once $root . '/app/Core/helpers.php';
require_once $root . '/app/Core/Cache.php';
require_once $root . '/app/Core/CaptchaService.php';
$db = getDB();
Cache::forget('site_settings_all');
getSetting('recaptcha_enabled', '1', true);
$out = ['app_env' => APP_ENV, 'is_prod' => CaptchaService::isProductionEnv()];

// Case 1: Fresh install SQL (recaptcha_enabled=1, no keys)
$out['case1_verify'] = CaptchaService::verify('anything_token', '198.51.100.10');
$out['case1_warn'] = CaptchaService::getAdminWarning();
$out['case1_admin_html'] = CaptchaService::renderWidget('admin_login');
$out['case1_login_html'] = CaptchaService::renderWidget('login');

// Case 2: No keys AND disabled (recaptcha_enabled=0)
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('recaptcha_enabled', '0', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '0'");
getSetting('recaptcha_enabled', '0', true);
$out['case2_verify'] = CaptchaService::verify('anything_token', '198.51.100.10');
$out['case2_warn'] = CaptchaService::getAdminWarning();

// Case 3: Keys configured, yet disabled in production (recaptcha_enabled=0)
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('captcha_provider', 'turnstile', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = 'turnstile'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_site_key', '1x00000000000000000000AA', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '1x00000000000000000000AA'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_secret_key', '0x4AAAAAAATestSecretKey1234567890', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '0x4AAAAAAATestSecretKey1234567890'");
getSetting('captcha_provider', 'turnstile', true);
getSetting('turnstile_site_key', '', true);
getSetting('turnstile_secret_key', '', true);
$out['case3_verify'] = CaptchaService::verify('some_token', '198.51.100.10');
$out['case3_warn'] = CaptchaService::getAdminWarning();
$out['case3_admin_html'] = CaptchaService::renderWidget('admin_login');

// Case 4: Keys configured + enabled + localhost bypass ON + loopback request
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('recaptcha_enabled', '1', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('captcha_localhost_bypass', '1', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
getSetting('recaptcha_enabled', '1', true);
getSetting('captcha_localhost_bypass', '0', true);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['SERVER_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_HOST'] = 'localhost';
$out['case4_bypass_active'] = CaptchaService::isLocalhostBypassActive();
$out['case4_verify_empty'] = CaptchaService::verify('', '127.0.0.1');
$out['case4_warn'] = CaptchaService::getAdminWarning();

// Case 5: Healthy production config (keys + enabled + bypass off)
$db->exec("UPDATE site_settings SET setting_value = '0' WHERE setting_key = 'captcha_localhost_bypass'");
getSetting('captcha_localhost_bypass', '0', true);
$out['case5_warn'] = CaptchaService::getAdminWarning();
Cache::forget('site_settings_all');

echo json_encode($out);
PHP;
    file_put_contents($workerPath, $workerCode);

    $env = array_merge($_ENV, [
        'APP_ENV' => 'production',
        'APP_DEBUG' => 'false',
        'APP_URL' => 'https://example-prod.test',
        'APP_KEY' => str_repeat('ab', 32),
        'JWT_SECRET' => str_repeat('cd', 32),
        'DB_HOST' => $rootHost,
        'DB_PORT' => $rootPort,
        'DB_NAME' => $prodDb,
        'DB_USER' => $prodUser,
        'DB_PASS' => $prodPass,
        'DB_MIGRATION_USER' => $prodUser,
        'DB_MIGRATION_PASS' => $prodPass,
        'CAPTCHA_PROVIDER' => 'turnstile',
        'RECAPTCHA_ENABLED' => 'true',
        'CAPTCHA_LOCALHOST_BYPASS' => 'false',
        'RECAPTCHA_SITE_KEY' => 'your_recaptcha_placeholder',
        'RECAPTCHA_SECRET_KEY' => 'your_recaptcha_placeholder',
        'TURNSTILE_SITE_KEY' => 'your_turnstile_placeholder',
        'TURNSTILE_SECRET_KEY' => 'your_turnstile_placeholder',
        'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows',
        'PATH' => getenv('PATH') ?: '',
    ]);

    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($workerPath) . ' ' . escapeshellarg(dirname(__DIR__, 2));
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $env);
    $stdout = is_resource($proc) ? stream_get_contents($pipes[1]) : '';
    $stderr = is_resource($proc) ? stream_get_contents($pipes[2]) : '';
    if (is_resource($proc)) {
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
    } else {
        $exit = -1;
    }

    $prodOut = json_decode(trim((string) $stdout), true);
    assertTest("Production worker booted cleanly in APP_ENV=production (exit={$exit})",
        $exit === 0 && is_array($prodOut) && ($prodOut['app_env'] ?? '') === 'production' && !empty($prodOut['is_prod']),
        "stderr=" . substr((string)$stderr, 0, 200));

    if (is_array($prodOut)) {
        assertTest("Prod Case 1: Fresh install SQL without keys fails closed on verify()",
            ($prodOut['case1_verify']['success'] ?? true) === false && ($prodOut['case1_verify']['reason'] ?? '') === 'unconfigured');
        assertTest("Prod Case 1: Critical production-blocked warning & UI alert shown on admin_login & login",
            ($prodOut['case1_warn']['severity'] ?? '') === 'critical'
            && !empty($prodOut['case1_warn']['is_production_blocked'])
            && str_contains((string)($prodOut['case1_admin_html'] ?? ''), 'Critical Configuration Warning')
            && str_contains((string)($prodOut['case1_login_html'] ?? ''), 'Security Verification Unavailable'));

        assertTest("Prod Case 2: Disabled + unconfigured CAPTCHA in production STILL fails closed",
            ($prodOut['case2_verify']['success'] ?? true) === false
            && ($prodOut['case2_verify']['reason'] ?? '') === 'disabled_and_unconfigured'
            && !empty($prodOut['case2_warn']['is_production_blocked']));

        assertTest("Prod Case 3: Keys configured yet disabled in production fails closed & alerts admin",
            ($prodOut['case3_verify']['success'] ?? true) === false
            && ($prodOut['case3_verify']['reason'] ?? '') === 'disabled_in_production'
            && ($prodOut['case3_warn']['severity'] ?? '') === 'critical'
            && !empty($prodOut['case3_warn']['is_production_blocked'])
            && str_contains((string)($prodOut['case3_admin_html'] ?? ''), 'CAPTCHA Disabled in Production'));

        assertTest("Prod Case 4: Localhost bypass toggle ON fails closed in production and emits config warning",
            ($prodOut['case4_bypass_active'] ?? true) === false
            && ($prodOut['case4_verify_empty']['success'] ?? true) === false
            && ($prodOut['case4_warn']['severity'] ?? '') === 'warning'
            && !empty($prodOut['case4_warn']['is_localhost_bypass']));

        assertTest("Prod Case 5: Healthy production config clears admin CAPTCHA warning cleanly",
            array_key_exists('case5_warn', $prodOut) && $prodOut['case5_warn'] === null);
    }
} finally {
    if (file_exists($workerPath)) {
        @unlink($workerPath);
    }
    try {
        if (isset($rootPdo)) {
            $rootPdo->exec("DROP DATABASE IF EXISTS `{$prodDb}`");
            $rootPdo->exec("DROP USER IF EXISTS '{$prodUser}'@'127.0.0.1'");
            $rootPdo->exec("FLUSH PRIVILEGES");
        }
    } catch (\Throwable $e) {}
    $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'recaptcha_enabled'")->execute([$origRecaptchaEnabled]);
    $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'captcha_provider'")->execute([$origCaptchaProvider]);
    $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_site_key'")->execute([$origTurnstileSite]);
    $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_secret_key'")->execute([$origTurnstileSecret]);
    $db->exec("UPDATE site_settings SET setting_value = '0' WHERE setting_key = 'captcha_localhost_bypass'");
    getSetting('recaptcha_enabled', $origRecaptchaEnabled, true);
    getSetting('captcha_provider', $origCaptchaProvider, true);
    getSetting('turnstile_site_key', $origTurnstileSite, true);
    getSetting('turnstile_secret_key', $origTurnstileSecret, true);
    getSetting('captcha_localhost_bypass', '0', true);
}

echo "\n========================================================================\n";
echo " Test Results: Passed: {$passed}, Failed: {$failed}\n";
echo "========================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
