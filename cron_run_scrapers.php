<?php
/**
 * NexHire — Cron: Run job scrapers
 * Run via: php cron_run_scrapers.php
 * Schedule: Every 5 minutes via Task Scheduler or crontab
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Access Denied: Command-line execution only.\n");
}

$lockDir = __DIR__ . '/writable/cache';
if (!is_dir($lockDir)) {
    $mkErr = null;
    set_error_handler(static function (int $severity, string $message) use (&$mkErr): bool {
        $mkErr = $message;
        return true;
    });
    try {
        mkdir($lockDir, 0755, true);
    } finally {
        restore_error_handler();
    }
    if (!is_dir($lockDir)) {
        fwrite(STDERR, date('Y-m-d H:i:s') . " - Unable to create cron cache dir ({$lockDir}): " . ($mkErr ?? 'mkdir failed') . "\n");
        exit(1);
    }
}
$lockFile = fopen($lockDir . '/cron_scrapers.lock', 'c+');
if (!$lockFile || !flock($lockFile, LOCK_EX | LOCK_NB)) {
    exit(date('Y-m-d H:i:s') . " - Another instance of cron_run_scrapers is already running. Exiting cleanly.\n");
}

require_once __DIR__ . '/app/Config/database.php';
require_once __DIR__ . '/app/Config/constants.php';
require_once __DIR__ . '/app/Core/helpers.php';
require_once __DIR__ . '/app/Core/JobScraper.php';

$db = getDB();

echo date('Y-m-d H:i:s') . " === Scraper Cron Started ===\n";

$results = JobScraper::runAll();

echo "Processed sources: {$results['total_processed']}\n";
echo "Added jobs: {$results['total_added']}\n";

if (file_exists(__DIR__ . '/app/Core/CronHeartbeat.php')) {
    require_once __DIR__ . '/app/Core/CronHeartbeat.php';
    CronHeartbeat::record('run_scrapers', 'ok', ['processed' => $results['total_processed'], 'added' => $results['total_added']]);
}

echo date('Y-m-d H:i:s') . " === Scraper Cron Done ===\n";
if (isset($lockFile) && is_resource($lockFile)) {
    flock($lockFile, LOCK_UN);
    fclose($lockFile);
}
