<?php
/**
 * NexHire - Production Debug Mode Suppression & Information Disclosure Defense Test Suite
 *
 * Verifies behavior end-to-end without source string greps or hostinger_live/ dependencies:
 * 1. Subprocess runtime under APP_ENV=production + APP_DEBUG=true forces APP_DEBUG=false, display_errors='0', log_errors='1'.
 * 2. Web server configs (.htaccess & .user.ini) enforce display_errors=Off, display_startup_errors=Off, log_errors=On.
 * 3. Real ErrorHandler::renderErrorResponse() in production renders clean generic HTML (500.php) & JSON without traces/secrets/paths.
 * 4. Real BaseApiController::respondServerError() in production strips exception class, file/line, and raw message.
 * 5. Real getDB() failure in production renders clean 503 maintenance view (HTML & AJAX JSON) without credential/DSN leaks.
 * 6. Real otp-verify.php & verify-account.php suppress Dev OTP helper banners when rendered under production APP_ENV.
 * 7. formatSafeStackTrace() and redactSensitiveSecrets() strip JWTs, sk-/rzp_live keys, function args, and passwords.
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
$testNum = 0;

function assertTest(string $description, bool $condition, string $detail = ''): void {
    global $passed, $failed, $testNum;
    $testNum++;
    if ($condition) {
        $passed++;
        echo "  [PASS] #{$testNum} - {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] #{$testNum} - {$description} " . ($detail ? "({$detail})" : "") . "\n";
    }
}

function runProdProbe(string $phpBody): string {
    $root = str_replace('\\', '/', dirname(__DIR__, 2));
    $tmp = sys_get_temp_dir() . '/nh_prod_probe_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($tmp, str_replace('__ROOT__', $root, $phpBody));
    $out = [];
    exec('"' . (PHP_BINARY ?: 'php') . '" ' . escapeshellarg($tmp) . ' 2>&1', $out);
    @unlink($tmp);
    return implode("\n", $out);
}

/**
 * Execute a probe script through PHP's built-in HTTP server (non-CLI SAPI)
 * so web-only error/503 handlers run identically to Apache/LiteSpeed.
 *
 * @return array{status:int,body:string}
 */
function runProdHttpProbe(string $phpBody, string $path = '/', string $accept = 'text/html'): array {
    $root = str_replace('\\', '/', dirname(__DIR__, 2));
    $tmp = sys_get_temp_dir() . '/nh_prod_http_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($tmp, str_replace('__ROOT__', $root, $phpBody));

    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$sock) {
        @unlink($tmp);
        return ['status' => 0, 'body' => "Failed to allocate ephemeral port: {$errstr}"];
    }
    $addr = stream_socket_get_name($sock, false);
    fclose($sock);
    $port = (int)substr((string)$addr, strrpos((string)$addr, ':') + 1);

    $cmd = [PHP_BINARY ?: 'php', '-S', "127.0.0.1:{$port}", $tmp];
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open($cmd, $descriptors, $pipes, $root);
    if (!is_resource($proc)) {
        @unlink($tmp);
        return ['status' => 0, 'body' => 'Failed to start probe HTTP server'];
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    // Wait briefly for server socket to listen
    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        $conn = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.1);
        if ($conn) {
            fclose($conn);
            $ready = true;
            break;
        }
        usleep(50000);
    }

    $status = 0;
    $body = '';
    if ($ready) {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Accept: {$accept}\r\nConnection: close\r\n",
                'ignore_errors' => true,
                'timeout' => 10,
            ],
        ]);
        $rawBody = @file_get_contents("http://127.0.0.1:{$port}{$path}", false, $ctx);
        $body = is_string($rawBody) ? $rawBody : '';
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $status = (int)$m[1];
        }
    }

    proc_terminate($proc);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    @unlink($tmp);

    return ['status' => $status, 'body' => $body];
}

echo "========================================================================\n";
echo "   NexHire Production Debug Suppression & Zero Info Disclosure Tests\n";
echo "========================================================================\n\n";

$root = dirname(__DIR__, 2);

// =====================================================================
// Section 1: Runtime Production Environment & INI Enforcement
// =====================================================================
echo "Section 1: Helper Functions & Runtime Production Detection\n";

assertTest("isProduction() helper exists", function_exists('isProduction'));
assertTest("isDebug() helper exists", function_exists('isDebug'));
assertTest("formatSafeStackTrace() helper exists", function_exists('formatSafeStackTrace'));
assertTest("redactSensitiveSecrets() helper exists", function_exists('redactSensitiveSecrets'));

$envJson = runProdProbe(<<<'PHP'
<?php
putenv('APP_ENV=production');
putenv('APP_DEBUG=true');
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_DEBUG'] = 'true';
require '__ROOT__/app/Config/constants.php';
require '__ROOT__/app/Core/helpers.php';
require '__ROOT__/app/Core/ErrorHandler.php';
\App\Core\ErrorHandler::register();
echo json_encode([
    'env' => APP_ENV,
    'debug' => APP_DEBUG,
    'isProd' => isProduction(),
    'isDebug' => isDebug(),
    'display_errors' => ini_get('display_errors'),
    'display_startup_errors' => ini_get('display_startup_errors'),
    'html_errors' => ini_get('html_errors'),
    'log_errors' => ini_get('log_errors'),
]);
PHP);
$subResult = json_decode($envJson, true) ?: [];

assertTest("In production, APP_ENV resolves to 'production'", ($subResult['env'] ?? null) === 'production');
assertTest("In production, APP_DEBUG is strictly FALSE even when env requests true", ($subResult['debug'] ?? true) === false);
assertTest("In production, isProduction() returns TRUE", ($subResult['isProd'] ?? false) === true);
assertTest("In production, isDebug() returns FALSE", ($subResult['isDebug'] ?? true) === false);
assertTest("In production, display_errors is '0'/''", in_array((string)($subResult['display_errors'] ?? '1'), ['0', ''], true));
assertTest("In production, display_startup_errors is '0'/''", in_array((string)($subResult['display_startup_errors'] ?? '1'), ['0', ''], true));
assertTest("In production, log_errors is enabled ('1'/'On')", in_array((string)($subResult['log_errors'] ?? '0'), ['1', 'On'], true));

// =====================================================================
// Section 2: Web Server Configuration Defense (.htaccess & .user.ini)
// =====================================================================
echo "\nSection 2: Web Server Configuration Defense (.htaccess & .user.ini)\n";

$rootHtaccess = (string)file_get_contents($root . '/.htaccess');
assertTest("Root .htaccess disables display_errors", str_contains($rootHtaccess, 'php_flag display_errors Off'));
assertTest("Root .htaccess disables display_startup_errors", str_contains($rootHtaccess, 'php_flag display_startup_errors Off'));
assertTest("Root .htaccess disables html_errors", str_contains($rootHtaccess, 'php_flag html_errors Off'));

$pubHtaccess = (string)file_get_contents($root . '/public/.htaccess');
assertTest("Public .htaccess disables display_errors", str_contains($pubHtaccess, 'php_flag display_errors Off'));
assertTest("Public .htaccess disables display_startup_errors", str_contains($pubHtaccess, 'php_flag display_startup_errors Off'));

$rootUserIni = @parse_ini_file($root . '/.user.ini') ?: [];
assertTest("Root .user.ini parses display_errors = Off", empty($rootUserIni['display_errors']));
assertTest("Root .user.ini parses display_startup_errors = Off", empty($rootUserIni['display_startup_errors']));
assertTest("Root .user.ini parses log_errors = On", !empty($rootUserIni['log_errors']));

$pubUserIni = @parse_ini_file($root . '/public/.user.ini') ?: [];
assertTest("Public .user.ini parses display_errors = Off", empty($pubUserIni['display_errors']));
assertTest("Public .user.ini parses display_startup_errors = Off", empty($pubUserIni['display_startup_errors']));

// =====================================================================
// Section 3: Runtime Production HTML & JSON Error Containment
// =====================================================================
echo "\nSection 3: Runtime Production Exception Containment (HTML 500 & JSON)\n";

$html500Out = runProdProbe(<<<'PHP'
<?php
putenv('APP_ENV=production');
putenv('APP_DEBUG=true');
putenv('APP_KEY=' . str_repeat('a', 64));
putenv('DB_USER=ci_probe_user');
putenv('DB_PASS=ci_probe_secret_98765');
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_DEBUG'] = 'true';
$_ENV['APP_KEY'] = str_repeat('a', 64);
$_ENV['DB_USER'] = 'ci_probe_user';
$_ENV['DB_PASS'] = 'ci_probe_secret_98765';
$_SERVER['HTTP_ACCEPT'] = 'text/html';
$_SERVER['REQUEST_URI'] = '/jobs';
require '__ROOT__/vendor/autoload.php';
require '__ROOT__/app/Config/constants.php';
require '__ROOT__/app/Config/database.php';
require '__ROOT__/app/Core/helpers.php';
require '__ROOT__/app/Core/Session.php';
require '__ROOT__/app/Core/ErrorHandler.php';
$memPdo = new PDO('sqlite::memory:');
$memPdo->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_group TEXT, setting_type TEXT)');
getDB(false, $memPdo);
\App\Core\ErrorHandler::setExitOnRender(false);
\App\Core\ErrorHandler::renderErrorResponse(
    'ERR-PRODHTML01',
    new \RuntimeException('CRITICAL_SECRET_PW_888 in /var/www/app/secret.php'),
    500
);
PHP);

assertTest("Production HTML error renders Error Reference ID ERR-PRODHTML01", str_contains($html500Out, 'ERR-PRODHTML01'));
assertTest("Production HTML error displays friendly 500 UI", str_contains($html500Out, 'Temporary Platform Hiccup') || str_contains($html500Out, '500'));
assertTest("Production HTML error hides exception message & secrets", !str_contains($html500Out, 'CRITICAL_SECRET_PW_888'));
assertTest("Production HTML error hides internal paths & stack traces", !str_contains($html500Out, '/var/www/app/secret.php') && !str_contains($html500Out, 'Stack trace:'));

$apiErrOut = runProdProbe(<<<'PHP'
<?php
putenv('APP_ENV=production');
putenv('APP_DEBUG=true');
putenv('APP_KEY=' . str_repeat('a', 64));
putenv('DB_USER=ci_probe_user');
putenv('DB_PASS=ci_probe_secret_98765');
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_DEBUG'] = 'true';
$_ENV['APP_KEY'] = str_repeat('a', 64);
$_ENV['DB_USER'] = 'ci_probe_user';
$_ENV['DB_PASS'] = 'ci_probe_secret_98765';
$_SERVER['HTTP_ACCEPT'] = 'application/json';
$_SERVER['REQUEST_URI'] = '/api/v1/jobs';
require '__ROOT__/vendor/autoload.php';
require '__ROOT__/app/Config/constants.php';
require '__ROOT__/app/Config/database.php';
require '__ROOT__/app/Core/helpers.php';
require '__ROOT__/app/Core/Session.php';
require '__ROOT__/app/Core/Controller.php';
require '__ROOT__/app/Controllers/Api/BaseApiController.php';
$memPdo = new PDO('sqlite::memory:');
$memPdo->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_group TEXT, setting_type TEXT)');
getDB(false, $memPdo);
$ctrl = new class extends \App\Controllers\Api\BaseApiController {
    public function trigger(): void {
        $this->respondServerError(
            'An unexpected server error occurred. Please try again later.',
            new \RuntimeException('SECRET_API_CRED_999 at /internal/Db.php')
        );
    }
};
$ctrl->trigger();
PHP);
$apiDecoded = json_decode($apiErrOut, true) ?: [];

assertTest("BaseApiController::respondServerError returns valid JSON in production", is_array($apiDecoded) && isset($apiDecoded['error']));
assertTest("BaseApiController masks error message in production", ($apiDecoded['error'] ?? '') === 'An unexpected server error occurred. Please try again later.');
assertTest("BaseApiController strips exception class, file, and secrets in production", !str_contains($apiErrOut, 'SECRET_API_CRED_999') && !str_contains($apiErrOut, '/internal/Db.php') && empty($apiDecoded['errors']));

// =====================================================================
// Section 4: Runtime Database Outage Failure Containment (Production)
// =====================================================================
echo "\nSection 4: Runtime Database Connection Outage Masking (503)\n";

$dbOutHtmlRes = runProdHttpProbe(<<<'PHP'
<?php
putenv('APP_ENV=production');
putenv('APP_DEBUG=true');
putenv('APP_KEY=' . str_repeat('a', 64));
putenv('DB_HOST=127.0.0.1');
putenv('DB_PORT=59998');
putenv('DB_USER=ci_probe_user');
putenv('DB_PASS=ci_probe_secret_98765');
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_DEBUG'] = 'true';
$_ENV['APP_KEY'] = str_repeat('a', 64);
$_ENV['DB_HOST'] = '127.0.0.1';
$_ENV['DB_PORT'] = '59998';
$_ENV['DB_USER'] = 'ci_probe_user';
$_ENV['DB_PASS'] = 'ci_probe_secret_98765';
require '__ROOT__/app/Config/constants.php';
require '__ROOT__/app/Config/database.php';
require '__ROOT__/app/Core/helpers.php';
require '__ROOT__/app/Core/Session.php';
try { getDB(); } catch (\Throwable $e) {}
PHP, '/', 'text/html');
$dbOutHtml = $dbOutHtmlRes['body'];

assertTest("Production DB outage renders clean 503 maintenance message", $dbOutHtmlRes['status'] === 503 && str_contains($dbOutHtml, '503') && str_contains($dbOutHtml, 'Database service temporarily unavailable'), "HTTP={$dbOutHtmlRes['status']}");
assertTest("Production DB outage never exposes DB_USER/DB_PASS/PDO DSN", !str_contains($dbOutHtml, 'ci_probe_secret_98765') && !str_contains($dbOutHtml, 'SQLSTATE'));

$dbOutAjaxRes = runProdHttpProbe(<<<'PHP'
<?php
putenv('APP_ENV=production');
putenv('APP_DEBUG=true');
putenv('APP_KEY=' . str_repeat('a', 64));
putenv('DB_HOST=127.0.0.1');
putenv('DB_PORT=59998');
putenv('DB_USER=ci_probe_user');
putenv('DB_PASS=ci_probe_secret_98765');
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_DEBUG'] = 'true';
$_ENV['APP_KEY'] = str_repeat('a', 64);
$_ENV['DB_HOST'] = '127.0.0.1';
$_ENV['DB_PORT'] = '59998';
$_ENV['DB_USER'] = 'ci_probe_user';
$_ENV['DB_PASS'] = 'ci_probe_secret_98765';
require '__ROOT__/app/Config/constants.php';
require '__ROOT__/app/Config/database.php';
try { getDB(); } catch (\Throwable $e) {}
PHP, '/api/jobs/search', 'application/json');
$dbOutAjax = $dbOutAjaxRes['body'];
$dbAjaxJson = json_decode($dbOutAjax, true) ?: [];
assertTest("Production DB outage for JSON returns HTTP 503 envelope without SQLSTATE", $dbOutAjaxRes['status'] === 503 && ($dbAjaxJson['code'] ?? null) === 503 && !str_contains($dbOutAjax, 'ci_probe_secret_98765'), "HTTP={$dbOutAjaxRes['status']}");

// =====================================================================
// Section 5: Dev OTP Helper Suppression in Production Rendering
// =====================================================================
echo "\nSection 5: Development OTP & UI Helper Suppression in Production Views\n";

$otpViewOut = runProdProbe(<<<'PHP'
<?php
putenv('APP_ENV=production');
putenv('APP_DEBUG=true');
putenv('APP_KEY=' . str_repeat('a', 64));
putenv('DB_USER=ci_probe_user');
putenv('DB_PASS=ci_probe_secret_98765');
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_DEBUG'] = 'true';
$_ENV['APP_KEY'] = str_repeat('a', 64);
$_ENV['DB_USER'] = 'ci_probe_user';
$_ENV['DB_PASS'] = 'ci_probe_secret_98765';
require '__ROOT__/app/Config/constants.php';
require '__ROOT__/app/Config/database.php';
require '__ROOT__/app/Core/helpers.php';
require '__ROOT__/app/Core/Session.php';
require '__ROOT__/app/Core/CaptchaService.php';
$memPdo = new PDO('sqlite::memory:');
$memPdo->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_group TEXT, setting_type TEXT)');
getDB(false, $memPdo);
if (!function_exists('__')) { function __(string $k, array $r = []): string { return $k; } }
$_SESSION = ['dev_otp' => '918273'];
$email = 'user@example.test';
require '__ROOT__/app/Views/auth/otp-verify.php';
PHP);

$verifyViewOut = runProdProbe(<<<'PHP'
<?php
putenv('APP_ENV=production');
putenv('APP_DEBUG=true');
putenv('APP_KEY=' . str_repeat('a', 64));
putenv('DB_USER=ci_probe_user');
putenv('DB_PASS=ci_probe_secret_98765');
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_DEBUG'] = 'true';
$_ENV['APP_KEY'] = str_repeat('a', 64);
$_ENV['DB_USER'] = 'ci_probe_user';
$_ENV['DB_PASS'] = 'ci_probe_secret_98765';
require '__ROOT__/app/Config/constants.php';
require '__ROOT__/app/Config/database.php';
require '__ROOT__/app/Core/helpers.php';
require '__ROOT__/app/Core/Session.php';
require '__ROOT__/app/Core/CaptchaService.php';
$memPdo = new PDO('sqlite::memory:');
$memPdo->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_group TEXT, setting_type TEXT)');
getDB(false, $memPdo);
if (!function_exists('__')) { function __(string $k, array $r = []): string { return $k; } }
$_SESSION = ['dev_email_otp' => '829304', 'dev_mobile_otp' => '739182'];
$user = ['email' => 'user@example.test', 'mobile' => '9876543210'];
$emailVerified = false;
$mobileVerified = false;
require '__ROOT__/app/Views/auth/verify-account.php';
PHP);

assertTest("otp-verify.php suppresses Dev OTP banner & code under APP_ENV=production", str_contains($otpViewOut, 'auth-form') && !str_contains($otpViewOut, 'dev-otp-banner') && !str_contains($otpViewOut, '918273'));
assertTest("verify-account.php suppresses Dev Email/Mobile OTP codes under APP_ENV=production", str_contains($verifyViewOut, 'auth-verify-card') && !str_contains($verifyViewOut, 'Local Dev Helper') && !str_contains($verifyViewOut, '829304') && !str_contains($verifyViewOut, '739182'), substr($verifyViewOut, 0, 200));

// =====================================================================
// Section 6: Stack Trace Argument Sanitization & Secret Redaction
// =====================================================================
echo "\nSection 6: Stack Trace Argument Sanitization & Secret Redaction\n";

function triggerTestExceptionWithSecrets(string $secretPassword, string $apiKey): void {
    throw new Exception("Test failure with {$secretPassword} and {$apiKey}");
}

try {
    triggerTestExceptionWithSecrets('super_secret_db_pass_9999', 'sk-proj-1234567890abcdef123456');
} catch (Throwable $testEx) {
    $safeFormattedTrace = formatSafeStackTrace($testEx);
    assertTest("formatSafeStackTrace() redacts sk- API keys", !str_contains($safeFormattedTrace, 'sk-proj-1234567890abcdef123456'));
    assertTest("formatSafeStackTrace() masks function arguments", str_contains($safeFormattedTrace, 'triggerTestExceptionWithSecrets(...)') && !str_contains($safeFormattedTrace, 'super_secret_db_pass_9999'));
}

$rawSample = "Failed with Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.doNotLeak and rzp_live_abcdef1234567890 and password=ultra_secret_pass";
$redacted = redactSensitiveSecrets($rawSample);

assertTest("redactSensitiveSecrets() redacts Bearer JWT tokens", !str_contains($redacted, 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9'));
assertTest("redactSensitiveSecrets() redacts Razorpay live keys", !str_contains($redacted, 'rzp_live_abcdef1234567890') && str_contains($redacted, '[REDACTED_KEY]'));
assertTest("redactSensitiveSecrets() redacts password parameters", !str_contains($redacted, 'ultra_secret_pass'));

echo "\n========================================================================\n";
echo "Production Debug Mode Suppression Tests Completed: {$passed} Passed, {$failed} Failed\n";
echo "========================================================================\n";

exit($failed > 0 ? 1 : 0);
