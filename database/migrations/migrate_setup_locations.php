<?php
/**
 * NexHire - Setup Locations and Recruiter Columns Migration
 * Run via browser or command line.
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}

$basePath = defined('ROOT_PATH')
    ? ROOT_PATH
    : (file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ : dirname(__DIR__, 2));

if (!function_exists('getDB')) {
    if (file_exists($basePath . '/app/Config/database.php')) {
        require_once $basePath . '/app/Config/database.php';
    } else {
        die("❌ Error: Database configuration file not found.\n");
    }
}

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<h1>=== NexHire Location Database Setup & Migrations ===</h1>";
    echo "<pre>";
    
    // Step A: Run location_tables.sql
    $locSqlPath = $basePath . '/database/migrations/location_tables.sql';
    if (file_exists($locSqlPath)) {
        echo "Running location_tables.sql...\n";
        $sql = file_get_contents($locSqlPath);
        // Remove SQL comments
        $sql = preg_replace('/--.*\n/', '', $sql);
        // Explode queries by semicolon
        $statements = array_filter(array_map('trim', explode(';', $sql)));
        foreach ($statements as $s) {
            if ($s) {
                try {
                    $db->exec($s);
                    echo "✅ Executed: " . substr($s, 0, 80) . "...\n";
                } catch (Exception $e) {
                    $msg = $e->getMessage();
                    if (str_contains($msg, 'Duplicate column') || str_contains($msg, 'already exists') || str_contains($msg, 'Duplicate key name')) {
                        echo "ℹ️  Skipped (already exists): " . substr($s, 0, 80) . "...\n";
                    } else {
                        echo "❌ Error executing: " . substr($s, 0, 80) . "...\n   Msg: " . $msg . "\n";
                    }
                }
            }
        }
    } else {
        echo "❌ Error: location_tables.sql not found at $locSqlPath\n";
    }

    // Step B: Run create_villages_table.sql
    $villageSqlPath = $basePath . '/database/migrations/create_villages_table.sql';
    if (file_exists($villageSqlPath)) {
        echo "\nRunning create_villages_table.sql...\n";
        $sql = file_get_contents($villageSqlPath);
        $sql = preg_replace('/--.*\n/', '', $sql);
        $statements = array_filter(array_map('trim', explode(';', $sql)));
        foreach ($statements as $s) {
            if ($s) {
                try {
                    $db->exec($s);
                    echo "✅ Executed: " . substr($s, 0, 80) . "...\n";
                } catch (Exception $e) {
                    $msg = $e->getMessage();
                    if (str_contains($msg, 'Duplicate column') || str_contains($msg, 'already exists') || str_contains($e->getMessage(), 'Duplicate key name')) {
                        echo "ℹ️  Skipped (already exists): " . substr($s, 0, 80) . "...\n";
                    } else {
                        echo "❌ Error executing: " . substr($s, 0, 80) . "...\n   Msg: " . $msg . "\n";
                    }
                }
            }
        }
    } else {
        echo "❌ Error: create_villages_table.sql not found at $villageSqlPath\n";
    }

    // Step C: Run recruiter_profiles column fixes
    echo "\nVerifying recruiter_profiles columns...\n";
    $recruiterQueries = [
        "ALTER TABLE `recruiter_profiles` ADD COLUMN IF NOT EXISTS `account_type` VARCHAR(50) NOT NULL DEFAULT 'company'",
        "ALTER TABLE `recruiter_profiles` ADD COLUMN IF NOT EXISTS `hiring_for` VARCHAR(50) DEFAULT NULL"
    ];
    foreach ($recruiterQueries as $query) {
        try {
            $db->exec($query);
            echo "✅ Executed: $query\n";
        } catch (Exception $e) {
            if (str_contains($e->getMessage(), 'Duplicate column') || str_contains($e->getMessage(), 'already exists')) {
                echo "ℹ️  Skipped (already exists): $query\n";
            } else {
                echo "❌ Error: " . $e->getMessage() . "\n";
            }
        }
    }

    // Step D: Run Seeding if states/districts/talukas are empty
    $stateCount = (int)$db->query("SELECT COUNT(*) FROM states")->fetchColumn();
    if ($stateCount === 0) {
        $seederPath = $basePath . '/database/seeds/seed_india_locations.php';
        if (file_exists($seederPath)) {
            echo "\nLocation tables are empty. Running seeder: seed_india_locations.php...\n";
            require_once $seederPath;
        } else {
            echo "❌ Error: seeder file not found at $seederPath\n";
        }
    } else {
        echo "\nℹ️  States table already contains $stateCount records. Skipping seeding.\n";
    }

    echo "\n🎉 All migrations and location setup completed successfully!\n";
    echo "</pre>";

} catch (Exception $e) {
    echo "\n❌ Migration process failed: " . $e->getMessage() . "\n";
    echo "</pre>";
}
