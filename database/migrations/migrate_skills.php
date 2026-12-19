<?php
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;
try {
    $db = getDB();
    $db->exec("ALTER TABLE jobseeker_skills ADD COLUMN is_verified TINYINT(1) DEFAULT 0");
    echo "Column is_verified added successfully!\n";
} catch (PDOException $e) {
    echo "Error or column already exists: " . $e->getMessage() . "\n";
}
