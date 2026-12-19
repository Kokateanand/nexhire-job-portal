<?php
/**
 * NexHire - Scheduled Data Exchange Imports CLI Cron Runner
 *
 * Hostinger cPanel / Crontab example (hourly):
 *   0 * * * * /usr/local/bin/php /home/username/public_html/bin/cron_scheduled_imports.php >> /dev/null 2>&1
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "Forbidden: CLI execution only.\n";
    exit(1);
}

$t0 = microtime(true);

define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . '/app');

$autoload = ROOT_PATH . '/vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
}

require_once ROOT_PATH . '/app/Config/constants.php';
require_once ROOT_PATH . '/app/Core/helpers.php';
require_once ROOT_PATH . '/app/Config/database.php';
require_once ROOT_PATH . '/app/Core/Crypto.php';
require_once ROOT_PATH . '/app/Services/AuditService.php';
require_once ROOT_PATH . '/app/Services/DataTransferService.php';
require_once ROOT_PATH . '/app/Services/DataTransfer/ScheduledImportService.php';
if (file_exists(ROOT_PATH . '/app/Core/CronHeartbeat.php')) {
    require_once ROOT_PATH . '/app/Core/CronHeartbeat.php';
}

$lockPath = ROOT_PATH . '/writable/cache/cron_scheduled_imports.lock';
nhEnsureDir(dirname($lockPath), 0750);
$lockFp = fopen($lockPath, 'c+');
if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
    echo date('Y-m-d H:i:s') . " - Another cron_scheduled_imports.php instance is already running. Exiting cleanly.\n";
    exit(0);
}

register_shutdown_function(static function () use ($lockFp): void {
    if (is_resource($lockFp)) {
        flock($lockFp, LOCK_UN);
        fclose($lockFp);
    }
});

$force = in_array('--force', $argv ?? [], true);

try {
    $report = \App\Services\DataTransfer\ScheduledImportService::runDueSchedules(['force' => $force]);
    $elapsedMs = (int)round((microtime(true) - $t0) * 1000);

    if (class_exists('CronHeartbeat')) {
        $status = ($report['failed'] ?? 0) > 0 && ($report['executed'] ?? 0) === 0 ? 'warn' : 'ok';
        CronHeartbeat::record('scheduled_imports', $status, [
            'duration_ms' => $elapsedMs,
            'message'     => sprintf(
                'Checked %d schedule(s): %d executed, %d failed, %d skipped (not due)',
                (int)$report['checked'],
                (int)$report['executed'],
                (int)$report['failed'],
                (int)$report['skipped_not_due']
            ),
        ]);
    }

    echo date('Y-m-d H:i:s') . " - " . json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    exit(($report['failed'] ?? 0) > 0 && ($report['executed'] ?? 0) === 0 ? 1 : 0);
} catch (\Throwable $e) {
    $elapsedMs = (int)round((microtime(true) - $t0) * 1000);
    if (class_exists('CronHeartbeat')) {
        CronHeartbeat::record('scheduled_imports', 'error', [
            'duration_ms' => $elapsedMs,
            'message'     => $e->getMessage(),
        ]);
    }
    fwrite(STDERR, date('Y-m-d H:i:s') . " - ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
