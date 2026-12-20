<?php
/**
 * NexHire - Migration: 2026_12_20_001_ensure_core_runtime_tables
 * Ensures utm_conversions, rls_policies, system_updates, migration_history, and
 * migrations exist idempotently via migrations rather than runtime request DDL.
 */

return [
    'up' => static function (PDO $db): void {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `migration_history` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `migration` VARCHAR(255) NOT NULL UNIQUE,
                `batch` INT UNSIGNED NOT NULL DEFAULT 1,
                `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS `migrations` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `migration` VARCHAR(255) NOT NULL UNIQUE,
                `batch` INT UNSIGNED NOT NULL DEFAULT 1,
                `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS `utm_conversions` (
                `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `session_id` VARCHAR(128) NOT NULL,
                `user_id` INT NULL,
                `event_type` VARCHAR(64) NOT NULL,
                `reference_id` VARCHAR(128) NULL,
                `utm_source` VARCHAR(100) NULL,
                `utm_medium` VARCHAR(100) NULL,
                `utm_campaign` VARCHAR(150) NULL,
                `utm_term` VARCHAR(150) NULL,
                `utm_content` VARCHAR(150) NULL,
                `click_id` VARCHAR(150) NULL,
                `landing_url` VARCHAR(500) NULL,
                `referrer_url` VARCHAR(500) NULL,
                `ip_address` VARCHAR(45) NULL,
                `user_agent` VARCHAR(255) NULL,
                `created_at` DATETIME NOT NULL,
                INDEX `idx_utm_source` (`utm_source`),
                INDEX `idx_utm_campaign` (`utm_campaign`),
                INDEX `idx_event_type` (`event_type`),
                INDEX `idx_user_id` (`user_id`),
                INDEX `idx_created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS `rls_policies` (
                `table_name` VARCHAR(64) NOT NULL PRIMARY KEY,
                `rls_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                `read_policy` TEXT NOT NULL,
                `write_policy` TEXT NOT NULL,
                `owner_column` VARCHAR(64) DEFAULT NULL,
                `tenant_column` VARCHAR(64) DEFAULT NULL,
                `public_read` TINYINT(1) NOT NULL DEFAULT 0,
                `access_roles` VARCHAR(255) NOT NULL,
                `write_roles` VARCHAR(255) NOT NULL,
                `enforcement_mode` ENUM('strict', 'audit') NOT NULL DEFAULT 'strict',
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS `system_updates` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `admin_user_id` INT UNSIGNED NULL,
                `admin_email` VARCHAR(255) NULL,
                `version` VARCHAR(50) NOT NULL,
                `from_version` VARCHAR(50) NULL,
                `to_version` VARCHAR(50) NULL,
                `description` TEXT NULL,
                `package_filename` VARCHAR(255) NULL,
                `package_sha256` CHAR(64) NULL,
                `db_backup_file` VARCHAR(255) NULL,
                `file_backup_zip` VARCHAR(255) NULL,
                `files_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `migrations_run_json` TEXT NULL,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `status` ENUM('in_progress','success','failed','rolled_back','rollback_failed') NOT NULL DEFAULT 'success',
                `result` VARCHAR(50) NULL,
                `error_log` TEXT NULL,
                `rolled_back_at` DATETIME NULL,
                `rolled_back_by` INT UNSIGNED NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    },
];
