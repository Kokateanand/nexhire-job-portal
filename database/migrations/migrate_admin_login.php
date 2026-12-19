<?php
/**
 * NexHire — Migration: Support Secure Admin Login URL Path
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "=== Migrating Admin Login Path Setting ===\n\n";

    // Seed admin_login_path
    $chk = $db->prepare("SELECT id FROM site_settings WHERE setting_key = 'admin_login_path' LIMIT 1");
    $chk->execute();
    if (!$chk->fetch()) {
        $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description) VALUES ('admin_login_path', 'admin-login', 'auth', 'text', 'Custom URL slug for administrator login. For security, admins can only log in through this path.')");
        echo "  ✅ Seeded setting: admin_login_path\n";
    } else {
        echo "  ⏭️  Setting admin_login_path already exists.\n";
    }

    echo "\n=== Migration Completed Successfully ===\n";
} catch (PDOException $e) {
    echo "\n❌ Migration Error: " . $e->getMessage() . "\n";
}
