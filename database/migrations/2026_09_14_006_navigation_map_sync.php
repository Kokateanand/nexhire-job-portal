<?php
/**
 * Migration: 2026_09_14_006_navigation_map_sync
 * 
 * Synchronizes navigation menus with the accessibility map, un-orphaning deep features
 * across Seeker, Recruiter, and Admin dashboards in the `menus` table.
 */

return [
    'up' => function(PDO $db) {
        // Clean legacy section placeholders in seeker and recruiter groups
        $db->exec("DELETE FROM menus WHERE link_path LIKE '#section:%' AND menu_group IN ('seeker_dashboard', 'recruiter_dashboard')");

        $syncMenus = [
            // GROUP: seeker_dashboard
            ['seeker_dashboard', 'Main', '#section:Main', '', 1],
            ['seeker_dashboard', 'Dashboard', '/seeker/dashboard', 'fas fa-th-large', 2],
            ['seeker_dashboard', 'My Profile', '/seeker/profile', 'fas fa-user', 3],
            ['seeker_dashboard', 'Find Jobs', '/jobs', 'fas fa-search', 4],
            ['seeker_dashboard', 'Companies', '/companies', 'fas fa-building', 5],

            ['seeker_dashboard', 'AI Career Suite', '#section:AI Career Suite', '', 6],
            ['seeker_dashboard', 'Boost My Profile', '/seeker/boost-profile', 'fas fa-bolt', 7],
            ['seeker_dashboard', 'AI Tools Suite', '/seeker/ai-tools', 'fas fa-wand-magic-sparkles', 8],
            ['seeker_dashboard', 'AI Resume Tailor', '/seeker/ai-tailor-wizard', 'fas fa-magic', 9],
            ['seeker_dashboard', 'ATS Resume Builder', '/seeker/resume-builder', 'fas fa-file-invoice', 10],
            ['seeker_dashboard', 'Skill Assessments', '/seeker/assessments', 'fas fa-graduation-cap', 11],

            ['seeker_dashboard', 'Activity & Pipeline', '#section:Activity & Pipeline', '', 12],
            ['seeker_dashboard', 'My Applications', '/seeker/applications', 'fas fa-paper-plane', 13],
            ['seeker_dashboard', 'My Interviews', '/seeker/interviews', 'fas fa-video', 14],
            ['seeker_dashboard', 'Saved Jobs', '/seeker/saved-jobs', 'fas fa-heart', 15],
            ['seeker_dashboard', 'Job Alerts', '/seeker/job-alerts', 'fas fa-bell', 16],
            ['seeker_dashboard', 'Profile Insights', '/seeker/profile-views', 'fas fa-eye', 17],
            ['seeker_dashboard', 'Job Preferences & Alerts', '/seeker/preferences', 'fas fa-sliders-h', 18],
            ['seeker_dashboard', 'Messages', '/messages', 'fas fa-comments', 19],
            ['seeker_dashboard', 'Notifications', '/notifications', 'fas fa-bell', 20],

            ['seeker_dashboard', 'Account & Privacy', '#section:Account & Privacy', '', 21],
            ['seeker_dashboard', 'Settings', '/seeker/settings', 'fas fa-cog', 22],
            ['seeker_dashboard', 'Blocked Companies', '/seeker/blocked-companies', 'fas fa-ban', 23],
            ['seeker_dashboard', 'My Fraud Reports', '/seeker/fraud-reports', 'fas fa-shield-virus', 24],

            // GROUP: recruiter_dashboard
            ['recruiter_dashboard', 'Main', '#section:Main', '', 1],
            ['recruiter_dashboard', 'Dashboard', '/recruiter/dashboard', 'fas fa-th-large', 2],
            ['recruiter_dashboard', 'Company Profile', '/recruiter/company', 'fas fa-building', 3],
            ['recruiter_dashboard', 'KYC Verification', '/recruiter/approval', 'fas fa-id-card', 4],

            ['recruiter_dashboard', 'Jobs', '#section:Jobs', '', 5],
            ['recruiter_dashboard', 'Post a Job', '/recruiter/jobs/create', 'fas fa-plus-circle', 6],
            ['recruiter_dashboard', 'Manage Jobs', '/recruiter/jobs', 'fas fa-briefcase', 7],

            ['recruiter_dashboard', 'Talent & Pipeline', '#section:Talent & Pipeline', '', 8],
            ['recruiter_dashboard', 'Talent Search', '/recruiter/talent-search', 'fas fa-users', 9],
            ['recruiter_dashboard', 'Interviews Hub', '/recruiter/interviews', 'fas fa-video', 10],
            ['recruiter_dashboard', 'Analytics', '/recruiter/analytics', 'fas fa-chart-line', 11],
            ['recruiter_dashboard', 'Messages', '/messages', 'fas fa-comments', 12],

            ['recruiter_dashboard', 'Monetization', '#section:Monetization', '', 13],
            ['recruiter_dashboard', 'Upgrade Pricing Plans', '/recruiter/plans', 'fas fa-credit-card', 14],
            ['recruiter_dashboard', 'Promote / Ads', '/recruiter/ads', 'fas fa-bullhorn', 15],
            ['recruiter_dashboard', 'Billing & Invoices', '/recruiter/billing', 'fas fa-file-invoice-dollar', 16],

            ['recruiter_dashboard', 'Activity & Account', '#section:Activity & Account', '', 17],
            ['recruiter_dashboard', 'Notifications', '/notifications', 'fas fa-bell', 18],
            ['recruiter_dashboard', 'Settings', '/recruiter/settings', 'fas fa-cog', 19],

            // GROUP: public_footer_seekers
            ['public_footer_seekers', 'Free Career Tools', '/tools', 'fas fa-toolbox', 9]
        ];

        $stmt = $db->prepare("
            INSERT INTO menus (menu_group, label, link_path, icon_class, sort_order, is_active)
            VALUES (?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                label = VALUES(label),
                icon_class = VALUES(icon_class),
                sort_order = VALUES(sort_order),
                is_active = 1
        ");

        foreach ($syncMenus as $m) {
            $stmt->execute([$m[0], $m[1], $m[2], $m[3], $m[4]]);
        }
    },

    'down' => function(PDO $db) {
        $db->exec("DELETE FROM menus WHERE link_path IN ('/seeker/interviews', '/recruiter/interviews', '/seeker/fraud-reports')");
    }
];
