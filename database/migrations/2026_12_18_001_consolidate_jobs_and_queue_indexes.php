<?php
/**
 * NexHire - Migration: 2026_12_18_001_consolidate_jobs_and_queue_indexes
 * Drops 12 redundant/prefix single-column and subset composite indexes on `jobs`
 * that duplicate existing active composite indexes, reducing write overhead and
 * allowing MySQL optimizer to pick clean composite plans (`idx_jobs_active_*`).
 * Also adds `idx_eq_status_pri_created` on `email_queue` matching worker polling.
 */

return [
    'up' => static function (PDO $db): void {
        $indexExists = static function (string $table, string $indexName) use ($db): bool {
            $st = $db->prepare("
                SELECT 1
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = ?
                  AND INDEX_NAME = ?
                LIMIT 1
            ");
            $st->execute([$table, $indexName]);
            $exists = (bool)$st->fetchColumn();
            $st->closeCursor();
            return $exists;
        };

        $redundantJobIndexes = [
            'idx_status',
            'idx_work_type',
            'idx_job_type',
            'idx_featured',
            'idx_jobs_recruiter',
            'idx_jobs_recruiter_status',
            'idx_jobs_status_deleted',
            'idx_jobs_status_featured_created',
            'idx_jobs_status_cat_created',
            'idx_jobs_status_cat_feat_created',
            'idx_jobs_status_state_feat_created',
            'idx_jobs_status_type_created',
        ];

        foreach ($redundantJobIndexes as $idxName) {
            if ($indexExists('jobs', $idxName)) {
                try {
                    $db->exec("ALTER TABLE `jobs` DROP INDEX `{$idxName}`");
                } catch (\Throwable $e) {
                    error_log("[Migration 2026_12_18_001] Skip dropping jobs.{$idxName}: " . $e->getMessage());
                }
            }
        }

        if (!$indexExists('email_queue', 'idx_eq_status_pri_created')) {
            $db->exec("ALTER TABLE `email_queue` ADD INDEX `idx_eq_status_pri_created` (`status`, `priority`, `created_at`, `id`)");
        }
    },

    'down' => static function (PDO $db): void {
        $indexExists = static function (string $table, string $indexName) use ($db): bool {
            $st = $db->prepare("
                SELECT 1
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = ?
                  AND INDEX_NAME = ?
                LIMIT 1
            ");
            $st->execute([$table, $indexName]);
            $exists = (bool)$st->fetchColumn();
            $st->closeCursor();
            return $exists;
        };

        $restore = [
            'idx_status'                         => '(`status`)',
            'idx_work_type'                      => '(`work_type`)',
            'idx_job_type'                       => '(`job_type`)',
            'idx_featured'                       => '(`is_featured`)',
            'idx_jobs_recruiter'                 => '(`recruiter_id`)',
            'idx_jobs_recruiter_status'          => '(`recruiter_id`, `status`)',
            'idx_jobs_status_deleted'            => '(`status`, `deleted_at`)',
            'idx_jobs_status_featured_created'   => '(`status`, `is_featured`, `created_at`)',
            'idx_jobs_status_cat_created'        => '(`status`, `category_id`, `created_at`)',
            'idx_jobs_status_cat_feat_created'   => '(`status`, `category_id`, `is_featured`, `created_at`)',
            'idx_jobs_status_state_feat_created' => '(`status`, `state_id`, `is_featured`, `created_at`)',
            'idx_jobs_status_type_created'       => '(`status`, `job_type`, `created_at`)',
        ];
        foreach ($restore as $name => $cols) {
            if (!$indexExists('jobs', $name)) {
                $db->exec("ALTER TABLE `jobs` ADD INDEX `{$name}` {$cols}");
            }
        }
        if ($indexExists('email_queue', 'idx_eq_status_pri_created')) {
            $db->exec("ALTER TABLE `email_queue` DROP INDEX `idx_eq_status_pri_created`");
        }
    },
];
