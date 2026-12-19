<?php
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;
try {
    $db = getDB();
    
    // Seed ats_webhook_enabled
    $chk1 = $db->prepare("SELECT id FROM site_settings WHERE setting_key = 'ats_webhook_enabled' LIMIT 1");
    $chk1->execute();
    if (!$chk1->fetch()) {
        $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description) VALUES ('ats_webhook_enabled', '0', 'jobs', 'boolean', 'Enable or disable sending candidate applications to an external ATS webhook')");
        echo "Added setting: ats_webhook_enabled\n";
    }
    
    // Seed ats_webhook_url
    $chk2 = $db->prepare("SELECT id FROM site_settings WHERE setting_key = 'ats_webhook_url' LIMIT 1");
    $chk2->execute();
    if (!$chk2->fetch()) {
        $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description) VALUES ('ats_webhook_url', '', 'jobs', 'text', 'Webhook URL of the external ATS system (must accept JSON POST requests)')");
        echo "Added setting: ats_webhook_url\n";
    }
    
    echo "ATS settings initialized successfully!\n";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
