<?php
/**
 * NexHire - Session Cookies Security & Expiry Verification Suite
 *
 * Verifies session security behavior end-to-end via runtime PHP session engine,
 * Session::configureCookieParams(), and live HTTP Set-Cookie headers:
 *  1. Runtime PHP session ini settings (cookie_httponly, cookie_samesite, strict_mode, entropy)
 *  2. Custom session name & sensible lifetime constants
 *  3. Dynamic HTTPS / proxy cookie flags
 *  4. Server-side idle timeout invalidation & 30-minute periodic session ID regeneration
 *  5. Live HTTP session fixation defense (SID & CSRF rotation on login), Remember-Me lifecycle, & API JWT/token cookies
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

$origServer = $_SERVER;

// =================================================================
// Section 1: Runtime PHP Session Configuration Directives
// =================================================================
echo "1. Testing Runtime PHP Session Configuration Directives...\n";

$rootIni = dirname(__DIR__, 2);
$iniProbeFile = sys_get_temp_dir() . '/nh_sess_ini_' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($iniProbeFile, <<<'PHP'
<?php
ob_start();
define('TESTING', true);
require_once 'app/Config/constants.php';
require_once 'app/Core/helpers.php';
require_once 'app/Core/Session.php';
Session::configureCookieParams();
ob_end_clean();
echo json_encode([
    'httponly'     => ini_get('session.cookie_httponly'),
    'samesite'     => ini_get('session.cookie_samesite'),
    'strict'       => ini_get('session.use_strict_mode'),
    'only_cookies' => ini_get('session.use_only_cookies'),
    'trans_sid'    => ini_get('session.use_trans_sid'),
    'sid_len'      => ini_get('session.sid_length'),
    'sid_bits'     => ini_get('session.sid_bits_per_character'),
]);
PHP);
$cwdIni = getcwd();
chdir($rootIni);
$iniOutLines = [];
exec('"' . (PHP_BINARY ?: 'php') . '" -d implicit_flush=0 ' . escapeshellarg($iniProbeFile), $iniOutLines);
if ($cwdIni !== false) chdir($cwdIni);
@unlink($iniProbeFile);
$iniMap = json_decode(implode("\n", $iniOutLines), true) ?: [];

assertCookieTest(($iniMap['httponly'] ?? '') === '1', "session.cookie_httponly is strictly enforced ('1')");
assertCookieTest(strtolower((string)($iniMap['samesite'] ?? '')) === 'lax', "session.cookie_samesite is configured to Lax");
assertCookieTest(($iniMap['strict'] ?? '') === '1', "session.use_strict_mode is enforced ('1')");
assertCookieTest(($iniMap['only_cookies'] ?? '') === '1', "session.use_only_cookies is enforced ('1')");
assertCookieTest(($iniMap['trans_sid'] ?? '') === '0', "session.use_trans_sid is disabled ('0')");
assertCookieTest(
    ($iniMap['sid_len'] ?? '') === '48' && ($iniMap['sid_bits'] ?? '') === '6',
    "session.sid_length (48) and sid_bits_per_character (6) configured for cryptographic session ID entropy"
);

// =================================================================
// Section 2: Session Name & Sensible Expiry Constants
// =================================================================
echo "\n2. Testing Session Name and Expiry Constants...\n";

assertCookieTest(defined('SESSION_NAME') && SESSION_NAME === 'nexhire_session', "SESSION_NAME is 'nexhire_session'");
assertCookieTest(defined('SESSION_LIFETIME') && SESSION_LIFETIME === 7200, "SESSION_LIFETIME is 7200 seconds");
assertCookieTest(defined('REMEMBER_ME_DAYS') && REMEMBER_ME_DAYS === 30, "REMEMBER_ME_DAYS is 30 days");

// =================================================================
// Section 3: Dynamic Cookie Parameter Configuration
// =================================================================
echo "\n3. Testing Dynamic Cookie Parameter Generation...\n";

$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'nexhire.in';
unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_SSL'], $_SERVER['HTTP_CF_VISITOR'], $_SERVER['SERVER_PORT']);
$httpsParams = Session::configureCookieParams();

assertCookieTest($httpsParams['secure'] === true, "Cookie 'secure' is true under HTTPS");
assertCookieTest($httpsParams['httponly'] === true, "Cookie 'httponly' is true under HTTPS");
assertCookieTest($httpsParams['samesite'] === 'Lax', "Cookie 'samesite' is 'Lax' under HTTPS");
assertCookieTest($httpsParams['lifetime'] === 7200, "Cookie 'lifetime' is 7200 seconds");
assertCookieTest($httpsParams['path'] === '/', "Cookie 'path' is '/'");

$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
assertCookieTest(Session::configureCookieParams()['secure'] === true, "Cookie 'secure' is true with X-Forwarded-Proto: https");

unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
$_SERVER['HTTP_X_FORWARDED_SSL'] = 'on';
assertCookieTest(Session::configureCookieParams()['secure'] === true, "Cookie 'secure' is true with X-Forwarded-SSL: on");

unset($_SERVER['HTTP_X_FORWARDED_SSL']);
$_SERVER['HTTP_CF_VISITOR'] = '{"scheme":"https"}';
assertCookieTest(Session::configureCookieParams()['secure'] === true, "Cookie 'secure' is true behind Cloudflare HTTPS proxy");

unset($_SERVER['HTTP_CF_VISITOR']);
$_SERVER['SERVER_PORT'] = '443';
assertCookieTest(Session::configureCookieParams()['secure'] === true, "Cookie 'secure' is true on port 443");

unset($_SERVER['SERVER_PORT']);
$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
assertCookieTest(Session::configureCookieParams()['secure'] === false, "Cookie 'secure' falls back to false on local HTTP");

$_SERVER = $origServer;

// =================================================================
// Section 4: Runtime Server-Side Idle Timeout & ID Cycling
// =================================================================
echo "\n4. Testing Runtime Idle Timeout & Periodic ID Cycling...\n";

$root = dirname(__DIR__, 2);
$probeFile = sys_get_temp_dir() . '/nh_sess_cycle_' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($probeFile, <<<'PHP'
<?php
ob_start();
define('TESTING', true);
require_once 'app/Config/constants.php';
require_once 'app/Core/helpers.php';
require_once 'app/Core/Session.php';
Session::start();
$sid1 = session_id();
$_SESSION['user_id'] = 999;
$_SESSION['_last_regenerate'] = time() - 1900;
session_write_close();
$_COOKIE[SESSION_NAME] = $sid1;
Session::start();
$sid2 = session_id();
$_SESSION['user_id'] = 999;
$_SESSION['_last_activity'] = time() - 7300;
session_write_close();
$_COOKIE[SESSION_NAME] = $sid2;
Session::start();
$wiped = !isset($_SESSION['user_id']);
$sid3 = session_id();
@session_destroy();
ob_end_clean();
echo json_encode(['sid1' => $sid1, 'sid2' => $sid2, 'sid3' => $sid3, 'rotated' => ($sid1 !== '' && $sid2 !== $sid1), 'wiped' => $wiped]);
PHP);

$probeOut = [];
$probeCmd = '"' . (PHP_BINARY ?: 'php') . '" -d implicit_flush=0 ' . escapeshellarg($probeFile);
$cwdSave = getcwd();
chdir($root);
exec($probeCmd, $probeOut, $probeRc);
if ($cwdSave !== false) chdir($cwdSave);
@unlink($probeFile);
$probeJson = json_decode(implode("\n", $probeOut), true) ?: [];

assertCookieTest(!empty($probeJson['rotated']), "Session::start() regenerates session ID after 30 minutes (1800s)");
assertCookieTest(!empty($probeJson['wiped']), "Session::start() invalidates and wipes stale sessions past idle timeout (7200s)");

// =================================================================
// Section 5: Live HTTP Set-Cookie, Fixation Defense, Remember-Me & API Cookies
// =================================================================
echo "\n5. Testing Live HTTP Set-Cookie Headers, Fixation Defense & Token Cookies...\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];

$jar = sys_get_temp_dir() . '/sess_cookie_' . bin2hex(random_bytes(4)) . '.txt';
register_shutdown_function(static function () use ($jar): void { @unlink($jar); });

$loginGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login', 'GET', null, [], $jar);
preg_match_all('/^Set-Cookie:\s*(.+)$/im', $loginGet['headers'], $mGet);
$sessionCookieHeader = '';
foreach ($mGet[1] ?? [] as $hdr) {
    if (str_starts_with(trim($hdr), 'nexhire_session=')) {
        $sessionCookieHeader = trim($hdr);
        break;
    }
}

assertCookieTest(!empty($sessionCookieHeader), "Live GET /login emits 'nexhire_session' Set-Cookie header");
assertCookieTest(stripos($sessionCookieHeader, 'HttpOnly') !== false, "Live session cookie contains 'HttpOnly'");
assertCookieTest(stripos($sessionCookieHeader, 'SameSite=Lax') !== false, "Live session cookie contains 'SameSite=Lax'");
assertCookieTest(
    stripos($sessionCookieHeader, 'Max-Age=7200') !== false || stripos($sessionCookieHeader, 'expires=') !== false,
    "Live session cookie specifies 7200s / expires lifetime"
);

// Extract initial session ID & form CSRF tokens before login
$preLoginSid = preg_match('/nexhire_session=([^;]+)/i', $sessionCookieHeader, $mSid) ? $mSid[1] : '';
$ext = static fn (string $name): string => preg_match('/name="' . preg_quote($name, '/') . '"\s+value="([^"]*)"/', $loginGet['body'], $m)
    ? htmlspecialchars_decode($m[1], ENT_QUOTES)
    : '';
$preCsrf = $ext('_csrf_token');
sleep(2);

$rlFile = dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
if (is_file($rlFile)) {
    require_once $rlFile;
    if (class_exists('RateLimiter')) {
        \RateLimiter::clearLogin('audit_seeker@example.test');
    }
}

$loginPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login', 'POST', [
    '_csrf_token' => $preCsrf,
    '_form_ts'    => $ext('_form_ts'),
    '_form_sig'   => $ext('_form_sig'),
    '_form_key'   => $ext('_form_key'),
    'identifier'  => 'audit_seeker@example.test',
    'password'    => 'TestPass#2026!',
    'remember'    => '1',
], ['X-Forwarded-Proto: https'], $jar);

preg_match_all('/^Set-Cookie:\s*(.+)$/im', $loginPost['headers'], $mPost);
$postHeaders = $mPost[1] ?? [];
$postSid = '';
$rememberHdr = '';
$httpsSessHdr = '';
foreach ($postHeaders as $hdr) {
    $t = trim($hdr);
    if (str_starts_with($t, 'nexhire_session=') && preg_match('/nexhire_session=([^;]+)/i', $t, $sm)) {
        $postSid = $sm[1];
        $httpsSessHdr = $t;
    }
    if (str_starts_with($t, 'nexhire_remember=')) {
        $rememberHdr = $t;
    }
}

assertCookieTest($loginPost['code'] === 302, "Live POST /login with remember=1 succeeds (HTTP {$loginPost['code']})");
assertCookieTest($postSid !== '' && $postSid !== $preLoginSid, "Live login regenerates nexhire_session ID (session fixation defense)");
assertCookieTest(
    stripos($httpsSessHdr, 'secure') !== false && stripos($httpsSessHdr, 'HttpOnly') !== false && stripos($httpsSessHdr, 'SameSite=Lax') !== false,
    "Live HTTPS POST /login session cookie carries Secure, HttpOnly, and SameSite=Lax"
);
assertCookieTest(
    $rememberHdr !== '' && stripos($rememberHdr, 'HttpOnly') !== false && stripos($rememberHdr, 'SameSite=Lax') !== false && stripos($rememberHdr, 'secure') !== false && stripos($rememberHdr, 'expires=') !== false,
    "Live Remember-Me cookie issued with 30-day expires, HttpOnly, SameSite=Lax, and Secure under HTTPS"
);

// Verify CSRF rotation after login on authenticated page
$dashRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/dashboard', 'GET', null, [], $jar);
preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $dashRes['body'], $mDashCsrf);
$postCsrf = $mDashCsrf[1] ?? '';
assertCookieTest($postCsrf !== '' && $postCsrf !== $preCsrf, "CSRF token rotates upon authentication (prevents CSRF fixation)");

// Verify POST /logout revokes nexhire_remember with past expiry + HttpOnly
$logoutRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/logout', 'POST', [
    '_csrf_token' => $postCsrf,
], ['X-Forwarded-Proto: https'], $jar);
preg_match_all('/^Set-Cookie:\s*(.+)$/im', $logoutRes['headers'], $mLogout);
$logoutRemember = '';
foreach ($mLogout[1] ?? [] as $hdr) {
    if (str_starts_with(trim($hdr), 'nexhire_remember=')) {
        $logoutRemember = trim($hdr);
        break;
    }
}
$logoutExpired = false;
if (preg_match('/expires=([^;]+)/i', $logoutRemember, $mExp)) {
    $expTs = strtotime(trim($mExp[1]));
    $logoutExpired = ($expTs !== false && $expTs < time());
}
assertCookieTest(
    $logoutRemember !== '' && stripos($logoutRemember, 'HttpOnly') !== false && $logoutExpired,
    "Live POST /logout revokes nexhire_remember with past expiration and HttpOnly",
    $logoutRemember
);

// Verify API JWT and token cookies under HTTPS proxy (/api/v1/auth/token)
$apiJwt = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/v1/auth/token',
    'POST',
    json_encode(['email' => 'audit_seeker@example.test', 'password' => 'TestPass#2026!', 'token_format' => 'jwt']),
    ['Content-Type: application/json', 'Accept: application/json', 'X-Forwarded-Proto: https']
);
preg_match_all('/^Set-Cookie:\s*(.+)$/im', $apiJwt['headers'], $mApiJwt);
$jwtHdr = '';
foreach ($mApiJwt[1] ?? [] as $hdr) {
    $t = trim($hdr);
    if (str_starts_with($t, 'nexhire_jwt=')) $jwtHdr = $t;
}
assertCookieTest(
    $jwtHdr !== '' && stripos($jwtHdr, 'path=/api/') !== false && stripos($jwtHdr, 'HttpOnly') !== false && stripos($jwtHdr, 'SameSite=Lax') !== false && stripos($jwtHdr, 'secure') !== false,
    "Live POST /api/v1/auth/token (jwt) issues nexhire_jwt cookie scoped to /api/ with HttpOnly, SameSite=Lax, Secure",
    $jwtHdr
);

$apiOpaque = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/v1/auth/token',
    'POST',
    json_encode(['email' => 'audit_seeker@example.test', 'password' => 'TestPass#2026!', 'token_format' => 'opaque']),
    ['Content-Type: application/json', 'Accept: application/json', 'X-Forwarded-Proto: https']
);
preg_match_all('/^Set-Cookie:\s*(.+)$/im', $apiOpaque['headers'], $mApiOpq);
$tokHdr = '';
foreach ($mApiOpq[1] ?? [] as $hdr) {
    $t = trim($hdr);
    if (str_starts_with($t, 'nexhire_token=')) $tokHdr = $t;
}
assertCookieTest(
    $tokHdr !== '' && stripos($tokHdr, 'path=/api/') !== false && stripos($tokHdr, 'HttpOnly') !== false && stripos($tokHdr, 'SameSite=Lax') !== false && stripos($tokHdr, 'secure') !== false,
    "Live POST /api/v1/auth/token (opaque) issues nexhire_token cookie scoped to /api/ with HttpOnly, SameSite=Lax, Secure",
    $tokHdr
);

echo "\n====================================================================\n";
echo " Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    echo "VERDICT: FAIL - {$failed} session cookie security checks failed.\n";
    exit(1);
}
echo "VERDICT: PASS - Session cookies are strictly configured with HttpOnly, Secure, SameSite=Lax, and sensible expiry.\n";
exit(0);
