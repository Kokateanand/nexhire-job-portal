<?php
/**
 * Migration: 2026_09_14_008_jobseeker_complete_profile_system
 * 
 * Expands Job Seeker Candidate Profile with:
 * 1. Normalized Projects Table (`jobseeker_projects`)
 * 2. Normalized Certifications Table (`jobseeker_certifications`)
 * 3. Normalized Languages Table (`jobseeker_languages`)
 * 4. Normalized Achievements Table (`jobseeker_achievements`)
 * 5. Extended Candidate Preferences & Privacy Controls on `jobseeker_profiles`:
 *    `willing_to_relocate`, `hide_contact_info`, `portfolio_url`, `linkedin_url`,
 *    `github_url`, `work_mode_preference`, `shift_preference`, `availability_status`
 */

return [
    'up' => function(PDO $db) {
        // 1. Extend jobseeker_profiles table
        $jspCols = [
            'willing_to_relocate'   => "ALTER TABLE jobseeker_profiles ADD COLUMN IF NOT EXISTS willing_to_relocate TINYINT(1) NOT NULL DEFAULT 0 AFTER notice_period",
            'hide_contact_info'     => "ALTER TABLE jobseeker_profiles ADD COLUMN IF NOT EXISTS hide_contact_info TINYINT(1) NOT NULL DEFAULT 0 AFTER is_visible_to_recruiters",
            'portfolio_url'         => "ALTER TABLE jobseeker_profiles ADD COLUMN IF NOT EXISTS portfolio_url VARCHAR(255) NULL AFTER resume_original_name",
            'linkedin_url'          => "ALTER TABLE jobseeker_profiles ADD COLUMN IF NOT EXISTS linkedin_url VARCHAR(255) NULL AFTER portfolio_url",
            'github_url'            => "ALTER TABLE jobseeker_profiles ADD COLUMN IF NOT EXISTS github_url VARCHAR(255) NULL AFTER linkedin_url",
            'work_mode_preference'  => "ALTER TABLE jobseeker_profiles ADD COLUMN IF NOT EXISTS work_mode_preference ENUM('on_site', 'hybrid', 'remote', 'any') NOT NULL DEFAULT 'any' AFTER willing_to_relocate",
            'shift_preference'      => "ALTER TABLE jobseeker_profiles ADD COLUMN IF NOT EXISTS shift_preference ENUM('day', 'night', 'flexible') NOT NULL DEFAULT 'flexible' AFTER work_mode_preference",
            'availability_status'   => "ALTER TABLE jobseeker_profiles ADD COLUMN IF NOT EXISTS availability_status ENUM('immediate', '15_days', '1_month', '2_months', '3_months', 'serving_notice') NOT NULL DEFAULT 'immediate' AFTER shift_preference",
        ];

        foreach ($jspCols as $col => $sql) {
            try {
                $db->exec($sql);
            } catch (\Throwable $e) {
                error_log("Migration note (jobseeker_profiles.{$col}): " . $e->getMessage());
            }
        }

        // 2. Create jobseeker_projects table
        $db->exec("
            CREATE TABLE IF NOT EXISTS `jobseeker_projects` (
              `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
              `profile_id` int(10) unsigned NOT NULL,
              `title` varchar(200) NOT NULL,
              `role` varchar(150) DEFAULT NULL,
              `technologies` varchar(255) DEFAULT NULL,
              `project_url` varchar(255) DEFAULT NULL,
              `github_url` varchar(255) DEFAULT NULL,
              `demo_url` varchar(255) DEFAULT NULL,
              `start_date` date DEFAULT NULL,
              `end_date` date DEFAULT NULL,
              `is_ongoing` tinyint(1) NOT NULL DEFAULT 0,
              `description` text DEFAULT NULL,
              `created_at` datetime NOT NULL DEFAULT current_timestamp(),
              `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              PRIMARY KEY (`id`),
              KEY `idx_jsp_profile` (`profile_id`),
              CONSTRAINT `fk_jsp_profile` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 3. Create jobseeker_certifications table
        $db->exec("
            CREATE TABLE IF NOT EXISTS `jobseeker_certifications` (
              `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
              `profile_id` int(10) unsigned NOT NULL,
              `title` varchar(200) NOT NULL,
              `issuing_organization` varchar(200) NOT NULL,
              `issue_date` date DEFAULT NULL,
              `expiry_date` date DEFAULT NULL,
              `does_not_expire` tinyint(1) NOT NULL DEFAULT 1,
              `credential_id` varchar(150) DEFAULT NULL,
              `credential_url` varchar(255) DEFAULT NULL,
              `created_at` datetime NOT NULL DEFAULT current_timestamp(),
              `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              PRIMARY KEY (`id`),
              KEY `idx_jsc_profile` (`profile_id`),
              CONSTRAINT `fk_jsc_profile` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 4. Create jobseeker_languages table
        $db->exec("
            CREATE TABLE IF NOT EXISTS `jobseeker_languages` (
              `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
              `profile_id` int(10) unsigned NOT NULL,
              `language_name` varchar(100) NOT NULL,
              `can_read` tinyint(1) NOT NULL DEFAULT 1,
              `can_write` tinyint(1) NOT NULL DEFAULT 1,
              `can_speak` tinyint(1) NOT NULL DEFAULT 1,
              `proficiency` enum('basic','conversational','fluent','native') NOT NULL DEFAULT 'conversational',
              `created_at` datetime NOT NULL DEFAULT current_timestamp(),
              `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              PRIMARY KEY (`id`),
              UNIQUE KEY `uk_profile_lang` (`profile_id`, `language_name`),
              CONSTRAINT `fk_jsl_profile` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 5. Create jobseeker_achievements table
        $db->exec("
            CREATE TABLE IF NOT EXISTS `jobseeker_achievements` (
              `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
              `profile_id` int(10) unsigned NOT NULL,
              `title` varchar(200) NOT NULL,
              `issuer` varchar(200) DEFAULT NULL,
              `date_received` date DEFAULT NULL,
              `description` text DEFAULT NULL,
              `created_at` datetime NOT NULL DEFAULT current_timestamp(),
              `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              PRIMARY KEY (`id`),
              KEY `idx_jsa_profile` (`profile_id`),
              CONSTRAINT `fk_jsa_profile` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    },

    'down' => function(PDO $db) {
        $db->exec("DROP TABLE IF EXISTS `jobseeker_achievements`");
        $db->exec("DROP TABLE IF EXISTS `jobseeker_languages`");
        $db->exec("DROP TABLE IF EXISTS `jobseeker_certifications`");
        $db->exec("DROP TABLE IF EXISTS `jobseeker_projects`");
    }
];
