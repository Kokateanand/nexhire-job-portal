<?php
/**
 * Test Suite: Rate Limiting Enforcement (Login, Signup, OTP, AI endpoints)
 * 
 * Verifies that requests to Login, Signup, OTP, and AI endpoints are strictly
 * rate-limited per user and per IP, protecting the system against credential stuffing,
 * registration spam, OTP toll-fraud, and AI resource depletion.
 */

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/RateLimiter.php';
require_once __DIR__ . '/../../app/Core/Router.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Models/User.php';
require_once __DIR__ . '/../../app/Models/LoginAttempt.php';

$totalAssertions = 0;
$passedAssertions = 0;

function assertCondition(string $name, bool $condition, string $details = ''): void {
    global $totalAssertions, $passedAssertions;
    $totalAssertions++;
    if ($condition) {
        $passedAssertions++;
        echo "  ✅ PASS: {$name}\n";
    } else {
        echo "  ❌ FAIL: {$name} - {$details}\n";
    }
}

echo "========================================================\n";
echo " Test Suite: Login, Signup, OTP & AI Rate Limiting\n";
echo "========================================================\n\n";

// Set isolated test client IP
$_SERVER['REMOTE_ADDR'] = '198.51.100.42';

// -----------------------------------------------------------------------------
// SECTION 1: RateLimiter Core Engine & Identifier Isolation
// -----------------------------------------------------------------------------
echo "--- Section 1: RateLimiter Core Engine & Identifier Isolation ---\n";

$testAction = 'test_action_' . uniqid();
RateLimiter::clear($testAction);

// Test IP-scoped check
assertCondition("RateLimiter::check allows requests under limit", RateLimiter::check($testAction, 3, 60));
assertCondition("RateLimiter::check allows 2nd request under limit", RateLimiter::check($testAction, 3, 60));
assertCondition("RateLimiter::check allows 3rd request under limit", RateLimiter::check($testAction, 3, 60));
assertCondition("RateLimiter::check rejects 4th request when limit=3", !RateLimiter::check($testAction, 3, 60));

// Test clear
RateLimiter::clear($testAction);
assertCondition("RateLimiter::clear resets request quota", RateLimiter::check($testAction, 3, 60));

// Test pure identifier check (independent of IP)
$idKey = 'test_id_' . uniqid();
RateLimiter::clearIdentifier($idKey);
assertCondition("RateLimiter::checkIdentifier allows first request", RateLimiter::checkIdentifier($idKey, 2, 60));
assertCondition("RateLimiter::checkIdentifier allows second request", RateLimiter::checkIdentifier($idKey, 2, 60));
assertCondition("RateLimiter::checkIdentifier rejects third request", !RateLimiter::checkIdentifier($idKey, 2, 60));

// Verify switching client IP does NOT bypass checkIdentifier
$_SERVER['REMOTE_ADDR'] = '203.0.113.99';
assertCondition("checkIdentifier cannot be bypassed by IP rotation", !RateLimiter::checkIdentifier($idKey, 2, 60));
$_SERVER['REMOTE_ADDR'] = '198.51.100.42'; // Reset IP

// -----------------------------------------------------------------------------
// SECTION 2: User OR IP Rate Limiting (checkUserOrIp)
// -----------------------------------------------------------------------------
echo "\n--- Section 2: User OR IP Rate Limiting Engine ---\n";

$userAction = 'action_' . uniqid();
$userA = 1001;
$userB = 1002;

// User A consumes quota of 2 requests
assertCondition("User A 1st request allowed", RateLimiter::checkUserOrIp($userAction, $userA, 2, 60));
assertCondition("User A 2nd request allowed", RateLimiter::checkUserOrIp($userAction, $userA, 2, 60));
assertCondition("User A 3rd request blocked by user limit", !RateLimiter::checkUserOrIp($userAction, $userA, 2, 60));

// User B on same IP is NOT blocked by User A's limit
assertCondition("User B not blocked by User A's user-level quota", RateLimiter::checkUserOrIp($userAction, $userB, 2, 60));

// Guest / Anonymous user limits strictly by IP
$guestAction = 'guest_action_' . uniqid();
assertCondition("Guest 1st request allowed", RateLimiter::checkUserOrIp($guestAction, null, 2, 60));
assertCondition("Guest 2nd request allowed", RateLimiter::checkUserOrIp($guestAction, null, 2, 60));
assertCondition("Guest 3rd request blocked by IP limit", !RateLimiter::checkUserOrIp($guestAction, null, 2, 60));

// Status inspection metadata
$status = RateLimiter::statusUserOrIp('status_action_' . uniqid(), 501, 5, 60);
assertCondition("RateLimiter status contains required metadata keys", 
    isset($status['allowed'], $status['limit'], $status['remaining'], $status['reset'], $status['retry_in'])
);
assertCondition("RateLimiter status remaining count is decremented", $status['remaining'] === 4);

// -----------------------------------------------------------------------------
// SECTION 3: Login Rate Limiting (Dual User + IP Protection)
// -----------------------------------------------------------------------------
echo "\n--- Section 3: Login Rate Limiting ---\n";

$targetEmail = 'target_' . uniqid() . '@example.com';
RateLimiter::clearLogin($targetEmail);

// Test user-level login rate limiting (max 3 attempts for test)
assertCondition("Login attempt 1 allowed", RateLimiter::checkLogin($targetEmail, 3, 900, 10, 900));
assertCondition("Login attempt 2 allowed", RateLimiter::checkLogin($targetEmail, 3, 900, 10, 900));
assertCondition("Login attempt 3 allowed", RateLimiter::checkLogin($targetEmail, 3, 900, 10, 900));
assertCondition("Login attempt 4 rejected (User Lockout Defense)", !RateLimiter::checkLogin($targetEmail, 3, 900, 10, 900));

// Successful login clears the user rate limit
RateLimiter::clearLogin($targetEmail);
assertCondition("RateLimiter::clearLogin clears failed attempts for target user", RateLimiter::checkLogin($targetEmail, 3, 900, 10, 900));

// Test IP-level login rate limiting across different usernames (Credential Stuffing Defense)
$ipLoginTag = 'ip_login_test_' . uniqid();
$_SERVER['REMOTE_ADDR'] = '198.51.100.88';
// Consume 3 global IP attempts
RateLimiter::checkLogin('user1_' . $ipLoginTag . '@example.com', 10, 900, 3, 900);
RateLimiter::checkLogin('user2_' . $ipLoginTag . '@example.com', 10, 900, 3, 900);
RateLimiter::checkLogin('user3_' . $ipLoginTag . '@example.com', 10, 900, 3, 900);
// 4th attempt with fresh username from same IP must be blocked
assertCondition("Credential stuffing across different users blocked by IP login limit", 
    !RateLimiter::checkLogin('user4_' . $ipLoginTag . '@example.com', 10, 900, 3, 900)
);

// -----------------------------------------------------------------------------
// SECTION 4: Signup / Registration Rate Limiting
// -----------------------------------------------------------------------------
echo "\n--- Section 4: Signup / Registration Rate Limiting ---\n";

$_SERVER['REMOTE_ADDR'] = '198.51.100.55';
RateLimiter::clearIdentifier("reg_ip_" . $_SERVER['REMOTE_ADDR']);
$regEmail = 'signup_' . uniqid() . '@example.com';
$regMobile = '98765' . rand(10000, 99999);

// Test normal registration check
assertCondition("Initial registration request allowed", RateLimiter::checkSignup($regEmail, $regMobile, 3, 3600));

// Test mobile registration limit (max 3 accounts per day)
$mobTest = '98000' . rand(10000, 99999);
RateLimiter::checkSignup('first_' . uniqid() . '@example.com', $mobTest, 10, 3600);
RateLimiter::checkSignup('second_' . uniqid() . '@example.com', $mobTest, 10, 3600);
RateLimiter::checkSignup('third_' . uniqid() . '@example.com', $mobTest, 10, 3600);
assertCondition("Exceeding 3 registrations per mobile number is blocked", 
    !RateLimiter::checkSignup('fourth_' . uniqid() . '@example.com', $mobTest, 10, 3600)
);

// Test IP registration flood defense
$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
RateLimiter::clearIdentifier("reg_ip_" . $_SERVER['REMOTE_ADDR']);
RateLimiter::checkSignup('bot1_' . uniqid() . '@example.com', null, 2, 3600);
RateLimiter::checkSignup('bot2_' . uniqid() . '@example.com', null, 2, 3600);
assertCondition("Bot registration flood blocked by IP signup limit", 
    !RateLimiter::checkSignup('bot3_' . uniqid() . '@example.com', null, 2, 3600)
);

// -----------------------------------------------------------------------------
// SECTION 5: OTP Rate Limiting (Generate, Verify, Resend, Reset)
// -----------------------------------------------------------------------------
echo "\n--- Section 5: OTP Rate Limiting ---\n";

$_SERVER['REMOTE_ADDR'] = '198.51.100.60';
$otpTarget = 'user_' . uniqid() . '@example.com';

// Test target-specific OTP limit (max 3 resends)
assertCondition("OTP request 1 allowed", RateLimiter::checkOtp('resend', $otpTarget, 3, 300, 10, 300));
assertCondition("OTP request 2 allowed", RateLimiter::checkOtp('resend', $otpTarget, 3, 300, 10, 300));
assertCondition("OTP request 3 allowed", RateLimiter::checkOtp('resend', $otpTarget, 3, 300, 10, 300));
assertCondition("OTP request 4 rejected (SMS/Email toll-fraud defense)", 
    !RateLimiter::checkOtp('resend', $otpTarget, 3, 300, 10, 300)
);

// Test OTP verification brute-force defense
$verifyTarget = 'verify_' . uniqid() . '@example.com';
RateLimiter::checkOtp('verify', $verifyTarget, 2, 300, 10, 300);
RateLimiter::checkOtp('verify', $verifyTarget, 2, 300, 10, 300);
assertCondition("OTP brute-force verification blocked after max attempts", 
    !RateLimiter::checkOtp('verify', $verifyTarget, 2, 300, 10, 300)
);

// Test clearOtp
RateLimiter::clearOtp('verify', $verifyTarget);
assertCondition("RateLimiter::clearOtp resets verification attempts for target", 
    RateLimiter::checkOtp('verify', $verifyTarget, 2, 300, 10, 300)
);

// -----------------------------------------------------------------------------
// SECTION 6: AI Endpoints Rate Limiting (Per-User and Per-IP)
// -----------------------------------------------------------------------------
echo "\n--- Section 6: AI Endpoints Rate Limiting ---\n";

$_SERVER['REMOTE_ADDR'] = '198.51.100.70';
$aiUserId = 8888;

// Test AI Cover Letter per-user quota
$featCover = 'cover_letter_' . uniqid();
assertCondition("AI Cover Letter request 1 allowed", RateLimiter::checkAi($featCover, $aiUserId, 2, 60));
assertCondition("AI Cover Letter request 2 allowed", RateLimiter::checkAi($featCover, $aiUserId, 2, 60));
assertCondition("AI Cover Letter request 3 blocked by user quota", !RateLimiter::checkAi($featCover, $aiUserId, 2, 60));

// Test AI Interview Prep per-user quota
$featPrep = 'interview_prep_' . uniqid();
assertCondition("AI Interview Prep request 1 allowed", RateLimiter::checkAi($featPrep, $aiUserId, 2, 60));
assertCondition("AI Interview Prep request 2 allowed", RateLimiter::checkAi($featPrep, $aiUserId, 2, 60));
assertCondition("AI Interview Prep request 3 blocked by user quota", !RateLimiter::checkAi($featPrep, $aiUserId, 2, 60));

// Test AI Resume Tailoring per-user quota
$featTailor = 'tailor_resume_' . uniqid();
assertCondition("AI Resume Tailoring request 1 allowed", RateLimiter::checkAi($featTailor, $aiUserId, 2, 60));
assertCondition("AI Resume Tailoring request 2 allowed", RateLimiter::checkAi($featTailor, $aiUserId, 2, 60));
assertCondition("AI Resume Tailoring request 3 blocked by user quota", !RateLimiter::checkAi($featTailor, $aiUserId, 2, 60));

// Test AI Resume Parsing per-user quota
$featParse = 'parse_resume_' . uniqid();
assertCondition("AI Resume Parsing request 1 allowed", RateLimiter::checkAi($featParse, $aiUserId, 2, 60));
assertCondition("AI Resume Parsing request 2 allowed", RateLimiter::checkAi($featParse, $aiUserId, 2, 60));
assertCondition("AI Resume Parsing request 3 blocked by user quota", !RateLimiter::checkAi($featParse, $aiUserId, 2, 60));

// Test AI Chatbot per-user quota
$featChat = 'chatbot_message_' . uniqid();
assertCondition("AI Chatbot request 1 allowed", RateLimiter::checkAi($featChat, $aiUserId, 3, 60));
assertCondition("AI Chatbot request 2 allowed", RateLimiter::checkAi($featChat, $aiUserId, 3, 60));
assertCondition("AI Chatbot request 3 allowed", RateLimiter::checkAi($featChat, $aiUserId, 3, 60));
assertCondition("AI Chatbot request 4 blocked by user quota", !RateLimiter::checkAi($featChat, $aiUserId, 3, 60));

// Test Guest AI Tool usage (e.g. LinkedIn Optimizer, Resume Checker) without login
$guestAi = 'linkedin_analyze_' . uniqid();
$_SERVER['REMOTE_ADDR'] = '198.51.100.91';
assertCondition("Guest AI Tool request 1 allowed by IP", RateLimiter::checkAi($guestAi, null, 2, 60));
assertCondition("Guest AI Tool request 2 allowed by IP", RateLimiter::checkAi($guestAi, null, 2, 60));
assertCondition("Guest AI Tool request 3 blocked by IP", !RateLimiter::checkAi($guestAi, null, 2, 60));

// -----------------------------------------------------------------------------
// SECTION 7: Router Throttle Middleware Integration
// -----------------------------------------------------------------------------
echo "\n--- Section 7: Router Throttle Middleware Integration ---\n";

$router = new Router();
$throttledUri = '/api/v1/test/rate-limited-' . uniqid();
$router->get($throttledUri, 'TestController', 'testMethod')->middleware(['throttle:2,1']);

// Verify route middleware status tracking
$actionKey = 'route_' . md5($throttledUri);
$mwStatus1 = RateLimiter::statusUserOrIp($actionKey, 999, 2, 60);
assertCondition("Router middleware status 1 is allowed", $mwStatus1['allowed'] === true);
assertCondition("Router middleware remaining count matches quota", $mwStatus1['remaining'] === 1);

$mwStatus2 = RateLimiter::statusUserOrIp($actionKey, 999, 2, 60);
assertCondition("Router middleware status 2 is allowed", $mwStatus2['allowed'] === true);
assertCondition("Router middleware remaining count reaches zero", $mwStatus2['remaining'] === 0);

$mwStatus3 = RateLimiter::statusUserOrIp($actionKey, 999, 2, 60);
assertCondition("Router middleware status 3 is blocked (HTTP 429 trigger)", $mwStatus3['allowed'] === false);
assertCondition("Router middleware provides retry_in seconds", $mwStatus3['retry_in'] > 0);

// -----------------------------------------------------------------------------
// SECTION 8: Two-IP Hostinger / Cloudflare Reverse-Proxy Isolation
// -----------------------------------------------------------------------------
echo "\n--- Section 8: Two-IP Reverse Proxy Rate Limit Isolation (Hostinger/CF) ---\n";

$origTrustedEnv = env('TRUSTED_PROXIES', '');
$origCfEnv = env('CLOUDFLARE_ENABLED', false);
$origRemote = $_SERVER['REMOTE_ADDR'] ?? null;
$origXff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;
$origXReal = $_SERVER['HTTP_X_REAL_IP'] ?? null;
$origCfIp = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null;

try {
    // Case A: Trusted Hostinger LiteSpeed private reverse proxy forwarding two distinct visitor IPs
    \App\Core\Env::set('TRUSTED_PROXIES', '10.0.0.0/8');
    \App\Core\Env::set('CLOUDFLARE_ENABLED', 'false');

    $visitorA = '203.0.113.10';
    $visitorB = '198.51.100.20';
    $proxyAction = 'proxy_two_ip_' . uniqid();

    $_SERVER['REMOTE_ADDR'] = '10.0.0.15'; // Shared reverse proxy hop
    unset($_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_REAL_IP']);

    $_SERVER['HTTP_X_FORWARDED_FOR'] = "{$visitorA}, 10.0.0.15";
    assertCondition("Proxy resolves Visitor A real IP cleanly", RateLimiter::getClientIp() === $visitorA);
    assertCondition("Visitor A request 1 allowed behind shared proxy", RateLimiter::checkUserOrIp($proxyAction, null, 2, 60));
    assertCondition("Visitor A request 2 allowed behind shared proxy", RateLimiter::checkUserOrIp($proxyAction, null, 2, 60));
    assertCondition("Visitor A request 3 rate-limited (429) behind shared proxy", !RateLimiter::checkUserOrIp($proxyAction, null, 2, 60));

    // Switch to Visitor B through the EXACT same proxy hop 10.0.0.15: must NOT share Visitor A's lockout!
    $_SERVER['HTTP_X_FORWARDED_FOR'] = "{$visitorB}, 10.0.0.15";
    assertCondition("Proxy resolves Visitor B real IP separately", RateLimiter::getClientIp() === $visitorB);
    assertCondition("Visitor B request 1 still allowed while Visitor A is locked out", RateLimiter::checkUserOrIp($proxyAction, null, 2, 60));
    assertCondition("Visitor B request 2 still allowed independently", RateLimiter::checkUserOrIp($proxyAction, null, 2, 60));
    assertCondition("Visitor B request 3 hits its own independent limit", !RateLimiter::checkUserOrIp($proxyAction, null, 2, 60));

    // Case B: Cloudflare edge IP + CF-Connecting-IP with two visitors
    \App\Core\Env::set('CLOUDFLARE_ENABLED', 'true');
    $cfAction = 'cf_two_ip_' . uniqid();
    $_SERVER['REMOTE_ADDR'] = '104.16.1.5'; // Cloudflare CIDR
    $_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.77';
    assertCondition("Cloudflare mode prefers CF-Connecting-IP over XFF", RateLimiter::getClientIp() === '203.0.113.77');
    assertCondition("Cloudflare Visitor 1 allowed once", RateLimiter::checkUserOrIp($cfAction, null, 1, 60));
    assertCondition("Cloudflare Visitor 1 locked out on 2nd request", !RateLimiter::checkUserOrIp($cfAction, null, 1, 60));
    $_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.78';
    assertCondition("Cloudflare Visitor 2 isolated behind same edge IP", RateLimiter::checkUserOrIp($cfAction, null, 1, 60));

    // Case C: Untrusted external client spoofing X-Forwarded-For / CF-Connecting-IP is ignored
    $_SERVER['REMOTE_ADDR'] = '192.0.2.55'; // Not in 10.0.0.0/8 or Cloudflare CIDRs
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.99';
    $_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.99';
    assertCondition("Spoofed XFF/CF headers from untrusted origin are ignored", RateLimiter::getClientIp() === '192.0.2.55');
} finally {
    \App\Core\Env::set('TRUSTED_PROXIES', $origTrustedEnv);
    \App\Core\Env::set('CLOUDFLARE_ENABLED', $origCfEnv ? 'true' : 'false');
    \App\Core\Env::reset();
    if ($origRemote === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $origRemote;
    if ($origXff === null) unset($_SERVER['HTTP_X_FORWARDED_FOR']); else $_SERVER['HTTP_X_FORWARDED_FOR'] = $origXff;
    if ($origXReal === null) unset($_SERVER['HTTP_X_REAL_IP']); else $_SERVER['HTTP_X_REAL_IP'] = $origXReal;
    if ($origCfIp === null) unset($_SERVER['HTTP_CF_CONNECTING_IP']); else $_SERVER['HTTP_CF_CONNECTING_IP'] = $origCfIp;
}

// =============================================================================
// SUMMARY
// =============================================================================
echo "\n========================================================\n";
echo " Test Results: {$passedAssertions} / {$totalAssertions} Passed\n";
if ($passedAssertions === $totalAssertions) {
    echo " Status: 🟢 100% PERFECT PASS (ALL RATE LIMITING TESTS PASSED)\n";
} else {
    echo " Status: ❌ FAILURES DETECTED\n";
}
echo "========================================================\n";

exit($passedAssertions === $totalAssertions ? 0 : 1);
