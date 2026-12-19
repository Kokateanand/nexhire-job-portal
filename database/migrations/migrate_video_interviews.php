<?php
/**
 * NexHire — Migration: Support In-app Video/Voice Interviews
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "=== Migrating Interview Schedules for Video Calling ===\n\n";

    // Modify ENUM to include 'in_app'
    $db->exec("ALTER TABLE interview_schedules MODIFY COLUMN type ENUM('online','offline','phone','in_app') NOT NULL DEFAULT 'online'");
    echo "  ✅ Modified ENUM type column successfully.\n";

    // Add room_token column if not exists
    $cols = $db->query("DESCRIBE interview_schedules")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('room_token', $cols)) {
        $db->exec("ALTER TABLE interview_schedules ADD COLUMN room_token VARCHAR(100) DEFAULT NULL AFTER meeting_link");
        echo "  ✅ Added room_token column successfully.\n";
    } else {
        echo "  ⏭️  room_token column already exists.\n";
    }

    echo "\n=== Migration Completed Successfully ===\n";
} catch (PDOException $e) {
    echo "\n❌ Migration Error: " . $e->getMessage() . "\n";
}
