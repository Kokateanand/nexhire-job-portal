<?php
/**
 * Migration: 2026_09_12_007_performance_and_scalability_indexes
 * 
 * Adds performance composite indexes across critical bottlenecks:
 * 1. payments (status, amount, refunded_amount) — index-only sum aggregations
 * 2. payments (created_at) — fast sorted transaction history without filesort
 * 3. user_subscriptions (status, ends_at) — instant global active subscriptions count
 * 4. user_subscriptions (starts_at) — fast starts_at sorting without filesort
 * 5. jobs (status, deadline) — instant cron expiration checks
 * 6. email_queue (status, priority, id) — priority queue processing without filesort
 * 7. email_campaigns (status, scheduled_at) — scheduled campaign scans without table scan
 * 8. jobseeker_profiles (is_visible_to_recruiters, profile_completion) — talent search optimization
 * 9. jobseeker_skills (profile_id, skill_name) — candidate search & skill matching
 */

return [
    'up' => function(PDO $db) {
        // Helper to check if index exists
        $indexExists = function(string $table, string $indexName) use ($db): bool {
            $stmt = $db->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = ?");
            $stmt->execute([$indexName]);
            return (bool) $stmt->fetch();
        };

        // 1. payments indexes
        if (!$indexExists('payments', 'idx_payments_status_amount')) {
            $db->exec("ALTER TABLE `payments` ADD INDEX `idx_payments_status_amount` (`status`, `amount`, `refunded_amount`)");
        }
        if (!$indexExists('payments', 'idx_payments_created_at')) {
            $db->exec("ALTER TABLE `payments` ADD INDEX `idx_payments_created_at` (`created_at`)");
        }

        // 2. user_subscriptions indexes
        if (!$indexExists('user_subscriptions', 'idx_subs_status_ends')) {
            $db->exec("ALTER TABLE `user_subscriptions` ADD INDEX `idx_subs_status_ends` (`status`, `ends_at`)");
        }
        if (!$indexExists('user_subscriptions', 'idx_subs_starts_at')) {
            $db->exec("ALTER TABLE `user_subscriptions` ADD INDEX `idx_subs_starts_at` (`starts_at`)");
        }

        // 3. jobs (status, deadline) index
        if (!$indexExists('jobs', 'idx_jobs_status_deadline')) {
            $db->exec("ALTER TABLE `jobs` ADD INDEX `idx_jobs_status_deadline` (`status`, `deadline`)");
        }

        // 4. email_queue (status, priority, id) index
        if (!$indexExists('email_queue', 'idx_eq_status_pri_id')) {
            $db->exec("ALTER TABLE `email_queue` ADD INDEX `idx_eq_status_pri_id` (`status`, `priority`, `id`)");
        }

        // 5. email_campaigns (status, scheduled_at) index
        if (!$indexExists('email_campaigns', 'idx_ec_status_sched')) {
            $db->exec("ALTER TABLE `email_campaigns` ADD INDEX `idx_ec_status_sched` (`status`, `scheduled_at`)");
        }

        // 6. jobseeker_profiles (is_visible_to_recruiters, profile_completion) index
        if (!$indexExists('jobseeker_profiles', 'idx_jsp_vis_completion')) {
            $db->exec("ALTER TABLE `jobseeker_profiles` ADD INDEX `idx_jsp_vis_completion` (`is_visible_to_recruiters`, `profile_completion`)");
        }

        // 7. jobseeker_skills (profile_id, skill_name) index
        if (!$indexExists('jobseeker_skills', 'idx_js_profile_skill_name')) {
            $db->exec("ALTER TABLE `jobseeker_skills` ADD INDEX `idx_js_profile_skill_name` (`profile_id`, `skill_name`)");
        }

        return true;
    },

    'down' => function(PDO $db) {
        $dropIndexIfExists = function(string $table, string $indexName) use ($db) {
            $stmt = $db->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = ?");
            $stmt->execute([$indexName]);
            if ($stmt->fetch()) {
                $db->exec("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
            }
        };

        $dropIndexIfExists('payments', 'idx_payments_status_amount');
        $dropIndexIfExists('payments', 'idx_payments_created_at');
        $dropIndexIfExists('user_subscriptions', 'idx_subs_status_ends');
        $dropIndexIfExists('user_subscriptions', 'idx_subs_starts_at');
        $dropIndexIfExists('jobs', 'idx_jobs_status_deadline');
        $dropIndexIfExists('email_queue', 'idx_eq_status_pri_id');
        $dropIndexIfExists('email_campaigns', 'idx_ec_status_sched');
        $dropIndexIfExists('jobseeker_profiles', 'idx_jsp_vis_completion');
        $dropIndexIfExists('jobseeker_skills', 'idx_js_profile_skill_name');

        return true;
    }
];
