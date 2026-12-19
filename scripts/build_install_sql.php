<?php
declare(strict_types=1);

/**
 * NexHire - Build Canonical Install SQL (schema.sql + all runnable migrations)
 *
 * Generates `database/hostinger_ready_database.sql` (complete 123-table DDL +
 * migration-seeded baseline configuration/lookup/SEO/Geo/RLS/migration_history
 * rows, sanitized for Hostinger phpMyAdmin without DEFINER or dev URLs) and
 * keeps `database/schema.sql` DDL in sync.
 *
 * Usage: php scripts/build_install_sql.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$root = dirname(__DIR__);
$schemaPath = $root . '/database/schema.sql';
$installSqlPath = $root . '/database/hostinger_ready_database.sql';

if (!file_exists($schemaPath)) {
    fwrite(STDERR, "ERROR: Missing base schema file at {$schemaPath}\n");
    exit(1);
}

$buildDb = 'nexhire_install_build_' . getmypid();
putenv('APP_ENV=local');
putenv('APP_DEBUG=false');
putenv('APP_URL=https://yourdomain.com');
putenv("DB_NAME={$buildDb}");
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_DEBUG'] = 'false';
$_ENV['APP_URL'] = 'https://yourdomain.com';
$_ENV['DB_NAME'] = $buildDb;

require_once $root . '/app/Config/constants.php';
if (in_array(strtolower((string)APP_ENV), ['production', 'prod', 'live'], true)) {
    fwrite(STDERR, "ERROR: Refusing to run SQL installer builder in production mode.\n");
    exit(1);
}
require_once $root . '/app/Config/database.php';
require_once $root . '/app/Core/helpers.php';
require_once $root . '/app/Core/BackupManager.php';

$host = defined('DB_HOST') ? DB_HOST : '127.0.0.1';
$port = defined('DB_PORT') ? DB_PORT : '3306';
$user = defined('DB_MIGRATION_USER') ? DB_MIGRATION_USER : (defined('DB_USER') ? DB_USER : 'root');
$pass = defined('DB_MIGRATION_PASS') ? DB_MIGRATION_PASS : (defined('DB_PASS') ? DB_PASS : '');

$adminPdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

try {
    echo "1. Creating isolated build DB `{$buildDb}`...\n";
    $adminPdo->exec("DROP DATABASE IF EXISTS `{$buildDb}`");
    $adminPdo->exec("CREATE DATABASE `{$buildDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $db = getDB();
    $activeDb = (string)$db->query("SELECT DATABASE()")->fetchColumn();
    if ($activeDb !== $buildDb) {
        throw new RuntimeException("DB_NAME override failed (connected to '{$activeDb}' instead of '{$buildDb}').");
    }

    echo "2. Importing base `database/schema.sql`...\n";
    BackupManager::executeStreamedSql($schemaPath, $db);

    echo "3. Running all pending runnable migrations...\n";
    $applied = BackupManager::runPendingMigrations();
    echo "   Applied " . count($applied) . " migrations cleanly.\n";

    echo "4. Normalizing dev URLs & clearing transient/sensitive tables...\n";
    sanitizeSeedUrls($db);
    truncateTransientTables($db);

    $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    sort($tables, SORT_STRING);
    $tableCount = count($tables);
    $colStmt = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?");
    $colStmt->execute([$buildDb]);
    $colCount = (int)$colStmt->fetchColumn();
    $migCount = (int)$db->query("SELECT COUNT(*) FROM `migration_history`")->fetchColumn();
    $utcNow = gmdate('Y-m-d H:i:s');

    echo "5. Exporting synchronized `database/schema.sql` ({$tableCount} tables, {$colCount} columns)...\n";
    $schemaHeader = implode("\n", [
        "-- NexHire Authoritative Database Schema Export",
        "-- Synchronized from schema + migrations: {$utcNow} UTC",
        "-- Edition: 3.1.0 Enterprise Schema ({$tableCount} Tables, {$colCount} Columns)",
        "SET FOREIGN_KEY_CHECKS = 0;",
        "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';",
        "SET NAMES utf8mb4;",
        "",
    ]);
    exportDatabaseSql($db, $tables, $schemaPath, $schemaHeader, false);

    echo "6. Exporting canonical install SQL `database/hostinger_ready_database.sql`...\n";
    $installHeader = implode("\n", [
        "-- NexHire Hostinger Production-Ready Database Install SQL (Schema + All Migrations + Seeds)",
        "-- Built automatically from database/schema.sql + database/migrations/ via scripts/build_install_sql.php",
        "-- Generated: {$utcNow} UTC | Tables: {$tableCount} | Columns: {$colCount} | Recorded Migrations: {$migCount}",
        "SET FOREIGN_KEY_CHECKS = 0;",
        "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';",
        "SET NAMES utf8mb4;",
        "",
    ]);
    exportDatabaseSql($db, $tables, $installSqlPath, $installHeader, true);

    $installPhpPath = $root . '/app/Config/install_schema.php';
    echo "6b. Exporting pure-PHP installer schema module `app/Config/install_schema.php`...\n";
    exportInstallSchemaPhp($installSqlPath, $installPhpPath, $utcNow, $tableCount, $colCount, $migCount);

    foreach (['database/schema.sql', 'database/hostinger_ready_database.sql'] as $relMirror) {
        $hlTarget = $root . '/hostinger_live/' . $relMirror;
        if (file_exists($hlTarget)) {
            copy($root . '/' . $relMirror, $hlTarget);
            echo "   Updated mirror copy: hostinger_live/{$relMirror}\n";
        }
    }

    echo "DONE: Generated {$installSqlPath} (" . filesize($installSqlPath) . " bytes, {$tableCount} tables, {$colCount} columns, {$migCount} migrations) + {$installPhpPath} (" . filesize($installPhpPath) . " bytes).\n";
} finally {
    try {
        $adminPdo->exec("DROP DATABASE IF EXISTS `{$buildDb}`");
    } catch (\Throwable $e) {
        fwrite(STDERR, "Cleanup warning: " . $e->getMessage() . "\n");
    }
}

function sanitizeSeedUrls(PDO $db): void {
    $from = [
        'http://127.0.0.1:8000',
        'http://127.0.0.1:8020',
        'http://localhost:8000',
        'http://localhost:8020',
        'http:\\/\\/127.0.0.1:8000',
        'http:\\/\\/127.0.0.1:8020',
        'http:\\/\\/localhost:8000',
        'http:\\/\\/localhost:8020',
    ];
    $to = [
        'https://yourdomain.com',
        'https://yourdomain.com',
        'https://yourdomain.com',
        'https://yourdomain.com',
        'https:\\/\\/yourdomain.com',
        'https:\\/\\/yourdomain.com',
        'https:\\/\\/yourdomain.com',
        'https:\\/\\/yourdomain.com',
    ];

    foreach (['seo_schema_settings' => 'config_data', 'seo_integrations' => 'credentials_json', 'seo_performance_reports' => 'url'] as $tbl => $col) {
        $rows = $db->query("SELECT id, `{$col}` AS v FROM `{$tbl}`")->fetchAll(PDO::FETCH_ASSOC);
        $upd = $db->prepare("UPDATE `{$tbl}` SET `{$col}` = ? WHERE id = ?");
        foreach ($rows as $row) {
            if (!is_string($row['v'])) continue;
            $clean = str_replace($from, $to, $row['v']);
            if ($clean !== $row['v']) {
                $upd->execute([$clean, $row['id']]);
            }
        }
    }

    $robotsStmt = $db->prepare("SELECT id, setting_value FROM site_settings WHERE setting_key = 'robots_txt_content'");
    $robotsStmt->execute();
    if ($rRow = $robotsStmt->fetch(PDO::FETCH_ASSOC)) {
        $cleanRobots = str_replace($from, $to, (string)$rRow['setting_value']);
        if ($cleanRobots !== $rRow['setting_value']) {
            $db->prepare("UPDATE site_settings SET setting_value = ? WHERE id = ?")->execute([$cleanRobots, $rRow['id']]);
        }
    }

    // Clear environment-bound VAPID keypair and any local dev CAPTCHA keys/bypass flags; enforce recaptcha_enabled = '1' for fresh Hostinger installs
    $db->exec("UPDATE site_settings SET setting_value = '' WHERE setting_key IN ('vapid_public_key', 'vapid_private_key', 'recaptcha_site_key', 'recaptcha_secret_key', 'turnstile_site_key', 'turnstile_secret_key', 'hcaptcha_site_key', 'hcaptcha_secret_key', 'contact_email', 'contact_phone', 'smtp_username', 'smtp_password', 'from_email', 'admin_phone')");
    $db->exec("UPDATE site_settings SET setting_value = 'mailto:admin@yourdomain.com' WHERE setting_key = 'vapid_subject'");
    $db->exec("UPDATE site_settings SET setting_value = '0' WHERE setting_key = 'captcha_localhost_bypass'");
    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('recaptcha_enabled', '1', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");

    // Neutralize placeholder contact info & unconfigured social arrays in schema/local business seed rows
    if ($db->query("SHOW TABLES LIKE 'seo_local_business'")->fetchColumn()) {
        $db->exec("UPDATE seo_local_business SET phone = '', email = '' WHERE phone = '+91 98765 43210' OR email = 'support@nexhire.com'");
    }
    $orgStmt = $db->prepare("SELECT id, config_data FROM seo_schema_settings WHERE schema_type = 'organization' LIMIT 1");
    $orgStmt->execute();
    if ($orgRow = $orgStmt->fetch(PDO::FETCH_ASSOC)) {
        $orgJson = json_decode((string)$orgRow['config_data'], true);
        if (is_array($orgJson)) {
            $orgJson['contact_email'] = '';
            $orgJson['contact_phone'] = '';
            $orgJson['same_as'] = [];
            $db->prepare("UPDATE seo_schema_settings SET config_data = ? WHERE id = ?")
                ->execute([json_encode($orgJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), $orgRow['id']]);
        }
    }
}

function truncateTransientTables(PDO $db): void {
    $transient = [
        'users', 'password_resets', 'otp_codes', 'login_attempts',
        'personal_access_tokens', 'activity_log', 'moderation_logs',
        'report_downloads', 'email_queue', 'llm_logs', 'seo_404_logs',
        'seo_bot_visits', 'seo_indexing_logs', 'seo_indexing_queue',
        'webhook_events', 'system_updates', 'idempotency_keys',
        'data_import_batch_items', 'data_import_batches',
    ];
    $db->exec("SET FOREIGN_KEY_CHECKS = 0");
    foreach ($transient as $tbl) {
        $exists = $db->query("SHOW TABLES LIKE " . $db->quote($tbl))->fetchColumn();
        if ($exists) {
            $db->exec("DELETE FROM `{$tbl}`");
            $db->exec("ALTER TABLE `{$tbl}` AUTO_INCREMENT = 1");
        }
    }
    $db->exec("SET FOREIGN_KEY_CHECKS = 1");
}

function exportDatabaseSql(PDO $db, array $tables, string $targetPath, string $header, bool $includeData): void {
    $fh = fopen($targetPath, 'wb');
    if (!$fh) {
        throw new RuntimeException("Unable to open {$targetPath} for writing.");
    }
    try {
        fwrite($fh, $header . "\n");
        foreach ($tables as $table) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
                continue;
            }
            $row = $db->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
            $createSql = (string)($row[1] ?? '');
            if ($createSql === '') {
                continue;
            }
            // Remove DEFINER or AUTO_INCREMENT=N for deterministic, Hostinger-portable output
            $createSql = preg_replace('/\s+DEFINER\s*=\s*`[^`]+`@`[^`]+`/', '', $createSql) ?? $createSql;
            $createSql = preg_replace('/\)\s*ENGINE=([^\s]+)\s+AUTO_INCREMENT=\d+\s+/i', ') ENGINE=$1 ', $createSql) ?? $createSql;

            fwrite($fh, "-- ---------------------------------------------------------\n");
            fwrite($fh, "-- Table structure for table `{$table}`\n");
            fwrite($fh, "-- ---------------------------------------------------------\n");
            fwrite($fh, "DROP TABLE IF EXISTS `{$table}`;\n");
            fwrite($fh, $createSql . ";\n\n");
        }

        if ($includeData) {
            foreach ($tables as $table) {
                $colTypes = [];
                foreach ($db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                    $tStr = strtolower((string)($c['Type'] ?? ''));
                    $colTypes[$c['Field']] = (str_contains($tStr, 'blob') || str_contains($tStr, 'binary'));
                }
                $stmt = $db->query("SELECT * FROM `{$table}`");
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $stmt->closeCursor();
                if (empty($rows)) {
                    continue;
                }
                fwrite($fh, "-- ---------------------------------------------------------\n");
                fwrite($fh, "-- Seed data for table `{$table}` (" . count($rows) . " rows)\n");
                fwrite($fh, "-- ---------------------------------------------------------\n");
                $cols = '`' . implode('`,`', array_keys($rows[0])) . '`';
                foreach (array_chunk($rows, 200) as $chunk) {
                    $tupleSql = [];
                    foreach ($chunk as $r) {
                        $vals = [];
                        foreach ($r as $colName => $val) {
                            if ($val === null) {
                                $vals[] = 'NULL';
                            } elseif (!empty($colTypes[$colName]) && is_string($val)) {
                                $vals[] = '0x' . bin2hex($val);
                            } else {
                                $vals[] = $db->quote((string)$val);
                            }
                        }
                        $tupleSql[] = '(' . implode(',', $vals) . ')';
                    }
                    fwrite($fh, "INSERT IGNORE INTO `{$table}` ({$cols}) VALUES\n" . implode(",\n", $tupleSql) . ";\n\n");
                }
            }
        }

        fwrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\n");
    } finally {
        fclose($fh);
    }
}

function exportInstallSchemaPhp(string $installSqlPath, string $targetPhpPath, string $utcNow, int $tableCount, int $colCount, int $migCount): void {
    $rawSql = (string)file_get_contents($installSqlPath);
    $stmts = BackupManager::splitSqlStatements($rawSql);
    $phpOut = "<?php\n/**\n * NexHire Pure-PHP Installer Schema & Baseline Seed Statements\n"
            . " * Generated automatically from schema.sql + migrations ({$utcNow} UTC)\n"
            . " * Tables: {$tableCount} | Columns: {$colCount} | Recorded Migrations: {$migCount}\n"
            . " */\nreturn " . var_export($stmts, true) . ";\n";
    file_put_contents($targetPhpPath, $phpOut, LOCK_EX);
}
