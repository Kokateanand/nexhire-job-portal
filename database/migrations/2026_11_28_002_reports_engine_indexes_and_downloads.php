<?php
/**
 * Idempotent Migration: Reports Engine Performance Indexes & Download Audit Log
 * 
 * 1. Creates `report_downloads` table for tracking and auditing every report export.
 * 2. Adds composite indexes on `users`, `jobs`, `job_applications`, `recruiter_profiles`, and `activity_log`
 *    to guarantee high-performance query execution and cache safety on shared hosting.
 */

$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') 
    ? __DIR__ . '/app/Config/database.php' 
    : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    echo "--- 1. Creating report_downloads audit table ---\n";

    $db->exec("
        CREATE TABLE IF NOT EXISTS report_downloads (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            role ENUM('admin', 'recruiter') NOT NULL,
            report_type VARCHAR(50) NOT NULL,
            format ENUM('csv', 'xlsx', 'pdf', 'print') NOT NULL,
            filters_json TEXT NULL,
            row_count INT UNSIGNED NOT NULL DEFAULT 0,
            ip_address VARCHAR(45) NULL,
            user_agent VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_rd_user_created (user_id, created_at),
            INDEX idx_rd_type_created (report_type, created_at),
            INDEX idx_rd_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "Table 'report_downloads' ready.\n";

    echo "--- 2. Checking and creating performance indexes ---\n";

    $helperAddIndex = function(PDO $db, string $table, string $indexName, string $columns) {
        $stmt = $db->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = :idx");
        $stmt->execute(['idx' => $indexName]);
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$columns})");
            echo "Added index '{$indexName}' on '{$table}' ({$columns}).\n";
        } else {
            echo "Index '{$indexName}' on '{$table}' already exists.\n";
        }
    };

    // Users composite index for role + status + created_at
    $helperAddIndex($db, 'users', 'idx_users_role_status_created', 'role, status, created_at');

    // Jobs composite indexes for reporting
    $helperAddIndex($db, 'jobs', 'idx_jobs_recruiter_cat_status', 'recruiter_id, category_id, status');
    $helperAddIndex($db, 'jobs', 'idx_jobs_city_status', 'city, status');

    // Job applications composite index
    $helperAddIndex($db, 'job_applications', 'idx_app_status_applied', 'status, applied_at');

    // Recruiter profiles index
    $helperAddIndex($db, 'recruiter_profiles', 'idx_rp_created_at', 'created_at');

    // Activity log composite index
    $helperAddIndex($db, 'activity_log', 'idx_act_action_created', 'action, created_at');

    echo "\n=== Migration 2026_11_28_002 Completed Successfully ===\n";
} catch (Throwable $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
