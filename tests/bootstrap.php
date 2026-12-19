<?php
/**
 * NexHire - Test Suite Bootstrap & Safety Isolator
 * Enforces testing environment, prevents accidental production database mutations,
 * and configures isolated testing schemas.
 */

// Check incoming environment or .env file before anything else
$rootPath = dirname(__DIR__);
$mainEnvFile = $rootPath . '/.env';
$mainEnv = [];
if (file_exists($mainEnvFile)) {
    $lines = file($mainEnvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || str_starts_with($line, '#')) continue;
        if (strpos($line, '=') !== false) {
            [$k, $v] = explode('=', $line, 2);
            $mainEnv[trim($k)] = trim($v);
        }
    }
}

$initialEnv = getenv('APP_ENV') ?: ($mainEnv['APP_ENV'] ?? '');
$prodIndicators = ['production', 'prod', 'live'];

if (in_array(strtolower($initialEnv), $prodIndicators, true)) {
    fwrite(STDERR, "\n========================================================\n");
    fwrite(STDERR, " [FATAL ERROR]: Refusing to execute tests on PRODUCTION!\n");
    fwrite(STDERR, " Active environment is configured as: '{$initialEnv}'\n");
    fwrite(STDERR, "========================================================\n\n");
    exit(1);
}

if (!defined('NEXHIRE_TEST_MODE')) {
    define('NEXHIRE_TEST_MODE', true);
}
if (!defined('TESTING')) {
    define('TESTING', true);
}
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';

// Load testing environment variables if .env.testing exists
$testEnvFile = $rootPath . '/.env.testing';
if (file_exists($testEnvFile)) {
    $lines = file($testEnvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || str_starts_with($line, '#')) continue;
        if (strpos($line, '=') !== false) {
            [$key, $value] = explode('=', $line, 2);
            $k = trim($key);
            $v = trim($value);
            if ($k === 'DB_NAME' && (string)getenv('NEXHIRE_THROWAWAY_DB') === '1') {
                continue;
            }
            putenv("{$k}={$v}");
            $_ENV[$k] = $v;
        }
    }
}

require_once __DIR__ . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

// Ensure error reporting is verbose for tests
error_reporting(E_ALL);
ini_set('display_errors', '1');

$sessionDir = $rootPath . '/writable/session';
if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0755, true);
}
@ini_set('session.save_path', $sessionDir);

// Load composer autoloader if present
if (file_exists($rootPath . '/vendor/autoload.php')) {
    require_once $rootPath . '/vendor/autoload.php';
}

// Re-synchronize Env singleton after test environment variables are injected
if (class_exists(\App\Core\Env::class)) {
    \App\Core\Env::load($rootPath, true);
    if ((string)getenv('DB_TEST_NAME') !== '') {
        \App\Core\Env::set('DB_TEST_NAME', (string)getenv('DB_TEST_NAME'));
        \App\Core\Env::set('DB_NAME', (string)getenv('DB_TEST_NAME'));
    }
}

\Tests\Support\SelfContainedTestBootstrap::ensureReady();

// Load foundational application configurations
require_once $rootPath . '/app/Config/constants.php';
require_once $rootPath . '/app/Config/database.php';
require_once $rootPath . '/app/Core/helpers.php';
require_once $rootPath . '/app/Core/App.php';
require_once $rootPath . '/app/Core/Container.php';
