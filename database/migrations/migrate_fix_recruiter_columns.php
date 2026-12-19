<?php
/**
 * NexHire - Fix Missing Recruiter Columns Migration
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== Migrating Missing Recruiter Columns ===\n";
    
    // Add account_type to recruiter_profiles
    try {
        $db->exec("ALTER TABLE `recruiter_profiles` ADD COLUMN `account_type` VARCHAR(50) NOT NULL DEFAULT 'company'");
        echo "✅ Column 'account_type' added to recruiter_profiles successfully!\n";
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) {
            echo "ℹ️ Column 'account_type' already exists on recruiter_profiles.\n";
        } else {
            throw $e;
        }
    }

    // Add hiring_for to recruiter_profiles
    try {
        $db->exec("ALTER TABLE `recruiter_profiles` ADD COLUMN `hiring_for` VARCHAR(50) DEFAULT NULL");
        echo "✅ Column 'hiring_for' added to recruiter_profiles successfully!\n";
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) {
            echo "ℹ️ Column 'hiring_for' already exists on recruiter_profiles.\n";
        } else {
            throw $e;
        }
    }
    
    echo "✅ Migration completed successfully!\n";
} catch (Exception $e) {
    echo "❌ Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
