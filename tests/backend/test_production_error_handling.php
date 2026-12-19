<?php
/**
 * Test Suite: Production Error Handling, Reference ID Generation & Diagnostic Logging
 *
 * Verifies that:
 * 1. Production mode strictly suppresses display_errors and debug traces.
 * 2. Unhandled errors and exceptions generate a unique Error Reference ID (ERR-XXXX).
 * 3. HTML responses render a clean, generic error card featuring the Reference ID with zero internal leaks.
 * 4. API/JSON responses return a structured error envelope containing the Reference ID with zero stack trace leaks.
 * 5. Full diagnostic details (class, message, file, line, trace, IP, URI, redacted secrets) go exclusively to server logs.
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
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

// Configure ErrorHandler for testing environment
\App\Core\ErrorHandler::setExitOnRender(false);

// 2. Production Environment Detection & Error Suppression
it("Verifies isProduction() detects production mode and enforces zero error display", function() {
    \App\Core\ErrorHandler::setProductionMode(true);
    expectTrue(\App\Core\ErrorHandler::isProduction(), "ErrorHandler::isProduction() returned false");
    \App\Core\ErrorHandler::register();

    // Verify PHP runtime settings
    expectEqual(ini_get('display_errors'), '0', "display_errors is not '0'");
    expectEqual(ini_get('display_startup_errors'), '0', "display_startup_errors is not '0'");
    expectEqual(ini_get('html_errors'), '0', "html_errors is not '0'");
    expectEqual(ini_get('log_errors'), '1', "log_errors is not '1'");
});

// 3. HTML Error Page Presentation (Generic Message + Reference ID, Zero Leaks)
it("Verifies HTML error page displays Reference ID and hides internal file paths / stack traces", function() {
    \App\Core\ErrorHandler::setProductionMode(true);
    $secretString = 'super_secret_db_password_XYZ123';
    $simulatedException = new Exception("Database failure with secret: {$secretString} in SQL SELECT * FROM secret_table");

    $refId = \App\Core\ErrorHandler::generateReferenceId();
    
    // Simulate web HTML request
    unset($_SERVER['HTTP_X_REQUESTED_WITH']);
    $_SERVER['HTTP_ACCEPT'] = 'text/html,application/xhtml+xml';
    $_SERVER['REQUEST_URI'] = '/test-error-endpoint';

    ob_start();
    try {
        \App\Core\ErrorHandler::renderErrorResponse($refId, $simulatedException, 500);
    } catch (\Throwable $t) {
        // Render may exit or complete
    }
    $output = ob_get_clean();

    // Must contain Reference ID
    expectTrue(str_contains($output, $refId), "HTML error page missing Error Reference ID {$refId}");
    expectTrue(str_contains($output, "Reference ID"), "HTML error page missing 'Reference ID' label");

    // Must NOT contain internal sensitive details
    expectFalse(str_contains($output, $secretString), "HTML error page leaked secret message content!");
    expectFalse(str_contains($output, "Stack trace:"), "HTML error page leaked stack trace header");
    expectFalse(str_contains($output, "test_production_error_handling.php"), "HTML error page leaked internal filename");
    expectFalse(str_contains($output, "SELECT * FROM"), "HTML error page leaked internal SQL query");
});

// 4. JSON / API Error Response (Generic Message + Reference ID, Zero Debug Leaks)
it("Verifies API / JSON response returns structured envelope with Reference ID and zero debug fields", function() {
    $secretKey = 'sk_live_very_secret_stripe_api_key_4567';
    $simulatedException = new RuntimeException("Third-party API failed with secret {$secretKey}");

    $refId = \App\Core\ErrorHandler::generateReferenceId();

    // Simulate AJAX / API request
    $_SERVER['HTTP_ACCEPT'] = 'application/json';
    $_SERVER['REQUEST_URI'] = '/api/v1/test-error';

    ob_start();
    try {
        \App\Core\ErrorHandler::renderErrorResponse($refId, $simulatedException, 500);
    } catch (\Throwable $t) {
        // Render exits
    }
    $output = ob_get_clean();

    $json = json_decode($output, true);
    expectTrue(is_array($json), "API error output is not valid JSON: {$output}");
    expectEqual($json['success'], false, "API JSON response success should be false");
    expectEqual($json['code'], 500, "API JSON response code should be 500");
    expectEqual($json['reference_id'], $refId, "API JSON response reference_id does not match {$refId}");
    expectTrue(str_contains($json['error'], 'Reference ID'), "API JSON generic error message should reference Reference ID");

    // Must NOT leak debug details in production
    expectFalse(isset($json['debug']), "API JSON leaked 'debug' object in production");
    expectFalse(str_contains($output, $secretKey), "API JSON leaked secret API key in production");
    expectFalse(str_contains($output, 'RuntimeException'), "API JSON leaked internal exception class in production");
});

// 5. Server-Side Diagnostic Logging with Reference ID and Redaction
it("Verifies complete diagnostic details are logged to server log with the Reference ID", function() {
    $secretPassword = 'super_secret_user_login_pass_789!';
    $simulatedException = new Exception("Connection error with password={$secretPassword}");

    $refId = \App\Core\ErrorHandler::generateReferenceId();
    $_SERVER['REMOTE_ADDR'] = '198.51.100.42';
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/checkout/process';
    $_POST = [
        'email' => 'victim@test.com',
        'password' => $secretPassword,
        'card_number' => '4111 1111 1111 1111'
    ];

    \App\Core\ErrorHandler::logThrowable($refId, $simulatedException, 'Test Error Logging');

    $logFile = ROOT_PATH . '/writable/logs/error.log';
    expectTrue(file_exists($logFile), "Log file {$logFile} does not exist");

    $logContent = file_get_contents($logFile);

    // Verify Reference ID and diagnostic metadata are recorded
    expectTrue(str_contains($logContent, $refId), "Log file missing Reference ID {$refId}");
    expectTrue(str_contains($logContent, '198.51.100.42'), "Log file missing client IP");
    expectTrue(str_contains($logContent, 'POST /checkout/process'), "Log file missing method/URI");

    // Verify sensitive secrets were redacted in the log entry
    expectFalse(str_contains($logContent, $secretPassword), "Log file leaked plaintext password without redaction!");
    expectTrue(str_contains($logContent, '[REDACTED]'), "Log file missing [REDACTED] marker for sensitive keys");
});

// 6. View 500.php Template Security Audit
it("Verifies app/Views/errors/500.php has no hardcoded secrets and includes errorRefId display", function() {
    $viewPath = APP_PATH . '/Views/errors/500.php';
    expectTrue(file_exists($viewPath), "500.php error view missing");

    $content = file_get_contents($viewPath);
    expectTrue(str_contains($content, '$errorRefId'), "500.php view does not support \$errorRefId parameter");
    expectTrue(str_contains($content, 'Reference ID'), "500.php view does not display 'Reference ID'");
    expectFalse(str_contains($content, '->getTraceAsString()'), "500.php view directly renders raw stack trace!");
});

// 7. Verification of Debug Mode Invalidation in Production Constants
it("Verifies constants.php forces APP_DEBUG=false unconditionally when APP_ENV=production", function() {
    $constantsContent = file_get_contents(APP_PATH . '/Config/constants.php');
    expectTrue(str_contains($constantsContent, '$appDebug = $isProdEnv ? false :'), "constants.php lacks unconditional debug shutdown in production");
    expectTrue(str_contains($constantsContent, 'error_reporting(E_ALL & ~E_DEPRECATED)'), "constants.php lacks active server-loggable error_reporting level in production");
    expectFalse(str_contains($constantsContent, 'error_reporting(0)'), "constants.php must not silence error_reporting(0) in production");
});

echo "\n----------------------------------------------------------------------\n";
echo " TEST SUMMARY: {$passedTests} passed, {$failedTests} failed, {$totalTests} total\n";
echo "----------------------------------------------------------------------\n";

if ($failedTests > 0) {
    exit(1);
}
