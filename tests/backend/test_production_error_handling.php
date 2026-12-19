<?php
/**
 * Test Suite: Production Error Handling, Reference ID Generation & Diagnostic Logging
 *
 * Verifies runtime behavior end-to-end without source greps:
 * 1. Unique ERR- Reference ID generation
 * 2. Production error suppression runtime ini state
 * 3. HTML error page renders 500 view with Reference ID & zero secrets/traces
 * 4. JSON / API error envelope returns Reference ID & zero debug internals
 * 5. Server-side diagnostic log entries record Reference ID & redact secrets
 * 6. constants.php subprocess runtime forces APP_DEBUG=false & logs E_ALL & ~E_DEPRECATED under APP_ENV=production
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
require_once __DIR__ . '/../../app/Core/ErrorHandler.php';

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

function it(string $description, callable $fn): void {
    global $totalTests, $passedTests, $failedTests;
    $totalTests++;
    try {
        $fn();
        $passedTests++;
        echo "  [PASS] {$description}\n";
    } catch (Throwable $e) {
        $failedTests++;
        echo "  [FAIL] {$description}\n";
        echo "         Error: " . $e->getMessage() . " on line " . $e->getLine() . "\n";
    }
}

function expectTrue(bool $val, string $msg = 'Expected value to be true'): void {
    if (!$val) throw new Exception($msg);
}

function expectFalse(bool $val, string $msg = 'Expected value to be false'): void {
    if ($val) throw new Exception($msg);
}

function expectEqual(mixed $actual, mixed $expected, string $msg = ''): void {
    if ($actual !== $expected) {
        $msg = $msg ?: "Expected " . var_export($expected, true) . ", got " . var_export($actual, true);
        throw new Exception($msg);
    }
}

echo "======================================================================\n";
echo " NEXHIRE APPLICATION SECURITY SUITE: PRODUCTION ERROR HANDLING\n";
echo "======================================================================\n\n";

// 1. Error Reference ID Format & Uniqueness
it("Verifies generateReferenceId() generates unique, formatted ERR- tokens", function() {
    $ids = [];
    for ($i = 0; $i < 50; $i++) {
        $refId = \App\Core\ErrorHandler::generateReferenceId();
        expectTrue((bool)preg_match('/^ERR-[A-F0-9]{10,}$/', $refId), "Malformed Reference ID: {$refId}");
        expectFalse(in_array($refId, $ids, true), "Duplicate Reference ID collision: {$refId}");
        $ids[] = $refId;
    }
});

\App\Core\ErrorHandler::setExitOnRender(false);

// 2. Production Environment Detection & Error Suppression
it("Verifies ErrorHandler enforces zero display_errors and active log_errors in production mode", function() {
    \App\Core\ErrorHandler::setProductionMode(true);
    expectTrue(\App\Core\ErrorHandler::isProduction(), "ErrorHandler::isProduction() returned false");
    \App\Core\ErrorHandler::register();

    expectEqual(ini_get('display_errors'), '0', "display_errors is not '0'");
    expectEqual(ini_get('display_startup_errors'), '0', "display_startup_errors is not '0'");
    expectEqual(ini_get('html_errors'), '0', "html_errors is not '0'");
    expectEqual(ini_get('log_errors'), '1', "log_errors is not '1'");
});

// 3. HTML Error Page Presentation (Rendered 500.php via ErrorHandler)
it("Verifies HTML error rendering includes Reference ID and hides paths, SQL, and traces", function() {
    \App\Core\ErrorHandler::setProductionMode(true);
    $secretString = 'super_secret_db_password_XYZ123';
    $simulatedException = new Exception("Database failure with secret: {$secretString} in SQL SELECT * FROM secret_table");

    $refId = \App\Core\ErrorHandler::generateReferenceId();

    unset($_SERVER['HTTP_X_REQUESTED_WITH']);
    $_SERVER['HTTP_ACCEPT'] = 'text/html,application/xhtml+xml';
    $_SERVER['REQUEST_URI'] = '/test-error-endpoint';

    ob_start();
    try {
        \App\Core\ErrorHandler::renderErrorResponse($refId, $simulatedException, 500);
    } catch (\Throwable $t) {
    }
    $output = (string)ob_get_clean();

    expectTrue(str_contains($output, $refId), "HTML error page missing Error Reference ID {$refId}");
    expectTrue(str_contains($output, 'Reference ID'), "HTML error page missing 'Reference ID' label");
    expectFalse(str_contains($output, $secretString), "HTML error page leaked secret message content");
    expectFalse(str_contains($output, 'Stack trace:'), "HTML error page leaked stack trace header");
    expectFalse(str_contains($output, 'test_production_error_handling.php'), "HTML error page leaked internal filename");
    expectFalse(str_contains($output, 'SELECT * FROM'), "HTML error page leaked SQL query");
});

// 4. JSON / API Error Response
it("Verifies API / JSON response returns Reference ID envelope and zero debug fields", function() {
    $secretKey = 'sk_live_very_secret_stripe_api_key_4567';
    $simulatedException = new RuntimeException("Third-party API failed with secret {$secretKey}");

    $refId = \App\Core\ErrorHandler::generateReferenceId();
    $_SERVER['HTTP_ACCEPT'] = 'application/json';
    $_SERVER['REQUEST_URI'] = '/api/v1/test-error';

    ob_start();
    try {
        \App\Core\ErrorHandler::renderErrorResponse($refId, $simulatedException, 500);
    } catch (\Throwable $t) {
    }
    $output = (string)ob_get_clean();

    $json = json_decode($output, true);
    expectTrue(is_array($json), "API error output is not valid JSON: {$output}");
    expectEqual($json['success'], false, "API JSON success should be false");
    expectEqual($json['code'], 500, "API JSON code should be 500");
    expectEqual($json['reference_id'], $refId, "API JSON reference_id mismatch");
    expectTrue(str_contains((string)$json['error'], 'Reference ID'), "API JSON generic error should mention Reference ID");
    expectFalse(isset($json['debug']), "API JSON leaked debug object in production");
    expectFalse(str_contains($output, $secretKey), "API JSON leaked secret key");
    expectFalse(str_contains($output, 'RuntimeException'), "API JSON leaked internal exception class");
});

// 5. Server-Side Diagnostic Logging with Reference ID & Redaction
it("Verifies diagnostic details log to error.log with Reference ID and [REDACTED] secrets", function() {
    $secretPassword = 'super_secret_user_login_pass_789!';
    $simulatedException = new Exception("Connection error with password={$secretPassword}");

    $refId = \App\Core\ErrorHandler::generateReferenceId();
    $_SERVER['REMOTE_ADDR'] = '198.51.100.42';
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/checkout/process';
    $_POST = [
        'email'       => 'victim@test.com',
        'password'    => $secretPassword,
        'card_number' => '4111 1111 1111 1111',
    ];

    \App\Core\ErrorHandler::logThrowable($refId, $simulatedException, 'Test Error Logging');

    $logFile = ROOT_PATH . '/writable/logs/error.log';
    expectTrue(file_exists($logFile), "Log file {$logFile} does not exist");

    $logContent = (string)file_get_contents($logFile);
    expectTrue(str_contains($logContent, $refId), "Log file missing Reference ID {$refId}");
    expectTrue(str_contains($logContent, '198.51.100.42'), "Log file missing client IP");
    expectTrue(str_contains($logContent, 'POST /checkout/process'), "Log file missing method/URI");
    expectFalse(str_contains($logContent, $secretPassword), "Log file leaked plaintext password");
    expectTrue(str_contains($logContent, '[REDACTED]'), "Log file missing [REDACTED] marker");
});

// 6. Runtime Verification of constants.php under APP_ENV=production
it("Verifies constants.php subprocess forces APP_DEBUG=false and logs E_ALL & ~E_DEPRECATED under production", function() {
    $tmp = sys_get_temp_dir() . '/nh_const_prod_' . bin2hex(random_bytes(4)) . '.php';
    $rootFwd = str_replace('\\', '/', dirname(__DIR__, 2));
    file_put_contents($tmp, <<<PHP
<?php
putenv('APP_ENV=production');
putenv('APP_DEBUG=true');
\$_ENV['APP_ENV'] = 'production';
\$_ENV['APP_DEBUG'] = 'true';
require '{$rootFwd}/app/Config/constants.php';
echo json_encode([
    'app_debug' => APP_DEBUG,
    'err_level' => error_reporting(),
    'expected_err_level' => (E_ALL & ~E_DEPRECATED),
]);
PHP);
    $out = [];
    exec('"' . (PHP_BINARY ?: 'php') . '" ' . escapeshellarg($tmp), $out);
    @unlink($tmp);

    $res = json_decode(implode("\n", $out), true) ?: [];
    expectEqual($res['app_debug'] ?? true, false, "APP_DEBUG was not forced to false in production");
    expectTrue(($res['err_level'] ?? 0) !== 0, "error_reporting() must remain active for server logs, not 0");
    expectEqual($res['err_level'] ?? -1, $res['expected_err_level'] ?? -2, "Production error_reporting mismatch");
});

echo "\n----------------------------------------------------------------------\n";
echo " TEST SUMMARY: {$passedTests} passed, {$failedTests} failed, {$totalTests} total\n";
echo "----------------------------------------------------------------------\n";

exit($failedTests > 0 ? 1 : 0);
