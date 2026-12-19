<?php
/**
 * NexHire - Self-Contained CI & Local Verification Runner
 *
 * Stages:
 *   1. lint    : `php -l` across app/, public/, cron/, bin/, database/, tests/, root entry scripts
 *   2. phpstan : Vendor PHPStan Level 5 static analysis
 *   3. unit    : Vendor PHPUnit Unit & Feature suites (against clean self-contained DB)
 *   4. backend : Legacy/E2E backend behaviour suites under ephemeral HTTP server
 *
 * Flags:
 *   --throwaway     Create an isolated nexhire_throwaway_* DB and drop it on exit
 *   --only=STAGE    Run a single stage: lint | phpstan | unit | backend | fast (lint+phpstan+unit)
 *   --timeout=SEC   Per-script timeout for backend suites (default: 420)
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$args = $argv ?? [];
$useThrowaway = in_array('--throwaway', $args, true);
$only = '';
$perSuiteTimeout = 420;

foreach ($args as $a) {
    if (str_starts_with($a, '--only=')) {
        $only = strtolower(trim(substr($a, 7)));
    } elseif (str_starts_with($a, '--timeout=')) {
        $perSuiteTimeout = max(30, (int)substr($a, 10));
    }
}

putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';
if ($useThrowaway) {
    putenv('NEXHIRE_THROWAWAY_DB=1');
    $_ENV['NEXHIRE_THROWAWAY_DB'] = '1';
}

require_once __DIR__ . '/Support/SelfContainedTestBootstrap.php';

$phpBin = PHP_BINARY ?: 'php';
$exitOverall = 0;

$runShell = static function (string $cmd, string $label, ?int $timeoutSec = null) use ($root): array {
    $start = microtime(true);
    $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $desc, $pipes, $root);
    if (!is_resource($proc)) {
        return ['code' => 1, 'ms' => 0, 'out' => "Failed to spawn: {$label}\n"];
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $out = '';
    $err = '';
    $timedOut = false;

    while (true) {
        $st = proc_get_status($proc);
        $out .= (string)stream_get_contents($pipes[1]);
        $err .= (string)stream_get_contents($pipes[2]);
        if (empty($st['running'])) {
            break;
        }
        if ($timeoutSec !== null && (microtime(true) - $start) > $timeoutSec) {
            $timedOut = true;
            if (!empty($st['pid'])) {
                if (stripos(PHP_OS, 'WIN') === 0) {
                    @exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' > NUL 2>&1');
                } else {
                    @proc_terminate($proc, 9);
                }
            }
            break;
        }
        usleep(30000);
    }

    $out .= (string)stream_get_contents($pipes[1]);
    $err .= (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    if ($timedOut) {
        $code = 124;
    }

    return [
        'code' => $code,
        'ms'   => (int)round((microtime(true) - $start) * 1000),
        'out'  => trim($out . ($err !== '' ? "\n" . $err : '')),
    ];
};

// Stage 1: PHP Syntax Lint (`php -l`)
if ($only === '' || $only === 'lint' || $only === 'fast') {
    echo "=== [1/4] PHP Syntax Lint ===\n";
    $dirs = ['app', 'public', 'cron', 'bin', 'database', 'tests'];
    $phpFiles = [];
    foreach ($dirs as $d) {
        $full = $root . '/' . $d;
        if (!is_dir($full)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === 'php') {
                $phpFiles[] = $f->getPathname();
            }
        }
    }
    foreach (glob($root . '/*.php') ?: [] as $rf) {
        $phpFiles[] = $rf;
    }
    sort($phpFiles);

    $lintErrors = [];
    $pool = [];
    $queue = $phpFiles;
    $maxWorkers = 8;
    while (!empty($queue) || !empty($pool)) {
        while (count($pool) < $maxWorkers && !empty($queue)) {
            $pf = array_shift($queue);
            $cmd = '"' . $phpBin . '" -l "' . $pf . '"';
            $d = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $pr = proc_open($cmd, $d, $pp, $root);
            if (is_resource($pr)) {
                fclose($pp[0]);
                $pool[] = ['proc' => $pr, 'pipes' => $pp, 'file' => $pf];
            }
        }
        foreach ($pool as $idx => $slot) {
            $st = proc_get_status($slot['proc']);
            if (empty($st['running'])) {
                $out = (string)stream_get_contents($slot['pipes'][1]) . (string)stream_get_contents($slot['pipes'][2]);
                fclose($slot['pipes'][1]);
                fclose($slot['pipes'][2]);
                $rc = proc_close($slot['proc']);
                if ($rc !== 0) {
                    $lintErrors[] = str_replace($root . DIRECTORY_SEPARATOR, '', $slot['file']) . ': ' . trim($out);
                }
                unset($pool[$idx]);
            }
        }
        if (!empty($pool)) {
            usleep(5000);
        }
    }
    echo "Checked " . count($phpFiles) . " PHP files, syntax errors=" . count($lintErrors) . "\n";
    if (!empty($lintErrors)) {
        foreach ($lintErrors as $le) {
            echo "  [LINT FAIL] {$le}\n";
        }
        exit(1);
    }
    if ($only === 'lint') {
        exit(0);
    }
}

// Stage 2: PHPStan Level 5
if ($only === '' || $only === 'phpstan' || $only === 'stan' || $only === 'fast') {
    echo "\n=== [2/4] PHPStan (Level 5) ===\n";
    $phpstanBin = $root . '/vendor/phpstan/phpstan/phpstan';
    $stanRes = $runShell('"' . $phpBin . '" "' . $phpstanBin . '" analyse -c "' . $root . '/phpstan.neon" --memory-limit=1G --no-progress', 'phpstan');
    echo $stanRes['out'] . "\n";
    if ($stanRes['code'] !== 0) {
        exit($stanRes['code'] ?: 1);
    }
    if ($only === 'phpstan' || $only === 'stan') {
        exit(0);
    }
}

// Provision self-contained DB before PHPUnit & backend stages
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
$activeDb = (string)(getenv('DB_TEST_NAME') ?: getenv('DB_NAME') ?: 'nexhire_testing');
echo "\nSelf-contained test database ready: {$activeDb}\n";
if ($only === '' || $only === 'backend') {
    \Tests\Support\SelfContainedTestBootstrap::snapshotBaseline();
}

// Stage 3: PHPUnit Unit & Feature Suites
if ($only === '' || $only === 'unit' || $only === 'fast') {
    echo "\n=== [3/4] PHPUnit (Unit, Feature) ===\n";
    $phpunitBin = $root . '/vendor/phpunit/phpunit/phpunit';
    if (version_compare(PHP_VERSION, '8.3.0', '<')) {
        fwrite(STDERR, "ERROR: PHPUnit 12.5 requires PHP >= 8.3 (running " . PHP_VERSION . ").\n");
        exit(1);
    }
    $puRes = $runShell('"' . $phpBin . '" "' . $phpunitBin . '" -c "' . $root . '/phpunit.xml" --testsuite Unit,Feature', 'phpunit');
    echo $puRes['out'] . "\n";
    if ($puRes['code'] !== 0) {
        exit($puRes['code'] ?: 1);
    }
    if ($only === 'unit' || $only === 'fast') {
        exit(0);
    }
}

// Stage 4: Self-Contained Backend Suites under Ephemeral HTTP Server
if ($only === '' || $only === 'backend') {
    echo "\n=== [4/4] Backend Behavioural Suites ===\n";
    \Tests\Support\SelfContainedTestBootstrap::resetToBaseline();
    $srv = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
    echo "HTTP server active at {$srv['baseUrl']} (managed=" . ($srv['managed'] ? 'yes' : 'no') . ")\n";

    $suites = glob($root . '/tests/backend/*.php') ?: [];
    sort($suites);
    if (is_file($root . '/tests/audit_navigation_routes.php')) {
        $suites[] = $root . '/tests/audit_navigation_routes.php';
    }

    $passed = 0;
    $failed = 0;
    $total = count($suites);

    foreach ($suites as $idx => $file) {
        if ($idx > 0) {
            \Tests\Support\SelfContainedTestBootstrap::resetToBaseline();
        }
        $rel = ltrim(str_replace(['\\', $root], ['/', ''], $file), '/');
        $res = $runShell('"' . $phpBin . '" "' . $file . '"', $rel, $perSuiteTimeout);
        if ($res['code'] === 0) {
            $passed++;
            printf("[%3d/%3d] PASS (%6dms) %s\n", $idx + 1, $total, $res['ms'], $rel);
        } else {
            $failed++;
            $exitOverall = 1;
            printf("[%3d/%3d] FAIL (%6dms, exit=%d) %s\n", $idx + 1, $total, $res['ms'], $res['code'], $rel);
            $tail = array_slice(explode("\n", $res['out']), -8);
            foreach ($tail as $tl) {
                echo "      | {$tl}\n";
            }
        }
    }

    echo "\nBackend Summary: Total={$total}, PASS={$passed}, FAIL={$failed}\n";
}

exit($exitOverall);
