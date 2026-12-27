<?php
declare(strict_types=1);

/**
 * Stage 12 Deep Edge-Case & Integrity End-to-End Verification Suite:
 * 1. Full backup archives BOTH public/uploads and all writable/uploads subdirs
 * 2. Restore TWICE onto an empty 0-table DB + empty uploads (replace x2 -> identical row & file counts, 0 duplicates)
 * 3. Merge restore onto an empty 0-table DB (creates missing live tables from staging cleanly)
 * 4. Interrupted chunked restore crash-replay (slice_in_progress=true replay without 1062 errors)
 * 5. Tampered ZIP rejection (mutated database.sql + unverified extra entry)
 * 6. CWE-1236 leading-whitespace formula neutralization across CSV, XLSX, and Report exporters
 * 7. Imported placeholder recruiters use Argon2id hashes & persisted batch duplicate_rule integrity
 */

define('IN_UNIT_TEST', true);
define('NEXHIRE_TEST_MODE', true);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';

use App\Services\DataTransfer\SpreadsheetXlsxService;
use App\Services\DataTransferService;
use App\Services\ReportExportService;
use Tests\Support\SelfContainedTestBootstrap;

if (!class_exists('BackupManager', false)) {
    require_once __DIR__ . '/../../app/Core/BackupManager.php';
}

SelfContainedTestBootstrap::prepareEnvironment();
SelfContainedTestBootstrap::ensureReady();

$pass = 0;
$fail = 0;

function assertS12(bool $cond, string $msg): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$msg}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$msg}\n";
    }
}

function rrmdirS12(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($dir);
}

function countNonHtaccessFilesS12(string $dir): int {
    if (!is_dir($dir)) {
        return 0;
    }
    $count = 0;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($it as $item) {
        if ($item->isFile() && !in_array($item->getFilename(), ['.htaccess', 'index.html', '.gitkeep'], true)) {
            $count++;
        }
    }
    return $count;
}

function snapshotDbCounts(PDO $db): array {
    $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    sort($tables);
    $totalRows = 0;
    $perTable = [];
    foreach ($tables as $t) {
        $cnt = (int)$db->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
        $perTable[$t] = $cnt;
        $totalRows += $cnt;
    }
    return [
        'tables' => $tables,
        'table_count' => count($tables),
        'total_rows' => $totalRows,
        'per_table' => $perTable,
    ];
}

function dropAllTablesS12(PDO $db): void {
    $db->exec("SET FOREIGN_KEY_CHECKS = 0");
    $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) {
        $db->exec("DROP TABLE IF EXISTS `{$t}`");
    }
    $views = $db->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($views as $v) {
        $db->exec("DROP VIEW IF EXISTS `{$v}`");
    }
    $db->exec("SET FOREIGN_KEY_CHECKS = 1");
}

function runSandboxOp(string $sandboxRoot, string $backupDir, string $dbName, string $phpCode, bool $skipAutoSchema = false): array {
    $runner = $sandboxRoot . '/_runner_' . bin2hex(random_bytes(4)) . '.php';
    $repoRoot = realpath(__DIR__ . '/../..');
    $skipEnvVal = $skipAutoSchema ? '1' : '0';
    $bootstrapCode = <<<PHP
<?php
declare(strict_types=1);
define('IN_UNIT_TEST', true);
define('NEXHIRE_TEST_MODE', true);
define('ROOT_PATH', %s);
define('APP_PATH', %s);
define('PUBLIC_PATH', %s);
define('VIEWS_PATH', %s);
define('UPLOAD_PATH', %s);
define('DB_NAME', %s);
putenv('APP_ENV=testing');
putenv('NEXHIRE_THROWAWAY_DB=0');
putenv('NEXHIRE_SKIP_AUTO_SCHEMA={$skipEnvVal}');
putenv('DB_NAME=' . %s);
putenv('DB_TEST_NAME=' . %s);
\$_ENV['APP_ENV'] = 'testing';
\$_ENV['NEXHIRE_THROWAWAY_DB'] = '0';
\$_ENV['DB_NAME'] = %s;
\$_ENV['DB_TEST_NAME'] = %s;
\$_SERVER['DB_NAME'] = %s;
\$_SERVER['DB_TEST_NAME'] = %s;
require_once %s;
if (!class_exists('BackupManager', false)) {
    require_once %s;
}
\BackupManager::setBackupDir(%s);
try {
    \$res = (static function () {
        {$phpCode}
    })();
    echo "\n__JSON__=" . json_encode(\$res, JSON_UNESCAPED_UNICODE) . "\n";
} catch (Throwable \$e) {
    echo "\n__JSON__=" . json_encode(['__exception' => \$e->getMessage(), '__trace' => \$e->getFile() . ':' . \$e->getLine()]) . "\n";
    exit(1);
}
PHP;

    $compiled = sprintf(
        $bootstrapCode,
        var_export($sandboxRoot, true),
        var_export($repoRoot . '/app', true),
        var_export($sandboxRoot . '/public', true),
        var_export($repoRoot . '/app/Views', true),
        var_export($sandboxRoot . '/public/uploads', true),
        var_export($dbName, true),
        var_export($dbName, true),
        var_export($dbName, true),
        var_export($dbName, true),
        var_export($dbName, true),
        var_export($dbName, true),
        var_export($dbName, true),
        var_export($repoRoot . '/tests/bootstrap.php', true),
        var_export($repoRoot . '/app/Core/BackupManager.php', true),
        var_export($backupDir, true)
    );
    file_put_contents($runner, $compiled);
    $cmd = 'php ' . escapeshellarg($runner) . ' 2>&1';
    $out = (string)shell_exec($cmd);
    @unlink($runner);
    $decoded = null;
    if (preg_match('/__JSON__=(\{.*\})/s', $out, $m)) {
        $decoded = json_decode($m[1], true);
    }
    return ['raw' => $out, 'data' => is_array($decoded) ? $decoded : null];
}

echo "========================================================================\n";
echo " NexHire Stage 12 Deep Verification Suite (Backup + Restore + Exchange)\n";
echo "========================================================================\n\n";

function diffTableCountsS12(array $expected, array $actual, array $ignoredTables = []): array {
    $diffs = [];
    $all = array_unique(array_merge(array_keys($expected), array_keys($actual)));
    sort($all);
    foreach ($all as $t) {
        if (in_array($t, $ignoredTables, true)) {
            continue;
        }
        $e = $expected[$t] ?? null;
        $a = $actual[$t] ?? null;
        if ($e !== $a) {
            $diffs[$t] = ['expected' => $e, 'actual' => $a];
        }
    }
    return $diffs;
}

$auditLogTables = ['activity_log', 'audit_logs', 'admin_audit_logs', 'activity_logs', 'security_audit_logs'];
$db = getDB();
$dbName = (string)$db->query("SELECT DATABASE()")->fetchColumn();
if (preg_match('/^(nexhire_throwaway_.*|.*(_testing|_test))$/i', $dbName) !== 1) {
    fwrite(STDERR, "REFUSING TO RUN ON NON-TEST DATABASE: {$dbName}\n");
    exit(1);
}

$uid = bin2hex(random_bytes(4));
$sandboxRoot = sys_get_temp_dir() . '/nh_s12_sandbox_' . $uid;
$backupDir = $sandboxRoot . '/writable/backups';
$uploadSeedFiles = [
    'public/uploads/logos/s12_logo_' . $uid . '.png' => "PNG_MOCK_{$uid}",
    'writable/uploads/resumes/s12_cv_' . $uid . '.pdf' => "%PDF-1.4 resume {$uid}",
    'writable/uploads/documents/s12_doc_' . $uid . '.pdf' => "%PDF-1.4 doc {$uid}",
    'writable/uploads/kyc/s12_kyc_' . $uid . '.pdf' => "%PDF-1.4 kyc {$uid}",
    'writable/uploads/reports/proofs/s12_proof_' . $uid . '.png' => "PROOF_PNG_{$uid}",
    'writable/uploads/screenshots/s12_shot_' . $uid . '.png' => "SHOT_PNG_{$uid}",
];

$markerKey = '__s12_restore_marker_' . $uid;
$createdBackupFile = '';

try {
    @mkdir($backupDir, 0775, true);
    foreach ($uploadSeedFiles as $rel => $bytes) {
        $abs = $sandboxRoot . '/' . $rel;
        @mkdir(dirname($abs), 0775, true);
        file_put_contents($abs, $bytes);
    }
    @mkdir($sandboxRoot . '/writable/logs', 0775, true);
    @mkdir($sandboxRoot . '/writable/cache', 0775, true);
    @mkdir($sandboxRoot . '/writable/sessions', 0775, true);

    $db->prepare("DELETE FROM site_settings WHERE setting_key = ?")->execute([$markerKey]);
    $db->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)")
       ->execute([$markerKey, 'stage12_ok_' . $uid]);

    $baselineDb = snapshotDbCounts($db);
    echo "Baseline DB ({$dbName}): {$baselineDb['table_count']} tables, {$baselineDb['total_rows']} rows\n";

    // -----------------------------------------------------------------
    // 1. Create Full Backup (DB + Public Uploads + All Private Upload Categories)
    // -----------------------------------------------------------------
    echo "\n--- 1. Full Backup Creation & Private Uploads Verification ---\n";
    $bkpRun = runSandboxOp($sandboxRoot, $backupDir, $dbName, <<<'PHP'
return \BackupManager::createBackup('s12_site', 'full', false, ['exclude_code' => true]);
PHP
    );
    $bkpRes = $bkpRun['data'] ?? [];
    $createdBackupFile = (string)($bkpRes['file'] ?? '');
    if (empty($bkpRes['success']) || $createdBackupFile === '') {
        echo "  [DEBUG createBackup raw output]:\n" . substr((string)$bkpRun['raw'], 0, 1500) . "\n";
        assertS12(false, "Full backup created in isolated sandbox (aborting backup-dependent steps)");
        throw new RuntimeException('Stage 12 sandbox backup creation failed');
    }
    assertS12(true, "Full backup created in isolated sandbox: {$createdBackupFile}");

    $zip = new ZipArchive();
    $opened = $createdBackupFile !== '' && $zip->open($backupDir . '/' . $createdBackupFile) === true;
    $hasAllEntries = $opened
        && $zip->locateName('database.sql') !== false
        && $zip->locateName('manifest.json') !== false
        && $zip->locateName('uploads/logos/s12_logo_' . $uid . '.png') !== false
        && $zip->locateName('private_uploads/resumes/s12_cv_' . $uid . '.pdf') !== false
        && $zip->locateName('private_uploads/documents/s12_doc_' . $uid . '.pdf') !== false
        && $zip->locateName('private_uploads/kyc/s12_kyc_' . $uid . '.pdf') !== false
        && $zip->locateName('private_uploads/reports/proofs/s12_proof_' . $uid . '.png') !== false
        && $zip->locateName('private_uploads/screenshots/s12_shot_' . $uid . '.png') !== false;
    if ($opened) {
        $zip->close();
    }
    assertS12($hasAllEntries, "ZIP archive contains database.sql + manifest.json + 1 public logo + 5 private upload categories (resumes, documents, kyc, reports/proofs, screenshots)");

    // -----------------------------------------------------------------
    // 2. Empty Site -> Restore TWICE ('replace' x2) -> Identical Counts
    // -----------------------------------------------------------------
    echo "\n--- 2. Restore TWICE onto Empty Site (0 tables + 0 uploads) ---\n";
    dropAllTablesS12($db);
    rrmdirS12($sandboxRoot . '/public/uploads');
    rrmdirS12($sandboxRoot . '/writable/uploads');
    $emptyDb = snapshotDbCounts($db);
    assertS12(
        $emptyDb['table_count'] === 0 && countNonHtaccessFilesS12($sandboxRoot . '/public/uploads') === 0 && countNonHtaccessFilesS12($sandboxRoot . '/writable/uploads') === 0,
        "Verified completely empty pre-restore site (0 tables, 0 public files, 0 private files)"
    );

    $codeRestore1 = sprintf('return \BackupManager::restore(%s, "replace");', var_export($createdBackupFile, true));
    $rst1Run = runSandboxOp($sandboxRoot, $backupDir, $dbName, $codeRestore1, true);
    $rst1 = $rst1Run['data'] ?? [];
    $snap1 = snapshotDbCounts($db);
    $pub1 = countNonHtaccessFilesS12($sandboxRoot . '/public/uploads');
    $priv1 = countNonHtaccessFilesS12($sandboxRoot . '/writable/uploads');
    $markerVal1 = (string)$db->query("SELECT setting_value FROM site_settings WHERE setting_key = " . $db->quote($markerKey))->fetchColumn();
    $diff1 = diffTableCountsS12($baselineDb['per_table'], $snap1['per_table'], $auditLogTables);
    if (!empty($diff1)) {
        echo "  [INFO Restore #1 table diffs]: " . json_encode($diff1) . "\n";
    }
    assertS12(
        !empty($rst1['success']) && $snap1['table_count'] === $baselineDb['table_count']
        && empty($diff1) && $pub1 === 1 && $priv1 === 5
        && $markerVal1 === 'stage12_ok_' . $uid,
        "Restore #1 from empty state matches exact baseline per-table row counts ({$snap1['table_count']} tables, {$snap1['total_rows']} rows incl. restore audit log, {$pub1} public, {$priv1} private)"
    );

    $rst2Run = runSandboxOp($sandboxRoot, $backupDir, $dbName, $codeRestore1);
    $rst2 = $rst2Run['data'] ?? [];
    $snap2 = snapshotDbCounts($db);
    $pub2 = countNonHtaccessFilesS12($sandboxRoot . '/public/uploads');
    $priv2 = countNonHtaccessFilesS12($sandboxRoot . '/writable/uploads');
    assertS12(
        !empty($rst2['success']) && $snap2['per_table'] === $snap1['per_table'] && $snap2['total_rows'] === $snap1['total_rows']
        && $pub2 === 1 && $priv2 === 5,
        "Restore #2 (idempotent second full restore) preserves exact identical per-table row counts ({$snap2['total_rows']} rows, 0 duplicates)"
    );

    // -----------------------------------------------------------------
    // 3. Merge Restore onto Empty 0-Table DB
    // -----------------------------------------------------------------
    echo "\n--- 3. Merge Restore onto Empty 0-Table DB ---\n";
    dropAllTablesS12($db);
    rrmdirS12($sandboxRoot . '/public/uploads');
    rrmdirS12($sandboxRoot . '/writable/uploads');

    $codeMerge = sprintf('return \BackupManager::restore(%s, "merge");', var_export($createdBackupFile, true));
    $mrgRun = runSandboxOp($sandboxRoot, $backupDir, $dbName, $codeMerge, true);
    $mrgRes = $mrgRun['data'] ?? [];
    $snapMrg = snapshotDbCounts($db);
    $stgLeft = array_filter($snapMrg['tables'], static fn ($t) => str_starts_with((string)$t, 'stg_rst_') || str_starts_with((string)$t, 'tmp_rst_'));
    $diffMrg = diffTableCountsS12($baselineDb['per_table'], $snapMrg['per_table'], $auditLogTables);
    if (!empty($diffMrg)) {
        echo "  [INFO Merge table diffs]: " . json_encode($diffMrg) . "\n";
    }
    assertS12(
        !empty($mrgRes['success']) && $snapMrg['table_count'] === $baselineDb['table_count']
        && empty($diffMrg) && empty($stgLeft)
        && countNonHtaccessFilesS12($sandboxRoot . '/writable/uploads') === 5,
        "Merge restore onto 0-table DB creates all {$snapMrg['table_count']} tables cleanly ({$snapMrg['total_rows']} rows incl. restore audit logs, 0 leftover staging tables)"
    );

    // -----------------------------------------------------------------
    // 4. Interrupted Chunked Restore Crash-Replay Simulation
    // -----------------------------------------------------------------
    echo "\n--- 4. Interrupted Chunked Restore Crash-Replay Test ---\n";
    $startCode = sprintf('return \BackupManager::startChunkedRestore(%s, "replace");', var_export($createdBackupFile, true));
    $cStartRun = runSandboxOp($sandboxRoot, $backupDir, $dbName, $startCode);
    $cStart = $cStartRun['data'] ?? [];
    $jobId = (string)($cStart['job_id'] ?? '');
    assertS12(!empty($cStart['success']) && $jobId !== '', "Chunked restore job initialized: {$jobId}");

    $step1Code = sprintf('return \BackupManager::stepChunkedRestore(%s, ["max_statements" => 25, "slice_budget_sec" => 5.0]);', var_export($jobId, true));
    $s1Run = runSandboxOp($sandboxRoot, $backupDir, $dbName, $step1Code);
    $s1 = $s1Run['data'] ?? [];
    assertS12(!empty($s1['success']) && empty($s1['completed']), "Slice 1 ran cleanly and paused mid-restore");

    // Simulate process kill BEFORE next sql_offset checkpoint while tmp_rst_* rows exist
    $statePath = $backupDir . '/jobs/job_' . $jobId . '.json';
    $state = json_decode((string)file_get_contents($statePath), true);
    $state['slice_in_progress'] = true;
    $state['sql_offset'] = 0; // force full replay of already-executed statements!
    file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT));

    $loops = 0;
    $finalStep = [];
    $replayErrors = [];
    while ($loops < 100) {
        $loops++;
        $stepNCode = sprintf('return \BackupManager::stepChunkedRestore(%s, ["max_statements" => 250, "slice_budget_sec" => 5.0]);', var_export($jobId, true));
        $snRun = runSandboxOp($sandboxRoot, $backupDir, $dbName, $stepNCode);
        $finalStep = $snRun['data'] ?? [];
        if (empty($finalStep['success'])) {
            $replayErrors[] = (string)($finalStep['error'] ?? ($finalStep['__exception'] ?? 'unknown error'));
            break;
        }
        if (!empty($finalStep['completed'])) {
            break;
        }
    }
    $snapChunk = snapshotDbCounts($db);
    $maintFlagExists = is_file($backupDir . '/maintenance.flag');
    $tmpLeft = array_filter($snapChunk['tables'], static fn ($t) => str_starts_with((string)$t, 'tmp_rst_') || str_starts_with((string)$t, 'stg_rst_'));
    assertS12(
        empty($replayErrors) && !empty($finalStep['completed']) && !$maintFlagExists
        && $snapChunk['table_count'] === $baselineDb['table_count'] && empty($tmpLeft),
        "Chunked restore recovered from forced sql_offset=0 crash replay in {$loops} steps with 0 errors and cleared maintenance.flag"
    );

    // -----------------------------------------------------------------
    // 5. Tampered ZIP Integrity Rejection
    // -----------------------------------------------------------------
    echo "\n--- 5. Tampered ZIP Rejection ---\n";
    $tamperedSqlFile = 'tampered_sql_' . $uid . '.zip';
    copy($backupDir . '/' . $createdBackupFile, $backupDir . '/' . $tamperedSqlFile);
    $tz1 = new ZipArchive();
    $tz1->open($backupDir . '/' . $tamperedSqlFile);
    $tz1->addFromString('database.sql', "-- tampered\nDROP TABLE users;\n");
    $tz1->close();

    $tamperRun1 = runSandboxOp($sandboxRoot, $backupDir, $dbName, sprintf('return \BackupManager::restore(%s, "replace");', var_export($tamperedSqlFile, true)));
    $t1Res = $tamperRun1['data'] ?? [];
    assertS12(empty($t1Res['success']) && !is_file($backupDir . '/maintenance.flag'), "Tampered database.sql rejected before touching live DB: " . ($t1Res['error'] ?? 'rejected'));

    $tamperedExtraFile = 'tampered_extra_' . $uid . '.zip';
    copy($backupDir . '/' . $createdBackupFile, $backupDir . '/' . $tamperedExtraFile);
    $tz2 = new ZipArchive();
    $tz2->open($backupDir . '/' . $tamperedExtraFile);
    $tz2->addFromString('unexpected_shell.php', "<?php echo 1;\n");
    $tz2->close();

    $tamperRun2 = runSandboxOp($sandboxRoot, $backupDir, $dbName, sprintf('return \BackupManager::inspectBackup(%s);', var_export($tamperedExtraFile, true)));
    $t2Res = $tamperRun2['data'] ?? [];
    assertS12(empty($t2Res['valid']), "Archive with unmanifested extra entry rejected by inspectBackup(): " . ($t2Res['error'] ?? 'rejected'));

    // -----------------------------------------------------------------
    // 6. CWE-1236 Formula Neutralization & Argon2id Placeholder Hashes
    // -----------------------------------------------------------------
    echo "\n--- 6. CWE-1236 Leading-Whitespace Guard & Argon2id Placeholder Hashes ---\n";
    $cwePayloads = [" =CMD('calc')", "\t+1+1", "\r@SUM(A1:A2)", "\x0B-2*3"];
    $cweAllOk = true;
    foreach ($cwePayloads as $p) {
        if (!str_starts_with(DataTransferService::sanitizeCsvCell($p), "'")) {
            $cweAllOk = false;
        }
        if (!str_starts_with(SpreadsheetXlsxService::sanitizeCellString($p), "'")) {
            $cweAllOk = false;
        }
        if (!str_starts_with(ReportExportService::sanitizeCell($p), "'")) {
            $cweAllOk = false;
        }
    }
    $benignOk = DataTransferService::sanitizeCsvCell('Bengaluru, India') === 'Bengaluru, India'
        && SpreadsheetXlsxService::sanitizeCellString('Senior PHP Developer') === 'Senior PHP Developer'
        && ReportExportService::sanitizeCell('2026-12-24') === '2026-12-24';
    assertS12($cweAllOk && $benignOk, "CSV, XLSX, and Report exporters prefix leading-whitespace formula payloads with apostrophe without corrupting safe strings");

    $impCsv = $sandboxRoot . '/argon_recruiter_' . $uid . '.csv';
    $recEmail = "s12_ph_{$uid}@example.test";
    $fh = fopen($impCsv, 'wb');
    fputcsv($fh, ['external_id', 'title', 'company_name', 'recruiter_email', 'city', 'work_type', 'job_type', 'status']);
    fputcsv($fh, ["ext_s12_{$uid}", "Backend Engineer {$uid}", "S12Comp {$uid}", $recEmail, 'Pune', 'remote', 'full_time', 'active']);
    fclose($fh);

    $adminId = (int)$db->query("SELECT id FROM users ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1;
    $impRes = DataTransferService::executeImport('jobs', $impCsv, 'csv', 'skip', $adminId);
    $phHash = (string)$db->query("SELECT password_hash FROM users WHERE email = " . $db->quote($recEmail))->fetchColumn();
    $batchMeta = DataTransferService::findBatchMeta((int)($impRes['batch_id'] ?? 0));
    assertS12(
        !empty($impRes['batch_id']) && str_starts_with($phHash, '$argon2id$') && ($batchMeta['duplicate_rule'] ?? '') === 'skip',
        "Placeholder recruiter created via Data Exchange uses Argon2id hash and batch meta records duplicate_rule"
    );

    if (!empty($impRes['batch_id'])) {
        DataTransferService::revertBatch((int)$impRes['batch_id'], $adminId);
        $db->prepare("DELETE FROM data_import_batch_items WHERE batch_id = ?")->execute([(int)$impRes['batch_id']]);
        $db->prepare("DELETE FROM data_import_batches WHERE id = ?")->execute([(int)$impRes['batch_id']]);
    }
    $leftPh = (int)$db->query("SELECT COUNT(*) FROM users WHERE email = " . $db->quote($recEmail))->fetchColumn();
    assertS12($leftPh === 0, "Placeholder recruiter & job batch reverted cleanly (0 leftover users)");
} finally {
    try {
        $db->prepare("DELETE FROM site_settings WHERE setting_key = ?")->execute([$markerKey]);
    } catch (Throwable $e) {
    }
    rrmdirS12($sandboxRoot);
}

echo "\n========================================================================\n";
echo " Stage 12 Deep E2E Summary: Passed={$pass}, Failed={$fail}\n";
echo "========================================================================\n";
exit($fail > 0 ? 1 : 0);
