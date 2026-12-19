<?php
/**
 * Test Suite: Security Headers Enforcement (Live HTTP & Signed Downloads)
 *
 * Verifies:
 * 1. SecurityHeaders Engine & Directive Builder Unit Tests
 * 2. HTTPS Detection & HSTS Specification
 * 3. Live HTTP Web UI Security Headers (/ and /login)
 * 4. Live HTTP HSTS Preload Header under HTTPS Proxy
 * 5. Live HTTP API Security Headers (X-Frame-Options: DENY, API CSP)
 * 6. Live HTTP Private File Signed Download Security Headers (/resume/download/{file})
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/SecurityHeaders.php';
require_once __DIR__ . '/../../app/Services/StorageService.php';

use App\Core\SecurityHeaders;
use App\Services\StorageService;

$passed = 0;
$failed = 0;
$total = 0;

function assertHeader(bool $condition, string $description, string $details = ''): void {
    global $passed, $failed, $total;
    $total++;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$description} | {$details}\n";
    }
}

function fetchHeaders(string $baseUrl, string $path, array $customHeaders = []): array {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $path, 'GET', null, $customHeaders);
    $allHeaders = [];
    foreach (preg_split('/\r?\n/', $res['headers']) ?: [] as $line) {
        $parts = explode(':', $line, 2);
        if (count($parts) === 2) {
            $allHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
        }
    }
    return ['code' => $res['code'], 'headers' => $allHeaders, 'body' => $res['body']];
}

echo "\n============================================================\n";
echo " NEXHIRE TEST SUITE: Security Headers Enforcement (Live HTTP)\n";
echo "============================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];

// -------------------------------------------------------------
// SECTION 1: SecurityHeaders Class & Core Engine Unit Tests
// -------------------------------------------------------------
echo "[1/5] SecurityHeaders Engine & Directive Builder Unit Tests...\n";

assertHeader(class_exists(SecurityHeaders::class), "SecurityHeaders class loaded in App\\Core namespace");
assertHeader(class_exists('SecurityHeaders'), "SecurityHeaders global alias registered");

$defaultCsp = SecurityHeaders::buildCsp(false);
foreach ([
    "default-src 'self'",
    "script-src 'self'",
    "https://cdn.jsdelivr.net",
    "https://challenges.cloudflare.com",
    "https://www.google.com",
    "https://js.stripe.com",
    "https://checkout.razorpay.com",
    "style-src 'self'",
    "https://fonts.googleapis.com",
    "font-src 'self'",
    "https://fonts.gstatic.com",
    "img-src 'self'",
    "data:",
    "connect-src 'self'",
    "frame-ancestors 'self'",
    "object-src 'none'",
    "base-uri 'self'",
    "form-action 'self'",
] as $dir) {
    assertHeader(str_contains($defaultCsp, $dir), "Web CSP contains {$dir}");
}

$apiCsp = SecurityHeaders::buildCsp(true);
assertHeader(str_contains($apiCsp, "default-src 'none'"), "API CSP enforces default-src 'none'");
assertHeader(str_contains($apiCsp, "frame-ancestors 'none'"), "API CSP enforces frame-ancestors 'none'");
assertHeader(str_contains($apiCsp, "sandbox"), "API CSP enforces sandbox directive");

// -------------------------------------------------------------
// SECTION 2: HTTPS Detection & HSTS Specification
// -------------------------------------------------------------
echo "\n[2/5] HTTPS Detection & Strict-Transport-Security Specification...\n";
$oldHttps = $_SERVER['HTTPS'] ?? null;
$oldPort = $_SERVER['SERVER_PORT'] ?? null;
$oldProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;

$_SERVER['HTTPS'] = 'on';
assertHeader(SecurityHeaders::isHttps() === true, "isHttps() detects standard HTTPS = 'on'");
unset($_SERVER['HTTPS']);
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
assertHeader(SecurityHeaders::isHttps() === true, "isHttps() detects reverse proxy X-Forwarded-Proto = 'https'");
unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
$_SERVER['SERVER_PORT'] = '443';
assertHeader(SecurityHeaders::isHttps() === true, "isHttps() detects port 443");

if ($oldHttps !== null) $_SERVER['HTTPS'] = $oldHttps; else unset($_SERVER['HTTPS']);
if ($oldPort !== null) $_SERVER['SERVER_PORT'] = $oldPort; else unset($_SERVER['SERVER_PORT']);
if ($oldProto !== null) $_SERVER['HTTP_X_FORWARDED_PROTO'] = $oldProto; else unset($_SERVER['HTTP_X_FORWARDED_PROTO']);

// -------------------------------------------------------------
// SECTION 3: Live HTTP Web UI Headers (/ and /login)
// -------------------------------------------------------------
echo "\n[3/5] Live HTTP Web UI Security Headers...\n";
$respHome = fetchHeaders($baseUrl, '/');
assertHeader($respHome['code'] === 200, "Live server responds HTTP 200 on /");
assertHeader(strtoupper($respHome['headers']['x-frame-options'] ?? '') === 'SAMEORIGIN', "Live / emits X-Frame-Options: SAMEORIGIN");
assertHeader(isset($respHome['headers']['content-security-policy']), "Live / emits Content-Security-Policy");
$liveCsp = $respHome['headers']['content-security-policy'] ?? '';
assertHeader(str_contains($liveCsp, "default-src 'self'") && str_contains($liveCsp, "frame-ancestors 'self'") && str_contains($liveCsp, "object-src 'none'"), "Live / CSP enforces self/frame-ancestors/object-src");
assertHeader(strtolower($respHome['headers']['x-content-type-options'] ?? '') === 'nosniff', "Live / emits X-Content-Type-Options: nosniff");
assertHeader(str_contains(strtolower($respHome['headers']['referrer-policy'] ?? ''), 'strict-origin-when-cross-origin'), "Live / emits Referrer-Policy: strict-origin-when-cross-origin");

$respLogin = fetchHeaders($baseUrl, '/login');
assertHeader($respLogin['code'] === 200, "Live /login returns HTTP 200");
assertHeader(strtoupper($respLogin['headers']['x-frame-options'] ?? '') === 'SAMEORIGIN', "Live /login enforces X-Frame-Options: SAMEORIGIN");
assertHeader(isset($respLogin['headers']['content-security-policy']), "Live /login enforces Content-Security-Policy");

$respHttps = fetchHeaders($baseUrl, '/', ['X-Forwarded-Proto: https']);
assertHeader(isset($respHttps['headers']['strict-transport-security']), "HTTPS request receives Strict-Transport-Security");
$hsts = $respHttps['headers']['strict-transport-security'] ?? '';
assertHeader(str_contains($hsts, 'max-age=31536000') && str_contains($hsts, 'includeSubDomains') && str_contains($hsts, 'preload'), "HSTS specifies 1-year max-age, includeSubDomains, preload");

// -------------------------------------------------------------
// SECTION 4: Live HTTP API Endpoint Security Headers
// -------------------------------------------------------------
echo "\n[4/5] Live HTTP API Endpoint Security Headers...\n";
$respApi = fetchHeaders($baseUrl, '/api/v1/jobs', ['Accept: application/json']);
assertHeader(in_array($respApi['code'], [200, 401, 404], true), "Live API endpoint responded (HTTP {$respApi['code']})");
assertHeader(strtoupper($respApi['headers']['x-frame-options'] ?? '') === 'DENY', "Live API enforces X-Frame-Options: DENY");
$apiLiveCsp = $respApi['headers']['content-security-policy'] ?? '';
assertHeader(str_contains($apiLiveCsp, "default-src 'none'") && str_contains($apiLiveCsp, "frame-ancestors 'none'"), "Live API emits default-src 'none' and frame-ancestors 'none'");

// -------------------------------------------------------------
// SECTION 5: Live HTTP Private Signed File Streaming Security Headers
// -------------------------------------------------------------
echo "\n[5/5] Live HTTP Private File Signed Download Security Headers...\n";
$writableResumes = ROOT_PATH . '/writable/uploads/resumes';
if (!is_dir($writableResumes)) {
    @mkdir($writableResumes, 0755, true);
}
$fname = 'test_header_resume_' . bin2hex(random_bytes(3)) . '.pdf';
$testFile = $writableResumes . '/' . $fname;
file_put_contents($testFile, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer\n%%EOF");
register_shutdown_function(static function () use ($testFile): void { @unlink($testFile); });

$signedUrl = StorageService::generateSignedUrl('resumes/' . $fname, 300, ['download' => true]);
$parsedPath = (string)parse_url($signedUrl, PHP_URL_PATH);
$parsedQuery = (string)parse_url($signedUrl, PHP_URL_QUERY);
$dlUri = $parsedPath . ($parsedQuery !== '' ? '?' . $parsedQuery : '');

$dlRes = fetchHeaders($baseUrl, $dlUri);
assertHeader($dlRes['code'] === 200, "Signed private resume download returns HTTP 200", "HTTP {$dlRes['code']} ({$dlUri})");
assertHeader(strtolower($dlRes['headers']['x-content-type-options'] ?? '') === 'nosniff', "Signed download enforces X-Content-Type-Options: nosniff");
assertHeader(str_contains(strtolower($dlRes['headers']['cache-control'] ?? ''), 'no-store'), "Signed download enforces no-store Cache-Control");
assertHeader(str_contains(strtolower($dlRes['headers']['content-disposition'] ?? ''), 'attachment'), "Signed download enforces Content-Disposition: attachment");

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: {$total} | Passed: {$passed} | Failed: {$failed}\n";
echo "============================================================\n";

exit($failed > 0 ? 1 : 0);
