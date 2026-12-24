<?php
/**
 * NexHire - Reproducible Load & Concurrency Benchmark Suite
 * Measures BEFORE and AFTER performance, memory, SQL queries, HTTP errors,
 * and writable/session + writable/rate_limits disk churn under flood conditions.
 *
 * Usage:
 *   php tests/load/load_benchmark.php --mode=before --url=http://127.0.0.1:8089
 *   php tests/load/load_benchmark.php --mode=after  --url=http://127.0.0.1:8089
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

$opts = [
    'mode'        => 'before',
    'url'         => 'http://127.0.0.1:8089',
    'concurrency' => 40,
    'n_heavy'     => 1000,
    'n_med'       => 200,
    'n_upload'    => 100,
    'only'        => 'all',
];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--') && str_contains($arg, '=')) {
        [$k, $v] = explode('=', substr($arg, 2), 2);
        if (array_key_exists($k, $opts)) {
            $opts[$k] = is_int($opts[$k]) ? max(1, (int)$v) : $v;
        }
    }
}

$root    = dirname(__DIR__, 2);
$baseUrl = rtrim((string)$opts['url'], '/');
$conc    = (int)$opts['concurrency'];
$nHeavy  = (int)$opts['n_heavy'];
$nMed    = (int)$opts['n_med'];
$nUpload = (int)$opts['n_upload'];

// Connect directly to the same DB Apache serves (.env DB_NAME, bypassing .env.testing override)
require_once $root . '/app/Core/Env.php';
$origScript = $_SERVER['SCRIPT_FILENAME'] ?? null;
$origArgv0  = $_SERVER['argv'][0] ?? null;
$_SERVER['SCRIPT_FILENAME'] = $root . '/public/index.php';
$_SERVER['argv'][0]         = $root . '/public/index.php';
\App\Core\Env::load();
if ($origScript !== null) $_SERVER['SCRIPT_FILENAME'] = $origScript;
if ($origArgv0 !== null) $_SERVER['argv'][0] = $origArgv0;
$dbHost = (string)(env('DB_HOST', '127.0.0.1'));
$dbPort = (string)(env('DB_PORT', '3306'));
$dbName = (string)(env('DB_NAME') ?: env('DB_DATABASE', 'nexhire_db'));
$dbUser = (string)(env('DB_USER') ?: env('DB_USERNAME', 'root'));
$dbPass = (string)(env('DB_PASS') ?? env('DB_PASSWORD', ''));

$pdo = new PDO(
    "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
    $dbUser,
    $dbPass,
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

require_once $root . '/app/Config/constants.php';
require_once $root . '/app/Core/Model.php';
require_once $root . '/app/Core/Validator.php';
require_once $root . '/app/Core/Helpers/CoreUtilityHelpers.php';
require_once $root . '/app/Models/User.php';

echo "====================================================================\n";
echo " NEXHIRE LOAD & SECURITY BENCHMARK (" . strtoupper((string)$opts['mode']) . ")\n";
echo " Target URL : {$baseUrl}\n";
echo " Database   : {$dbName} @ {$dbHost}:{$dbPort}\n";
echo " Concurrency: {$conc} | Heavy N={$nHeavy} | Med N={$nMed} | Upload N={$nUpload}\n";
echo " Hash Config: algo=" . User::getHashAlgorithm() . " opts=" . json_encode(User::getHashOptions()) . "\n";
echo "====================================================================\n\n";

// Pre-flight check: server reachable
$ch = curl_init($baseUrl . '/api/v1/ping');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
$pingBody = curl_exec($ch);
$pingCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($pingCode < 200 || $pingCode >= 500 || $pingBody === false) {
    fwrite(STDERR, "[ERROR] Target server {$baseUrl} not reachable (HTTP {$pingCode}).\n");
    exit(1);
}

// Helpers
$dirStats = static function (string $dir): array {
    if (!is_dir($dir)) {
        return ['files' => 0, 'bytes' => 0];
    }
    $count = 0;
    $bytes = 0;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $f) {
        if ($f->isFile() && !in_array($f->getFilename(), ['.htaccess', 'index.html', '.gitkeep'], true)) {
            $count++;
            $bytes += $f->getSize();
        }
    }
    return ['files' => $count, 'bytes' => $bytes];
};

$clearTransientDir = static function (string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $name = $f->getFilename();
        if (in_array($name, ['.htaccess', 'index.html', '.gitkeep'], true)) {
            continue;
        }
        if ($f->isFile()) {
            @unlink($f->getPathname());
        } elseif ($f->isDir()) {
            @rmdir($f->getPathname());
        }
    }
};

$getMysqlQuestions = static function () use ($pdo): int {
    $row = $pdo->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch();
    return (int)($row['Value'] ?? 0);
};

$clearRateAndLockoutState = static function () use ($pdo, $root, $clearTransientDir): void {
    $pdo->exec("DELETE FROM login_attempts WHERE identifier LIKE '%@loadtest.nexhire.local' OR ip_address IN ('127.0.0.1','::1') OR ip_address LIKE '198.51.100.%'");
    $clearTransientDir($root . '/writable/rate_limits');
    $clearTransientDir($root . '/writable/cache/pages');
};

$clearSecurityState = static function () use ($clearRateAndLockoutState, $root, $clearTransientDir): void {
    $clearRateAndLockoutState();
    $clearTransientDir($root . '/writable/session');
};

$percentile = static function (array $sorted, float $p): float {
    if (empty($sorted)) {
        return 0.0;
    }
    $idx = (int)floor(($p / 100.0) * (count($sorted) - 1));
    return round((float)$sorted[$idx], 2);
};

/**
 * Execute N concurrent HTTP requests via curl_multi using caller-supplied builder closure.
 * Builder: function(int $index): array{method, url, headers?, postFields?, cookieHeader?, rawBody?}
 */
$runHttpFlood = static function (string $label, int $total, int $concurrency, callable $builder) use ($pdo, $root, $dirStats, $getMysqlQuestions, $percentile): array {
    $sessBefore = $dirStats($root . '/writable/session');
    $rlBefore   = $dirStats($root . '/writable/rate_limits');
    $qBefore    = $getMysqlQuestions();

    $statusCounts = [];
    $latenciesMs  = [];
    $cacheHits    = 0;
    $cacheMisses  = 0;
    $errors       = 0;

    $mh      = curl_multi_init();
    $inFlight = [];
    $nextIdx = 0;
    $tStart  = microtime(true);

    $enqueue = static function () use (&$nextIdx, $total, &$inFlight, $mh, $builder): void {
        $i = $nextIdx++;
        if ($i >= $total) {
            return;
        }
        $spec = $builder($i);
        $ch = curl_init($spec['url']);
        $headers = $spec['headers'] ?? [];
        if (!empty($spec['cookieHeader'])) {
            $headers[] = 'Cookie: ' . $spec['cookieHeader'];
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $method = strtoupper($spec['method'] ?? 'GET');
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if (isset($spec['rawBody'])) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $spec['rawBody']);
            } elseif (isset($spec['postFields'])) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $spec['postFields']);
            }
        }
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        $id = spl_object_id($ch);
        $inFlight[$id] = ['ch' => $ch, 't0' => microtime(true)];
        curl_multi_add_handle($mh, $ch);
    };

    $initial = min($concurrency, $total);
    for ($c = 0; $c < $initial; $c++) {
        $enqueue();
    }

    do {
        do {
            $mrc = curl_multi_exec($mh, $active);
        } while ($mrc === CURLM_CALL_MULTI_PERFORM);

        while ($done = curl_multi_info_read($mh)) {
            $ch = $done['handle'];
            $id = spl_object_id($ch);
            $meta = $inFlight[$id] ?? ['t0' => microtime(true)];
            unset($inFlight[$id]);

            $raw      = curl_multi_getcontent($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $hdrSize  = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $curlErr  = curl_errno($ch);

            if ($curlErr !== 0 || $httpCode === 0) {
                $errors++;
                $key = 'curl_' . $curlErr;
            } else {
                if ($httpCode >= 500) {
                    $errors++;
                }
                $key = (string)$httpCode;
                if (is_string($raw) && $hdrSize > 0) {
                    $hdrStr = substr($raw, 0, $hdrSize);
                    if (preg_match('/^X-Page-Cache:\s*(HIT|MISS)/mi', $hdrStr, $cm)) {
                        if (strtoupper($cm[1]) === 'HIT') {
                            $cacheHits++;
                        } else {
                            $cacheMisses++;
                        }
                    }
                }
            }
            $statusCounts[$key] = ($statusCounts[$key] ?? 0) + 1;
            $latenciesMs[] = (microtime(true) - $meta['t0']) * 1000.0;

            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            if ($nextIdx < $total) {
                $enqueue();
            }
        }

        if ($active > 0) {
            if (curl_multi_select($mh, 0.05) === -1) {
                usleep(1000);
            }
        }
    } while ($active > 0 || $nextIdx < $total);

    curl_multi_close($mh);
    $elapsedSec = max(0.001, microtime(true) - $tStart);

    $qAfter    = $getMysqlQuestions();
    $sessAfter = $dirStats($root . '/writable/session');
    $rlAfter   = $dirStats($root . '/writable/rate_limits');

    sort($latenciesMs);
    $result = [
        'scenario'         => $label,
        'requests'         => $total,
        'concurrency'      => $concurrency,
        'elapsed_sec'      => round($elapsedSec, 3),
        'rps'              => round($total / $elapsedSec, 2),
        'p50_ms'           => $percentile($latenciesMs, 50),
        'p95_ms'           => $percentile($latenciesMs, 95),
        'max_ms'           => empty($latenciesMs) ? 0.0 : round((float)end($latenciesMs), 2),
        'statuses'         => $statusCounts,
        'errors_5xx_curl'  => $errors,
        'mysql_questions'  => max(0, $qAfter - $qBefore),
        'page_cache_hits'  => $cacheHits,
        'page_cache_misses'=> $cacheMisses,
        'session_files_delta' => max(0, $sessAfter['files'] - $sessBefore['files']),
        'session_files_total' => $sessAfter['files'],
        'session_bytes_total' => $sessAfter['bytes'],
        'rate_files_delta'    => max(0, $rlAfter['files'] - $rlBefore['files']),
        'rate_files_total'    => $rlAfter['files'],
        'rate_bytes_total'    => $rlAfter['bytes'],
    ];

    echo sprintf(
        "[%-26s] N=%4d | %6.2fs (%6.1f req/s) | p50=%6.1fms p95=%6.1fms | SQL=%5d | Sess+%-4d RLimit+%-3d | HTTP=%s\n",
        $label,
        $total,
        $result['elapsed_sec'],
        $result['rps'],
        $result['p50_ms'],
        $result['p95_ms'],
        $result['mysql_questions'],
        $result['session_files_delta'],
        $result['rate_files_delta'],
        json_encode($statusCounts)
    );

    return $result;
};

/**
 * Fetch valid form session cookie + CSRF token + aged bot-trap tokens by calling GET $path
 */
$fetchFormSessions = static function (string $path, int $count) use ($baseUrl): array {
    $sessions = [];
    for ($i = 0; $i < $count; $i++) {
        $ch = curl_init($baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $raw = curl_exec($ch);
        $hdrSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        if (!is_string($raw)) {
            continue;
        }
        $hdrs = substr($raw, 0, $hdrSize);
        $body = substr($raw, $hdrSize);

        $cookies = [];
        if (preg_match_all('/^Set-Cookie:\s*([^=;\r\n]+)=([^;\r\n]+)/mi', $hdrs, $cm, PREG_SET_ORDER)) {
            foreach ($cm as $m) {
                $cookies[] = $m[1] . '=' . $m[2];
            }
        }
        $cookieHeader = implode('; ', $cookies);

        $hidden = [];
        if (preg_match_all('/<input[^>]+name=["\']([^"\']+)["\'][^>]*value=["\']([^"\']*)["\']|<input[^>]+value=["\']([^"\']*)["\'][^>]*name=["\']([^"\']+)["\']/i', $body, $im, PREG_SET_ORDER)) {
            foreach ($im as $m) {
                $k = !empty($m[1]) ? $m[1] : $m[4];
                $v = !empty($m[1]) ? $m[2] : $m[3];
                if ($k !== '') {
                    $hidden[$k] = $v;
                }
            }
        }
        $sessions[] = [
            'cookie'    => $cookieHeader,
            'csrf'      => $hidden['_csrf_token'] ?? '',
            '_form_ts'  => $hidden['_form_ts'] ?? '',
            '_form_sig' => $hidden['_form_sig'] ?? '',
            '_form_key' => $hidden['_form_key'] ?? '',
        ];
    }
    return $sessions;
};

/**
 * Measure isolated OS Peak Working Set RAM (MB) & PHP peak memory (MB) + latency via PowerShell child measurement.
 */
$measureOsMemory = static function (string $scenario, string $email = 'audit_seeker@local.test', string $password = 'WrongPass123!', string $ip = '198.51.100.99') use ($root): array {
    $probe  = str_replace('\\', '/', $root . '/tests/load/profile_request_memory.php');
    $psFile = str_replace('\\', '/', $root . '/scratch/measure_mem.ps1');

    $cmd = 'powershell -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($psFile)
        . ' -Probe ' . escapeshellarg($probe)
        . ' -Scenario ' . escapeshellarg($scenario)
        . ' -Email ' . escapeshellarg($email)
        . ' -Password ' . escapeshellarg($password)
        . ' -Ip ' . escapeshellarg($ip);
    $raw = trim((string)shell_exec($cmd));
    $lines = explode("\n", $raw);
    $lastLine = trim((string)end($lines));
    [$jsonPart, $wsMb] = array_pad(explode('|', $lastLine, 2), 2, '0');
    $decoded = json_decode($jsonPart, true) ?: [];
    $decoded['os_peak_ws_mb'] = (float)$wsMb;
    return $decoded;
};

// Track starting DB IDs and uploaded files so everything created during benchmark is removed cleanly
$maxUserIdBefore    = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM users")->fetchColumn();
$maxAppIdBefore     = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM job_applications")->fetchColumn();
$maxContactIdBefore = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM contact_messages")->fetchColumn();
$maxLogIdBefore     = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM activity_log")->fetchColumn();
$maxOtpIdBefore     = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM otp_codes")->fetchColumn();
$maxTokenIdBefore   = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM personal_access_tokens")->fetchColumn();

$uploadsDir = $root . '/writable/uploads/resumes';
$existingResumeFiles = [];
if (is_dir($uploadsDir)) {
    foreach (scandir($uploadsDir) ?: [] as $fn) {
        if ($fn !== '.' && $fn !== '..') {
            $existingResumeFiles[$fn] = true;
        }
    }
}

$benchPass = 'LoadBench!2026#Secure';
$benchHash = User::hashPassword($benchPass);

$metrics = [
    'mode'        => $opts['mode'],
    'timestamp'   => date('c'),
    'php_version' => PHP_VERSION,
    'hash_algo'   => User::getHashAlgorithm(),
    'hash_options'=> User::getHashOptions(),
    'http_suites' => [],
    'memory_probes' => [],
    'timing_oracle' => [],
    'distributed_login_burst' => [],
];

try {
    // -------------------------------------------------------------------------
    // Setup deterministic test accounts (@loadtest.nexhire.local)
    // -------------------------------------------------------------------------
    $pdo->exec("DELETE FROM users WHERE email LIKE '%@loadtest.nexhire.local'");
    $pdo->exec("DELETE FROM login_attempts WHERE identifier LIKE '%@loadtest.nexhire.local'");

    $insertUserStmt = $pdo->prepare("
        INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified_at, mobile_verified_at, two_factor_enabled)
        VALUES (?, ?, ?, ?, 'jobseeker', 'active', NOW(), NOW(), 0)
    ");

    $benchAccounts = [];
    for ($i = 1; $i <= 30; $i++) {
        $email = "bench_user_{$i}@loadtest.nexhire.local";
        $mob   = '980000' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
        $insertUserStmt->execute(["Bench User {$i}", $email, $mob, $benchHash]);
        $benchAccounts[] = ['id' => (int)$pdo->lastInsertId(), 'email' => $email];
    }

    // Add 1 legacy 64MB Argon2id account to verify backwards compatibility on login
    $legacyHash = password_hash($benchPass, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT,
        defined('PASSWORD_ARGON2ID') ? ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1] : ['cost' => 12]);
    $insertUserStmt->execute(["Bench Legacy", "bench_legacy@loadtest.nexhire.local", "9800099999", $legacyHash]);

    // Fetch 10 active jobs & slugs for browse/apply
    $activeJobs = $pdo->query("SELECT id, slug FROM jobs WHERE status = 'active' ORDER BY id ASC LIMIT 20")->fetchAll();
    if (empty($activeJobs)) {
        throw new RuntimeException("No active jobs in database to benchmark.");
    }
    $sampleJobSlug = (string)$activeJobs[0]['slug'];

    // Seed profiles with a temporary valid dummy resume for seekers 1..10
    $dummyPdfPath = $root . '/tests/load/sample_resume_bench.pdf';
    if (!is_file($dummyPdfPath)) {
        file_put_contents($dummyPdfPath, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\nxref\n0 4\n0000000000 65535 f \ntrailer<</Size 4/Root 1 0 R>>\nstartxref\n0\n%%EOF\n");
    }

    // -------------------------------------------------------------------------
    // PART A: Concurrent HTTP Benchmark against Multi-Worker Apache
    // -------------------------------------------------------------------------
    if ($opts['only'] !== 'part_b') {
    echo "--- PART A: HTTP CONCURRENCY BENCHMARKS (Apache 2.4 mod_php8, C={$conc}) ---\n";

    // Pre-fetch form tokens and wait >2.2s so bot-trap min-seconds threshold is satisfied legitimately
    $loginSessions  = $fetchFormSessions('/login', $conc);
    $regSessions    = $fetchFormSessions('/register', 25);
    $forgotSessions = $fetchFormSessions('/forgot-password', 25);
    $contactSessions= $fetchFormSessions('/contact', 25);
    sleep(3);

    // 1. Login: 1,000 Same Account (Wrong Password)
    $clearRateAndLockoutState();
    $metrics['http_suites'][] = $runHttpFlood('login_same_wrong_1000', $nHeavy, $conc, static function (int $i) use ($baseUrl, $loginSessions, $benchAccounts): array {
        $s = $loginSessions[$i % count($loginSessions)];
        return [
            'method'       => 'POST',
            'url'          => $baseUrl . '/login',
            'cookieHeader' => $s['cookie'],
            'postFields'   => [
                '_csrf_token' => $s['csrf'],
                '_form_ts'    => $s['_form_ts'],
                '_form_sig'   => $s['_form_sig'],
                '_form_key'   => $s['_form_key'],
                'website_hp'  => '',
                'identifier'  => $benchAccounts[0]['email'],
                'password'    => 'WrongPass#' . $i,
            ],
        ];
    });

    // 2. Login: 1,000 Same Account (Right Password - uses bench_user_2 cleanly)
    $clearRateAndLockoutState();
    $metrics['http_suites'][] = $runHttpFlood('login_same_right_1000', $nHeavy, $conc, static function (int $i) use ($baseUrl, $loginSessions, $benchAccounts, $benchPass): array {
        $s = $loginSessions[$i % count($loginSessions)];
        return [
            'method'       => 'POST',
            'url'          => $baseUrl . '/login',
            'cookieHeader' => $s['cookie'],
            'postFields'   => [
                '_csrf_token' => $s['csrf'],
                '_form_ts'    => $s['_form_ts'],
                '_form_sig'   => $s['_form_sig'],
                '_form_key'   => $s['_form_key'],
                'website_hp'  => '',
                'identifier'  => $benchAccounts[1]['email'],
                'password'    => $benchPass,
            ],
        ];
    });

    // 3. Login: 1,000 Many Accounts (Mix Right + Wrong + Unknown Emails)
    $clearRateAndLockoutState();
    $metrics['http_suites'][] = $runHttpFlood('login_many_mix_1000', $nHeavy, $conc, static function (int $i) use ($baseUrl, $loginSessions, $benchAccounts, $benchPass): array {
        $s = $loginSessions[$i % count($loginSessions)];
        $mod = $i % 3;
        if ($mod === 0) {
            $id = $benchAccounts[$i % count($benchAccounts)]['email'];
            $pw = $benchPass;
        } elseif ($mod === 1) {
            $id = $benchAccounts[$i % count($benchAccounts)]['email'];
            $pw = 'WrongPassword_' . $i;
        } else {
            $id = 'nonexistent_' . ($i % 50) . '@loadtest.nexhire.local';
            $pw = 'WrongPassword_' . $i;
        }
        return [
            'method'       => 'POST',
            'url'          => $baseUrl . '/login',
            'cookieHeader' => $s['cookie'],
            'postFields'   => [
                '_csrf_token' => $s['csrf'],
                '_form_ts'    => $s['_form_ts'],
                '_form_sig'   => $s['_form_sig'],
                '_form_key'   => $s['_form_key'],
                'website_hp'  => '',
                'identifier'  => $id,
                'password'    => $pw,
            ],
        ];
    });

    // 4. API Token Issue: 1,000 Stateless Concurrent POST /api/v1/auth/token (No session lock!)
    $clearRateAndLockoutState();
    $metrics['http_suites'][] = $runHttpFlood('api_auth_token_1000', $nHeavy, $conc, static function (int $i) use ($baseUrl, $benchAccounts, $benchPass): array {
        $email = ($i % 4 === 3)
            ? 'unknown_' . ($i % 40) . '@loadtest.nexhire.local'
            : $benchAccounts[$i % count($benchAccounts)]['email'];
        $pw = ($i % 2 === 0) ? $benchPass : 'WrongApiPass#' . $i;
        return [
            'method'  => 'POST',
            'url'     => $baseUrl . '/api/v1/auth/token',
            'headers' => ['Content-Type: application/json', 'Accept: application/json'],
            'rawBody' => json_encode(['email' => $email, 'password' => $pw]),
        ];
    });

    // 5. Registrations: 200 concurrent POST /register
    $clearRateAndLockoutState();
    $metrics['http_suites'][] = $runHttpFlood('register_200', $nMed, $conc, static function (int $i) use ($baseUrl, $regSessions, $benchPass): array {
        $s = $regSessions[$i % count($regSessions)];
        return [
            'method'       => 'POST',
            'url'          => $baseUrl . '/register',
            'cookieHeader' => $s['cookie'],
            'postFields'   => [
                '_csrf_token'          => $s['csrf'],
                '_form_ts'             => $s['_form_ts'],
                '_form_sig'            => $s['_form_sig'],
                '_form_key'            => $s['_form_key'],
                'website_hp'           => '',
                'full_name'            => 'Reg Bench ' . $i,
                'email'                => 'reg_bench_' . $i . '_' . random_int(100, 999) . '@loadtest.nexhire.local',
                'mobile'               => '97' . str_pad((string)$i, 8, '0', STR_PAD_LEFT),
                'password'             => $benchPass,
                'confirm_password'     => $benchPass,
                'work_status'          => 'fresher',
                'work_mode_preference' => 'any',
                'terms_agreed'         => '1',
            ],
        ];
    });

    // 6. OTP Requests (resend) + OTP Guesses (verify-otp)
    $clearRateAndLockoutState();
    $otpJars = $fetchFormSessions('/forgot-password', 10);
    sleep(3);
    // Initiate forgot-password once per jar to establish session reset_email
    foreach ($otpJars as $idx => $jar) {
        $chF = curl_init($baseUrl . '/forgot-password');
        curl_setopt_array($chF, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Cookie: ' . $jar['cookie']],
            CURLOPT_POSTFIELDS     => [
                '_csrf_token' => $jar['csrf'],
                '_form_ts'    => $jar['_form_ts'],
                '_form_sig'   => $jar['_form_sig'],
                '_form_key'   => $jar['_form_key'],
                'website_hp'  => '',
                'email'       => $benchAccounts[$idx % count($benchAccounts)]['email'],
            ],
        ]);
        curl_exec($chF);
        curl_close($chF);
    }
    $verifySessions = [];
    foreach ($otpJars as $jar) {
        $chV = curl_init($baseUrl . '/verify-otp');
        curl_setopt_array($chV, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Cookie: ' . $jar['cookie']],
        ]);
        $vBody = (string)curl_exec($chV);
        curl_close($chV);
        $csrfV = $jar['csrf'];
        if (preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $vBody, $vm)) {
            $csrfV = $vm[1];
        }
        $hiddenV = ['_form_ts' => '', '_form_sig' => '', '_form_key' => ''];
        foreach (['_form_ts', '_form_sig', '_form_key'] as $hk) {
            if (preg_match('/name="' . $hk . '"\s+value="([^"]*)"/', $vBody, $hm)) {
                $hiddenV[$hk] = $hm[1];
            }
        }
        $verifySessions[] = array_merge($hiddenV, ['cookie' => $jar['cookie'], 'csrf' => $csrfV]);
    }
    sleep(2);

    $metrics['http_suites'][] = $runHttpFlood('otp_resend_200', $nMed, $conc, static function (int $i) use ($baseUrl, $verifySessions): array {
        $s = $verifySessions[$i % count($verifySessions)];
        $pf = ['_csrf_token' => $s['csrf'], 'website_hp' => ''];
        if ($s['_form_ts'] !== '') {
            $pf['_form_ts']  = $s['_form_ts'];
            $pf['_form_sig'] = $s['_form_sig'];
            $pf['_form_key'] = $s['_form_key'];
        }
        return [
            'method'       => 'POST',
            'url'          => $baseUrl . '/resend-otp',
            'cookieHeader' => $s['cookie'],
            'postFields'   => $pf,
        ];
    });

    $metrics['http_suites'][] = $runHttpFlood('otp_guess_200', $nMed, $conc, static function (int $i) use ($baseUrl, $verifySessions): array {
        $s = $verifySessions[$i % count($verifySessions)];
        $code = str_pad((string)(100000 + ($i % 900000)), 6, '0', STR_PAD_LEFT);
        $pf = [
            '_csrf_token' => $s['csrf'],
            'website_hp'  => '',
            'otp_1' => $code[0], 'otp_2' => $code[1], 'otp_3' => $code[2],
            'otp_4' => $code[3], 'otp_5' => $code[4], 'otp_6' => $code[5],
        ];
        if ($s['_form_ts'] !== '') {
            $pf['_form_ts']  = $s['_form_ts'];
            $pf['_form_sig'] = $s['_form_sig'];
            $pf['_form_key'] = $s['_form_key'];
        }
        return [
            'method'       => 'POST',
            'url'          => $baseUrl . '/verify-otp',
            'cookieHeader' => $s['cookie'],
            'postFields'   => $pf,
        ];
    });

    // 7. Forgot Password: 200 requests
    $clearRateAndLockoutState();
    $metrics['http_suites'][] = $runHttpFlood('forgot_password_200', $nMed, $conc, static function (int $i) use ($baseUrl, $forgotSessions, $benchAccounts): array {
        $s = $forgotSessions[$i % count($forgotSessions)];
        $email = ($i % 2 === 0)
            ? $benchAccounts[$i % count($benchAccounts)]['email']
            : 'missing_' . $i . '@loadtest.nexhire.local';
        return [
            'method'       => 'POST',
            'url'          => $baseUrl . '/forgot-password',
            'cookieHeader' => $s['cookie'],
            'postFields'   => [
                '_csrf_token' => $s['csrf'],
                '_form_ts'    => $s['_form_ts'],
                '_form_sig'   => $s['_form_sig'],
                '_form_key'   => $s['_form_key'],
                'website_hp'  => '',
                'email'       => $email,
            ],
        ];
    });

    // 8. Contact Form: 200 requests
    $clearRateAndLockoutState();
    $metrics['http_suites'][] = $runHttpFlood('contact_form_200', $nMed, $conc, static function (int $i) use ($baseUrl, $contactSessions): array {
        $s = $contactSessions[$i % count($contactSessions)];
        return [
            'method'       => 'POST',
            'url'          => $baseUrl . '/contact',
            'cookieHeader' => $s['cookie'],
            'postFields'   => [
                '_csrf_token' => $s['csrf'],
                '_form_ts'    => $s['_form_ts'],
                '_form_sig'   => $s['_form_sig'],
                '_form_key'   => $s['_form_key'],
                'website_hp'  => '',
                'name'        => 'Load Contact ' . $i,
                'email'       => 'contact_' . $i . '@loadtest.nexhire.local',
                'phone'       => '9876543210',
                'subject'     => 'Benchmark Subject ' . $i,
                'message'     => 'Benchmark inquiry load message testing concurrency and rate limits cleanly.',
            ],
        ];
    });

    // 9. Public Anonymous Browse & Job Search: 1,000 Requests (Home + /jobs?q=engineer + /jobs/{slug})
    $clearSecurityState();
    $metrics['http_suites'][] = $runHttpFlood('public_browse_1000', $nHeavy, $conc, static function (int $i) use ($baseUrl, $sampleJobSlug): array {
        $mod = $i % 3;
        if ($mod === 0) {
            $u = $baseUrl . '/';
        } elseif ($mod === 1) {
            $u = $baseUrl . '/jobs?q=engineer';
        } else {
            $u = $baseUrl . '/jobs/' . $sampleJobSlug;
        }
        return [
            'method' => 'GET',
            'url'    => $u,
        ];
    });

    // 10. Authenticated Job Apply (100 req) + Resume Upload (100 req)
    $clearSecurityState();
    $seekerAuths = [];
    $loginFresh = $fetchFormSessions('/login', 10);
    sleep(3);
    for ($sIdx = 0; $sIdx < 10; $sIdx++) {
        $lf = $loginFresh[$sIdx];
        $chL = curl_init($baseUrl . '/login');
        curl_setopt_array($chL, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER     => ['Cookie: ' . $lf['cookie']],
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => [
                '_csrf_token' => $lf['csrf'],
                '_form_ts'    => $lf['_form_ts'],
                '_form_sig'   => $lf['_form_sig'],
                '_form_key'   => $lf['_form_key'],
                'website_hp'  => '',
                'identifier'  => $benchAccounts[10 + $sIdx]['email'],
                'password'    => $benchPass,
            ],
        ]);
        $lRaw = (string)curl_exec($chL);
        $lHdrSize = (int)curl_getinfo($chL, CURLINFO_HEADER_SIZE);
        curl_close($chL);
        $lHdrs = substr($lRaw, 0, $lHdrSize);
        $cookieMap = [];
        foreach (explode('; ', $lf['cookie']) as $kv) {
            if (str_contains($kv, '=')) {
                [$ck, $cv] = explode('=', $kv, 2);
                $cookieMap[$ck] = $cv;
            }
        }
        if (preg_match_all('/^Set-Cookie:\s*([^=;\r\n]+)=([^;\r\n]+)/mi', $lHdrs, $cm, PREG_SET_ORDER)) {
            foreach ($cm as $m) {
                $cookieMap[$m[1]] = $m[2];
            }
        }
        $cookiePair = implode('; ', array_map(static fn($k, $v) => "{$k}={$v}", array_keys($cookieMap), $cookieMap));

        // Fetch authenticated /seeker/profile to grab active CSRF + job_apply bot-trap from job detail
        $chP = curl_init($baseUrl . '/jobs/' . $sampleJobSlug);
        curl_setopt_array($chP, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Cookie: ' . $cookiePair],
        ]);
        $pBody = (string)curl_exec($chP);
        curl_close($chP);
        $csrfTok = '';
        if (preg_match('/<meta name="csrf-token" content="([^"]+)"/', $pBody, $mm)) {
            $csrfTok = $mm[1];
        }
        $seekerAuths[] = [
            'cookie' => $cookiePair,
            'csrf'   => $csrfTok,
        ];
    }

    // Issue job_apply bot-trap timestamp using CaptchaService cleanly aged 5s
    $applyFormTs  = (string)(time() - 5);
    require_once $root . '/app/Core/CaptchaService.php';
    $applyFormSig = CaptchaService::signFormTimestamp('job_apply', $applyFormTs);

    $metrics['http_suites'][] = $runHttpFlood('seeker_resume_upload_100', $nUpload, min($conc, 20), static function (int $i) use ($baseUrl, $seekerAuths, $dummyPdfPath): array {
        $a = $seekerAuths[$i % count($seekerAuths)];
        return [
            'method'       => 'POST',
            'url'          => $baseUrl . '/seeker/profile/resume',
            'cookieHeader' => $a['cookie'],
            'headers'      => ['X-Requested-With: XMLHttpRequest', 'X-CSRF-TOKEN: ' . $a['csrf']],
            'postFields'   => [
                '_csrf_token' => $a['csrf'],
                'resume'      => new CURLFile($dummyPdfPath, 'application/pdf', 'bench_cv_' . $i . '.pdf'),
            ],
        ];
    });

    $metrics['http_suites'][] = $runHttpFlood('seeker_job_apply_100', $nUpload, min($conc, 20), static function (int $i) use ($baseUrl, $seekerAuths, $activeJobs, $dummyPdfPath, $applyFormTs, $applyFormSig): array {
        $a   = $seekerAuths[$i % count($seekerAuths)];
        $job = $activeJobs[((int)floor($i / count($seekerAuths)) + $i) % count($activeJobs)];
        return [
            'method'       => 'POST',
            'url'          => $baseUrl . '/seeker/apply/' . (int)$job['id'],
            'cookieHeader' => $a['cookie'],
            'headers'      => ['X-Requested-With: XMLHttpRequest', 'X-CSRF-TOKEN: ' . $a['csrf']],
            'postFields'   => [
                '_csrf_token' => $a['csrf'],
                '_form_ts'    => $applyFormTs,
                '_form_sig'   => $applyFormSig,
                '_form_key'   => 'job_apply',
                'website_hp'  => '',
                'resume'      => new CURLFile($dummyPdfPath, 'application/pdf', 'apply_cv_' . $i . '.pdf'),
            ],
        ];
    });

    // 11. API Calls (1,000 req): 500 GET /api/v1/jobs + 500 GET /api/v1/auth/me (authenticated Bearer)
    $clearSecurityState();
    $chTok = curl_init($baseUrl . '/api/v1/auth/token');
    curl_setopt_array($chTok, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode(['email' => $benchAccounts[2]['email'], 'password' => $benchPass]),
    ]);
    $tokResp = json_decode((string)curl_exec($chTok), true) ?: [];
    curl_close($chTok);
    $bearer = (string)($tokResp['data']['token'] ?? $tokResp['token'] ?? '');

    $metrics['http_suites'][] = $runHttpFlood('api_calls_1000', $nHeavy, $conc, static function (int $i) use ($baseUrl, $bearer): array {
        if ($i % 2 === 0 || $bearer === '') {
            return [
                'method'  => 'GET',
                'url'     => $baseUrl . '/api/v1/jobs?page=1&limit=10',
                'headers' => ['Accept: application/json'],
            ];
        }
        return [
            'method'  => 'GET',
            'url'     => $baseUrl . '/api/v1/auth/me',
            'headers' => ['Accept: application/json', 'Authorization: Bearer ' . $bearer],
        ];
    });

    } // end Part A

    // -------------------------------------------------------------------------
    // PART B: Per-Request OS Peak RAM, Email Enumeration Timing Oracle, & Multi-IP Burst
    // -------------------------------------------------------------------------
    if ($opts['only'] !== 'part_a') {
    echo "\n--- PART B: PER-REQUEST OS PEAK RAM, TIMING ORACLE & MULTI-IP BURST ---\n";

    $clearSecurityState();
    $probeSpecs = [
        ['home', 'home', $benchAccounts[0]['email'], $benchPass],
        ['jobs_search', 'jobs_search', $benchAccounts[0]['email'], $benchPass],
        ['job_detail', 'job_detail', $benchAccounts[0]['email'], $benchPass],
        ['api_jobs', 'api_jobs', $benchAccounts[0]['email'], $benchPass],
        ['api_token', 'api_token', $benchAccounts[20]['email'], $benchPass],
        ['otp_guess', 'otp_guess', $benchAccounts[20]['email'], ''],
        ['login_right', 'login_post', $benchAccounts[20]['email'], $benchPass],
        ['login_wrong', 'login_post', $benchAccounts[21]['email'], 'WrongPass123!'],
        ['login_unknown', 'login_post', 'nonexistent_probe@loadtest.nexhire.local', 'WrongPass123!'],
        ['register', 'register_post', 'newprobe@loadtest.nexhire.local', $benchPass],
        ['forgot_password', 'forgot_password', $benchAccounts[22]['email'], ''],
        ['contact_form', 'contact_post', 'contactprobe@loadtest.nexhire.local', ''],
    ];
    foreach ($probeSpecs as $idx => [$label, $sc, $em, $pw]) {
        $clearSecurityState();
        $res = $measureOsMemory($sc, $em, $pw, '198.51.100.' . (20 + $idx));
        $res['label'] = $label;
        $metrics['memory_probes'][] = $res;
        echo sprintf(
            "[MEM %-16s] HTTP=%d | Time=%6.1f ms | PHP Peak=%5.2f MB | OS Peak RSS=%6.2f MB\n",
            $label,
            $res['http_code'] ?? 0,
            $res['elapsed_ms'] ?? 0,
            $res['peak_real_mb'] ?? 0,
            $res['os_peak_ws_mb'] ?? 0
        );
    }

    // Timing Oracle Check: 10 distinct-IP probes for known-email wrong vs unknown-email wrong
    $clearSecurityState();
    $knownTimes   = [];
    $unknownTimes = [];
    for ($k = 0; $k < 10; $k++) {
        $rKnown = $measureOsMemory('login_post', $benchAccounts[23 + ($k % 5)]['email'], 'BadPassword#' . $k, '198.51.100.' . (100 + $k));
        $knownTimes[] = (float)($rKnown['elapsed_ms'] ?? 0);
        $rUnk = $measureOsMemory('login_post', 'missing_oracle_' . $k . '@loadtest.nexhire.local', 'BadPassword#' . $k, '198.51.100.' . (150 + $k));
        $unknownTimes[] = (float)($rUnk['elapsed_ms'] ?? 0);
    }
    $avgKnown   = round(array_sum($knownTimes) / count($knownTimes), 2);
    $avgUnknown = round(array_sum($unknownTimes) / count($unknownTimes), 2);
    $metrics['timing_oracle'] = [
        'known_wrong_avg_ms'   => $avgKnown,
        'unknown_user_avg_ms'  => $avgUnknown,
        'delta_ms'             => round(abs($avgKnown - $avgUnknown), 2),
        'ratio'                => $avgUnknown > 0 ? round($avgKnown / $avgUnknown, 2) : 0.0,
    ];
    echo sprintf(
        "[TIMING ORACLE ] Known-email wrong avg=%.1fms vs Unknown-email avg=%.1fms (delta=%.1fms, ratio=%.2fx)\n",
        $avgKnown,
        $avgUnknown,
        $metrics['timing_oracle']['delta_ms'],
        $metrics['timing_oracle']['ratio']
    );

    // Distributed-IP Concurrent Worker Burst (16 simultaneous fresh PHP processes simulating 16 botnet IPs hitting same account / different accounts)
    $clearSecurityState();
    $burstN = 32;
    $burstConc = 16;
    $probePath = str_replace('\\', '/', $root . '/tests/load/profile_request_memory.php');
    $tBurst = microtime(true);
    $procs = [];
    $doneCount = 0;
    $nextB = 0;
    $burstOutputs = [];
    while ($doneCount < $burstN) {
        while (count($procs) < $burstConc && $nextB < $burstN) {
            $bIdx = $nextB++;
            $ipB  = '198.51.100.' . (200 + ($bIdx % 50));
            $cmd  = 'php ' . escapeshellarg($probePath)
                . ' --scenario=login_post'
                . ' --ip=' . escapeshellarg($ipB)
                . ' --email=' . escapeshellarg($benchAccounts[$bIdx % count($benchAccounts)]['email'])
                . ' --password=' . escapeshellarg('BotnetGuess#' . $bIdx);
            $pipes = [];
            $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (is_resource($p)) {
                $procs[] = ['proc' => $p, 'pipes' => $pipes];
            } else {
                $doneCount++;
            }
        }
        foreach ($procs as $k => $entry) {
            $st = proc_get_status($entry['proc']);
            if (!$st['running']) {
                $out = stream_get_contents($entry['pipes'][1]);
                fclose($entry['pipes'][1]);
                fclose($entry['pipes'][2]);
                proc_close($entry['proc']);
                $decoded = json_decode(trim((string)$out), true);
                if (is_array($decoded)) {
                    $burstOutputs[] = $decoded;
                }
                unset($procs[$k]);
                $doneCount++;
            }
        }
        usleep(10000);
    }
    $burstElapsed = round(microtime(true) - $tBurst, 3);
    $burstCodes = [];
    foreach ($burstOutputs as $bo) {
        $c = (string)($bo['http_code'] ?? 0);
        $burstCodes[$c] = ($burstCodes[$c] ?? 0) + 1;
    }
    $metrics['distributed_login_burst'] = [
        'total_workers' => $burstN,
        'concurrency'   => $burstConc,
        'elapsed_sec'   => $burstElapsed,
        'statuses'      => $burstCodes,
    ];
    echo sprintf(
        "[BOTNET BURST 32/16c] %6.2fs | statuses=%s\n",
        $burstElapsed,
        json_encode($burstCodes)
    );
    // Count anonymous session files leaked on disk (checking BOTH writable/session and system session_save_path)
    $clearSecurityState();
    $sysSessDir = rtrim((string)(ini_get('session.save_path') ?: sys_get_temp_dir()), '/\\');
    $tmpSessGlob = ($sysSessDir !== '' ? $sysSessDir : sys_get_temp_dir()) . '/sess_*';
    $tmpBefore = ($sysSessDir !== '' && is_dir($sysSessDir)) ? count(glob($tmpSessGlob) ?: []) : 0;
    $wsBefore  = $dirStats($root . '/writable/session')['files'];
    for ($anon = 0; $anon < 25; $anon++) {
        $chA = curl_init($baseUrl . ($anon % 2 === 0 ? '/' : '/jobs/' . $sampleJobSlug));
        curl_setopt_array($chA, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
        curl_exec($chA);
        curl_close($chA);
    }
    $tmpAfter = ($sysSessDir !== '' && is_dir($sysSessDir)) ? count(glob($tmpSessGlob) ?: []) : 0;
    $wsAfter  = $dirStats($root . '/writable/session')['files'];
    $metrics['anon_session_leak_25'] = [
        'writable_session_delta' => max(0, $wsAfter - $wsBefore),
        'system_tmp_sess_delta'  => max(0, $tmpAfter - $tmpBefore),
    ];
    echo sprintf(
        "[ANON SESSION LEAK 25] writable/session+=%d | sys_sess_+=%d\n",
        $metrics['anon_session_leak_25']['writable_session_delta'],
        $metrics['anon_session_leak_25']['system_tmp_sess_delta']
    );
    } // end Part B
} finally {
    // Clean up all synthetic benchmark database rows and temporary files
    $pdo->prepare("DELETE FROM job_applications WHERE id > ?")->execute([$maxAppIdBefore]);
    $pdo->prepare("DELETE FROM contact_messages WHERE id > ?")->execute([$maxContactIdBefore]);
    $pdo->prepare("DELETE FROM otp_codes WHERE id > ?")->execute([$maxOtpIdBefore]);
    $pdo->prepare("DELETE FROM personal_access_tokens WHERE id > ?")->execute([$maxTokenIdBefore]);
    $pdo->prepare("DELETE FROM activity_log WHERE id > ?")->execute([$maxLogIdBefore]);
    $pdo->exec("DELETE FROM login_attempts WHERE identifier LIKE '%@loadtest.nexhire.local' OR ip_address IN ('127.0.0.1','::1') OR ip_address LIKE '198.51.100.%'");
    $pdo->prepare("DELETE FROM users WHERE id > ? OR email LIKE '%@loadtest.nexhire.local'")->execute([$maxUserIdBefore]);

    if (is_dir($uploadsDir)) {
        foreach (scandir($uploadsDir) ?: [] as $fn) {
            if ($fn !== '.' && $fn !== '..' && !isset($existingResumeFiles[$fn])) {
                @unlink($uploadsDir . '/' . $fn);
            }
        }
    }
    @unlink($root . '/tests/load/sample_resume_bench.pdf');
    $clearSecurityState();
    echo "\nCleanup complete (test rows, test uploads, transient sessions/rate_limits restored).\n";
}

$scratchDir = $root . '/scratch';
if (!is_dir($scratchDir)) {
    mkdir($scratchDir, 0755, true);
}
$outFile = $scratchDir . '/' . $opts['mode'] . '_load_metrics.json';
if ($opts['only'] === 'part_b' && is_file($outFile)) {
    $existingJson = json_decode((string)file_get_contents($outFile), true);
    if (is_array($existingJson) && !empty($existingJson['http_suites']) && empty($metrics['http_suites'])) {
        $metrics['http_suites'] = $existingJson['http_suites'];
    }
}
file_put_contents($outFile, json_encode($metrics, JSON_PRETTY_PRINT));
echo "Saved metrics to {$outFile}\n";
