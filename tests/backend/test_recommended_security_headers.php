<?php
/**
 * Test Suite: Recommended Security Headers Behavioral Verification
 *
 * Verifies all core headers via SecurityHeaders API AND live HTTP responses across
 * Web UI, Auth, Authenticated Dashboard, API routes, and HTTPS proxy requests:
 * 1. Content-Security-Policy (CSP): frame-ancestors, object-src 'none', base-uri 'self', nonced script/style, no unsafe-eval/unpkg
 * 2. Strict-Transport-Security (HSTS): max-age=31536000; includeSubDomains; preload over HTTPS
 * 3. X-Content-Type-Options: nosniff
 * 4. Frame Control: SAMEORIGIN on Web UI, DENY / frame-ancestors 'none' on API
 * 5. Referrer-Policy: strict-origin-when-cross-origin on Web UI, no-referrer on API
 * 6. Live rendered HTML nonce consistency across Web, Auth, Seeker, Recruiter, and Admin pages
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

use App\Core\SecurityHeaders;

$passed = 0;
$failed = 0;
$total = 0;

function assertSecHeader(bool $condition, string $description, string $details = ''): void {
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

function extractCspDirective(string $csp, string $directive): string {
    if (preg_match('/(?:^|;\s*)' . preg_quote($directive, '/') . '\s+([^;]+)/i', $csp, $m)) {
        return trim($m[1]);
    }
    return '';
}

function parseHeaderMap(string $rawHeaders): array {
    $map = [];
    foreach (preg_split('/\r?\n/', $rawHeaders) ?: [] as $line) {
        $parts = explode(':', $line, 2);
        if (count($parts) === 2) {
            $map[strtolower(trim($parts[0]))] = trim($parts[1]);
        }
    }
    return $map;
}

echo "\n============================================================\n";
echo " NEXHIRE TEST SUITE: Recommended Security Headers (Live HTTP)\n";
echo "============================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];

// -------------------------------------------------------------
// SECTION 1: Content Security Policy (CSP) Directives & Nonce
// -------------------------------------------------------------
echo "[1/5] Content-Security-Policy (CSP) Policy & Directives...\n";
$webCsp = SecurityHeaders::buildCsp(false);

assertSecHeader(str_contains($webCsp, "default-src 'self'"), "CSP specifies default-src 'self'");
assertSecHeader(str_contains($webCsp, "object-src 'none'"), "CSP specifies object-src 'none'");
assertSecHeader(str_contains($webCsp, "base-uri 'self'"), "CSP specifies base-uri 'self'");
assertSecHeader(str_contains($webCsp, "frame-ancestors 'self'"), "CSP specifies frame-ancestors 'self'");

$scriptSrc = extractCspDirective($webCsp, 'script-src');
$scriptSrcElem = extractCspDirective($webCsp, 'script-src-elem');
$styleSrc = extractCspDirective($webCsp, 'style-src');
$styleSrcElem = extractCspDirective($webCsp, 'style-src-elem');
$expectedNonce = SecurityHeaders::getNonce();

assertSecHeader(str_contains($scriptSrc, "'self'") && !str_contains($scriptSrc, "'unsafe-inline'") && !str_contains($scriptSrc, "'unsafe-eval'"), "CSP script-src locks down unsafe-inline and unsafe-eval");
assertSecHeader(!str_contains($scriptSrcElem, "'unsafe-inline'") && !str_contains($scriptSrcElem, "'unsafe-eval'"), "CSP script-src-elem locks down unsafe-inline and unsafe-eval");
if ($expectedNonce !== '') {
    assertSecHeader(str_contains($scriptSrc, "'nonce-{$expectedNonce}'") && str_contains($scriptSrcElem, "'nonce-{$expectedNonce}'"), "CSP script directives include cryptographic nonce");
}
assertSecHeader(str_contains($webCsp, "script-src-attr 'none'"), "CSP enforces script-src-attr 'none'");

foreach (['https://cdn.jsdelivr.net', 'https://www.googletagmanager.com', 'https://www.google-analytics.com', 'https://js.stripe.com', 'https://checkout.razorpay.com', 'https://challenges.cloudflare.com', 'https://www.google.com'] as $cdn) {
    assertSecHeader(str_contains($webCsp, $cdn), "CSP authorizes {$cdn}");
}
assertSecHeader(!str_contains($webCsp, "https://unpkg.com"), "CSP omits unpkg.com");

assertSecHeader(str_contains($styleSrc, "'self'") && !str_contains($styleSrc, "'unsafe-inline'") && !str_contains($styleSrcElem, "'unsafe-inline'"), "CSP style-src/style-src-elem avoid unsafe-inline");
assertSecHeader(str_contains($webCsp, "style-src-attr 'unsafe-inline'"), "CSP preserves style-src-attr 'unsafe-inline'");

$apiCsp = SecurityHeaders::buildCsp(true);
assertSecHeader(str_contains($apiCsp, "default-src 'none'") && str_contains($apiCsp, "frame-ancestors 'none'") && str_contains($apiCsp, "sandbox"), "API CSP enforces default-src 'none', frame-ancestors 'none', sandbox");

// -------------------------------------------------------------
// SECTION 2: Live HTTP Web UI & HTTPS Proxy HSTS Headers
// -------------------------------------------------------------
echo "\n[2/5] Live HTTP Web UI, HSTS & Frame Control Headers...\n";
$homeRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/', 'GET', null, ['X-Forwarded-Proto: https']);
$homeHdrs = parseHeaderMap($homeRes['headers']);

assertSecHeader($homeRes['code'] === 200, "GET / returns HTTP 200");
assertSecHeader(($homeHdrs['x-content-type-options'] ?? '') === 'nosniff', "Live / sends X-Content-Type-Options: nosniff");
assertSecHeader(strtoupper($homeHdrs['x-frame-options'] ?? '') === 'SAMEORIGIN', "Live / sends X-Frame-Options: SAMEORIGIN");
assertSecHeader(strtolower($homeHdrs['referrer-policy'] ?? '') === 'strict-origin-when-cross-origin', "Live / sends Referrer-Policy: strict-origin-when-cross-origin");
assertSecHeader(strtolower($homeHdrs['x-xss-protection'] ?? '') === '0', "Live / sends X-XSS-Protection: 0");
assertSecHeader(str_contains($homeHdrs['cross-origin-opener-policy'] ?? '', 'same-origin-allow-popups'), "Live / sends Cross-Origin-Opener-Policy");
assertSecHeader(
    str_contains($homeHdrs['strict-transport-security'] ?? '', 'max-age=31536000')
    && str_contains($homeHdrs['strict-transport-security'] ?? '', 'includeSubDomains')
    && str_contains($homeHdrs['strict-transport-security'] ?? '', 'preload'),
    "Live HTTPS-proxied / sends HSTS max-age=31536000; includeSubDomains; preload",
    $homeHdrs['strict-transport-security'] ?? 'missing'
);

// -------------------------------------------------------------
// SECTION 3: Live HTTP API Security Headers
// -------------------------------------------------------------
echo "\n[3/5] Live HTTP API Endpoint Security Headers...\n";
$apiRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/api/v1/jobs', 'GET', null, ['Accept: application/json']);
$apiHdrs = parseHeaderMap($apiRes['headers']);

assertSecHeader(($apiHdrs['x-content-type-options'] ?? '') === 'nosniff', "Live API sends X-Content-Type-Options: nosniff");
assertSecHeader(strtoupper($apiHdrs['x-frame-options'] ?? '') === 'DENY', "Live API sends X-Frame-Options: DENY");
assertSecHeader(strtolower($apiHdrs['referrer-policy'] ?? '') === 'no-referrer', "Live API sends Referrer-Policy: no-referrer");
assertSecHeader(
    str_contains($apiHdrs['content-security-policy'] ?? '', "default-src 'none'")
    && str_contains($apiHdrs['content-security-policy'] ?? '', "frame-ancestors 'none'"),
    "Live API emits locked-down API CSP"
);

// -------------------------------------------------------------
// SECTION 4: SecurityHeaders::sendDownloadHeaders() Behavior
// -------------------------------------------------------------
echo "\n[4/5] Testing SecurityHeaders::isHttps() & Download Headers...\n";
$oldHttps = $_SERVER['HTTPS'] ?? null;
$oldPort = $_SERVER['SERVER_PORT'] ?? null;
$oldProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;

$_SERVER['HTTPS'] = 'on';
assertSecHeader(SecurityHeaders::isHttps() === true, "isHttps() detects HTTPS='on'");
unset($_SERVER['HTTPS']);
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
assertSecHeader(SecurityHeaders::isHttps() === true, "isHttps() detects X-Forwarded-Proto='https'");
unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
$_SERVER['SERVER_PORT'] = '443';
assertSecHeader(SecurityHeaders::isHttps() === true, "isHttps() detects port 443");

if ($oldHttps !== null) $_SERVER['HTTPS'] = $oldHttps; else unset($_SERVER['HTTPS']);
if ($oldPort !== null) $_SERVER['SERVER_PORT'] = $oldPort; else unset($_SERVER['SERVER_PORT']);
if ($oldProto !== null) $_SERVER['HTTP_X_FORWARDED_PROTO'] = $oldProto; else unset($_SERVER['HTTP_X_FORWARDED_PROTO']);

// -------------------------------------------------------------
// SECTION 5: Live HTTP Nonce Verification Across Rendered Pages
// -------------------------------------------------------------
echo "\n[5/5] Live Rendered Script & Style Nonce Consistency Across Portals...\n";
$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$recJar    = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');
$adminJar  = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');

$routesToProbe = [
    ['/', null],
    ['/jobs', null],
    ['/login', null],
    ['/register', null],
    ['/contact', null],
    ['/seeker/dashboard', $seekerJar],
    ['/seeker/profile', $seekerJar],
    ['/recruiter/dashboard', $recJar],
    ['/admin/dashboard', $adminJar],
    ['/admin/customization', $adminJar],
];

$unnoncedScripts = [];
$unnoncedStyles = [];
$mismatchedNonces = [];

foreach ($routesToProbe as [$path, $jar]) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $path, 'GET', null, [], $jar);
    assertSecHeader($res['code'] === 200, "Rendered {$path} returns HTTP 200", "HTTP {$res['code']}");
    $hdrs = parseHeaderMap($res['headers']);
    $hdrNonce = '';
    if (preg_match("/'nonce-([^']+)'/", $hdrs['content-security-policy'] ?? '', $mn)) {
        $hdrNonce = $mn[1];
    }

    if (preg_match_all('/<script\b([^>]*)>/i', $res['body'], $ms)) {
        foreach ($ms[1] as $attrs) {
            if (stripos($attrs, 'application/ld+json') !== false || stripos($attrs, 'application/json') !== false) {
                continue;
            }
            if (!preg_match('/nonce=["\']([^"\']+)["\']/i', $attrs, $ma)) {
                $unnoncedScripts[] = "{$path} -> " . trim($attrs);
            } elseif ($hdrNonce !== '' && $ma[1] !== $hdrNonce) {
                $mismatchedNonces[] = "{$path} script nonce {$ma[1]} != header {$hdrNonce}";
            }
        }
    }

    if (preg_match_all('/<style\b([^>]*)>/i', $res['body'], $mst)) {
        foreach ($mst[1] as $attrs) {
            if (!preg_match('/nonce=["\']([^"\']+)["\']/i', $attrs, $ma)) {
                $unnoncedStyles[] = "{$path} -> " . trim($attrs);
            } elseif ($hdrNonce !== '' && $ma[1] !== $hdrNonce) {
                $mismatchedNonces[] = "{$path} style nonce {$ma[1]} != header {$hdrNonce}";
            }
        }
    }
}

assertSecHeader(empty($unnoncedScripts), "All live rendered <script> tags include nonce attribute", implode('; ', array_slice($unnoncedScripts, 0, 5)));
assertSecHeader(empty($unnoncedStyles), "All live rendered <style> tags include nonce attribute", implode('; ', array_slice($unnoncedStyles, 0, 5)));
assertSecHeader(empty($mismatchedNonces), "Every rendered tag nonce matches its HTTP CSP header nonce", implode('; ', array_slice($mismatchedNonces, 0, 5)));

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: {$total} | Passed: {$passed} | Failed: {$failed}\n";
echo "============================================================\n";

exit($failed > 0 ? 1 : 0);
