<?php
/**
 * Regression Test for F2-BUG-01: cron/seo_audit.php must use a non-blocking
 * exclusive flock() guard on writable/cache/cron_seo_audit.lock so concurrent
 * executions exit cleanly without running parallel SEO audits.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$script = $root . '/cron/seo_audit.php';
$lockDir = $root . '/writable/cache';
$lockPath = $lockDir . '/cron_seo_audit.lock';

if (!is_dir($lockDir)) {
    mkdir($lockDir, 0755, true);
}

$passed = 0;
$failed = 0;

function f4Bug01Assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    }
}

$runCronChild = static function () use ($root, $script): array {
    $env = array_merge($_ENV, $_SERVER);
    unset($env['argv'], $env['argc']);
    $env['APP_ENV'] = 'testing';
    $env['DB_NAME'] = 'nexhire_testing';
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script);
    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $spec, $pipes, $root, $env);
    if (!is_resource($proc)) {
        return ['code' => -1, 'out' => 'proc_open failed'];
    }
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return ['code' => $code, 'out' => trim($out . "\n" . $err)];
};

echo "[F4-BUG-01] Regression Test: cron/seo_audit.php flock() guard\n";

// 1. Source/lock usage guard + live deterministic lock contention check
$fh = fopen($lockPath, 'c+');
if (!$fh) {
    echo "FATAL: Cannot open {$lockPath}\n";
    exit(1);
}
$gotLock = flock($fh, LOCK_EX | LOCK_NB);
f4Bug01Assert('Test parent acquired LOCK_EX on cron_seo_audit.lock', $gotLock);

$contendedRun = $runCronChild();
$sawLockSkip = stripos($contendedRun['out'], 'already running') !== false
    || stripos($contendedRun['out'], 'lock') !== false;
$didNotAudit = stripos($contendedRun['out'], 'Completed audit') === false;

f4Bug01Assert(
    'Contended cron/seo_audit.php exits cleanly and skips audit while lock held',
    $contendedRun['code'] === 0 && $sawLockSkip && $didNotAudit,
    "code={$contendedRun['code']} out=" . substr(preg_replace('/\s+/', ' ', $contendedRun['out']), 0, 140)
);

flock($fh, LOCK_UN);
fclose($fh);

// 2. Normal uncontended run succeeds cleanly and leaves lock unlocked afterward
$normalRun = $runCronChild();
f4Bug01Assert(
    'Uncontended cron/seo_audit.php executes normally and completes audit',
    $normalRun['code'] === 0 && stripos($normalRun['out'], 'Completed audit') !== false,
    "code={$normalRun['code']} out=" . substr(preg_replace('/\s+/', ' ', $normalRun['out']), 0, 140)
);

$fhAfter = fopen($lockPath, 'c+');
$reacquired = $fhAfter ? flock($fhAfter, LOCK_EX | LOCK_NB) : false;
if ($reacquired) {
    flock($fhAfter, LOCK_UN);
}
if ($fhAfter) {
    fclose($fhAfter);
}
f4Bug01Assert('Lock file is released cleanly after normal execution finishes', $reacquired);

echo "SUMMARY: passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
