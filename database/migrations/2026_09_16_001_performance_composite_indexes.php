<?php
/**
 * Migration: 2026_09_16_001_performance_composite_indexes
 * 
 * Adds high-frequency compound indexes to optimize query execution plans:
 * 1. `job_applications`: (job_id, status, applied_at) for recruiter candidate pipeline filtering.
 * 2. `jobs`: (status, is_featured, created_at) for homepage and featured search queries.
 * 3. `messages`: (conversation_id, created_at) for chronological chat rendering without filesorts.
 * 4. `blocked_companies`: (user_id, company_id) for instant candidate blocking checks.
 */

return [
    'up' => function(PDO $db) {
        // Helper to check if index exists on table
        $hasIndex = function(PDO $db, string $table, string $indexName): bool {
            try {
                $stmt = $db->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = ?");
                $stmt->execute([$indexName]);
                return (bool) $stmt->fetch();
            } catch (\Throwable $e) {
                return false;
            }
        };

        // 1. Optimize job_applications (recruiter applicant pipeline filter + sort)
        if (!$hasIndex($db, 'job_applications', 'idx_job_applications_job_status_applied')) {
            try {
                $db->exec("ALTER TABLE `job_applications` ADD INDEX `idx_job_applications_job_status_applied` (`job_id`, `status`, `applied_at`)");
            } catch (\Throwable $e) {
                error_log("Index add note (job_applications): " . $e->getMessage());
            }
        }

        // 2. Optimize jobs (featured & published job search listings)
        if (!$hasIndex($db, 'jobs', 'idx_jobs_status_featured_created')) {
            try {
                $db->exec("ALTER TABLE `jobs` ADD INDEX `idx_jobs_status_featured_created` (`status`, `is_featured`, `created_at`)");
            } catch (\Throwable $e) {
                error_log("Index add note (jobs): " . $e->getMessage());
            }
        }

        // 3. Optimize messages (chronological conversation view)
        if (!$hasIndex($db, 'messages', 'idx_conv_created')) {
            try {
                $db->exec("ALTER TABLE `messages` ADD INDEX `idx_conv_created` (`conversation_id`, `created_at`)");
            } catch (\Throwable $e) {
                error_log("Index add note (messages): " . $e->getMessage());
            }
        }

        // 4. Optimize blocked_companies (instant lookup for messaging annotations)
        if (!$hasIndex($db, 'blocked_companies', 'idx_blocked_user_company')) {
            try {
                $db->exec("ALTER TABLE `blocked_companies` ADD INDEX `idx_blocked_user_company` (`user_id`, `company_id`)");
            } catch (\Throwable $e) {
                error_log("Index add note (blocked_companies): " . $e->getMessage());
            }
        }
    },

    'down' => function(PDO $db) {
        $dropIndex = function(PDO $db, string $table, string $indexName) {
            try {
                $db->exec("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
            } catch (\Throwable $e) {
                error_log("[migration 2026_09_16_001] Drop index {$table}.{$indexName}: " . $e->getMessage());
            }
        };

        $dropIndex($db, 'job_applications', 'idx_job_applications_job_status_applied');
        $dropIndex($db, 'jobs', 'idx_jobs_status_featured_created');
        $dropIndex($db, 'messages', 'idx_conv_created');
        $dropIndex($db, 'blocked_companies', 'idx_blocked_user_company');
    }
];
