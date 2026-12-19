<?php
/**
 * NexHire — Safe Database Migration Runner
 * 
 * Tracks which migrations have been executed to prevent re-running.
 * Migrations are PHP files in database/migrations/ that return an array with 'up' and 'down' SQL.
 * 
 * Usage:
 *   php database/migrate.php              — Run all pending migrations
 *   php database/migrate.php --status     — Show migration status
 *   php database/migrate.php --rollback   — Rollback last batch
 *   php database/migrate.php --rollback=N — Rollback last N migrations
 */

require_once __DIR__ . '/../app/Config/database.php';
require_once __DIR__ . '/../app/Config/constants.php';
require_once __DIR__ . '/../app/Core/BackupManager.php';

$db = function_exists('getMigrationDB') ? getMigrationDB() : getDB();

// Ensure unified migration_history tracking table exists as single source of truth
$db->exec("
    CREATE TABLE IF NOT EXISTS `migration_history` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `migration` VARCHAR(255) NOT NULL UNIQUE,
        `batch` INT UNSIGNED NOT NULL DEFAULT 1,
        `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Also keep migrations table synchronized for backwards compatibility
$db->exec("
    CREATE TABLE IF NOT EXISTS `migrations` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `migration` VARCHAR(255) NOT NULL UNIQUE,
        `batch` INT UNSIGNED NOT NULL DEFAULT 1,
        `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Enable buffered queries for migration execution
$db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);

// Ensure batch column exists
try {
    $db->exec("ALTER TABLE `migration_history` ADD COLUMN IF NOT EXISTS `batch` INT UNSIGNED NOT NULL DEFAULT 1");
    $db->exec("ALTER TABLE `migrations` ADD COLUMN IF NOT EXISTS `batch` INT UNSIGNED NOT NULL DEFAULT 1");
} catch (Exception $e) {
    error_log("Migration batch column check note: " . $e->getMessage());
}

// Normalize existing records: strip .php suffixes and deduplicate
try {
    $stmt1 = $db->query("SELECT id, migration, batch, executed_at FROM migration_history");
    $rawHistory = $stmt1->fetchAll(PDO::FETCH_ASSOC);
    $stmt1->closeCursor();
    foreach ($rawHistory as $rh) {
        $canon = BackupManager::canonicalMigrationName((string)$rh['migration']);
        if ($canon !== $rh['migration']) {
            $db->prepare("UPDATE IGNORE migration_history SET migration = ? WHERE id = ?")->execute([$canon, $rh['id']]);
            $db->prepare("DELETE FROM migration_history WHERE id = ? AND (migration LIKE '%.php' OR migration LIKE '%.sql')")->execute([$rh['id']]);
        }
    }
    $stmt2 = $db->query("SELECT id, migration, batch, executed_at FROM migrations");
    $rawMigrations = $stmt2->fetchAll(PDO::FETCH_ASSOC);
    $stmt2->closeCursor();
    foreach ($rawMigrations as $rm) {
        $canon = BackupManager::canonicalMigrationName((string)$rm['migration']);
        if ($canon !== $rm['migration']) {
            $db->prepare("UPDATE IGNORE migrations SET migration = ? WHERE id = ?")->execute([$canon, $rm['id']]);
            $db->prepare("DELETE FROM migrations WHERE id = ? AND (migration LIKE '%.php' OR migration LIKE '%.sql')")->execute([$rm['id']]);
        }
    }
} catch (Exception $e) {
    error_log("Migration normalization note: " . $e->getMessage());
}

// Two-way sync to ensure single source of truth consistency
try {
    $db->exec("INSERT IGNORE INTO `migration_history` (`migration`, `batch`, `executed_at`) 
               SELECT `migration`, `batch`, `executed_at` FROM `migrations`");
    $db->exec("INSERT IGNORE INTO `migrations` (`migration`, `batch`, `executed_at`) 
               SELECT `migration`, `batch`, `executed_at` FROM `migration_history`");
} catch (Exception $e) {
    error_log("Migration sync note: " . $e->getMessage());
}

$migrationsDir = __DIR__ . '/migrations';

// Parse CLI arguments
$action = 'migrate'; // default
$rollbackCount = 1;

foreach ($argv as $arg) {
    if ($arg === '--status') $action = 'status';
    if ($arg === '--rollback') $action = 'rollback';
    if (str_starts_with($arg, '--rollback=')) {
        $action = 'rollback';
        $rollbackCount = max(1, (int)substr($arg, 11));
    }
}

// Get already-executed migrations from unified tracking table (canonical names without .php)
function getExecutedMigrations(PDO $db): array {
    $stmt = $db->query("SELECT migration, batch FROM migration_history ORDER BY id");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    $executed = [];
    foreach ($rows as $row) {
        $canonical = BackupManager::canonicalMigrationName((string)$row['migration']);
        $executed[$canonical] = (int)$row['batch'];
    }
    return $executed;
}

// Get all migration files (PHP and SQL migrations)
function getMigrationFiles(string $dir): array {
    $files = [];
    foreach (scandir($dir) ?: [] as $file) {
        if (BackupManager::isRunnableMigrationFile($file)) {
            $files[BackupManager::canonicalMigrationName($file)] = $dir . '/' . $file;
        }
    }

    BackupManager::sortMigrationKeys($files);

    return $files;
}

// Get current batch number
function getCurrentBatch(PDO $db): int {
    $stmt = $db->query("SELECT MAX(batch) as b FROM migration_history");
    $result = $stmt->fetch();
    $stmt->closeCursor();
    return (int)($result['b'] ?? 0);
}

// ========== STATUS ==========
if ($action === 'status') {
    $executed = getExecutedMigrations($db);
    $files = getMigrationFiles($migrationsDir);
    
    echo "\n  NexHire Migration Status\n";
    echo "  " . str_repeat('=', 60) . "\n";
    
    $pending = 0;
    foreach ($files as $name => $path) {
        $status = isset($executed[$name]) ? "✅ Ran (batch {$executed[$name]})" : "⏳ Pending";
        if (!isset($executed[$name])) $pending++;
        printf("  %-45s %s\n", $name, $status);
    }
    
    echo "  " . str_repeat('-', 60) . "\n";
    echo "  Total: " . count($files) . " migrations, {$pending} pending\n\n";
    exit(0);
}

// ========== ROLLBACK ==========
if ($action === 'rollback') {
    $currentBatch = getCurrentBatch($db);
    if ($currentBatch === 0) {
        echo "  Nothing to rollback.\n";
        exit(0);
    }
    
    $targetBatch = max(1, $currentBatch - $rollbackCount + 1);
    
    $stmt = $db->prepare("SELECT migration FROM migration_history WHERE batch >= ? ORDER BY id DESC");
    $stmt->execute([$targetBatch]);
    $toRollback = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($toRollback)) {
        echo "  Nothing to rollback.\n";
        exit(0);
    }
    
    echo "\n  Rolling back " . count($toRollback) . " migration(s)...\n";
    
    foreach ($toRollback as $name) {
        $file = $migrationsDir . '/' . $name . '.php';
        if (!file_exists($file)) {
            echo "  ⚠️  Migration file not found: {$name}.php — skipping\n";
            continue;
        }
        
        $migration = require $file;
        if (empty($migration['down'])) {
            echo "  ⚠️  No 'down' defined for {$name} — skipping\n";
            continue;
        }
        
        try {
            if (is_object($migration) && method_exists($migration, 'down')) {
                $migration->down($db);
            } elseif (is_array($migration) && !empty($migration['down'])) {
                $downStatements = is_array($migration['down']) ? $migration['down'] : [$migration['down']];
                foreach ($downStatements as $sql) {
                    if (stripos(trim($sql), 'SELECT') === 0) {
                        $s = $db->query($sql);
                        if ($s) $s->closeCursor();
                    } else {
                        $db->exec($sql);
                    }
                }
            }
            $db->prepare("DELETE FROM migration_history WHERE migration = ?")->execute([$name]);
            $db->prepare("DELETE FROM migrations WHERE migration = ?")->execute([$name]);
            echo "  ⬇️  Rolled back: {$name}\n";
        } catch (PDOException $e) {
            echo "  ❌ Rollback failed for {$name}: " . $e->getMessage() . "\n";
            exit(1);
        }
    }
    
    echo "  Rollback complete.\n\n";
    exit(0);
}

// ========== MIGRATE ==========
$executed = getExecutedMigrations($db);
$files = getMigrationFiles($migrationsDir);
$batch = getCurrentBatch($db) + 1;

$pending = array_diff_key($files, array_flip(array_keys($executed)));

if (empty($pending)) {
    echo "\n  ✅ All migrations are up to date.\n\n";
    exit(0);
}

echo "\n  Running " . count($pending) . " pending migration(s) (batch {$batch})...\n";

foreach ($pending as $name => $path) {
    try {
        ob_start();
        BackupManager::executeMigrationFile($db, $path);
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        
        $db->prepare("INSERT INTO migration_history (migration, batch) VALUES (?, ?) ON DUPLICATE KEY UPDATE batch = VALUES(batch)")->execute([$name, $batch]);
        $db->prepare("INSERT IGNORE INTO migrations (migration, batch) VALUES (?, ?)")->execute([$name, $batch]);
        echo "  ✅ Migrated: {$name}\n";
    } catch (\Throwable $e) {
        if (ob_get_level() > 0) ob_end_clean();
        echo "  ❌ Migration failed for {$name}: " . $e->getMessage() . "\n";
        echo "     File: " . $e->getFile() . " on line " . $e->getLine() . "\n";
        echo "     Trace:\n" . $e->getTraceAsString() . "\n";
        echo "     Stopping. Fix the issue and run again.\n";
        exit(1);
    }
}

echo "  Migration complete (batch {$batch}).\n\n";
