<?php
/**
 * NexHire - Scheduled CLI Cron Backup Script
 * Designed for cPanel / Hostinger scheduled cron jobs.
 * 
 * Usage in cPanel / Crontab:
 *   # Daily full backup at 2:00 AM:
 *   0 2 * * * /usr/local/bin/php /home/username/public_html/bin/cron_backup.php --type=full --retention=10 >> /dev/null 2>&1
 * 
 * Options:
 *   --type=full|database|files   Backup type (default: full)
 *   --label=custom_label         Label identifier (default: cron_scheduled)
 *   --retention=N                Max backups to keep (default: 10)
 *   --notify-email=email@domain  Email to receive status report (optional)
 *   --include-secrets            Include .env config secrets (default: false)
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "Forbidden: CLI execution only.\n";
    exit(1);
}

// Bootstrap application environment
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . '/app');
if (!defined('CRON_RUNNING')) {
    define('CRON_RUNNING', true);
}

require_once ROOT_PATH . '/app/Config/constants.php';
require_once ROOT_PATH . '/app/Core/helpers.php';
require_once ROOT_PATH . '/app/Config/database.php';
require_once ROOT_PATH . '/app/Core/BackupManager.php';
if (file_exists(ROOT_PATH . '/app/Core/CronHeartbeat.php')) {
    require_once ROOT_PATH . '/app/Core/CronHeartbeat.php';
}

// Acquire exclusive non-blocking process lock so overlapping cron runs do not corrupt backups
$backupLockPath = ROOT_PATH . '/writable/cache/cron_backup.lock';
nhEnsureDir(dirname($backupLockPath), 0755);
$backupLockFp = fopen($backupLockPath, 'c+');
if (!$backupLockFp || !flock($backupLockFp, LOCK_EX | LOCK_NB)) {
    echo date('Y-m-d H:i:s') . " - Another bin/cron_backup.php instance is already running. Exiting cleanly.\n";
    exit(0);
}
register_shutdown_function(static function () use ($backupLockFp): void {
    if (is_resource($backupLockFp)) {
        flock($backupLockFp, LOCK_UN);
        fclose($backupLockFp);
    }
});

if (file_exists(ROOT_PATH . '/app/Core/Mailer.php')) {
    require_once ROOT_PATH . '/app/Core/Mailer.php';
}
if (file_exists(ROOT_PATH . '/app/Services/AuditService.php')) {
    require_once ROOT_PATH . '/app/Services/AuditService.php';
}

echo "========================================================\n";
echo " NexHire Enterprise Scheduled Backup Runner\n";
echo " Started: " . date('Y-m-d H:i:s') . "\n";
echo "========================================================\n";

// Parse CLI options with Admin schedule settings as defaults
$schedCfg = BackupManager::getScheduleConfig();
$type = $schedCfg['backup_type'] ?: 'full';
$label = 'cron_scheduled';
$retention = $schedCfg['retention'] ?: 10;
$notifyEmail = $schedCfg['notify_email'] ?: null;
$includeSecrets = false;
$encryptArchive = true;
$remoteMode = null; // null = follow backup_remote_auto_upload setting
$passphrase = null;

foreach ($argv as $arg) {
    if (str_starts_with($arg, '--type=')) {
        $type = substr($arg, 7);
    } elseif (str_starts_with($arg, '--label=')) {
        $label = substr($arg, 8);
    } elseif (str_starts_with($arg, '--retention=')) {
        $retention = max(1, (int)substr($arg, 12));
    } elseif (str_starts_with($arg, '--notify-email=')) {
        $notifyEmail = trim(substr($arg, 15));
    } elseif (str_starts_with($arg, '--passphrase=')) {
        $passphrase = substr($arg, 13);
    } elseif ($arg === '--include-secrets') {
        $includeSecrets = true;
    } elseif ($arg === '--no-encrypt') {
        $encryptArchive = false;
    } elseif ($arg === '--encrypt') {
        $encryptArchive = true;
    } elseif ($arg === '--remote') {
        $remoteMode = true;
    } elseif ($arg === '--no-remote') {
        $remoteMode = false;
    }
}

echo "Parameters:\n";
echo " - Type: {$type}\n";
echo " - Label: {$label}\n";
echo " - Retention: {$retention}\n";
echo " - Encryption: " . ($encryptArchive ? "Enabled (AES-256-GCM)" : "Disabled (--no-encrypt)") . "\n";
echo " - Secrets: " . ($includeSecrets ? "Included (Caution)" : "Excluded (Safe)") . "\n";
echo " - Notification: " . ($notifyEmail ? $notifyEmail : "Disabled") . "\n";
echo "--------------------------------------------------------\n";
echo "Executing backup generation...\n";

$startTime = microtime(true);
BackupManager::applyLongRunningGuards(600, '512M');
BackupManager::setRetentionLimit($retention);
$backupOpts = ['encrypt' => $encryptArchive];
if ($remoteMode !== null) {
    $backupOpts['upload_remote'] = $remoteMode;
}
if ($passphrase !== null && $passphrase !== '') {
    $backupOpts['passphrase'] = $passphrase;
}
$result = BackupManager::createBackup($label, $type, $includeSecrets, $backupOpts);
$duration = round(microtime(true) - $startTime, 2);

if ($result['success']) {
    if (class_exists('CronHeartbeat')) {
        CronHeartbeat::record('cron_backup', 'ok', ['file' => $result['file'] ?? '', 'duration_ms' => (int)round($duration * 1000)]);
    }
    $remoteInfo = $result['remote_upload'] ?? [];
    $remoteSummary = !empty($remoteInfo['attempted'])
        ? (!empty($remoteInfo['success']) ? "Uploaded ({$remoteInfo['provider']}: {$remoteInfo['remote_target']})" : "FAILED ({$remoteInfo['provider']}: {$remoteInfo['error']})")
        : 'Skipped (not enabled)';
    echo "SUCCESS: Backup created successfully!\n";
    echo " - File: {$result['file']}\n";
    echo " - Size: {$result['size_human']}\n";
    echo " - Tables: " . ($result['manifest']['total_tables'] ?? 0) . "\n";
    echo " - Total Rows: " . number_format($result['manifest']['total_rows'] ?? 0) . "\n";
    echo " - Total Files: " . number_format($result['manifest']['total_files'] ?? 0) . " (Public: " . ($result['manifest']['public_files'] ?? 0) . ", Private: " . ($result['manifest']['private_files'] ?? 0) . ")\n";
    echo " - Off-Site Upload: {$remoteSummary}\n";
    echo " - Time Elapsed: {$duration}s\n";

    if (!empty($notifyEmail) && BackupManager::sendBackupReportEmail((string)$notifyEmail, $result, $duration, $label)) {
        echo "Notification email dispatched to {$notifyEmail}.\n";
    }

    echo "========================================================\n";
    exit(0);
} else {
    if (class_exists('CronHeartbeat')) {
        CronHeartbeat::record('cron_backup', 'error', ['message' => (string)($result['error'] ?? 'Backup failed'), 'duration_ms' => (int)round($duration * 1000)]);
    }
    echo "ERROR: Backup creation failed!\n";
    echo "Reason: {$result['error']}\n";

    if (!empty($notifyEmail) && BackupManager::sendBackupReportEmail((string)$notifyEmail, $result, $duration, $label)) {
        echo "Alert notification email sent to {$notifyEmail}.\n";
    }

    echo "========================================================\n";
    exit(1);
}
