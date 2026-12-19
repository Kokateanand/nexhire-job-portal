<?php
/**
 * Extend `system_updates` table with full audit, version-transition,
 * backup snapshot, and rollback tracking fields for signed package updates.
 */
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS `system_updates` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `version` VARCHAR(50) NOT NULL,
        `description` TEXT DEFAULT NULL,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP(),
        `status` ENUM('in_progress','success','failed','rolled_back','rollback_failed') NOT NULL DEFAULT 'success',
        `error_log` TEXT DEFAULT NULL,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $cols = $db->query("SHOW COLUMNS FROM `system_updates`")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $existing = array_flip($cols);

    $alterParts = [];
    if (!isset($existing['admin_user_id'])) {
        $alterParts[] = "ADD COLUMN `admin_user_id` INT UNSIGNED NULL AFTER `id`";
    }
    if (!isset($existing['admin_email'])) {
        $alterParts[] = "ADD COLUMN `admin_email` VARCHAR(255) NULL AFTER `admin_user_id`";
    }
    if (!isset($existing['from_version'])) {
        $alterParts[] = "ADD COLUMN `from_version` VARCHAR(50) NULL AFTER `version`";
    }
    if (!isset($existing['to_version'])) {
        $alterParts[] = "ADD COLUMN `to_version` VARCHAR(50) NULL AFTER `from_version`";
    }
    if (!isset($existing['result'])) {
        $alterParts[] = "ADD COLUMN `result` VARCHAR(50) NULL AFTER `status`";
    }
    if (!isset($existing['package_filename'])) {
        $alterParts[] = "ADD COLUMN `package_filename` VARCHAR(255) NULL AFTER `description`";
    }
    if (!isset($existing['package_sha256'])) {
        $alterParts[] = "ADD COLUMN `package_sha256` CHAR(64) NULL AFTER `package_filename`";
    }
    if (!isset($existing['db_backup_file'])) {
        $alterParts[] = "ADD COLUMN `db_backup_file` VARCHAR(255) NULL AFTER `package_sha256`";
    }
    if (!isset($existing['file_backup_zip'])) {
        $alterParts[] = "ADD COLUMN `file_backup_zip` VARCHAR(255) NULL AFTER `db_backup_file`";
    }
    if (!isset($existing['files_count'])) {
        $alterParts[] = "ADD COLUMN `files_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `file_backup_zip`";
    }
    if (!isset($existing['migrations_run_json'])) {
        $alterParts[] = "ADD COLUMN `migrations_run_json` TEXT NULL AFTER `files_count`";
    }
    if (!isset($existing['rolled_back_at'])) {
        $alterParts[] = "ADD COLUMN `rolled_back_at` DATETIME NULL AFTER `error_log`";
    }
    if (!isset($existing['rolled_back_by'])) {
        $alterParts[] = "ADD COLUMN `rolled_back_by` INT UNSIGNED NULL AFTER `rolled_back_at`";
    }

    $alterParts[] = "MODIFY COLUMN `status` ENUM('in_progress','success','failed','rolled_back','rollback_failed') NOT NULL DEFAULT 'success'";

    if (!empty($alterParts)) {
        $db->exec("ALTER TABLE `system_updates` " . implode(', ', $alterParts));
    }

    // Backfill legacy rows with deterministic result & version fields
    $db->exec("UPDATE `system_updates` SET `to_version` = COALESCE(`to_version`, `version`), `result` = COALESCE(`result`, `status`) WHERE `to_version` IS NULL OR `result` IS NULL");
};
