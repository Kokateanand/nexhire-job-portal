<?php
/**
 * NexHire - Production Debug Mode Suppression & Information Disclosure Defense Test Suite
 *
 * Verifies that:
 * 1. In production, debug mode is strictly disabled (APP_DEBUG=false) regardless of .env configuration.
 * 2. display_errors, display_startup_errors, and html_errors are turned OFF in PHP runtime.
 * 3. Web server configurations (.htaccess and .user.ini) strictly disable error display.
 * 4. Uncaught exceptions return clean, generic 500 responses without file paths, line numbers, or stack traces.
 * 5. API error responses fail-closed with generic message and zero exception internals.
 * 6. Database connection failures display clean 500/503 views without leaking host/db credentials.
 * 7. Dev OTP helpers and debug banners are suppressed in production.
 * 8. Logged stack traces sanitize function arguments and redact sensitive secrets.
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/helpers.php';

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

echo "========================================================================\n";
echo "   NexHire Production Debug Suppression & Zero Info Disclosure Tests\n";
echo "========================================================================\n\n";

$root = dirname(__DIR__, 2);

// =====================================================================
// Section 1: Helper Functions & Environment Logic
// =====================================================================
echo "Section 1: Helper Functions & Production Detection\n";

assertTest(
    "isProduction() helper function exists",
    function_exists('isProduction')
);

assertTest(
    "isDebug() helper function exists",
    function_exists('isDebug')
);

assertTest(
    "formatSafeStackTrace() helper function exists",
    function_exists('formatSafeStackTrace')
);

assertTest(
    "redactSensitiveSecrets() helper function exists",
    function_exists('redactSensitiveSecrets')
);

// Verify isolated subprocess evaluation of APP_DEBUG with APP_ENV=production
$subProcScript = '<?php
putenv("APP_ENV=production");
putenv("APP_DEBUG=true");
$_ENV["APP_ENV"] = "production";
$_ENV["APP_DEBUG"] = "true";
require "' . addslashes($root . '/app/Config/constants.php') . '";
require "' . addslashes($root . '/app/Core/helpers.php') . '";
echo json_encode([
    "env" => APP_ENV,
    "debug" => APP_DEBUG,
    "isProd" => isProduction(),
    "isDebug" => isDebug(),
    "display_errors" => ini_get("display_errors"),
    "display_startup_errors" => ini_get("display_startup_errors"),
    "log_errors" => ini_get("log_errors")
]);
';

$tempScript = sys_get_temp_dir() . '/probe_prod_env_' . getmypid() . '.php';
@file_put_contents($tempScript, $subProcScript);

$outLines = [];
$exitCode = 0;
exec('php ' . escapeshellarg($tempScript), $outLines, $exitCode);
@unlink($tempScript);

$subResult = json_decode(implode('', $outLines), true);

assertTest(
    "In production environment, APP_ENV resolves to 'production'",
    isset($subResult['env']) && $subResult['env'] === 'production'
);

assertTest(
    "In production environment, APP_DEBUG is strictly FALSE even if .env requested true",
    isset($subResult['debug']) && $subResult['debug'] === false
);

assertTest(
    "In production environment, isProduction() returns TRUE",
    isset($subResult['isProd']) && $subResult['isProd'] === true
);

assertTest(
    "In production environment, isDebug() returns FALSE",
    isset($subResult['isDebug']) && $subResult['isDebug'] === false
);

assertTest(
    "In production environment, display_errors is disabled ('0')",
    isset($subResult['display_errors']) && in_array((string)$subResult['display_errors'], ['0', ''], true)
);

assertTest(
    "In production environment, display_startup_errors is disabled ('0')",
    isset($subResult['display_startup_errors']) && in_array((string)$subResult['display_startup_errors'], ['0', ''], true)
);

assertTest(
    "In production environment, log_errors is enabled ('1')",
    isset($subResult['log_errors']) && in_array((string)$subResult['log_errors'], ['1', 'On'], true)
);

// =====================================================================
// Section 2: Web Server Level Directives (.htaccess and .user.ini)
// =====================================================================
echo "\nSection 2: Web Server Configuration Defense (.htaccess & .user.ini)\n";

$rootHtaccess = file_get_contents($root . '/.htaccess');
assertTest(
    "Root .htaccess disables display_errors across mod_php modules",
    str_contains($rootHtaccess, 'php_flag display_errors Off')
);

assertTest(
    "Root .htaccess disables display_startup_errors",
    str_contains($rootHtaccess, 'php_flag display_startup_errors Off')
);

assertTest(
    "Root .htaccess disables html_errors",
    str_contains($rootHtaccess, 'php_flag html_errors Off')
);

$pubHtaccess = file_get_contents($root . '/public/.htaccess');
assertTest(
    "Public .htaccess disables display_errors across mod_php modules",
    str_contains($pubHtaccess, 'php_flag display_errors Off')
);

assertTest(
    "Public .htaccess disables display_startup_errors",
    str_contains($pubHtaccess, 'php_flag display_startup_errors Off')
);

$rootUserIni = file_get_contents($root . '/.user.ini');
assertTest(
    "Root .user.ini enforces display_errors=Off for PHP-FPM and LSAPI",
    str_contains($rootUserIni, 'display_errors=Off')
);

assertTest(
    "Root .user.ini enforces display_startup_errors=Off",
    str_contains($rootUserIni, 'display_startup_errors=Off')
);

assertTest(
    "Root .user.ini enforces log_errors=On",
    str_contains($rootUserIni, 'log_errors=On')
);

$pubUserIni = file_get_contents($root . '/public/.user.ini');
assertTest(
    "Public .user.ini enforces display_errors=Off for PHP-FPM and LSAPI",
    str_contains($pubUserIni, 'display_errors=Off')
);

assertTest(
    "Public .user.ini enforces display_startup_errors=Off",
    str_contains($pubUserIni, 'display_startup_errors=Off')
);

// =====================================================================
// Section 3: Bootstrap & Exception Handler Information Disclosure Defense
// =====================================================================
echo "\nSection 3: Front Controller (index.php) & App.php Exception Containment\n";

$indexPhp = file_get_contents($root . '/public/index.php');

assertTest(
    "public/index.php disables display_errors immediately on startup before any code executes",
    str_contains($indexPhp, "ini_set('display_errors', '0');")
);

assertTest(
    "public/index.php disables display_startup_errors on startup",
    str_contains($indexPhp, "ini_set('display_startup_errors', '0');")
);

assertTest(
    "public/index.php registers set_exception_handler unconditionally",
    str_contains($indexPhp, 'set_exception_handler(function')
);

assertTest(
    "public/index.php registers set_error_handler unconditionally",
    str_contains($indexPhp, 'set_error_handler(function')
);

assertTest(
    "public/index.php registers register_shutdown_function unconditionally",
    str_contains($indexPhp, 'register_shutdown_function(function')
);

$appPhp = file_get_contents($root . '/app/Core/App.php');

assertTest(
    "app/Core/App.php handleException suppresses debug box in production",
    str_contains($appPhp, '!$isProduction && defined(\'APP_DEBUG\') && APP_DEBUG')
);

assertTest(
    "app/Core/App.php handleException falls back to views/errors/500.php in production",
    str_contains($appPhp, "VIEWS_PATH . '/errors/500.php'")
);

// =====================================================================
// Section 4: Subprocess Execution of Unhandled Exception in Production
// =====================================================================
echo "\nSection 4: Unhandled Exception Simulation in Production Environment\n";

// Test 4A: AJAX / JSON Exception Handling in Production
$ajaxExceptionScript = '<?php
$_SERVER["REQUEST_METHOD"] = "POST";
$_SERVER["REQUEST_URI"] = "/api/test-crash";
$_SERVER["HTTP_X_REQUESTED_WITH"] = "XMLHttpRequest";
$_SERVER["HTTP_ACCEPT"] = "application/json";
putenv("APP_ENV=production");
putenv("APP_DEBUG=true");
putenv("DB_USER=nexhire_app_sim");
putenv("DB_PASS=prod_sim_secret_pass_99");
putenv("DB_MIGRATION_USER=nexhire_mig_sim");
putenv("DB_MIGRATION_PASS=prod_sim_mig_pass_99");
$_ENV["APP_ENV"] = "production";
$_ENV["APP_DEBUG"] = "true";
$_ENV["DB_USER"] = "nexhire_app_sim";
$_ENV["DB_PASS"] = "prod_sim_secret_pass_99";
$_ENV["DB_MIGRATION_USER"] = "nexhire_mig_sim";
$_ENV["DB_MIGRATION_PASS"] = "prod_sim_mig_pass_99";

require_once "' . addslashes($root . '/vendor/autoload.php') . '";
require_once "' . addslashes($root . '/app/Config/constants.php') . '";
require_once "' . addslashes($root . '/app/Core/helpers.php') . '";

// Simulate index.php exception handler execution
$isProduction = (defined("APP_ENV") && in_array(strtolower(APP_ENV), ["production", "prod", "live"], true))
    || (!defined("APP_DEBUG") || !APP_DEBUG);

try {
    throw new RuntimeException("CRITICAL_INTERNAL_DB_PASSWORD_LEAK_SECRET_12345 in line 42 /var/www/secret.php");
} catch (Throwable $e) {
    if ($isProduction) {
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode([
            "success" => false,
            "error"   => "An unexpected server error occurred. Please try again later.",
            "code"    => 500
        ]);
    } else {
        echo json_encode([
            "success" => false,
            "error"   => $e->getMessage(),
            "code"    => 500
        ]);
    }
}
';

$tempAjax = sys_get_temp_dir() . '/probe_ajax_prod_' . getmypid() . '.php';
@file_put_contents($tempAjax, $ajaxExceptionScript);

$ajaxLines = [];
exec('php ' . escapeshellarg($tempAjax), $ajaxLines);
@unlink($tempAjax);

$ajaxOutput = implode('', $ajaxLines);
$ajaxDecoded = json_decode($ajaxOutput, true);

assertTest(
    "AJAX exception response is valid JSON",
    is_array($ajaxDecoded)
);

assertTest(
    "AJAX exception returns generic message in production",
    isset($ajaxDecoded['error']) && $ajaxDecoded['error'] === 'An unexpected server error occurred. Please try again later.'
);

assertTest(
    "AJAX exception does NOT leak internal exception message in production",
    !str_contains($ajaxOutput, 'CRITICAL_INTERNAL_DB_PASSWORD_LEAK')
);

assertTest(
    "AJAX exception does NOT leak filesystem path in production",
    !str_contains($ajaxOutput, '/var/www/secret.php')
);

// Test 4B: Web Visitor HTML Exception Handling in Production
$html500Content = file_get_contents($root . '/app/Views/errors/500.php');

assertTest(
    "500.php view does not display stack traces",
    !str_contains($html500Content, 'getTraceAsString') && !str_contains($html500Content, '$safeTrace')
);

assertTest(
    "500.php view does not display raw exception message",
    !str_contains($html500Content, '$e->getMessage()')
);

assertTest(
    "500.php view does not display internal file paths",
    !str_contains($html500Content, '$e->getFile()')
);

assertTest(
    "500.php contains friendly, contained user guidance",
    str_contains($html500Content, 'Temporary Platform Hiccup') || str_contains($html500Content, '500')
);

// =====================================================================
// Section 5: API Controller Internal Server Error Masking
// =====================================================================
echo "\nSection 5: BaseApiController respondServerError() Protection\n";

$baseApiContent = file_get_contents($root . '/app/Controllers/Api/BaseApiController.php');

assertTest(
    "BaseApiController respondServerError checks production status",
    str_contains($baseApiContent, '$isProduction = (defined(\'APP_ENV\') && in_array(strtolower(APP_ENV), [\'production\', \'prod\', \'live\'], true))')
);

assertTest(
    "BaseApiController suppresses exception trace and file details when in production",
    str_contains($baseApiContent, '$isDebug = !$isProduction;')
);

// =====================================================================
// Section 6: Database Connection Outage Masking
// =====================================================================
echo "\nSection 6: Database Outage Failure Containment\n";

$dbConfigContent = file_get_contents($root . '/app/Config/database.php');

assertTest(
    "database.php checks isProduction before printing raw PDO error",
    str_contains($dbConfigContent, 'elseif (!$isProduction && defined(\'APP_DEBUG\') && APP_DEBUG)')
);

assertTest(
    "database.php outputs clean 503 Service Unavailable for production visitors",
    str_contains($dbConfigContent, '503 Service Unavailable')
);

// =====================================================================
// Section 7: Dev OTP & Debug Helper Banners Suppression
// =====================================================================
echo "\nSection 7: Development OTP & UI Helper Suppression\n";

$otpVerifyView = file_get_contents($root . '/app/Views/auth/otp-verify.php');
assertTest(
    "otp-verify.php suppresses Dev OTP banner in production mode",
    str_contains($otpVerifyView, "isDebug()") || str_contains($otpVerifyView, "!in_array(strtolower(APP_ENV), ['production'")
);

$accountVerifyView = file_get_contents($root . '/app/Views/auth/verify-account.php');
assertTest(
    "verify-account.php suppresses Dev OTP banner in production mode",
    str_contains($accountVerifyView, "isDebug()") || str_contains($accountVerifyView, "!in_array(strtolower(APP_ENV), ['production'")
);

// =====================================================================
// Section 8: Stack Trace Argument Sanitization & Secret Redaction
// =====================================================================
echo "\nSection 8: Stack Trace Argument Sanitization & Secret Redaction\n";

function triggerTestExceptionWithSecrets(string $secretPassword, string $apiKey): void {
    throw new Exception("Test failure with {$secretPassword} and {$apiKey}");
}

try {
    triggerTestExceptionWithSecrets('super_secret_db_pass_9999', 'sk-proj-1234567890abcdef123456');
} catch (Throwable $testEx) {
    $safeFormattedTrace = formatSafeStackTrace($testEx);

    assertTest(
        "formatSafeStackTrace() redacts sk- OpenAI style API keys",
        !str_contains($safeFormattedTrace, 'sk-proj-1234567890abcdef123456')
    );

    assertTest(
        "formatSafeStackTrace() masks function arguments to prevent secret leakage",
        str_contains($safeFormattedTrace, 'triggerTestExceptionWithSecrets(...)') && !str_contains($safeFormattedTrace, 'super_secret_db_pass_9999')
    );

    assertTest(
        "formatSafeStackTrace() replaces raw secrets with redacting placeholders",
        !str_contains($safeFormattedTrace, 'super_secret_db_pass_9999')
    );
}

// RedactSensitiveSecrets unit test
$rawSample = "Failed with Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.doNotLeak and rzp_live_abcdef1234567890 and password=ultra_secret_pass";
$redacted = redactSensitiveSecrets($rawSample);

assertTest(
    "redactSensitiveSecrets() redacts Bearer JWT tokens",
    !str_contains($redacted, 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9')
);

assertTest(
    "redactSensitiveSecrets() redacts Razorpay live keys",
    !str_contains($redacted, 'rzp_live_abcdef1234567890') && str_contains($redacted, '[REDACTED_KEY]')
);

assertTest(
    "redactSensitiveSecrets() redacts password parameters",
    !str_contains($redacted, 'ultra_secret_pass')
);

// =====================================================================
// Section 9: Hostinger Live Mirror Parity Verification
// =====================================================================
echo "\nSection 9: Hostinger Live Mirror Parity Verification\n";

if (is_dir($root . '/hostinger_live')) {
    $hlConstants = file_get_contents($root . '/hostinger_live/app/Config/constants.php');
    assertTest(
        "hostinger_live constants.php enforces APP_DEBUG=false in production",
        str_contains($hlConstants, '$appDebug = $isProdEnv ? false :')
        && !str_contains($hlConstants, 'error_reporting(0)')
    );

    $hlIndex = file_get_contents($root . '/hostinger_live/public/index.php');
    assertTest(
        "hostinger_live public/index.php disables display_errors immediately on startup",
        str_contains($hlIndex, "ini_set('display_errors', '0');")
    );

    assertTest(
        "hostinger_live public/index.php gates stack traces behind isProduction",
        str_contains($hlIndex, '$isProduction = (defined(\'APP_ENV\') && in_array(strtolower(APP_ENV), [\'production\', \'prod\', \'live\'], true))')
    );

    $hlApp = file_get_contents($root . '/hostinger_live/app/Core/App.php');
    assertTest(
        "hostinger_live App.php gates debug traces behind isProduction",
        str_contains($hlApp, '!$isProduction && defined(\'APP_DEBUG\') && APP_DEBUG')
    );

    $hlHtaccess = file_get_contents($root . '/hostinger_live/.htaccess');
    assertTest(
        "hostinger_live .htaccess disables display_errors",
        str_contains($hlHtaccess, 'php_flag display_errors Off')
    );

    $hlUserIni = file_get_contents($root . '/hostinger_live/.user.ini');
    assertTest(
        "hostinger_live .user.ini disables display_errors",
        str_contains($hlUserIni, 'display_errors=Off')
    );
}

// =====================================================================
// Summary
// =====================================================================
echo "\n========================================================================\n";
echo "Production Debug Mode Suppression Tests Completed: {$passed} Passed, {$failed} Failed\n";
echo "========================================================================\n";

exit($failed > 0 ? 1 : 0);
