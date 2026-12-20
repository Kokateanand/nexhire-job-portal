<?php
/**
 * NexHire - Subscription Management Fields Migration
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== Migrating Subscription Management Fields ===\n";

    $colDefs = [
        ['user_subscriptions', 'auto_renew', "ALTER TABLE `user_subscriptions` ADD COLUMN `auto_renew` TINYINT(1) NOT NULL DEFAULT 1"],
        ['user_subscriptions', 'cancel_reason', "ALTER TABLE `user_subscriptions` ADD COLUMN `cancel_reason` VARCHAR(255) DEFAULT NULL"],
        ['user_subscriptions', 'cancelled_at', "ALTER TABLE `user_subscriptions` ADD COLUMN `cancelled_at` DATETIME DEFAULT NULL"],
        ['user_subscriptions', 'refund_requested', "ALTER TABLE `user_subscriptions` ADD COLUMN `refund_requested` TINYINT(1) NOT NULL DEFAULT 0"],
        ['user_subscriptions', 'refund_status', "ALTER TABLE `user_subscriptions` ADD COLUMN `refund_status` ENUM('none', 'requested', 'refunded', 'rejected') NOT NULL DEFAULT 'none'"],
        ['recruiter_profiles', 'account_type', "ALTER TABLE `recruiter_profiles` ADD COLUMN `account_type` VARCHAR(50) NOT NULL DEFAULT 'company'"],
        ['recruiter_profiles', 'hiring_for', "ALTER TABLE `recruiter_profiles` ADD COLUMN `hiring_for` VARCHAR(50) DEFAULT NULL"],
    ];

    foreach ($colDefs as [$tbl, $col, $ddl]) {
        $stmt = $db->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
        $stmt->execute([$tbl, $col]);
        $exists = (bool)$stmt->fetchColumn();
        $stmt->closeCursor();
        if (!$exists) {
            $db->exec($ddl);
            echo "Column '{$col}' added to {$tbl} successfully!\n";
        } else {
            echo "Column '{$col}' already exists on {$tbl}.\n";
        }
    }

    echo "Migration completed successfully!\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    throw $e;
}
