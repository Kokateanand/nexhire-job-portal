<?php
/**
 * NexHire - Migration: 2026_12_23_001_stage11_query_indexes
 * Adds covering composite index `idx_jobs_comp_status_del` (`company_id`, `status`, `deleted_at`)
 * on `jobs` so public company directory open-job counts and company detail pages execute
 * covering index scans (`Using index`) without full-table or row-level table reads.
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

        if (!$indexExists('jobs', 'idx_jobs_comp_status_del')) {
            $db->exec("ALTER TABLE `jobs` ADD INDEX `idx_jobs_comp_status_del` (`company_id`, `status`, `deleted_at`)");
        }
    },

    'down' => static function (PDO $db): void {
        $st = $db->prepare("
            SELECT 1
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'jobs'
              AND INDEX_NAME = 'idx_jobs_comp_status_del'
            LIMIT 1
        ");
        $st->execute();
        if ($st->fetchColumn()) {
            $db->exec("ALTER TABLE `jobs` DROP INDEX `idx_jobs_comp_status_del`");
        }
    },
];
