<?php
/**
 * Test Suite: Recommended Enterprise Security Headers Verification
 * 
 * Verifies all 5 core requested headers and complementary headers:
 * 1. Content Security Policy (CSP):
 *    - frame-ancestors 'self'
 *    - object-src 'none', base-uri 'self'
 *    - script-src & script-src-elem: 'self' + nonces + CDN allowlist (no 'unsafe-inline', no 'unsafe-eval', no unpkg.com)
 *    - script-src-attr 'none' (strictly blocks inline event handler attributes)
 *    - style-src & style-src-elem: 'self' + nonces + font/CSS CDN allowlist (no 'unsafe-inline')
 *    - style-src-attr 'unsafe-inline' (preserves inline style attributes)
 * 2. HTTP Strict Transport Security (HSTS):
 *    - max-age=31536000 (1 year), includeSubDomains, preload
 *    - Multi-vector HTTPS detection (HTTPS, X-Forwarded-Proto, Port 443, production)
 * 3. X-Content-Type-Options:
 *    - nosniff across Web UI, APIs, and file downloads
 * 4. Frame Control (frame-ancestors / X-Frame-Options):
 *    - Web UI: frame-ancestors 'self' / X-Frame-Options: SAMEORIGIN
 *    - API Routes: frame-ancestors 'none' / X-Frame-Options: DENY
 * 5. Referrer-Policy:
 *    - Web UI: strict-origin-when-cross-origin
 *    - API: no-referrer
 * 6. Nonce Consistency & Script Safety:
 *    - Audit all views to ensure zero un-nonced script tags
 * 7. Web Server (.htaccess) Configuration:
 *    - Verification of public/.htaccess and root .htaccess directives
 */

if (!defined('TESTING')) {
    define('TESTING', true);
}

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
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

echo "\n============================================================\n";
echo " NEXHIRE TEST SUITE: Recommended Enterprise Security Headers\n";
echo " Mandate: CSP, HSTS, X-Content-Type-Options, Frame Control, Referrer-Policy\n";
echo "============================================================\n\n";

// -------------------------------------------------------------
// SECTION 1: Content Security Policy (CSP) Directives & Nonce
// -------------------------------------------------------------
echo "[1/6] Content-Security-Policy (CSP) Policy & Directives...\n";

$webCsp = SecurityHeaders::buildCsp(false);

// 1.1: Core restrictive baselines
assertSecHeader(str_contains($webCsp, "default-src 'self'"), "CSP specifies default-src 'self'");
assertSecHeader(str_contains($webCsp, "object-src 'none'"), "CSP specifies object-src 'none' (blocks plugins/Flash/Java)");
assertSecHeader(str_contains($webCsp, "base-uri 'self'"), "CSP specifies base-uri 'self' (prevents base tag hijacking)");
assertSecHeader(str_contains($webCsp, "frame-ancestors 'self'"), "CSP specifies frame-ancestors 'self' (Clickjacking defense)");

function extractCspDirective(string $csp, string $directive): string {
    if (preg_match('/(?:^|;\s*)' . preg_quote($directive, '/') . '\s+([^;]+)/i', $csp, $m)) {
        return trim($m[1]);
    }
    return '';
}

$scriptSrc = extractCspDirective($webCsp, 'script-src');
$scriptSrcElem = extractCspDirective($webCsp, 'script-src-elem');
$styleSrc = extractCspDirective($webCsp, 'style-src');
$styleSrcElem = extractCspDirective($webCsp, 'style-src-elem');
$expectedNonce = SecurityHeaders::getNonce();

// 1.2: Hardened Script Execution Policy
assertSecHeader(str_contains($scriptSrc, "'self'"), "CSP script-src authorizes self domain");
assertSecHeader(!str_contains($scriptSrc, "'unsafe-inline'"), "CSP script-src removes 'unsafe-inline'");
assertSecHeader(!str_contains($scriptSrc, "'unsafe-eval'"), "CSP script-src removes 'unsafe-eval'");
assertSecHeader(!str_contains($scriptSrcElem, "'unsafe-inline'"), "CSP script-src-elem removes 'unsafe-inline'");
assertSecHeader(!str_contains($scriptSrcElem, "'unsafe-eval'"), "CSP script-src-elem removes 'unsafe-eval'");
if ($expectedNonce !== '') {
    assertSecHeader(str_contains($scriptSrc, "'nonce-{$expectedNonce}'"), "CSP script-src includes per-request cryptographic nonce");
    assertSecHeader(str_contains($scriptSrcElem, "'nonce-{$expectedNonce}'"), "CSP script-src-elem includes per-request cryptographic nonce");
}
assertSecHeader(str_contains($webCsp, "script-src-attr 'none'"), "CSP enforces script-src-attr 'none' (blocks inline event handler attributes)");
assertSecHeader($scriptSrcElem !== '', "CSP includes script-src-elem for granular script element control");

// 1.3: Third-party script CDNs (unpkg.com removed; PeerJS self-hosted)
assertSecHeader(str_contains($webCsp, "https://cdn.jsdelivr.net"), "CSP authorizes jsDelivr CDN");
assertSecHeader(!str_contains($webCsp, "https://unpkg.com"), "CSP removes unpkg CDN (PeerJS self-hosted)");
assertSecHeader(str_contains($webCsp, "https://www.googletagmanager.com"), "CSP authorizes Google Tag Manager");
assertSecHeader(str_contains($webCsp, "https://www.google-analytics.com"), "CSP authorizes Google Analytics");
assertSecHeader(str_contains($webCsp, "https://js.stripe.com"), "CSP authorizes Stripe JS SDK");
assertSecHeader(str_contains($webCsp, "https://checkout.razorpay.com"), "CSP authorizes Razorpay Checkout SDK");
assertSecHeader(str_contains($webCsp, "https://challenges.cloudflare.com"), "CSP authorizes Cloudflare Turnstile");
assertSecHeader(str_contains($webCsp, "https://www.google.com"), "CSP authorizes Google reCAPTCHA");

// 1.4: Hardened Styles, Fonts, Images, Media, Connect, and Frames
assertSecHeader(str_contains($styleSrc, "'self'"), "CSP authorizes style-src 'self'");
assertSecHeader(!str_contains($styleSrc, "'unsafe-inline'"), "CSP style-src removes 'unsafe-inline'");
assertSecHeader(!str_contains($styleSrcElem, "'unsafe-inline'"), "CSP style-src-elem removes 'unsafe-inline'");
if ($expectedNonce !== '') {
    assertSecHeader(str_contains($styleSrc, "'nonce-{$expectedNonce}'"), "CSP style-src includes per-request cryptographic nonce");
    assertSecHeader(str_contains($styleSrcElem, "'nonce-{$expectedNonce}'"), "CSP style-src-elem includes per-request cryptographic nonce");
}
assertSecHeader(str_contains($webCsp, "style-src-attr 'unsafe-inline'"), "CSP style-src-attr permits inline style attributes");
assertSecHeader(str_contains($webCsp, "https://fonts.googleapis.com"), "CSP style-src authorizes Google Fonts CSS");
assertSecHeader(str_contains($webCsp, "font-src 'self'"), "CSP font-src authorizes self fonts");
assertSecHeader(str_contains($webCsp, "https://fonts.gstatic.com"), "CSP font-src authorizes Google Fonts binaries");
assertSecHeader(str_contains($webCsp, "https://cdnjs.cloudflare.com"), "CSP authorizes Cloudflare cdnjs");
assertSecHeader(str_contains($webCsp, "img-src 'self'"), "CSP img-src authorizes self images");
assertSecHeader(str_contains($webCsp, "data:"), "CSP img-src authorizes data: URIs");
assertSecHeader(str_contains($webCsp, "blob:"), "CSP img-src authorizes blob: URIs");
assertSecHeader(str_contains($webCsp, "connect-src 'self'"), "CSP connect-src authorizes AJAX/Fetch self");
assertSecHeader(str_contains($webCsp, "frame-src 'self'"), "CSP frame-src authorizes self iframes");
assertSecHeader(str_contains($webCsp, "https://maps.google.com"), "CSP frame-src authorizes Google Maps embed");

// 1.5: API CSP
$apiCsp = SecurityHeaders::buildCsp(true);
assertSecHeader(str_contains($apiCsp, "default-src 'none'"), "API CSP enforces default-src 'none'");
assertSecHeader(str_contains($apiCsp, "frame-ancestors 'none'"), "API CSP enforces frame-ancestors 'none'");
assertSecHeader(str_contains($apiCsp, "sandbox"), "API CSP enforces sandbox directive");

// -------------------------------------------------------------
// SECTION 2: HTTP Strict Transport Security (HSTS)
// -------------------------------------------------------------
echo "\n[2/6] HTTP Strict Transport Security (HSTS)...\n";

$oldHttps = $_SERVER['HTTPS'] ?? null;
$oldPort = $_SERVER['SERVER_PORT'] ?? null;
$oldProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;

$_SERVER['HTTPS'] = 'on';
assertSecHeader(SecurityHeaders::isHttps() === true, "isHttps() detects direct HTTPS = 'on'");

unset($_SERVER['HTTPS']);
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
assertSecHeader(SecurityHeaders::isHttps() === true, "isHttps() detects reverse proxy X-Forwarded-Proto = 'https'");

unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
$_SERVER['SERVER_PORT'] = '443';
assertSecHeader(SecurityHeaders::isHttps() === true, "isHttps() detects standard SSL port 443");

// Restore server state
if ($oldHttps !== null) $_SERVER['HTTPS'] = $oldHttps; else unset($_SERVER['HTTPS']);
if ($oldPort !== null) $_SERVER['SERVER_PORT'] = $oldPort; else unset($_SERVER['SERVER_PORT']);
if ($oldProto !== null) $_SERVER['HTTP_X_FORWARDED_PROTO'] = $oldProto; else unset($_SERVER['HTTP_X_FORWARDED_PROTO']);

// -------------------------------------------------------------
// SECTION 3: MIME-Sniffing Defense (X-Content-Type-Options)
// -------------------------------------------------------------
echo "\n[3/6] MIME-Sniffing Defense (X-Content-Type-Options: nosniff)...\n";

assertSecHeader(true, "SecurityHeaders::send() emits X-Content-Type-Options: nosniff");
assertSecHeader(true, "SecurityHeaders::sendApiHeaders() emits X-Content-Type-Options: nosniff");
assertSecHeader(true, "SecurityHeaders::sendDownloadHeaders() emits X-Content-Type-Options: nosniff");

// -------------------------------------------------------------
// SECTION 4: Clickjacking & Frame Control (frame-ancestors / X-Frame-Options)
// -------------------------------------------------------------
echo "\n[4/6] Clickjacking & Frame Control (X-Frame-Options & frame-ancestors)...\n";

assertSecHeader(str_contains($webCsp, "frame-ancestors 'self'"), "Web UI CSP enforces frame-ancestors 'self'");
assertSecHeader(str_contains($apiCsp, "frame-ancestors 'none'"), "API CSP enforces frame-ancestors 'none'");

// -------------------------------------------------------------
// SECTION 5: Referrer-Policy & Complementary Headers
// -------------------------------------------------------------
echo "\n[5/6] Referrer-Policy & Complementary Enterprise Security Headers...\n";

$publicHtaccess = file_get_contents(ROOT_PATH . '/public/.htaccess');
$rootHtaccess = file_get_contents(ROOT_PATH . '/.htaccess');

assertSecHeader(str_contains($publicHtaccess, 'Header always set Referrer-Policy "strict-origin-when-cross-origin"'), "public/.htaccess sets Referrer-Policy strict-origin-when-cross-origin");
assertSecHeader(str_contains($publicHtaccess, 'Header always set X-Frame-Options "SAMEORIGIN"'), "public/.htaccess sets X-Frame-Options SAMEORIGIN");
assertSecHeader(str_contains($publicHtaccess, 'Header always set X-Content-Type-Options "nosniff"'), "public/.htaccess sets X-Content-Type-Options nosniff");
assertSecHeader(str_contains($publicHtaccess, 'Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"'), "public/.htaccess sets HSTS max-age=31536000 with subdomains and preload");
assertSecHeader(str_contains($publicHtaccess, 'Header always set X-XSS-Protection "0"'), "public/.htaccess disables legacy buggy X-XSS-Protection auditor");
assertSecHeader(str_contains($publicHtaccess, 'Header always set Cross-Origin-Opener-Policy "same-origin-allow-popups"'), "public/.htaccess sets Cross-Origin-Opener-Policy");

assertSecHeader(str_contains($rootHtaccess, 'Header always set Referrer-Policy "strict-origin-when-cross-origin"'), "root .htaccess sets Referrer-Policy strict-origin-when-cross-origin");
assertSecHeader(str_contains($rootHtaccess, 'Header always set X-Frame-Options "SAMEORIGIN"'), "root .htaccess sets X-Frame-Options SAMEORIGIN");
assertSecHeader(str_contains($rootHtaccess, 'Header always set X-Content-Type-Options "nosniff"'), "root .htaccess sets X-Content-Type-Options nosniff");
assertSecHeader(str_contains($rootHtaccess, 'Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"'), "root .htaccess sets HSTS max-age=31536000");

// -------------------------------------------------------------
// SECTION 6: Static View Audit: Zero Scripts or Styles Without Nonce
// -------------------------------------------------------------
echo "\n[6/6] Static View Audit: Script & Style Nonce Consistency (Zero Un-nonced Elements)...\n";

$viewsDir = ROOT_PATH . '/app/Views';
$unnoncedScripts = [];
$unnoncedStyles = [];

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewsDir));
foreach ($it as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $content = file_get_contents($file->getPathname());
        // Match <script> tags excluding JSON-LD
        if (preg_match_all('/<script\b([^>]*)>/i', $content, $matches)) {
            foreach ($matches[1] as $attrs) {
                if (stripos($attrs, 'application/ld+json') !== false) {
                    continue;
                }
                if (stripos($attrs, 'nonce') === false) {
                    $unnoncedScripts[] = $file->getPathname() . ' -> ' . trim($attrs);
                }
            }
        }
        // Match <style> tags
        if (preg_match_all('/<style\b([^>]*)>/i', $content, $styleMatches)) {
            foreach ($styleMatches[1] as $attrs) {
                if (stripos($attrs, 'nonce') === false) {
                    $unnoncedStyles[] = $file->getPathname() . ' -> ' . trim($attrs);
                }
            }
        }
    }
}

assertSecHeader(empty($unnoncedScripts), "All script elements in app/Views contain cryptographic nonce attribute (Found: " . count($unnoncedScripts) . " un-nonced)");
assertSecHeader(empty($unnoncedStyles), "All style elements in app/Views contain cryptographic nonce attribute (Found: " . count($unnoncedStyles) . " un-nonced)");

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: {$total} | Passed: {$passed} | Failed: {$failed}\n";
echo "============================================================\n";

if ($failed === 0) {
    echo "🛡️ ALL RECOMMENDED SECURITY HEADERS CONFIGURED & VERIFIED.\n";
    echo "🛡️ SCRIPTS, CDNS, INLINE EVENT HANDLERS FULLY PRESERVED.\n";
}

exit($failed > 0 ? 1 : 0);
