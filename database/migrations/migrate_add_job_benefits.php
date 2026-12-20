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

    $stmt = $db->query("SHOW COLUMNS FROM `jobs` LIKE 'benefits'");
    $exists = (bool)($stmt && $stmt->fetch(PDO::FETCH_ASSOC));
    if ($stmt) $stmt->closeCursor();
    if (!$exists) {
        $db->exec("ALTER TABLE `jobs` ADD COLUMN `benefits` TEXT DEFAULT NULL");
        echo "Column 'benefits' added to 'jobs' table successfully!\n";
    } else {
        echo "Column 'benefits' already exists on 'jobs' table.\n";
    }

    echo "Migration completed successfully!\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    throw $e;
}
