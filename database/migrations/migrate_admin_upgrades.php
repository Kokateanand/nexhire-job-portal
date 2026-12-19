<?php
/**
 * NexHire - Migration for Admin Features, Coupons, Trials, and Refunds
 */
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;
$db = getDB();

$migrations = [
    // Create coupons table
    "CREATE TABLE IF NOT EXISTS coupons (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(50) NOT NULL UNIQUE,
        discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
        max_uses INT UNSIGNED DEFAULT NULL,
        used_count INT UNSIGNED NOT NULL DEFAULT 0,
        expires_at DATETIME DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    // Add columns to payments
    "ALTER TABLE payments ADD COLUMN IF NOT EXISTS refunded_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00",
    "ALTER TABLE payments ADD COLUMN IF NOT EXISTS coupon_code VARCHAR(50) DEFAULT NULL",
    "ALTER TABLE payments ADD COLUMN IF NOT EXISTS discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00",

    // Add columns to user_subscriptions
    "ALTER TABLE user_subscriptions ADD COLUMN IF NOT EXISTS is_trial TINYINT(1) NOT NULL DEFAULT 0",

    // Seed default coupons
    "INSERT IGNORE INTO coupons (code, discount_percent, max_uses, used_count, expires_at, is_active) VALUES
     ('LAUNCH50', 50.00, 100, 0, DATE_ADD(NOW(), INTERVAL 30 DAY), 1),
     ('WELCOME10', 10.00, 500, 0, DATE_ADD(NOW(), INTERVAL 90 DAY), 1),
     ('TRIAL100', 100.00, 10, 0, DATE_ADD(NOW(), INTERVAL 15 DAY), 1)"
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
        if (str_contains($msg, 'Duplicate column') || str_contains($msg, 'already exists')) {
            echo "⏭️  Skip (already exists): " . substr($sql, 0, 70) . "...\n";
            $success++;
        } else {
            $errors[] = $msg;
            echo "❌ ERROR: $msg\n";
        }
    }
}

echo "\nDone: $success succeeded, " . count($errors) . " errors.\n";
