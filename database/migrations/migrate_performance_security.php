<?php
/**
 * NexHire - Performance Indexing & Security Database Upgrades
 */

if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

echo "=== NexHire Performance & Security Upgrades Migration ===\n\n";

$db = getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// 1. Check & Add updated_at column to email_queue table
try {
    $colsStmt = $db->query("DESCRIBE email_queue");
    $cols = $colsStmt->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('updated_at', $cols)) {
        echo "Updating email_queue schema: adding updated_at column...\n";
        $db->exec("ALTER TABLE email_queue ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        echo "✅ Column 'updated_at' added successfully.\n";
    } else {
        echo "✅ Column 'updated_at' already exists in email_queue.\n";
    }
} catch (PDOException $e) {
    echo "❌ Failed to update email_queue schema: " . $e->getMessage() . "\n";
}

// Helper function to safely add indexes
if (!function_exists('addIndexIfNotExist')) {
function addIndexIfNotExist(PDO $db, string $table, string $indexName, string $columnsSql): void {
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) 
            FROM INFORMATION_SCHEMA.STATISTICS 
            WHERE TABLE_SCHEMA = DATABASE() 
              AND TABLE_NAME = ? 
              AND INDEX_NAME = ?
        ");
        $stmt->execute([$table, $indexName]);
        $exists = $stmt->fetchColumn() > 0;
        
        if (!$exists) {
            echo "Creating index {$indexName} on {$table}({$columnsSql})...\n";
            $db->exec("CREATE INDEX {$indexName} ON {$table}({$columnsSql})");
            echo "✅ Index {$indexName} created.\n";
        } else {
            echo "✅ Index {$indexName} on {$table} already exists.\n";
        }
    } catch (PDOException $e) {
        echo "⚠️ Warning: Could not create index {$indexName} on {$table}: " . $e->getMessage() . "\n";
    }
}
}

// 2. Add crucial performance indexes
addIndexIfNotExist($db, 'job_applications', 'idx_job_applications_jobseeker', 'jobseeker_id');
addIndexIfNotExist($db, 'job_applications', 'idx_job_applications_job_status', 'job_id, status');
addIndexIfNotExist($db, 'jobs', 'idx_jobs_recruiter', 'recruiter_id');
addIndexIfNotExist($db, 'jobs', 'idx_jobs_company', 'company_id');

echo "\nMigration complete!\n";
