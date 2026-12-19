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
    
    // Add auto_renew
    try {
        $db->exec("ALTER TABLE `user_subscriptions` ADD COLUMN `auto_renew` TINYINT(1) NOT NULL DEFAULT 1");
        echo "✅ Column 'auto_renew' added successfully!\n";
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) {
            echo "ℹ️ Column 'auto_renew' already exists.\n";
        } else {
            throw $e;
        }
    }
    
    // Add cancel_reason
    try {
        $db->exec("ALTER TABLE `user_subscriptions` ADD COLUMN `cancel_reason` VARCHAR(255) DEFAULT NULL");
        echo "✅ Column 'cancel_reason' added successfully!\n";
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) {
            echo "ℹ️ Column 'cancel_reason' already exists.\n";
        } else {
            throw $e;
        }
    }
    
    // Add cancelled_at
    try {
        $db->exec("ALTER TABLE `user_subscriptions` ADD COLUMN `cancelled_at` DATETIME DEFAULT NULL");
        echo "✅ Column 'cancelled_at' added successfully!\n";
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) {
            echo "ℹ️ Column 'cancelled_at' already exists.\n";
        } else {
            throw $e;
        }
    }
    
    // Add refund_requested
    try {
        $db->exec("ALTER TABLE `user_subscriptions` ADD COLUMN `refund_requested` TINYINT(1) NOT NULL DEFAULT 0");
        echo "✅ Column 'refund_requested' added successfully!\n";
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) {
            echo "ℹ️ Column 'refund_requested' already exists.\n";
        } else {
            throw $e;
        }
    }
    
    // Add refund_status
    try {
        $db->exec("ALTER TABLE `user_subscriptions` ADD COLUMN `refund_status` ENUM('none', 'requested', 'refunded', 'rejected') NOT NULL DEFAULT 'none'");
        echo "✅ Column 'refund_status' added successfully!\n";
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) {
            echo "ℹ️ Column 'refund_status' already exists.\n";
        } else {
            throw $e;
        }
    }
    // Add account_type to recruiter_profiles
    try {
        $db->exec("ALTER TABLE `recruiter_profiles` ADD COLUMN `account_type` VARCHAR(50) NOT NULL DEFAULT 'company'");
        echo "✅ Column 'account_type' added to recruiter_profiles successfully!\n";
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) {
            echo "ℹ️ Column 'account_type' already exists on recruiter_profiles.\n";
        } else {
            throw $e;
        }
    }

    // Add hiring_for to recruiter_profiles
    try {
        $db->exec("ALTER TABLE `recruiter_profiles` ADD COLUMN `hiring_for` VARCHAR(50) DEFAULT NULL");
        echo "✅ Column 'hiring_for' added to recruiter_profiles successfully!\n";
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) {
            echo "ℹ️ Column 'hiring_for' already exists on recruiter_profiles.\n";
        } else {
            throw $e;
        }
    }
    
    echo "✅ Migration completed successfully!\n";
} catch (Exception $e) {
    echo "❌ Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
