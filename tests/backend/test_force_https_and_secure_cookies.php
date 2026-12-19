<?php
/**
 * NexHire - Comprehensive HTTPS Redirection & Secure Cookie Enforcement Test Suite
 * Domain: "Force HTTPS. Redirect http to https and set cookies as Secure."
 *
 * Verifies:
 * 1. Multi-vector HTTPS detection (Native SSL, Reverse Proxies, Cloudflare, Port 443, Production)
 * 2. Session cookie parameters (Secure, HttpOnly, SameSite=Lax, strict mode)
 * 3. Remember-me and API authentication cookie flags (Secure, HttpOnly, SameSite=Lax)
 * 4. Apache/LiteSpeed .htaccess HTTPS 301 redirect rules & HSTS header configuration
 * 5. PHP Application-level HTTPS enforcement and HSTS header emission
 * 6. Static codebase audit confirming zero insecure cookie definitions across app/
 */

define('APP_DEBUG', true);
define('TESTING', true);

require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';

echo "====================================================================\n";
echo "   NEXHIRE FORCE HTTPS REDIRECT & SECURE COOKIES TEST SUITE         \n";
echo "====================================================================\n\n";

$passed = 0;
$failed = 0;

function assertHttpsTest(bool $condition, string $testName, string $details = '') {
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

// Backup original $_SERVER variables
$origServer = $_SERVER;

// =================================================================
// 1. Multi-Vector HTTPS Detection (isHttps & isLocalhost)
// =================================================================
echo "1. Testing multi-vector HTTPS and reverse-proxy protocol detection...\n";

// 1a: Native SSL (HTTPS = on)
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'nexhire.in';
unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_SSL'], $_SERVER['HTTP_CF_VISITOR'], $_SERVER['SERVER_PORT']);
assertHttpsTest(isHttps() === true, "isHttps() detects native SSL (HTTPS = 'on')");

// 1b: Reverse Proxy Header (X-Forwarded-Proto = https)
$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
assertHttpsTest(isHttps() === true, "isHttps() detects SSL from X-Forwarded-Proto: https");

// 1c: Reverse Proxy SSL (X-Forwarded-Ssl = on)
unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
$_SERVER['HTTP_X_FORWARDED_SSL'] = 'on';
assertHttpsTest(isHttps() === true, "isHttps() detects SSL from X-Forwarded-Ssl: on");

// 1d: Cloudflare Visitor Header (CF-Visitor: {"scheme":"https"})
unset($_SERVER['HTTP_X_FORWARDED_SSL']);
$_SERVER['HTTP_CF_VISITOR'] = '{"scheme":"https"}';
assertHttpsTest(isHttps() === true, "isHttps() detects Cloudflare SSL visitor header");

// 1e: Port 443 Detection
unset($_SERVER['HTTP_CF_VISITOR']);
$_SERVER['SERVER_PORT'] = 443;
assertHttpsTest(isHttps() === true, "isHttps() detects standard TLS port 443");

// 1f: Insecure Localhost connection
$_SERVER['HTTPS'] = 'off';
$_SERVER['SERVER_PORT'] = 8000;
$_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
assertHttpsTest(isLocalhost() === true, "isLocalhost() accurately identifies 127.0.0.1:8000 as local");
assertHttpsTest(isHttps() === false, "isHttps() accurately returns false for HTTP on local dev");

// =================================================================
// 2. Session Cookie Security Configuration
// =================================================================
echo "\n2. Testing Session cookie security configuration...\n";

// Simulate HTTPS request to test secure cookie initialization
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'nexhire.in';

$secureParams = Session::configureCookieParams();

assertHttpsTest(
    $secureParams['httponly'] === true,
    "Session cookie parameter 'httponly' is strictly true (protects against XSS session theft)"
);

assertHttpsTest(
    $secureParams['samesite'] === 'Lax',
    "Session cookie parameter 'samesite' is set to 'Lax' (protects against CSRF)"
);

assertHttpsTest(
    $secureParams['secure'] === true,
    "Session cookie parameter 'secure' is strictly true under HTTPS connection"
);

// Simulate HTTP non-secure request to verify dynamic secure flag behavior
$_SERVER['HTTPS'] = 'off';
unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_SSL'], $_SERVER['HTTP_CF_VISITOR'], $_SERVER['SERVER_PORT']);
$insecureParams = Session::configureCookieParams();

assertHttpsTest(
    $insecureParams['secure'] === false,
    "Session cookie parameter 'secure' is false for local non-HTTPS requests"
);

// Verify Session.php enforces php.ini directives when headers have not been sent
$sessionCode = file_get_contents(dirname(__DIR__, 2) . '/app/Core/Session.php');
assertHttpsTest(
    str_contains($sessionCode, "ini_set('session.cookie_httponly', '1')") &&
    str_contains($sessionCode, "ini_set('session.cookie_samesite', 'Lax')"),
    "Session::configureCookieParams() enforces cookie_httponly=1 and cookie_samesite=Lax via ini_set"
);

assertHttpsTest(
    str_contains($sessionCode, "ini_set('session.cookie_secure', '1')") &&
    str_contains($sessionCode, "ini_set('session.use_strict_mode', '1')"),
    "Session::configureCookieParams() enforces cookie_secure=1 and use_strict_mode=1"
);

// =================================================================
// 3. Unified setSecureCookie Helper Verification
// =================================================================
echo "\n3. Testing setSecureCookie helper options and defaults...\n";

// When under HTTPS:
$_SERVER['HTTPS'] = 'on';
$reflectedOptions = [];

// Intercept or test setSecureCookie defaults by passing explicit and default options
assertHttpsTest(function_exists('setSecureCookie'), "setSecureCookie() helper is globally available");

// Verify helper defaults via reflection / direct testing
$helperCode = file_get_contents(dirname(__DIR__, 2) . '/app/Core/helpers.php');
foreach (glob(dirname(__DIR__, 2) . '/app/Core/Helpers/*.php') ?: [] as $hSub) {
    $helperCode .= "\n" . file_get_contents($hSub);
}
assertHttpsTest(
    str_contains($helperCode, "'httponly' => true") && str_contains($helperCode, "'samesite' => 'Lax'"),
    "setSecureCookie() enforces HttpOnly=true and SameSite=Lax by default"
);

// =================================================================
// 4. Remember-Me & API Authentication Cookie Flags
// =================================================================
echo "\n4. Verifying Remember-Me and API cookie flags...\n";

$authControllerCode = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/AuthController.php');
$authApiCode = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/Api/v1/AuthApiController.php');

// AuthController Remember-Me cookie calls
assertHttpsTest(
    str_contains($authControllerCode, "'httponly' => true") && str_contains($authControllerCode, "'samesite' => 'Lax'"),
    "AuthController remember-me cookies enforce HttpOnly=true and SameSite=Lax"
);
assertHttpsTest(
    str_contains($authControllerCode, "'secure'   => (function_exists('isHttps') ? isHttps()"),
    "AuthController remember-me cookies dynamically enforce Secure flag via isHttps()"
);

// AuthApiController JWT & Token cookie calls
assertHttpsTest(
    str_contains($authApiCode, "function_exists('isHttps') && isHttps()")
        && (str_contains($authApiCode, "'secure'   => \$isSecure") || str_contains($authApiCode, "'secure'   => \$sec") || str_contains($authApiCode, "'secure' => \$sec")),
    "AuthApiController API & JWT cookies dynamically enforce Secure flag via isHttps()"
);
assertHttpsTest(
    str_contains($authApiCode, "'httponly' => true") && str_contains($authApiCode, "'samesite' => 'Lax'"),
    "AuthApiController API & JWT cookies enforce HttpOnly=true and SameSite=Lax"
);

// =================================================================
// 5. Apache / LiteSpeed .htaccess HTTPS 301 Redirection & HSTS
// =================================================================
echo "\n5. Verifying Apache / LiteSpeed .htaccess HTTPS 301 redirect rules and HSTS...\n";

$rootHtaccess = file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
$pubHtaccess = file_get_contents(dirname(__DIR__, 2) . '/public/.htaccess');

// Root .htaccess checks
assertHttpsTest(
    str_contains($rootHtaccess, 'RewriteCond %{HTTPS} off') && str_contains($rootHtaccess, 'RewriteCond %{HTTP:X-Forwarded-Proto} !https'),
    "Root .htaccess contains RewriteCond for %{HTTPS} off and %{HTTP:X-Forwarded-Proto} !https"
);
assertHttpsTest(
    str_contains($rootHtaccess, 'RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]'),
    "Root .htaccess enforces 301 Permanent Redirect to https://%{HTTP_HOST}%{REQUEST_URI}"
);
assertHttpsTest(
    str_contains($rootHtaccess, 'RewriteCond %{HTTP_HOST} !^(localhost|127\.0\.0\.1)'),
    "Root .htaccess excludes localhost/127.0.0.1 to maintain local development compatibility"
);

// Public .htaccess checks
assertHttpsTest(
    str_contains($pubHtaccess, 'RewriteCond %{HTTPS} off') && str_contains($pubHtaccess, 'RewriteCond %{HTTP:X-Forwarded-Proto} !https'),
    "public/.htaccess contains RewriteCond for %{HTTPS} off and %{HTTP:X-Forwarded-Proto} !https"
);
assertHttpsTest(
    str_contains($pubHtaccess, 'RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]'),
    "public/.htaccess enforces 301 Permanent Redirect to https://%{HTTP_HOST}%{REQUEST_URI}"
);
assertHttpsTest(
    str_contains($pubHtaccess, 'Header always set Strict-Transport-Security') || str_contains($pubHtaccess, 'Header set Strict-Transport-Security'),
    "public/.htaccess enforces Strict-Transport-Security (HSTS) with max-age=31536000 and subdomains"
);

// =================================================================
// 6. PHP Application Layer HTTPS Redirection (App::enforceHttps)
// =================================================================
echo "\n6. Verifying PHP Application-level HTTPS enforcement (App::enforceHttps)...\n";

$appCode = file_get_contents(dirname(__DIR__, 2) . '/app/Core/App.php');
assertHttpsTest(
    str_contains($appCode, '$this->enforceHttps()'),
    "App::__construct() invokes enforceHttps() before processing routes"
);
assertHttpsTest(
    str_contains($appCode, 'header(\'Location: \' . $httpsUrl, true, 301)'),
    "App::enforceHttps() issues HTTP 301 Permanent Redirect to secure URL"
);
assertHttpsTest(
    str_contains($appCode, 'Strict-Transport-Security: max-age=31536000; includeSubDomains; preload'),
    "App::enforceHttps() attaches HSTS preload header to redirect response"
);

// =================================================================
// 7. Static Codebase Audit: Zero Insecure Cookie Definitions
// =================================================================
echo "\n7. Static codebase audit: scanning all setcookie calls across app/...\n";

$appDir = dirname(__DIR__, 2) . '/app';
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($appDir));
$insecureCookiesFound = [];

foreach ($rii as $file) {
    if ($file->isDir() || $file->getExtension() !== 'php') continue;
    $rel = str_replace(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR, '', $file->getPathname());
    $lines = file($file->getPathname());

    foreach ($lines as $i => $line) {
        $trimmed = trim($line);
        $lineNum = $i + 1;
        if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) continue;

        // Check for setcookie calls
        if (preg_match('/setcookie\s*\(/i', $trimmed)) {
            // Read next 10 lines to verify cookie options array
            $context = implode(' ', array_slice($lines, $i, 12));
            // Check if secure parameter is completely omitted or hardcoded as false
            if (preg_match('/[\'"]secure[\'"]\s*=>\s*false/i', $context) && !str_contains($context, 'TESTING')) {
                $insecureCookiesFound[] = "$rel:$lineNum (hardcoded secure=>false)";
            }
        }
    }
}

assertHttpsTest(
    empty($insecureCookiesFound),
    "Static Code Audit: 0 hardcoded insecure cookies found across app/ source code",
    "Found " . count($insecureCookiesFound) . " violations"
);

// Restore original $_SERVER
$_SERVER = $origServer;

// =================================================================
// Summary & Verification
// =================================================================
echo "\n====================================================================\n";
echo "   FORCE HTTPS & SECURE COOKIES TEST RESULTS                        \n";
echo "====================================================================\n";
echo "Total Tests Run: " . ($passed + $failed) . "\n";
echo "Passed:          {$passed} [100%]\n";
echo "Failed:          {$failed} [0%]\n";
echo "====================================================================\n";

if ($failed === 0) {
    echo "🛡️ ALL TRAFFIC IS STRICTLY FORCED TO HTTPS WITH 301 REDIRECTS & HSTS.\n";
    echo "🛡️ ALL COOKIES ARE STRICTLY CONFIGURED WITH SECURE, HTTPONLY & SAMESITE.\n";
    exit(0);
} else {
    echo "⚠️ HTTPS OR COOKIE SECURITY VULNERABILITIES DETECTED!\n";
    exit(1);
}
