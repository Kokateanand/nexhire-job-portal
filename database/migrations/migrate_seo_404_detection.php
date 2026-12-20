<?php
/**
 * Migration: Create seo_404_logs table for automated 404 error detection and broken link tracking
 */
require_once __DIR__ . '/../../app/Config/database.php';

if (!function_exists('run404Migration')) {
function run404Migration() {
    $db = getDB();
    $db->exec("CREATE TABLE IF NOT EXISTS seo_404_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        url VARCHAR(500) NOT NULL,
        referrer VARCHAR(500) NULL,
        user_agent VARCHAR(255) NULL,
        ip_address VARCHAR(45) NULL,
        hits_count INT DEFAULT 1,
        is_resolved TINYINT(1) DEFAULT 0,
        redirect_to VARCHAR(500) NULL,
        last_detected_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_url (url(191)),
        INDEX idx_is_resolved (is_resolved),
        INDEX idx_hits_count (hits_count),
        INDEX idx_last_detected (last_detected_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    echo "seo_404_logs table created/verified successfully in " . ($db->query("SELECT DATABASE()")->fetchColumn()) . "!\n";
}
}

run404Migration();
