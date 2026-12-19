<?php
/**
 * Migration: Create interview_question_upvotes table
 */
require_once dirname(__DIR__, 2) . '/app/Config/database.php';

try {
    $db = getDB();
    $db->exec("
        CREATE TABLE IF NOT EXISTS `interview_question_upvotes` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `question_id` INT(11) NOT NULL,
            `user_id` INT(10) UNSIGNED NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uk_question_user` (`question_id`, `user_id`),
            KEY `idx_user` (`user_id`),
            CONSTRAINT `fk_iqu_question` FOREIGN KEY (`question_id`) REFERENCES `interview_questions` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_iqu_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "✅ Migration executed successfully: created interview_question_upvotes table.\n";
} catch (PDOException $e) {
    echo "❌ Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
