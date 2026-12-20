<?php
/**
 * Migration: Multi-Search-Engine & AI Discovery Platform Integration
 * Seeds all 16 Global Search Engines & AI Discovery Platforms into seo_integrations
 */
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';

if (!function_exists('runMultiSearchEngineMigration')) {
function runMultiSearchEngineMigration(): void {
    $db = getDB();

    // 1. Ensure seo_integrations table exists
    $db->exec("CREATE TABLE IF NOT EXISTS seo_integrations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        provider VARCHAR(50) NOT NULL,
        is_connected TINYINT(1) DEFAULT 0,
        credentials_json LONGTEXT NULL,
        auth_token TEXT NULL,
        refresh_token TEXT NULL,
        expires_at DATETIME NULL,
        last_synced_at DATETIME NULL,
        last_error TEXT NULL,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_provider (provider)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 2. Define the 16 Global Search Engines & AI Platforms
    $platforms = [
        // 12 Global Search Engines
        'google' => ['type' => 'direct_api', 'name' => 'Google Search Console'],
        'bing' => ['type' => 'direct_api', 'name' => 'Microsoft Bing Webmaster'],
        'yahoo' => ['type' => 'partner_index', 'name' => 'Yahoo Search (Powered by Bing)'],
        'duckduckgo' => ['type' => 'partner_index', 'name' => 'DuckDuckGo (Bing + DDGBot)'],
        'brave' => ['type' => 'independent_index', 'name' => 'Brave Search'],
        'yandex' => ['type' => 'indexnow_api', 'name' => 'Yandex Webmaster'],
        'baidu' => ['type' => 'token_api', 'name' => 'Baidu Ziyuan Search'],
        'naver' => ['type' => 'indexnow_api', 'name' => 'Naver Search Advisor'],
        'ecosia' => ['type' => 'partner_index', 'name' => 'Ecosia (Powered by Bing)'],
        'qwant' => ['type' => 'partner_index', 'name' => 'Qwant (Bing + Qwantify)'],
        'aol' => ['type' => 'partner_index', 'name' => 'AOL Search (Powered by Bing)'],
        'startpage' => ['type' => 'partner_index', 'name' => 'Startpage (Google Index Proxy)'],
        
        // 4 AI Search & Discovery Platforms
        'perplexity' => ['type' => 'ai_crawler', 'name' => 'Perplexity AI Search'],
        'chatgpt_search' => ['type' => 'ai_crawler', 'name' => 'ChatGPT Search (OpenAI)'],
        'microsoft_copilot' => ['type' => 'ai_crawler', 'name' => 'Microsoft Copilot'],
        'google_gemini' => ['type' => 'ai_crawler', 'name' => 'Google Gemini Search']
    ];

    $checkStmt = $db->prepare("SELECT COUNT(*) FROM seo_integrations WHERE provider = ?");
    $insertStmt = $db->prepare("INSERT INTO seo_integrations (provider, is_connected, credentials_json, updated_at) VALUES (:p, :c, :cfg, NOW())");

    foreach ($platforms as $key => $info) {
        $checkStmt->execute([$key]);
        if ((int)$checkStmt->fetchColumn() === 0) {
            $defaultConfig = json_encode([
                'name' => $info['name'],
                'type' => $info['type'],
                'sitemap_submitted' => false,
                'last_submission' => null,
                'verification_tag' => '',
                'api_key' => ''
            ]);
            $insertStmt->execute([
                'p' => $key,
                'c' => 0,
                'cfg' => $defaultConfig
            ]);
        }
    }

    // 3. Ensure baseline site_settings for all verification tags exist
    $verificationSettings = [
        'seo_google_verification' => '',
        'seo_bing_verification'   => '',
        'seo_yandex_verification' => '',
        'seo_baidu_verification'  => '',
        'seo_naver_verification'  => '',
        'indexnow_api_key'        => ''
    ];

    $setCheck = $db->prepare("SELECT COUNT(*) FROM site_settings WHERE setting_key = ?");
    $setInsert = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (:k, :v, 'seo', 'text')");

    foreach ($verificationSettings as $k => $defVal) {
        $setCheck->execute([$k]);
        if ((int)$setCheck->fetchColumn() === 0) {
            $setInsert->execute(['k' => $k, 'v' => $defVal]);
        }
    }

    echo "[SUCCESS] Multi-Search-Engine & AI Discovery platform tables initialized successfully!\n";
}
}

runMultiSearchEngineMigration();
