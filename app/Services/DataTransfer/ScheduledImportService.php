<?php

namespace App\Services\DataTransfer;

use PDO;
use Throwable;
use RuntimeException;
use InvalidArgumentException;
use App\Services\DataTransferService;

/**
 * NexHire - Scheduled Remote URL & Google Sheet CSV/XLSX Import Engine
 * Handles SSRF-safe scheduled feed ingestion (`data_import_schedules`) via web admin or CLI cron.
 */
class ScheduledImportService {

    public const FREQUENCIES = [
        'disabled' => 0,
        'hourly'   => 3600,
        'daily'    => 86400,
        'weekly'   => 604800,
    ];

    /**
     * Fetch a single scheduled import job by ID.
     */
    public static function getSchedule(int $id): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM data_import_schedules WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Normalize a standard Google Sheets share URL into a direct CSV or XLSX export URL.
     */
    public static function normalizeGoogleSheetUrl(string $url, string $format = 'csv'): string {
        $trimmed = trim($url);
        $fmt = strtolower(trim($format)) === 'xlsx' ? 'xlsx' : 'csv';

        if (preg_match('#^https?://docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)#i', $trimmed, $m)) {
            $sheetId = $m[1];
            // Already a /pub? link with output=
            if (preg_match('#/pub\b#i', $trimmed) && str_contains($trimmed, 'output=')) {
                return $trimmed;
            }
            // Preserve /export? if explicitly supplied, otherwise rewrite clean export link
            $gid = null;
            if (preg_match('/(?:[?&#]gid=)(\d+)/', $trimmed, $gm)) {
                $gid = $gm[1];
            }
            $out = "https://docs.google.com/spreadsheets/d/{$sheetId}/export?format={$fmt}";
            if ($gid !== null) {
                $out .= "&gid={$gid}";
            }
            return $out;
        }

        return $trimmed;
    }

    /**
     * Validate and create a scheduled URL / Google Sheet import entry.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function createSchedule(array $input, int $adminId): array {
        $name = trim((string)($input['name'] ?? ''));
        $entity = strtolower(trim((string)($input['entity_type'] ?? '')));
        $sourceType = strtolower(trim((string)($input['source_type'] ?? 'url')));
        $rawUrl = trim((string)($input['source_url'] ?? ''));
        $fileFormat = strtolower(trim((string)($input['file_format'] ?? 'csv')));
        $duplicateRule = strtolower(trim((string)($input['duplicate_rule'] ?? 'skip')));
        $frequency = strtolower(trim((string)($input['frequency'] ?? 'daily')));
        $isActive = !isset($input['is_active']) || !empty($input['is_active']) ? 1 : 0;

        if ($name === '' || mb_strlen($name, 'UTF-8') > 150) {
            throw new InvalidArgumentException('Schedule name is required (max 150 characters).');
        }
        if (!DataTransferService::isImportableEntity($entity)) {
            throw new InvalidArgumentException("Entity '{$entity}' is not importable.");
        }
        if (!in_array($sourceType, ['url', 'google_sheet'], true)) {
            throw new InvalidArgumentException("Invalid source_type '{$sourceType}'. Allowed: url, google_sheet.");
        }
        if (!in_array($fileFormat, ['csv', 'xlsx', 'json'], true)) {
            throw new InvalidArgumentException("Invalid file_format '{$fileFormat}'. Allowed: csv, xlsx, json.");
        }
        if ($sourceType === 'google_sheet' && $fileFormat === 'json') {
            $fileFormat = 'csv';
        }
        if (!in_array($duplicateRule, ['skip', 'update', 'reject'], true)) {
            throw new InvalidArgumentException("Invalid duplicate_rule '{$duplicateRule}'.");
        }
        if (!isset(self::FREQUENCIES[$frequency])) {
            throw new InvalidArgumentException("Invalid frequency '{$frequency}'.");
        }
        if ($rawUrl === '' || mb_strlen($rawUrl, 'UTF-8') > 1000) {
            throw new InvalidArgumentException('A valid http/https source URL (max 1000 characters) is required.');
        }

        $effectiveUrl = ($sourceType === 'google_sheet')
            ? self::normalizeGoogleSheetUrl($rawUrl, $fileFormat)
            : $rawUrl;

        self::assertScheduleUrlAllowed($effectiveUrl, false, true);

        $mappingJson = null;
        $rawMap = $input['column_mapping'] ?? null;
        if (is_string($rawMap) && trim($rawMap) !== '') {
            $decoded = json_decode($rawMap, true);
            if (!is_array($decoded)) {
                throw new InvalidArgumentException('Invalid column_mapping JSON.');
            }
            $mappingJson = json_encode($decoded, JSON_UNESCAPED_UNICODE);
        } elseif (is_array($rawMap) && !empty($rawMap)) {
            $mappingJson = json_encode($rawMap, JSON_UNESCAPED_UNICODE);
        }

        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO data_import_schedules
            (name, entity_type, source_type, source_url, file_format, duplicate_rule, frequency, column_mapping, is_active, created_by, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->execute([
            $name,
            $entity,
            $sourceType,
            $rawUrl,
            $fileFormat,
            $duplicateRule,
            $frequency,
            $mappingJson,
            $isActive,
            $adminId,
        ]);
        $id = (int)$db->lastInsertId();

        if (class_exists('App\Services\AuditService')) {
            \App\Services\AuditService::log(
                'data_import.schedule_created',
                "Created scheduled import #{$id} '{$name}' ({$entity}, {$frequency})",
                'data_import_schedules',
                $id
            );
        }

        return self::getSchedule($id) ?? ['id' => $id];
    }

    /**
     * Toggle active state of a schedule.
     *
     * @return array<string, mixed>
     */
    public static function toggleSchedule(int $id, ?bool $active = null): array {
        $sched = self::getSchedule($id);
        if (!$sched) {
            throw new RuntimeException("Schedule #{$id} not found.");
        }
        $next = $active === null ? ((int)$sched['is_active'] ? 0 : 1) : ($active ? 1 : 0);
        $db = getDB();
        $db->prepare("UPDATE data_import_schedules SET is_active = ?, updated_at = NOW() WHERE id = ?")->execute([$next, $id]);

        if (class_exists('App\Services\AuditService')) {
            \App\Services\AuditService::log(
                'data_import.schedule_toggled',
                "Schedule #{$id} '{$sched['name']}' set is_active={$next}",
                'data_import_schedules',
                $id
            );
        }
        return self::getSchedule($id) ?? [];
    }

    /**
     * Permanently delete a scheduled import configuration.
     */
    public static function deleteSchedule(int $id): void {
        $sched = self::getSchedule($id);
        if (!$sched) {
            throw new RuntimeException("Schedule #{$id} not found.");
        }
        $db = getDB();
        $db->prepare("DELETE FROM data_import_schedules WHERE id = ?")->execute([$id]);

        if (class_exists('App\Services\AuditService')) {
            \App\Services\AuditService::log(
                'data_import.schedule_deleted',
                "Deleted scheduled import #{$id} '{$sched['name']}'",
                'data_import_schedules',
                $id
            );
        }
    }

    /**
     * Download remote feed safely using SsrfProtector and write atomically to $destPath.
     *
     * @param array<string, mixed> $options Optional ['fetcher' => callable(string): ?string, 'require_https' => bool]
     * @return array{bytes: int, effective_url: string}
     */
    public static function fetchRemoteFileSafely(string $rawUrl, string $sourceType, string $format, string $destPath, array $options = []): array {
        $effectiveUrl = ($sourceType === 'google_sheet')
            ? self::normalizeGoogleSheetUrl($rawUrl, $format)
            : trim($rawUrl);

        require_once ROOT_PATH . '/app/Core/SsrfProtector.php';
        $requireHttps = !empty($options['require_https']);
        $hasMockFetcher = isset($options['fetcher']) && is_callable($options['fetcher']);
        try {
            self::assertScheduleUrlAllowed($effectiveUrl, $requireHttps, $hasMockFetcher);
        } catch (InvalidArgumentException $e) {
            throw new RuntimeException('SSRF Blocked: ' . $e->getMessage(), 0, $e);
        }

        if ($hasMockFetcher) {
            $body = ($options['fetcher'])($effectiveUrl);
        } else {
            $body = \App\Core\SsrfProtector::safeFetch($effectiveUrl, [
                'max_bytes'       => StreamStagingService::DEFAULT_MAX_FILE_BYTES,
                'timeout'         => (int)($options['timeout'] ?? 25),
                'connect_timeout' => 5,
                'max_redirects'   => 5,
                'require_https'   => $requireHttps,
            ]);
        }

        if (!is_string($body) || trim($body) === '') {
            throw new RuntimeException("Remote import source returned an empty body or failed HTTP/SSRF validation ({$effectiveUrl}).");
        }
        $len = strlen($body);
        if ($len > StreamStagingService::DEFAULT_MAX_FILE_BYTES) {
            throw new RuntimeException('Remote import file exceeds 25 MB maximum size limit.');
        }

        // Guard against HTML login/error interstitials mistakenly returned by private Google Sheets
        if (in_array(strtolower($format), ['csv', 'json'], true)) {
            $headSample = ltrim(substr($body, 0, 512));
            if (preg_match('/^<!DOCTYPE\s+html\b|^<html\b/i', $headSample)) {
                throw new RuntimeException('Remote URL returned HTML instead of ' . strtoupper($format) . ' data (ensure link sharing or sheet publish URL is public).');
            }
        }

        if (!nhWriteFileAtomic($destPath, $body, 0640)) {
            throw new RuntimeException('Failed to persist fetched import payload to private staging directory.');
        }

        return ['bytes' => $len, 'effective_url' => $effectiveUrl];
    }

    /**
     * Execute a single scheduled import immediately.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function runSchedule(int $id, ?int $actorUserId = null, array $options = []): array {
        $sched = self::getSchedule($id);
        if (!$sched) {
            throw new RuntimeException("Schedule #{$id} not found.");
        }

        $cacheDir = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3)) . '/writable/cache';
        nhEnsureDir($cacheDir, 0750);
        $lockFp = fopen($cacheDir . '/sched_import_' . $id . '.lock', 'c+');
        if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
            if ($lockFp) fclose($lockFp);
            throw new RuntimeException("Scheduled import #{$id} is already running.");
        }

        $db = getDB();
        $stagingDir = DataTransferService::getImportStagingDir();
        $ext = strtolower((string)($sched['file_format'] ?? 'csv'));
        if (!in_array($ext, ['csv', 'xlsx', 'json'], true)) {
            $ext = 'csv';
        }
        $tmpFile = $stagingDir . '/sched_' . $id . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $userId = $actorUserId ?? (int)($sched['created_by'] ?: 1);

        try {
            $fetched = self::fetchRemoteFileSafely(
                (string)$sched['source_url'],
                (string)($sched['source_type'] ?? 'url'),
                $ext,
                $tmpFile,
                $options
            );

            $mapping = !empty($sched['column_mapping']) ? json_decode((string)$sched['column_mapping'], true) : null;
            $result = DataTransferService::executeImport(
                (string)$sched['entity_type'],
                $tmpFile,
                $ext,
                (string)($sched['duplicate_rule'] ?? 'skip'),
                $userId,
                [
                    'column_mapping' => is_array($mapping) ? $mapping : null,
                    'source_url'     => $fetched['effective_url'],
                    'schedule_id'    => $id,
                ]
            );

            $summary = sprintf(
                'Batch #%s (%s): +%d created, ~%d updated, =%d skipped, !%d failed (%d bytes)',
                (string)$result['batch_code'],
                (string)$sched['entity_type'],
                (int)$result['imported_count'],
                (int)$result['updated_count'],
                (int)$result['skipped_count'],
                (int)$result['failed_count'],
                (int)$fetched['bytes']
            );

            $db->prepare("
                UPDATE data_import_schedules
                SET last_run_at = NOW(), last_status = 'completed', last_batch_id = ?, last_summary = ?, updated_at = NOW()
                WHERE id = ?
            ")->execute([(int)$result['batch_id'], mb_substr($summary, 0, 1000, 'UTF-8'), $id]);

            if (class_exists('App\Services\AuditService')) {
                \App\Services\AuditService::log(
                    'data_import.schedule_executed',
                    "Schedule #{$id} '{$sched['name']}' completed: {$summary}",
                    'data_import_schedules',
                    $id
                );
            }

            return array_merge($result, ['schedule_id' => $id, 'summary' => $summary]);
        } catch (Throwable $e) {
            $errMsg = mb_substr($e->getMessage(), 0, 1000, 'UTF-8');
            try {
                $db->prepare("
                    UPDATE data_import_schedules
                    SET last_run_at = NOW(), last_status = 'failed', last_summary = ?, updated_at = NOW()
                    WHERE id = ?
                ")->execute([$errMsg, $id]);
            } catch (Throwable $_) {
                if (class_exists(\App\Core\ErrorHandler::class)) {
                    \App\Core\ErrorHandler::logWarningThrowable($_, 'ScheduledImportService failed-status update failed for schedule #' . $id);
                } else {
                    error_log('ScheduledImportService failed-status update failed: ' . $_->getMessage());
                }
            }
            if (class_exists('App\Services\AuditService')) {
                \App\Services\AuditService::log(
                    'data_import.schedule_failed',
                    "Schedule #{$id} '{$sched['name']}' failed: {$errMsg}",
                    'data_import_schedules',
                    $id
                );
            }
            throw $e;
        } finally {
            if (is_file($tmpFile)) {
                nhSafeUnlink($tmpFile);
            }
            flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }

    /**
     * Evaluate and execute all active due scheduled imports (invoked by cron).
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function runDueSchedules(array $options = []): array {
        $db = getDB();
        $rows = $db->query("
            SELECT * FROM data_import_schedules
            WHERE is_active = 1 AND frequency != 'disabled'
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $now = time();
        $checked = 0;
        $executed = 0;
        $failed = 0;
        $skippedNotDue = 0;
        $results = [];

        foreach ($rows as $row) {
            $checked++;
            $freq = (string)($row['frequency'] ?? 'daily');
            $interval = self::FREQUENCIES[$freq] ?? 86400;
            if ($interval <= 0) {
                $skippedNotDue++;
                continue;
            }
            $lastRun = !empty($row['last_run_at']) ? strtotime((string)$row['last_run_at']) : 0;
            if ($lastRun > 0 && ($now - $lastRun) < $interval && empty($options['force'])) {
                $skippedNotDue++;
                continue;
            }

            $id = (int)$row['id'];
            try {
                $res = self::runSchedule($id, null, $options);
                $executed++;
                $results[] = ['schedule_id' => $id, 'status' => 'completed', 'batch_code' => $res['batch_code'] ?? null];
            } catch (Throwable $e) {
                $failed++;
                $results[] = ['schedule_id' => $id, 'status' => 'failed', 'error' => $e->getMessage()];
            }
        }

        return [
            'checked'         => $checked,
            'executed'        => $executed,
            'failed'          => $failed,
            'skipped_not_due' => $skippedNotDue,
            'results'         => $results,
        ];
    }

    /**
     * Enforce SsrfProtector validation for scheduled feeds.
     * In isolated offline test suites without external DNS, allow saving/mocking
     * syntactically external public domains when real DNS fails (while strictly
     * keeping all IP/loopback/internal/port/protocol SSRF blocks enforced).
     */
    private static function assertScheduleUrlAllowed(string $effectiveUrl, bool $requireHttps, bool $allowOfflineTestHost): void {
        require_once ROOT_PATH . '/app/Core/SsrfProtector.php';
        $ssrfErr = null;
        if (\App\Core\SsrfProtector::isSafeUrl($effectiveUrl, $requireHttps, $ssrfErr)) {
            return;
        }

        $isTestingEnv = (defined('NEXHIRE_TEST_MODE') && NEXHIRE_TEST_MODE)
            || (defined('IN_UNIT_TEST') && IN_UNIT_TEST)
            || (function_exists('env') && strtolower((string)env('APP_ENV', '')) === 'testing')
            || (strtolower((string)(getenv('APP_ENV') ?: '')) === 'testing');

        if ($allowOfflineTestHost && $isTestingEnv && is_string($ssrfErr) && str_starts_with($ssrfErr, 'Could not resolve host domain:')) {
            $host = strtolower(trim((string)(parse_url($effectiveUrl, PHP_URL_HOST) ?? ''), ' []'));
            if ($host !== '' && str_contains($host, '.') && !filter_var($host, FILTER_VALIDATE_IP)
                && preg_match('/^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}$/', $host) === 1
                && !in_array($host, \App\Core\SsrfProtector::BLOCKED_HOSTNAMES, true)
                && !str_ends_with($host, '.internal') && !str_ends_with($host, '.local')
                && !str_ends_with($host, '.localhost') && !str_ends_with($host, '.lan')
                && !str_ends_with($host, '.home.arpa')
            ) {
                return;
            }
        }

        throw new InvalidArgumentException('Unsafe or unreachable import URL rejected by SSRF policy: ' . ($ssrfErr ?? 'Blocked URL.'));
    }
}
