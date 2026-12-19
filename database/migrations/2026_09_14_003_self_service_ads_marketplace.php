<?php
/**
 * Migration: 2026_09_14_003_self_service_ads_marketplace
 * 
 * Creates tables for the NexHire Self-Service Ads & Featured Placement Marketplace:
 * - ad_placements: Placement types and max_concurrent slot inventory
 * - ad_packages: Duration packages and pricing per placement
 * - ad_bookings: Promotion bookings, atomic soft-holds, review states, analytics counts
 * - ad_blocked_dates: Admin blackout dates per placement
 * - ad_analytics_daily: Daily impressions and clicks breakdown per campaign
 */

return [
    'up' => function(PDO $db) {
        // 1. ad_placements table
        $db->exec("CREATE TABLE IF NOT EXISTS `ad_placements` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `slug` VARCHAR(50) NOT NULL UNIQUE,
            `name` VARCHAR(100) NOT NULL,
            `description` TEXT NULL,
            `max_concurrent` INT UNSIGNED NOT NULL DEFAULT 4,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // 2. ad_packages table
        $db->exec("CREATE TABLE IF NOT EXISTS `ad_packages` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `placement_id` INT UNSIGNED NULL,
            `name` VARCHAR(100) NOT NULL,
            `duration_days` INT UNSIGNED NOT NULL,
            `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_ad_packages_placement` (`placement_id`, `is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // 3. ad_bookings table
        $db->exec("CREATE TABLE IF NOT EXISTS `ad_bookings` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `booking_reference` VARCHAR(50) NOT NULL UNIQUE,
            `placement_id` INT UNSIGNED NOT NULL,
            `user_id` INT UNSIGNED NOT NULL,
            `promoted_type` ENUM('job', 'candidate_profile', 'house_ad') NOT NULL DEFAULT 'job',
            `promoted_id` INT UNSIGNED NOT NULL,
            `package_id` INT UNSIGNED NULL,
            `start_date` DATE NOT NULL,
            `end_date` DATE NOT NULL,
            `status` ENUM('cart', 'payment_pending', 'paid_pending_review', 'active', 'completed', 'rejected_refunded', 'cancelled', 'expired') NOT NULL DEFAULT 'cart',
            `price_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `gst_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `payment_id` INT UNSIGNED NULL,
            `hold_expires_at` DATETIME NULL,
            `impressions_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `clicks_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `rejection_reason` TEXT NULL,
            `admin_notes` TEXT NULL,
            `reviewed_by` INT UNSIGNED NULL,
            `reviewed_at` DATETIME NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_ad_bookings_lookup` (`placement_id`, `start_date`, `end_date`, `status`),
            INDEX `idx_ad_bookings_user` (`user_id`, `status`),
            INDEX `idx_ad_bookings_promoted` (`promoted_type`, `promoted_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // 4. ad_blocked_dates table
        $db->exec("CREATE TABLE IF NOT EXISTS `ad_blocked_dates` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `placement_id` INT UNSIGNED NOT NULL,
            `start_date` DATE NOT NULL,
            `end_date` DATE NOT NULL,
            `reason` VARCHAR(255) NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_ad_blocked_dates` (`placement_id`, `start_date`, `end_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // 5. ad_analytics_daily table
        $db->exec("CREATE TABLE IF NOT EXISTS `ad_analytics_daily` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `booking_id` INT UNSIGNED NOT NULL,
            `date` DATE NOT NULL,
            `impressions` INT UNSIGNED NOT NULL DEFAULT 0,
            `clicks` INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY `uk_booking_date` (`booking_id`, `date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // 6. Seed Default Placements
        $placements = [
            ['homepage_featured', 'Homepage Featured Strip', 'Premium carousel spotlight on the homepage above normal listings', 4],
            ['search_top_pin', 'Top of Search Pinned Position', 'Pinned above all general search results on job search pages', 3],
            ['sidebar_banner', 'Sidebar Banner Showcase', 'High-visibility visual card in job details and browsing sidebars', 6],
            ['candidate_boost', 'Featured Candidate Profile', 'Premium candidate placement in employer talent searches', 5],
        ];

        $stmt = $db->prepare("INSERT INTO `ad_placements` (`slug`, `name`, `description`, `max_concurrent`) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `max_concurrent` = VALUES(`max_concurrent`)");
        foreach ($placements as $p) {
            $stmt->execute($p);
        }

        // 7. Seed Default Packages
        $packages = [
            ['3-Day Quick Boost', 3, 499.00],
            ['6-Day Momentum', 6, 899.00],
            ['15-Day Spotlight', 15, 1999.00],
            ['30-Day Dominance', 30, 3499.00],
        ];

        $pkgStmt = $db->prepare("INSERT INTO `ad_packages` (`name`, `duration_days`, `price`, `is_active`) 
            SELECT ?, ?, ?, 1 FROM DUAL 
            WHERE NOT EXISTS (SELECT 1 FROM `ad_packages` WHERE `name` = ?)");
        foreach ($packages as $pkg) {
            $pkgStmt->execute([$pkg[0], $pkg[1], $pkg[2], $pkg[0]]);
        }
    }
];
