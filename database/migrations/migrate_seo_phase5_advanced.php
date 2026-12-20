<?php
/**
 * Migration: Create seo_keywords, seo_competitors, and seo_local_business tables for Phase 5 Advanced SEO
 */
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';

if (!function_exists('runPhase5SeoMigration')) {
function runPhase5SeoMigration(): void {
    $db = getDB();

    // 1. Table: seo_keywords
    $db->exec("CREATE TABLE IF NOT EXISTS seo_keywords (
        id INT AUTO_INCREMENT PRIMARY KEY,
        keyword VARCHAR(255) NOT NULL,
        group_name VARCHAR(100) DEFAULT 'General',
        search_intent ENUM('Informational', 'Navigational', 'Commercial', 'Transactional') DEFAULT 'Commercial',
        target_page_url VARCHAR(500) NULL,
        monthly_volume INT DEFAULT 0,
        difficulty INT DEFAULT 0,
        cpc DECIMAL(8,2) DEFAULT 0.00,
        current_rank VARCHAR(50) DEFAULT 'Awaiting SERP Update',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_keyword (keyword(191)),
        INDEX idx_group (group_name),
        INDEX idx_intent (search_intent)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 2. Table: seo_competitors
    $db->exec("CREATE TABLE IF NOT EXISTS seo_competitors (
        id INT AUTO_INCREMENT PRIMARY KEY,
        domain_name VARCHAR(255) NOT NULL,
        competitor_name VARCHAR(255) NULL,
        strengths TEXT NULL,
        content_gaps TEXT NULL,
        target_keywords TEXT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_domain (domain_name(191))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 3. Table: seo_local_business
    $db->exec("CREATE TABLE IF NOT EXISTS seo_local_business (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_name VARCHAR(255) NOT NULL,
        address_street VARCHAR(255) NULL,
        city VARCHAR(100) NULL,
        state VARCHAR(100) NULL,
        postal_code VARCHAR(20) NULL,
        country VARCHAR(50) DEFAULT 'IN',
        phone VARCHAR(50) NULL,
        email VARCHAR(150) NULL,
        opening_hours VARCHAR(100) DEFAULT 'Mo-Fr 09:00-18:00',
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Seed baseline sample keywords if empty
    $count = (int)$db->query("SELECT COUNT(*) FROM seo_keywords")->fetchColumn();
    if ($count === 0) {
        $sampleKeywords = [
            ['kw' => 'jobs in bangalore', 'grp' => 'Location Hubs', 'intent' => 'Commercial', 'url' => '/jobs', 'vol' => 27100, 'diff' => 45],
            ['kw' => 'remote developer jobs', 'grp' => 'Tech Careers', 'intent' => 'Transactional', 'url' => '/jobs', 'vol' => 18100, 'diff' => 52],
            ['kw' => 'government jobs in india', 'grp' => 'Govt Sector', 'intent' => 'Informational', 'url' => '/govt-jobs', 'vol' => 33000, 'diff' => 38],
            ['kw' => 'top hiring tech companies', 'grp' => 'Employers', 'intent' => 'Commercial', 'url' => '/companies', 'vol' => 9900, 'diff' => 35],
            ['kw' => 'ats resume optimization tips', 'grp' => 'Career Guides', 'intent' => 'Informational', 'url' => '/blogs', 'vol' => 6600, 'diff' => 28]
        ];

        $stmt = $db->prepare("INSERT INTO seo_keywords (keyword, group_name, search_intent, target_page_url, monthly_volume, difficulty, created_at, updated_at) VALUES (:kw, :grp, :intent, :u, :v, :d, NOW(), NOW())");
        foreach ($sampleKeywords as $sk) {
            $stmt->execute([
                'kw' => $sk['kw'],
                'grp' => $sk['grp'],
                'intent' => $sk['intent'],
                'u' => $sk['url'],
                'v' => $sk['vol'],
                'd' => $sk['diff']
            ]);
        }
    }

    // Seed competitor baseline if empty
    $compCount = (int)$db->query("SELECT COUNT(*) FROM seo_competitors")->fetchColumn();
    if ($compCount === 0) {
        $sampleComps = [
            [
                'domain' => 'naukri.com',
                'name' => 'Naukri.com',
                'strengths' => 'Massive corporate database, high brand awareness in India',
                'gaps' => 'Cluttered search UI, lack of transparent salary bands',
                'kw' => 'jobs in bangalore, developer jobs, sales jobs'
            ],
            [
                'domain' => 'foundit.in',
                'name' => 'FoundIt India',
                'strengths' => 'Mid-tier recruitment presence, email alerts',
                'gaps' => 'Slow mobile TTFB, aggressive sponsored job ads',
                'kw' => 'tech careers, remote jobs india'
            ]
        ];
        $compStmt = $db->prepare("INSERT INTO seo_competitors (domain_name, competitor_name, strengths, content_gaps, target_keywords, created_at) VALUES (:d, :n, :s, :g, :k, NOW())");
        foreach ($sampleComps as $sc) {
            $compStmt->execute([
                'd' => $sc['domain'],
                'n' => $sc['name'],
                's' => $sc['strengths'],
                'g' => $sc['gaps'],
                'k' => $sc['kw']
            ]);
        }
    }

    // Seed local business baseline if empty
    $localCount = (int)$db->query("SELECT COUNT(*) FROM seo_local_business")->fetchColumn();
    if ($localCount === 0) {
        $db->prepare("INSERT INTO seo_local_business (business_name, address_street, city, state, postal_code, country, phone, email, opening_hours, updated_at) VALUES ('NexHire Talent Corp', 'Tech Park Road, Whitefield', 'Bengaluru', 'Karnataka', '560066', 'IN', '+91 98765 43210', 'support@nexhire.com', 'Mo-Fr 09:00-18:00', NOW())")->execute();
    }

    echo "[SUCCESS] Phase 5 SEO tables (seo_keywords, seo_competitors, seo_local_business) created and verified successfully!\n";
}
}

runPhase5SeoMigration();
