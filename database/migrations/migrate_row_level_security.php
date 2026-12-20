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

    // 1. Run on main live database (nexhire_db)
    $dbLive = getDB();
    $countLive = RowLevelSecurity::initDatabaseRegistry($dbLive);
    echo "  [OK] nexhire_db: Row-Level Security enabled on {$countLive} tables.\n";

    // Record migration in migration_history and legacy migrations for nexhire_db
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

    // 2. Run on local testing database only (never connect as root in production)
    $isProd = defined('APP_ENV') && in_array(strtolower((string)APP_ENV), ['production', 'prod', 'live'], true);
    $testDbUser = defined('DB_MIGRATION_USER') ? DB_MIGRATION_USER : (defined('DB_USER') ? DB_USER : ($isProd ? '' : 'root'));
    $testDbPass = defined('DB_MIGRATION_PASS') ? DB_MIGRATION_PASS : (defined('DB_PASS') ? DB_PASS : '');
    if (!$isProd && $testDbUser !== '') {
        try {
            $dbHost = defined('DB_HOST') ? DB_HOST : '127.0.0.1';
            $dbTest = new PDO("mysql:host={$dbHost};dbname=nexhire_testing;charset=utf8mb4", $testDbUser, $testDbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]);
            $countTest = RowLevelSecurity::initDatabaseRegistry($dbTest);
            echo "  [OK] nexhire_testing: Row-Level Security enabled on {$countTest} tables.\n";

            $stmtTest = $dbTest->prepare("
                INSERT IGNORE INTO migration_history (migration, executed_at) 
                VALUES ('migrate_row_level_security', NOW())
            ");
            $stmtTest->execute();
            $stmtTestLegacy = $dbTest->prepare("
                INSERT IGNORE INTO migrations (migration, executed_at, batch) 
                VALUES ('migrate_row_level_security', NOW(), 1)
            ");
            $stmtTestLegacy->execute();
        } catch (\Throwable $e) {
            echo "  [WARN] nexhire_testing initialization notice: " . $e->getMessage() . "\n";
        }
    }

    echo "\nRow-Level Security migration successfully completed!\n";
}
}

runRlsMigration();
