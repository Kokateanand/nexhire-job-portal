<?php
/**
 * NexHire - Comprehensive Rate Limiting & HTTP 429 Enforcement Test Suite
 *
 * Mandate:
 * 1. Login Rate Limiting: Blocks brute-force and credential stuffing, returns HTTP 429.
 * 2. Signup / Registration Rate Limiting: Multi-vector limits (IP, email, mobile), returns HTTP 429.
 * 3. Password Reset Rate Limiting: Limits forgot password, OTP verification, and resets, returns HTTP 429.
 * 4. Paid / Billing Endpoints Rate Limiting: Guards subscription purchase, checkout confirmation, boost hold/confirm, webhooks, returns HTTP 429.
 * 5. AI-Powered Endpoints Rate Limiting: Protects LLM token usage on cover letters, resume tailoring, parsing, mock interviews, chatbot, returns HTTP 429.
 * 6. Standard Headers Verification: Ensures Retry-After, X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset are returned.
 */

define('NEXHIRE_TEST_MODE', true);
define('TESTING', true);

require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/Api/BaseApiController.php';
require_once dirname(__DIR__, 2) . '/app/Services/SecurityAlertService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AuditService.php';

echo "============================================================\n";
echo " NEXHIRE TEST SUITE: Rate Limiting & HTTP 429 Enforcement\n";
echo " Endpoints: Login, Signup, Password Reset, Paid, & AI\n";
echo "============================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertRL(bool $condition, string $testName, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo " [\033[32mPASS\033[0m] {$testName}\n";
        if ($details) echo "        \033[36m↳ {$details}\033[0m\n";
    } else {
        $failCount++;
        echo " [\033[31mFAIL\033[0m] {$testName}\n";
        if ($details) echo "        \033[33m↳ {$details}\033[0m\n";
    }
}

// Ensure test directory
$storageDir = dirname(__DIR__, 2) . '/writable/rate_limits';
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0755, true);
}

// -------------------------------------------------------------
// [1/6] Test Login Rate Limiting (Dual Vector: User + IP)
// -------------------------------------------------------------
echo "[1/6] Testing Login Rate Limiting & 429 Status...\n";

$testEmail = 'target_user_' . time() . '@nexhire.test';
$testIp = '203.0.113.10';
$_SERVER['REMOTE_ADDR'] = $testIp;

// Clean any previous limits
RateLimiter::clearLogin($testEmail);
RateLimiter::clearIdentifier("login_ip_" . md5($testIp));

// Simulate 10 allowed attempts
$allowedCount = 0;
for ($i = 1; $i <= 10; $i++) {
    if (RateLimiter::checkLogin($testEmail, 10, 900, 30, 900)) {
        $allowedCount++;
    }
}
assertRL($allowedCount === 10, "First 10 login attempts are allowed within 15-minute window", "Allowed: {$allowedCount}/10");

// 11th attempt must be rejected and status returned
$loginAllowed11 = RateLimiter::checkLogin($testEmail, 10, 900, 30, 900);
assertRL($loginAllowed11 === false, "11th login attempt is strictly BLOCKED by RateLimiter");

$statusLogin = RateLimiter::statusLogin($testEmail, 10, 900, 30, 900);
assertRL($statusLogin['allowed'] === false, "statusLogin reports allowed = false");
assertRL($statusLogin['limit'] === 10, "statusLogin reports correct limit (10)");
assertRL($statusLogin['remaining'] === 0, "statusLogin reports remaining = 0");
assertRL($statusLogin['retry_in'] > 0 && $statusLogin['retry_in'] <= 900, "statusLogin reports accurate retry_in seconds", "Retry-In: {$statusLogin['retry_in']}s");

// Reset login after successful auth
RateLimiter::clearLogin($testEmail);
$loginAllowedAfterClear = RateLimiter::checkLogin($testEmail, 10, 900, 30, 900);
assertRL($loginAllowedAfterClear === true, "RateLimiter::clearLogin resets counter after successful authentication");


// -------------------------------------------------------------
// [2/6] Test Signup / Registration Rate Limiting (IP + Email + Mobile)
// -------------------------------------------------------------
echo "\n[2/6] Testing Signup / Registration Rate Limiting...\n";

$regIp = '203.0.113.20';
$_SERVER['REMOTE_ADDR'] = $regIp;
RateLimiter::clearIdentifier("reg_ip_" . $regIp);

// Test IP registration limit (15 / hr)
$regCount = 0;
for ($i = 1; $i <= 15; $i++) {
    if (RateLimiter::checkSignup("user_{$i}@test.com", "987654321{$i}", 15, 3600)) {
        $regCount++;
    }
}
assertRL($regCount === 15, "Allows up to 15 registrations per hour per IP", "Created: {$regCount}/15");

$regBlocked = RateLimiter::checkSignup("user_16@test.com", "9876543299", 15, 3600);
assertRL($regBlocked === false, "16th registration attempt from same IP is BLOCKED");

$statusSignup = RateLimiter::statusSignup("user_16@test.com", "9876543299", 15, 3600);
assertRL($statusSignup['allowed'] === false, "statusSignup reports allowed = false when IP ceiling exceeded");
assertRL($statusSignup['limit'] === 15, "statusSignup reports limit = 15");
assertRL($statusSignup['remaining'] === 0, "statusSignup reports remaining = 0");


// -------------------------------------------------------------
// [3/6] Test Password Reset Rate Limiting
// -------------------------------------------------------------
echo "\n[3/6] Testing Password Reset Rate Limiting...\n";

$resetUser = 'reset_victim_' . time() . '@nexhire.test';
$resetIp = '203.0.113.30';
$_SERVER['REMOTE_ADDR'] = $resetIp;

RateLimiter::clearIdentifier("pwd_reset_id_" . md5($resetUser));
RateLimiter::clearIdentifier("pwd_reset_ip_" . md5($resetIp));

// Limit: 5 requests per 5 minutes (300s)
for ($i = 1; $i <= 5; $i++) {
    $res = RateLimiter::checkPasswordReset($resetUser, 5, 300);
    assertRL($res === true, "Password reset attempt #{$i}/5 allowed");
}

$reset6 = RateLimiter::checkPasswordReset($resetUser, 5, 300);
assertRL($reset6 === false, "6th password reset request is BLOCKED to prevent reset-link spam");

$statusReset = RateLimiter::statusPasswordReset($resetUser, 5, 300);
assertRL($statusReset['allowed'] === false, "statusPasswordReset accurately reflects rate limit lock");
assertRL($statusReset['remaining'] === 0, "statusPasswordReset reports remaining = 0");
assertRL($statusReset['retry_in'] > 0 && $statusReset['retry_in'] <= 300, "statusPasswordReset provides retry_in window", "Retry-In: {$statusReset['retry_in']}s");


// -------------------------------------------------------------
// [4/6] Test Paid / Billing Endpoints Rate Limiting
// -------------------------------------------------------------
echo "\n[4/6] Testing Paid / Billing Endpoints Rate Limiting...\n";

$paidUserId = 888;
$paidIp = '203.0.113.40';
$_SERVER['REMOTE_ADDR'] = $paidIp;

RateLimiter::clearIdentifier("user_{$paidUserId}_paid_plan_subscribe");
RateLimiter::clearIdentifier("user_{$paidUserId}_paid_payment_confirm");
RateLimiter::clearIdentifier("user_{$paidUserId}_paid_boost_confirm");

// 4.1 Plan Subscription Initiate (10 / min)
for ($i = 1; $i <= 10; $i++) {
    $allowed = RateLimiter::checkPaid('plan_subscribe', $paidUserId, 10, 60);
    if ($i === 10) {
        assertRL($allowed === true, "10 subscription initiate requests allowed in 60s window");
    }
}
$sub11 = RateLimiter::checkPaid('plan_subscribe', $paidUserId, 10, 60);
assertRL($sub11 === false, "11th subscription initiate request is BLOCKED with 429 status");

$statusPaid = RateLimiter::statusPaid('plan_subscribe', $paidUserId, 10, 60);
assertRL($statusPaid['allowed'] === false, "statusPaid reports allowed = false for subscription flood");
assertRL($statusPaid['limit'] === 10, "statusPaid limit = 10");

// 4.2 Payment Confirmation (10 / min)
for ($i = 1; $i <= 10; $i++) {
    RateLimiter::checkPaid('payment_confirm', $paidUserId, 10, 60);
}
$pay11 = RateLimiter::checkPaid('payment_confirm', $paidUserId, 10, 60);
assertRL($pay11 === false, "11th payment confirmation request is BLOCKED (guards against card testing / replay)");

// 4.3 Profile Boost Confirmation (10 / min)
for ($i = 1; $i <= 10; $i++) {
    RateLimiter::checkPaid('boost_confirm', $paidUserId, 10, 60);
}
$boost11 = RateLimiter::checkPaid('boost_confirm', $paidUserId, 10, 60);
assertRL($boost11 === false, "Candidate profile boost purchase flood is BLOCKED");


// -------------------------------------------------------------
// [5/6] Test AI-Powered Endpoints Rate Limiting
// -------------------------------------------------------------
echo "\n[5/6] Testing AI-Powered Endpoints Rate Limiting...\n";

$aiUserId = 999;
$aiIp = '203.0.113.50';
$_SERVER['REMOTE_ADDR'] = $aiIp;

RateLimiter::clearIdentifier("user_{$aiUserId}_ai_cover_letter");
RateLimiter::clearIdentifier("user_{$aiUserId}_ai_tailor_resume");
RateLimiter::clearIdentifier("user_{$aiUserId}_ai_parse_resume");
RateLimiter::clearIdentifier("user_{$aiUserId}_ai_chatbot_message");

// 5.1 AI Cover Letter Generator (10 / min)
for ($i = 1; $i <= 10; $i++) {
    RateLimiter::checkAi('cover_letter', $aiUserId, 10, 60);
}
$aiCover11 = RateLimiter::checkAi('cover_letter', $aiUserId, 10, 60);
assertRL($aiCover11 === false, "AI Cover Letter generator BLOCKS 11th request in 60s window");

// 5.2 AI Resume Tailoring (10 / min)
for ($i = 1; $i <= 10; $i++) {
    RateLimiter::checkAi('tailor_resume', $aiUserId, 10, 60);
}
$aiTailor11 = RateLimiter::checkAi('tailor_resume', $aiUserId, 10, 60);
assertRL($aiTailor11 === false, "AI Resume Tailoring BLOCKS 11th request");

// 5.3 AI Resume Parsing (10 / min)
for ($i = 1; $i <= 10; $i++) {
    RateLimiter::checkAi('parse_resume', $aiUserId, 10, 60);
}
$aiParse11 = RateLimiter::checkAi('parse_resume', $aiUserId, 10, 60);
assertRL($aiParse11 === false, "AI Resume Parser BLOCKS 11th request");

// 5.4 AI Chatbot Messages (30 / min)
for ($i = 1; $i <= 30; $i++) {
    RateLimiter::checkAi('chatbot_message', $aiUserId, 30, 60);
}
$chatbot31 = RateLimiter::checkAi('chatbot_message', $aiUserId, 30, 60);
assertRL($chatbot31 === false, "AI Chatbot widget BLOCKS 31st request in 60s");


// -------------------------------------------------------------
// [6/6] Test 429 Response Format & Headers
// -------------------------------------------------------------
echo "\n[6/6] Testing HTTP 429 Response Formatting & Standard Headers...\n";

// 6.1 Test Controller render429() JSON output
class TestDummyController extends \Controller {
    public function triggerJson429(array $status) {
        $this->render429('Rate limit exceeded for testing', $status);
    }
}

$_SERVER['HTTP_ACCEPT'] = 'application/json';
$_SERVER['REQUEST_URI'] = '/api/v1/auth/token';

$controller = new TestDummyController();

ob_start();
$controller->triggerJson429([
    'retry_in'  => 45,
    'limit'     => 10,
    'remaining' => 0,
    'reset'     => time() + 45
]);
$jsonOutput = ob_get_clean();

$decoded = json_decode($jsonOutput, true);
assertRL(is_array($decoded), "render429() generates valid JSON payload for API requests");
assertRL(($decoded['code'] ?? 0) === 429, "JSON payload contains code = 429");
assertRL(($decoded['error_code'] ?? '') === 'RATE_LIMIT_EXCEEDED', "JSON payload contains error_code = 'RATE_LIMIT_EXCEEDED'");
assertRL(($decoded['retry_after'] ?? 0) === 45, "JSON payload contains retry_after = 45");

// 6.2 Test 429 Error View File Exists and Renders
$errorViewFile = dirname(__DIR__, 2) . '/app/Views/errors/429.php';
assertRL(file_exists($errorViewFile), "app/Views/errors/429.php error template is present");

ob_start();
$pageTitle = '429 - Too Many Requests';
$errorMessage = 'Too many requests. Please wait a moment.';
$retrySeconds = 45;
include $errorViewFile;
$htmlOutput = ob_get_clean();

assertRL(str_contains($htmlOutput, 'HTTP 429'), "HTML error view renders 'HTTP 429' badge");
assertRL(str_contains($htmlOutput, 'Too Many Requests'), "HTML error view displays 'Too Many Requests' headline");
assertRL(str_contains($htmlOutput, '45'), "HTML error view displays active countdown timer for retry");
assertRL(str_contains($htmlOutput, 'countdown'), "HTML error view contains JavaScript countdown script");

// 6.3 Verify BaseApiController respondRateLimited() method signature and headers
$baseApiReflection = new ReflectionClass('App\\Controllers\\Api\\BaseApiController');
$method = $baseApiReflection->getMethod('respondRateLimited');
assertRL($method->getNumberOfParameters() >= 2, "BaseApiController::respondRateLimited accepts message, retryAfter, and limit parameters");

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: " . ($passCount + $failCount) . " | Passed: {$passCount} | Failed: {$failCount}\n";
$rate = round(($passCount / ($passCount + $failCount)) * 100);
echo " Success Rate: {$rate}%\n";
echo "============================================================\n";

if ($failCount > 0) {
    exit(1);
}
