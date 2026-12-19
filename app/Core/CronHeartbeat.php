<?php
/**
 * NexHire - Centralized Cron Heartbeat & Late-Job Monitor
 * Persists lightweight atomic JSON execution heartbeats in writable/cache/cron_heartbeats.json
 * so shared-hosting admins can detect stopped, missing, or overdue cron jobs immediately.
 */
class CronHeartbeat {
    public const HEARTBEAT_FILE = '/writable/cache/cron_heartbeats.json';

    /** @var array<string, array{label: string, expected_interval: int}> */
    public static array $registry = [
        'hostinger_master'   => ['label' => 'Master Hostinger Scheduler', 'expected_interval' => 900],
        'send_emails'        => ['label' => 'Email Queue & Alerts', 'expected_interval' => 900],
        'reconcile_payments' => ['label' => 'Payment Reconciliation', 'expected_interval' => 1800],
        'expire_jobs'        => ['label' => 'Job & Subscription Expiry', 'expected_interval' => 7200],
        'match_alerts'       => ['label' => 'Smart Job Match Alerts', 'expected_interval' => 86400],
        'run_scrapers'       => ['label' => 'External Job Scrapers', 'expected_interval' => 43200],
        'backup_db'          => ['label' => 'Scheduled DB Backup', 'expected_interval' => 90000],
        'cron_backup'        => ['label' => 'Scheduled App Backup CLI', 'expected_interval' => 90000],
        'scheduled_imports'  => ['label' => 'Scheduled Data Exchange Imports', 'expected_interval' => 3600],
    ];

    private static function resolvePath(): string {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        return $root . self::HEARTBEAT_FILE;
    }

    /**
     * Record a cron job execution heartbeat using exclusive file lock + atomic swap.
     *
     * @param array<string, mixed> $meta
     */
    public static function record(string $jobName, string $status = 'ok', array $meta = []): void {
        $path = self::resolvePath();
        $dir = dirname($path);
        if (function_exists('nhEnsureDir')) {
            nhEnsureDir($dir, 0755);
        } elseif (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $lockPath = $path . '.lock';
        $fp = fopen($lockPath, 'c+');
        if ($fp !== false) {
            flock($fp, LOCK_EX);
        }

        try {
            $data = self::readUnlocked($path);
            $now = time();
            $data[$jobName] = [
                'job'             => $jobName,
                'label'           => self::$registry[$jobName]['label'] ?? $jobName,
                'status'          => $status,
                'last_run_at'     => gmdate('c', $now),
                'last_run_local'  => date('Y-m-d H:i:s', $now),
                'last_run_ts'     => $now,
                'duration_ms'     => isset($meta['duration_ms']) ? (int)$meta['duration_ms'] : null,
                'message'         => isset($meta['message']) ? mb_substr((string)$meta['message'], 0, 400) : null,
                'meta'            => $meta,
            ];
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if (is_string($json)) {
                if (function_exists('nhWriteFileAtomic')) {
                    nhWriteFileAtomic($path, $json, 0644);
                } else {
                    file_put_contents($path, $json, LOCK_EX);
                }
            }
        } finally {
            if ($fp !== false) {
                flock($fp, LOCK_UN);
                fclose($fp);
            }
        }
    }

    /**
     * Return full status report for all known and recorded cron jobs.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getAllStatuses(?int $referenceNow = null): array {
        $now = $referenceNow ?? time();
        $recorded = self::readUnlocked(self::resolvePath());
        $keys = array_unique(array_merge(array_keys(self::$registry), array_keys($recorded)));
        $out = [];

        foreach ($keys as $key) {
            $rec = $recorded[$key] ?? null;
            $expected = self::$registry[$key]['expected_interval'] ?? 86400;
            $lastTs = isset($rec['last_run_ts']) ? (int)$rec['last_run_ts'] : null;
            $age = ($lastTs !== null) ? max(0, $now - $lastTs) : null;
            $isOverdue = ($lastTs !== null && $age > $expected);
            $neverRun = ($lastTs === null);

            $out[$key] = [
                'job'               => $key,
                'label'             => $rec['label'] ?? (self::$registry[$key]['label'] ?? $key),
                'status'            => $rec['status'] ?? 'never_run',
                'last_run_at'       => $rec['last_run_at'] ?? null,
                'last_run_local'    => $rec['last_run_local'] ?? null,
                'last_run_ts'       => $lastTs,
                'age_seconds'       => $age,
                'expected_interval' => $expected,
                'is_overdue'        => $isOverdue,
                'never_run'         => $neverRun,
                'duration_ms'       => $rec['duration_ms'] ?? null,
                'message'           => $rec['message'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * Return jobs whose last recorded run exceeded their expected schedule window or failed.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getOverdueJobs(?int $referenceNow = null): array {
        $statuses = self::getAllStatuses($referenceNow);
        $overdue = [];
        foreach ($statuses as $row) {
            if (!empty($row['is_overdue']) || $row['status'] === 'error' || $row['status'] === 'failed') {
                $overdue[] = $row;
            }
        }
        return $overdue;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function readUnlocked(string $path): array {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
