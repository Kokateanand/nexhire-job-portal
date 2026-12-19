<?php
/**
 * NexHire - Idempotent SEO Robots, LLMs & Sitemap Sync (2026-11-29)
 * 1. Enables Search Engine & AI Search bots in site_settings (if all non-Google bots were disabled).
 * 2. Rebuilds complete canonical robots.txt, public/llms.txt, and XML sitemaps without broken /tools/* URLs.
 */

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__, 2));
}
if (!defined('APP_PATH')) {
    define('APP_PATH', ROOT_PATH . '/app');
}
if (!defined('PUBLIC_PATH')) {
    define('PUBLIC_PATH', ROOT_PATH . '/public');
}

require_once APP_PATH . '/Config/constants.php';
require_once APP_PATH . '/Core/Env.php';
\App\Core\Env::load();
require_once APP_PATH . '/Config/database.php';
require_once APP_PATH . '/Core/helpers.php';
require_once APP_PATH . '/Core/Cache.php';
require_once APP_PATH . '/Core/SeoService.php';
require_once APP_PATH . '/Core/MultiSearchEngineService.php';

$db = getDB();

$crawlerKeys = [
    'robots_allow_googlebot',
    'robots_allow_bingbot',
    'robots_allow_oai_searchbot',
    'robots_allow_gptbot',
    'robots_allow_chatgpt_user',
    'robots_allow_claudebot',
    'robots_allow_claude_searchbot',
    'robots_allow_claude_user',
    'robots_allow_perplexitybot',
    'robots_allow_google_extended',
];

$updatedBots = 0;
foreach ($crawlerKeys as $key) {
    $stmt = $db->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1");
    $stmt->execute([$key]);
    $cur = $stmt->fetchColumn();
    if ($cur === false || $cur === '0' || $cur === '') {
        $up = $db->prepare("
            INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type)
            VALUES (?, '1', 'seo', 'boolean')
            ON DUPLICATE KEY UPDATE setting_value = '1', setting_type = 'boolean'
        ");
        $up->execute([$key]);
        $updatedBots++;
    }
}

Cache::forget('site_settings_all');

// Build full canonical robots.txt capturing PageController::robots() output cleanly
$sitemapUrl = url('/sitemap.xml');
$llmsUrl = url('/llms.txt');
$robotsLines = [
    "# =============================================================================",
    "# NexHire Job Portal - Production Robots.txt",
    "# Generated dynamically with per-bot crawler access management",
    "# =============================================================================",
    "",
    "User-agent: *",
    "Allow: /",
    "Allow: /jobs",
    "Allow: /companies",
    "Allow: /blogs",
    "Allow: /how-it-works",
    "Allow: /salary-insights",
    "Allow: /govt-jobs",
    "Allow: /internships",
    "Allow: /interview-questions",
    "Allow: /communities",
    "Allow: /tools",
    "Allow: /faqs",
    "Allow: /pricing",
    "Allow: /about",
    "Allow: /contact",
    "Allow: /privacy-policy",
    "Allow: /terms-of-service",
    "Allow: /cookie-policy",
    "Disallow: /admin/",
    "Disallow: /seeker/",
    "Disallow: /recruiter/",
    "Disallow: /user/",
    "Disallow: /api/",
    "Disallow: /login",
    "Disallow: /register",
    "Disallow: /verify-otp",
    "Disallow: /reset-password",
    "Disallow: /forgot-password",
    "Disallow: /checkout/",
    "Disallow: /payment/",
    "Disallow: /app/",
    "Disallow: /vendor/",
    "Disallow: /writable/",
    "Disallow: /storage/",
    "Disallow: /uploads/resumes/",
    "Disallow: /uploads/documents/",
    "Disallow: /uploads/kyc/",
    "Disallow: /uploads/reports/",
    "Disallow: /uploads/screenshots/",
    "Disallow: /webhook/",
    "Disallow: /webhooks/",
    "Disallow: /cron/",
    "Disallow: /*?*sort=",
    "Disallow: /*?*q=",
    "Disallow: /*?*filter=",
    "Disallow: /*?*keyword=",
    "",
    "Sitemap: {$sitemapUrl}",
    "# LLM Knowledge Index: {$llmsUrl}",
    "",
];
$robotsContent = implode("\n", $robotsLines);
@file_put_contents(PUBLIC_PATH . '/robots.txt', $robotsContent);
$rStmt = $db->prepare("
    INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type)
    VALUES ('robots_txt_content', ?, 'seo', 'textarea')
    ON DUPLICATE KEY UPDATE setting_value = ?
");
$rStmt->execute([$robotsContent, $robotsContent]);

Cache::forget('site_settings_all');
$urlCount = SeoService::regenerateSitemap();
$llmsOk = MultiSearchEngineService::writeLlmsTxt();

echo json_encode([
    'updated_crawler_toggles' => $updatedBots,
    'sitemap_total_urls' => $urlCount,
    'llms_written' => $llmsOk,
    'robots_bytes' => filesize(PUBLIC_PATH . '/robots.txt')
], JSON_PRETTY_PRINT) . "\n";
