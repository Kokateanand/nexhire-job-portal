<?php
/**
 * Migration: Row-Level Security (RLS) Policy Registry for Every Database Table
 *
 * Implements persistent Row-Level Security metadata and enforces RLS = ON
 * across every table in the NexHire database schema.
 */

require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/RowLevelSecurity.php';

use App\Core\RowLevelSecurity;

if (!function_exists('runRlsMigration')) {
function runRlsMigration(): void {
    echo "========================================================\n";
    echo "  Executing Migration: Row-Level Security (RLS) Registry\n";
    echo "========================================================\n";

    // 1. Ensure rls_policies table exists and sync on active database
    $dbLive = getDB();
    $dbLive->exec("
        CREATE TABLE IF NOT EXISTS `rls_policies` (
            `table_name` VARCHAR(64) NOT NULL PRIMARY KEY,
            `rls_enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `read_policy` TEXT NOT NULL,
            `write_policy` TEXT NOT NULL,
            `owner_column` VARCHAR(64) DEFAULT NULL,
            `tenant_column` VARCHAR(64) DEFAULT NULL,
            `public_read` TINYINT(1) NOT NULL DEFAULT 0,
            `access_roles` VARCHAR(255) NOT NULL,
            `write_roles` VARCHAR(255) NOT NULL,
            `enforcement_mode` ENUM('strict', 'audit') NOT NULL DEFAULT 'strict',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $countLive = RowLevelSecurity::initDatabaseRegistry($dbLive);
    echo "  [OK] Active DB: Row-Level Security enabled on {$countLive} tables.\n";

    // Record migration in migration_history and legacy migrations
    $stmtLive = $dbLive->prepare("
        INSERT IGNORE INTO migration_history (migration, executed_at) 
        VALUES ('migrate_row_level_security', NOW())
    ");
    $stmtLive->execute();
    $stmtLiveLegacy = $dbLive->prepare("
        INSERT IGNORE INTO migrations (migration, executed_at, batch) 
        VALUES ('migrate_row_level_security', NOW(), 1)
    ");
    $stmtLiveLegacy->execute();

    echo "\nRow-Level Security migration successfully completed!\n";
}
}

runRlsMigration();
