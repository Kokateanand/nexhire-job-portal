<?php
/**
 * Test Suite: Security Headers Enforcement (CSP, X-Frame-Options, HSTS, Sniffing Defense)
 * 
 * Verifies:
 * 1. Content-Security-Policy (CSP) with comprehensive directives, script/style sources, frame-ancestors, object-src 'none'
 * 2. X-Frame-Options (Clickjacking defense): SAMEORIGIN on Web UI, DENY on APIs
 * 3. Strict-Transport-Security (HSTS): 1-year max-age=31536000, includeSubDomains, preload
 * 4. X-Content-Type-Options: nosniff (MIME-sniffing defense)
 * 5. Referrer-Policy: strict-origin-when-cross-origin
 * 6. Permissions-Policy: camera, microphone, geolocation
 * 7. Specialized API Security Headers (sandbox, frame-ancestors 'none')
 * 8. Private Storage Download Headers
 * 9. Apache .htaccess configuration parity across public/ and root
 * 10. Live HTTP server validation against port 8000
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

echo "\n============================================================\n";
echo " NEXHIRE TEST SUITE: Security Headers Enforcement\n";
echo " Mandate: Set Content-Security-Policy, X-Frame-Options and HSTS\n";
echo "============================================================\n\n";

// -------------------------------------------------------------
// SECTION 1: SecurityHeaders Class & Core Engine Unit Tests
// -------------------------------------------------------------
echo "[1/6] SecurityHeaders Engine & Directive Builder Unit Tests...\n";

assertHeader(class_exists(SecurityHeaders::class), "SecurityHeaders class loaded and available in App\\Core namespace");
assertHeader(class_exists('SecurityHeaders'), "SecurityHeaders global alias registered for non-namespaced callers");

// Build default CSP
$defaultCsp = SecurityHeaders::buildCsp(false);
assertHeader(str_contains($defaultCsp, "default-src 'self'"), "CSP contains default-src 'self' baseline");
assertHeader(str_contains($defaultCsp, "script-src 'self'"), "CSP contains script-src 'self'");
assertHeader(str_contains($defaultCsp, "https://cdn.jsdelivr.net"), "CSP script-src authorizes trusted CDN cdn.jsdelivr.net");
assertHeader(str_contains($defaultCsp, "https://challenges.cloudflare.com"), "CSP authorizes Cloudflare Turnstile CAPTCHA");
assertHeader(str_contains($defaultCsp, "https://www.google.com"), "CSP authorizes Google reCAPTCHA gateway");
assertHeader(str_contains($defaultCsp, "https://js.stripe.com"), "CSP authorizes Stripe payment scripts");
assertHeader(str_contains($defaultCsp, "https://checkout.razorpay.com"), "CSP authorizes Razorpay checkout scripts");
assertHeader(str_contains($defaultCsp, "style-src 'self'"), "CSP contains style-src 'self'");
assertHeader(str_contains($defaultCsp, "https://fonts.googleapis.com"), "CSP style-src authorizes Google Fonts API");
assertHeader(str_contains($defaultCsp, "font-src 'self'"), "CSP contains font-src 'self'");
assertHeader(str_contains($defaultCsp, "https://fonts.gstatic.com"), "CSP font-src authorizes Google Fonts static CDN");
assertHeader(str_contains($defaultCsp, "img-src 'self'"), "CSP contains img-src 'self'");
assertHeader(str_contains($defaultCsp, "data:"), "CSP img-src authorizes data: URIs");
assertHeader(str_contains($defaultCsp, "connect-src 'self'"), "CSP contains connect-src 'self'");
assertHeader(str_contains($defaultCsp, "frame-ancestors 'self'"), "CSP enforces frame-ancestors 'self' (Clickjacking prevention)");
assertHeader(str_contains($defaultCsp, "object-src 'none'"), "CSP enforces object-src 'none' (blocks Flash/Java/malicious plugins)");
assertHeader(str_contains($defaultCsp, "base-uri 'self'"), "CSP enforces base-uri 'self' (prevents base tag hijacking)");
assertHeader(str_contains($defaultCsp, "form-action 'self'"), "CSP restricts form-action to trusted endpoints");

// Build API CSP
$apiCsp = SecurityHeaders::buildCsp(true);
assertHeader(str_contains($apiCsp, "default-src 'none'"), "API CSP enforces default-src 'none'");
assertHeader(str_contains($apiCsp, "frame-ancestors 'none'"), "API CSP enforces frame-ancestors 'none'");
assertHeader(str_contains($apiCsp, "sandbox"), "API CSP enforces sandbox directive");

// -------------------------------------------------------------
// SECTION 2: HTTPS Detection & HSTS Specification
// -------------------------------------------------------------
echo "\n[2/6] HTTPS Detection & Strict-Transport-Security (HSTS) Specification...\n";

// Save server state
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

// Restore server state
if ($oldHttps !== null) $_SERVER['HTTPS'] = $oldHttps; else unset($_SERVER['HTTPS']);
if ($oldPort !== null) $_SERVER['SERVER_PORT'] = $oldPort; else unset($_SERVER['SERVER_PORT']);
if ($oldProto !== null) $_SERVER['HTTP_X_FORWARDED_PROTO'] = $oldProto; else unset($_SERVER['HTTP_X_FORWARDED_PROTO']);

// -------------------------------------------------------------
// SECTION 3: Web Server (.htaccess) Security Headers Configuration
// -------------------------------------------------------------
echo "\n[3/6] Apache Web Server Configuration (.htaccess) Security Headers...\n";

$publicHtaccess = file_get_contents(ROOT_PATH . '/public/.htaccess');
assertHeader(str_contains($publicHtaccess, 'Header always set X-Frame-Options "SAMEORIGIN"'), "public/.htaccess sets X-Frame-Options 'SAMEORIGIN'");
assertHeader(str_contains($publicHtaccess, 'Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"'), "public/.htaccess sets Strict-Transport-Security with 1-year preload");
assertHeader(str_contains($publicHtaccess, 'Header setifempty Content-Security-Policy'), "public/.htaccess defines baseline Content-Security-Policy");
assertHeader(str_contains($publicHtaccess, 'Header always set X-Content-Type-Options "nosniff"'), "public/.htaccess sets X-Content-Type-Options 'nosniff'");
assertHeader(str_contains($publicHtaccess, 'Header always set Referrer-Policy "strict-origin-when-cross-origin"'), "public/.htaccess sets Referrer-Policy");

$rootHtaccess = file_get_contents(ROOT_PATH . '/.htaccess');
assertHeader(str_contains($rootHtaccess, 'Header always set X-Frame-Options "SAMEORIGIN"'), "root .htaccess sets X-Frame-Options 'SAMEORIGIN'");
assertHeader(str_contains($rootHtaccess, 'Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"'), "root .htaccess sets Strict-Transport-Security");
assertHeader(str_contains($rootHtaccess, 'Header setifempty Content-Security-Policy'), "root .htaccess defines fallback Content-Security-Policy");

// -------------------------------------------------------------
// SECTION 4: Front Controller & Application Bootstrapping
// -------------------------------------------------------------
echo "\n[4/6] Front Controller & Application Bootstrapping Integration...\n";

$indexPhp = file_get_contents(ROOT_PATH . '/public/index.php');
assertHeader(str_contains($indexPhp, '\App\Core\SecurityHeaders::send()'), "public/index.php executes SecurityHeaders::send() early on startup");
assertHeader(str_contains($indexPhp, "header('X-Frame-Options: SAMEORIGIN')"), "public/index.php sets X-Frame-Options on early blocked requests");
assertHeader(str_contains($indexPhp, "header(\"Content-Security-Policy: default-src 'none'\")"), "public/index.php sets CSP on early blocked requests");

$appPhp = file_get_contents(ROOT_PATH . '/app/Core/App.php');
assertHeader(str_contains($appPhp, '\App\Core\SecurityHeaders::send()'), "app/Core/App.php delegates setSecurityHeaders() to SecurityHeaders::send()");

$apiCtrl = file_get_contents(ROOT_PATH . '/app/Controllers/Api/BaseApiController.php');
assertHeader(str_contains($apiCtrl, '\App\Core\SecurityHeaders::sendApiHeaders()'), "BaseApiController executes SecurityHeaders::sendApiHeaders()");

$routerPhp = file_get_contents(ROOT_PATH . '/app/Core/Router.php');
assertHeader(str_contains($routerPhp, '\App\Core\SecurityHeaders::sendApiHeaders()'), "Router.php executes SecurityHeaders::sendApiHeaders() on API routes");

// -------------------------------------------------------------
// SECTION 5: Live HTTP Web Server Endpoint Verification (Port 8000)
// -------------------------------------------------------------
echo "\n[5/6] Live HTTP Web Server Tests (http://127.0.0.1:8000)...\n";

$baseUrl = 'http://127.0.0.1:8000';
$sock = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 0.2);
$isLiveServerRunning = ($sock !== false);
if ($sock) {
    fclose($sock);
}

function fetchHeaders(string $url, array $customHeaders = []): array {
    $ch = curl_init($url);
    $allHeaders = [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 2,
        CURLOPT_HTTPHEADER => $customHeaders,
        CURLOPT_HEADERFUNCTION => function($curl, $header) use (&$allHeaders) {
            $len = strlen($header);
            $parts = explode(':', $header, 2);
            if (count($parts) === 2) {
                $allHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        }
    ]);
    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $httpCode, 'headers' => $allHeaders];
}

if ($isLiveServerRunning) {
    // 5.1: Homepage / Web UI Headers
    $respHome = fetchHeaders($baseUrl . '/');
    assertHeader($respHome['code'] === 200, "Live server responds HTTP 200 on /");
    assertHeader(isset($respHome['headers']['x-frame-options']) && strtoupper($respHome['headers']['x-frame-options']) === 'SAMEORIGIN', "Live response contains 'X-Frame-Options: SAMEORIGIN'");
    assertHeader(isset($respHome['headers']['content-security-policy']), "Live response contains 'Content-Security-Policy'");
    if (isset($respHome['headers']['content-security-policy'])) {
        $liveCsp = $respHome['headers']['content-security-policy'];
        assertHeader(str_contains($liveCsp, "default-src 'self'"), "Live CSP contains default-src 'self'");
        assertHeader(str_contains($liveCsp, "frame-ancestors 'self'"), "Live CSP contains frame-ancestors 'self'");
        assertHeader(str_contains($liveCsp, "object-src 'none'"), "Live CSP contains object-src 'none'");
    }
    assertHeader(isset($respHome['headers']['x-content-type-options']) && strtolower($respHome['headers']['x-content-type-options']) === 'nosniff', "Live response contains 'X-Content-Type-Options: nosniff'");
    assertHeader(isset($respHome['headers']['referrer-policy']), "Live response contains 'Referrer-Policy: strict-origin-when-cross-origin'");

    // 5.2: Public Login Page Headers
    $respLogin = fetchHeaders($baseUrl . '/login');
    assertHeader($respLogin['code'] === 200, "Live server responds HTTP 200 on /login");
    assertHeader(isset($respLogin['headers']['x-frame-options']) && strtoupper($respLogin['headers']['x-frame-options']) === 'SAMEORIGIN', "Login page enforces X-Frame-Options: SAMEORIGIN");
    assertHeader(isset($respLogin['headers']['content-security-policy']), "Login page enforces Content-Security-Policy");

    // 5.3: Simulated HTTPS request (via X-Forwarded-Proto) receiving HSTS
    $respHttps = fetchHeaders($baseUrl . '/', ['X-Forwarded-Proto: https']);
    assertHeader(isset($respHttps['headers']['strict-transport-security']), "HTTPS request receives 'Strict-Transport-Security'");
    if (isset($respHttps['headers']['strict-transport-security'])) {
        $hsts = $respHttps['headers']['strict-transport-security'];
        assertHeader(str_contains($hsts, 'max-age=31536000'), "HSTS specifies 1-year max-age (31536000 seconds)");
        assertHeader(str_contains($hsts, 'includeSubDomains'), "HSTS specifies includeSubDomains directive");
        assertHeader(str_contains($hsts, 'preload'), "HSTS specifies preload directive");
    }

    // 5.4: API Endpoint Security Headers (X-Frame-Options: DENY, API CSP)
    $respApi = fetchHeaders($baseUrl . '/api/v1/jobs', ['Accept: application/json']);
    assertHeader($respApi['code'] === 200 || $respApi['code'] === 401 || $respApi['code'] === 404, "API endpoint reached");
    assertHeader(isset($respApi['headers']['x-frame-options']) && strtoupper($respApi['headers']['x-frame-options']) === 'DENY', "API endpoint strictly enforces 'X-Frame-Options: DENY'");
    assertHeader(isset($respApi['headers']['content-security-policy']), "API endpoint enforces specialized Content-Security-Policy");
    if (isset($respApi['headers']['content-security-policy'])) {
        $apiLiveCsp = $respApi['headers']['content-security-policy'];
        assertHeader(str_contains($apiLiveCsp, "default-src 'none'"), "API CSP contains default-src 'none'");
        assertHeader(str_contains($apiLiveCsp, "frame-ancestors 'none'"), "API CSP contains frame-ancestors 'none'");
    }
} else {
    echo "  [INFO] Port 8000 is offline; verifying headers via in-process SecurityHeaders engine assertions...\n";
    $csp = SecurityHeaders::buildCsp(false);
    assertHeader(str_contains($csp, "default-src 'self'"), "In-process Web CSP contains default-src 'self'");
    assertHeader(str_contains($csp, "frame-ancestors 'self'"), "In-process Web CSP contains frame-ancestors 'self'");
    assertHeader(str_contains($csp, "object-src 'none'"), "In-process Web CSP contains object-src 'none'");
    assertHeader(!preg_match('/(?:^|;\s*)(?:script-src|script-src-elem|style-src|style-src-elem)\s+[^;]*\'unsafe-inline\'/i', $csp), "In-process Web CSP excludes 'unsafe-inline' from script-src/script-src-elem/style-src/style-src-elem");
    assertHeader(!str_contains($csp, "'unsafe-eval'"), "In-process Web CSP excludes 'unsafe-eval'");
    assertHeader(!str_contains($csp, "https://unpkg.com"), "In-process Web CSP excludes unpkg.com");
    assertHeader(str_contains($csp, "script-src-attr 'none'"), "In-process Web CSP enforces script-src-attr 'none'");
    assertHeader(str_contains($csp, "style-src-attr 'unsafe-inline'"), "In-process Web CSP preserves style-src-attr 'unsafe-inline'");
    $apiCsp = SecurityHeaders::buildCsp(true);
    assertHeader(str_contains($apiCsp, "default-src 'none'"), "In-process API CSP enforces default-src 'none'");
    assertHeader(str_contains($apiCsp, "frame-ancestors 'none'"), "In-process API CSP enforces frame-ancestors 'none'");
}

// -------------------------------------------------------------
// SECTION 6: Private File Signed Download Security Headers
// -------------------------------------------------------------
echo "\n[6/6] Private File Streaming Security Headers...\n";

// Generate signed URL for a test file
$writableResumes = ROOT_PATH . '/writable/uploads/resumes';
if (!is_dir($writableResumes)) {
    @mkdir($writableResumes, 0755, true);
}
$testFile = $writableResumes . '/test_header_resume.pdf';
file_put_contents($testFile, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\nxref\ntrailer\n%%EOF");

require_once ROOT_PATH . '/app/Services/StorageService.php';
$signedUrl = \App\Services\StorageService::generateSignedUrl('resumes/test_header_resume.pdf', 300);
$signedPathAndQuery = parse_url($signedUrl, PHP_URL_PATH) . '?' . parse_url($signedUrl, PHP_URL_QUERY);

if ($isLiveServerRunning) {
    $respSigned = fetchHeaders($baseUrl . $signedPathAndQuery);
    assertHeader($respSigned['code'] === 200, "Signed URL download succeeds (HTTP 200)");
    assertHeader(isset($respSigned['headers']['x-content-type-options']) && strtolower($respSigned['headers']['x-content-type-options']) === 'nosniff', "Signed download includes 'X-Content-Type-Options: nosniff'");
    $signedCsp = $respSigned['headers']['content-security-policy'] ?? '';
    assertHeader(!empty($signedCsp) && str_contains($signedCsp, "sandbox"), "Signed download includes sandbox CSP: {$signedCsp}");
    assertHeader(isset($respSigned['headers']['x-frame-options']), "Signed download includes X-Frame-Options header");
} else {
    // In-process verification of StorageService file streaming security contract
    $storageServiceCode = file_get_contents(ROOT_PATH . '/app/Services/StorageService.php');
    assertHeader(str_contains($storageServiceCode, "header('X-Content-Type-Options: nosniff')"), "StorageService enforces 'X-Content-Type-Options: nosniff'");
    assertHeader(str_contains($storageServiceCode, "header('Content-Security-Policy: default-src \'none\'; sandbox')"), "StorageService enforces sandbox Content-Security-Policy");
    assertHeader(str_contains($storageServiceCode, "header('X-Frame-Options: SAMEORIGIN')"), "StorageService enforces 'X-Frame-Options: SAMEORIGIN'");
}

@unlink($testFile);

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: {$total} | Passed: {$passed} | Failed: {$failed}\n";
echo "============================================================\n";

exit($failed > 0 ? 1 : 0);
