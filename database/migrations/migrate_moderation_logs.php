<?php
/**
 * NexHire - Migration for Moderation Logs
 */
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;
$db = getDB();

$migrations = [
    // Create moderation_logs table
    "CREATE TABLE IF NOT EXISTS moderation_logs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        admin_user_id INT UNSIGNED NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        file_path VARCHAR(255) NOT NULL,
        uploader_user_id INT UNSIGNED DEFAULT NULL,
        reason TEXT NOT NULL,
        deleted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
];

$success = 0;
$errors = [];

foreach ($migrations as $sql) {
    try {
        $db->exec($sql);
        $success++;
        echo "✅ OK: " . substr(preg_replace('/\s+/', ' ', $sql), 0, 70) . "...\n";
    } catch (Exception $e) {
        $msg = $e->getMessage();
        $errors[] = $msg;
        echo "❌ ERROR: $msg\n";
    }
}

echo "\nDone: $success succeeded, " . count($errors) . " errors.\n";
