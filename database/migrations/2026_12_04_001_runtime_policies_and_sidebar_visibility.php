<?php
/**
 * NexHire - Migration: 2026_12_04_001_runtime_policies_and_sidebar_visibility
 * Adds menus.visibility_scope, users.admin_tier, users.admin_scope_json,
 * users.sidebar_hidden_links, and seeds default runtime policy settings.
 */

return [
    'up' => function (PDO $db) {
        // 1. Add visibility_scope column to menus
        $menuCol = $db->query("SHOW COLUMNS FROM `menus` LIKE 'visibility_scope'")->fetch();
        if (!$menuCol) {
            $db->exec("ALTER TABLE `menus` ADD COLUMN `visibility_scope` VARCHAR(50) NOT NULL DEFAULT 'all' AFTER `is_active`");
        }

        // 2. Add admin_tier, admin_scope_json, and sidebar_hidden_links columns to users
        $userColsToAdd = [
            'admin_tier'           => "ALTER TABLE `users` ADD COLUMN `admin_tier` VARCHAR(40) NULL DEFAULT NULL AFTER `preferred_language`",
            'admin_scope_json'     => "ALTER TABLE `users` ADD COLUMN `admin_scope_json` TEXT NULL DEFAULT NULL AFTER `admin_tier`",
            'sidebar_hidden_links' => "ALTER TABLE `users` ADD COLUMN `sidebar_hidden_links` TEXT NULL DEFAULT NULL AFTER `admin_scope_json`",
        ];
        foreach ($userColsToAdd as $col => $sql) {
            $exists = $db->query("SHOW COLUMNS FROM `users` LIKE " . $db->quote($col))->fetch();
            if (!$exists) {
                $db->exec($sql);
            }
        }

        // 3. Seed default runtime policy & visibility settings (idempotent)
        $defaults = [
            ['site_timezone', 'Asia/Kolkata', 'general', 'text', 'Default portal timezone (PHP DateTimeZone identifier)'],
            ['items_per_page', '6', 'general', 'number', 'Public listings pagination limit per page'],
            ['admin_items_per_page', '20', 'general', 'number', 'Admin management table rows per page'],
            ['max_login_attempts', '5', 'security', 'number', 'Failed login attempts allowed before temporary lockout'],
            ['lockout_duration_minutes', '15', 'security', 'number', 'Lockout window duration in minutes'],
            ['otp_expiry_minutes', '10', 'security', 'number', 'Verification OTP lifespan in minutes'],
            ['session_timeout_minutes', '120', 'security', 'number', 'Authenticated session idle timeout in minutes'],
            ['remember_me_days', '30', 'security', 'number', 'Persistent Remember-Me cookie duration in days'],
            ['allowed_upload_extensions', 'pdf,doc,docx,jpg,jpeg,png,webp', 'security', 'text', 'Comma-separated permitted file upload extensions'],
            ['max_resume_mb', '5', 'security', 'number', 'Maximum resume upload size in MB (capped by PHP ini)'],
            ['max_image_mb', '2', 'security', 'number', 'Maximum image/avatar/logo upload size in MB (capped by PHP ini)'],
            ['max_doc_mb', '5', 'security', 'number', 'Maximum KYC/proof document upload size in MB (capped by PHP ini)'],
            ['ai_rate_limit_per_min', '10', 'ai_suite', 'number', 'Max AI career tool requests allowed per user per minute'],
            ['chatbot_rate_limit_per_min', '30', 'ai_suite', 'number', 'Max AI chatbot requests allowed per user/IP per minute'],
            ['role_sidebar_hidden_jobseeker', '[]', 'modules', 'textarea', 'JSON array of sidebar paths hidden globally for Job Seekers'],
            ['role_sidebar_hidden_recruiter', '[]', 'modules', 'textarea', 'JSON array of sidebar paths hidden globally for Recruiters'],
        ];

        $stmt = $db->prepare("
            INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`, `setting_group`, `setting_type`, `description`)
            VALUES (?, ?, ?, ?, ?)
        ");
        foreach ($defaults as $row) {
            $stmt->execute($row);
        }

        if (class_exists('Cache')) {
            Cache::forget('site_settings_all');
        }
    },

    'down' => function (PDO $db) {
        try {
            $menuCol = $db->query("SHOW COLUMNS FROM `menus` LIKE 'visibility_scope'")->fetch();
            if ($menuCol) {
                $db->exec("ALTER TABLE `menus` DROP COLUMN `visibility_scope`");
            }
        } catch (\Throwable $e) {
            error_log('[migration 2026_12_04_001] Rollback menus column drop note: ' . $e->getMessage());
        }

        foreach (['sidebar_hidden_links', 'admin_scope_json', 'admin_tier'] as $col) {
            try {
                $exists = $db->query("SHOW COLUMNS FROM `users` LIKE " . $db->quote($col))->fetch();
                if ($exists) {
                    $db->exec("ALTER TABLE `users` DROP COLUMN `{$col}`");
                }
            } catch (\Throwable $e) {
                error_log("[migration 2026_12_04_001] Rollback users column {$col} note: " . $e->getMessage());
            }
        }
    }
];
