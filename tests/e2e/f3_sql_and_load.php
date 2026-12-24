<?php
/**
 * NexHire - F3-1 SQL Profiler (15 Key Pages + Top 15 Slowest Queries + EXPLAIN)
 *         & F3-2 Local Heavy Load Benchmark (1000 Logins, 200 VU Search, Peak Memory, Session/RateLimit Deltas)
 *
 * LOCAL TEST DB ONLY. Refuses nexhire_db and non-local targets. Never edits .env.
 * Output: test-results/f3-sql-and-load.json
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

if (!defined('TESTING')) define('TESTING', true);
if (!defined('IN_UNIT_TEST')) define('IN_UNIT_TEST', true);
if (!defined('NEXHIRE_TEST_MODE')) define('NEXHIRE_TEST_MODE', true);

$rootDir = dirname(__DIR__, 2);
$resultsDir = $rootDir . '/test-results';
if (!is_dir($resultsDir)) mkdir($resultsDir, 0777, true);

$testDb = 'nexhire_test_f3_' . getmypid();
putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
putenv('NEXHIRE_THROWAWAY_DB=0');
putenv("DB_TEST_NAME={$testDb}");
putenv("DB_NAME={$testDb}");
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';
$_ENV['NEXHIRE_THROWAWAY_DB'] = '0';
$_ENV['DB_TEST_NAME'] = $testDb;
$_ENV['DB_NAME'] = $testDb;

require_once $rootDir . '/tests/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once $rootDir . '/vendor/autoload.php';
require_once $rootDir . '/app/Config/constants.php';
require_once $rootDir . '/app/Config/database.php';

// Create & seed isolated throwaway test database
$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
$adminPdo = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adminPdo->exec("DROP DATABASE IF EXISTS `{$testDb}`");
$adminPdo->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
register_shutdown_function(static function () use ($dbHost, $dbPort, $dbUser, $dbPass, $testDb): void {
    try {
        $pdo = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass);
        $pdo->exec("DROP DATABASE IF EXISTS `{$testDb}`");
    } catch (Throwable $e) {
    }
});

$seedCmd = 'php ' . escapeshellarg($rootDir . '/bin/seed_test_data.php');
$seedEnv = array_merge(getenv(), [
    'APP_ENV'      => 'testing',
    'DB_TEST_NAME' => $testDb,
    'DB_NAME'      => $testDb,
]);
$sp = proc_open($seedCmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $sPipes, $rootDir, $seedEnv);
$seedOut = '';
$seedExit = 1;
if (is_resource($sp)) {
    fclose($sPipes[0]);
    $seedOut = stream_get_contents($sPipes[1]) . stream_get_contents($sPipes[2]);
    fclose($sPipes[1]);
    fclose($sPipes[2]);
    $seedExit = proc_close($sp);
}
if ($seedExit !== 0) {
    fwrite(STDERR, "Seed failed ({$seedExit}): {$seedOut}\n");
    exit(1);
}

$db = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$testDb};charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Flush runtime cache/session/rate_limit before starting server
\Tests\Support\SelfContainedTestBootstrap::flushRuntimeFiles();
$clearPageAndAppCache = static function () use ($rootDir): void {
    foreach ([$rootDir . '/writable/cache', $rootDir . '/writable/page_cache'] as $dir) {
        if (!is_dir($dir)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $name = $f->getFilename();
            if ($name === '.htaccess' || $name === 'index.html' || str_ends_with($name, '.lock')) continue;
            if ($f->isDir()) @rmdir($f->getPathname());
            else @unlink($f->getPathname());
        }
    }
};
$clearPageAndAppCache();

$sqlLogFile = $resultsDir . '/f3-sql-raw.jsonl';
$reqLogFile = $resultsDir . '/f3-req-metrics.jsonl';
@unlink($sqlLogFile);
@unlink($reqLogFile);

$port = 8016;
$sock = @stream_socket_server("tcp://127.0.0.1:0", $se, $ss);
if (is_resource($sock)) {
    $sn = (string)stream_socket_get_name($sock, false);
    fclose($sock);
    if (preg_match('/:(\d+)$/', $sn, $m)) $port = (int)$m[1];
}
$baseUrl = "http://127.0.0.1:{$port}";

$srvEnv = array_merge(getenv(), [
    'APP_ENV'                 => 'testing',
    'NEXHIRE_TEST_MODE'       => '1',
    'APP_DEBUG'               => 'true',
    'APP_URL'                 => $baseUrl,
    'DB_HOST'                 => $dbHost,
    'DB_PORT'                 => $dbPort,
    'DB_NAME'                 => $testDb,
    'DB_TEST_NAME'            => $testDb,
    'DB_USER'                 => $dbUser,
    'DB_PASS'                 => $dbPass,
    'MAIL_MAILER'             => 'array',
    'MAIL_DRIVER'             => 'array',
    'CAPTCHA_LOCALHOST_BYPASS'=> 'true',
    'F3_SQL_LOG_FILE'         => $sqlLogFile,
    'F3_REQ_LOG_FILE'         => $reqLogFile,
]);

$routerScript = $rootDir . '/tests/e2e/f3_sql_router.php';
$srvProc = proc_open(
    'php -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($rootDir . '/public') . ' ' . escapeshellarg($routerScript),
    [0 => ['pipe', 'r'], 1 => ['file', $resultsDir . '/f3-server.log', 'w'], 2 => ['file', $resultsDir . '/f3-server.log', 'a']],
    $srvPipes,
    $rootDir,
    $srvEnv
);
if (!is_resource($srvProc)) {
    fwrite(STDERR, "Failed to start profiling PHP server.\n");
    exit(1);
}
fclose($srvPipes[0]);
register_shutdown_function(static function () use (&$srvProc): void {
    if (is_resource($srvProc)) {
        @proc_terminate($srvProc);
        @proc_close($srvProc);
    }
});

$ready = false;
for ($i = 0; $i < 40; $i++) {
    $fp = @fsockopen('127.0.0.1', $port, $e, $s, 0.2);
    if ($fp) { fclose($fp); $ready = true; break; }
    usleep(150000);
}
if (!$ready) {
    fwrite(STDERR, "Profiling PHP server did not become ready on {$baseUrl}.\n");
    exit(1);
}

echo "=== F3-1 SQL Profiling & F3-2 Local Load (DB={$testDb}, URL={$baseUrl}) ===\n";

// Prepare role sessions
$seekerJar    = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'f1_seeker@example.test', 'TestPass#2026!', '/login');
$recruiterJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'f1_recruiter_approved@example.test', 'TestPass#2026!', '/login');
$adminJar     = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'f1_admin@example.test', 'TestPass#2026!', '/admin-login');
$anonJar      = sys_get_temp_dir() . '/f3_anon_' . bin2hex(random_bytes(4)) . '.txt';
register_shutdown_function(static function () use ($seekerJar, $recruiterJar, $adminJar, $anonJar): void {
    foreach ([$seekerJar, $recruiterJar, $adminJar, $anonJar] as $j) {
        if (is_file($j)) @unlink($j);
    }
});

// Clear logs produced during role login before profiling the 15 key pages
@file_put_contents($sqlLogFile, '');
@file_put_contents($reqLogFile, '');

$keyPages = [
    ['name' => 'Home',                'role' => 'anonymous',          'path' => '/',                              'jar' => $anonJar],
    ['name' => 'Jobs List',           'role' => 'anonymous',          'path' => '/jobs',                          'jar' => $anonJar],
    ['name' => 'Job Detail',          'role' => 'anonymous',          'path' => '/jobs/f1-job-active',            'jar' => $anonJar],
    ['name' => 'Company Page',        'role' => 'anonymous',          'path' => '/companies/f1-approved-tech',    'jar' => $anonJar],
    ['name' => 'Blog Article',        'role' => 'anonymous',          'path' => '/blogs/f1-test-career-guide',    'jar' => $anonJar],
    ['name' => 'Login',               'role' => 'anonymous',          'path' => '/login',                         'jar' => $anonJar],
    ['name' => 'Register',            'role' => 'anonymous',          'path' => '/register',                      'jar' => $anonJar],
    ['name' => 'Seeker Dashboard',    'role' => 'jobseeker',          'path' => '/seeker/dashboard',              'jar' => $seekerJar],
    ['name' => 'Recruiter Dashboard', 'role' => 'recruiter_approved', 'path' => '/recruiter/dashboard',           'jar' => $recruiterJar],
    ['name' => 'Post Job',            'role' => 'recruiter_approved', 'path' => '/recruiter/jobs/create',         'jar' => $recruiterJar],
    ['name' => 'Admin Dashboard',     'role' => 'admin',              'path' => '/admin/dashboard',               'jar' => $adminJar],
    ['name' => 'Admin Users',         'role' => 'admin',              'path' => '/admin/users',                   'jar' => $adminJar],
    ['name' => 'Admin Settings',      'role' => 'admin',              'path' => '/admin/settings',                'jar' => $adminJar],
    ['name' => 'Pricing',             'role' => 'anonymous',          'path' => '/pricing',                       'jar' => $anonJar],
    ['name' => 'Tools',               'role' => 'anonymous',          'path' => '/tools',                         'jar' => $anonJar],
];

$pageProfiles = [];
foreach ($keyPages as $kp) {
    // 1. Cold SQL pass (flush caches first, bypass PageCache early return with X-F3-Sql-Profile: 1)
    $clearPageAndAppCache();
    $resCold = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $kp['path'], 'GET', null, ['X-F3-Sql-Profile: 1'], $kp['jar']);

    // 2. Warm SQL pass (measure realistic cached request)
    $resWarm = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $kp['path'], 'GET', null, ['X-F3-Sql-Profile: 1'], $kp['jar']);

    $pageProfiles[] = [
        'name'      => $kp['name'],
        'role'      => $kp['role'],
        'path'      => $kp['path'],
        'cold_http' => $resCold['code'],
        'warm_http' => $resWarm['code'],
    ];
}

// Parse SQL log lines (2 entries per page: cold + warm)
$rawSqlEntries = [];
if (is_file($sqlLogFile)) {
    foreach (file($sqlLogFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ln) {
        $dec = json_decode($ln, true);
        if (is_array($dec)) $rawSqlEntries[] = $dec;
    }
}

$allQueries = [];
foreach ($pageProfiles as $idx => &$pp) {
    $cold = $rawSqlEntries[$idx * 2] ?? null;
    $warm = $rawSqlEntries[$idx * 2 + 1] ?? null;
    $pp['cold_sql_count'] = $cold['sql_cnt'] ?? null;
    $pp['cold_ms']        = $cold['ms'] ?? null;
    $pp['cold_peak_mb']   = isset($cold['peak_mem']) ? round($cold['peak_mem'] / 1048576, 2) : null;
    $pp['warm_sql_count'] = $warm['sql_cnt'] ?? null;
    $pp['warm_ms']        = $warm['ms'] ?? null;
    $pp['warm_peak_mb']   = isset($warm['peak_mem']) ? round($warm['peak_mem'] / 1048576, 2) : null;

    foreach (['cold' => $cold, 'warm' => $warm] as $phase => $entry) {
        if (!is_array($entry) || empty($entry['queries'])) continue;
        foreach ($entry['queries'] as $q) {
            $allQueries[] = [
                'page'  => $pp['name'],
                'path'  => $pp['path'],
                'phase' => $phase,
                'sql'   => (string)$q['sql'],
                'ms'    => (float)$q['ms'],
            ];
        }
    }
    echo sprintf(
        "  [SQL] %-20s | cold=%3d queries (%6.1fms) | warm=%3d queries (%6.1fms) | peak=%.2fMB\n",
        $pp['name'],
        (int)($pp['cold_sql_count'] ?? 0),
        (float)($pp['cold_ms'] ?? 0),
        (int)($pp['warm_sql_count'] ?? 0),
        (float)($pp['warm_ms'] ?? 0),
        (float)($pp['cold_peak_mb'] ?? 0)
    );
}
unset($pp);

// Top 15 slowest queries (prefer SELECT for EXPLAIN; run EXPLAIN on substituted literals)
usort($allQueries, static fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);
$slowest15 = [];
foreach ($allQueries as $q) {
    $sqlTrim = ltrim($q['sql']);
    if (!preg_match('/^(SELECT|WITH)\b/i', $sqlTrim)) {
        continue;
    }
    $explainSql = preg_replace('/\?/', '1', $sqlTrim);
    $explainSql = preg_replace('/:[a-zA-Z_][a-zA-Z0-9_]*/', '1', (string)$explainSql);
    $explainRows = [];
    $rowsExaminedTotal = 0;
    try {
        $expStmt = $db->query('EXPLAIN ' . $explainSql);
        $explainRows = $expStmt ? ($expStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($explainRows as $er) {
            $rowsExaminedTotal += (int)($er['rows'] ?? 0);
        }
    } catch (Throwable $e) {
        $explainRows = [['error' => substr($e->getMessage(), 0, 120)]];
    }

    $slowest15[] = [
        'rank'           => count($slowest15) + 1,
        'page'           => $q['page'],
        'path'           => $q['path'],
        'phase'          => $q['phase'],
        'ms'             => $q['ms'],
        'rows_examined'  => $rowsExaminedTotal,
        'sql'            => substr($sqlTrim, 0, 500),
        'explain'        => array_map(static fn (array $er): array => [
            'table'         => $er['table'] ?? null,
            'type'          => $er['type'] ?? null,
            'possible_keys' => $er['possible_keys'] ?? null,
            'key'           => $er['key'] ?? null,
            'rows'          => isset($er['rows']) ? (int)$er['rows'] : null,
            'Extra'         => $er['Extra'] ?? ($er['error'] ?? null),
        ], $explainRows),
    ];
    if (count($slowest15) >= 15) break;
}

// -------------------------------------------------------------------------
// F3-2 Heavy Local Load Tests (1000 login attempts, 200 VU search)
// -------------------------------------------------------------------------
echo "\n=== F3-2 Local Heavy Load Tests ===\n";

$countFilesInDir = static function (string $dir): int {
    if (!is_dir($dir)) return 0;
    $c = 0;
    foreach (new DirectoryIterator($dir) as $fi) {
        if ($fi->isFile() && !in_array($fi->getFilename(), ['.htaccess', 'index.html', '.gitkeep'], true)) {
            $c++;
        }
    }
    return $c;
};

$runMultiLoad = static function (string $label, string $url, string $method, array $postFields, int $total, int $concurrency) use ($reqLogFile, $rootDir, $countFilesInDir): array {
    @file_put_contents($reqLogFile, '');
    $sessDir = $rootDir . '/writable/session';
    $rlDir   = $rootDir . '/writable/rate_limits';
    $sessBefore = $countFilesInDir($sessDir);
    $rlBefore   = $countFilesInDir($rlDir);

    $latencies = [];
    $statuses = [];
    $curlErrors = 0;
    $tStart = microtime(true);

    $sent = 0;
    $mh = curl_multi_init();
    $activeMap = [];

    $spawnOne = static function () use ($url, $method, $postFields, $mh, &$activeMap, &$sent): void {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER     => ['User-Agent: NexHire-F3-Load/1.0'],
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($postFields);
        }
        curl_setopt_array($ch, $opts);
        $activeMap[(int)$ch] = ['ch' => $ch, 't0' => microtime(true)];
        curl_multi_add_handle($mh, $ch);
        $sent++;
    };

    while ($sent < $total && count($activeMap) < $concurrency) {
        $spawnOne();
    }

    do {
        do {
            $mrc = curl_multi_exec($mh, $running);
        } while ($mrc === CURLM_CALL_MULTI_PERFORM);

        while ($done = curl_multi_info_read($mh)) {
            $ch = $done['handle'];
            $id = (int)$ch;
            $t0 = $activeMap[$id]['t0'] ?? microtime(true);
            $latencies[] = (microtime(true) - $t0) * 1000.0;
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($code === 0) {
                $curlErrors++;
                $statuses['0'] = ($statuses['0'] ?? 0) + 1;
            } else {
                $statuses[(string)$code] = ($statuses[(string)$code] ?? 0) + 1;
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            unset($activeMap[$id]);

            if ($sent < $total) {
                $spawnOne();
            }
        }

        if ($running > 0) {
            curl_multi_select($mh, 0.05);
        }
    } while ($running > 0 || !empty($activeMap));

    curl_multi_close($mh);
    $elapsed = max(0.001, microtime(true) - $tStart);

    sort($latencies);
    $n = count($latencies);
    $p50 = $n > 0 ? round($latencies[(int)floor(0.50 * ($n - 1))], 2) : 0.0;
    $p95 = $n > 0 ? round($latencies[(int)floor(0.95 * ($n - 1))], 2) : 0.0;

    $peakMems = [];
    if (is_file($reqLogFile)) {
        foreach (file($reqLogFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ln) {
            $d = json_decode($ln, true);
            if (isset($d['peak_mem'])) $peakMems[] = (int)$d['peak_mem'];
        }
    }
    sort($peakMems);
    $medMemMb = !empty($peakMems) ? round($peakMems[(int)floor(count($peakMems) / 2)] / 1048576, 2) : 0.0;
    $maxMemMb = !empty($peakMems) ? round(end($peakMems) / 1048576, 2) : 0.0;

    $sessAfter = $countFilesInDir($sessDir);
    $rlAfter   = $countFilesInDir($rlDir);
    $http5xx = 0;
    foreach ($statuses as $codeStr => $cnt) {
        if ((int)$codeStr >= 500) $http5xx += $cnt;
    }
    $errorRatePct = $n > 0 ? round((($curlErrors + $http5xx) / $n) * 100, 2) : 100.0;

    echo sprintf(
        "  [LOAD] %-28s | N=%4d c=%3d | %5.2fs (%6.1f req/s) | p50=%6.1fms p95=%6.1fms | err=%.2f%% | mem_med=%.2fMB max=%.2fMB | sess+%d rlimit+%d | HTTP=%s\n",
        $label, $total, $concurrency, $elapsed, $total / $elapsed, $p50, $p95, $errorRatePct, $medMemMb, $maxMemMb, $sessAfter - $sessBefore, $rlAfter - $rlBefore, json_encode($statuses)
    );

    return [
        'scenario'            => $label,
        'requests'            => $total,
        'concurrency'         => $concurrency,
        'elapsed_sec'         => round($elapsed, 2),
        'rps'                 => round($total / $elapsed, 2),
        'p50_ms'              => $p50,
        'p95_ms'              => $p95,
        'curl_errors'         => $curlErrors,
        'http_5xx'            => $http5xx,
        'error_rate_pct'      => $errorRatePct,
        'peak_mem_median_mb'  => $medMemMb,
        'peak_mem_max_mb'     => $maxMemMb,
        'session_files_delta' => $sessAfter - $sessBefore,
        'rate_limit_delta'    => $rlAfter - $rlBefore,
        'http_statuses'       => $statuses,
    ];
};

// Grab valid login CSRF token first for realistic login flood
$loginGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login', 'GET', null, [], $anonJar);
$loginCsrf = '';
if (preg_match('/name=["\']_csrf_token["\']\s+value=["\']([^"\']+)["\']/i', $loginGet['body'], $cm)) {
    $loginCsrf = htmlspecialchars_decode($cm[1], ENT_QUOTES);
}

$loadResults = [];
$loadResults[] = $runMultiLoad(
    'Login Flood (1,000 attempts, c=20)',
    $baseUrl . '/login',
    'POST',
    ['_csrf_token' => $loginCsrf, 'email' => 'f1_seeker@example.test', 'password' => 'WrongPass123!'],
    1000,
    20
);

// Flush rate limits before search concurrency test, prime cache first for warm benchmark too
\Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?q=PHP', 'GET');
$loadResults[] = $runMultiLoad(
    'Job Search Burst (200 VUs at once)',
    $baseUrl . '/jobs?q=PHP',
    'GET',
    [],
    200,
    200
);
$loadResults[] = $runMultiLoad(
    'Job Search Sustained (500 reqs, c=25)',
    $baseUrl . '/jobs?q=PHP',
    'GET',
    [],
    500,
    25
);

$outData = [
    'generated_at'      => date('c'),
    'database'          => $testDb,
    'k6_status'         => 'NOT TESTED (k6 CLI not installed)',
    'staging_load'      => 'NOT TESTED (no staging URL provided)',
    'page_sql_profiles' => $pageProfiles,
    'slowest_15_queries'=> $slowest15,
    'local_load_tests'  => $loadResults,
];
file_put_contents($resultsDir . '/f3-sql-and-load.json', json_encode($outData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "\nSaved -> test-results/f3-sql-and-load.json\n";
