<?php
namespace App\Services;

/**
 * Aggregated Admin System Health Service.
 * Reports cron heartbeats & overdue warnings, failed/stuck email queue rows,
 * payments needing attention, disk free space, and recent application error logs.
 */
class AdminHealthService {
    /**
     * @return array<string, mixed>
     */
    public static function getHealthReport(?\PDO $db = null): array {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $db = $db ?? (function_exists('getDB') ? getDB() : null);

        // 1. Disk Space Telemetry
        $freeBytes = nhStreamCall(static fn (): float|false => disk_free_space($root), $_);
        $totalBytes = nhStreamCall(static fn (): float|false => disk_total_space($root), $_);
        $freeMb = is_numeric($freeBytes) ? round(((float)$freeBytes) / 1048576, 1) : null;
        $totalMb = is_numeric($totalBytes) ? round(((float)$totalBytes) / 1048576, 1) : null;
        $diskLow = ($freeMb !== null && $freeMb < 250.0);

        // 2. Email Queue Health
        $emailStats = [
            'failed'        => 0,
            'pending'       => 0,
            'queued'        => 0,
            'stuck_sending' => 0,
        ];
        if ($db instanceof \PDO) {
            try {
                $rows = $db->query("SELECT status, COUNT(*) AS cnt FROM email_queue GROUP BY status")->fetchAll(\PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $st = (string)($r['status'] ?? '');
                    if (isset($emailStats[$st])) {
                        $emailStats[$st] = (int)$r['cnt'];
                    }
                }
                $stuck = $db->query("SELECT COUNT(*) FROM email_queue WHERE status = 'sending' AND updated_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)")->fetchColumn();
                $emailStats['stuck_sending'] = (int)($stuck ?: 0);
            } catch (\Throwable $e) {
                error_log('AdminHealthService email_queue telemetry error: ' . $e->getMessage());
            }
        }

        // 3. Payments Needing Attention
        $paymentStats = [
            'needs_attention' => 0,
            'refund_failed'   => 0,
            'stale_pending'   => 0,
        ];
        if ($db instanceof \PDO) {
            try {
                // A15-BUG-09: Share single source of truth with Financial Reports Attention Queue
                if (!class_exists('App\\Services\\PaymentReconciliationService') && file_exists($root . '/app/Services/PaymentReconciliationService.php')) {
                    require_once $root . '/app/Services/PaymentReconciliationService.php';
                }
                $paymentStats['needs_attention'] = class_exists('App\\Services\\PaymentReconciliationService')
                    ? \App\Services\PaymentReconciliationService::countPaymentsNeedingAttention($db)
                    : (int)($db->query("SELECT COUNT(*) FROM payments WHERE needs_attention = 1")->fetchColumn() ?: 0);
                $paymentStats['refund_failed'] = (int)($db->query("SELECT COUNT(*) FROM payments WHERE status = 'refund_failed'")->fetchColumn() ?: 0);
                $paymentStats['stale_pending'] = (int)($db->query("SELECT COUNT(*) FROM payments WHERE status IN ('pending', 'created') AND created_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)")->fetchColumn() ?: 0);
            } catch (\Throwable $e) {
                error_log('AdminHealthService payments telemetry error: ' . $e->getMessage());
            }
        }

        // 4. Cron Heartbeats & Overdue / Never-Run / Late Alerts
        if (!class_exists('CronHeartbeat') && file_exists($root . '/app/Core/CronHeartbeat.php')) {
            require_once $root . '/app/Core/CronHeartbeat.php';
        }
        $cronStatuses = class_exists('CronHeartbeat') ? \CronHeartbeat::getAllStatuses() : [];
        $overdueCrons = class_exists('CronHeartbeat') ? \CronHeartbeat::getOverdueJobs() : [];
        $neverRunCrons = array_values(array_filter(
            $cronStatuses,
            static fn(array $c): bool => !empty($c['never_run'])
        ));
        $coreNeverRun = array_values(array_filter(
            $neverRunCrons,
            static fn(array $c): bool => in_array((string)($c['job'] ?? ''), ['hostinger_master', 'send_emails', 'reconcile_payments', 'expire_jobs'], true)
        ));

        // 5. Log Errors Summary (writable/logs)
        $logDir = $root . '/writable/logs';
        $logFilesCount = 0;
        $recentLogErrors = 0;
        $totalLogBytes = 0;
        if (is_dir($logDir)) {
            $cutoff = time() - 86400;
            foreach (glob($logDir . '/*.log') ?: [] as $lf) {
                if (!is_file($lf)) continue;
                $logFilesCount++;
                $totalLogBytes += (int)filesize($lf);
                if (filemtime($lf) >= $cutoff && is_readable($lf)) {
                    $readErr = null;
                    $lines = nhStreamCall(static fn (): array|false => file($lf, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), $readErr);
                    if (!is_array($lines)) {
                        if ($readErr !== null) {
                            \App\Core\ErrorHandler::logMessage('WARNING', "AdminHealthService failed reading log '{$lf}': {$readErr}");
                        }
                        $lines = [];
                    }
                    foreach (array_slice($lines, -200) as $line) {
                        if (stripos($line, 'error') !== false || stripos($line, 'critical') !== false || stripos($line, 'exception') !== false) {
                            $recentLogErrors++;
                        }
                    }
                }
            }
        }

        // 6. Scraper Auto-Paused Sources
        $pausedScrapers = 0;
        if ($db instanceof \PDO) {
            try {
                $pausedScrapers = (int)($db->query("SELECT COUNT(*) FROM career_portals WHERE is_active = 0")->fetchColumn() ?: 0);
            } catch (\Throwable $e) {
                \App\Core\ErrorHandler::logWarningThrowable($e, 'AdminHealthService::getSummary career_portals count failed');
            }
        }

        // Build actionable warnings
        $alerts = [];
        if ($diskLow) {
            $alerts[] = ['severity' => 'critical', 'title' => 'Low Disk Space', 'message' => "Only {$freeMb} MB remaining on disk.", 'url' => '/admin/maintenance'];
        }
        if ($emailStats['failed'] > 0) {
            $alerts[] = ['severity' => 'warning', 'title' => 'Failed Emails in Queue', 'message' => "{$emailStats['failed']} email(s) failed delivery.", 'url' => '/admin/email-queue?tab=queue'];
        }
        $payAlerts = $paymentStats['needs_attention'] + $paymentStats['refund_failed'];
        if ($payAlerts > 0) {
            $alerts[] = ['severity' => 'critical', 'title' => 'Payments Need Attention', 'message' => "{$payAlerts} payment(s)/refund(s) require inspection.", 'url' => '/admin/payments/attention'];
        }
        if (!empty($overdueCrons)) {
            $names = implode(', ', array_map(static fn($c) => (string)$c['label'], array_slice($overdueCrons, 0, 3)));
            $alerts[] = ['severity' => 'warning', 'title' => 'Overdue or Failed Cron Jobs', 'message' => count($overdueCrons) . " job(s) late/errored: {$names}.", 'url' => '/admin/maintenance'];
        }
        if (!empty($coreNeverRun) || (!empty($cronStatuses) && count($neverRunCrons) === count($cronStatuses))) {
            $missingList = !empty($coreNeverRun) ? $coreNeverRun : $neverRunCrons;
            $names = implode(', ', array_map(static fn($c) => (string)$c['label'], array_slice($missingList, 0, 3)));
            $alerts[] = ['severity' => 'warning', 'title' => 'Cron Jobs Have Never Run', 'message' => count($missingList) . " scheduled job(s) have no recorded heartbeat yet ({$names}). Verify cron setup.", 'url' => '/admin/maintenance'];
        }
        if ($recentLogErrors > 0) {
            $alerts[] = ['severity' => 'info', 'title' => 'Recent Error Logs', 'message' => "{$recentLogErrors} recent error line(s) logged in last 24h.", 'url' => '/admin/system-logs'];
        }

        $overall = 'healthy';
        foreach ($alerts as $a) {
            if ($a['severity'] === 'critical') {
                $overall = 'critical';
                break;
            }
            if ($a['severity'] === 'warning') {
                $overall = 'warning';
            }
        }

        return [
            'overall_status'    => $overall,
            'disk'              => [
                'free_mb'  => $freeMb,
                'total_mb' => $totalMb,
                'low'      => $diskLow,
            ],
            'email_queue'       => $emailStats,
            'payments'          => $paymentStats,
            'cron'              => [
                'jobs'            => $cronStatuses,
                'overdue_count'   => count($overdueCrons),
                'overdue_jobs'    => $overdueCrons,
                'never_run_count' => count($neverRunCrons),
                'never_run_jobs'  => $neverRunCrons,
            ],
            'logs'              => [
                'files_count'       => $logFilesCount,
                'total_kb'          => round($totalLogBytes / 1024, 1),
                'recent_errors_24h' => $recentLogErrors,
            ],
            'paused_scrapers'   => $pausedScrapers,
            'alerts'            => $alerts,
        ];
    }
}
