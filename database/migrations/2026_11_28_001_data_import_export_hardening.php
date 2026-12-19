<?php
/**
 * Idempotent Migration: Data Import & Export Subsystem Hardening
 * Adds external_id to jobs table, row-level tracking to batch items,
 * and checks existing duplicates safely without deleting any data.
 */

$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();

    echo "--- 1. Auditing Existing Duplicates ---\n";
    
    // Check users for email duplicates
    $stmt = $db->query("SELECT LOWER(email) as em, COUNT(*) as cnt FROM users GROUP BY em HAVING cnt > 1");
    $userDups = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($userDups)) {
        echo "Found " . count($userDups) . " duplicate user email(s):\n";
        foreach ($userDups as $d) {
            echo "  - Email: {$d['em']} ({$d['cnt']} occurrences)\n";
        }
    } else {
        echo "No duplicate user emails found. (users.email is UNIQUE)\n";
    }

    // Check jobs for title + company + city duplicates
    $stmt = $db->query("SELECT company_id, LOWER(title) as lt, LOWER(city) as lc, COUNT(*) as cnt FROM jobs GROUP BY company_id, lt, lc HAVING cnt > 1");
    $jobDups = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($jobDups)) {
        echo "Found " . count($jobDups) . " duplicate job groups in database (preserving existing records):\n";
        foreach (array_slice($jobDups, 0, 5) as $d) {
            echo "  - Company #{$d['company_id']}, Title: '{$d['lt']}', City: '{$d['lc']}' ({$d['cnt']} rows)\n";
        }
        if (count($jobDups) > 5) {
            echo "  ... and " . (count($jobDups) - 5) . " more existing duplicate groups.\n";
        }
    } else {
        echo "No duplicate jobs found.\n";
    }

    echo "\n--- 2. Normalizing User Emails ---\n";
    $db->exec("UPDATE users SET email = LOWER(TRIM(email)) WHERE email != LOWER(TRIM(email))");
    echo "User emails normalized to lowercase and trimmed.\n";

    echo "\n--- 3. Updating Schema for Jobs ---\n";
    // Check if external_id column exists on jobs
    $colCheck = $db->query("SHOW COLUMNS FROM jobs LIKE 'external_id'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE jobs ADD COLUMN external_id VARCHAR(100) NULL DEFAULT NULL AFTER slug");
        $db->exec("ALTER TABLE jobs ADD INDEX idx_jobs_external_id (external_id)");
        echo "Added 'external_id' column and index to 'jobs' table.\n";
    } else {
        echo "'external_id' column already exists in 'jobs'.\n";
    }

    echo "\n--- 4. Updating Schema for Batch Tables ---\n";
    // Check data_import_batch_items for row_number and row_data
    $rowNumCheck = $db->query("SHOW COLUMNS FROM data_import_batch_items LIKE 'row_number'")->fetch();
    if (!$rowNumCheck) {
        $db->exec("ALTER TABLE data_import_batch_items ADD COLUMN row_number INT UNSIGNED NULL AFTER identifier");
        echo "Added 'row_number' column to 'data_import_batch_items'.\n";
    }

    $rowDataCheck = $db->query("SHOW COLUMNS FROM data_import_batch_items LIKE 'row_data'")->fetch();
    if (!$rowDataCheck) {
        $db->exec("ALTER TABLE data_import_batch_items ADD COLUMN row_data LONGTEXT NULL AFTER row_number");
        echo "Added 'row_data' column to 'data_import_batch_items'.\n";
    }

    // Check data_import_batches for send_welcome_email and allowed_update_fields
    $welcomeCheck = $db->query("SHOW COLUMNS FROM data_import_batches LIKE 'send_welcome_email'")->fetch();
    if (!$welcomeCheck) {
        $db->exec("ALTER TABLE data_import_batches ADD COLUMN send_welcome_email TINYINT(1) NOT NULL DEFAULT 0 AFTER is_dry_run");
        echo "Added 'send_welcome_email' column to 'data_import_batches'.\n";
    }

    $fieldsCheck = $db->query("SHOW COLUMNS FROM data_import_batches LIKE 'allowed_update_fields'")->fetch();
    if (!$fieldsCheck) {
        $db->exec("ALTER TABLE data_import_batches ADD COLUMN allowed_update_fields VARCHAR(255) NULL AFTER send_welcome_email");
        echo "Added 'allowed_update_fields' column to 'data_import_batches'.\n";
    }

    // Record migration in migrations table if exists
    $migTableCheck = $db->query("SHOW TABLES LIKE 'migrations'")->fetch();
    if ($migTableCheck) {
        $stmt = $db->prepare("INSERT IGNORE INTO migrations (migration, batch) VALUES ('2026_11_28_001_data_import_export_hardening', (SELECT IFNULL(MAX(batch), 0) + 1 FROM (SELECT batch FROM migrations) as m))");
        $stmt->execute();
    }

    echo "\nMigration completed successfully!\n";

} catch (PDOException $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
