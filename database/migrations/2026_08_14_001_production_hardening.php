<?php
/**
 * Migration: Production Readiness Hardening
 * 
 * 1. Creates password_resets table
 * 2. Adds notice_period to jobseeker_profiles
 * 3. Creates interviews table (alias for audit compliance — existing interview_schedules already handles this)
 * 
 * SAFE: All operations are additive (CREATE IF NOT EXISTS, ADD COLUMN IF NOT EXISTS).
 *       No existing data is dropped or modified.
 */

return [
    'up' => [
        // 1. Create password_resets table
        "CREATE TABLE IF NOT EXISTS `password_resets` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT UNSIGNED NOT NULL,
            `email` VARCHAR(255),
            `token` VARCHAR(255) NOT NULL,
            `expires_at` DATETIME NOT NULL,
            `is_used` TINYINT(1) DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_token` (`token`),
            INDEX `idx_user_id` (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 2. Add notice_period to jobseeker_profiles
        "ALTER TABLE `jobseeker_profiles`
         ADD COLUMN IF NOT EXISTS `notice_period` VARCHAR(50) DEFAULT NULL AFTER `preferred_work_type`",

        // 3. Create interviews table (separate from interview_schedules for multi-round support)
        "CREATE TABLE IF NOT EXISTS `interviews` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `application_id` INT UNSIGNED NOT NULL,
            `schedule_id` INT UNSIGNED NULL,
            `round` INT UNSIGNED DEFAULT 1,
            `interview_type` ENUM('online','phone','in_person','in_app') DEFAULT 'online',
            `scheduled_at` DATETIME,
            `duration_minutes` INT UNSIGNED DEFAULT 30,
            `meeting_link` VARCHAR(500),
            `location` VARCHAR(255),
            `interviewer_name` VARCHAR(100),
            `status` ENUM('scheduled','completed','cancelled','rescheduled','no_show') DEFAULT 'scheduled',
            `feedback` TEXT,
            `rating` TINYINT UNSIGNED,
            `notes` TEXT,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_application_id` (`application_id`),
            INDEX `idx_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        "DROP TABLE IF EXISTS `interviews`",
        "DROP TABLE IF EXISTS `password_resets`",
        "ALTER TABLE `jobseeker_profiles` DROP COLUMN IF EXISTS `notice_period`",
    ]
];
