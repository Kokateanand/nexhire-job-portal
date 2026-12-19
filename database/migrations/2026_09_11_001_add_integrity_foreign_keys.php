<?php
/**
 * Migration: Add Relational Foreign Key Constraints for Database Integrity
 * 
 * Safe, idempotent foreign key addition:
 * 1. Checks information_schema.TABLE_CONSTRAINTS before adding.
 * 2. Aligns column types to INT(10) UNSIGNED.
 * 3. Applies cascading foreign keys across conversations, messages, job_alerts,
 *    chatbot_feedback, assessment_attempts, and assessment_questions.
 */

$db = getDB();

$fks = [
    // [table, constraint_name, alter_column_sql, add_fk_sql]
    [
        'table' => 'conversations',
        'constraint' => 'fk_conv_seeker',
        'column_sql' => 'ALTER TABLE `conversations` MODIFY COLUMN `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT, MODIFY COLUMN `seeker_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `conversations` ADD CONSTRAINT `fk_conv_seeker` FOREIGN KEY (`seeker_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'conversations',
        'constraint' => 'fk_conv_recruiter',
        'column_sql' => 'ALTER TABLE `conversations` MODIFY COLUMN `recruiter_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `conversations` ADD CONSTRAINT `fk_conv_recruiter` FOREIGN KEY (`recruiter_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'conversations',
        'constraint' => 'fk_conv_job',
        'column_sql' => 'ALTER TABLE `conversations` MODIFY COLUMN `job_id` INT(10) UNSIGNED DEFAULT NULL',
        'fk_sql' => 'ALTER TABLE `conversations` ADD CONSTRAINT `fk_conv_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE SET NULL'
    ],
    [
        'table' => 'messages',
        'constraint' => 'fk_msg_conv',
        'column_sql' => 'ALTER TABLE `messages` MODIFY COLUMN `conversation_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `messages` ADD CONSTRAINT `fk_msg_conv` FOREIGN KEY (`conversation_id`) REFERENCES `conversations`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'messages',
        'constraint' => 'fk_msg_sender',
        'column_sql' => 'ALTER TABLE `messages` MODIFY COLUMN `sender_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `messages` ADD CONSTRAINT `fk_msg_sender` FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'job_alerts',
        'constraint' => 'fk_ja_user',
        'column_sql' => 'ALTER TABLE `job_alerts` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `job_alerts` ADD CONSTRAINT `fk_ja_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'job_alerts',
        'constraint' => 'fk_ja_cat',
        'column_sql' => 'ALTER TABLE `job_alerts` MODIFY COLUMN `category_id` INT(10) UNSIGNED DEFAULT NULL',
        'fk_sql' => 'ALTER TABLE `job_alerts` ADD CONSTRAINT `fk_ja_cat` FOREIGN KEY (`category_id`) REFERENCES `job_categories`(`id`) ON DELETE SET NULL'
    ],
    [
        'table' => 'chatbot_feedback',
        'constraint' => 'fk_cf_user',
        'column_sql' => 'ALTER TABLE `chatbot_feedback` MODIFY COLUMN `user_id` INT(10) UNSIGNED DEFAULT NULL',
        'fk_sql' => 'ALTER TABLE `chatbot_feedback` ADD CONSTRAINT `fk_cf_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL'
    ],
    [
        'table' => 'assessment_attempts',
        'constraint' => 'fk_aa_user',
        'column_sql' => 'ALTER TABLE `assessment_attempts` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `assessment_attempts` ADD CONSTRAINT `fk_aa_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'assessment_attempts',
        'constraint' => 'fk_aa_assessment',
        'column_sql' => null,
        'fk_sql' => 'ALTER TABLE `assessment_attempts` ADD CONSTRAINT `fk_aa_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `skill_assessments`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'assessment_questions',
        'constraint' => 'fk_aq_assessment',
        'column_sql' => null,
        'fk_sql' => 'ALTER TABLE `assessment_questions` ADD CONSTRAINT `fk_aq_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `skill_assessments`(`id`) ON DELETE CASCADE'
    ]
];

foreach ($fks as $item) {
    if (!empty($item['column_sql'])) {
        try {
            $db->exec($item['column_sql']);
        } catch (\Throwable $e) {
            error_log("Notice: Column adjustment in migration 001: " . $e->getMessage());
        }
    }

    $exists = $db->query("
        SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
        WHERE CONSTRAINT_NAME = '{$item['constraint']}' 
          AND TABLE_NAME = '{$item['table']}' 
          AND TABLE_SCHEMA = DATABASE()
    ")->fetchColumn();

    if (!$exists) {
        try {
            $db->exec($item['fk_sql']);
        } catch (\Throwable $e) {
            error_log("Failed adding FK {$item['constraint']}: " . $e->getMessage());
        }
    }
}

return [
    'up' => [],
    'down' => [
        "ALTER TABLE `conversations` DROP FOREIGN KEY IF EXISTS `fk_conv_seeker`",
        "ALTER TABLE `conversations` DROP FOREIGN KEY IF EXISTS `fk_conv_recruiter`",
        "ALTER TABLE `conversations` DROP FOREIGN KEY IF EXISTS `fk_conv_job`",
        "ALTER TABLE `messages` DROP FOREIGN KEY IF EXISTS `fk_msg_conv`",
        "ALTER TABLE `messages` DROP FOREIGN KEY IF EXISTS `fk_msg_sender`",
        "ALTER TABLE `job_alerts` DROP FOREIGN KEY IF EXISTS `fk_ja_user`",
        "ALTER TABLE `job_alerts` DROP FOREIGN KEY IF EXISTS `fk_ja_cat`",
        "ALTER TABLE `chatbot_feedback` DROP FOREIGN KEY IF EXISTS `fk_cf_user`",
        "ALTER TABLE `assessment_attempts` DROP FOREIGN KEY IF EXISTS `fk_aa_user`",
        "ALTER TABLE `assessment_attempts` DROP FOREIGN KEY IF EXISTS `fk_aa_assessment`",
        "ALTER TABLE `assessment_questions` DROP FOREIGN KEY IF EXISTS `fk_aq_assessment`"
    ]
];
