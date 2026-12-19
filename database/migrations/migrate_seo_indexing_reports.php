<?php
/**
 * Migration: Create seo_indexing_logs and ensure SEO tracking tables
 */
require_once __DIR__ . '/../../app/Config/database.php';
$db = getDB();

$db->exec("CREATE TABLE IF NOT EXISTS seo_indexing_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    url VARCHAR(500) NOT NULL,
    page_type VARCHAR(50) DEFAULT 'blog',
    title VARCHAR(255) NULL,
    status VARCHAR(50) DEFAULT 'submitted',
    engines_notified VARCHAR(255) DEFAULT 'Google, Bing, Yahoo, Yandex, DuckDuckGo, Baidu',
    http_code INT DEFAULT 200,
    response_message TEXT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_url (url(191)),
    INDEX idx_status (status),
    INDEX idx_page_type (page_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

echo "seo_indexing_logs table verified/created successfully!" . PHP_EOL;
