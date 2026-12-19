<?php
/**
 * NexHire - Migration for SEO & Security settings
 * Seeds all new SEO and Security configurations into the site_settings table.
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
    // 1. Ensure site_settings exists
    $db->exec("CREATE TABLE IF NOT EXISTS site_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_group VARCHAR(50) NOT NULL,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT NULL,
        setting_type VARCHAR(20) DEFAULT 'text',
        description VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "✅ Table 'site_settings' verified successfully.\n";

    // 2. Define settings to seed
    $settings = [
        // GROUP: seo
        ['seo', 'seo_meta_title', 'NexHire - AI-Powered Job Portal', 'text', 'Default Page Title displayed in browser tabs.'],
        ['seo', 'seo_meta_description', 'Discover top talent or find your dream job with NexHire, the smart job portal matching system.', 'textarea', 'Default search engine description for the platform.'],
        ['seo', 'seo_meta_keywords', 'jobs, hiring, recruitment, AI resumes, ATS matching', 'text', 'Comma-separated meta keywords for indexing.'],
        ['seo', 'google_analytics_id', 'G-XXXXXXXXXX', 'text', 'Google Analytics (GA4) measurement ID.'],
        ['seo', 'robots_txt_content', "User-agent: *\nDisallow: /app/\nDisallow: /vendor/\nDisallow: /seeker/\nDisallow: /recruiter/\nDisallow: /admin/\nAllow: /public/\n\nSitemap: https://job.ansoftio.com/sitemap.xml", 'textarea', 'Direct contents of the public robots.txt file.'],

        // GROUP: security
        ['security', 'recaptcha_enabled', '1', 'boolean', 'Enable anti-bot CAPTCHA challenge on login, register, and public forms.'],
        ['security', 'recaptcha_site_key', '', 'text', 'reCAPTCHA Google API Site Key.'],
        ['security', 'recaptcha_secret_key', '', 'text', 'reCAPTCHA Google API Secret verification key.'],
        ['security', 'force_https', '0', 'boolean', 'Force HTTPS routing redirection for all non-secure requests.'],
        ['security', 'allowed_upload_extensions', 'pdf,doc,docx,jpg,jpeg,png,webp', 'text', 'Comma-separated list of permitted upload extensions.']
    ];

    $stmt = $db->prepare("INSERT IGNORE INTO site_settings (setting_group, setting_key, setting_value, setting_type, description) VALUES (?, ?, ?, ?, ?)");
    foreach ($settings as $s) {
        $stmt->execute($s);
    }
    echo "✅ Seeded initial SEO & Security configuration parameters.\n";

} catch (Exception $e) {
    die("❌ Migration Error: " . $e->getMessage() . "\n");
}
