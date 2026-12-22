<?php
/**
 * NexHire — Cron: Automated Daily Database Backup & Log Rotation
 * Run via: php cron_backup_db.php
 * Schedule: Daily at midnight via Task Scheduler or crontab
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
$lockFile = fopen($lockDir . '/cron_backup.lock', 'c+');
if (!$lockFile || !flock($lockFile, LOCK_EX | LOCK_NB)) {
    exit(date('Y-m-d H:i:s') . " - Another instance of cron_backup_db is already running. Exiting cleanly.\n");
}

require_once __DIR__ . '/app/Config/constants.php';
require_once __DIR__ . '/app/Config/database.php';
require_once __DIR__ . '/app/Core/Session.php';
require_once __DIR__ . '/app/Core/RateLimiter.php';
require_once __DIR__ . '/app/Core/helpers.php';
require_once __DIR__ . '/app/Core/BackupManager.php';

echo date('Y-m-d H:i:s') . " === Automated Scheduled Backup Cron Started ===\n";

$sched = BackupManager::getScheduleConfig();
$result = BackupManager::runScheduledBackup('cron_' . ($sched['frequency'] === 'weekly' ? 'weekly' : 'daily'), false);
if (!empty($result['skipped'])) {
    echo "NOTICE: " . ($result['reason'] ?? 'Scheduled backups are disabled.') . "\n";
} elseif (!empty($result['success'])) {
    echo "SUCCESS: Scheduled backup created successfully ({$sched['backup_type']}).\n";
    echo "File: " . $result['file'] . " (" . ($result['size_human'] ?? round($result['size'] / 1024, 2) . ' KB') . ")\n";
    
    // Log activity
    try {
        $db = getDB();
        $db->prepare("INSERT INTO activity_log (user_id, action, description, created_at) VALUES (NULL, 'db_backup_automated', :desc, NOW())")
           ->execute(['desc' => "Automated backup generated: {$result['file']}"]);
    } catch (Exception $e) {
        error_log('[cron_backup_db] Activity log insert failed: ' . $e->getMessage());
    }
} else {
    echo "ERROR: Backup failed - " . ($result['error'] ?? 'Unknown error') . "\n";
}

// Database hygiene: prune expired and stale records
try {
    $db = getDB();
    $p1 = $db->exec("DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 60 DAY");
    $p2 = $db->exec("DELETE FROM otp_codes WHERE created_at < NOW() - INTERVAL 7 DAY OR is_used = 1");
    $p3 = $db->exec("DELETE FROM email_queue WHERE status = 'sent' AND sent_at < NOW() - INTERVAL 30 DAY");
    $p4 = $db->exec("DELETE FROM password_resets WHERE created_at < NOW() - INTERVAL 7 DAY");
    $p5 = $db->exec("DELETE FROM activity_log WHERE created_at < NOW() - INTERVAL 180 DAY");
    $p6 = $db->exec("DELETE FROM profile_views WHERE viewed_at < NOW() - INTERVAL 90 DAY");
    echo "Database hygiene completed: Pruned {$p1} login attempts, {$p2} OTPs, {$p3} emails, {$p4} resets, {$p5} activity logs, {$p6} profile views.\n";
} catch (Exception $e) {
    echo "Notice: Table pruning skipped: " . $e->getMessage() . "\n";
}

// Rate limiting hygiene: sweep stale files
RateLimiter::cleanup(1000);
echo "Rate limiting hygiene completed: Swept stale rate limit cache files.\n";

// Log rotation: Clean up or rotate logs larger than 5 MB
$logDir = __DIR__ . '/writable/logs';
if (is_dir($logDir)) {
    $logFiles = glob($logDir . '/*.log');
    if ($logFiles) {
        foreach ($logFiles as $logFile) {
            if (filesize($logFile) > 5 * 1024 * 1024) { // > 5 MB
                $archived = $logFile . '.' . date('Ymd_His') . '.old';
                rename($logFile, $archived);
                touch($logFile);
                echo "Rotated oversized log: " . basename($logFile) . " -> " . basename($archived) . "\n";
            }
        }
    }
}

echo date('Y-m-d H:i:s') . " === Database Backup Cron Done ===\n";

if (file_exists(__DIR__ . '/app/Core/CronHeartbeat.php')) {
    require_once __DIR__ . '/app/Core/CronHeartbeat.php';
    CronHeartbeat::record('backup_db', 'ok');
}

if (isset($lockFile) && is_resource($lockFile)) {
    flock($lockFile, LOCK_UN);
    fclose($lockFile);
}
