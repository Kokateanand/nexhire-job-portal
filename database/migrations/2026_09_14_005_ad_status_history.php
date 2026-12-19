<?php
/**
 * Migration: 2026_09_14_005_ad_status_history
 * 
 * Creates audit log table for campaign lifecycle status transitions,
 * supporting dispute resolution, compliance, and detailed history logs.
 */

return [
    'up' => function(PDO $db) {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `ad_status_history` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `booking_id` INT UNSIGNED NOT NULL,
                `from_status` VARCHAR(50) NULL,
                `to_status` VARCHAR(50) NOT NULL,
                `changed_by_user_id` INT UNSIGNED NULL,
                `reason` TEXT NULL,
                `metadata` TEXT NULL,
                `created_at` DATETIME NOT NULL,
                KEY `idx_booking_id` (`booking_id`),
                KEY `idx_to_status` (`to_status`),
                KEY `idx_created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    },

    'down' => function(PDO $db) {
        $db->exec("DROP TABLE IF EXISTS `ad_status_history`");
    }
];
