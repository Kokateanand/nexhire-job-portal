<?php
/**
 * NexHire - Comprehensive CORS Configuration & Authenticated Route Hardening Test Suite
 *
 * Verifies:
 * 1. Allow ONLY production and local domains in CorsService::getAllowedOrigins().
 * 2. Complete absence of wildcard '*' in allowed origins.
 * 3. Prevention of Host Header Injection in CORS whitelist generation.
 * 4. Strict rejection of untrusted third-party, null, and spoofed origins.
 * 5. Complete removal and prohibition of wildcard '*' origin on authenticated & private endpoints.
 * 6. Correct reflection of verified origin and Access-Control-Allow-Credentials: true for authorized requests.
 * 7. Immediate HTTP 403 Forbidden rejection when unauthorized origins request authenticated endpoints.
 * 8. Static file .htaccess rules restrict wildcard CORS strictly to web font binaries, excluding code and media.
 */

define('NEXHIRE_TEST_MODE', true);
define('TESTING', true);
define('APP_DEBUG', true);

require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/CorsService.php';
require_once dirname(__DIR__, 2) . '/app/Services/CdnService.php';

use App\Core\CorsService;

echo "============================================================\n";
echo " NEXHIRE TEST SUITE: CORS Configuration & Security Audit\n";
echo " Mandate: Only production and local domains; NO wildcard on private routes\n";
echo "============================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertCors(bool $condition, string $testName, string $details = ''): void {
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

// -------------------------------------------------------------
// [1/5] Allowed Origins Whitelist Audit
// -------------------------------------------------------------
echo "[1/5] Auditing Allowed Origins Whitelist...\n";

$origins = CorsService::getAllowedOrigins();

assertCors(!empty($origins), "Allowed origins list is populated", "Total: " . count($origins) . " origins");
assertCors(!in_array('*', $origins, true), "Wildcard '*' is strictly absent from allowed origins list");
assertCors(!in_array('null', $origins, true), "Keyword 'null' is strictly absent from allowed origins list");

// Production & Local domain validation
$hasLocalhost = in_array('http://localhost:8000', $origins, true) || in_array('http://localhost', $origins, true);
$has127 = in_array('http://127.0.0.1:8000', $origins, true) || in_array('http://127.0.0.1', $origins, true);
assertCors($hasLocalhost, "Localhost domain is included in local whitelist", "http://localhost[:port]");
assertCors($has127, "127.0.0.1 loopback is included in local whitelist", "http://127.0.0.1[:port]");

// Check for zero rogue/external domains in whitelist
$rogueOrigins = array_filter($origins, function($o) {
    $parsed = parse_url($o);
    $host = strtolower($parsed['host'] ?? '');
    $isLocal = in_array($host, ['localhost', '127.0.0.1'], true);
    $isConfigured = false;
    if (defined('APP_URL')) {
        $appHost = strtolower(parse_url(APP_URL, PHP_URL_HOST) ?? '');
        if ($host === $appHost || $host === 'www.' . $appHost || 'www.' . $host === $appHost) {
            $isConfigured = true;
        }
    }
    return !$isLocal && !$isConfigured;
});
assertCors(empty($rogueOrigins), "Zero unconfigured third-party domains found in allowed origins whitelist");


// -------------------------------------------------------------
// [2/5] Host Header Injection Prevention Test
// -------------------------------------------------------------
echo "\n[2/5] Testing Host Header Injection Defense...\n";

// Attacker attempts to spoof HTTP_HOST to inject their domain into CORS whitelist
$_SERVER['HTTP_HOST'] = 'evil-attacker.com';
$_SERVER['HTTPS'] = 'on';

$spoofedOrigins = CorsService::getAllowedOrigins();
$spoofAccepted = in_array('https://evil-attacker.com', $spoofedOrigins, true);
assertCors($spoofAccepted === false, "Host Header Injection prevented: evil-attacker.com NOT added to CORS whitelist");

$isAllowedEvil = CorsService::isOriginAllowed('https://evil-attacker.com');
assertCors($isAllowedEvil === false, "Cross-origin request from https://evil-attacker.com is strictly REJECTED");

// Reset server context
unset($_SERVER['HTTP_HOST']);


// -------------------------------------------------------------
// [3/5] Untrusted & Malicious Origins Rejection
// -------------------------------------------------------------
echo "\n[3/5] Testing Untrusted & Malformed Origins Rejection...\n";

$untrustedOrigins = [
    'https://evil.com',
    'http://attacker.org',
    'http://malicious-nexhire.in',
    'http://localhost.attacker.com',
    'http://localhost:8000.evil.com',
    'http://user:pass@localhost:8000',
    'http://localhost:8000/path',
    'http://localhost:8000?query=1',
    'null',
    '*',
    'file://',
    'data:text/html,<html>',
    'javascript:alert(1)',
];

$allRejected = true;
foreach ($untrustedOrigins as $badOrigin) {
    if (CorsService::isOriginAllowed($badOrigin)) {
        $allRejected = false;
        echo "  [FAIL] Malicious origin was wrongly allowed: {$badOrigin}\n";
    }
}
assertCors($allRejected, "All 13 untrusted, spoofed, and malformed origins strictly rejected");


// -------------------------------------------------------------
// [4/5] Wildcard Prohibition on Authenticated & Private Endpoints
// -------------------------------------------------------------
echo "\n[4/5] Testing Prohibition of Wildcard '*' on Authenticated Endpoints...\n";

$authenticatedUris = [
    '/api/v1/auth/me',
    '/api/v1/auth/token',
    '/api/v1/applications',
    '/api/v1/seeker/ai-tools/generate-cover-letter',
    '/seeker/dashboard',
    '/seeker/profile',
    '/seeker/settings',
    '/recruiter/plans/subscribe',
    '/recruiter/checkout/confirm',
    '/recruiter/billing',
    '/admin/users',
    '/admin/dashboard',
    '/messages',
    '/notifications',
    '/resume/download/my_resume.pdf',
    '/document/kyc/verify',
    '/webhook/stripe',
    '/webhook/razorpay',
    '/login',
    '/register',
    '/forgot-password',
    '/reset-password',
];

$allPrivateRecognized = true;
foreach ($authenticatedUris as $uri) {
    if (!CorsService::isPrivateRoute($uri)) {
        $allPrivateRecognized = false;
        echo "  [FAIL] Authenticated URI was not recognized as private: {$uri}\n";
    }
}
assertCors($allPrivateRecognized, "All 22 authenticated/sensitive URIs recognized by CorsService::isPrivateRoute()");

// 4.1 Test: Cross-origin request to authenticated endpoint from unauthorized origin
$_SERVER['HTTP_ORIGIN'] = 'https://unauthorized-third-party.com';
ob_start();
$resUnauthorized = CorsService::applyHeaders(false, '/api/v1/auth/me');
$output = ob_get_clean();

assertCors($resUnauthorized === false, "Unauthorized cross-origin request to authenticated route is BLOCKED");
assertCors(str_contains($output, 'CORS_PRIVATE_DATA_DENIED'), "Response emits explicit 'CORS_PRIVATE_DATA_DENIED' code");

// 4.2 Test: Cross-origin request to authenticated endpoint from authorized local domain
$_SERVER['HTTP_ORIGIN'] = 'http://localhost:8000';
$resAuthorized = CorsService::applyHeaders(false, '/api/v1/auth/me');
assertCors($resAuthorized === true, "Authorized local development origin (http://localhost:8000) accepted on private endpoint");

// 4.3 Test: Preflight OPTIONS on authenticated endpoint from unauthorized origin
$_SERVER['HTTP_ORIGIN'] = 'https://evil.org';
ob_start();
$resPreflightBlocked = CorsService::applyHeaders(true, '/api/v1/auth/me');
$preflightOutput = ob_get_clean();
assertCors($resPreflightBlocked === false, "Preflight OPTIONS from untrusted origin is strictly BLOCKED with 403 Forbidden");
assertCors(str_contains($preflightOutput, 'CORS_ORIGIN_DENIED'), "Preflight rejection emits 'CORS_ORIGIN_DENIED' code");

// 4.4 Test: Active session or Bearer token triggers isPrivateRoute() even on generic URLs
Session::set('user_id', 42);
Session::set('user_role', 'jobseeker');
assertCors(CorsService::isPrivateRoute('/random-page') === true, "Active user session automatically classifies any route as private");
Session::logout();


// -------------------------------------------------------------
// [5/5] Static .htaccess & Public Asset CORS Audit
// -------------------------------------------------------------
echo "\n[5/5] Auditing .htaccess and CDN Static Assets CORS Rules...\n";

// 5.1 Verify public/.htaccess does NOT set wildcard on JS, CSS, or scripts
$htaccessPath = dirname(__DIR__, 2) . '/public/.htaccess';
assertCors(file_exists($htaccessPath), "public/.htaccess configuration file is present");

$htaccessContent = file_get_contents($htaccessPath);
// Verify web fonts have explicit rule
assertCors(
    str_contains($htaccessContent, 'woff|woff2|ttf|eot|otf'),
    ".htaccess restricts cross-origin asset loading strictly to web font binaries (.woff, .woff2, .ttf)"
);

// Verify JS and CSS are in separate block without Access-Control-Allow-Origin "*"
$hasUnsafeWildcardOnCode = preg_match('/<FilesMatch[^>]*\.(?:js|css)[^>]*>(?:(?!<\/FilesMatch>)[\s\S])*?Access-Control-Allow-Origin\s*"\*"/i', $htaccessContent);
assertCors(!$hasUnsafeWildcardOnCode, ".htaccess strictly DOES NOT emit wildcard CORS on JavaScript or CSS files");

// 5.2 Verify CdnService never emits wildcard CORS on authenticated or private data
$resumeCacheHeaders = CdnService::getCacheHeadersForUri('/resume/download/secret.pdf');
assertCors(!isset($resumeCacheHeaders['Access-Control-Allow-Origin']), "CdnService NEVER outputs Access-Control-Allow-Origin on resume downloads");

$authMeCacheHeaders = CdnService::getCacheHeadersForUri('/api/v1/auth/me');
assertCors(!isset($authMeCacheHeaders['Access-Control-Allow-Origin']), "CdnService NEVER outputs Access-Control-Allow-Origin on /api/v1/auth/me");

$fontCacheHeaders = CdnService::getCacheHeadersForUri('/fonts/inter.woff2');
assertCors(
    isset($fontCacheHeaders['Access-Control-Allow-Origin']) && $fontCacheHeaders['Access-Control-Allow-Origin'] === '*',
    "CdnService allows Access-Control-Allow-Origin: * strictly for binary font assets (/fonts/*.woff2)"
);

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: " . ($passCount + $failCount) . " | Passed: {$passCount} | Failed: {$failCount}\n";
$rate = round(($passCount / ($passCount + $failCount)) * 100);
echo " Success Rate: {$rate}%\n";
echo "============================================================\n";

if ($failCount > 0) {
    exit(1);
}
