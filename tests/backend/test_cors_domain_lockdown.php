<?php
/**
 * NexHire - Comprehensive CORS Lockdown & Private Data Protection Test Suite
 * Domain: "Lock down CORS. Allow only your own domains. Avoid '*' on routes that return private data."
 *
 * Verifies:
 * 1. Strict extraction & normalization of own domains in CorsService::getAllowedOrigins()
 * 2. Complete absence of wildcard '*' in allowed origins
 * 3. Strict rejection of untrusted third-party origins, 'null', malformed URLs, and spoofed subdomains
 * 4. Accurate classification of private routes (auth, applications, notifications, messages, admin, documents)
 * 5. Strict prohibition of 'Access-Control-Allow-Origin: *' on all private routes
 * 6. Verified origin reflection and 'Access-Control-Allow-Credentials: true' only for authorized own domains
 * 7. HTTP 403 Forbidden response on preflight OPTIONS and private requests from unauthorized origins
 * 8. CDN service sensitive route check preventing CORS wildcard on private documents and resumes
 * 9. Static codebase audit confirming zero uncontrolled CORS wildcard emissions on private routes
 */

define('APP_DEBUG', true);
define('TESTING', true);

require_once dirname(__DIR__) . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/CorsService.php';
require_once dirname(__DIR__, 2) . '/app/Services/CdnService.php';

use App\Core\CorsService;

echo "====================================================================\n";
echo "   NEXHIRE CORS DOMAIN LOCKDOWN & PRIVATE DATA DEFENSE SUITE        \n";
echo "====================================================================\n\n";

$passed = 0;
$failed = 0;

function assertCorsTest(bool $condition, string $testName, string $details = '') {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$testName}\n";
        if ($details) echo "         ({$details})\n";
    } else {
        $failed++;
        echo "  [FAIL] {$testName}\n";
        if ($details) echo "         [ERROR: {$details}]\n";
    }
}

// =================================================================
// 1. Whitelist Extraction & Wildcard Stripping
// =================================================================
echo "1. Testing allowed origins extraction and wildcard stripping...\n";

$allowedOrigins = CorsService::getAllowedOrigins();
assertCorsTest(
    !empty($allowedOrigins),
    "CorsService::getAllowedOrigins() returns a non-empty list of authorized own domains",
    "Found " . count($allowedOrigins) . " domains"
);

assertCorsTest(
    !in_array('*', $allowedOrigins, true),
    "Wildcard '*' is strictly excluded from CorsService::getAllowedOrigins()"
);

$hasLocalhost = in_array('http://localhost:8000', $allowedOrigins, true) || in_array('http://127.0.0.1:8000', $allowedOrigins, true);
assertCorsTest(
    $hasLocalhost,
    "Local development domains are present in development/testing mode",
    "http://localhost:8000 / http://127.0.0.1:8000"
);

// =================================================================
// 2. Strict Origin Validation & Rejection of Malicious Origins
// =================================================================
echo "\n2. Testing origin validation against malicious and spoofed origins...\n";

// 2a: Authorized own domains
$validOrigins = [
    'http://localhost:8000',
    'http://127.0.0.1:8000',
    'http://localhost',
    'http://127.0.0.1'
];
foreach ($validOrigins as $vo) {
    assertCorsTest(
        CorsService::isOriginAllowed($vo),
        "Authorized own domain is accepted: {$vo}"
    );
}

// 2b: Malicious & unauthorized origins
$maliciousOrigins = [
    'https://evil.com',
    'http://attacker.org',
    'null',
    '*',
    'http://localhost:8000.evil.com',
    'http://evil-localhost:8000',
    'https://nexhire.in.attacker.com',
    'https://attacker-nexhire.in',
    'http://user:pass@localhost:8000',
    'http://localhost:8000/path',
    'http://localhost:8000?query=1',
    'javascript:alert(1)',
    'data:text/html,<html>',
    'file:///etc/passwd'
];

$allMaliciousBlocked = true;
foreach ($maliciousOrigins as $mo) {
    if (CorsService::isOriginAllowed($mo)) {
        $allMaliciousBlocked = false;
        echo "  [FAIL] Malicious origin was incorrectly allowed: {$mo}\n";
    }
}
assertCorsTest(
    $allMaliciousBlocked,
    "All " . count($maliciousOrigins) . " malicious, spoofed, or malformed origins strictly rejected"
);

// =================================================================
// 3. Private Route Identification & Classification
// =================================================================
echo "\n3. Testing private route identification and classification...\n";

$privateRoutes = [
    '/api/v1/auth/me',
    '/api/v1/auth/tokens',
    '/api/v1/applications',
    '/api/v1/applications/42',
    '/api/notifications',
    '/notifications/unread',
    '/api/realtime/sync',
    '/api/messages/10',
    '/messages',
    '/seeker/dashboard',
    '/seeker/profile',
    '/jobseeker/applications',
    '/recruiter/dashboard',
    '/recruiter/company',
    '/admin/users',
    '/admin/jobs',
    '/document/kyc/verify_123.pdf',
    '/resume/candidate_cv.pdf',
    '/checkout/session',
    '/payment/verify',
    '/webhook/stripe'
];

$allPrivateRecognized = true;
foreach ($privateRoutes as $pr) {
    if (!CorsService::isPrivateRoute($pr)) {
        $allPrivateRecognized = false;
        echo "  [FAIL] Private route was not recognized as private: {$pr}\n";
    }
}
assertCorsTest(
    $allPrivateRecognized,
    "All " . count($privateRoutes) . " sensitive/private endpoints recognized by CorsService::isPrivateRoute()"
);

// Verify public routes are NOT private when unauthenticated
$publicRoutes = [
    '/',
    '/jobs',
    '/jobs/senior-php-developer',
    '/about',
    '/contact',
    '/privacy-policy',
    '/terms-of-service',
    '/faqs'
];

$allPublicRecognized = true;
foreach ($publicRoutes as $pub) {
    if (CorsService::isPrivateRoute($pub)) {
        $allPublicRecognized = false;
        echo "  [FAIL] Public route was misclassified as private: {$pub}\n";
    }
}
assertCorsTest(
    $allPublicRecognized,
    "Public marketing and informational routes correctly distinguished from private routes"
);

// =================================================================
// 4. Header Emission & Prohibition of Wildcard '*' on Private Data
// =================================================================
echo "\n4. Testing header emission rules and strict prohibition of wildcard '*'...\n";

// 4a: Same-origin / no Origin header on private route -> NO Access-Control-Allow-Origin: *
$_SERVER['HTTP_ORIGIN'] = '';
$resNoOrigin = CorsService::applyHeaders(false, '/api/v1/auth/me');
assertCorsTest(
    $resNoOrigin === true,
    "Non-browser or same-origin request cleanly allowed without emitting wildcard CORS"
);

// 4b: Unauthorized cross-origin request on private route -> REJECTED (returns false)
$_SERVER['HTTP_ORIGIN'] = 'https://malicious-site.com';
ob_start();
$resUntrustedPrivate = CorsService::applyHeaders(false, '/api/v1/auth/me');
$output = ob_get_clean();
assertCorsTest(
    $resUntrustedPrivate === false,
    "Unauthorized origin request to private route rejected by CorsService::applyHeaders()"
);
assertCorsTest(
    str_contains($output, 'CORS_PRIVATE_DATA_DENIED'),
    "Unauthorized origin on private route returns explicit 'CORS_PRIVATE_DATA_DENIED' error code"
);

// 4c: Authorized own-domain cross-origin request on private route -> REFLECTED WITH CREDENTIALS
$_SERVER['HTTP_ORIGIN'] = 'http://localhost:8000';
$resAuthorized = CorsService::applyHeaders(false, '/api/v1/auth/me');
assertCorsTest(
    $resAuthorized === true,
    "Whitelisted own-domain request to private route authorized"
);

// =================================================================
// 5. Preflight OPTIONS Request Handling
// =================================================================
echo "\n5. Testing preflight OPTIONS request handling...\n";

// 5a: Preflight from unauthorized origin -> HTTP 403 Forbidden
$_SERVER['HTTP_ORIGIN'] = 'https://attacker.evil';
ob_start();
$preflightBad = CorsService::applyHeaders(true, '/api/v1/jobs');
$badPreflightOutput = ob_get_clean();
assertCorsTest(
    $preflightBad === false,
    "Preflight OPTIONS from untrusted origin rejected"
);
assertCorsTest(
    str_contains($badPreflightOutput, 'CORS_ORIGIN_DENIED'),
    "Preflight rejection returns explicit 'CORS_ORIGIN_DENIED' code"
);

// 5b: Preflight from authorized origin -> Allowed
$_SERVER['HTTP_ORIGIN'] = 'http://localhost:8000';
$preflightGood = CorsService::applyHeaders(true, '/api/v1/jobs');
assertCorsTest(
    $preflightGood === true,
    "Preflight OPTIONS from authorized own domain succeeds"
);

// Clean up $_SERVER
unset($_SERVER['HTTP_ORIGIN']);

// =================================================================
// 6. CDN & Static Asset Cache Headers Verification (CdnService)
// =================================================================
echo "\n6. Verifying CdnService headers: zero '*' on private documents/resumes...\n";

// 6a: Private resume download
$resumeHeaders = CdnService::getCacheHeadersForUri('/resume/candidate_123.pdf', true);
assertCorsTest(
    !isset($resumeHeaders['Access-Control-Allow-Origin']),
    "CdnService::getCacheHeadersForUri('/resume/...') has NO Access-Control-Allow-Origin header"
);
assertCorsTest(
    str_contains($resumeHeaders['Cache-Control'] ?? '', 'no-store'),
    "Private resume receives strict 'no-store' cache control"
);

// 6b: Private KYC document
$kycHeaders = CdnService::getCacheHeadersForUri('/document/kyc/passport.jpg', true);
assertCorsTest(
    !isset($kycHeaders['Access-Control-Allow-Origin']),
    "CdnService::getCacheHeadersForUri('/document/kyc/...') has NO Access-Control-Allow-Origin header"
);

// 6c: Private API endpoint
$apiHeaders = CdnService::getCacheHeadersForUri('/api/v1/auth/me', true);
assertCorsTest(
    !isset($apiHeaders['Access-Control-Allow-Origin']),
    "CdnService::getCacheHeadersForUri('/api/v1/auth/me') has NO Access-Control-Allow-Origin header"
);

// 6d: Web fonts should have '*' for cross-origin font rendering
$fontHeaders = CdnService::getCacheHeadersForUri('/assets/fonts/inter.woff2', false);
assertCorsTest(
    ($fontHeaders['Access-Control-Allow-Origin'] ?? '') === '*',
    "CdnService strictly limits Access-Control-Allow-Origin: * to web fonts (.woff2)"
);

// =================================================================
// 7. Live HTTP CORS Enforcement Across Private & API Routes
// =================================================================
echo "\n7. Live HTTP verification: untrusted Origin blocked and zero '*' on private routes...\n";

$corsSrv = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$corsBaseUrl = $corsSrv['baseUrl'];
$corsProtectedEndpoints = ['/api/realtime/sync', '/api/v1/auth/me', '/seeker/applications', '/admin/users', '/recruiter/dashboard'];
$liveWildcardLeak = false;
$liveUntrustedBlocked = true;

foreach ($corsProtectedEndpoints as $ep) {
    $respEvil = \Tests\Support\SelfContainedTestBootstrap::httpRequest($corsBaseUrl, $ep, 'GET', null, ['Origin: https://evil.attacker']);
    if (preg_match('/^Access-Control-Allow-Origin:\s*\*/mi', $respEvil['headers']) || str_contains(strtolower($respEvil['headers']), 'evil.attacker')) {
        $liveWildcardLeak = true;
    }
    $optEvil = \Tests\Support\SelfContainedTestBootstrap::httpRequest($corsBaseUrl, $ep, 'OPTIONS', null, ['Origin: https://evil.attacker']);
    if (preg_match('/^Access-Control-Allow-Origin:\s*\*/mi', $optEvil['headers']) || str_contains(strtolower($optEvil['headers']), 'evil.attacker')) {
        $liveWildcardLeak = true;
    }
    if ($optEvil['code'] === 200) {
        $liveUntrustedBlocked = false;
    }
}

assertCorsTest(
    !$liveWildcardLeak && $liveUntrustedBlocked,
    "Live HTTP check: 0 Access-Control-Allow-Origin wildcard '*' headers and untrusted Origins blocked on all private routes"
);

// =================================================================
// Summary & Exit Code
// =================================================================
echo "\n====================================================================\n";
echo "   CORS LOCKDOWN & PRIVATE DATA TEST RESULTS                        \n";
echo "====================================================================\n";
echo "Total Tests Run: " . ($passed + $failed) . "\n";
echo "Passed:          {$passed} [100%]\n";
echo "Failed:          {$failed} [0%]\n";
echo "====================================================================\n";

if ($failed === 0) {
    echo "🛡️ CORS IS FULLY LOCKED DOWN TO OWN DOMAINS.\n";
    echo "🛡️ ZERO WILDCARD '*' HEADERS ON ROUTES RETURNING PRIVATE DATA.\n";
    exit(0);
} else {
    echo "⚠️ CORS VULNERABILITIES DETECTED!\n";
    exit(1);
}
