<?php
/**
 * NexHire - Migration for Dynamic Navigation Menus
 * Creates the menus table and seeds all default navigation links.
 */
if (!function_exists('getDB')) {
    $dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
    if (file_exists($dbConfig)) {
        require_once $dbConfig;
    } else {
        die("❌ Error: Database config file could not be located.\n");
    }
}
$db = getDB();

try {
    // 1. Create menus table
    $db->exec("CREATE TABLE IF NOT EXISTS menus (
        id INT AUTO_INCREMENT PRIMARY KEY,
        menu_group VARCHAR(50) NOT NULL,
        label VARCHAR(255) NOT NULL,
        link_path VARCHAR(255) NOT NULL,
        icon_class VARCHAR(100) DEFAULT '',
        sort_order INT DEFAULT 0,
        is_active TINYINT DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_group_label_path (menu_group, label, link_path),
        KEY idx_group (menu_group),
        KEY idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "✅ Table 'menus' created or verified successfully.\n";

    // 2. Deduplicate existing records if there are duplicates from previous runs
    $db->exec("DELETE m1 FROM menus m1
              INNER JOIN menus m2 ON m1.menu_group = m2.menu_group 
              AND m1.label = m2.label 
              AND m1.link_path = m2.link_path 
              AND m1.id > m2.id");
    echo "✅ Existing duplicate menu items cleared.\n";

    // 3. Ensure unique index is added in case table already existed
    try {
        $db->exec("ALTER TABLE menus ADD UNIQUE KEY uk_group_label_path (menu_group, label, link_path)");
        echo "✅ Added unique constraint uk_group_label_path to table 'menus'.\n";
    } catch (PDOException $e) {
        error_log('[migrate_dynamic_menus] uk_group_label_path check: ' . $e->getMessage());
    }

    $menus = [
        // GROUP: public_header
        ['public_header', 'Home', '/', '', 1],
        ['public_header', 'Jobs', '/jobs', '', 2],
        ['public_header', 'Companies', '/companies', '', 3],
        ['public_header', 'Community', '/communities', '', 4],
        ['public_header', 'Tools', '/tools', '', 5],
        ['public_header', 'About Us', '/about', '', 6],
        ['public_header', 'Contact', '/contact', '', 7],

        // GROUP: public_footer_seekers
        ['public_footer_seekers', 'Browse Jobs', '/jobs', '', 1],
        ['public_footer_seekers', '🏛️ Govt / Sarkari Jobs', '/govt-jobs', '', 2],
        ['public_footer_seekers', '🎓 Internships', '/internships', '', 3],
        ['public_footer_seekers', '🏠 Remote Jobs', '/jobs?work_type=remote', '', 4],
        ['public_footer_seekers', '💰 Salary Insights', '/salary-insights', '', 5],
        ['public_footer_seekers', '🔔 Job Alerts', '/seeker/job-alerts', '', 6],
        ['public_footer_seekers', 'Create Account', '/register', '', 7],
        ['public_footer_seekers', 'Career Blogs', '/blogs', '', 8],

        // GROUP: public_footer_employers
        ['public_footer_employers', 'Post a Job', '/recruiter/jobs/create', '', 1],
        ['public_footer_employers', 'Browse Companies', '/companies', '', 2],
        ['public_footer_employers', 'Talent Search', '/recruiter/talent-search', '', 3],
        ['public_footer_employers', 'Analytics', '/recruiter/analytics', '', 4],
        ['public_footer_employers', 'Pricing', '/recruiter/plans', '', 5],

        // GROUP: public_footer_company
        ['public_footer_company', 'About Us', '/about', '', 1],
        ['public_footer_company', 'Contact', '/contact', '', 2],
        ['public_footer_company', 'Blogs', '/blogs', '', 3],
        ['public_footer_company', 'FAQs', '/faqs', '', 4],

        // GROUP: seeker_dashboard
        ['seeker_dashboard', 'Main', '#section:Main', '', 1],
        ['seeker_dashboard', 'Dashboard', '/seeker/dashboard', 'fas fa-th-large', 2],
        ['seeker_dashboard', 'My Profile', '/seeker/profile', 'fas fa-user', 3],
        ['seeker_dashboard', 'Find Jobs', '/jobs', 'fas fa-search', 4],
        ['seeker_dashboard', 'Companies', '/companies', 'fas fa-building', 5],
        ['seeker_dashboard', 'AI Career Suite', '#section:AI Career Suite', '', 6],
        ['seeker_dashboard', 'AI Tools Suite', '/seeker/ai-tools', 'fas fa-wand-magic-sparkles', 7],
        ['seeker_dashboard', 'AI Resume Tailor', '/seeker/ai-tailor-wizard', 'fas fa-magic', 8],
        ['seeker_dashboard', 'ATS Resume Builder', '/seeker/resume-builder', 'fas fa-file-invoice', 9],
        ['seeker_dashboard', 'Skill Assessments', '/seeker/assessments', 'fas fa-graduation-cap', 10],
        ['seeker_dashboard', 'Activity', '#section:Activity', '', 11],
        ['seeker_dashboard', 'My Applications', '/seeker/applications', 'fas fa-file-alt', 12],
        ['seeker_dashboard', 'Saved Jobs', '/seeker/saved-jobs', 'fas fa-heart', 13],
        ['seeker_dashboard', 'Job Alerts', '/seeker/job-alerts', 'fas fa-bell', 14],
        ['seeker_dashboard', 'Job Preferences & Alerts', '/seeker/preferences', 'fas fa-sliders-h', 15],
        ['seeker_dashboard', 'Messages', '/messages', 'fas fa-comments', 16],
        ['seeker_dashboard', 'Notifications', '/notifications', 'fas fa-bell', 17],
        ['seeker_dashboard', 'Account', '#section:Account', '', 18],
        ['seeker_dashboard', 'Settings', '/seeker/settings', 'fas fa-cog', 19],
        ['seeker_dashboard', 'Blocked Companies', '/seeker/blocked-companies', 'fas fa-ban', 20],

        // GROUP: recruiter_dashboard
        ['recruiter_dashboard', 'Main', '#section:Main', '', 1],
        ['recruiter_dashboard', 'Dashboard', '/recruiter/dashboard', 'fas fa-th-large', 2],
        ['recruiter_dashboard', 'Company Profile', '/recruiter/company', 'fas fa-building', 3],
        ['recruiter_dashboard', 'Jobs', '#section:Jobs', '', 4],
        ['recruiter_dashboard', 'Post a Job', '/recruiter/jobs/create', 'fas fa-plus-circle', 5],
        ['recruiter_dashboard', 'Manage Jobs', '/recruiter/jobs', 'fas fa-briefcase', 6],
        ['recruiter_dashboard', 'Talent & Analytics', '#section:Talent & Analytics', '', 7],
        ['recruiter_dashboard', 'Talent Search', '/recruiter/talent-search', 'fas fa-users', 8],
        ['recruiter_dashboard', 'Analytics', '/recruiter/analytics', 'fas fa-chart-line', 9],
        ['recruiter_dashboard', 'Messages', '/messages', 'fas fa-comments', 10],
        ['recruiter_dashboard', 'Monetization', '#section:Monetization', '', 11],
        ['recruiter_dashboard', 'Upgrade Pricing Plans', '/recruiter/plans', 'fas fa-credit-card', 12],
        ['recruiter_dashboard', 'Activity', '#section:Activity', '', 13],
        ['recruiter_dashboard', 'Notifications', '/notifications', 'fas fa-bell', 14],
        ['recruiter_dashboard', 'Account', '#section:Account', '', 15],
        ['recruiter_dashboard', 'Settings', '/recruiter/settings', 'fas fa-cog', 16],

        // GROUP: public_tools
        ['public_tools', 'PDF Compressor', '/tools/pdf-compress', 'fas fa-file-pdf', 1],
        ['public_tools', 'Image Compressor', '/tools/image-compress', 'fas fa-image', 2],
        ['public_tools', 'Typing Speed Test', '/tools/typing-test', 'fas fa-keyboard', 3],
        ['public_tools', 'Age Calculator', '/tools/age-calculator', 'fas fa-calculator', 4],
        ['public_tools', 'ATS Resume Checker', '/tools/resume-checker', 'fas fa-file-invoice', 5],
        ['public_tools', 'LinkedIn Optimizer', '/tools/linkedin-optimizer', 'fab fa-linkedin', 6],
        ['public_tools', 'AI Mock Interview', '/tools/mock-interview', 'fas fa-comments', 7]
    ];

    $stmt = $db->prepare("INSERT IGNORE INTO menus (menu_group, label, link_path, icon_class, sort_order) VALUES (?, ?, ?, ?, ?)");
    foreach ($menus as $m) {
        $stmt->execute($m);
    }
    echo "✅ Seeded initial menu items (" . count($menus) . " rows processed).\n";

} catch (Exception $e) {
    die("❌ Migration Error: " . $e->getMessage() . "\n");
}
