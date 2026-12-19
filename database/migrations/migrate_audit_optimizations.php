<?php
/**
 * NexHire - Audit Remediations Migration
 * Adds last_2fa_slice to users and composite index on interview_schedules
 */
if (PHP_SAPI !== 'cli' && !defined('APP_NAME')) {
    http_response_code(403);
    exit('Access Denied');
}

$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    echo "Running audit remediation migrations...\n";

    // 1. Add last_2fa_slice to users if not present
    $cols = $db->query("SHOW COLUMNS FROM users LIKE 'last_2fa_slice'")->fetchAll();
    if (empty($cols)) {
        $db->exec("ALTER TABLE users ADD COLUMN last_2fa_slice INT UNSIGNED NULL DEFAULT NULL AFTER two_factor_enabled");
        echo " [+] Added 'last_2fa_slice' column to 'users' table.\n";
    } else {
        echo " [=] 'last_2fa_slice' already exists in 'users'.\n";
    }

    // 2. Add composite index to interview_schedules
    $indexes = $db->query("SHOW INDEX FROM interview_schedules WHERE Key_name = 'idx_interview_app_date'")->fetchAll();
    if (empty($indexes)) {
        $db->exec("ALTER TABLE interview_schedules ADD INDEX idx_interview_app_date (application_id, interview_date)");
        echo " [+] Added index 'idx_interview_app_date' to 'interview_schedules'.\n";
    } else {
        echo " [=] Index 'idx_interview_app_date' already exists.\n";
    }

    // 3. Add index to companies.name
    $compIndexes = $db->query("SHOW INDEX FROM companies WHERE Key_name = 'idx_companies_name'")->fetchAll();
    if (empty($compIndexes)) {
        $db->exec("ALTER TABLE companies ADD INDEX idx_companies_name (name)");
        echo " [+] Added index 'idx_companies_name' to 'companies'.\n";
    } else {
        echo " [=] Index 'idx_companies_name' already exists.\n";
    }

    echo "Migration completed successfully.\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
