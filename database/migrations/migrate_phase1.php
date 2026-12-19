<?php
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;
$db = getDB();

$migrations = [
    // 1.8 Profile visibility toggle
    "ALTER TABLE jobseeker_profiles ADD COLUMN IF NOT EXISTS is_visible_to_recruiters TINYINT(1) DEFAULT 1 COMMENT 'Allow recruiters to find this profile'",

    // 1.12 Company blocking
    "CREATE TABLE IF NOT EXISTS blocked_companies (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        company_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_block (user_id, company_id),
        KEY idx_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // Job alerts (Phase 2 prep, safe to add now)
    "CREATE TABLE IF NOT EXISTS job_alerts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        keywords VARCHAR(255) DEFAULT '',
        location_id INT DEFAULT NULL,
        category_id INT DEFAULT NULL,
        job_type VARCHAR(50) DEFAULT '',
        work_type VARCHAR(50) DEFAULT '',
        salary_min INT DEFAULT 0,
        frequency ENUM('daily','weekly') DEFAULT 'daily',
        is_active TINYINT(1) DEFAULT 1,
        last_sent_at TIMESTAMP NULL DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_user (user_id),
        KEY idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // Company reviews (Phase 3 prep)
    "CREATE TABLE IF NOT EXISTS company_reviews (
        id INT AUTO_INCREMENT PRIMARY KEY,
        company_id INT NOT NULL,
        user_id INT NOT NULL,
        overall_rating TINYINT NOT NULL DEFAULT 3,
        culture_rating TINYINT DEFAULT NULL,
        salary_rating TINYINT DEFAULT NULL,
        wlb_rating TINYINT DEFAULT NULL,
        title VARCHAR(255) DEFAULT '',
        pros TEXT DEFAULT NULL,
        cons TEXT DEFAULT NULL,
        designation VARCHAR(100) DEFAULT '',
        employment_type ENUM('full_time','part_time','contract','intern','former') DEFAULT 'full_time',
        is_anonymous TINYINT(1) DEFAULT 0,
        status ENUM('pending','approved','rejected') DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_company (company_id),
        KEY idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // Profile views tracking
    "CREATE TABLE IF NOT EXISTS profile_views (
        id INT AUTO_INCREMENT PRIMARY KEY,
        profile_user_id INT NOT NULL,
        viewer_id INT NOT NULL,
        viewer_role ENUM('recruiter','admin') DEFAULT 'recruiter',
        viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_profile_user (profile_user_id),
        KEY idx_viewer (viewer_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // Messaging
    "CREATE TABLE IF NOT EXISTS conversations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        seeker_id INT NOT NULL,
        recruiter_id INT NOT NULL,
        job_id INT DEFAULT NULL,
        last_message_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_seeker (seeker_id),
        KEY idx_recruiter (recruiter_id),
        UNIQUE KEY unique_conv (seeker_id, recruiter_id, job_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        conversation_id INT NOT NULL,
        sender_id INT NOT NULL,
        body TEXT NOT NULL,
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_conv (conversation_id),
        KEY idx_sender (sender_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // Job screening questions
    "CREATE TABLE IF NOT EXISTS job_questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        job_id INT NOT NULL,
        question TEXT NOT NULL,
        question_type ENUM('text','yesno','mcq') DEFAULT 'text',
        options JSON DEFAULT NULL,
        is_required TINYINT(1) DEFAULT 0,
        sort_order INT DEFAULT 0,
        KEY idx_job (job_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS application_answers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        application_id INT NOT NULL,
        question_id INT NOT NULL,
        answer TEXT DEFAULT NULL,
        KEY idx_app (application_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // Add whatsapp field to jobs
    "ALTER TABLE jobs ADD COLUMN IF NOT EXISTS whatsapp_number VARCHAR(20) DEFAULT NULL COMMENT 'WhatsApp contact for this job'",

    // Add is_urgent if not there (might already exist)
    "ALTER TABLE jobs ADD COLUMN IF NOT EXISTS is_walk_in TINYINT(1) DEFAULT 0 COMMENT 'Is this a walk-in interview job?'",
];

$success = 0; $errors = [];
foreach ($migrations as $sql) {
    try {
        $db->exec($sql);
        $success++;
        echo "✅ OK\n";
    } catch (Exception $e) {
        $errors[] = $e->getMessage();
        echo "❌ " . $e->getMessage() . "\n";
    }
}
echo "\nDone: $success succeeded, " . count($errors) . " errors.\n";
