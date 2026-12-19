<?php
/**
 * NexHire - Migration: 2026_12_15_001_data_exchange_expansion
 *
 * Expands Data Exchange (`data_import_batches`) from fixed 3-entity enum
 * to arbitrary registry entity keys, tracks column mapping/encoding/source URLs,
 * adds batch lookup indexes for 20k-row streaming/revert performance,
 * and creates `data_import_schedules` for cron-based URL / Google Sheet CSV imports.
 */

return [
    'up' => static function (PDO $db): void {
        $columnExists = static function (string $table, string $column) use ($db): ?array {
            $stmt = $db->prepare("
                SELECT COLUMN_NAME AS `Field`, COLUMN_TYPE AS `Type`
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = ?
                  AND COLUMN_NAME = ?
                LIMIT 1
            ");
            $stmt->execute([$table, $column]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            return $row ?: null;
        };

        $indexExists = static function (string $table, string $indexName) use ($db): bool {
            $stmt = $db->prepare("
                SELECT 1
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = ?
                  AND INDEX_NAME = ?
                LIMIT 1
            ");
            $stmt->execute([$table, $indexName]);
            $exists = (bool)$stmt->fetchColumn();
            $stmt->closeCursor();
            return $exists;
        };

        // 1. Expand `data_import_batches.entity_type` from ENUM('jobs','recruiters','users') to VARCHAR(50)
        $entityCol = $columnExists('data_import_batches', 'entity_type');
        if ($entityCol && stripos((string)($entityCol['Type'] ?? ''), 'varchar(50)') === false) {
            $db->exec("ALTER TABLE `data_import_batches` MODIFY COLUMN `entity_type` VARCHAR(50) NOT NULL");
        }

        // 2. Add staging / mapping / encoding / URL / schedule tracking columns idempotently
        $addCols = [
            ['staging_key', "VARCHAR(64) NULL DEFAULT NULL AFTER `batch_code`"],
            ['source_url', "VARCHAR(1000) NULL DEFAULT NULL AFTER `file_name`"],
            ['source_encoding', "VARCHAR(32) NULL DEFAULT 'UTF-8' AFTER `file_format`"],
            ['column_mapping', "LONGTEXT NULL AFTER `allowed_update_fields`"],
            ['schedule_id', "INT UNSIGNED NULL DEFAULT NULL AFTER `created_by`"],
        ];
        foreach ($addCols as [$colName, $colDef]) {
            if (!$columnExists('data_import_batches', $colName)) {
                $db->exec("ALTER TABLE `data_import_batches` ADD COLUMN `{$colName}` {$colDef}");
            }
        }

        // 3. Indexes for fast history listing, chunk processing, and batch revert
        if (!$indexExists('data_import_batches', 'idx_batches_status_entity')) {
            $db->exec("ALTER TABLE `data_import_batches` ADD INDEX `idx_batches_status_entity` (`status`, `entity_type`, `created_at`)");
        }
        if (!$indexExists('data_import_batch_items', 'idx_batch_items_batch_row')) {
            $db->exec("ALTER TABLE `data_import_batch_items` ADD INDEX `idx_batch_items_batch_row` (`batch_id`, `row_number`, `id`)");
        }

        // 4. Create `data_import_schedules` table for scheduled URL / Google Sheet CSV imports
        $db->exec("
            CREATE TABLE IF NOT EXISTS `data_import_schedules` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(150) NOT NULL,
                `entity_type` VARCHAR(50) NOT NULL,
                `source_type` ENUM('url', 'google_sheet') NOT NULL DEFAULT 'url',
                `source_url` VARCHAR(1000) NOT NULL,
                `file_format` VARCHAR(10) NOT NULL DEFAULT 'csv',
                `duplicate_rule` ENUM('skip', 'update', 'reject') NOT NULL DEFAULT 'skip',
                `frequency` ENUM('disabled', 'hourly', 'daily', 'weekly') NOT NULL DEFAULT 'daily',
                `column_mapping` LONGTEXT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `last_run_at` TIMESTAMP NULL DEFAULT NULL,
                `last_status` VARCHAR(32) NULL DEFAULT NULL,
                `last_batch_id` INT UNSIGNED NULL DEFAULT NULL,
                `last_summary` TEXT NULL DEFAULT NULL,
                `created_by` INT UNSIGNED NULL DEFAULT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_import_schedules_active_freq` (`is_active`, `frequency`, `last_run_at`),
                INDEX `idx_import_schedules_entity` (`entity_type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    },

    'down' => static function (PDO $db): void {
        $db->exec("DROP TABLE IF EXISTS `data_import_schedules`");
    },
];
