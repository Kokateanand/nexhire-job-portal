<?php
require_once __DIR__ . '/../../app/Config/database.php';

try {
    $db = getDB();
    $cols = $db->query("SHOW COLUMNS FROM jobseeker_profiles LIKE 'notification_preferences'")->fetchAll();
    if (empty($cols)) {
        $db->exec("ALTER TABLE jobseeker_profiles ADD COLUMN notification_preferences JSON DEFAULT NULL AFTER preferred_job_type");
        echo "Successfully added notification_preferences column to jobseeker_profiles.\n";
    } else {
        echo "notification_preferences column already exists in jobseeker_profiles.\n";
    }
} catch (Exception $e) {
    echo "Migration error: " . $e->getMessage() . "\n";
    exit(1);
}
