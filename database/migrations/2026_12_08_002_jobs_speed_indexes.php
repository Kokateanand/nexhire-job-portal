<?php
/**
 * NexHire - Migration: 2026_12_08_002_jobs_speed_indexes
 * Adds composite indexes aligned with active job search filters/sorting,
 * active category sidebar lookups, and covering company review aggregates.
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

        $definitions = [
            ['jobs', 'idx_jobs_active_feed', '(`status`, `deleted_at`, `is_featured`, `created_at`, `id`)'],
            ['jobs', 'idx_jobs_active_cat_feat', '(`status`, `deleted_at`, `category_id`, `is_featured`, `created_at`, `id`)'],
            ['jobs', 'idx_jobs_active_work_feat', '(`status`, `deleted_at`, `work_type`, `is_featured`, `created_at`, `id`)'],
            ['jobs', 'idx_jobs_active_type_feat', '(`status`, `deleted_at`, `job_type`, `is_featured`, `created_at`, `id`)'],
            ['jobs', 'idx_jobs_active_state_feat', '(`status`, `deleted_at`, `state_id`, `district_id`, `is_featured`, `created_at`, `id`)'],
            ['jobs', 'idx_jobs_active_salary_max', '(`status`, `deleted_at`, `salary_max`, `id`)'],
            ['jobs', 'idx_jobs_active_salary_min', '(`status`, `deleted_at`, `salary_min`, `id`)'],
            ['job_categories', 'idx_job_categories_active_sort', '(`is_active`, `sort_order`, `id`)'],
            ['company_reviews', 'idx_company_reviews_cover', '(`company_id`, `status`, `overall_rating`)'],
        ];

        foreach ($definitions as [$table, $name, $cols]) {
            if (!$indexExists($table, $name)) {
                $db->exec("ALTER TABLE `{$table}` ADD INDEX `{$name}` {$cols}");
            }
        }
    },

    'down' => static function (PDO $db): void {
        $drops = [
            ['jobs', 'idx_jobs_active_feed'],
            ['jobs', 'idx_jobs_active_cat_feat'],
            ['jobs', 'idx_jobs_active_work_feat'],
            ['jobs', 'idx_jobs_active_type_feat'],
            ['jobs', 'idx_jobs_active_state_feat'],
            ['jobs', 'idx_jobs_active_salary_max'],
            ['jobs', 'idx_jobs_active_salary_min'],
            ['job_categories', 'idx_job_categories_active_sort'],
            ['company_reviews', 'idx_company_reviews_cover'],
        ];
        foreach ($drops as [$table, $name]) {
            try {
                $st = $db->prepare("
                    SELECT 1
                    FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = ?
                      AND INDEX_NAME = ?
                    LIMIT 1
                ");
                $st->execute([$table, $name]);
                $exists = (bool)$st->fetchColumn();
                $st->closeCursor();
                if ($exists) {
                    $db->exec("ALTER TABLE `{$table}` DROP INDEX `{$name}`");
                }
            } catch (\Throwable $e) {
                error_log("[migration 2026_12_08_002] Rollback drop {$table}.{$name}: " . $e->getMessage());
            }
        }
    },
];
