<?php
/**
 * Migration: Create seo_page_metadata and seo_schema_settings tables for Phase 1 Core SEO
 */
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';

if (!function_exists('runPhase1SeoMigration')) {
function runPhase1SeoMigration(): void {
    $db = getDB();

    // 1. Table: seo_page_metadata
    $db->exec("CREATE TABLE IF NOT EXISTS seo_page_metadata (
        id INT AUTO_INCREMENT PRIMARY KEY,
        page_url VARCHAR(255) NOT NULL,
        page_title VARCHAR(255) NULL,
        page_type VARCHAR(50) DEFAULT 'static',
        seo_title VARCHAR(255) NULL,
        meta_description TEXT NULL,
        focus_keyword VARCHAR(150) NULL,
        secondary_keywords TEXT NULL,
        canonical_url VARCHAR(500) NULL,
        meta_robots VARCHAR(50) DEFAULT 'index, follow',
        og_title VARCHAR(255) NULL,
        og_description TEXT NULL,
        og_image VARCHAR(500) NULL,
        twitter_card VARCHAR(50) DEFAULT 'summary_large_image',
        twitter_title VARCHAR(255) NULL,
        twitter_description TEXT NULL,
        twitter_image VARCHAR(500) NULL,
        custom_schema_json LONGTEXT NULL,
        seo_score INT DEFAULT 0,
        seo_checks_json LONGTEXT NULL,
        is_indexed TINYINT(1) DEFAULT 0,
        last_crawled_at DATETIME NULL,
        last_analyzed_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_page_url (page_url),
        INDEX idx_page_type (page_type),
        INDEX idx_seo_score (seo_score),
        INDEX idx_is_indexed (is_indexed)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 2. Table: seo_schema_settings
    $db->exec("CREATE TABLE IF NOT EXISTS seo_schema_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        schema_type VARCHAR(50) NOT NULL,
        is_enabled TINYINT(1) DEFAULT 1,
        config_data LONGTEXT NULL,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_schema_type (schema_type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Populate initial default schema templates if empty
    $count = (int)$db->query("SELECT COUNT(*) FROM seo_schema_settings")->fetchColumn();
    if ($count === 0) {
        $resolvedAppUrl = trim((string)(getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? '')));
        if ($resolvedAppUrl === '' && function_exists('url')) {
            $resolvedAppUrl = (string)url('/');
        }
        if ($resolvedAppUrl === '' && defined('BASE_URL')) {
            $resolvedAppUrl = (string)BASE_URL;
        }
        $schemaBaseUrl = rtrim($resolvedAppUrl !== '' ? $resolvedAppUrl : 'https://yourdomain.com', '/');
        $defaults = [
            'organization' => json_encode([
                'name' => 'NexHire',
                'url' => $schemaBaseUrl,
                'logo' => $schemaBaseUrl . '/assets/images/logo.png',
                'contact_email' => '',
                'contact_phone' => '',
                'same_as' => []
            ], JSON_PRETTY_PRINT),
            'website' => json_encode([
                'name' => 'NexHire Job Portal',
                'url' => $schemaBaseUrl,
                'search_action_url' => $schemaBaseUrl . '/jobs/search?q={search_term_string}'
            ], JSON_PRETTY_PRINT),
            'job_posting' => json_encode([
                'enabled' => true,
                'default_employment_type' => 'FULL_TIME',
                'currency' => 'INR',
                'applicant_location_requirements' => 'India'
            ], JSON_PRETTY_PRINT),
            'article' => json_encode([
                'enabled' => true,
                'default_publisher_type' => 'Organization'
            ], JSON_PRETTY_PRINT),
            'breadcrumb' => json_encode([
                'enabled' => true
            ], JSON_PRETTY_PRINT)
        ];

        $stmt = $db->prepare("INSERT INTO seo_schema_settings (schema_type, is_enabled, config_data) VALUES (:st, 1, :cfg)");
        foreach ($defaults as $type => $cfg) {
            $stmt->execute(['st' => $type, 'cfg' => $cfg]);
        }
    }

    // Seed initial core static pages into seo_page_metadata if not present
    $corePages = [
        ['url' => '/', 'title' => 'Home - NexHire Placement Hub', 'type' => 'static', 'desc' => 'Find verified jobs, internships, government employment, and hiring companies across India.', 'kw' => 'jobs, careers, recruitment, hiring'],
        ['url' => '/jobs', 'title' => 'Browse Jobs & Career Vacancies', 'type' => 'static', 'desc' => 'Search thousands of verified active job listings from top employers and startups.', 'kw' => 'job search, active vacancies, tech jobs'],
        ['url' => '/companies', 'title' => 'Top Hiring Companies Directory', 'type' => 'static', 'desc' => 'Explore profiles, reviews, benefits, and current openings of top corporate employers.', 'kw' => 'hiring companies, corporate profiles'],
        ['url' => '/salary-insights', 'title' => 'Tech & Corporate Salary Insights', 'type' => 'static', 'desc' => 'Benchmark industry salaries, compensation trends, and pay scales across key roles.', 'kw' => 'salary insights, compensation benchmark'],
        ['url' => '/govt-jobs', 'title' => 'Government & PSU Jobs Portal', 'type' => 'static', 'desc' => 'Latest public sector, civil service, and PSU job opportunities with application guidelines.', 'kw' => 'government jobs, PSU recruitment'],
        ['url' => '/internships', 'title' => 'Internships & Fresher Careers', 'type' => 'static', 'desc' => 'Kickstart your career with paid internships, summer training, and fresher opportunities.', 'kw' => 'internships, fresher jobs'],
        ['url' => '/blogs', 'title' => 'Career Advice, Resumes & AI Insights', 'type' => 'static', 'desc' => 'Actionable career guides, interview preparation strategies, and resume optimization tips.', 'kw' => 'career advice, resume tips, interview prep'],
        ['url' => '/about', 'title' => 'About NexHire Platform', 'type' => 'static', 'desc' => 'Learn about the NexHire vision, leadership team, and mission to empower talent and employers.', 'kw' => 'about nexhire, employment platform'],
        ['url' => '/contact', 'title' => 'Contact & Support Helpdesk', 'type' => 'static', 'desc' => 'Get in touch with the NexHire customer support and technical assistance team.', 'kw' => 'contact support, helpdesk'],
        ['url' => '/faqs', 'title' => 'Frequently Asked Questions (FAQ)', 'type' => 'static', 'desc' => 'Answers to common questions for job seekers, recruiters, and platform subscribers.', 'kw' => 'faqs, job portal questions'],
        ['url' => '/privacy-policy', 'title' => 'Privacy Policy', 'type' => 'static', 'desc' => 'Understand how NexHire collects, stores, protects, and manages your personal information.', 'kw' => 'privacy policy, data protection'],
        ['url' => '/terms-of-service', 'title' => 'Terms of Service', 'type' => 'static', 'desc' => 'Review the official terms, acceptable use policies, and legal guidelines of NexHire.', 'kw' => 'terms of service, user agreement']
    ];

    $checkStmt = $db->prepare("SELECT COUNT(*) FROM seo_page_metadata WHERE page_url = ?");
    $insertStmt = $db->prepare("INSERT INTO seo_page_metadata (page_url, page_title, page_type, seo_title, meta_description, focus_keyword, meta_robots, seo_score, created_at, updated_at) VALUES (:u, :t, :type, :st, :d, :k, 'index, follow', 85, NOW(), NOW())");

    foreach ($corePages as $cp) {
        $checkStmt->execute([$cp['url']]);
        if ((int)$checkStmt->fetchColumn() === 0) {
            $insertStmt->execute([
                'u' => $cp['url'],
                't' => $cp['title'],
                'type' => $cp['type'],
                'st' => $cp['title'],
                'd' => $cp['desc'],
                'k' => $cp['kw']
            ]);
        }
    }

    echo "[SUCCESS] Phase 1 Core SEO tables (seo_page_metadata, seo_schema_settings) created and seeded successfully!\n";
}
}

runPhase1SeoMigration();
