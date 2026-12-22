<?php
/**
 * NexHire Migration: 2026_09_11_006_schema_and_data_integrity_fixes
 * 
 * 1. Adds missing job location columns: `city` (VARCHAR(100)) and `pincode` (VARCHAR(10)) to `jobs`.
 * 2. Prunes obsolete legacy column `location_id` from `job_alerts`.
 * 3. Type-aligns foreign key columns across relational tables.
 * 4. Adds missing foreign key constraints with verified business ON DELETE rules:
 *    - hiring_records.recruiter_id -> users(id) ON DELETE CASCADE
 *    - password_resets.user_id -> users(id) ON DELETE CASCADE
 *    - moderation_logs.admin_user_id -> users(id) ON DELETE SET NULL
 *    - moderation_logs.uploader_user_id -> users(id) ON DELETE SET NULL
 *    - interview_questions.company_id -> companies(id) ON DELETE SET NULL
 *    - community_likes.post_id -> community_posts(id) ON DELETE CASCADE
 *    - community_likes.reply_id -> community_replies(id) ON DELETE CASCADE
 *    - jobs.bulk_import_id -> bulk_import_urls(id) ON DELETE SET NULL
 *    - bulk_import_urls.job_id -> jobs(id) ON DELETE SET NULL
 *    - user_subscriptions.payment_id -> payments(id) ON DELETE SET NULL
 *    - states.country_id -> countries(id) ON DELETE CASCADE
 * 5. Verifies and maintains UNIQUE(job_id, jobseeker_id) on `job_applications`.
 */

$db = getDB();

// -------------------------------------------------------------
// 1. Add missing location columns to `jobs` table
// -------------------------------------------------------------
try {
    $colStmt = $db->query("SHOW COLUMNS FROM `jobs` LIKE 'city'");
    if (!$colStmt->fetch()) {
        $db->exec("ALTER TABLE `jobs` ADD COLUMN `city` VARCHAR(100) DEFAULT NULL AFTER `location_text`");
    }
    $colStmt->closeCursor();

    $colStmt2 = $db->query("SHOW COLUMNS FROM `jobs` LIKE 'pincode'");
    if (!$colStmt2->fetch()) {
        $db->exec("ALTER TABLE `jobs` ADD COLUMN `pincode` VARCHAR(10) DEFAULT NULL AFTER `city`");
    }
    $colStmt2->closeCursor();

    // Add index on pincode and city if not exists
    $idxStmt = $db->query("SHOW INDEX FROM `jobs` WHERE Key_name = 'idx_jobs_city_pincode'");
    if (!$idxStmt->fetch()) {
        $db->exec("ALTER TABLE `jobs` ADD INDEX `idx_jobs_city_pincode` (`city`, `pincode`)");
    }
    $idxStmt->closeCursor();
} catch (\Throwable $e) {
    error_log("Notice in migration 006 (jobs location columns): " . $e->getMessage());
}

// -------------------------------------------------------------
// 2. Prune obsolete `location_id` from `job_alerts`
// -------------------------------------------------------------
try {
    $locColStmt = $db->query("SHOW COLUMNS FROM `job_alerts` LIKE 'location_id'");
    if ($locColStmt->fetch()) {
        // Drop any index on location_id first if present
        $fkIdx = $db->query("SHOW INDEX FROM `job_alerts` WHERE Column_name = 'location_id'")->fetchAll();
        foreach ($fkIdx as $idx) {
            if ($idx['Key_name'] !== 'PRIMARY') {
                try {
                    $db->exec("ALTER TABLE `job_alerts` DROP INDEX `{$idx['Key_name']}`");
                } catch (\Throwable $ex) {
                    error_log('[migration 006] Notice dropping location_id index: ' . $ex->getMessage());
                }
            }
        }
        $db->exec("ALTER TABLE `job_alerts` DROP COLUMN `location_id`");
    }
    $locColStmt->closeCursor();
} catch (\Throwable $e) {
    error_log("Notice in migration 006 (job_alerts prune location_id): " . $e->getMessage());
}

// -------------------------------------------------------------
// 3. Pre-clean orphan records before adding foreign keys
// -------------------------------------------------------------
try {
    // hiring_records recruiter_id
    $db->exec("DELETE FROM `hiring_records` WHERE `recruiter_id` IS NOT NULL AND `recruiter_id` NOT IN (SELECT `id` FROM `users`)");
    // password_resets user_id
    $db->exec("DELETE FROM `password_resets` WHERE `user_id` IS NOT NULL AND `user_id` NOT IN (SELECT `id` FROM `users`)");
    // moderation_logs
    $db->exec("UPDATE `moderation_logs` SET `admin_user_id` = NULL WHERE `admin_user_id` IS NOT NULL AND `admin_user_id` NOT IN (SELECT `id` FROM `users`)");
    $db->exec("UPDATE `moderation_logs` SET `uploader_user_id` = NULL WHERE `uploader_user_id` IS NOT NULL AND `uploader_user_id` NOT IN (SELECT `id` FROM `users`)");
    // interview_questions company_id
    $db->exec("UPDATE `interview_questions` SET `company_id` = NULL WHERE `company_id` IS NOT NULL AND `company_id` NOT IN (SELECT `id` FROM `companies`)");
    // community_likes
    $db->exec("DELETE FROM `community_likes` WHERE `post_id` IS NOT NULL AND `post_id` NOT IN (SELECT `id` FROM `community_posts`)");
    $db->exec("DELETE FROM `community_likes` WHERE `reply_id` IS NOT NULL AND `reply_id` NOT IN (SELECT `id` FROM `community_replies`)");
    // jobs bulk_import_id
    $db->exec("UPDATE `jobs` SET `bulk_import_id` = NULL WHERE `bulk_import_id` IS NOT NULL AND `bulk_import_id` NOT IN (SELECT `id` FROM `bulk_import_urls`)");
    // bulk_import_urls job_id
    $db->exec("UPDATE `bulk_import_urls` SET `job_id` = NULL WHERE `job_id` IS NOT NULL AND `job_id` NOT IN (SELECT `id` FROM `jobs`)");
    // user_subscriptions payment_id
    $db->exec("UPDATE `user_subscriptions` SET `payment_id` = NULL WHERE `payment_id` IS NOT NULL AND `payment_id` NOT IN (SELECT `id` FROM `payments`)");
    // states country_id
    $db->exec("DELETE FROM `states` WHERE `country_id` IS NOT NULL AND `country_id` NOT IN (SELECT `id` FROM `countries`)");
} catch (\Throwable $e) {
    error_log("Notice in migration 006 (orphan cleanup): " . $e->getMessage());
}

// -------------------------------------------------------------
// 4. Align column types and add missing Foreign Keys
// -------------------------------------------------------------
$foreignKeys = [
    [
        'table' => 'hiring_records',
        'constraint' => 'fk_hr_recruiter',
        'column_sql' => 'ALTER TABLE `hiring_records` MODIFY COLUMN `recruiter_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `hiring_records` ADD CONSTRAINT `fk_hr_recruiter` FOREIGN KEY (`recruiter_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'password_resets',
        'constraint' => 'fk_pr_user',
        'column_sql' => 'ALTER TABLE `password_resets` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `password_resets` ADD CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'moderation_logs',
        'constraint' => 'fk_ml_admin',
        'column_sql' => 'ALTER TABLE `moderation_logs` MODIFY COLUMN `admin_user_id` INT(10) UNSIGNED NULL',
        'fk_sql' => 'ALTER TABLE `moderation_logs` ADD CONSTRAINT `fk_ml_admin` FOREIGN KEY (`admin_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL'
    ],
    [
        'table' => 'moderation_logs',
        'constraint' => 'fk_ml_uploader',
        'column_sql' => 'ALTER TABLE `moderation_logs` MODIFY COLUMN `uploader_user_id` INT(10) UNSIGNED NULL',
        'fk_sql' => 'ALTER TABLE `moderation_logs` ADD CONSTRAINT `fk_ml_uploader` FOREIGN KEY (`uploader_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL'
    ],
    [
        'table' => 'interview_questions',
        'constraint' => 'fk_iq_company',
        'column_sql' => 'ALTER TABLE `interview_questions` MODIFY COLUMN `company_id` INT(10) UNSIGNED NULL',
        'fk_sql' => 'ALTER TABLE `interview_questions` ADD CONSTRAINT `fk_iq_company` FOREIGN KEY (`company_id`) REFERENCES `companies`(`id`) ON DELETE SET NULL'
    ],
    [
        'table' => 'community_likes',
        'constraint' => 'fk_cl_post',
        'column_sql' => 'ALTER TABLE `community_likes` MODIFY COLUMN `post_id` INT(11) NULL',
        'fk_sql' => 'ALTER TABLE `community_likes` ADD CONSTRAINT `fk_cl_post` FOREIGN KEY (`post_id`) REFERENCES `community_posts`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'community_likes',
        'constraint' => 'fk_cl_reply',
        'column_sql' => 'ALTER TABLE `community_likes` MODIFY COLUMN `reply_id` INT(11) NULL',
        'fk_sql' => 'ALTER TABLE `community_likes` ADD CONSTRAINT `fk_cl_reply` FOREIGN KEY (`reply_id`) REFERENCES `community_replies`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'jobs',
        'constraint' => 'fk_jobs_bulk_import',
        'column_sql' => 'ALTER TABLE `jobs` MODIFY COLUMN `bulk_import_id` INT(10) UNSIGNED NULL',
        'fk_sql' => 'ALTER TABLE `jobs` ADD CONSTRAINT `fk_jobs_bulk_import` FOREIGN KEY (`bulk_import_id`) REFERENCES `bulk_import_urls`(`id`) ON DELETE SET NULL'
    ],
    [
        'table' => 'bulk_import_urls',
        'constraint' => 'fk_biu_job',
        'column_sql' => 'ALTER TABLE `bulk_import_urls` MODIFY COLUMN `job_id` INT(10) UNSIGNED NULL',
        'fk_sql' => 'ALTER TABLE `bulk_import_urls` ADD CONSTRAINT `fk_biu_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE SET NULL'
    ],
    [
        'table' => 'user_subscriptions',
        'constraint' => 'fk_us_payment',
        'column_sql' => 'ALTER TABLE `user_subscriptions` MODIFY COLUMN `payment_id` INT(10) UNSIGNED NULL',
        'fk_sql' => 'ALTER TABLE `user_subscriptions` ADD CONSTRAINT `fk_us_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments`(`id`) ON DELETE SET NULL'
    ],
    [
        'table' => 'states',
        'constraint' => 'fk_states_country',
        'column_sql' => 'ALTER TABLE `states` MODIFY COLUMN `country_id` SMALLINT(5) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `states` ADD CONSTRAINT `fk_states_country` FOREIGN KEY (`country_id`) REFERENCES `countries`(`id`) ON DELETE CASCADE'
    ],
];

$chkFk = $db->prepare("
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_NAME = :cname
      AND TABLE_NAME = :tname
      AND TABLE_SCHEMA = DATABASE()
");

foreach ($foreignKeys as $fk) {
    if (!empty($fk['column_sql'])) {
        try {
            $db->exec($fk['column_sql']);
        } catch (\Throwable $e) {
            error_log("Notice: Column modification for {$fk['table']} in migration 006: " . $e->getMessage());
        }
    }

    $chkFk->execute(['cname' => $fk['constraint'], 'tname' => $fk['table']]);
    $exists = (int)$chkFk->fetchColumn();
    $chkFk->closeCursor();

    if (!$exists) {
        try {
            $db->exec($fk['fk_sql']);
        } catch (\Throwable $e) {
            error_log("Notice: Failed adding foreign key {$fk['constraint']} on {$fk['table']}: " . $e->getMessage());
        }
    }
}

// -------------------------------------------------------------
// 5. Ensure UNIQUE(job_id, jobseeker_id) on job_applications
// -------------------------------------------------------------
try {
    $ukStmt = $db->query("SHOW INDEX FROM `job_applications` WHERE Key_name = 'uk_job_seeker'");
    if (!$ukStmt->fetch()) {
        $db->exec("ALTER TABLE `job_applications` ADD UNIQUE KEY `uk_job_seeker` (`job_id`, `jobseeker_id`)");
    }
    $ukStmt->closeCursor();
} catch (\Throwable $e) {
    error_log("Notice in migration 006 (job_applications uk_job_seeker): " . $e->getMessage());
}

return [
    'up' => [],
    'down' => [
        "ALTER TABLE `jobs` DROP COLUMN IF EXISTS `pincode`",
        "ALTER TABLE `jobs` DROP COLUMN IF EXISTS `city`",
        "ALTER TABLE `hiring_records` DROP FOREIGN KEY IF EXISTS `fk_hr_recruiter`",
        "ALTER TABLE `password_resets` DROP FOREIGN KEY IF EXISTS `fk_pr_user`",
        "ALTER TABLE `moderation_logs` DROP FOREIGN KEY IF EXISTS `fk_ml_admin`",
        "ALTER TABLE `moderation_logs` DROP FOREIGN KEY IF EXISTS `fk_ml_uploader`",
        "ALTER TABLE `interview_questions` DROP FOREIGN KEY IF EXISTS `fk_iq_company`",
        "ALTER TABLE `community_likes` DROP FOREIGN KEY IF EXISTS `fk_cl_post`",
        "ALTER TABLE `community_likes` DROP FOREIGN KEY IF EXISTS `fk_cl_reply`",
        "ALTER TABLE `jobs` DROP FOREIGN KEY IF EXISTS `fk_jobs_bulk_import`",
        "ALTER TABLE `bulk_import_urls` DROP FOREIGN KEY IF EXISTS `fk_biu_job`",
        "ALTER TABLE `user_subscriptions` DROP FOREIGN KEY IF EXISTS `fk_us_payment`",
        "ALTER TABLE `states` DROP FOREIGN KEY IF EXISTS `fk_states_country`"
    ]
];
