<?php
/**
 * NexHire - Database Configuration
 * PDO connection with secure defaults
 */

// Centralized Environment Loader
require_once dirname(__DIR__) . '/Core/Env.php';
\App\Core\Env::load();

// Detect if a test script is being executed in CLI
$scriptRunning = $_SERVER['SCRIPT_FILENAME'] ?? ($_SERVER['argv'][0] ?? '');
$isTestScript = false;
if (PHP_SAPI === 'cli' && !empty($scriptRunning)) {
    $normScript = str_replace('\\', '/', $scriptRunning);
    if (str_contains($normScript, '/tests/') || str_starts_with($normScript, 'tests/') || str_starts_with(basename($normScript), 'test_') || str_contains($normScript, '/phpunit') || basename($normScript) === 'phpunit') {
        $isTestScript = true;
    }
}

// Check for testing mode or test environment
$isTesting = (defined('NEXHIRE_TEST_MODE') && NEXHIRE_TEST_MODE === true)
    || (env('APP_ENV') === 'testing')
    || $isTestScript;

// Safety guard: prevent tests from running against a production environment
if ($isTesting) {
    $targetEnv = (string) env('APP_ENV', 'development');
    if (in_array(strtolower($targetEnv), ['production', 'prod', 'live'], true)) {
        fwrite(STDERR, "\n[FATAL ERROR]: Refusing to execute database operations in test mode on production environment ({$targetEnv})!\n");
        exit(1);
    }
    if (PHP_SAPI === 'cli') {
        $selfContainedFile = dirname(__DIR__, 2) . '/tests/Support/SelfContainedTestBootstrap.php';
        if (is_file($selfContainedFile)) {
            require_once $selfContainedFile;
            \Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
            $overrideTestDb = (string)(getenv('DB_TEST_NAME') ?: ($_ENV['DB_TEST_NAME'] ?? ''));
            if ($overrideTestDb !== '') {
                \App\Core\Env::set('DB_TEST_NAME', $overrideTestDb);
                \App\Core\Env::set('DB_NAME', $overrideTestDb);
            }
        }
    }
}

$dbHost = (string) env('DB_HOST', '127.0.0.1');
$dbPort = (string) env('DB_PORT', '3306');
$defaultDbName = (string) (env('DB_NAME') ?: env('DB_DATABASE', 'nexhire_db'));

// Override DB_NAME if DB_TEST_NAME is configured during test execution
if ($isTesting && !empty(env('DB_TEST_NAME'))) {
    $dbName = (string) env('DB_TEST_NAME');
} else {
    $dbName = $defaultDbName;
}

$targetDbEnv = strtolower((string) env('APP_ENV', defined('APP_ENV') ? APP_ENV : 'development'));
$isProdDbEnv = in_array($targetDbEnv, ['production', 'prod', 'live'], true);

$rawDbUser = env('DB_USER');
if ($rawDbUser === null || $rawDbUser === '') {
    $rawDbUser = env('DB_USERNAME');
}
$dbUser = ($rawDbUser !== null && trim((string) $rawDbUser) !== '')
    ? trim((string) $rawDbUser)
    : ($isProdDbEnv ? '' : 'root');

$rawDbPass = env('DB_PASS');
if ($rawDbPass === null || $rawDbPass === '') {
    $rawDbPass = env('DB_PASSWORD');
}
$dbPass = $rawDbPass !== null ? (string) $rawDbPass : '';
$dbCharset = (string) env('DB_CHARSET', 'utf8mb4');

$rawMigUser = env('DB_MIGRATION_USER');
$dbMigUser = ($rawMigUser !== null && trim((string) $rawMigUser) !== '') ? trim((string) $rawMigUser) : $dbUser;
$rawMigPass = env('DB_MIGRATION_PASS');
$dbMigPass = ($rawMigPass !== null && $rawMigPass !== '') ? (string) $rawMigPass : $dbPass;

if ($isProdDbEnv) {
    if ($dbUser === '' || strcasecmp($dbUser, 'root') === 0 || trim($dbPass) === '') {
        error_log('[Security Configuration Error] Refusing application startup in production with root, missing DB_USER, or empty DB_PASS.');
        if (!headers_sent() && PHP_SAPI !== 'cli') {
            http_response_code(503);
            header('Retry-After: 300');
        }
        throw new \RuntimeException('Security Configuration Error: Production refuses to start with DB_USER=root, an empty username, or an empty database password.');
    }
    if ($dbMigUser === '' || strcasecmp($dbMigUser, 'root') === 0 || trim($dbMigPass) === '') {
        error_log('[Security Configuration Error] Refusing DB_MIGRATION_USER=root or empty migration password in production.');
        if (!headers_sent() && PHP_SAPI !== 'cli') {
            http_response_code(503);
            header('Retry-After: 300');
        }
        throw new \RuntimeException('Security Configuration Error: Production refuses to start with DB_MIGRATION_USER=root or empty migration password.');
    }
}

if (!defined('DB_HOST')) define('DB_HOST', $dbHost);
if (!defined('DB_PORT')) define('DB_PORT', $dbPort);
if (!defined('DB_NAME')) define('DB_NAME', $dbName);
if (!defined('DB_USER')) define('DB_USER', $dbUser);
if (!defined('DB_PASS')) define('DB_PASS', $dbPass);
if (!defined('DB_CHARSET')) define('DB_CHARSET', $dbCharset);
if (!defined('DB_MIGRATION_USER')) define('DB_MIGRATION_USER', $dbMigUser);
if (!defined('DB_MIGRATION_PASS')) define('DB_MIGRATION_PASS', $dbMigPass);
if (!defined('GEMINI_API_KEY')) define('GEMINI_API_KEY', (string) env('GEMINI_API_KEY', ''));
if (!defined('SCRAPER_CRON_TOKEN')) define('SCRAPER_CRON_TOKEN', (string) env('SCRAPER_CRON_TOKEN', ''));
if (!defined('APP_KEY')) define('APP_KEY', (string) env('APP_KEY', ''));

// Redis Constants
if (!defined('REDIS_HOST')) define('REDIS_HOST', (string) env('REDIS_HOST', '127.0.0.1'));
if (!defined('REDIS_PORT')) define('REDIS_PORT', (int) env('REDIS_PORT', 6379));
if (!defined('REDIS_PASS')) define('REDIS_PASS', (string) env('REDIS_PASS', ''));
if (!defined('REDIS_TIMEOUT')) define('REDIS_TIMEOUT', (float) env('REDIS_TIMEOUT', 1.0));

/**
 * Get PDO database connection (singleton)
 */
if (!function_exists('getDB')) {
    function getDB(bool $close = false, ?PDO $mockPdo = null): ?PDO {
        static $pdo = null;
        static $isHandlingFailure = false;
        if ($mockPdo !== null) {
            $pdo = $mockPdo;
            return $pdo;
        }
        if ($close) {
            $pdo = null;
            return null;
        }
        if ($pdo === null) {
            if ($isHandlingFailure) {
                throw new \RuntimeException('Database unavailable while rendering database error page.');
            }
            $runtimeEnv = strtolower((string) env('APP_ENV', defined('APP_ENV') ? APP_ENV : 'development'));
            if (in_array($runtimeEnv, ['production', 'prod', 'live'], true) && (trim((string) DB_USER) === '' || strcasecmp(trim((string) DB_USER), 'root') === 0 || trim((string) DB_PASS) === '')) {
                error_log('[Security Configuration Error] Blocked production getDB() connection with root/empty DB credentials.');
                if (!headers_sent() && PHP_SAPI !== 'cli') {
                    http_response_code(503);
                    header('Retry-After: 300');
                }
                throw new \RuntimeException('Security Configuration Error: Production refuses to connect with DB_USER=root or empty DB_PASS.');
            }
            $portSuffix = (!empty(DB_PORT) && DB_PORT != '3306' && DB_HOST !== 'localhost') ? ";port=" . DB_PORT : "";
            $dsn = "mysql:host=" . DB_HOST . $portSuffix . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $mysqlTzOffset = '+05:30';
            try {
                $tzName = date_default_timezone_get() ?: 'Asia/Kolkata';
                $mysqlTzOffset = (new \DateTimeImmutable('now', new \DateTimeZone($tzName)))->format('P');
            } catch (\Throwable $_tzEx) {
                $mysqlTzOffset = '+05:30';
            }
            $options = [
                PDO::ATTR_ERRMODE                  => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE       => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES         => false, // Use real prepared statements
                PDO::ATTR_PERSISTENT               => false, // Strictly non-persistent: prevents connection exhaustion on Hostinger shared limits
                PDO::ATTR_TIMEOUT                  => 5,     // 5-second connection timeout: fails fast to prevent worker exhaustion
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
                PDO::MYSQL_ATTR_INIT_COMMAND       => "SET NAMES " . DB_CHARSET . ", time_zone = '{$mysqlTzOffset}', sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
            ];
            try {
                try {
                    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                } catch (PDOException $connEx) {
                    $driverCode = (int)($connEx->errorInfo[1] ?? 0);
                    $lowMsg = strtolower($connEx->getMessage());
                    if (in_array($driverCode, [1040, 1203, 2006], true) || str_contains($lowMsg, 'too many connections') || str_contains($lowMsg, 'max_user_connections')) {
                        usleep(random_int(80000, 160000));
                        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                    } else {
                        throw $connEx;
                    }
                }
            } catch (PDOException $e) {
                if (defined('NEXHIRE_TEST_MODE') || env('APP_ENV') === 'testing' || PHP_SAPI === 'cli') {
                    throw $e;
                }
                error_log("[NexHire Database Error] Connection failed: " . $e->getMessage());
                if (!headers_sent() && php_sapi_name() !== 'cli') {
                    http_response_code(503);
                    header('Retry-After: 300');
                }

                $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
                    || (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json'))
                    || (str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/'));

                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode([
                        'success' => false,
                        'error'   => 'Database service temporarily unavailable. Please retry in a few moments.',
                        'code'    => 503
                    ]);
                    exit(1);
                }

                $errView = dirname(__DIR__) . '/Views/errors/500.php';
                $isProduction = (defined('APP_ENV') && in_array(strtolower(APP_ENV), ['production', 'prod', 'live'], true)) || (!defined('APP_DEBUG') || !APP_DEBUG);
                if (file_exists($errView)) {
                    $isHandlingFailure = true;
                    try {
                        $errorHttpCode = 503;
                        $errorHeading = 'HTTP 503 • Service Temporarily Unavailable';
                        $errorTitle = 'Temporary Database Maintenance';
                        $errorMessage = 'Database service temporarily unavailable. Our engineers have been alerted. Please try again shortly.';
                        require $errView;
                    } finally {
                        $isHandlingFailure = false;
                    }
                } elseif (!$isProduction && defined('APP_DEBUG') && APP_DEBUG) {
                    echo "Database connection failed: " . $e->getMessage() . PHP_EOL;
                } else {
                    echo "<!DOCTYPE html><html><head><title>503 Service Unavailable</title></head><body style='font-family:sans-serif;text-align:center;padding:50px'><h1>503 Service Unavailable</h1><p>Database service temporarily unavailable. Please try again in a few moments.</p></body></html>";
                }
                exit(1);
            }
        }
        return $pdo;
    }
}

if (!function_exists('closeDB')) {
    /**
     * Explicitly close request-scoped database connection
     */
    function closeDB(): void {
        getDB(true);
    }
}

if (!function_exists('getMigrationDB')) {
    /**
     * Connect using dedicated privileged backup/migration credentials when configured
     * (`DB_MIGRATION_USER` / `DB_MIGRATION_PASS`), otherwise reuse getDB().
     */
    function getMigrationDB(): ?PDO {
        $migUser = defined('DB_MIGRATION_USER') ? (string) DB_MIGRATION_USER : (string) DB_USER;
        $migPass = defined('DB_MIGRATION_PASS') ? (string) DB_MIGRATION_PASS : (string) DB_PASS;
        if ($migUser === (string) DB_USER && $migPass === (string) DB_PASS) {
            return getDB();
        }
        $runtimeEnv = strtolower((string) env('APP_ENV', defined('APP_ENV') ? APP_ENV : 'development'));
        if (in_array($runtimeEnv, ['production', 'prod', 'live'], true) && (trim($migUser) === '' || strcasecmp(trim($migUser), 'root') === 0 || trim($migPass) === '')) {
            throw new \RuntimeException('Security Configuration Error: Refusing migration connection with root or empty password in production.');
        }
        $portSuffix = (!empty(DB_PORT) && DB_PORT != '3306' && DB_HOST !== 'localhost') ? ";port=" . DB_PORT : "";
        $mysqlTzOffset = '+05:30';
        try {
            $tzName = date_default_timezone_get() ?: 'Asia/Kolkata';
            $mysqlTzOffset = (new \DateTimeImmutable('now', new \DateTimeZone($tzName)))->format('P');
        } catch (\Throwable $_tzEx) {
            $mysqlTzOffset = '+05:30';
        }
        $dsn = "mysql:host=" . DB_HOST . $portSuffix . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        return new PDO($dsn, $migUser, $migPass, [
            PDO::ATTR_ERRMODE                  => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE       => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES         => false,
            PDO::ATTR_PERSISTENT               => false,
            PDO::ATTR_TIMEOUT                  => 10,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
            PDO::MYSQL_ATTR_INIT_COMMAND       => "SET NAMES " . DB_CHARSET . ", time_zone = '{$mysqlTzOffset}', sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
        ]);
    }
}

if ($isTesting && PHP_SAPI === 'cli' && class_exists(\Tests\Support\SelfContainedTestBootstrap::class, false)) {
    \Tests\Support\SelfContainedTestBootstrap::ensureReady();
}
