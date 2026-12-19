<?php
/**
 * Migration: 2026_09_14_004_advertising_marketplace_complete
 * 
 * Expands advertising schema for production-ready multi-placement,
 * targeting, creative uploads, anti-fraud tracking, and emergency kill switches.
 */

return [
    'up' => function(PDO $db) {
        // 1. Extend ad_placements
        $placementCols = $db->query("SHOW COLUMNS FROM `ad_placements`")->fetchAll(PDO::FETCH_COLUMN);
        
        if (!in_array('page_module', $placementCols, true)) {
            $db->exec("ALTER TABLE `ad_placements` ADD COLUMN `page_module` VARCHAR(50) NOT NULL DEFAULT 'general' AFTER `name`");
        }
        if (!in_array('position', $placementCols, true)) {
            $db->exec("ALTER TABLE `ad_placements` ADD COLUMN `position` VARCHAR(50) NOT NULL DEFAULT 'top' AFTER `page_module`");
        }
        if (!in_array('desktop_dimensions', $placementCols, true)) {
            $db->exec("ALTER TABLE `ad_placements` ADD COLUMN `desktop_dimensions` VARCHAR(50) NOT NULL DEFAULT '1200x300' AFTER `position`");
        }
        if (!in_array('mobile_dimensions', $placementCols, true)) {
            $db->exec("ALTER TABLE `ad_placements` ADD COLUMN `mobile_dimensions` VARCHAR(50) NOT NULL DEFAULT '600x300' AFTER `desktop_dimensions`");
        }
        if (!in_array('priority', $placementCols, true)) {
            $db->exec("ALTER TABLE `ad_placements` ADD COLUMN `priority` INT UNSIGNED NOT NULL DEFAULT 50 AFTER `max_concurrent`");
        }
        if (!in_array('allowed_ad_types', $placementCols, true)) {
            $db->exec("ALTER TABLE `ad_placements` ADD COLUMN `allowed_ad_types` VARCHAR(255) NOT NULL DEFAULT 'sponsored_job,banner_image,company_spotlight,candidate_profile' AFTER `priority`");
        }
        if (!in_array('fallback_type', $placementCols, true)) {
            $db->exec("ALTER TABLE `ad_placements` ADD COLUMN `fallback_type` VARCHAR(50) NOT NULL DEFAULT 'house_ad' AFTER `allowed_ad_types`");
        }

        // Seed additional placements
        $stmtCheck = $db->prepare("SELECT COUNT(*) FROM `ad_placements` WHERE `slug` = ?");
        
        $newPlacements = [
            [
                'slug' => 'home_middle_banner',
                'name' => 'Homepage In-Feed Banner',
                'description' => 'High-impact display banner in the center of the homepage',
                'max_concurrent' => 4,
                'page_module' => 'home',
                'position' => 'middle',
                'desktop' => '1200x250',
                'mobile' => '600x250',
            ],
            [
                'slug' => 'job_listing_banner',
                'name' => 'Job Search In-Feed Banner',
                'description' => 'Interstitial banner between job search cards',
                'max_concurrent' => 4,
                'page_module' => 'jobs_search',
                'position' => 'middle',
                'desktop' => '728x90',
                'mobile' => '320x100',
            ]
        ];

        $stmtIns = $db->prepare("
            INSERT INTO `ad_placements` (`slug`, `name`, `page_module`, `position`, `desktop_dimensions`, `mobile_dimensions`, `description`, `max_concurrent`, `is_active`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
        ");

        foreach ($newPlacements as $p) {
            $stmtCheck->execute([$p['slug']]);
            if ((int)$stmtCheck->fetchColumn() === 0) {
                $stmtIns->execute([
                    $p['slug'], $p['name'], $p['page_module'], $p['position'],
                    $p['desktop'], $p['mobile'], $p['description'], $p['max_concurrent']
                ]);
            }
        }

        // 2. Extend ad_packages
        $pkgCols = $db->query("SHOW COLUMNS FROM `ad_packages`")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('ad_type', $pkgCols, true)) {
            $db->exec("ALTER TABLE `ad_packages` ADD COLUMN `ad_type` VARCHAR(50) NULL DEFAULT 'all' AFTER `placement_id`");
        }
        if (!in_array('included_impressions', $pkgCols, true)) {
            $db->exec("ALTER TABLE `ad_packages` ADD COLUMN `included_impressions` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `duration_days`");
        }
        if (!in_array('included_clicks', $pkgCols, true)) {
            $db->exec("ALTER TABLE `ad_packages` ADD COLUMN `included_clicks` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `included_impressions`");
        }
        if (!in_array('priority', $pkgCols, true)) {
            $db->exec("ALTER TABLE `ad_packages` ADD COLUMN `priority` INT UNSIGNED NOT NULL DEFAULT 10 AFTER `price`");
        }

        // 3. Extend ad_bookings
        $bookingCols = $db->query("SHOW COLUMNS FROM `ad_bookings`")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('campaign_name', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `campaign_name` VARCHAR(150) NULL AFTER `user_id`");
        }
        if (!in_array('campaign_objective', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `campaign_objective` VARCHAR(50) NOT NULL DEFAULT 'JOB_APPLICATIONS' AFTER `campaign_name`");
        }
        if (!in_array('ad_type', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `ad_type` VARCHAR(50) NOT NULL DEFAULT 'sponsored_job' AFTER `campaign_objective`");
        }
        if (!in_array('headline', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `headline` VARCHAR(200) NULL AFTER `ad_type`");
        }
        if (!in_array('description_text', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `description_text` TEXT NULL AFTER `headline`");
        }
        if (!in_array('creative_path', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `creative_path` VARCHAR(255) NULL AFTER `description_text`");
        }
        if (!in_array('destination_url', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `destination_url` VARCHAR(500) NULL AFTER `creative_path`");
        }
        if (!in_array('target_locations', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `target_locations` TEXT NULL AFTER `destination_url`");
        }
        if (!in_array('target_categories', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `target_categories` TEXT NULL AFTER `target_locations`");
        }
        if (!in_array('target_devices', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `target_devices` VARCHAR(100) NOT NULL DEFAULT 'all' AFTER `target_categories`");
        }
        if (!in_array('unique_impressions_count', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `unique_impressions_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `impressions_count`");
        }
        if (!in_array('unique_clicks_count', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `unique_clicks_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `clicks_count`");
        }
        if (!in_array('is_paused', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `is_paused` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`");
        }
        if (!in_array('terms_accepted_at', $bookingCols, true)) {
            $db->exec("ALTER TABLE `ad_bookings` ADD COLUMN `terms_accepted_at` DATETIME NULL AFTER `is_paused`");
        }
        $db->exec("ALTER TABLE `ad_bookings` MODIFY COLUMN `promoted_type` VARCHAR(50) NOT NULL DEFAULT 'job'");
        $db->exec("ALTER TABLE `ad_bookings` MODIFY COLUMN `status` VARCHAR(50) NOT NULL DEFAULT 'cart'");

        // 4. Seed Settings in site_settings if missing
        $stmtSettingCheck = $db->prepare("SELECT COUNT(*) FROM `site_settings` WHERE `setting_key` = ?");
        $stmtSettingIns = $db->prepare("
            INSERT INTO `site_settings` (`setting_key`, `setting_value`, `setting_group`, `setting_type`, `description`, `updated_at`)
            VALUES (?, ?, 'ads', 'boolean', ?, NOW())
        ");

        $defaultSettings = [
            'advertising_enabled' => ['1', 'Emergency global kill-switch for all paid advertising placements'],
            'jobseeker_ads_enabled' => ['1', 'Controls whether eligible job seekers can purchase profile boost promotions'],
            'ad_auto_approval_enabled' => ['1', 'Allows fast-track auto-approval for KYC-verified companies with zero open fraud reports']
        ];

        foreach ($defaultSettings as $k => $info) {
            $stmtSettingCheck->execute([$k]);
            if ((int)$stmtSettingCheck->fetchColumn() === 0) {
                $stmtSettingIns->execute([$k, $info[0], $info[1]]);
            }
        }
    },

    'down' => function(PDO $db) {
        // Safe rollback
    }
];
