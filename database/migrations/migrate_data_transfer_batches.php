<?php
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    $db->exec("
    CREATE TABLE IF NOT EXISTS data_import_batches (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        batch_code VARCHAR(32) NOT NULL UNIQUE,
        entity_type ENUM('jobs', 'recruiters', 'users') NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        file_format VARCHAR(10) NOT NULL DEFAULT 'csv',
        duplicate_rule ENUM('skip', 'update', 'reject') NOT NULL DEFAULT 'skip',
        is_dry_run TINYINT(1) NOT NULL DEFAULT 0,
        total_rows INT UNSIGNED NOT NULL DEFAULT 0,
        imported_count INT UNSIGNED NOT NULL DEFAULT 0,
        updated_count INT UNSIGNED NOT NULL DEFAULT 0,
        skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
        failed_count INT UNSIGNED NOT NULL DEFAULT 0,
        status ENUM('dry_run', 'completed', 'reverted', 'failed') NOT NULL DEFAULT 'completed',
        summary_report LONGTEXT NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        completed_at DATETIME NULL,
        reverted_at DATETIME NULL,
        reverted_by INT UNSIGNED NULL,
        INDEX idx_entity (entity_type),
        INDEX idx_status (status),
        INDEX idx_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $db->exec("
    CREATE TABLE IF NOT EXISTS data_import_batch_items (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        batch_id INT UNSIGNED NOT NULL,
        entity_type VARCHAR(32) NOT NULL,
        record_id INT UNSIGNED NULL,
        action ENUM('created', 'updated', 'skipped', 'failed') NOT NULL,
        identifier VARCHAR(255) NOT NULL,
        original_data LONGTEXT NULL,
        error_message TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_batch_id (batch_id),
        INDEX idx_entity_record (entity_type, record_id),
        INDEX idx_action (action),
        CONSTRAINT fk_batch_items_batch FOREIGN KEY (batch_id) REFERENCES data_import_batches(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Record migration
    $stmt = $db->prepare("INSERT IGNORE INTO migrations (migration, batch) VALUES ('migrate_data_transfer_batches', (SELECT IFNULL(MAX(batch), 0) + 1 FROM (SELECT batch FROM migrations) as m))");
    $stmt->execute();

    echo "Migration migrate_data_transfer_batches completed successfully!\n";
} catch (PDOException $e) {
    echo "Migration error: " . $e->getMessage() . "\n";
}
