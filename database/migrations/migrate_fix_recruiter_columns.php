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

    $columns = [
        'account_type' => "ALTER TABLE `recruiter_profiles` ADD COLUMN `account_type` VARCHAR(50) NOT NULL DEFAULT 'company'",
        'hiring_for'   => "ALTER TABLE `recruiter_profiles` ADD COLUMN `hiring_for` VARCHAR(50) DEFAULT NULL",
    ];
    foreach ($columns as $col => $ddl) {
        $stmt = $db->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'recruiter_profiles' AND COLUMN_NAME = ? LIMIT 1");
        $stmt->execute([$col]);
        $exists = (bool)$stmt->fetchColumn();
        $stmt->closeCursor();
        if (!$exists) {
            $db->exec($ddl);
            echo "Column '{$col}' added to recruiter_profiles successfully!\n";
        } else {
            echo "Column '{$col}' already exists on recruiter_profiles.\n";
        }
    }

    echo "Migration completed successfully!\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    throw $e;
}
