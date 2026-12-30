<?php
/**
 * NexHire — Cron: Match Job Alerts and Dispatch
 * Entrypoint alias delegating to cron_send_emails.php with exclusive lock & heartbeat.
 * Usage: php cron_match_alerts.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Access Denied: Command-line execution only.\n");
}
$matchLockDir = __DIR__ . '/writable/cache';
if (!is_dir($matchLockDir)) {
    mkdir($matchLockDir, 0755, true);
}
$matchLockFile = fopen($matchLockDir . '/cron_match_alerts.lock', 'c+');
if (!$matchLockFile || !flock($matchLockFile, LOCK_EX | LOCK_NB)) {
    echo date('Y-m-d H:i:s') . " - cron_match_alerts.php already running. Skipping overlapping run.\n";
    return;
}

$matchStart = microtime(true);
try {
    if (file_exists(__DIR__ . '/app/Core/BackupManager.php')) {
        require_once __DIR__ . '/app/Core/BackupManager.php';
        if (class_exists('BackupManager')) {
            BackupManager::applyLongRunningGuards(300, '256M');
        }
    }
    require_once __DIR__ . '/cron_send_emails.php';
    if (file_exists(__DIR__ . '/app/Core/CronHeartbeat.php')) {
        require_once __DIR__ . '/app/Core/CronHeartbeat.php';
        CronHeartbeat::record('match_alerts', 'ok', ['duration_ms' => (int)round((microtime(true) - $matchStart) * 1000)]);
    }
} finally {
    flock($matchLockFile, LOCK_UN);
    fclose($matchLockFile);
}
