<?php
/**
 * Regression Test for cross-DB cache poisoning (F2/F4 Webhook 500 & Cache Isolation):
 * Running settings reads or Cache::flush() in one database (e.g. a throwaway test DB
 * or separate tenant/env sharing writable/cache/) must NEVER overwrite or evict
 * site_settings_all or Cache entries belonging to another database.
 */
declare(strict_types=1);

$isChild = false;
$childDb = '';
$childFlush = false;
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--child=')) {
        $isChild = true;
        $childDb = trim(substr($arg, 8));
    } elseif ($arg === '--flush') {
        $childFlush = true;
    }
}

if ($isChild) {
    if ($childDb === '' || !preg_match('/^nexhire_throwaway_child_[0-9]+$/', $childDb)) {
        fwrite(STDERR, "Invalid child DB name\n");
        exit(2);
    }
    $root = dirname(__DIR__, 2);
    require_once $root . '/app/Core/Env.php';
    \App\Core\Env::load();
    \App\Core\Env::set('APP_ENV', 'testing');
    \App\Core\Env::set('DB_TEST_NAME', $childDb);
    \App\Core\Env::set('DB_NAME', $childDb);
    require_once $root . '/app/Config/constants.php';
    require_once $root . '/app/Config/database.php';
    require_once $root . '/app/Core/Cache.php';
    require_once $root . '/app/Core/Helpers.php';

    $pdo = getDB();
    $pdo->prepare("UPDATE site_settings SET setting_value = '' WHERE setting_key IN ('razorpay_webhook_secret', 'razorpay_key_secret')")->execute();
    clearSettingsStaticCache();
    // Force DB_B to populate site_settings_all from its own empty secrets row
    $secret = getSetting('razorpay_webhook_secret', '', true);
    Cache::set('f4_cache_sentinel', 'dbB_poisoned', 120);
    if ($childFlush) {
        Cache::flush();
    }
    echo "CHILD_OK db=" . DB_NAME . " secret_len=" . strlen($secret) . "\n";
    exit(0);
}

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';

use Tests\Support\SelfContainedTestBootstrap;

SelfContainedTestBootstrap::flushRuntimeFiles();
SelfContainedTestBootstrap::ensureReady();
$root = dirname(__DIR__, 2);
require_once $root . '/app/Config/constants.php';
require_once $root . '/app/Config/database.php';
require_once $root . '/app/Core/Cache.php';
require_once $root . '/app/Core/Helpers.php';

$passed = 0;
$failed = 0;

function f4CacheAssert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    }
}

echo "[F4-BUG-CACHE] Regression Test: cross-DB Cache & site_settings_all isolation\n";

$dbA = DB_NAME;
$dbB = 'nexhire_throwaway_child_' . getmypid();
$pdoA = getDB();

try {
    // Configure valid Razorpay webhook secret in DB A
    $stmtUp = $pdoA->prepare("
        INSERT INTO site_settings (setting_key, setting_value)
        VALUES ('razorpay_webhook_secret', 'whsec_test_rzp_valid_secret_2026')
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");
    $stmtUp->execute();
    Cache::forget('site_settings_all');
    clearSettingsStaticCache();
    Cache::set('f4_cache_sentinel', 'dbA_intact', 120);

    $srv = SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8017);
    $baseUrl = $srv['baseUrl'];

    // Warm DB A site_settings_all cache via real webhook endpoint (missing signature => 400, NOT 500)
    $r1 = SelfContainedTestBootstrap::httpRequest($baseUrl, '/webhook/razorpay', 'POST', '{}', ['Content-Type: application/json']);
    f4CacheAssert(
        'DB A baseline POST /webhook/razorpay returns 400 (configured secret, missing signature)',
        $r1['code'] === 400,
        "http={$r1['code']} body=" . substr($r1['body'], 0, 120)
    );

    f4CacheAssert(
        "Cache::has('site_settings_all') returns true in DB A after settings load",
        Cache::has('site_settings_all'),
        'db=' . $dbA
    );

    // Provision DB B via subprocess (simulating another DB/test suite writing to shared writable/cache/)
    $cmd = sprintf(
        'cmd /c "set APP_ENV=testing&& set NEXHIRE_THROWAWAY_DB=0&& set DB_TEST_NAME=%s&& set DB_NAME=%s&& %s %s --child=%s"',
        $dbB,
        $dbB,
        escapeshellarg(PHP_BINARY),
        escapeshellarg(__FILE__),
        $dbB
    );
    $childOut = shell_exec($cmd . ' 2>&1') ?: '';
    f4CacheAssert(
        'Secondary throwaway DB B executed settings refresh cleanly',
        str_contains($childOut, 'CHILD_OK db=' . $dbB),
        trim($childOut)
    );

    // Re-check DB A webhook endpoint — BEFORE fix DB B poisoned site_settings_all => 500!
    $r2 = SelfContainedTestBootstrap::httpRequest($baseUrl, '/webhook/razorpay', 'POST', '{}', ['Content-Type: application/json']);
    f4CacheAssert(
        'DB A POST /webhook/razorpay stays 400 after DB B refreshed settings (not poisoned to 500)',
        $r2['code'] === 400,
        "http={$r2['code']} body=" . substr($r2['body'], 0, 140)
    );

    // Verify DB A disk cache sentinel wasn't overwritten by DB B
    Cache::clearMemory();
    $sentinelAfter = Cache::get('f4_cache_sentinel');
    f4CacheAssert(
        'DB A Cache disk entry remained isolated from DB B overwrite',
        $sentinelAfter === 'dbA_intact',
        'sentinel=' . var_export($sentinelAfter, true)
    );

    // Run DB B with Cache::flush() and confirm DB A cache stays intact
    $cmdFlush = sprintf(
        'cmd /c "set APP_ENV=testing&& set NEXHIRE_THROWAWAY_DB=0&& set DB_TEST_NAME=%s&& set DB_NAME=%s&& %s %s --child=%s --flush"',
        $dbB,
        $dbB,
        escapeshellarg(PHP_BINARY),
        escapeshellarg(__FILE__),
        $dbB
    );
    $flushOut = shell_exec($cmdFlush . ' 2>&1') ?: '';
    Cache::clearMemory();
    $sentinelAfterFlush = Cache::get('f4_cache_sentinel');
    f4CacheAssert(
        'DB B Cache::flush() does not evict DB A cache entries',
        str_contains($flushOut, 'CHILD_OK') && $sentinelAfterFlush === 'dbA_intact' && Cache::has('site_settings_all'),
        'sentinel=' . var_export($sentinelAfterFlush, true) . ' hasSettings=' . (Cache::has('site_settings_all') ? 'true' : 'false')
    );

    // Verify Cache::forget('site_settings_all') works inside DB A
    Cache::forget('site_settings_all');
    f4CacheAssert(
        "Cache::forget('site_settings_all') clears DB A entry cleanly",
        !Cache::has('site_settings_all'),
        ''
    );
} finally {
    try {
        $srvPdo = SelfContainedTestBootstrap::openServerPdo();
        if ($srvPdo) {
            $srvPdo->exec("DROP DATABASE IF EXISTS `{$dbB}`");
        }
    } catch (\Throwable $e) {
    }
}

echo "SUMMARY: passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
