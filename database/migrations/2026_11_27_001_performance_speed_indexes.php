<?php
/**
 * Migration: 2026_11_27_001_performance_speed_indexes
 * 
 * Adds high-frequency compound indexes to optimize query execution and search engine crawling:
 * 1. `companies`: (is_active, status) for directory filtering and sitemap generation.
 * 2. `blogs`: (status, updated_at) for published blog feeds, sorting, and sitemap crawls.
 * 3. `jobs`: (status, updated_at) for search engine sitemap and changefreq updates.
 * 4. `jobs`: (status, job_type, created_at) for instant internship and work-type listing without filesorts.
 */

return [
    'up' => function(PDO $db) {
        $hasIndex = function(PDO $db, string $table, string $indexName): bool {
            try {
                $stmt = $db->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = ?");
                $stmt->execute([$indexName]);
                return (bool) $stmt->fetch();
            } catch (\Throwable $e) {
                return false;
            }
        };

        // 1. Optimize companies (active directory & sitemap queries)
        if (!$hasIndex($db, 'companies', 'idx_companies_active_status')) {
            try {
                $db->exec("ALTER TABLE `companies` ADD INDEX `idx_companies_active_status` (`is_active`, `status`)");
            } catch (\Throwable $e) {
                error_log("Index add note (companies): " . $e->getMessage());
            }
        }

        // 2. Optimize blogs (published articles & sitemap crawls)
        if (!$hasIndex($db, 'blogs', 'idx_blogs_status_updated')) {
            try {
                $db->exec("ALTER TABLE `blogs` ADD INDEX `idx_blogs_status_updated` (`status`, `updated_at`)");
            } catch (\Throwable $e) {
                error_log("Index add note (blogs): " . $e->getMessage());
            }
        }

        // 3. Optimize jobs (sitemap generation & change tracking)
        if (!$hasIndex($db, 'jobs', 'idx_jobs_status_updated')) {
            try {
                $db->exec("ALTER TABLE `jobs` ADD INDEX `idx_jobs_status_updated` (`status`, `updated_at`)");
            } catch (\Throwable $e) {
                error_log("Index add note (jobs): " . $e->getMessage());
            }
        }

        // 4. Optimize jobs (internships & job-type filtering with chronological ordering)
        if (!$hasIndex($db, 'jobs', 'idx_jobs_status_type_created')) {
            try {
                $db->exec("ALTER TABLE `jobs` ADD INDEX `idx_jobs_status_type_created` (`status`, `job_type`, `created_at`)");
            } catch (\Throwable $e) {
                error_log("Index add note (jobs): " . $e->getMessage());
            }
        }
    },

    'down' => function(PDO $db) {
        $dropIndex = function(PDO $db, string $table, string $indexName) {
            try {
                $db->exec("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
            } catch (\Throwable $e) {
                error_log("[migration 2026_11_27_001] Drop index {$table}.{$indexName}: " . $e->getMessage());
            }
        };

        $dropIndex($db, 'companies', 'idx_companies_active_status');
        $dropIndex($db, 'blogs', 'idx_blogs_status_updated');
        $dropIndex($db, 'jobs', 'idx_jobs_status_updated');
        $dropIndex($db, 'jobs', 'idx_jobs_status_type_created');
    }
];
