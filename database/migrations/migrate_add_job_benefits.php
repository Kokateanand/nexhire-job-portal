<?php
/**
 * NexHire - Add Benefits Column to Jobs Table Migration
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== Migrating Jobs Table: Adding 'benefits' Column ===\n";
    
    try {
        $db->exec("ALTER TABLE `jobs` ADD COLUMN `benefits` TEXT DEFAULT NULL");
        echo "✅ Column 'benefits' added to 'jobs' table successfully!\n";
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) {
            echo "ℹ️ Column 'benefits' already exists on 'jobs' table.\n";
        } else {
            throw $e;
        }
    }
    
    echo "✅ Migration completed successfully!\n";
} catch (Exception $e) {
    echo "❌ Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
