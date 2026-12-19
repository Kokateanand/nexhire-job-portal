<?php
/**
 * Migration: 2026_09_17_001_create_personal_access_tokens
 * 
 * Creates table for scalable stateless API token authentication.
 * Stores cryptographically secure sha256 token hashes, abilities, and expiration timestamps.
 */

return [
    'up' => function(PDO $db) {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `personal_access_tokens` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `tokenable_type` VARCHAR(100) NOT NULL DEFAULT 'User',
                `tokenable_id` INT UNSIGNED NOT NULL,
                `name` VARCHAR(100) NOT NULL DEFAULT 'default',
                `token_hash` VARCHAR(64) NOT NULL,
                `abilities` TEXT NULL,
                `last_used_at` DATETIME NULL,
                `expires_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_token_hash` (`token_hash`),
                KEY `idx_tokenable` (`tokenable_type`, `tokenable_id`),
                KEY `idx_expires_at` (`expires_at`),
                CONSTRAINT `fk_pat_tokenable_id` FOREIGN KEY (`tokenable_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    },

    'down' => function(PDO $db) {
        $db->exec("DROP TABLE IF EXISTS `personal_access_tokens`");
    }
];
