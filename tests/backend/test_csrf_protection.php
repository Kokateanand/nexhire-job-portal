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

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/JWTService.php';
require_once __DIR__ . '/../../app/Core/Router.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Controllers/Api/BaseApiController.php';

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
// Section 3: BaseApiController Cookie Auth & CSRF Validation Runtime
// =================================================================
echo "\n3. Testing BaseApiController Runtime CSRF Validation & Exemptions...\n";

class TestApiCsrfHarness extends \App\Controllers\Api\BaseApiController {
    public function __construct() {
        // Skip header emission in CLI unit harness
    }
    public function probeCookieAuthenticated(): bool {
        return $this->isCookieAuthenticated();
    }
    public function probeValidateCsrf(): bool {
        return $this->validateCsrf();
    }
}

$apiHarness = new TestApiCsrfHarness();
Session::start();
$unitToken = Session::csrfToken();

$_COOKIE['nexhire_jwt'] = 'cookie-token-present';
unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
assertCsrfTest(
    $apiHarness->probeCookieAuthenticated() === true,
    "BaseApiController detects ambient cookie authentication when Bearer header is absent"
);

$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer explicit_api_token_123';
assertCsrfTest(
    $apiHarness->probeCookieAuthenticated() === false,
    "BaseApiController exempts explicit Authorization: Bearer header from cookie CSRF classification"
);
unset($_SERVER['HTTP_AUTHORIZATION'], $_COOKIE['nexhire_jwt']);

$_SERVER['HTTP_X_CSRF_TOKEN'] = $unitToken;
assertCsrfTest(
    $apiHarness->probeValidateCsrf() === true,
    "BaseApiController::validateCsrf() accepts valid HTTP_X_CSRF_TOKEN"
);
$_SERVER['HTTP_X_CSRF_TOKEN'] = 'forged_token_abc';
assertCsrfTest(
    $apiHarness->probeValidateCsrf() === false,
    "BaseApiController::validateCsrf() rejects invalid HTTP_X_CSRF_TOKEN"
);
unset($_SERVER['HTTP_X_CSRF_TOKEN']);

$_SERVER['HTTP_X_XSRF_TOKEN'] = $unitToken;
assertCsrfTest(
    $apiHarness->probeValidateCsrf() === true,
    "BaseApiController::validateCsrf() accepts valid HTTP_X_XSRF_TOKEN"
);
unset($_SERVER['HTTP_X_XSRF_TOKEN']);
Session::logout();

// =================================================================
// Section 4: Live HTTP Server Multi-Channel CSRF, Layouts & Forms
// =================================================================
echo "\n4. Testing Live HTTP CSRF Enforcement, Multi-Channel Acceptance & Rendered Forms...\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$serverUrl = $serverInfo['baseUrl'];

$cookieJar = sys_get_temp_dir() . '/nexhire_csrf_jar_' . bin2hex(random_bytes(4)) . '.txt';
register_shutdown_function(static function () use ($cookieJar): void {
    @unlink($cookieJar);
});

$httpCall = static function (string $path, string $method = 'GET', $body = null, array $headers = [], ?string $jar = null) use ($serverUrl): array {
    $ch = curl_init("{$serverUrl}{$path}");
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($jar !== null) {
        $opts[CURLOPT_COOKIEJAR] = $jar;
        $opts[CURLOPT_COOKIEFILE] = $jar;
    }
    if ($method !== 'GET') {
        $opts[CURLOPT_CUSTOMREQUEST] = $method;
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
    }
    if (!empty($headers)) {
        $opts[CURLOPT_HTTPHEADER] = $headers;
    }
    curl_setopt_array($ch, $opts);
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'code'    => $code,
        'headers' => substr($raw, 0, $hSize),
        'body'    => substr($raw, $hSize),
    ];
};

// 4a: GET /login emits session/XSRF cookies and rendered CSRF meta + hidden form token
$loginPage = $httpCall('/login', 'GET', null, [], $cookieJar);
assertCsrfTest(
    stripos($loginPage['headers'], 'XSRF-TOKEN') !== false || stripos($loginPage['headers'], 'nexhire_session') !== false,
    "Live HTTP GET /login establishes session security cookie & XSRF context"
);

$liveCsrfToken = '';
if (preg_match('/<meta\s+name=["\']csrf-token["\']\s+content=["\']([a-f0-9]{64})["\']/i', $loginPage['body'], $mMeta)) {
    $liveCsrfToken = $mMeta[1];
}
assertCsrfTest(
    $liveCsrfToken !== '',
    "Rendered auth layout (/login) outputs valid 64-hex <meta name=\"csrf-token\">",
    "Token len: " . strlen($liveCsrfToken)
);

// Extract XSRF-TOKEN cookie from cookie jar to verify header match
$jarContent = file_exists($cookieJar) ? (string)file_get_contents($cookieJar) : '';
$xsrfCookieToken = '';
if (preg_match('/XSRF-TOKEN\s+([a-f0-9]{64})/i', $jarContent, $mXsrf)) {
    $xsrfCookieToken = $mXsrf[1];
}

// 4b: POST without CSRF token blocked with 419 and renders 419 error page
$noCsrfHtml = $httpCall('/login', 'POST', http_build_query(['email' => 'victim@example.com', 'password' => 'secret123']), ['Accept: text/html']);
assertCsrfTest(
    $noCsrfHtml['code'] === 419 || $noCsrfHtml['code'] === 403,
    "Live state-changing POST /login without CSRF token is blocked (HTTP {$noCsrfHtml['code']})"
);
assertCsrfTest(
    $noCsrfHtml['code'] === 419 && (stripos($noCsrfHtml['body'], '419') !== false || stripos($noCsrfHtml['body'], 'expired') !== false),
    "Blocked HTML POST renders dedicated 419 error page response"
);

// 4c: POST with forged CSRF token blocked with 419
$fakeCsrfHtml = $httpCall('/login', 'POST', http_build_query(['email' => 'victim@example.com', 'password' => 'secret123', '_csrf_token' => 'fake_csrf_attack_token_1234567890']), ['Accept: text/html'], $cookieJar);
assertCsrfTest(
    $fakeCsrfHtml['code'] === 419 || $fakeCsrfHtml['code'] === 403,
    "Live POST /login with forged _csrf_token is blocked (HTTP {$fakeCsrfHtml['code']})"
);

// 4d: Verify all state-changing HTTP methods (POST, PUT, DELETE, _method=DELETE override) fail with 419 under cookie auth without CSRF
$db = getDB();
$recruiter = $db->query("SELECT id, email, full_name FROM users WHERE role = 'recruiter' AND status = 'active' LIMIT 1")->fetch();
$recruiterJwt = $recruiter ? \App\Core\JWTService::generate(['sub' => (int)$recruiter['id'], 'role' => 'recruiter', 'email' => $recruiter['email'], 'full_name' => $recruiter['full_name']], 3600) : '';
$seeker = $db->query("SELECT id, email, full_name FROM users WHERE role = 'jobseeker' AND status = 'active' LIMIT 1")->fetch();
$seekerJwt = $seeker ? \App\Core\JWTService::generate(['sub' => (int)$seeker['id'], 'role' => 'jobseeker', 'email' => $seeker['email'], 'full_name' => $seeker['full_name']], 3600) : '';
$admin = $db->query("SELECT id, email, full_name FROM users WHERE role = 'admin' AND status = 'active' AND two_factor_enabled = 1 LIMIT 1")->fetch();
$adminJwt = $admin ? \App\Core\JWTService::generate(['sub' => (int)$admin['id'], 'role' => 'admin', 'email' => $admin['email'], 'full_name' => $admin['full_name']], 3600) : '';

foreach (['PUT', 'DELETE'] as $verb) {
    $verbRes = $httpCall('/api/v1/jobs/1', $verb, '{}', ['Accept: application/json', 'Content-Type: application/json', "Cookie: nexhire_jwt={$recruiterJwt}"], null);
    assertCsrfTest(
        $verbRes['code'] === 419,
        "Cookie-authenticated {$verb} /api/v1/jobs/1 without CSRF is rejected with HTTP 419 (got {$verbRes['code']})"
    );
}
$spoofMethodRes = $httpCall('/api/v1/jobs/1', 'POST', http_build_query(['_method' => 'DELETE']), ['Accept: application/json', "Cookie: nexhire_jwt={$recruiterJwt}"], null);
assertCsrfTest(
    $spoofMethodRes['code'] === 419,
    "Method-override POST (_method=DELETE) on /api/v1/jobs/1 without CSRF rejected with HTTP 419 (got {$spoofMethodRes['code']})"
);

// 4e: Multi-channel valid CSRF acceptance over live HTTP (POST body, X-CSRF-TOKEN, X-XSRF-TOKEN, JSON payload)
$postBodyValid = $httpCall(
    '/api/ads/click/1',
    'POST',
    http_build_query(['_csrf_token' => $liveCsrfToken]),
    ['Accept: application/json'],
    $cookieJar
);
assertCsrfTest(
    $postBodyValid['code'] !== 419,
    "POST form field _csrf_token passes Router CSRF check over live HTTP (HTTP {$postBodyValid['code']})"
);

$headerCsrfValid = $httpCall(
    '/api/ads/click/1',
    'POST',
    '',
    ['Accept: application/json', 'X-CSRF-TOKEN: ' . $liveCsrfToken],
    $cookieJar
);
assertCsrfTest(
    $headerCsrfValid['code'] !== 419,
    "HTTP header X-CSRF-TOKEN passes Router CSRF check over live HTTP (HTTP {$headerCsrfValid['code']})"
);

$xsrfHeaderToken = $xsrfCookieToken ?: $liveCsrfToken;
$headerXsrfValid = $httpCall(
    '/api/ads/impression/1',
    'POST',
    '',
    ['Accept: application/json', 'X-XSRF-TOKEN: ' . $xsrfHeaderToken],
    $cookieJar
);
assertCsrfTest(
    $headerXsrfValid['code'] !== 419,
    "HTTP header X-XSRF-TOKEN passes Router CSRF check over live HTTP (HTTP {$headerXsrfValid['code']})"
);

$jsonBodyValid = $httpCall(
    '/api/ads/click/1',
    'POST',
    json_encode(['_csrf_token' => $liveCsrfToken]),
    ['Accept: application/json', 'Content-Type: application/json'],
    $cookieJar
);
assertCsrfTest(
    $jsonBodyValid['code'] !== 419,
    "JSON payload _csrf_token passes Router CSRF check over live HTTP (HTTP {$jsonBodyValid['code']})"
);

// 4f: Cookie-authenticated API request rejects missing CSRF with 419 + CSRF_MISMATCH
$cookieApiReject = $httpCall('/api/ads/click/1', 'POST', '{}', ['Accept: application/json', 'Content-Type: application/json'], $cookieJar);
$cookieApiJson = json_decode($cookieApiReject['body'], true);
assertCsrfTest(
    $cookieApiReject['code'] === 419 && (($cookieApiJson['error_code'] ?? '') === 'CSRF_MISMATCH'),
    "Cookie-authenticated API POST without CSRF returns HTTP 419 CSRF_MISMATCH (got HTTP {$cookieApiReject['code']})"
);

// 4g: Pure Authorization: Bearer API request (no cookies) exempt from CSRF
$bearerApiRes = $httpCall('/api/v1/jobs/1/apply', 'POST', json_encode(['cover_letter' => 'Test']), [
    'Accept: application/json',
    'Content-Type: application/json',
    'Authorization: Bearer ' . $seekerJwt,
], null);
assertCsrfTest(
    $bearerApiRes['code'] !== 419 && $bearerApiRes['code'] !== 404,
    "Pure Bearer-header API POST /api/v1/jobs/1/apply without cookies bypasses CSRF requirement (HTTP {$bearerApiRes['code']})"
);

// 4h: Webhook & Ad GET exemptions and Ad POST protection
$respWebhook = $httpCall('/webhook/stripe', 'POST', json_encode(['type' => 'test']), ['Content-Type: application/json', 'Stripe-Signature: t=123,v1=fake']);
assertCsrfTest(
    $respWebhook['code'] !== 419 && $respWebhook['code'] !== 404,
    "Live webhook POST /webhook/stripe is exempt from CSRF token requirements (Got HTTP {$respWebhook['code']}, not 419/404)"
);

$respAdClick = $httpCall('/ads/click/1', 'GET');
assertCsrfTest(
    $respAdClick['code'] !== 419,
    "Live public ad click redirect GET /ads/click/1 is exempt from CSRF (Got HTTP {$respAdClick['code']})"
);

foreach (['/api/ads/click/1', '/api/ads/impression/1'] as $adPostRoute) {
    $adPostRes = $httpCall($adPostRoute, 'POST', '', ['Accept: application/json']);
    assertCsrfTest(
        $adPostRes['code'] === 419,
        "Live POST {$adPostRoute} without CSRF token is rejected with HTTP 419 (Got HTTP {$adPostRes['code']})"
    );
}

// 4i: Live rendered HTML layouts & POST forms CSRF audit across Public, Auth, Seeker & Admin pages
$renderedPagesToCheck = [
    ['path' => '/', 'headers' => []],
    ['path' => '/jobs', 'headers' => []],
    ['path' => '/contact', 'headers' => []],
    ['path' => '/login', 'headers' => []],
    ['path' => '/register', 'headers' => []],
    ['path' => '/forgot-password', 'headers' => []],
    ['path' => '/seeker/profile', 'headers' => ["Authorization: Bearer {$seekerJwt}"]],
    ['path' => '/seeker/settings', 'headers' => ["Authorization: Bearer {$seekerJwt}"]],
    ['path' => '/admin/users', 'headers' => ["Authorization: Bearer {$adminJwt}"]],
    ['path' => '/admin/customization', 'headers' => ["Authorization: Bearer {$adminJwt}"]],
];

$missingMetaPages = [];
$unprotectedLiveForms = [];
$inspectedLiveForms = 0;

foreach ($renderedPagesToCheck as $pageSpec) {
    $res = $httpCall($pageSpec['path'], 'GET', null, $pageSpec['headers'], $cookieJar);
    if ($res['code'] !== 200) {
        $missingMetaPages[] = "{$pageSpec['path']} (HTTP {$res['code']})";
        continue;
    }
    if (!preg_match('/<meta\s+name=["\']csrf-token["\']\s+content=["\'][a-f0-9]{64}["\']/i', $res['body'])) {
        $missingMetaPages[] = $pageSpec['path'];
    }
    if (preg_match_all('/<form\b[^>]*>(.*?)<\/form>/is', $res['body'], $fMatches)) {
        foreach ($fMatches[0] as $formHtml) {
            if (!preg_match('/method\s*=\s*["\']POST["\']/i', $formHtml)) {
                continue;
            }
            $inspectedLiveForms++;
            $hasInputToken = preg_match('/name\s*=\s*["\'](_csrf_token|csrf_token|_token)["\'][^>]*value\s*=\s*["\'][a-f0-9]{64}["\']/i', $formHtml)
                || preg_match('/value\s*=\s*["\'][a-f0-9]{64}["\'][^>]*name\s*=\s*["\'](_csrf_token|csrf_token|_token)["\']/i', $formHtml);
            if (!$hasInputToken) {
                $unprotectedLiveForms[] = $pageSpec['path'];
            }
        }
    }
}

assertCsrfTest(
    empty($missingMetaPages),
    "All rendered HTTP public/auth/dashboard layouts emit 64-hex <meta name=\"csrf-token\">",
    implode(', ', $missingMetaPages)
);
assertCsrfTest(
    $inspectedLiveForms >= 5 && empty($unprotectedLiveForms),
    "All {$inspectedLiveForms} rendered POST forms across live pages contain populated 64-hex CSRF tokens",
    implode(', ', $unprotectedLiveForms)
);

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
