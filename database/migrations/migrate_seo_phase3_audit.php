<?php
/**
 * Migration: Create seo_audit_runs and seo_audit_issues tables for Phase 3 Technical SEO Audit
 */
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';

if (!function_exists('runPhase3SeoMigration')) {
function runPhase3SeoMigration(): void {
    $db = getDB();

    // 1. Table: seo_audit_runs
    $db->exec("CREATE TABLE IF NOT EXISTS seo_audit_runs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        crawl_started_at DATETIME NOT NULL,
        crawl_ended_at DATETIME NULL,
        total_pages_scanned INT DEFAULT 0,
        critical_issues_count INT DEFAULT 0,
        high_issues_count INT DEFAULT 0,
        medium_issues_count INT DEFAULT 0,
        low_issues_count INT DEFAULT 0,
        info_issues_count INT DEFAULT 0,
        health_score INT DEFAULT 100,
        status ENUM('running', 'completed', 'failed') DEFAULT 'completed',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_health (health_score),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 2. Table: seo_audit_issues
    $db->exec("CREATE TABLE IF NOT EXISTS seo_audit_issues (
        id INT AUTO_INCREMENT PRIMARY KEY,
        audit_run_id INT NOT NULL,
        url VARCHAR(500) NOT NULL,
        issue_type VARCHAR(100) NOT NULL,
        severity ENUM('Critical', 'High', 'Medium', 'Low', 'Informational') DEFAULT 'Medium',
        description TEXT NOT NULL,
        recommendation TEXT NOT NULL,
        is_resolved TINYINT(1) DEFAULT 0,
        resolved_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_audit_run (audit_run_id),
        INDEX idx_url (url(191)),
        INDEX idx_severity (severity),
        INDEX idx_is_resolved (is_resolved)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    echo "[SUCCESS] Phase 3 SEO tables (seo_audit_runs, seo_audit_issues) created and verified successfully!\n";
}
}

runPhase3SeoMigration();
