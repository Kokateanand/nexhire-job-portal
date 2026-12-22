<?php
/**
 * Migration: 2026_09_12_008_performance_remaining_indexes
 * 
 * Adds remaining performance indexes identified by codebase audit:
 * 
 * 1. messages (conversation_id, sender_id, is_read) — notification sync unread count
 * 2. conversations (seeker_id) + (recruiter_id) — notification sync messages join
 * 3. profile_views (profile_user_id, viewed_at) — seeker real-time profile views
 * 4. interview_schedules (application_id, id) — Application model MAX(id) subquery
 * 5. interview_panelists (invite_token) — InterviewController constructor lookup
 * 6. hiring_records (company_id, hired_date) — admin hiring reports filter
 * 7. hiring_records (hired_date) — monthly trend aggregation
 * 8. job_alerts (is_active, category_id) — immediate job alert matching
 * 9. email_queue: add template_key column + index for fast type filtering
 */

return [
    'up' => function(PDO $db) {
        // Helper to check if index exists
        $indexExists = function(string $table, string $indexName) use ($db): bool {
            try {
                $stmt = $db->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = ?");
                $stmt->execute([$indexName]);
                return (bool) $stmt->fetch();
            } catch (\Throwable $e) {
                return false;
            }
        };

        // Helper to check if column exists
        $columnExists = function(string $table, string $column) use ($db): bool {
            try {
                $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
                $stmt->execute([$table, $column]);
                return (int)$stmt->fetchColumn() > 0;
            } catch (\Throwable $e) {
                return false;
            }
        };

        // Helper to check if table exists
        $tableExists = function(string $table) use ($db): bool {
            try {
                $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
                $stmt->execute([$table]);
                return (int)$stmt->fetchColumn() > 0;
            } catch (\Throwable $e) {
                return false;
            }
        };

        // 1. messages — composite index for notification sync unread count
        if ($tableExists('messages') && !$indexExists('messages', 'idx_msg_conv_sender_read')) {
            $db->exec("ALTER TABLE `messages` ADD INDEX `idx_msg_conv_sender_read` (`conversation_id`, `sender_id`, `is_read`)");
        }

        // 2. conversations — seeker_id and recruiter_id indexes for OR-based join
        if ($tableExists('conversations')) {
            if (!$indexExists('conversations', 'idx_conv_seeker')) {
                $db->exec("ALTER TABLE `conversations` ADD INDEX `idx_conv_seeker` (`seeker_id`)");
            }
            if (!$indexExists('conversations', 'idx_conv_recruiter')) {
                $db->exec("ALTER TABLE `conversations` ADD INDEX `idx_conv_recruiter` (`recruiter_id`)");
            }
        }

        // 3. profile_views — composite for seeker real-time views polling
        if ($tableExists('profile_views') && !$indexExists('profile_views', 'idx_pv_profile_viewed')) {
            $db->exec("ALTER TABLE `profile_views` ADD INDEX `idx_pv_profile_viewed` (`profile_user_id`, `viewed_at`)");
        }

        // 4. interview_schedules — composite for MAX(id) GROUP BY application_id subquery
        if ($tableExists('interview_schedules') && !$indexExists('interview_schedules', 'idx_is_app_id')) {
            $db->exec("ALTER TABLE `interview_schedules` ADD INDEX `idx_is_app_id` (`application_id`, `id`)");
        }

        // 5. interview_panelists — invite_token for InterviewController constructor lookup
        if ($tableExists('interview_panelists') && !$indexExists('interview_panelists', 'idx_ip_invite_token')) {
            $db->exec("ALTER TABLE `interview_panelists` ADD INDEX `idx_ip_invite_token` (`invite_token`)");
        }

        // 6. hiring_records — company_id + hired_date for admin filtered reports
        if ($tableExists('hiring_records')) {
            if (!$indexExists('hiring_records', 'idx_hr_company_hired')) {
                $db->exec("ALTER TABLE `hiring_records` ADD INDEX `idx_hr_company_hired` (`company_id`, `hired_date`)");
            }
            // 7. hired_date only for monthly trend aggregation
            if (!$indexExists('hiring_records', 'idx_hr_hired_date')) {
                $db->exec("ALTER TABLE `hiring_records` ADD INDEX `idx_hr_hired_date` (`hired_date`)");
            }
        }

        // 8. job_alerts — is_active + category_id for immediate alert matching
        if ($tableExists('job_alerts') && !$indexExists('job_alerts', 'idx_ja_active_cat')) {
            $db->exec("ALTER TABLE `job_alerts` ADD INDEX `idx_ja_active_cat` (`is_active`, `category_id`)");
        }

        // 9. email_queue — add template_key column for fast type-based filtering
        if ($tableExists('email_queue')) {
            if (!$columnExists('email_queue', 'template_key')) {
                $db->exec("ALTER TABLE `email_queue` ADD COLUMN `template_key` VARCHAR(50) DEFAULT NULL AFTER `subject`");
            }
            if (!$indexExists('email_queue', 'idx_eq_template_key')) {
                $db->exec("ALTER TABLE `email_queue` ADD INDEX `idx_eq_template_key` (`template_key`)");
            }
        }

        return true;
    },

    'down' => function(PDO $db) {
        $dropIndexIfExists = function(string $table, string $indexName) use ($db) {
            try {
                $stmt = $db->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = ?");
                $stmt->execute([$indexName]);
                if ($stmt->fetch()) {
                    $db->exec("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
                }
            } catch (\Throwable $e) {
                error_log("[migration 008] Index drop skipped on {$table}.{$indexName}: " . $e->getMessage());
            }
        };

        $dropIndexIfExists('messages', 'idx_msg_conv_sender_read');
        $dropIndexIfExists('conversations', 'idx_conv_seeker');
        $dropIndexIfExists('conversations', 'idx_conv_recruiter');
        $dropIndexIfExists('profile_views', 'idx_pv_profile_viewed');
        $dropIndexIfExists('interview_schedules', 'idx_is_app_id');
        $dropIndexIfExists('interview_panelists', 'idx_ip_invite_token');
        $dropIndexIfExists('hiring_records', 'idx_hr_company_hired');
        $dropIndexIfExists('hiring_records', 'idx_hr_hired_date');
        $dropIndexIfExists('job_alerts', 'idx_ja_active_cat');
        $dropIndexIfExists('email_queue', 'idx_eq_template_key');

        // Drop template_key column
        try {
            $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_queue' AND COLUMN_NAME = 'template_key'");
            $stmt->execute();
            if ((int)$stmt->fetchColumn() > 0) {
                $db->exec("ALTER TABLE `email_queue` DROP COLUMN `template_key`");
            }
        } catch (\Throwable $e) {
            error_log('[migration 008] template_key drop note: ' . $e->getMessage());
        }

        return true;
    }
];
