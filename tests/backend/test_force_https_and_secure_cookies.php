<?php
/**
 * NexHire - HTTPS Redirection & Secure Cookie Enforcement Behavioral Suite
 *
 * Verifies:
 * 1. Multi-vector HTTPS detection (Native SSL, Reverse Proxies, Cloudflare, Port 443, Localhost)
 * 2. Session cookie runtime parameters & php.ini directives (Secure, HttpOnly, SameSite=Lax, strict_mode)
 * 3. Live HTTP Set-Cookie headers on POST /login (remember_me=1) & POST /api/v1/auth/login under HTTPS proxy
 * 4. AuthApiController::resolveSecureCookieFlag() and setSecureCookie() behavior
 * 5. Live HTTP App::enforceHttps() 301 redirect + HSTS header on production non-local host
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
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Controllers/Api/BaseApiController.php';
require_once __DIR__ . '/../../app/Controllers/Api/v1/AuthApiController.php';

echo "====================================================================\n";
echo "   NEXHIRE FORCE HTTPS REDIRECT & SECURE COOKIES BEHAVIORAL SUITE   \n";
echo "====================================================================\n\n";

$passed = 0;
$failed = 0;

function assertHttpsTest(bool $condition, string $testName, string $details = ''): void {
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

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$origServer = $_SERVER;

// =================================================================
// 1. Multi-Vector HTTPS Detection (isHttps & isLocalhost)
// =================================================================
echo "1. Testing multi-vector HTTPS and reverse-proxy protocol detection...\n";

$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'nexhire.in';
unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_SSL'], $_SERVER['HTTP_CF_VISITOR'], $_SERVER['SERVER_PORT']);
assertHttpsTest(isHttps() === true, "isHttps() detects native SSL (HTTPS = 'on')");

$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
assertHttpsTest(isHttps() === true, "isHttps() detects SSL from X-Forwarded-Proto: https");

unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
$_SERVER['HTTP_X_FORWARDED_SSL'] = 'on';
assertHttpsTest(isHttps() === true, "isHttps() detects SSL from X-Forwarded-Ssl: on");

unset($_SERVER['HTTP_X_FORWARDED_SSL']);
$_SERVER['HTTP_CF_VISITOR'] = '{"scheme":"https"}';
assertHttpsTest(isHttps() === true, "isHttps() detects Cloudflare SSL visitor header");

unset($_SERVER['HTTP_CF_VISITOR']);
$_SERVER['SERVER_PORT'] = 443;
assertHttpsTest(isHttps() === true, "isHttps() detects standard TLS port 443");

$_SERVER['HTTPS'] = 'off';
$_SERVER['SERVER_PORT'] = 8000;
$_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
assertHttpsTest(isLocalhost() === true, "isLocalhost() identifies 127.0.0.1:8000 as local");
assertHttpsTest(isHttps() === false, "isHttps() returns false for plain HTTP on local dev");

// =================================================================
// 2. Session Cookie Security Configuration & Runtime ini State
// =================================================================
echo "\n2. Testing Session cookie security parameters & runtime ini directives...\n";

$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'nexhire.in';
$secureParams = Session::configureCookieParams();
assertHttpsTest($secureParams['httponly'] === true, "Session cookie 'httponly' is true");
assertHttpsTest($secureParams['samesite'] === 'Lax', "Session cookie 'samesite' is 'Lax'");
assertHttpsTest($secureParams['secure'] === true, "Session cookie 'secure' is true under HTTPS");

$_SERVER['HTTPS'] = 'off';
unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_SSL'], $_SERVER['HTTP_CF_VISITOR'], $_SERVER['SERVER_PORT']);
$insecureParams = Session::configureCookieParams();
assertHttpsTest($insecureParams['secure'] === false, "Session cookie 'secure' is false for local HTTP");

$rootDirProbe = dirname(__DIR__, 2);
$iniProbeFile = sys_get_temp_dir() . '/nh_ini_probe_' . bin2hex(random_bytes(4)) . '.php';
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
    'httponly' => ini_get('session.cookie_httponly'),
    'samesite' => ini_get('session.cookie_samesite'),
    'strict'   => ini_get('session.use_strict_mode'),
]);
PHP);
$cwdSave = getcwd();
chdir($rootDirProbe);
$iniOut = [];
exec('"' . (PHP_BINARY ?: 'php') . '" -d implicit_flush=0 ' . escapeshellarg($iniProbeFile), $iniOut);
if ($cwdSave !== false) chdir($cwdSave);
@unlink($iniProbeFile);
$iniVals = json_decode(implode("\n", $iniOut), true) ?: [];
assertHttpsTest(($iniVals['httponly'] ?? '') === '1', "Runtime ini session.cookie_httponly = '1'");
assertHttpsTest(strtolower((string)($iniVals['samesite'] ?? '')) === 'lax', "Runtime ini session.cookie_samesite = 'Lax'");
assertHttpsTest(($iniVals['strict'] ?? '') === '1', "Runtime ini session.use_strict_mode = '1'");

// =================================================================
// 3. setSecureCookie() & AuthApiController::resolveSecureCookieFlag()
// =================================================================
echo "\n3. Testing setSecureCookie() and AuthApiController cookie security flag...\n";
assertHttpsTest(function_exists('setSecureCookie'), "setSecureCookie() helper exists");

$apiCtrlRef = new ReflectionMethod(\App\Controllers\Api\v1\AuthApiController::class, 'resolveSecureCookieFlag');
$apiCtrlRef->setAccessible(true);
$apiCtrlInst = new \App\Controllers\Api\v1\AuthApiController();

$_SERVER['HTTPS'] = 'on';
assertHttpsTest($apiCtrlRef->invoke($apiCtrlInst) === true, "AuthApiController::resolveSecureCookieFlag() returns true under HTTPS");
$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
assertHttpsTest($apiCtrlRef->invoke($apiCtrlInst) === true, "AuthApiController::resolveSecureCookieFlag() returns true under X-Forwarded-Proto: https");
unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
assertHttpsTest($apiCtrlRef->invoke($apiCtrlInst) === false, "AuthApiController::resolveSecureCookieFlag() returns false on plain local HTTP");

// =================================================================
// 4. Live HTTP Set-Cookie Flags on Web Login & API Login (Proxied HTTPS)
// =================================================================
echo "\n4. Testing Live HTTP Set-Cookie Flags on POST /login & POST /api/v1/auth/login...\n";

$jar = sys_get_temp_dir() . '/https_cookie_jar_' . bin2hex(random_bytes(4)) . '.txt';
register_shutdown_function(static function () use ($jar): void { @unlink($jar); });

$rlFile = dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
if (is_file($rlFile)) {
    require_once $rlFile;
    if (class_exists('RateLimiter')) {
        \RateLimiter::clearLogin('audit_seeker@example.test');
    }
}

$loginGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login', 'GET', null, ['X-Forwarded-Proto: https'], $jar);
$ext = static fn (string $name): string => preg_match('/name="' . preg_quote($name, '/') . '"\s+value="([^"]*)"/', $loginGet['body'], $m)
    ? htmlspecialchars_decode($m[1], ENT_QUOTES)
    : '';
sleep(2);

$loginPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login', 'POST', [
    '_csrf_token' => $ext('_csrf_token'),
    '_form_ts'    => $ext('_form_ts'),
    '_form_sig'   => $ext('_form_sig'),
    '_form_key'   => $ext('_form_key'),
    'identifier'  => 'audit_seeker@example.test',
    'password'    => 'TestPass#2026!',
    'remember'    => '1',
], ['X-Forwarded-Proto: https'], $jar);

assertHttpsTest($loginPost['code'] === 302, "Live POST /login with remember redirects cleanly (HTTP {$loginPost['code']})");
$setCookies = [];
if (preg_match_all('/^Set-Cookie:\s*(.+)$/im', $loginGet['headers'] . "\n" . $loginPost['headers'], $cm)) {
    $setCookies = $cm[1];
}
$joinedCookies = strtolower(implode("\n", $setCookies));
assertHttpsTest(str_contains($joinedCookies, 'nexhire_session='), "Live HTTP emits nexhire_session cookie");
assertHttpsTest(str_contains($joinedCookies, 'nexhire_remember='), "Live HTTP emits nexhire_remember cookie when remember=1");
assertHttpsTest(str_contains($joinedCookies, 'httponly'), "Live Set-Cookie enforces HttpOnly");
assertHttpsTest(str_contains($joinedCookies, 'samesite=lax'), "Live Set-Cookie enforces SameSite=Lax");
assertHttpsTest(str_contains($joinedCookies, '; secure'), "Live Set-Cookie enforces Secure under X-Forwarded-Proto: https");

// API v1 token issuance cookie check
$apiLogin = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/v1/auth/token',
    'POST',
    json_encode(['email' => 'audit_seeker@example.test', 'password' => 'TestPass#2026!', 'token_format' => 'jwt']),
    ['Content-Type: application/json', 'Accept: application/json', 'X-Forwarded-Proto: https']
);
assertHttpsTest(in_array($apiLogin['code'], [200, 201], true), "Live POST /api/v1/auth/token returns HTTP 200/201 (got {$apiLogin['code']})");
preg_match_all('/^Set-Cookie:\s*(.+)$/im', $apiLogin['headers'], $apiCm);
$apiCookieStr = strtolower(implode("\n", $apiCm[1] ?? []));
assertHttpsTest(
    str_contains($apiCookieStr, 'httponly') && str_contains($apiCookieStr, 'samesite=lax') && str_contains($apiCookieStr, '; secure'),
    "Live API auth Set-Cookie enforces HttpOnly, SameSite=Lax, and Secure under HTTPS"
);

// =================================================================
// 5. Live HTTP App::enforceHttps() 301 Redirection & HSTS
// =================================================================
echo "\n5. Testing Live HTTP App::enforceHttps() 301 Redirect in Production Non-Localhost Server...\n";

$prodPort = 8011;
$rootDir = dirname(__DIR__, 2);
$prodEnv = getenv();
if (!is_array($prodEnv)) $prodEnv = [];
$prodEnv['APP_ENV'] = 'production';
$prodEnv['APP_DEBUG'] = 'false';
$prodEnv['APP_KEY'] = str_repeat('a', 64);
$prodEnv['JWT_SECRET'] = str_repeat('b', 64);
$prodEnv['DB_USER'] = 'ci_https_probe';
$prodEnv['DB_PASS'] = 'ci_https_probe_pass';
$prodEnv['DB_MIGRATION_USER'] = 'ci_https_probe';
$prodEnv['DB_MIGRATION_PASS'] = 'ci_https_probe_pass';

$prodLog = $rootDir . '/writable/logs/https_probe_server.log';
$desc = [0 => ['pipe', 'r'], 1 => ['file', $prodLog, 'a'], 2 => ['file', $prodLog, 'a']];
$cmd = '"' . (PHP_BINARY ?: 'php') . '" -S 127.0.0.1:' . $prodPort . ' -t "' . $rootDir . '/public" "' . $rootDir . '/public/index.php"';
$prodProc = proc_open($cmd, $desc, $pipes, $rootDir, $prodEnv, ['bypass_shell' => true]);
if (is_resource($prodProc) && isset($pipes[0]) && is_resource($pipes[0])) {
    fclose($pipes[0]);
}
for ($i = 0; $i < 30; $i++) {
    usleep(100000);
    $fp = @fsockopen('127.0.0.1', $prodPort, $e1, $e2, 0.2);
    if ($fp) {
        fclose($fp);
        break;
    }
}

try {
    $redirRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
        "http://127.0.0.1:{$prodPort}",
        '/jobs?sort=latest',
        'GET',
        null,
        ['Host: nexhire.example.com']
    );
    assertHttpsTest($redirRes['code'] === 301, "Live production HTTP request to non-local host returns 301 redirect (got {$redirRes['code']})");
    assertHttpsTest($redirRes['location'] === 'https://nexhire.example.com/jobs?sort=latest', "301 Location preserves exact HTTPS URL", $redirRes['location']);
    assertHttpsTest(
        stripos($redirRes['headers'], 'Strict-Transport-Security: max-age=31536000; includeSubDomains; preload') !== false,
        "301 response attaches Strict-Transport-Security preload header"
    );
} finally {
    if (is_resource($prodProc)) {
        $st = proc_get_status($prodProc);
        if (!empty($st['pid'])) {
            if (stripos(PHP_OS, 'WIN') === 0) {
                @exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' > NUL 2>&1');
            } else {
                @proc_terminate($prodProc);
            }
        }
        @proc_close($prodProc);
    }
    @unlink($prodLog);
}

$_SERVER = $origServer;

echo "\n====================================================================\n";
echo "   FORCE HTTPS & SECURE COOKIES TEST RESULTS                        \n";
echo "====================================================================\n";
echo "Total Tests Run: " . ($passed + $failed) . "\n";
echo "Passed:          {$passed}\n";
echo "Failed:          {$failed}\n";
echo "====================================================================\n";

exit($failed > 0 ? 1 : 0);
