<?php
/**
 * Dev/Test-Only HTTP Router Wrapper for F3 SQL Profiling & Per-Request Memory Measurement.
 * Wraps getDB() with F3ProfilingPDO without touching any production files.
 */
declare(strict_types=1);

$reqStartTime = microtime(true);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('html_errors', '0');
ini_set('log_errors', '1');

$rootDir = dirname(__DIR__, 2);
$publicDir = $rootDir . '/public';
$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

if (php_sapi_name() === 'cli-server' && is_string($reqPath)) {
    $isAdminBackupRoute = preg_match('#^/admin/maintenance/backups/(download|inspect)(/[^/]+)?$#', $reqPath) === 1;
    $isSensitivePath = !$isAdminBackupRoute && preg_match('#(^|/)(\.git|\.env(\.[a-z0-9_.-]+)?|\.user\.ini|\.htaccess|\.htpasswd|composer\.(json|lock)|package(-lock)?\.json|phpunit\.xml|version_metadata\.json|.*\.(map|sql|dump|sqlite|db|bak|backup|old|orig|save|swp|zip|tar|gz|rar|7z|log|ini|conf|key|pem|cert|sh|bat|cmd|ps1|yml|yaml))($|/)#i', $reqPath) === 1;
    $isProtectedDir = !str_starts_with($reqPath, '/vendor/fontawesome/') && preg_match('#(^|/)(app|vendor|database|writable|scratch|tests|hostinger_live|version|bin|qa-report)(/|$)#i', $reqPath) === 1;
    $isPrivateUpload = preg_match('#^/uploads/(resumes|documents|kyc|reports|screenshots)(/|$)#i', $reqPath) === 1;
    $isDynamicSeo = preg_match('#^/(robots\.txt|(\.well-known/)?llms\.txt|sitemap(-[a-z-]+)?\.xml|site\.webmanifest|manifest\.json)$#i', $reqPath) === 1;
    $isPhpFile = preg_match('/\.php$/i', $reqPath) === 1;

    if (!$isSensitivePath && !$isProtectedDir && !$isPrivateUpload && !$isDynamicSeo && !$isPhpFile) {
        $file = realpath($publicDir . $reqPath);
        $publicRoot = realpath($publicDir);
        if ($file && $publicRoot && str_starts_with($file, $publicRoot) && is_file($file)) {
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $mimes = [
                'css' => 'text/css; charset=utf-8',
                'js' => 'application/javascript; charset=utf-8',
                'mjs' => 'application/javascript; charset=utf-8',
                'json' => 'application/json; charset=utf-8',
                'svg' => 'image/svg+xml',
                'png' => 'image/png',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'woff2' => 'font/woff2',
                'woff' => 'font/woff',
                'ttf' => 'font/ttf',
                'ico' => 'image/x-icon',
            ];
            if (isset($mimes[$ext])) {
                header('Content-Type: ' . $mimes[$ext]);
            }
            readfile($file);
            return true;
        }
    }
}

// Intercept sensitive/protected paths identically to public/index.php
if (is_string($reqPath)) {
    $isAdminBackupMvcRoute = preg_match('#^/admin/maintenance/backups/(download|inspect)(/[^/]+)?$#', $reqPath) === 1;
    if (!$isAdminBackupMvcRoute && preg_match('#(^|/)(\.git|\.env(\.[a-z0-9_.-]+)?|\.user\.ini|\.htaccess|\.htpasswd|composer\.(json|lock)|package(-lock)?\.json|phpunit\.xml|version_metadata\.json|.*\.(map|sql|dump|sqlite|db|bak|backup|old|orig|save|swp|zip|tar|gz|rar|7z|log|ini|conf|key|pem|cert|sh|bat|cmd|ps1|yml|yaml))($|/)#i', $reqPath)) {
        http_response_code(403);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        echo 'Forbidden';
        return true;
    }
    if (!str_starts_with($reqPath, '/vendor/fontawesome/') && preg_match('#(^|/)(app|vendor|database|writable|scratch|tests|hostinger_live|version|bin|qa-report)(/|$)#i', $reqPath)) {
        http_response_code(403);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        echo 'Forbidden';
        return true;
    }
    if (preg_match('/\.map(\.js|\.css)?$/i', $reqPath)) {
        http_response_code(404);
        echo 'Not Found';
        return true;
    }
    if (preg_match('#^/uploads/(resumes|documents|kyc|reports|screenshots)(/|$)#i', $reqPath)) {
        http_response_code(403);
        echo 'Forbidden';
        return true;
    }
    if (strtolower($reqPath) !== '/manifest.json' && !$isAdminBackupMvcRoute && preg_match('/\.(map|env|sql|git|log|ini|yml|yaml|json|lock|sh|bak)$/i', $reqPath)) {
        http_response_code(404);
        echo 'Not Found';
        return true;
    }
}

require_once $rootDir . '/app/Config/constants.php';
require_once APP_PATH . '/Core/PageCache.php';

$isSqlProfileReq = (($_SERVER['HTTP_X_F3_SQL_PROFILE'] ?? '') === '1');
if (!$isSqlProfileReq && class_exists('PageCache', false)) {
    PageCache::tryServeEarly($reqStartTime);
}

require_once APP_PATH . '/Core/helpers.php';
require_once APP_PATH . '/Config/database.php';

final class F3SqlLogStore {
    public string $pageUri;
    public bool $captureSql;
    /** @var array<int, array{sql:string, ms:float, kind:string}> */
    public array $queries = [];
    public int $queryCount = 0;

    public function __construct(string $pageUri, bool $captureSql) {
        $this->pageUri = $pageUri;
        $this->captureSql = $captureSql;
    }

    public function add(string $sql, float $ms, string $kind = 'stmt'): void {
        $this->queryCount++;
        if ($this->captureSql) {
            $this->queries[] = [
                'sql'  => trim(preg_replace('/\s+/', ' ', $sql) ?? $sql),
                'ms'   => round($ms, 4),
                'kind' => $kind,
            ];
        }
    }
}

final class F3ProfilingStatement extends PDOStatement {
    private ?F3SqlLogStore $store;

    protected function __construct(?F3SqlLogStore $store = null) {
        $this->store = $store;
    }

    public function execute(?array $params = null): bool {
        $t0 = microtime(true);
        try {
            return parent::execute($params);
        } finally {
            $ms = (microtime(true) - $t0) * 1000.0;
            if ($this->store !== null) {
                $this->store->add($this->queryString, $ms, 'prepared');
            }
        }
    }
}

final class F3ProfilingPDO extends PDO {
    private F3SqlLogStore $store;

    public function __construct(string $dsn, ?string $user, ?string $pass, array $options, F3SqlLogStore $store) {
        parent::__construct($dsn, $user, $pass, $options);
        $this->store = $store;
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [F3ProfilingStatement::class, [$store]]);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $t0 = microtime(true);
        try {
            if ($fetchMode === null) {
                return parent::query($query);
            }
            return parent::query($query, $fetchMode, ...$fetchModeArgs);
        } finally {
            $ms = (microtime(true) - $t0) * 1000.0;
            $this->store->add($query, $ms, 'query');
        }
    }

    public function exec(string $statement): int|false {
        $t0 = microtime(true);
        try {
            return parent::exec($statement);
        } finally {
            $ms = (microtime(true) - $t0) * 1000.0;
            $this->store->add($statement, $ms, 'exec');
        }
    }
}

$f3Store = new F3SqlLogStore((string)($_SERVER['REQUEST_URI'] ?? '/'), $isSqlProfileReq);
$portSuffix = (!empty(DB_PORT) && DB_PORT != '3306' && DB_HOST !== 'localhost') ? ';port=' . DB_PORT : '';
$dsn = 'mysql:host=' . DB_HOST . $portSuffix . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
$mysqlTzOffset = '+05:30';
$profPdo = new F3ProfilingPDO($dsn, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    PDO::ATTR_PERSISTENT         => false,
    PDO::ATTR_TIMEOUT            => 5,
    PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES ' . DB_CHARSET . ", time_zone = '{$mysqlTzOffset}', sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
], $f3Store);
getDB(false, $profPdo);

register_shutdown_function(static function () use ($f3Store, $reqStartTime, $rootDir): void {
    $memPeak = memory_get_peak_usage(true);
    $elapsedMs = round((microtime(true) - $reqStartTime) * 1000.0, 2);
    $reqLog = getenv('F3_REQ_LOG_FILE') ?: ($rootDir . '/test-results/f3-req-metrics.jsonl');
    $sqlLog = getenv('F3_SQL_LOG_FILE') ?: ($rootDir . '/test-results/f3-sql-raw.jsonl');
    $line = json_encode([
        'uri'      => $f3Store->pageUri,
        'method'   => $_SERVER['REQUEST_METHOD'] ?? 'GET',
        'status'   => http_response_code() ?: 200,
        'ms'       => $elapsedMs,
        'peak_mem' => $memPeak,
        'sql_cnt'  => $f3Store->queryCount,
    ], JSON_UNESCAPED_SLASHES) . "\n";
    @file_put_contents($reqLog, $line, FILE_APPEND | LOCK_EX);

    if ($f3Store->captureSql) {
        $sqlEntry = json_encode([
            'uri'      => $f3Store->pageUri,
            'status'   => http_response_code() ?: 200,
            'ms'       => $elapsedMs,
            'peak_mem' => $memPeak,
            'sql_cnt'  => $f3Store->queryCount,
            'queries'  => $f3Store->queries,
        ], JSON_UNESCAPED_SLASHES) . "\n";
        @file_put_contents($sqlLog, $sqlEntry, FILE_APPEND | LOCK_EX);
    }
});

if (function_exists('applyConfiguredTimezone')) {
    applyConfiguredTimezone();
}

\App\Core\SecurityHeaders::send();
require_once APP_PATH . '/Core/ErrorHandler.php';
\App\Core\ErrorHandler::register();
require_once APP_PATH . '/Core/Session.php';
require_once APP_PATH . '/Core/Lang.php';
require_once APP_PATH . '/Core/Router.php';
require_once APP_PATH . '/Core/Controller.php';
require_once APP_PATH . '/Core/Model.php';
require_once APP_PATH . '/Core/Cache.php';
require_once APP_PATH . '/Core/Validator.php';
require_once APP_PATH . '/Core/App.php';

$GLOBALS['app'] = new App();
$GLOBALS['app']->run();
