<?php
/**
 * Migration: Create seo_indexing_queue and seo_integrations tables for Phase 2 Search Engine Integration
 */
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';

if (!function_exists('runPhase2SeoMigration')) {
function runPhase2SeoMigration(): void {
    $db = getDB();

    // 1. Table: seo_indexing_queue
    $db->exec("CREATE TABLE IF NOT EXISTS seo_indexing_queue (
        id INT AUTO_INCREMENT PRIMARY KEY,
        url VARCHAR(500) NOT NULL,
        page_title VARCHAR(255) NULL,
        page_type VARCHAR(50) DEFAULT 'job',
        search_engine VARCHAR(50) NOT NULL DEFAULT 'all',
        status ENUM('pending', 'submitted', 'indexed', 'not_indexed', 'error', 'excluded', 'unknown') DEFAULT 'pending',
        http_code INT NULL,
        error_details TEXT NULL,
        retry_count INT DEFAULT 0,
        last_submission_date DATETIME NULL,
        last_checked_date DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_url (url(191)),
        INDEX idx_status (status),
        INDEX idx_engine (search_engine),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 2. Table: seo_integrations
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

    // Seed default integration records if empty
    $providers = [
        'google_search_console' => 'Google Search Console API',
        'bing_webmaster' => 'Bing Webmaster Tools API',
        'google_pagespeed' => 'Google PageSpeed Insights API',
        'google_analytics' => 'Google Analytics 4 Data API'
    ];

    $stmtCheck = $db->prepare("SELECT COUNT(*) FROM seo_integrations WHERE provider = ?");
    $stmtInsert = $db->prepare("INSERT INTO seo_integrations (provider, is_connected, credentials_json, updated_at) VALUES (:p, 0, :cfg, NOW())");

    foreach ($providers as $prov => $label) {
        $stmtCheck->execute([$prov]);
        if ((int)$stmtCheck->fetchColumn() === 0) {
            $stmtInsert->execute([
                'p' => $prov,
                'cfg' => json_encode(['label' => $label, 'api_key' => '', 'site_url' => url('/')])
            ]);
        }
    }

    echo "[SUCCESS] Phase 2 SEO tables (seo_indexing_queue, seo_integrations) created and verified successfully!\n";
}
}

runPhase2SeoMigration();
