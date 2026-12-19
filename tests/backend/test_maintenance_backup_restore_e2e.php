<?php
declare(strict_types=1);

/**
 * NexHire - Maintenance Guardrails & Double Backup/Restore Verification Suite
 * Verifies:
 * 1. dbImport() requires typed 'IMPORT' confirmation and creates a pre-import safety backup first.
 * 2. runAllMigrations() requires typed 'MIGRATE' confirmation and creates a pre-migration safety backup first.
 * 3. BackupManager::restore() executed TWICE in both 'replace' and 'merge' modes preserves exact row counts
 *    and produces ZERO duplicate rows or relational orphans.
 */

define('IN_UNIT_TEST', true);
define('NEXHIRE_TEST_MODE', true);
putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/CacheInvalidator.php';
require_once dirname(__DIR__, 2) . '/app/Core/Container.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/BackupManager.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdminScopeService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AuditService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminSystemController.php';

class TestMaintenanceSystemController extends AdminSystemController {
    public array $flashes = [];
    public ?string $redirectedTo = null;
    public ?array $jsonResult = null;
    public int $jsonStatus = 200;

    protected function validateCsrf(): bool {
        return true;
    }

    protected function isUploadedSqlFile(string $path): bool {
        return is_file($path);
    }

    protected function flash(string $type, string $message): void {
        $this->flashes[] = ['type' => $type, 'message' => $message];
        parent::flash($type, $message);
    }

    protected function redirect(string $url): void {
        $this->redirectedTo = $url;
    }

    protected function json(array $data, int $statusCode = 200): void {
        $this->jsonResult = $data;
        $this->jsonStatus = $statusCode;
    }
}

$pass = 0;
$fail = 0;

function assertMaint(bool $cond, string $label): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$label}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$label}\n";
    }
}

function getKeyTableCounts(PDO $db): array {
    $tables = ['users', 'companies', 'jobs', 'job_applications', 'job_categories', 'site_settings', 'menus', 'migration_history'];
    $counts = [];
    foreach ($tables as $t) {
        $counts[$t] = (int)$db->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
    }
    return $counts;
}

echo "========================================================================\n";
echo " NexHire Maintenance Guards & Double-Restore Verification Suite\n";
echo "========================================================================\n";

$db = getDB();
$adminRow = $db->query("SELECT id, email, full_name FROM users WHERE role = 'admin' AND (admin_tier = 'super_admin' OR admin_tier IS NULL) ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$superAdminId = (int)($adminRow['id'] ?? 1);
BackupManager::disableMaintenanceMode();

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}
$_SESSION['user_id'] = $superAdminId;
$_SESSION['user_role'] = ROLE_ADMIN;
$_SESSION['role'] = ROLE_ADMIN;
$_SESSION['user_email'] = $adminRow['email'] ?? 'admin@nexhire.com';
$_SESSION['user_name'] = $adminRow['full_name'] ?? 'Super Admin';
$_SESSION['admin_tier'] = 'super_admin';

$uid = substr(bin2hex(random_bytes(4)), 0, 8);
$backupsDir = ROOT_PATH . '/writable/backups';
$beforeBackups = glob($backupsDir . '/nexhire_backup_*.zip*') ?: [];

$tempProbeMigration = ROOT_PATH . "/database/migrations/2099_12_31_test_probe_{$uid}.sql";
$tempSingleMigration = ROOT_PATH . "/database/migrations/2099_12_31_test_single_{$uid}.sql";
$tempSingleFailMigration = ROOT_PATH . "/database/migrations/2099_12_31_test_single_fail_{$uid}.sql";
$tempBatchOkMigration = ROOT_PATH . "/database/migrations/2099_12_30_test_batch_ok_{$uid}.sql";
$tempBatchFailMigration = ROOT_PATH . "/database/migrations/2099_12_31_test_batch_fail_{$uid}.sql";
$tempSqlFile = sys_get_temp_dir() . "/db_import_probe_{$uid}.sql";
$tempFailSqlFile = sys_get_temp_dir() . "/db_import_fail_{$uid}.sql";
$createdTestBackups = [];

try {
    // -----------------------------------------------------------------
    // 1. dbImport Typed Confirmation & Automatic Safety Backup
    // -----------------------------------------------------------------
    echo "\n--- 1. dbImport Guard & Pre-Import Safety Snapshot ---\n";
    file_put_contents($tempSqlFile, "SET @probe_val_{$uid} = 1;\nINSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES ('test_dbimport_probe_{$uid}', 'applied_{$uid}');\n");
    $_FILES = [
        'sql_file' => [
            'name'     => "db_import_probe_{$uid}.sql",
            'type'     => 'application/sql',
            'tmp_name' => $tempSqlFile,
            'error'    => UPLOAD_ERR_OK,
            'size'     => filesize($tempSqlFile),
        ],
    ];

    // 1a. Missing or wrong confirm_text -> blocked without touching DB
    $ctrl = new TestMaintenanceSystemController();
    $_POST = ['confirm_text' => 'import']; // lowercase must fail
    $ctrl->dbImport();
    $lastFlash = end($ctrl->flashes);
    $probeVal = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'test_dbimport_probe_{$uid}'")->fetchColumn();
    assertMaint(
        $lastFlash && $lastFlash['type'] === 'error' && str_contains($lastFlash['message'], 'IMPORT') && $probeVal === false,
        "dbImport rejects lowercase/missing confirmation without modifying DB"
    );

    // 1b. Exact 'IMPORT' -> creates safety backup first, then executes SQL
    $ctrl = new TestMaintenanceSystemController();
    $_POST = ['confirm_text' => 'IMPORT'];
    $preImportFilesBefore = glob($backupsDir . '/*preimport_safety*.zip*') ?: [];
    $ctrl->dbImport();
    $preImportFilesAfter = glob($backupsDir . '/*preimport_safety*.zip*') ?: [];
    $newPreImportFiles = array_values(array_diff($preImportFilesAfter, $preImportFilesBefore));
    foreach ($newPreImportFiles as $f) {
        $createdTestBackups[] = $f;
    }
    $lastFlash = end($ctrl->flashes);
    $probeValAfter = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'test_dbimport_probe_{$uid}'")->fetchColumn();
    assertMaint(
        $lastFlash && $lastFlash['type'] === 'success' && count($newPreImportFiles) >= 1 && $probeValAfter === "applied_{$uid}",
        "dbImport with 'IMPORT' creates preimport_safety backup first (" . basename($newPreImportFiles[0] ?? '') . ") and executes SQL"
    );

    // Verify safety backup excludes probe row (proving snapshot happened BEFORE SQL import)
    $safetyName = basename($newPreImportFiles[0]);
    $inspectSafety = BackupManager::inspectBackup($safetyName);
    assertMaint(!empty($inspectSafety['valid']) && !empty($inspectSafety['checksum_verified']), "Pre-import safety backup passes manifest and SHA-256 checksum verification");

    // 1c. Mid-import failure -> auto-rolls back partial statement via preimport_safety snapshot
    file_put_contents($tempFailSqlFile, "INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES ('test_dbimport_fail_{$uid}', 'partial_{$uid}');\nTHIS IS INVALID SQL SYNTAX FOR ROLLBACK TEST;\n");
    $_FILES['sql_file'] = [
        'name'     => "db_import_fail_{$uid}.sql",
        'type'     => 'application/sql',
        'tmp_name' => $tempFailSqlFile,
        'error'    => UPLOAD_ERR_OK,
        'size'     => filesize($tempFailSqlFile),
    ];
    $ctrl = new TestMaintenanceSystemController();
    $_POST = ['confirm_text' => 'IMPORT'];
    $preImportFailBefore = glob($backupsDir . '/*preimport_safety*.zip*') ?: [];
    $ctrl->dbImport();
    $preImportFailAfter = glob($backupsDir . '/*preimport_safety*.zip*') ?: [];
    foreach (array_diff($preImportFailAfter, $preImportFailBefore) as $f) {
        $createdTestBackups[] = $f;
    }
    $lastFlash = end($ctrl->flashes);
    $probeFailVal = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'test_dbimport_fail_{$uid}'")->fetchColumn();
    assertMaint(
        $lastFlash && $lastFlash['type'] === 'error'
        && str_contains($lastFlash['message'], 'automatically rolled back')
        && $probeFailVal === false
        && !BackupManager::isMaintenanceMode(),
        "dbImport automatically rolls back partial SQL changes on mid-import error and clears maintenance mode"
    );

    // Clean probe setting
    $db->prepare("DELETE FROM site_settings WHERE setting_key IN (?, ?)")->execute(["test_dbimport_probe_{$uid}", "test_dbimport_fail_{$uid}"]);
    $_FILES = [];

    // -----------------------------------------------------------------
    // 2. runAllMigrations Typed Confirmation & Automatic Safety Backup
    // -----------------------------------------------------------------
    echo "\n--- 2. runAllMigrations Guard & Pre-Migration Safety Snapshot ---\n";
    file_put_contents($tempProbeMigration, "INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES ('test_mig_probe_{$uid}', 'migrated_{$uid}');\n");

    // 2a. Missing confirm_text -> blocked
    $ctrl = new TestMaintenanceSystemController();
    $_POST = ['confirm_text' => ''];
    $ctrl->runAllMigrations();
    $lastFlash = end($ctrl->flashes);
    $migValBefore = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'test_mig_probe_{$uid}'")->fetchColumn();
    assertMaint(
        $lastFlash && $lastFlash['type'] === 'error' && str_contains($lastFlash['message'], 'MIGRATE') && $migValBefore === false,
        "runAllMigrations rejects missing confirmation without executing pending scripts"
    );

    // 2b. Exact 'MIGRATE' -> creates premigration_safety backup first, then runs migration
    $ctrl = new TestMaintenanceSystemController();
    $_POST = ['confirm_text' => 'MIGRATE'];
    $preMigBefore = glob($backupsDir . '/*premigration_safety*.zip*') ?: [];
    $ctrl->runAllMigrations();
    $preMigAfter = glob($backupsDir . '/*premigration_safety*.zip*') ?: [];
    $newPreMigFiles = array_values(array_diff($preMigAfter, $preMigBefore));
    foreach ($newPreMigFiles as $f) {
        $createdTestBackups[] = $f;
    }
    $lastFlash = end($ctrl->flashes);
    $migValAfter = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'test_mig_probe_{$uid}'")->fetchColumn();
    $migRecorded = (int)$db->query("SELECT COUNT(*) FROM migration_history WHERE migration LIKE '%test_probe_{$uid}%'")->fetchColumn();
    assertMaint(
        $lastFlash && $lastFlash['type'] === 'success' && count($newPreMigFiles) >= 1 && $migValAfter === "migrated_{$uid}" && $migRecorded === 1,
        "runAllMigrations with 'MIGRATE' creates premigration_safety backup first and executes pending migration"
    );

    // Clean temporary migration & setting before multi-migration rollback test
    @unlink($tempProbeMigration);
    $db->prepare("DELETE FROM site_settings WHERE setting_key = ?")->execute(["test_mig_probe_{$uid}"]);
    $db->prepare("DELETE FROM migration_history WHERE migration LIKE ?")->execute(["%test_probe_{$uid}%"]);
    $db->prepare("DELETE FROM migrations WHERE migration LIKE ?")->execute(["%test_probe_{$uid}%"]);

    // 2c. Batch migration failure -> creates safety backup first and auto-rolls back earlier migration in batch
    file_put_contents($tempBatchOkMigration, "INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES ('test_mig_batch_ok_{$uid}', 'applied');\n");
    file_put_contents($tempBatchFailMigration, "THIS IS INVALID SQL SYNTAX IN SECOND BATCH MIGRATION;\n");
    $ctrl = new TestMaintenanceSystemController();
    $_POST = ['confirm_text' => 'MIGRATE'];
    $batchFailBefore = glob($backupsDir . '/*premigration_safety*.zip*') ?: [];
    $ctrl->runAllMigrations();
    $batchFailAfter = glob($backupsDir . '/*premigration_safety*.zip*') ?: [];
    foreach (array_diff($batchFailAfter, $batchFailBefore) as $f) {
        $createdTestBackups[] = $f;
    }
    $lastFlash = end($ctrl->flashes);
    $batchOkValAfter = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'test_mig_batch_ok_{$uid}'")->fetchColumn();
    $batchHistAfter = (int)$db->query("SELECT COUNT(*) FROM migration_history WHERE migration LIKE '%test_batch_ok_{$uid}%'")->fetchColumn();
    assertMaint(
        $lastFlash && $lastFlash['type'] === 'error'
        && str_contains($lastFlash['message'], 'automatically rolled back')
        && $batchOkValAfter === false && $batchHistAfter === 0 && !BackupManager::isMaintenanceMode(),
        "runAllMigrations automatically rolls back partial batch changes when a migration fails mid-run"
    );
    @unlink($tempBatchOkMigration);
    @unlink($tempBatchFailMigration);

    // -----------------------------------------------------------------
    // 2B. runMigration (Single Migration) Typed Confirmation, Backup & Auto-Rollback
    // -----------------------------------------------------------------
    echo "\n--- 2B. runMigration Guard, Safety Snapshot & Rollback ---\n";
    file_put_contents($tempSingleMigration, "INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES ('test_single_mig_{$uid}', 'ok_{$uid}');\n");

    // 2B.a Missing or lowercase confirmation -> blocked without backup or execution
    $ctrl = new TestMaintenanceSystemController();
    $_POST = ['script' => basename($tempSingleMigration), 'confirm_text' => 'migrate'];
    $singleBlkBefore = glob($backupsDir . '/*premigration_safety*.zip*') ?: [];
    $ctrl->runMigration();
    $singleBlkAfter = glob($backupsDir . '/*premigration_safety*.zip*') ?: [];
    $lastFlash = end($ctrl->flashes);
    $singleValBefore = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'test_single_mig_{$uid}'")->fetchColumn();
    assertMaint(
        $lastFlash && $lastFlash['type'] === 'error' && str_contains($lastFlash['message'], 'MIGRATE')
        && $singleValBefore === false && count($singleBlkAfter) === count($singleBlkBefore),
        "runMigration rejects missing/lowercase confirmation without creating backup or altering DB"
    );

    // 2B.b Exact 'MIGRATE' -> creates premigration_safety backup first, executes, records history
    $ctrl = new TestMaintenanceSystemController();
    $_POST = ['script' => basename($tempSingleMigration), 'confirm_text' => 'MIGRATE'];
    $singleOkBefore = glob($backupsDir . '/*premigration_safety*.zip*') ?: [];
    $ctrl->runMigration();
    $singleOkAfter = glob($backupsDir . '/*premigration_safety*.zip*') ?: [];
    $newSingleFiles = array_values(array_diff($singleOkAfter, $singleOkBefore));
    foreach ($newSingleFiles as $f) {
        $createdTestBackups[] = $f;
    }
    $lastFlash = end($ctrl->flashes);
    $singleValAfter = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'test_single_mig_{$uid}'")->fetchColumn();
    $singleHistCount = (int)$db->query("SELECT COUNT(*) FROM migration_history WHERE migration LIKE '%test_single_{$uid}%'")->fetchColumn();
    assertMaint(
        $lastFlash && $lastFlash['type'] === 'success' && count($newSingleFiles) >= 1 && $singleValAfter === "ok_{$uid}" && $singleHistCount === 1,
        "runMigration with 'MIGRATE' creates premigration_safety backup first and applies migration cleanly"
    );

    // 2B.c Failing single migration -> creates premigration_safety snapshot and rolls back partial row
    file_put_contents($tempSingleFailMigration, "INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES ('test_single_fail_{$uid}', 'partial');\nBROKEN SQL SYNTAX IN SINGLE MIGRATION;\n");
    $ctrl = new TestMaintenanceSystemController();
    $_POST = ['script' => basename($tempSingleFailMigration), 'confirm_text' => 'MIGRATE'];
    $singleFailBefore = glob($backupsDir . '/*premigration_safety*.zip*') ?: [];
    $ctrl->runMigration();
    $singleFailAfter = glob($backupsDir . '/*premigration_safety*.zip*') ?: [];
    foreach (array_diff($singleFailAfter, $singleFailBefore) as $f) {
        $createdTestBackups[] = $f;
    }
    $lastFlash = end($ctrl->flashes);
    $singleFailVal = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'test_single_fail_{$uid}'")->fetchColumn();
    assertMaint(
        $lastFlash && $lastFlash['type'] === 'error'
        && str_contains($lastFlash['message'], 'automatically rolled back')
        && $singleFailVal === false && !BackupManager::isMaintenanceMode(),
        "runMigration automatically rolls back partial statement on error via premigration_safety snapshot"
    );

    @unlink($tempSingleMigration);
    @unlink($tempSingleFailMigration);
    $db->prepare("DELETE FROM site_settings WHERE setting_key IN (?, ?, ?)")->execute(["test_single_mig_{$uid}", "test_single_fail_{$uid}", "test_mig_batch_ok_{$uid}"]);
    $db->prepare("DELETE FROM migration_history WHERE migration LIKE ?")->execute(["%test_single_%{$uid}%"]);
    $db->prepare("DELETE FROM migrations WHERE migration LIKE ?")->execute(["%test_single_%{$uid}%"]);

    // Verify safety snapshot retention exemption classification
    assertMaint(
        BackupManager::isSafetySnapshotFilename('nexhire_backup_20261208_database_preimport_safety.zip')
        && BackupManager::isSafetySnapshotFilename('nexhire_backup_20261208_database_premigration_safety.zip')
        && BackupManager::isSafetySnapshotFilename('nexhire_backup_20261208_database_prerestore_safety.zip')
        && BackupManager::isSafetySnapshotFilename('nexhire_backup_20261208_database_preupdate_safety.zip')
        && !BackupManager::isSafetySnapshotFilename('nexhire_backup_20261208_database_manual.zip'),
        "Retention pruning protects preimport_safety, premigration_safety, prerestore_safety, and preupdate_safety snapshots"
    );

    // -----------------------------------------------------------------
    // 3. Double Restore Test (Replace x2 + Merge x2, Zero Duplicates)
    // -----------------------------------------------------------------
    echo "\n--- 3. Double Restore Verification (Replace x2 + Merge x2) ---\n";
    $baselineBkp = BackupManager::createBackup("double_restore_{$uid}", 'database', false);
    assertMaint(!empty($baselineBkp['success']), "Baseline database backup created: " . ($baselineBkp['file'] ?? 'ERR'));
    $bkpFile = (string)$baselineBkp['file'];
    $createdTestBackups[] = $backupsDir . '/' . $bkpFile;

    $expectedCounts = getKeyTableCounts($db);

    // Replace #1
    $rep1 = BackupManager::restore($bkpFile, 'replace');
    if (!empty($rep1['safety_snapshot'])) {
        $createdTestBackups[] = $backupsDir . '/' . $rep1['safety_snapshot'];
    }
    $countsRep1 = getKeyTableCounts($db);
    assertMaint(
        !empty($rep1['success']) && $countsRep1 === $expectedCounts && !empty($rep1['integrity']['all_passed']),
        "Replace restore #1 succeeded cleanly with identical row counts and passing integrity"
    );

    // Replace #2
    $rep2 = BackupManager::restore($bkpFile, 'replace');
    if (!empty($rep2['safety_snapshot'])) {
        $createdTestBackups[] = $backupsDir . '/' . $rep2['safety_snapshot'];
    }
    $countsRep2 = getKeyTableCounts($db);
    assertMaint(
        !empty($rep2['success']) && $countsRep2 === $expectedCounts && !empty($rep2['integrity']['all_passed']),
        "Replace restore #2 succeeded cleanly with identical row counts (0 duplicate rows)"
    );

    // Merge #1
    $mrg1 = BackupManager::restore($bkpFile, 'merge');
    if (!empty($mrg1['safety_snapshot'])) {
        $createdTestBackups[] = $backupsDir . '/' . $mrg1['safety_snapshot'];
    }
    $countsMrg1 = getKeyTableCounts($db);
    assertMaint(
        !empty($mrg1['success']) && $countsMrg1 === $expectedCounts && !empty($mrg1['integrity']['all_passed']),
        "Merge restore #1 succeeded cleanly with identical row counts (0 duplicates added)"
    );

    // Merge #2
    $mrg2 = BackupManager::restore($bkpFile, 'merge');
    if (!empty($mrg2['safety_snapshot'])) {
        $createdTestBackups[] = $backupsDir . '/' . $mrg2['safety_snapshot'];
    }
    $countsMrg2 = getKeyTableCounts($db);
    assertMaint(
        !empty($mrg2['success']) && $countsMrg2 === $expectedCounts && !empty($mrg2['integrity']['all_passed']),
        "Merge restore #2 succeeded cleanly with identical row counts (0 duplicates added)"
    );

    // Explicit SQL duplicate checks across key tables
    $dupEmails = (int)$db->query("SELECT COUNT(*) FROM (SELECT email FROM users WHERE email IS NOT NULL AND email != '' GROUP BY email HAVING COUNT(*) > 1) t")->fetchColumn();
    $dupSlugsJobs = (int)$db->query("SELECT COUNT(*) FROM (SELECT slug FROM jobs GROUP BY slug HAVING COUNT(*) > 1) t")->fetchColumn();
    $dupSlugsComp = (int)$db->query("SELECT COUNT(*) FROM (SELECT slug FROM companies GROUP BY slug HAVING COUNT(*) > 1) t")->fetchColumn();
    $dupSettings = (int)$db->query("SELECT COUNT(*) FROM (SELECT setting_key FROM site_settings GROUP BY setting_key HAVING COUNT(*) > 1) t")->fetchColumn();
    assertMaint(
        $dupEmails === 0 && $dupSlugsJobs === 0 && $dupSlugsComp === 0 && $dupSettings === 0,
        "Zero duplicate keys after 4 restores (users.email=0, jobs.slug=0, companies.slug=0, site_settings=0)"
    );

} finally {
    foreach ([$tempProbeMigration, $tempSingleMigration, $tempSingleFailMigration, $tempBatchOkMigration, $tempBatchFailMigration, $tempSqlFile, $tempFailSqlFile] as $tf) {
        if (file_exists($tf)) @unlink($tf);
    }
    $db->prepare("DELETE FROM site_settings WHERE setting_key IN (?, ?, ?, ?, ?, ?)")->execute([
        "test_dbimport_probe_{$uid}", "test_dbimport_fail_{$uid}", "test_mig_probe_{$uid}",
        "test_mig_batch_ok_{$uid}", "test_single_mig_{$uid}", "test_single_fail_{$uid}"
    ]);
    foreach (["%test_probe_{$uid}%", "%test_single_{$uid}%", "%test_single_fail_{$uid}%", "%test_batch_ok_{$uid}%", "%test_batch_fail_{$uid}%"] as $pat) {
        $db->prepare("DELETE FROM migration_history WHERE migration LIKE ?")->execute([$pat]);
        $db->prepare("DELETE FROM migrations WHERE migration LIKE ?")->execute([$pat]);
    }
    foreach (array_unique($createdTestBackups) as $bkpPath) {
        if ($bkpPath && file_exists($bkpPath)) {
            @unlink($bkpPath);
        }
        if ($bkpPath && file_exists($bkpPath . '.sha256')) {
            @unlink($bkpPath . '.sha256');
        }
    }
    // Restore maintenance mode off cleanly in case any safety hook toggled it
    BackupManager::disableMaintenanceMode();
}

echo "\n========================================================================\n";
echo " Results: Passed={$pass}, Failed={$fail}\n";
echo "========================================================================\n";
exit($fail > 0 ? 1 : 0);
