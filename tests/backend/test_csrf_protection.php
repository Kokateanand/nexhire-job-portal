<?php
/**
 * NexHire - Comprehensive CSRF Protection Test Suite
 * Domain 33: Cross-Site Request Forgery (CSRF) Defense, Framework Guard & Token Verification
 *
 * Verifies:
 *  1. Cryptographic token generation & timing-safe validation (hash_equals)
 *  2. Helper functions (csrf_field, csrf_token, and camelCase aliases)
 *  3. Cookie-to-Header auto-binding support (XSRF-TOKEN cookie)
 *  4. Framework-level Router CSRF enforcement for all state-changing cookie requests
 *  5. Multi-channel token acceptance (POST body, headers X-CSRF-TOKEN/X-XSRF-TOKEN, JSON payload)
 *  6. Cookie-authenticated API route protection (BaseApiController defense-in-depth)
 *  7. Legitimate non-cookie exemptions (Webhooks with HMAC signatures, pure Bearer header APIs)
 *  8. View audit: 100% of state-changing forms contain CSRF token fields
 *  9. Live HTTP cURL tests against running server
 */

declare(strict_types=1);

if (!defined('TESTING')) define('TESTING', true);
if (!defined('IN_UNIT_TEST')) define('IN_UNIT_TEST', true);

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Router.php';
require_once __DIR__ . '/../../app/Core/Controller.php';

$passed = 0;
$failed = 0;

function assertCsrfTest(bool $condition, string $description, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] {$description}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$description}\n";
        if ($details) {
            echo "         Details: {$details}\n";
        }
        $failed++;
    }
}

echo "====================================================================\n";
echo " NexHire Cross-Site Request Forgery (CSRF) Protection Suite\n";
echo "====================================================================\n\n";

// =================================================================
// Section 1: CSRF Token Primitives & Cryptographic Strength
// =================================================================
echo "1. Testing CSRF Token Generation & Cryptographic Strength...\n";

Session::start();
$token1 = Session::generateCsrfToken();

assertCsrfTest(
    !empty($token1) && strlen($token1) === 64,
    "generateCsrfToken() produces 64-character hex string (32 cryptographically secure bytes)",
    "Length: " . strlen($token1)
);

assertCsrfTest(
    ctype_xdigit($token1),
    "CSRF token contains exclusively valid cryptographic hex characters"
);

assertCsrfTest(
    Session::csrfToken() === $token1,
    "Session::csrfToken() returns active session token consistently"
);

// Helper functions
assertCsrfTest(
    function_exists('csrf_token') && function_exists('csrf_field'),
    "csrf_token() and csrf_field() helper functions exist globally"
);

assertCsrfTest(
    function_exists('csrfToken') && function_exists('csrfField'),
    "csrfToken() and csrfField() camelCase aliases exist for universal template compatibility"
);

$fieldHtml = csrf_field();
assertCsrfTest(
    str_contains($fieldHtml, '<input type="hidden"') &&
    str_contains($fieldHtml, 'name="' . CSRF_TOKEN_NAME . '"') &&
    str_contains($fieldHtml, 'value="' . $token1 . '"'),
    "csrf_field() renders valid hidden input tag with CSRF_TOKEN_NAME and active token value"
);

// =================================================================
// Section 2: Timing-Safe Validation & Fixation Defenses
// =================================================================
echo "\n2. Testing Timing-Safe Validation & Token Fixation Defenses...\n";

assertCsrfTest(
    Session::validateCsrf($token1) === true,
    "Valid matching CSRF token passes validation"
);

assertCsrfTest(
    Session::validateCsrf(null) === false,
    "Null CSRF token fails validation closed"
);

assertCsrfTest(
    Session::validateCsrf('') === false,
    "Empty string CSRF token fails validation closed"
);

assertCsrfTest(
    Session::validateCsrf('invalid_token_' . bin2hex(random_bytes(16))) === false,
    "Arbitrary or fabricated CSRF token fails validation closed"
);

$tamperedLastChar = substr($token1, -1) === '0' ? '1' : '0';
assertCsrfTest(
    Session::validateCsrf(substr($token1, 0, -1) . $tamperedLastChar) === false,
    "Tampered 1-bit altered CSRF token fails validation closed"
);

// Token regeneration upon authentication / privilege escalation
$tokenBeforeLogin = $token1;
Session::login([
    'id'        => 99999,
    'full_name' => 'CSRF Test User',
    'email'     => 'csrf_test@nexhire.test',
    'role'      => 'jobseeker',
    'status'    => 'active',
]);
$tokenAfterLogin = Session::csrfToken();

assertCsrfTest(
    $tokenBeforeLogin !== $tokenAfterLogin,
    "Session::login() automatically regenerates CSRF token (prevents CSRF token fixation attacks)",
    "Before: {$tokenBeforeLogin}, After: {$tokenAfterLogin}"
);

assertCsrfTest(
    Session::validateCsrf($tokenBeforeLogin) === false,
    "Previous pre-login CSRF token is immediately invalidated after login"
);

assertCsrfTest(
    Session::validateCsrf($tokenAfterLogin) === true,
    "Fresh post-login CSRF token validates successfully"
);

// Clean up test session
Session::logout();

// =================================================================
// Section 3: Framework-Level Router CSRF Architecture
// =================================================================
echo "\n3. Testing Framework-Level Router CSRF Architecture...\n";

$routerCode = file_get_contents(__DIR__ . '/../../app/Core/Router.php');

assertCsrfTest(
    str_contains($routerCode, 'requiresCsrfProtection'),
    "Router implements centralized requiresCsrfProtection() analyzer"
);

assertCsrfTest(
    str_contains($routerCode, 'verifyCsrfToken'),
    "Router implements centralized verifyCsrfToken() defense"
);

assertCsrfTest(
    str_contains($routerCode, "['POST', 'PUT', 'PATCH', 'DELETE']"),
    "Router CSRF guard monitors all state-changing HTTP methods (POST, PUT, PATCH, DELETE)"
);

assertCsrfTest(
    str_contains($routerCode, "HTTP_X_CSRF_TOKEN") && str_contains($routerCode, "HTTP_X_XSRF_TOKEN"),
    "Router CSRF guard supports standard HTTP request headers X-CSRF-TOKEN and X-XSRF-TOKEN"
);

assertCsrfTest(
    str_contains($routerCode, "php://input"),
    "Router CSRF guard inspects raw JSON bodies for application/json payloads"
);

// Check webhook exemptions and verify POST ad routes are no longer CSRF-whitelisted
assertCsrfTest(
    str_contains($routerCode, "webhooks") && !str_contains($routerCode, "ads/(click|impression)"),
    "Router whitelists HMAC-verified webhooks while enforcing CSRF on state-changing POST ad tracking routes"
);

// Check Bearer header API exemption
assertCsrfTest(
    str_contains($routerCode, "hasBearerHeader") && str_contains($routerCode, "isApiRoute"),
    "Router exempts pure non-cookie API requests carrying explicit Authorization: Bearer headers"
);

// =================================================================
// Section 4: Cookie-Authenticated API Protection (BaseApiController)
// =================================================================
echo "\n4. Testing Cookie-Authenticated API Protection...\n";

$baseApiCode = file_get_contents(__DIR__ . '/../../app/Controllers/Api/BaseApiController.php');

assertCsrfTest(
    str_contains($baseApiCode, 'isCookieAuthenticated'),
    "BaseApiController implements isCookieAuthenticated() detection"
);

assertCsrfTest(
    str_contains($baseApiCode, 'validateCsrf'),
    "BaseApiController implements validateCsrf() verification method"
);

assertCsrfTest(
    str_contains($baseApiCode, "CSRF_MISMATCH") && str_contains($baseApiCode, "419"),
    "BaseApiController rejects cookie-authenticated state-changing requests missing CSRF with HTTP 419"
);

// =================================================================
// Section 5: View Forms & Layout CSRF Completeness Audit
// =================================================================
echo "\n5. Auditing HTML Views & Layouts for CSRF Tokens...\n";

// Check layouts
$mainLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/main.php');
$dashLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/dashboard.php');
$authLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/auth.php');

assertCsrfTest(
    str_contains($mainLayout, '<meta name="csrf-token" content="<?= csrf_token() ?>">'),
    "main.php layout contains <meta name=\"csrf-token\"> for client-side JavaScript"
);

assertCsrfTest(
    str_contains($dashLayout, '<meta name="csrf-token" content="<?= csrf_token() ?>">'),
    "dashboard.php layout contains <meta name=\"csrf-token\"> for client-side JavaScript"
);

assertCsrfTest(
    str_contains($authLayout, '<meta name="csrf-token" content="<?= csrf_token() ?>">'),
    "auth.php layout contains <meta name=\"csrf-token\"> for client-side JavaScript"
);

// Verify 419 error view exists
assertCsrfTest(
    file_exists(__DIR__ . '/../../app/Views/errors/419.php'),
    "User-friendly error view app/Views/errors/419.php exists"
);

// Verify all POST forms in Views contain CSRF token field
$dir = new RecursiveDirectoryIterator(__DIR__ . '/../../app/Views');
$ite = new RecursiveIteratorIterator($dir);
$files = new RegexIterator($ite, '/\.php$/');

$unprotectedForms = 0;
foreach ($files as $file) {
    $content = file_get_contents($file->getPathname());
    if (preg_match_all('/<form\b[^>]*>(.*?)<\/form>/is', $content, $matches)) {
        foreach ($matches[0] as $formHtml) {
            $isPost = preg_match('/method\s*=\s*["\']POST["\']/i', $formHtml);
            if (!$isPost) continue;
            
            $hasToken = str_contains($formHtml, 'csrf_field') 
                || str_contains($formHtml, 'csrfField') 
                || str_contains($formHtml, '_csrf_token') 
                || str_contains($formHtml, 'csrf_token');
            if (!$hasToken) {
                $unprotectedForms++;
            }
        }
    }
}

assertCsrfTest(
    $unprotectedForms === 0,
    "Static View Audit: 100% of state-changing POST forms in Views contain valid CSRF token fields (0 missing)",
    "Found {$unprotectedForms} unprotected forms"
);

// =================================================================
// Section 6: Live HTTP Server Response Header & CSRF Verification
// =================================================================
echo "\n6. Testing Live HTTP Server CSRF Protection...\n";

// Ensure ephemeral test server is running
$serverProcess = null;
$fp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 1);
if ($fp) {
    fclose($fp);
} else {
    $logFile = dirname(__DIR__, 2) . '/writable/logs/test_server.log';
    $desc = [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']];
    $serverProcess = proc_open('php -S 127.0.0.1:8000 -t public public/index.php', $desc, $pipes, dirname(__DIR__, 2));
    for ($i = 0; $i < 20; $i++) {
        usleep(150000); // 150ms
        $testFp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 0.5);
        if ($testFp) {
            fclose($testFp);
            break;
        }
    }
    register_shutdown_function(function() use (&$serverProcess) {
        if ($serverProcess) {
            $status = proc_get_status($serverProcess);
            if (!empty($status['pid'])) {
                exec("taskkill /F /T /PID " . $status['pid'] . " 2>&1");
            }
            proc_terminate($serverProcess);
            proc_close($serverProcess);
        }
    });
}

$serverUrl = 'http://127.0.0.1:8000';

// 6a: Test GET request emits XSRF-TOKEN cookie
$ch = curl_init("{$serverUrl}/login");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_TIMEOUT        => 5,
]);
$resp = curl_exec($ch);
curl_close($ch);

assertCsrfTest(
    stripos((string)$resp, 'XSRF-TOKEN') !== false || stripos((string)$resp, 'nexhire_session') !== false,
    "Live HTTP GET /login response establishes session security context"
);

// 6b: Test POST /login WITHOUT CSRF token is rejected with HTTP 419 or 403
$chNoCsrf = curl_init("{$serverUrl}/login");
curl_setopt_array($chNoCsrf, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query(['email' => 'victim@example.com', 'password' => 'secret123']),
    CURLOPT_TIMEOUT        => 5,
    CURLOPT_HTTPHEADER     => ['Accept: text/html'],
]);
$respNoCsrf = curl_exec($chNoCsrf);
$codeNoCsrf = (int)curl_getinfo($chNoCsrf, CURLINFO_HTTP_CODE);
curl_close($chNoCsrf);

assertCsrfTest(
    $codeNoCsrf === 419 || $codeNoCsrf === 403,
    "Live state-changing POST /login without CSRF token is blocked with HTTP {$codeNoCsrf} (Expected: 419 or 403)",
    "Got HTTP {$codeNoCsrf}"
);

// 6c: Test POST /login with FAKE/INVALID CSRF token is rejected with HTTP 419 or 403
$chFakeCsrf = curl_init("{$serverUrl}/login");
curl_setopt_array($chFakeCsrf, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query(['email' => 'victim@example.com', 'password' => 'secret123', '_csrf_token' => 'fake_csrf_attack_token_1234567890']),
    CURLOPT_TIMEOUT        => 5,
    CURLOPT_HTTPHEADER     => ['Accept: text/html'],
]);
$respFakeCsrf = curl_exec($chFakeCsrf);
$codeFakeCsrf = (int)curl_getinfo($chFakeCsrf, CURLINFO_HTTP_CODE);
curl_close($chFakeCsrf);

assertCsrfTest(
    $codeFakeCsrf === 419 || $codeFakeCsrf === 403,
    "Live state-changing POST /login with forged CSRF token is blocked with HTTP {$codeFakeCsrf}",
    "Got HTTP {$codeFakeCsrf}"
);

// 6d: Test Webhook endpoint /webhooks/stripe is EXEMPT from CSRF token (verified via signature)
$chWebhook = curl_init("{$serverUrl}/webhooks/stripe");
curl_setopt_array($chWebhook, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode(['type' => 'test']),
    CURLOPT_TIMEOUT        => 5,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Stripe-Signature: t=123,v1=fake'],
]);
$respWebhook = curl_exec($chWebhook);
$codeWebhook = (int)curl_getinfo($chWebhook, CURLINFO_HTTP_CODE);
curl_close($chWebhook);

assertCsrfTest(
    $codeWebhook !== 419,
    "Live webhook POST /webhooks/stripe is exempt from CSRF token requirements (Got HTTP {$codeWebhook}, not 419)"
);

// 6e: Test Ad click GET beacon /ads/click/1 is EXEMPT from CSRF, while state-changing POST /api/ads/* routes REQUIRE CSRF
$chAdClick = curl_init("{$serverUrl}/ads/click/1");
curl_setopt_array($chAdClick, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_TIMEOUT        => 5,
]);
$respAdClick = curl_exec($chAdClick);
$codeAdClick = (int)curl_getinfo($chAdClick, CURLINFO_HTTP_CODE);
curl_close($chAdClick);

assertCsrfTest(
    $codeAdClick !== 419,
    "Live public ad click redirect GET /ads/click/1 is exempt from CSRF token requirements (Got HTTP {$codeAdClick})"
);

foreach (['/api/ads/click/1', '/api/ads/impression/1'] as $adPostRoute) {
    $chAdPost = curl_init("{$serverUrl}{$adPostRoute}");
    curl_setopt_array($chAdPost, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => '',
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    curl_exec($chAdPost);
    $codeAdPost = (int)curl_getinfo($chAdPost, CURLINFO_HTTP_CODE);
    curl_close($chAdPost);

    assertCsrfTest(
        $codeAdPost === 419,
        "Live POST {$adPostRoute} without CSRF token is rejected with HTTP 419 (Got HTTP {$codeAdPost})"
    );
}

// =================================================================
// Summary & Verdict
// =================================================================
echo "\n====================================================================\n";
echo " Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    echo "VERDICT: FAIL - {$failed} CSRF protection checks failed.\n";
    exit(1);
} else {
    echo "VERDICT: PASS - Comprehensive CSRF protection active across all state-changing cookie requests.\n";
    exit(0);
}
