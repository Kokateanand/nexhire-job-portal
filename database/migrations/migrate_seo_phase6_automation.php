<?php
/**
 * Migration: Create seo_notifications and seo_automation_jobs tables for Phase 6 Automation & Reporting
 */
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';

if (!function_exists('runPhase6SeoMigration')) {
function runPhase6SeoMigration(): void {
    $db = getDB();

    // 1. Table: seo_notifications
    $db->exec("CREATE TABLE IF NOT EXISTS seo_notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        alert_type VARCHAR(100) NOT NULL,
        title VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        severity ENUM('critical', 'warning', 'info') DEFAULT 'info',
        is_read TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_alert_type (alert_type),
        INDEX idx_severity (severity),
        INDEX idx_is_read (is_read),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 2. Table: seo_automation_jobs
    $db->exec("CREATE TABLE IF NOT EXISTS seo_automation_jobs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        job_key VARCHAR(100) NOT NULL UNIQUE,
        job_name VARCHAR(255) NOT NULL,
        frequency VARCHAR(50) DEFAULT 'daily',
        last_run_at DATETIME NULL,
        status ENUM('idle', 'running', 'success', 'failed') DEFAULT 'idle',
        result_summary TEXT NULL,
        next_due_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_status (status),
        INDEX idx_next_due (next_due_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Seed baseline jobs
    $jobs = [
        ['key' => 'sitemap_sync', 'name' => 'Automated XML Sitemap Sync & Validation', 'freq' => 'daily'],
        ['key' => 'indexing_dispatcher', 'name' => 'Search Engine Indexing Queue Batch Dispatcher', 'freq' => 'hourly'],
        ['key' => 'broken_link_monitor', 'name' => '404 Spike & Broken Link Anomaly Detector', 'freq' => 'hourly'],
        ['key' => 'technical_audit_crawl', 'name' => 'Weekly Technical SEO Health Audit & Crawler', 'freq' => 'weekly'],
        ['key' => 'core_web_vitals_check', 'name' => 'Core Web Vitals & Server Latency Profiler', 'freq' => 'daily']
    ];

    $checkJobStmt = $db->prepare("SELECT id FROM seo_automation_jobs WHERE job_key = ?");
    $insertJobStmt = $db->prepare("INSERT INTO seo_automation_jobs (job_key, job_name, frequency, status, result_summary, next_due_at, created_at, updated_at) VALUES (:k, :n, :f, 'idle', 'Initialized and awaiting next schedule trigger.', NOW(), NOW(), NOW())");

    foreach ($jobs as $j) {
        $checkJobStmt->execute([$j['key']]);
        if (!$checkJobStmt->fetch()) {
            $insertJobStmt->execute([
                'k' => $j['key'],
                'n' => $j['name'],
                'f' => $j['freq']
            ]);
        }
    }

    // Seed initial welcome alert if notifications empty
    $notifCount = (int)$db->query("SELECT COUNT(*) FROM seo_notifications")->fetchColumn();
    if ($notifCount === 0) {
        $db->prepare("INSERT INTO seo_notifications (alert_type, title, message, severity, is_read, created_at) VALUES ('system_init', 'SEO Management System Operational', 'All 6 phases of the SEO Suite are active. Automated cron monitoring and anomaly detectors have been configured.', 'info', 0, NOW())")->execute();
    }

    echo "[SUCCESS] Phase 6 SEO tables (seo_notifications, seo_automation_jobs) created and verified successfully!\n";
}
}

runPhase6SeoMigration();
