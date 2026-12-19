<?php
/**
 * NexHire — Create video_interviews table  
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "=== Creating video_interviews table ===\n\n";

    // Create video_interviews table to track video interview sessions
    $r = $db->query("SHOW TABLES LIKE 'video_interviews'")->fetch();
    if (!$r) {
        $db->exec("CREATE TABLE IF NOT EXISTS video_interviews (
            id INT AUTO_INCREMENT PRIMARY KEY,
            interview_schedule_id INT DEFAULT NULL,
            room_token VARCHAR(100) NOT NULL UNIQUE,
            recruiter_id INT NOT NULL,
            applicant_id INT NOT NULL,
            job_id INT DEFAULT NULL,
            application_id INT DEFAULT NULL,
            status ENUM('pending','active','ended','cancelled') DEFAULT 'pending',
            started_at DATETIME DEFAULT NULL,
            ended_at DATETIME DEFAULT NULL,
            duration_seconds INT DEFAULT NULL,
            recruiter_feedback TEXT DEFAULT NULL,
            recruiter_rating TINYINT DEFAULT NULL,
            recording_url VARCHAR(500) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_room_token (room_token),
            KEY idx_recruiter (recruiter_id),
            KEY idx_applicant (applicant_id),
            KEY idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        echo "  ✅ Created video_interviews table.\n";
    } else {
        echo "  ⏭️  video_interviews table already exists.\n";
    }

    echo "\n=== Migration Completed Successfully ===\n";
} catch (PDOException $e) {
    echo "\n❌ Migration Error: " . $e->getMessage() . "\n";
}
