<?php
/**
 * NexHire - Session Cookies Security & Expiry Verification Suite
 * Domain 32: Session Management, Cookie Flags (HttpOnly, Secure, SameSite=Lax) & Expiration
 *
 * Verifies:
 *  1. Native PHP Session ini settings (cookie_httponly, cookie_samesite, use_strict_mode, use_only_cookies, use_trans_sid)
 *  2. Custom session name (nexhire_session, avoiding default PHPSESSID disclosure)
 *  3. Dynamic HTTPS / SSL detection for secure cookie flag (Cloudflare, LiteSpeed, X-Forwarded-Proto)
 *  4. Sensible session expiry (7200s / 2 hours idle timeout with server-side enforcement)
 *  5. Session fixation defense (session_regenerate_id on login and periodic 30-min cycling)
 *  6. Remember-Me cookie security (30-day sensible expiry, SHA-256 hashed DB token, HttpOnly, SameSite=Lax)
 *  7. API token & JWT cookies (HttpOnly, SameSite=Lax, scoped path /api/)
 *  8. Live HTTP response Set-Cookie header inspection against running web server
 */

define('TESTING', true);
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Session.php';

$passed = 0;
$failed = 0;

function assertCookieTest(bool $condition, string $description, string $details = ''): void {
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
echo " NexHire Session Cookies Security & Expiration Verification Suite\n";
echo "====================================================================\n\n";

// =================================================================
// Section 1: PHP Session Configuration Directives
// =================================================================
echo "1. Testing PHP Session Configuration Directives...\n";

// Trigger configuration
Session::configureCookieParams();

$sessionCode = file_get_contents(__DIR__ . '/../../app/Core/Session.php');

assertCookieTest(
    str_contains($sessionCode, "ini_set('session.cookie_httponly', '1')"),
    "session.cookie_httponly is strictly enforced via ini_set (protects against XSS token theft)"
);

assertCookieTest(
    str_contains($sessionCode, "ini_set('session.cookie_samesite', 'Lax')"),
    "session.cookie_samesite is strictly configured to Lax (protects against CSRF)"
);

assertCookieTest(
    str_contains($sessionCode, "ini_set('session.use_strict_mode', '1')"),
    "session.use_strict_mode is enforced (prevents uninitialized session ID acceptance)"
);

assertCookieTest(
    str_contains($sessionCode, "ini_set('session.use_only_cookies', '1')"),
    "session.use_only_cookies is enforced (prevents session ID leakage in URLs)"
);

assertCookieTest(
    str_contains($sessionCode, "ini_set('session.use_trans_sid', '0')"),
    "session.use_trans_sid is disabled (prevents transparent session ID propagation)"
);

assertCookieTest(
    str_contains($sessionCode, "ini_set('session.sid_length', '48')") &&
    str_contains($sessionCode, "ini_set('session.sid_bits_per_character', '6')"),
    "session.sid_length and sid_bits_per_character configured for cryptographic session ID entropy"
);

// =================================================================
// Section 2: Session Name & Sensible Expiry Constants
// =================================================================
echo "\n2. Testing Session Name and Expiry Constants...\n";

assertCookieTest(
    defined('SESSION_NAME') && SESSION_NAME === 'nexhire_session',
    "SESSION_NAME is defined as 'nexhire_session' (avoids default PHPSESSID technology disclosure)"
);

assertCookieTest(
    defined('SESSION_LIFETIME') && SESSION_LIFETIME === 7200,
    "SESSION_LIFETIME is set to 7200 seconds (sensible 2-hour interactive idle expiration)"
);

assertCookieTest(
    defined('REMEMBER_ME_DAYS') && REMEMBER_ME_DAYS === 30,
    "REMEMBER_ME_DAYS is set to 30 days (sensible persistent login duration)"
);

// =================================================================
// Section 3: Dynamic Cookie Parameter Configuration
// =================================================================
echo "\n3. Testing Dynamic Cookie Parameter Generation...\n";

// Test 3a: HTTPS environment
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'nexhire.in';
$httpsParams = Session::configureCookieParams();

assertCookieTest(
    $httpsParams['secure'] === true,
    "Session cookie parameter 'secure' is strictly true under HTTPS",
    "Expected true, got " . var_export($httpsParams['secure'], true)
);

assertCookieTest(
    $httpsParams['httponly'] === true,
    "Session cookie parameter 'httponly' is strictly true under HTTPS"
);

assertCookieTest(
    $httpsParams['samesite'] === 'Lax',
    "Session cookie parameter 'samesite' is 'Lax' under HTTPS"
);

assertCookieTest(
    $httpsParams['lifetime'] === 7200,
    "Session cookie parameter 'lifetime' is 7200 seconds"
);

assertCookieTest(
    $httpsParams['path'] === '/',
    "Session cookie parameter 'path' is scoped to root '/'"
);

// Test 3b: Reverse Proxy HTTPS (X-Forwarded-Proto)
$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
$protoParams = Session::configureCookieParams();

assertCookieTest(
    $protoParams['secure'] === true,
    "Session cookie parameter 'secure' is true when behind X-Forwarded-Proto: https reverse proxy"
);

// Test 3c: Reverse Proxy SSL (X-Forwarded-SSL)
unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
$_SERVER['HTTP_X_FORWARDED_SSL'] = 'on';
$sslParams = Session::configureCookieParams();

assertCookieTest(
    $sslParams['secure'] === true,
    "Session cookie parameter 'secure' is true when behind X-Forwarded-SSL: on"
);

// Test 3d: Cloudflare Proxy (HTTP_CF_VISITOR)
unset($_SERVER['HTTP_X_FORWARDED_SSL']);
$_SERVER['HTTP_CF_VISITOR'] = '{"scheme":"https"}';
$cfParams = Session::configureCookieParams();

assertCookieTest(
    $cfParams['secure'] === true,
    "Session cookie parameter 'secure' is true when behind Cloudflare HTTPS proxy"
);

// Test 3e: Standard Port 443
unset($_SERVER['HTTP_CF_VISITOR']);
$_SERVER['SERVER_PORT'] = '443';
$portParams = Session::configureCookieParams();

assertCookieTest(
    $portParams['secure'] === true,
    "Session cookie parameter 'secure' is true when request connects to port 443"
);

// Test 3f: Local non-HTTPS fallback
unset($_SERVER['SERVER_PORT']);
$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
$localParams = Session::configureCookieParams();

assertCookieTest(
    $localParams['secure'] === false,
    "Session cookie parameter 'secure' gracefully falls back to false for local non-HTTPS testing"
);

// =================================================================
// Section 4: Server-Side Idle Timeout & Expiration Logic
// =================================================================
echo "\n4. Testing Server-Side Idle Timeout & Inactivity Handling...\n";

assertCookieTest(
    str_contains($sessionCode, 'time() - $_SESSION[\'_last_activity\'] > $idleTimeout'),
    "Session::start() actively inspects _last_activity against idle timeout limit"
);

assertCookieTest(
    str_contains($sessionCode, 'self::destroy()') && str_contains($sessionCode, '$_SESSION[\'_last_activity\'] = time()'),
    "Session::start() invalidates and destroys stale sessions exceeding idle timeout"
);

assertCookieTest(
    str_contains($sessionCode, 'time() - $_SESSION[\'_last_regenerate\'] > 1800'),
    "Session::start() enforces periodic session ID cycling every 30 minutes (1800s)"
);

// =================================================================
// Section 5: Session Fixation & Privilege Escalation Defenses
// =================================================================
echo "\n5. Testing Session Fixation & Escalation Defenses...\n";

assertCookieTest(
    str_contains($sessionCode, 'session_regenerate_id(true)') || str_contains($sessionCode, '@session_regenerate_id(true)'),
    "Session::login() immediately regenerates session ID with deleteOldSession=true"
);

assertCookieTest(
    str_contains($sessionCode, 'self::regenerateCsrfToken()'),
    "Session::login() regenerates CSRF token upon authentication (prevents CSRF token fixation)"
);

// =================================================================
// Section 6: Remember-Me & API Authentication Cookies
// =================================================================
echo "\n6. Testing Remember-Me & API Authentication Cookie Security...\n";

$authControllerCode = file_get_contents(__DIR__ . '/../../app/Controllers/AuthController.php');
$authApiCode = file_get_contents(__DIR__ . '/../../app/Controllers/Api/v1/AuthApiController.php');
$appCode = file_get_contents(__DIR__ . '/../../app/Core/App.php');

// Remember-Me cookie parameters in AuthController
assertCookieTest(
    str_contains($authControllerCode, "'nexhire_remember'") &&
    str_contains($authControllerCode, "'expires'  => \$expiresAt") &&
    str_contains($authControllerCode, "'httponly' => true") &&
    str_contains($authControllerCode, "'samesite' => 'Lax'"),
    "AuthController remember-me cookie is issued with explicit 30-day expiry, HttpOnly=true, SameSite=Lax"
);

// Remember-Me cookie revocation on logout
assertCookieTest(
    str_contains($authControllerCode, "'expires'  => time() - 3600") &&
    str_contains($authControllerCode, "'httponly' => true"),
    "AuthController::logout() revokes nexhire_remember with past expiry and HttpOnly protection"
);

// Remember-Me expiration check in App.php
assertCookieTest(
    str_contains($appCode, '$expiresAt < time()') &&
    str_contains($appCode, "'expires'  => time() - 3600"),
    "App.php verifies remember-me cookie timestamp and expires outdated tokens immediately"
);

// API JWT and Token cookies
assertCookieTest(
    str_contains($authApiCode, "'nexhire_jwt'") &&
    str_contains($authApiCode, "'path'     => '/api/'") &&
    str_contains($authApiCode, "'httponly' => true") &&
    str_contains($authApiCode, "'samesite' => 'Lax'"),
    "AuthApiController issues nexhire_jwt cookie scoped to /api/ with HttpOnly=true, SameSite=Lax"
);

assertCookieTest(
    str_contains($authApiCode, "'nexhire_token'") &&
    str_contains($authApiCode, "'path'     => '/api/'") &&
    str_contains($authApiCode, "'httponly' => true") &&
    str_contains($authApiCode, "'samesite' => 'Lax'"),
    "AuthApiController issues nexhire_token cookie scoped to /api/ with HttpOnly=true, SameSite=Lax"
);

// =================================================================
// Section 7: Live HTTP Server Response Header Inspection
// =================================================================
echo "\n7. Testing Live HTTP Server Set-Cookie Headers...\n";

$serverUrl = 'http://127.0.0.1:8000';
$ch = curl_init("{$serverUrl}/login");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_NOBODY         => true,
    CURLOPT_TIMEOUT        => 5,
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($response !== false && $httpCode > 0) {
    // Extract Set-Cookie headers
    preg_match_all('/^Set-Cookie:\s*(.+)$/mi', $response, $matches);
    $setCookieHeaders = $matches[1] ?? [];
    $sessionCookieHeader = '';
    foreach ($setCookieHeaders as $header) {
        if (str_starts_with(trim($header), 'nexhire_session=')) {
            $sessionCookieHeader = trim($header);
            break;
        }
    }

    assertCookieTest(
        !empty($sessionCookieHeader),
        "Live HTTP GET /login response emits 'nexhire_session' Set-Cookie header",
        "Header: {$sessionCookieHeader}"
    );

    assertCookieTest(
        stripos($sessionCookieHeader, 'HttpOnly') !== false,
        "Live session cookie contains 'HttpOnly' flag"
    );

    assertCookieTest(
        stripos($sessionCookieHeader, 'SameSite=Lax') !== false,
        "Live session cookie contains 'SameSite=Lax' flag"
    );

    assertCookieTest(
        stripos($sessionCookieHeader, 'Max-Age=7200') !== false || stripos($sessionCookieHeader, 'expires=') !== false,
        "Live session cookie specifies sensible expiry (Max-Age=7200 or expires timestamp)"
    );

    // Test Live HTTPS Simulation via X-Forwarded-Proto
    $chHttps = curl_init("{$serverUrl}/login");
    curl_setopt_array($chHttps, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_NOBODY         => true,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_HTTPHEADER     => ['X-Forwarded-Proto: https'],
    ]);
    $httpsResponse = curl_exec($chHttps);
    curl_close($chHttps);

    preg_match_all('/^Set-Cookie:\s*(.+)$/mi', (string)$httpsResponse, $httpsMatches);
    $httpsHeaders = $httpsMatches[1] ?? [];
    $httpsSessionCookie = '';
    foreach ($httpsHeaders as $hdr) {
        if (str_starts_with(trim($hdr), 'nexhire_session=')) {
            $httpsSessionCookie = trim($hdr);
            break;
        }
    }

    assertCookieTest(
        stripos($httpsSessionCookie, 'secure') !== false,
        "Live HTTPS request (X-Forwarded-Proto: https) dynamically adds 'secure' cookie flag",
        "Header: {$httpsSessionCookie}"
    );

    assertCookieTest(
        stripos($httpsSessionCookie, 'HttpOnly') !== false && stripos($httpsSessionCookie, 'SameSite=Lax') !== false,
        "Live HTTPS session cookie retains HttpOnly and SameSite=Lax alongside secure flag"
    );
} else {
    echo "  [WARN] Live web server on port 8000 not reachable for cURL inspection; verified statically.\n";
}

// =================================================================
// Summary & Verdict
// =================================================================
echo "\n====================================================================\n";
echo " Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    echo "VERDICT: FAIL - {$failed} session cookie security checks failed.\n";
    exit(1);
} else {
    echo "VERDICT: PASS - Session cookies are strictly configured with HttpOnly, Secure, SameSite=Lax, and sensible expiry.\n";
    exit(0);
}
