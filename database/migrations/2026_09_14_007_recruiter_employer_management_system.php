<?php
/**
 * Migration: 2026_09_14_007_recruiter_employer_management_system
 * 
 * Separates Recruiter Personal Profile, Company Profile, Legal Information,
 * and adds full employer management capabilities.
 */

return [
    'up' => function(PDO $db) {
        // 1. Recruiter Profiles table additions
        $rpCols = [
            'alternate_phone'       => "ALTER TABLE recruiter_profiles ADD COLUMN IF NOT EXISTS alternate_phone VARCHAR(20) NULL AFTER phone",
            'experience_years'      => "ALTER TABLE recruiter_profiles ADD COLUMN IF NOT EXISTS experience_years TINYINT UNSIGNED NULL DEFAULT 0 AFTER department",
            'hiring_responsibilities' => "ALTER TABLE recruiter_profiles ADD COLUMN IF NOT EXISTS hiring_responsibilities TEXT NULL AFTER experience_years",
            'hiring_specialties'    => "ALTER TABLE recruiter_profiles ADD COLUMN IF NOT EXISTS hiring_specialties TEXT NULL AFTER hiring_responsibilities",
            'preferred_roles'       => "ALTER TABLE recruiter_profiles ADD COLUMN IF NOT EXISTS preferred_roles TEXT NULL AFTER hiring_specialties",
            'industry_focus'        => "ALTER TABLE recruiter_profiles ADD COLUMN IF NOT EXISTS industry_focus VARCHAR(150) NULL AFTER preferred_roles",
            'bio'                   => "ALTER TABLE recruiter_profiles ADD COLUMN IF NOT EXISTS bio TEXT NULL AFTER industry_focus",
            'linkedin_url'          => "ALTER TABLE recruiter_profiles ADD COLUMN IF NOT EXISTS linkedin_url VARCHAR(255) NULL AFTER bio",
        ];

        foreach ($rpCols as $col => $sql) {
            try {
                $db->exec($sql);
            } catch (\Throwable $e) {
                error_log("Migration note (recruiter_profiles.{$col}): " . $e->getMessage());
            }
        }

        // 2. Companies table additions
        $compCols = [
            'legal_name'         => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS legal_name VARCHAR(255) NULL AFTER name",
            'company_type'       => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS company_type VARCHAR(50) NOT NULL DEFAULT 'company' AFTER legal_name",
            'official_email'     => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS official_email VARCHAR(150) NULL AFTER website",
            'phone'              => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS phone VARCHAR(20) NULL AFTER official_email",
            'cover_path'         => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS cover_path VARCHAR(255) NULL AFTER logo_path",
            'mission'            => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS mission TEXT NULL AFTER description",
            'culture'            => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS culture TEXT NULL AFTER mission",
            'benefits'           => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS benefits TEXT NULL AFTER culture",
            'headquarters'       => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS headquarters VARCHAR(255) NULL AFTER benefits",
            'gstin'              => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS gstin VARCHAR(15) NULL AFTER address",
            'pan'                => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS pan VARCHAR(10) NULL AFTER gstin",
            'cin'                => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS cin VARCHAR(21) NULL AFTER pan",
            'incorporation_date' => "ALTER TABLE companies ADD COLUMN IF NOT EXISTS incorporation_date DATE NULL AFTER cin",
        ];

        foreach ($compCols as $col => $sql) {
            try {
                $db->exec($sql);
            } catch (\Throwable $e) {
                error_log("Migration note (companies.{$col}): " . $e->getMessage());
            }
        }

        // 3. Update navigation menus for recruiter dashboard
        try {
            // Check if Recruiter Profile menu exists
            $stmt = $db->prepare("SELECT id FROM menus WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/profile' LIMIT 1");
            $stmt->execute();
            if (!$stmt->fetch()) {
                // Insert 'My Profile' menu item
                $ins = $db->prepare("
                    INSERT INTO menus (menu_group, label, link_path, icon_class, sort_order, is_active, created_at)
                    VALUES ('recruiter_dashboard', 'My Profile', '/recruiter/profile', 'fas fa-user-tie', 3, 1, NOW())
                ");
                $ins->execute();

                // Shift subsequent menus
                $db->exec("UPDATE menus SET sort_order = sort_order + 1 WHERE menu_group = 'recruiter_dashboard' AND link_path != '/recruiter/profile' AND sort_order >= 3");
                $db->exec("UPDATE menus SET sort_order = 3 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/profile'");
            }
        } catch (\Throwable $e) {
            error_log("Migration note (menus sync): " . $e->getMessage());
        }
    },

    'down' => function(PDO $db) {
        $db->exec("DELETE FROM menus WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/profile'");
    }
];
