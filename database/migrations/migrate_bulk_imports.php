<?php
/**
 * NexHire — Bulk Job Import Migration
 * Creates the bulk_job_imports table for tracking batch URL imports.
 * 
 * Run: php migrate_bulk_imports.php
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "=== NexHire Bulk Job Import Migration ===\n";
    
    // 1. Create bulk_import_batches table (tracks each batch submission)
    $db->exec("
        CREATE TABLE IF NOT EXISTS bulk_import_batches (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            batch_name VARCHAR(255) DEFAULT NULL COMMENT 'Optional name for this batch',
            total_urls INT UNSIGNED NOT NULL DEFAULT 0,
            processed INT UNSIGNED NOT NULL DEFAULT 0,
            succeeded INT UNSIGNED NOT NULL DEFAULT 0,
            failed INT UNSIGNED NOT NULL DEFAULT 0,
            status ENUM('pending', 'processing', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
            created_by INT UNSIGNED DEFAULT NULL COMMENT 'Admin user ID who created the batch',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            completed_at TIMESTAMP NULL DEFAULT NULL,
            INDEX idx_status (status),
            INDEX idx_created_by (created_by)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "✅ Created table: bulk_import_batches\n";
    
    // 2. Create bulk_import_urls table (tracks each individual URL import)
    $db->exec("
        CREATE TABLE IF NOT EXISTS bulk_import_urls (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            batch_id INT UNSIGNED NOT NULL,
            url VARCHAR(2048) NOT NULL,
            status ENUM('pending', 'processing', 'success', 'failed', 'duplicate') NOT NULL DEFAULT 'pending',
            error_message TEXT DEFAULT NULL,
            extracted_title VARCHAR(500) DEFAULT NULL,
            extracted_company VARCHAR(255) DEFAULT NULL,
            extracted_description TEXT DEFAULT NULL,
            extracted_skills JSON DEFAULT NULL,
            extracted_experience_level VARCHAR(50) DEFAULT NULL,
            extracted_salary_range VARCHAR(100) DEFAULT NULL,
            is_ai_extracted TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Whether AI was used for extraction',
            job_id INT UNSIGNED DEFAULT NULL COMMENT 'FK to jobs table after job creation',
            apply_url VARCHAR(2048) DEFAULT NULL COMMENT 'External application URL',
            processed_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_batch_id (batch_id),
            INDEX idx_status (status),
            INDEX idx_job_id (job_id),
            CONSTRAINT fk_bulk_url_batch FOREIGN KEY (batch_id) REFERENCES bulk_import_batches(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "✅ Created table: bulk_import_urls\n";
    
    // 3. Add source_url column to jobs table if not exists
    $checkCol0 = $db->query("SHOW COLUMNS FROM jobs LIKE 'source_url'");
    if ($checkCol0->rowCount() === 0) {
        $db->exec("ALTER TABLE jobs ADD COLUMN source_url VARCHAR(2048) DEFAULT NULL COMMENT 'Original posting URL' AFTER description");
        echo "✅ Added column: jobs.source_url\n";
    } else {
        echo "ℹ️  Column jobs.source_url already exists\n";
    }

    // 4. Add apply_url column to jobs table if not exists
    $checkCol = $db->query("SHOW COLUMNS FROM jobs LIKE 'apply_url'");
    if ($checkCol->rowCount() === 0) {
        $db->exec("ALTER TABLE jobs ADD COLUMN apply_url VARCHAR(2048) DEFAULT NULL COMMENT 'External application URL for scraped jobs' AFTER source_url");
        echo "✅ Added column: jobs.apply_url\n";
    } else {
        echo "ℹ️  Column jobs.apply_url already exists\n";
    }
    
    // 5. Add source_type column to jobs table if not exists
    $checkCol2 = $db->query("SHOW COLUMNS FROM jobs LIKE 'source_type'");
    if ($checkCol2->rowCount() === 0) {
        $db->exec("ALTER TABLE jobs ADD COLUMN source_type ENUM('manual', 'scraped', 'bulk_import') NOT NULL DEFAULT 'manual' COMMENT 'How this job was created' AFTER apply_url");
        echo "✅ Added column: jobs.source_type\n";
    } else {
        echo "ℹ️  Column jobs.source_type already exists\n";
    }
    
    // 6. Add bulk_import_id column to jobs table if not exists
    $checkCol3 = $db->query("SHOW COLUMNS FROM jobs LIKE 'bulk_import_id'");
    if ($checkCol3->rowCount() === 0) {
        $db->exec("ALTER TABLE jobs ADD COLUMN bulk_import_id INT UNSIGNED DEFAULT NULL COMMENT 'FK to bulk_import_urls' AFTER source_type");
        echo "✅ Added column: jobs.bulk_import_id\n";
    } else {
        echo "ℹ️  Column jobs.bulk_import_id already exists\n";
    }
    
    echo "\n🎉 Bulk import migration completed successfully!\n";
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
