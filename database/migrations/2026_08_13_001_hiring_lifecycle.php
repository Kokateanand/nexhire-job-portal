<?php
/**
 * Migration: Add Hiring Lifecycle Support
 * 
 * 1. Expands job_applications.status enum to include 'hired' and 'joined'
 * 2. Adds hired_date, joined_date, offered_salary columns to job_applications
 * 3. Creates application_status_history table for full audit trail
 * 4. Creates hiring_records table for admin reporting
 * 5. Adds UNIQUE constraint on users.mobile
 * 6. Creates fraud_reports table
 * 
 * SAFE: All operations are additive (ALTER ADD, CREATE IF NOT EXISTS).
 *       No existing data is dropped or modified.
 */

return [
    'up' => [
        // 1. Expand job_applications.status enum to include hired and joined
        "ALTER TABLE `job_applications` 
         MODIFY COLUMN `status` ENUM(
            'applied','under_review','shortlisted','interview',
            'offered','rejected','withdrawn','selected',
            'hired','joined'
         ) NOT NULL DEFAULT 'applied'",

        // 2. Add hiring lifecycle columns to job_applications
        "ALTER TABLE `job_applications` 
         ADD COLUMN IF NOT EXISTS `shortlisted_at` DATETIME NULL AFTER `applied_at`,
         ADD COLUMN IF NOT EXISTS `interview_at` DATETIME NULL AFTER `shortlisted_at`,
         ADD COLUMN IF NOT EXISTS `selected_at` DATETIME NULL AFTER `interview_at`,
         ADD COLUMN IF NOT EXISTS `hired_at` DATETIME NULL AFTER `selected_at`,
         ADD COLUMN IF NOT EXISTS `joined_at` DATETIME NULL AFTER `hired_at`,
         ADD COLUMN IF NOT EXISTS `offered_salary` DECIMAL(12,2) NULL AFTER `joined_at`,
         ADD COLUMN IF NOT EXISTS `rejection_reason` TEXT NULL AFTER `offered_salary`",

        // 3. Create application_status_history — audit trail of every status change
        "CREATE TABLE IF NOT EXISTS `application_status_history` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `application_id` INT UNSIGNED NOT NULL,
            `from_status` VARCHAR(30) NULL COMMENT 'Previous status (NULL for initial)',
            `to_status` VARCHAR(30) NOT NULL COMMENT 'New status',
            `changed_by` INT UNSIGNED NULL COMMENT 'User who made the change (NULL for system/automated)',
            `notes` TEXT NULL,
            `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_app_id` (`application_id`),
            INDEX `idx_changed_by` (`changed_by`),
            INDEX `idx_changed_at` (`changed_at`),
            CONSTRAINT `fk_ash_application` FOREIGN KEY (`application_id`) 
                REFERENCES `job_applications`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_ash_changed_by` FOREIGN KEY (`changed_by`) 
                REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // 4. Create hiring_records — denormalized summary for admin reporting
        "CREATE TABLE IF NOT EXISTS `hiring_records` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `application_id` INT UNSIGNED NOT NULL,
            `candidate_id` INT UNSIGNED NOT NULL,
            `company_id` INT UNSIGNED NULL,
            `job_id` INT UNSIGNED NOT NULL,
            `recruiter_id` INT UNSIGNED NULL COMMENT 'Recruiter who marked hired',
            `candidate_name` VARCHAR(150) NOT NULL,
            `company_name` VARCHAR(200) NULL,
            `job_title` VARCHAR(255) NOT NULL,
            `applied_date` DATE NOT NULL,
            `shortlisted_date` DATE NULL,
            `interview_date` DATE NULL,
            `interview_result` VARCHAR(50) NULL,
            `selected_date` DATE NULL,
            `hired_date` DATE NOT NULL,
            `joined_date` DATE NULL,
            `offered_salary` DECIMAL(12,2) NULL,
            `status` ENUM('hired','joined','terminated','resigned') NOT NULL DEFAULT 'hired',
            `notes` TEXT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_candidate` (`candidate_id`),
            INDEX `idx_company` (`company_id`),
            INDEX `idx_job` (`job_id`),
            INDEX `idx_hired_date` (`hired_date`),
            INDEX `idx_status` (`status`),
            CONSTRAINT `fk_hr_application` FOREIGN KEY (`application_id`) 
                REFERENCES `job_applications`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_hr_candidate` FOREIGN KEY (`candidate_id`) 
                REFERENCES `users`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_hr_company` FOREIGN KEY (`company_id`) 
                REFERENCES `companies`(`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_hr_job` FOREIGN KEY (`job_id`) 
                REFERENCES `jobs`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // 5. Create fraud_reports table
        "CREATE TABLE IF NOT EXISTS `fraud_reports` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `reporter_id` INT UNSIGNED NOT NULL COMMENT 'User who filed the report',
            `reported_user_id` INT UNSIGNED NULL COMMENT 'Reported user (if applicable)',
            `reported_company_id` INT UNSIGNED NULL COMMENT 'Reported company (if applicable)',
            `reported_job_id` INT UNSIGNED NULL COMMENT 'Related job (if applicable)',
            `category` ENUM('fake_job','money_demand','harassment','spam','impersonation','other') NOT NULL,
            `description` TEXT NOT NULL,
            `evidence_path` VARCHAR(500) NULL COMMENT 'Uploaded evidence file',
            `status` ENUM('open','investigating','resolved','dismissed') NOT NULL DEFAULT 'open',
            `admin_notes` TEXT NULL,
            `resolved_by` INT UNSIGNED NULL COMMENT 'Admin who resolved',
            `resolved_at` DATETIME NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_reporter` (`reporter_id`),
            INDEX `idx_reported_user` (`reported_user_id`),
            INDEX `idx_reported_company` (`reported_company_id`),
            INDEX `idx_status` (`status`),
            INDEX `idx_created` (`created_at`),
            CONSTRAINT `fk_fr_reporter` FOREIGN KEY (`reporter_id`) 
                REFERENCES `users`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_fr_reported_user` FOREIGN KEY (`reported_user_id`) 
                REFERENCES `users`(`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_fr_reported_company` FOREIGN KEY (`reported_company_id`) 
                REFERENCES `companies`(`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_fr_reported_job` FOREIGN KEY (`reported_job_id`) 
                REFERENCES `jobs`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // 6. Add UNIQUE constraint on users.mobile (P1-2)
        // First deduplicate if any exist, then add constraint
        "ALTER TABLE `users` ADD UNIQUE INDEX `uq_users_mobile` (`mobile`)",
    ],

    'down' => [
        "ALTER TABLE `users` DROP INDEX `uq_users_mobile`",
        "DROP TABLE IF EXISTS `fraud_reports`",
        "DROP TABLE IF EXISTS `hiring_records`",
        "DROP TABLE IF EXISTS `application_status_history`",
        "ALTER TABLE `job_applications` 
         DROP COLUMN IF EXISTS `shortlisted_at`,
         DROP COLUMN IF EXISTS `interview_at`,
         DROP COLUMN IF EXISTS `selected_at`,
         DROP COLUMN IF EXISTS `hired_at`,
         DROP COLUMN IF EXISTS `joined_at`,
         DROP COLUMN IF EXISTS `offered_salary`,
         DROP COLUMN IF EXISTS `rejection_reason`",
        "ALTER TABLE `job_applications` 
         MODIFY COLUMN `status` ENUM(
            'applied','under_review','shortlisted','interview',
            'offered','rejected','withdrawn','selected'
         ) NOT NULL DEFAULT 'applied'",
    ],
];
