<?php
/**
 * NexHire - Hostinger Shared Hosting Unified Cron Service
 * Designed specifically for Hostinger Shared Hosting environments where cron jobs are limited.
 * Manages all scheduled tasks (emails, job expiration, backups, database hygiene, and log rotation)
 * inside a single unified runner with fault-tolerant non-blocking locking.
 */
class HostingerCronService {

    private static string $cacheDir = '';
    private static string $stateFile = '';

    private static function init(): void {
        self::$cacheDir = ROOT_PATH . '/writable/cache';
        nhEnsureDir(self::$cacheDir, 0755);
        self::$stateFile = self::$cacheDir . '/cron_schedule.json';
    }

    /**
     * Run all scheduled tasks according to intervals
     * @return array<string, mixed> Execution report
     */
    public static function run(): array {
        self::init();

        $lockPath = self::$cacheDir . '/hostinger_cron.lock';
        $lockFile = fopen($lockPath, 'c+');
        if (!$lockFile || !flock($lockFile, LOCK_EX | LOCK_NB)) {
            if (is_resource($lockFile)) {
                fclose($lockFile);
            }
            return [
                'status' => 'skipped',
                'message' => 'Another instance of HostingerCronService is already running.',
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }

        if (!class_exists('BackupManager') && file_exists(ROOT_PATH . '/app/Core/BackupManager.php')) {
            require_once ROOT_PATH . '/app/Core/BackupManager.php';
        }
        if (class_exists('BackupManager')) {
            BackupManager::applyLongRunningGuards(300, '512M');
        }

        $now = time();
        $timeBudgetSeconds = 220;
        $report = [
            'status' => 'success',
            'started_at' => date('Y-m-d H:i:s', $now),
            'tasks' => []
        ];

        try {
        $state = [];
        if (file_exists(self::$stateFile)) {
            $raw = nhReadFile(self::$stateFile);
            $state = $raw ? json_decode($raw, true) : [];
        }
        if (!is_array($state)) {
            $state = [];
        }

        $db = getDB();

        // -------------------------------------------------------------
        // Task 1: Email Queue Processing (Runs on EVERY invocation)
        // -------------------------------------------------------------
        try {
            require_once ROOT_PATH . '/app/Core/Mailer.php';
            $mailer = new Mailer();
            $emailsProcessed = $mailer->processQueue(20);
            $report['tasks']['emails'] = [
                'status' => 'executed',
                'sent_count' => $emailsProcessed['sent'] ?? 0,
                'failed_count' => $emailsProcessed['failed'] ?? 0,
                'skipped_count' => $emailsProcessed['skipped'] ?? 0
            ];
        } catch (Throwable $e) {
            $report['tasks']['emails'] = [
                'status' => 'error',
                'error' => $e->getMessage()
            ];
        }

        // -------------------------------------------------------------
        // Task 2: Expire Old Jobs (Runs hourly: >= 3600 seconds)
        // -------------------------------------------------------------
        $lastExpired = $state['last_job_expiration'] ?? 0;
        if (($now - $lastExpired) >= 3600) {
            try {
                require_once ROOT_PATH . '/app/Services/JobExpirationService.php';
                $expResult = JobExpirationService::expirePastDeadlineJobs();
                $state['last_job_expiration'] = $now;
                $report['tasks']['job_expiration'] = [
                    'status' => 'executed',
                    'expired_jobs_count' => $expResult['expired_count'],
                    'notifications_sent' => $expResult['notifications_sent']
                ];
            } catch (Throwable $e) {
                $report['tasks']['job_expiration'] = [
                    'status' => 'error',
                    'error' => $e->getMessage()
                ];
            }
        } else {
            $report['tasks']['job_expiration'] = [
                'status' => 'skipped',
                'next_due_in_seconds' => 3600 - ($now - $lastExpired)
            ];
        }

        // -------------------------------------------------------------
        // Task 3: Scheduled Backups (Disabled / Daily / Weekly + Remote + Email)
        // -------------------------------------------------------------
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        $schedCfg = BackupManager::getScheduleConfig();
        $lastBackupAt = (int)($state['last_scheduled_backup'] ?? ($state['last_daily_maintenance'] ?? 0));
        if ($schedCfg['interval_seconds'] === null) {
            $report['tasks']['scheduled_backup'] = [
                'status' => 'disabled',
                'frequency' => 'disabled',
            ];
        } elseif (($now - $lastBackupAt) >= $schedCfg['interval_seconds']) {
            try {
                $backupResult = BackupManager::runScheduledBackup('hostinger_' . $schedCfg['frequency'], true);
                $state['last_scheduled_backup'] = $now;
                $report['tasks']['scheduled_backup'] = [
                    'status' => !empty($backupResult['success']) ? 'executed' : 'error',
                    'frequency' => $schedCfg['frequency'],
                    'type' => $schedCfg['backup_type'],
                    'backup' => $backupResult['file'] ?? '',
                    'remote_upload' => $backupResult['remote_upload'] ?? [],
                    'error' => $backupResult['error'] ?? '',
                ];
            } catch (Throwable $bEx) {
                $report['tasks']['scheduled_backup'] = [
                    'status' => 'error',
                    'error' => $bEx->getMessage(),
                ];
            }
        } else {
            $report['tasks']['scheduled_backup'] = [
                'status' => 'skipped',
                'frequency' => $schedCfg['frequency'],
                'next_due_in_seconds' => $schedCfg['interval_seconds'] - ($now - $lastBackupAt),
            ];
        }

        // -------------------------------------------------------------
        // Task 3B: Daily DB Hygiene & Log Rotation (Every 24h)
        // -------------------------------------------------------------
        $lastDaily = $state['last_daily_maintenance'] ?? 0;
        if (($now - $lastDaily) >= 86400) {
            try {
                require_once ROOT_PATH . '/app/Core/RateLimiter.php';

                // Database table pruning
                $p1 = $db->exec("DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 60 DAY");
                $p2 = $db->exec("DELETE FROM otp_codes WHERE created_at < NOW() - INTERVAL 7 DAY OR is_used = 1");
                $p3 = $db->exec("DELETE FROM email_queue WHERE status = 'sent' AND sent_at < NOW() - INTERVAL 30 DAY");
                $p4 = $db->exec("DELETE FROM password_resets WHERE created_at < NOW() - INTERVAL 7 DAY");
                $p5 = $db->exec("DELETE FROM activity_log WHERE created_at < NOW() - INTERVAL 180 DAY");
                $p6 = $db->exec("DELETE FROM profile_views WHERE viewed_at < NOW() - INTERVAL 90 DAY");

                // Rate limiter, session, JWT blacklist & temporary upload sweeping (keeps directories capped even under floods)
                RateLimiter::cleanup(1000, 2500, 86400);
                if (class_exists('Session')) {
                    Session::cleanupDirectory(1000, 3000, 7200);
                }
                if (!class_exists(\App\Core\JWTService::class, false) && is_file(ROOT_PATH . '/app/Core/JWTService.php')) {
                    require_once ROOT_PATH . '/app/Core/JWTService.php';
                }
                $jwtBlacklistCleaned = class_exists(\App\Core\JWTService::class) ? \App\Core\JWTService::cleanBlacklist() : 0;
                if (!class_exists('FileManager', false) && is_file(ROOT_PATH . '/app/Services/FileManager.php')) {
                    require_once ROOT_PATH . '/app/Services/FileManager.php';
                }
                $tempFilesCleaned = class_exists('FileManager') ? FileManager::cleanupTempFiles(3600) : ['deleted' => 0];

                // Log rotation (> 5 MB)
                $logDir = ROOT_PATH . '/writable/logs';
                $rotatedLogs = [];
                if (is_dir($logDir)) {
                    $logFiles = glob($logDir . '/*.log');
                    if ($logFiles) {
                        foreach ($logFiles as $logFile) {
                            if (filesize($logFile) > 5 * 1024 * 1024) {
                                $archived = $logFile . '.' . date('Ymd_His') . '.old';
                                rename($logFile, $archived);
                                touch($logFile);
                                $rotatedLogs[] = basename($logFile);
                            }
                        }
                    }
                }

                $state['last_daily_maintenance'] = $now;
                $report['tasks']['daily_maintenance'] = [
                    'status' => 'executed',
                    'backup' => $report['tasks']['scheduled_backup']['backup'] ?? '',
                    'pruned' => [
                        'login_attempts' => (int) $p1,
                        'otps' => (int) $p2,
                        'email_queue' => (int) $p3,
                        'resets' => (int) $p4,
                        'activity_log' => (int) $p5,
                        'profile_views' => (int) $p6,
                        'jwt_blacklist' => $jwtBlacklistCleaned,
                        'temp_uploads' => (int) $tempFilesCleaned['deleted']
                    ],
                    'rotated_logs' => $rotatedLogs
                ];
            } catch (Throwable $e) {
                $report['tasks']['daily_maintenance'] = [
                    'status' => 'error',
                    'error' => $e->getMessage()
                ];
            }
        } else {
            $report['tasks']['daily_maintenance'] = [
                'status' => 'skipped',
                'next_due_in_seconds' => 86400 - ($now - $lastDaily)
            ];
        }

        // -------------------------------------------------------------
        // Task 4: Resume Parse Queue Processing (Runs on EVERY invocation)
        // -------------------------------------------------------------
        try {
            $resumesProcessed = self::processResumeParseJobs($db);
            $report['tasks']['resume_parsing'] = [
                'status' => 'executed',
                'parsed_count' => $resumesProcessed
            ];
        } catch (Throwable $e) {
            $report['tasks']['resume_parsing'] = [
                'status' => 'error',
                'error'  => $e->getMessage()
            ];
        }

        // -------------------------------------------------------------
        // Task 5: Advertising Marketplace Lifecycle (Every invocation)
        // -------------------------------------------------------------
        try {
            if (file_exists(ROOT_PATH . '/app/Services/AdMarketplaceService.php')) {
                require_once ROOT_PATH . '/app/Services/AdMarketplaceService.php';
                $cleanedHolds = AdMarketplaceService::cleanupExpiredHolds();
                $activatedScheduled = AdMarketplaceService::activateScheduledCampaigns();
                $expiredCampaigns = AdMarketplaceService::completeExpiredCampaigns();
                $report['tasks']['ad_marketplace'] = [
                    'status'              => 'executed',
                    'cleaned_holds'       => $cleanedHolds,
                    'activated_scheduled' => $activatedScheduled,
                    'expired_campaigns'   => $expiredCampaigns,
                ];
            }
        } catch (Throwable $e) {
            $report['tasks']['ad_marketplace'] = [
                'status' => 'error',
                'error'  => $e->getMessage()
            ];
        }

        // -------------------------------------------------------------
        // Task 6: Recruiter Subscription Expiry Synchronization
        // -------------------------------------------------------------
        try {
            if (file_exists(ROOT_PATH . '/app/Services/RecruiterSubscriptionService.php')) {
                require_once ROOT_PATH . '/app/Services/RecruiterSubscriptionService.php';
                $expiredSubs = RecruiterSubscriptionService::syncAllExpiredSubscriptions();
                $report['tasks']['subscription_sync'] = [
                    'status'       => 'executed',
                    'expired_subs' => $expiredSubs,
                ];
            }
        } catch (Throwable $e) {
            $report['tasks']['subscription_sync'] = [
                'status' => 'error',
                'error'  => $e->getMessage()
            ];
        }

        // -------------------------------------------------------------
        // Task 7: SEO Automation Engine, Indexing Queue & Anomaly Detector
        // -------------------------------------------------------------
        if ((time() - $now) >= $timeBudgetSeconds) {
            $report['tasks']['seo_automation'] = [
                'status' => 'skipped',
                'reason' => 'Execution time budget exceeded (' . $timeBudgetSeconds . 's); deferred to next cron run.',
            ];
        } else {
            try {
                if (file_exists(ROOT_PATH . '/app/Core/SeoAutomationService.php')) {
                    require_once ROOT_PATH . '/app/Core/SeoAutomationService.php';
                    $seoResults = SeoAutomationService::runAllWorkflows();
                    $report['tasks']['seo_automation'] = [
                        'status'  => 'executed',
                        'details' => $seoResults
                    ];
                }
            } catch (Throwable $e) {
                $report['tasks']['seo_automation'] = [
                    'status' => 'error',
                    'error'  => $e->getMessage()
                ];
            }
        }

        // -------------------------------------------------------------
        // Task 8: Pending Payment & Order Gateway Reconciliation (>= 10 min)
        // -------------------------------------------------------------
        $lastReconciled = $state['last_payment_reconciliation'] ?? 0;
        if (($now - $lastReconciled) >= 600) {
            try {
                if (file_exists(ROOT_PATH . '/app/Services/PaymentReconciliationService.php')) {
                    require_once ROOT_PATH . '/app/Services/PaymentService.php';
                    require_once ROOT_PATH . '/app/Services/PaymentReconciliationService.php';
                    $recResult = PaymentReconciliationService::reconcilePendingPayments(10, 50);
                    $state['last_payment_reconciliation'] = $now;
                    $report['tasks']['payment_reconciliation'] = array_merge(['status' => 'executed'], [
                        'checked'       => $recResult['checked'],
                        'fulfilled'     => $recResult['fulfilled'],
                        'failed'        => $recResult['failed'],
                        'flagged'       => $recResult['flagged'],
                        'still_pending' => $recResult['still_pending'],
                    ]);
                }
            } catch (Throwable $e) {
                $report['tasks']['payment_reconciliation'] = [
                    'status' => 'error',
                    'error'  => $e->getMessage(),
                ];
            }
        } else {
            $report['tasks']['payment_reconciliation'] = [
                'status'              => 'skipped',
                'next_due_in_seconds' => 600 - ($now - $lastReconciled),
            ];
        }

        // -------------------------------------------------------------
        // Task 9: Scheduled URL / Google Sheet Data Imports (>= 5 min check)
        // -------------------------------------------------------------
        $lastSchedImports = $state['last_scheduled_imports'] ?? 0;
        if ((time() - $now) >= $timeBudgetSeconds) {
            $report['tasks']['scheduled_imports'] = [
                'status' => 'skipped',
                'reason' => 'Execution time budget exceeded (' . $timeBudgetSeconds . 's); deferred to next cron run.',
            ];
        } elseif (($now - $lastSchedImports) >= 300) {
            try {
                require_once ROOT_PATH . '/app/Services/DataTransferService.php';
                require_once ROOT_PATH . '/app/Services/DataTransfer/ScheduledImportService.php';
                $schedReport = \App\Services\DataTransfer\ScheduledImportService::runDueSchedules();
                $state['last_scheduled_imports'] = $now;
                $report['tasks']['scheduled_imports'] = array_merge(['status' => 'executed'], $schedReport);
            } catch (Throwable $e) {
                $report['tasks']['scheduled_imports'] = [
                    'status' => 'error',
                    'error'  => $e->getMessage(),
                ];
            }
        } else {
            $report['tasks']['scheduled_imports'] = [
                'status'              => 'skipped',
                'next_due_in_seconds' => 300 - ($now - $lastSchedImports),
            ];
        }

        // Save updated state
        nhWriteFileAtomic(self::$stateFile, (string) json_encode($state, JSON_PRETTY_PRINT), 0640);

        $report['completed_at'] = date('Y-m-d H:i:s');

        // Record centralized cron heartbeats for master runner & executed sub-tasks
        if (!class_exists('CronHeartbeat') && file_exists(ROOT_PATH . '/app/Core/CronHeartbeat.php')) {
            require_once ROOT_PATH . '/app/Core/CronHeartbeat.php';
        }
        if (class_exists('CronHeartbeat')) {
            $elapsedMs = (int)round((microtime(true) - $now) * 1000);
            \CronHeartbeat::record('hostinger_master', 'ok', ['duration_ms' => max(0, $elapsedMs)]);
            $taskHeartbeatMap = [
                'emails'                 => 'send_emails',
                'job_expiration'         => 'expire_jobs',
                'database_backup'        => 'backup_db',
                'job_scrapers'           => 'run_scrapers',
                'payment_reconciliation' => 'reconcile_payments',
                'scheduled_imports'      => 'scheduled_imports',
            ];
            foreach ($taskHeartbeatMap as $taskKey => $hbName) {
                if (!empty($report['tasks'][$taskKey]) && ($report['tasks'][$taskKey]['status'] ?? '') !== 'skipped') {
                    $tStatus = (($report['tasks'][$taskKey]['status'] ?? '') === 'error') ? 'error' : 'ok';
                    \CronHeartbeat::record($hbName, $tStatus, $report['tasks'][$taskKey]);
                }
            }
        }

        } finally {
            // Release file lock and database handle even when a task throws
            if (is_resource($lockFile)) {
                flock($lockFile, LOCK_UN);
                fclose($lockFile);
            }
            if (function_exists('closeDB')) {
                closeDB();
            }
        }

        return $report;
    }

    /**
     * Process queued AI resume parsing jobs in background
     */
    public static function processResumeParseJobs(PDO $db): int {
        // 1. Timeout detection: recover stalled processing jobs
        $db->exec("
            UPDATE resume_parse_jobs 
            SET status = IF(attempts < max_attempts, 'queued', 'failed'),
                error_message = IF(attempts < max_attempts, 'Processing timed out, retrying', 'AI parsing timed out after max attempts'),
                started_at = NULL
            WHERE status = 'processing' 
              AND started_at IS NOT NULL 
              AND TIMESTAMPDIFF(SECOND, started_at, NOW()) > timeout_seconds
        ");

        // 2. Fetch up to 5 queued jobs eligible for processing
        $stmt = $db->query("
            SELECT id FROM resume_parse_jobs 
            WHERE status = 'queued' AND attempts < max_attempts 
            ORDER BY id ASC LIMIT 5
        ");
        $jobIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (empty($jobIds)) {
            return 0;
        }

        if (!defined('CRON_RUNNING')) {
            define('CRON_RUNNING', true);
        }

        require_once ROOT_PATH . '/app/Controllers/AIController.php';
        $aiController = new AIController();
        $processed = 0;
        foreach ($jobIds as $id) {
            if ($aiController->processResumeParseJob((int)$id)) {
                $processed++;
            }
        }

        return $processed;
    }
}
