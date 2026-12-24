<?php
declare(strict_types=1);

/**
 * NexHire - Data Exchange (/admin/data-exchange) End-to-End Verification Suite
 * Covers jobs, recruiters, users: valid CSV/JSON, wrong columns, empty/header-only files,
 * CSV commas/quotes/emoji/Hindi UTF-8, 20,000-row chunking + revert, duplicate skip/update/reject
 * (single & multi-chunk atomic rollback), stopped import recovery, full revert verification,
 * downloadable error CSV + formula injection guard, and export secret stripping proof.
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
require_once dirname(__DIR__, 2) . '/app/Core/Crypto.php';
require_once dirname(__DIR__, 2) . '/app/Services/AuditService.php';
require_once dirname(__DIR__, 2) . '/app/Services/DataTransferService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/DataTransferController.php';

use App\Services\DataTransferService;

$pass = 0;
$fail = 0;
$notices = [];

set_error_handler(function (int $severity, string $message, string $file, int $line) use (&$notices): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    $notices[] = "{$message} in {$file}:{$line}";
    return false;
});

function assertDe(bool $cond, string $label): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$label}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$label}\n";
    }
}

function makeDeCsv(string $path, array $headers, array $rows, bool $bom = true): string {
    $fp = fopen($path, 'wb');
    if ($bom) {
        fwrite($fp, "\xEF\xBB\xBF");
    }
    fputcsv($fp, $headers);
    foreach ($rows as $r) {
        fputcsv($fp, $r);
    }
    fclose($fp);
    return $path;
}

function makeDeJson(string $path, array $rows): string {
    file_put_contents($path, json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    return $path;
}

function captureExport(string $entity, string $format, array $filters = []): string {
    $tmp = tempnam(sys_get_temp_dir(), 'de_exp_');
    $script = sprintf(
        'define("IN_UNIT_TEST", true); define("NEXHIRE_TEST_MODE", true); putenv("APP_ENV=testing"); $_ENV["APP_ENV"]="testing"; require_once %s; require_once %s; require_once %s; require_once %s; \App\Services\DataTransferService::export(%s, %s, %s);',
        var_export(dirname(__DIR__) . '/bootstrap.php', true),
        var_export(dirname(__DIR__, 2) . '/app/Core/Crypto.php', true),
        var_export(dirname(__DIR__, 2) . '/app/Services/AuditService.php', true),
        var_export(dirname(__DIR__, 2) . '/app/Services/DataTransferService.php', true),
        var_export($entity, true),
        var_export($format, true),
        var_export($filters, true)
    );
    $phpFile = $tmp . '.php';
    file_put_contents($phpFile, "<?php\n" . $script);
    $cmd = 'php ' . escapeshellarg($phpFile) . ' 2>&1';
    $out = (string)shell_exec($cmd);
    @unlink($tmp);
    @unlink($phpFile);
    return $out;
}

echo "========================================================================\n";
echo " NexHire Data Exchange (/admin/data-exchange) End-to-End Test Suite\n";
echo "========================================================================\n";

$db = getDB();
$uid = substr(bin2hex(random_bytes(4)), 0, 8);
$phoneDigits1 = str_pad((string)random_int(0, 99999), 5, '0', STR_PAD_LEFT);
$phoneDigits2 = str_pad((string)random_int(0, 99999), 5, '0', STR_PAD_LEFT);
$adminRow = $db->query("SELECT id, email FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$adminId = (int)($adminRow['id'] ?? 1);
$adminEmail = (string)($adminRow['email'] ?? 'admin@nexhire.com');

$tmpDir = sys_get_temp_dir() . '/nexhire_de_test_' . $uid;
mkdir($tmpDir, 0777, true);
$createdBatches = [];

try {
    // -----------------------------------------------------------------
    // 1. Empty File & Header-Only CSV
    // -----------------------------------------------------------------
    echo "\n--- 1. Empty File & Header-Only CSV ---\n";
    $emptyPath = $tmpDir . '/empty_0.csv';
    file_put_contents($emptyPath, '');
    $threwEmpty = false;
    try {
        DataTransferService::preview('jobs', $emptyPath, 'csv');
    } catch (Throwable $e) {
        $threwEmpty = str_contains($e->getMessage(), 'empty');
    }
    assertDe($threwEmpty, "0-byte CSV file throws descriptive empty-file exception");

    $headerOnlyPath = makeDeCsv($tmpDir . '/header_only.csv', ['title', 'company_name'], []);
    $threwHeaderOnly = false;
    try {
        DataTransferService::preview('users', $headerOnlyPath, 'csv');
    } catch (Throwable $e) {
        $threwHeaderOnly = str_contains($e->getMessage(), 'no data rows');
    }
    assertDe($threwHeaderOnly, "Header-only CSV throws descriptive no-data-rows exception");

    // -----------------------------------------------------------------
    // 2. Wrong Columns Across All 3 Entities
    // -----------------------------------------------------------------
    echo "\n--- 2. Wrong Columns Validation ---\n";
    foreach (['jobs', 'recruiters', 'users'] as $ent) {
        $wrongPath = makeDeCsv($tmpDir . "/wrong_{$ent}.csv", ['bogus_col_1', 'bogus_col_2'], [['a', 'b'], ['c', 'd']]);
        $prev = DataTransferService::preview($ent, $wrongPath, 'csv', 'skip');
        assertDe($prev['valid_count'] === 0 && $prev['invalid_count'] === 2 && $prev['can_execute'] === false, "Wrong columns rejected in preview for {$ent} (can_execute=false, invalid=2)");
    }

    // -----------------------------------------------------------------
    // 3. Special CSV Characters (BOM, Commas, Escaped Quotes, Emoji, Hindi)
    // -----------------------------------------------------------------
    echo "\n--- 3. CSV Commas, Quotes, Emoji, Hindi UTF-8 & Full Revert ---\n";
    $specialTitle = 'वरिष्ठ "PHP" डेवलपर, Laravel 🚀';
    $specialCompany = "टेक भारत \"Solutions\" {$uid}, Pvt Ltd";
    $specialRecEmail = "hindi_rec_{$uid}@example.test";
    $specialJobCsv = makeDeCsv(
        $tmpDir . '/special_jobs.csv',
        ['external_id', 'title', 'company_name', 'recruiter_email', 'city', 'salary_min', 'salary_max', 'skills', 'description'],
        [[
            "ext_sp_{$uid}",
            $specialTitle,
            $specialCompany,
            $specialRecEmail,
            'मुंबई, महाराष्ट्र',
            '1200000',
            '2400000',
            'PHP, "Laravel, Livewire", MySQL 🔥',
            'We need a "top-tier" engineer with 🚀 Hindi: हिंदी सपोर्ट & commas, inside.'
        ]],
        true
    );
    $prevSp = DataTransferService::preview('jobs', $specialJobCsv, 'csv', 'skip');
    assertDe($prevSp['valid_count'] === 1 && $prevSp['can_execute'] === true, "Special CSV (BOM/commas/quotes/emoji/Hindi) validates cleanly");

    $execSp = DataTransferService::executeImport('jobs', $specialJobCsv, 'csv', 'skip', $adminId);
    $createdBatches[] = (int)$execSp['batch_id'];
    $jCheck = $db->prepare("SELECT j.title, j.city, j.description, c.name AS cname FROM jobs j JOIN companies c ON c.id = j.company_id WHERE j.external_id = ?");
    $jCheck->execute(["ext_sp_{$uid}"]);
    $jr = $jCheck->fetch(PDO::FETCH_ASSOC);
    assertDe(
        is_array($jr) && $jr['title'] === $specialTitle && $jr['cname'] === $specialCompany && $jr['city'] === 'मुंबई, महाराष्ट्र',
        "UTF-8 Hindi, emoji, commas, and quotes preserved intact in MySQL"
    );

    $revSp = DataTransferService::revertBatch((int)$execSp['batch_id'], $adminId);
    $leftJobSp = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE external_id = 'ext_sp_{$uid}'")->fetchColumn();
    $stLeftComp = $db->prepare("SELECT COUNT(*) FROM companies WHERE name = ?");
    $stLeftComp->execute([$specialCompany]);
    $stLeftRec = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
    $stLeftRec->execute([$specialRecEmail]);
    assertDe(
        $revSp['deleted_created_records'] === 1 && $leftJobSp === 0 && (int)$stLeftComp->fetchColumn() === 0 && (int)$stLeftRec->fetchColumn() === 0,
        "Revert deletes created job AND cleans auto-created company + placeholder recruiter"
    );

    // -----------------------------------------------------------------
    // 4. Users Lifecycle: Valid, Admin Block, Error CSV Formula Guard, Skip/Update/Reject & Revert
    // -----------------------------------------------------------------
    echo "\n--- 4. Users: Valid, Duplicate Rules (skip/update/reject), Errors CSV & Revert ---\n";
    $u1 = "de_u1_{$uid}@example.test";
    $u2 = "de_u2_{$uid}@example.test";
    $uCsv1 = makeDeCsv($tmpDir . '/users_1.csv', ['full_name', 'email', 'mobile', 'role', 'status', 'bio', 'preferred_language'], [
        ['आर्यन शर्मा 🚀', $u1, '+9198765' . $phoneDigits1, 'jobseeker', 'active', 'Initial Bio, "Dev"', 'hi'],
        ['=cmd|\'/C calc\'!A0', 'not-an-email', '', 'jobseeker', 'active', 'bad email', 'en'],
        ['Bad Admin Elevation', "elev_{$uid}@example.test", '', 'admin', 'active', 'attempt admin', 'en'],
    ]);
    $uRes1 = DataTransferService::executeImport('users', $uCsv1, 'csv', 'skip', $adminId);
    $createdBatches[] = (int)$uRes1['batch_id'];
    assertDe($uRes1['imported_count'] === 1 && $uRes1['failed_count'] === 2, "Users import created 1 valid row and rejected 2 invalid/admin-role rows");

    ob_start();
    DataTransferService::exportBatchErrors((int)$uRes1['batch_id']);
    $errCsv = (string)ob_get_clean();
    assertDe(
        str_contains($errCsv, 'line_number') && str_contains($errCsv, "'=cmd|'/C calc'!A0") && !str_contains($errCsv, '"=cmd|') && str_contains($errCsv, 'Security violation'),
        "Batch errors CSV includes error reasons and escapes spreadsheet formulas (CWE-1236)"
    );

    $uCsv2 = makeDeCsv($tmpDir . '/users_2.csv', ['full_name', 'email', 'role', 'status', 'bio'], [
        ['आर्यन अपडेटेड', $u1, 'jobseeker', 'suspended', 'Updated Bio 🚀'],
        ['Admin Overwrite Guard', $adminEmail, 'jobseeker', 'suspended', 'Should fail'],
        ['Second Candidate', $u2, 'jobseeker', 'active', 'Created via update run'],
    ]);

    // 4a. Skip
    $uSkip = DataTransferService::executeImport('users', makeDeCsv($tmpDir . '/users_skip.csv', ['full_name', 'email', 'role', 'status', 'bio'], [
        ['आर्यन Skip Name', $u1, 'jobseeker', 'suspended', 'Skip Bio'],
        ['Skip Created User', $u2, 'jobseeker', 'active', 'New'],
    ]), 'csv', 'skip', $adminId);
    $createdBatches[] = (int)$uSkip['batch_id'];
    $u1NameAfterSkip = (string)$db->query("SELECT full_name FROM users WHERE email = '{$u1}'")->fetchColumn();
    assertDe($uSkip['skipped_count'] === 1 && $uSkip['imported_count'] === 1 && $u1NameAfterSkip === 'आर्यन शर्मा 🚀', "Duplicate rule 'skip' preserves existing user and creates new row");
    DataTransferService::revertBatch((int)$uSkip['batch_id'], $adminId);
    assertDe((int)$db->query("SELECT COUNT(*) FROM users WHERE email = '{$u2}'")->fetchColumn() === 0, "Revert of skip batch deletes only newly created u2 and keeps u1");

    // 4b. Update (plus admin protection)
    $uUpd = DataTransferService::executeImport('users', $uCsv2, 'csv', 'update', $adminId, ['allowed_update_fields' => ['full_name', 'bio']]);
    $createdBatches[] = (int)$uUpd['batch_id'];
    $u1UpdRow = $db->query("SELECT full_name, status, bio FROM users WHERE email = '{$u1}'")->fetch(PDO::FETCH_ASSOC);
    $adminStillActive = $db->query("SELECT status FROM users WHERE id = {$adminId}")->fetchColumn();
    assertDe(
        $uUpd['updated_count'] === 1 && $uUpd['imported_count'] === 1 && $uUpd['failed_count'] === 1 && $u1UpdRow['full_name'] === 'आर्यन अपडेटेड' && $u1UpdRow['status'] === 'active' && $adminStillActive === 'active',
        "Duplicate rule 'update' updates allowed fields only, preserves disallowed fields, and blocks admin overwrite"
    );
    $revUpd = DataTransferService::revertBatch((int)$uUpd['batch_id'], $adminId);
    $u1RevRow = $db->query("SELECT full_name, bio FROM users WHERE email = '{$u1}'")->fetch(PDO::FETCH_ASSOC);
    $u2Left = (int)$db->query("SELECT COUNT(*) FROM users WHERE email = '{$u2}'")->fetchColumn();
    assertDe(
        $revUpd['restored_updated_records'] === 1 && $revUpd['deleted_created_records'] === 1 && $u1RevRow['full_name'] === 'आर्यन शर्मा 🚀' && $u1RevRow['bio'] === 'Initial Bio, "Dev"' && $u2Left === 0,
        "Revert of update batch restores exact pre-import u1 values and deletes created u2"
    );

    // 4c. Single-chunk reject
    $rejectCsv = makeDeCsv($tmpDir . '/users_reject.csv', ['full_name', 'email', 'role'], [
        ['Should Roll Back', "rb_u_{$uid}@example.test", 'jobseeker'],
        ['Duplicate Trigger', $u1, 'jobseeker'],
    ]);
    $threwReject = false;
    try {
        DataTransferService::executeImport('users', $rejectCsv, 'csv', 'reject', $adminId);
    } catch (Throwable $e) {
        $threwReject = str_contains($e->getMessage(), "policy 'reject'");
    }
    $rbLeft = (int)$db->query("SELECT COUNT(*) FROM users WHERE email = 'rb_u_{$uid}@example.test'")->fetchColumn();
    assertDe($threwReject && $rbLeft === 0, "Single-chunk duplicate rule 'reject' throws and leaves 0 committed rows");

    // -----------------------------------------------------------------
    // 5. Recruiters Import (JSON + Update/Revert + Skip/Reject)
    // -----------------------------------------------------------------
    echo "\n--- 5. Recruiters Lifecycle (JSON Import, Update, Revert) ---\n";
    $recEmail = "de_rec_{$uid}@example.test";
    $recComp = "DeRec Corp {$uid}";
    $recJson = makeDeJson($tmpDir . '/recruiters.json', [[
        'full_name' => 'Priya Recruiter 🚀',
        'email' => $recEmail,
        'mobile' => '+9198201' . $phoneDigits2,
        'company_name' => $recComp,
        'designation' => 'Lead Recruiter',
        'industry' => 'IT',
        'city' => 'Pune',
        'status' => 'active'
    ]]);
    $recRes = DataTransferService::executeImport('recruiters', $recJson, 'json', 'skip', $adminId);
    $createdBatches[] = (int)$recRes['batch_id'];
    assertDe($recRes['imported_count'] === 1, "Recruiters JSON import creates recruiter user, profile, and company");

    $recUpdCsv = makeDeCsv($tmpDir . '/rec_upd.csv', ['full_name', 'email', 'company_name', 'bio'], [
        ['Priya Recruiter v2', $recEmail, $recComp, 'Updated Rec Bio']
    ]);
    $recUpd = DataTransferService::executeImport('recruiters', $recUpdCsv, 'csv', 'update', $adminId, ['allowed_update_fields' => ['full_name', 'bio']]);
    $createdBatches[] = (int)$recUpd['batch_id'];
    $revRecUpd = DataTransferService::revertBatch((int)$recUpd['batch_id'], $adminId);
    $recRestoredName = (string)$db->query("SELECT full_name FROM users WHERE email = '{$recEmail}'")->fetchColumn();
    assertDe($revRecUpd['restored_updated_records'] === 1 && $recRestoredName === 'Priya Recruiter 🚀', "Recruiter update revert restores original recruiter name");

    $revRecCreate = DataTransferService::revertBatch((int)$recRes['batch_id'], $adminId);
    $recUserLeft = (int)$db->query("SELECT COUNT(*) FROM users WHERE email = '{$recEmail}'")->fetchColumn();
    $recCompLeft = (int)$db->query("SELECT COUNT(*) FROM companies WHERE name = '{$recComp}'")->fetchColumn();
    assertDe($revRecCreate['deleted_created_records'] === 1 && $recUserLeft === 0 && $recCompLeft === 0, "Recruiter creation revert deletes user, recruiter_profile, AND auto-created company");

    // -----------------------------------------------------------------
    // 6. Multi-Chunk Reject Atomic Rollback & Stopped Import (Browser Closed)
    // -----------------------------------------------------------------
    echo "\n--- 6. Multi-Chunk Reject & Stopped Import Mid-Chunk Recovery ---\n";
    $mcRows = [];
    for ($i = 1; $i <= 260; $i++) {
        $mcRows[] = ["ext_mc_{$uid}_{$i}", "Job MC {$i}", "DeMcComp {$uid}", "demc_{$uid}@example.test", 'Mumbai', 'onsite', 'full_time', 'active'];
    }
    $mcRows[254][0] = "ext_mc_{$uid}_1"; // In-file dup on row 256 in chunk 2
    $mcCsv = makeDeCsv($tmpDir . '/mc_reject.csv', ['external_id', 'title', 'company_name', 'recruiter_email', 'city', 'work_type', 'job_type', 'status'], $mcRows);
    $mcInit = DataTransferService::startBatchImport('jobs', $mcCsv, 'csv', 'reject', $adminId);
    $createdBatches[] = (int)$mcInit['batch_id'];
    DataTransferService::processBatchChunk((int)$mcInit['batch_id'], $mcCsv, 'csv', 0, 250, 'reject', $adminId);
    $threwMcReject = false;
    try {
        DataTransferService::processBatchChunk((int)$mcInit['batch_id'], $mcCsv, 'csv', 250, 250, 'reject', $adminId);
    } catch (Throwable $e) {
        $threwMcReject = str_contains($e->getMessage(), 'Batch rejected');
    }
    $mcBatchStatus = (string)$db->query("SELECT status FROM data_import_batches WHERE id = " . (int)$mcInit['batch_id'])->fetchColumn();
    $mcJobsLeft = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE external_id LIKE 'ext_mc_{$uid}_%'")->fetchColumn();
    $mcCompLeft = (int)$db->query("SELECT COUNT(*) FROM companies WHERE name = 'DeMcComp {$uid}'")->fetchColumn();
    assertDe(
        $threwMcReject && $mcBatchStatus === 'failed' && $mcJobsLeft === 0 && $mcCompLeft === 0,
        "Multi-chunk reject on chunk 2 atomically rolls back chunk 1 rows and marks batch 'failed'"
    );

    // Stopped import (simulate browser closing after chunk 1 without finishBatch)
    $stopRows = [];
    for ($i = 1; $i <= 260; $i++) {
        $stopRows[] = ["ext_stop_{$uid}_{$i}", "Job Stop {$i}", "DeStopComp {$uid}", "destop_{$uid}@example.test", 'Delhi', 'remote', 'full_time', 'active'];
    }
    $stopCsv = makeDeCsv($tmpDir . '/stopped.csv', ['external_id', 'title', 'company_name', 'recruiter_email', 'city', 'work_type', 'job_type', 'status'], $stopRows);
    $stopInit = DataTransferService::startBatchImport('jobs', $stopCsv, 'csv', 'skip', $adminId);
    $createdBatches[] = (int)$stopInit['batch_id'];
    $stopC1 = DataTransferService::processBatchChunk((int)$stopInit['batch_id'], $stopCsv, 'csv', 0, 250, 'skip', $adminId);
    $stopStatus = (string)$db->query("SELECT status FROM data_import_batches WHERE id = " . (int)$stopInit['batch_id'])->fetchColumn();
    $stopInDb = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE external_id LIKE 'ext_stop_{$uid}_%'")->fetchColumn();
    assertDe($stopC1['imported'] === 250 && $stopStatus === 'processing' && $stopInDb === 250, "Stopped import after chunk 1 leaves batch in 'processing' with 250 partial rows");

    $revStop = DataTransferService::revertBatch((int)$stopInit['batch_id'], $adminId);
    $stopAfter = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE external_id LIKE 'ext_stop_{$uid}_%'")->fetchColumn();
    $stopCompAfter = (int)$db->query("SELECT COUNT(*) FROM companies WHERE name = 'DeStopComp {$uid}'")->fetchColumn();
    $stopRecAfter = (int)$db->query("SELECT COUNT(*) FROM users WHERE email = 'destop_{$uid}@example.test'")->fetchColumn();
    assertDe(
        $revStop['deleted_created_records'] === 250 && $stopAfter === 0 && $stopCompAfter === 0 && $stopRecAfter === 0,
        "Revert cleanly undoes abandoned 'processing' stopped import (jobs + company + placeholder recruiter)"
    );

    // -----------------------------------------------------------------
    // 7. Export Security Proof (Zero Secrets Leaked Across CSV & JSON)
    // -----------------------------------------------------------------
    echo "\n--- 7. Export Secret-Stripping Proof (CSV & JSON) ---\n";
    $sentSecret = "SECRET_2FA_KEY_{$uid}";
    $sentRecCode = "RECOVERY_HASH_{$uid}";
    $sentToken = "REMEMBER_TOK_{$uid}";
    $uRowBefore = $db->prepare("SELECT id, password_hash, two_factor_secret, two_factor_recovery_codes, remember_token FROM users WHERE email = ?");
    $uRowBefore->execute([$u1]);
    $u1Meta = $uRowBefore->fetch(PDO::FETCH_ASSOC);
    $db->prepare("UPDATE users SET two_factor_secret = ?, two_factor_recovery_codes = ?, remember_token = ? WHERE email = ?")
       ->execute([$sentSecret, $sentRecCode, $sentToken, $u1]);

    // Clean batch 1 u1 after testing export!
    foreach (['jobs', 'recruiters', 'users'] as $ent) {
        foreach (['csv', 'json'] as $fmt) {
            $expOut = captureExport($ent, $fmt, ['export_all' => true]);
            $needles = [
                'password_hash', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token',
                'reset_token', 'api_token', '$2y$10$', '$2y$04$', '$argon2id$', $sentSecret, $sentRecCode, $sentToken
            ];
            if (!empty($u1Meta['password_hash'])) {
                $needles[] = (string)$u1Meta['password_hash'];
            }
            $leaked = [];
            foreach ($needles as $n) {
                if ($n !== '' && stripos($expOut, $n) !== false) {
                    $leaked[] = $n;
                }
            }
            $hasFatal = stripos($expOut, 'Fatal error') !== false || stripos($expOut, 'Parse error') !== false;
            $validFormat = true;
            if ($fmt === 'json') {
                $decoded = json_decode($expOut, true);
                $validFormat = is_array($decoded) && json_last_error() === JSON_ERROR_NONE;
            }
            $containsExpectedUser = $ent !== 'users' || stripos($expOut, $u1) !== false;
            assertDe(
                strlen($expOut) > 10 && !$hasFatal && $validFormat && $containsExpectedUser && empty($leaked),
                "Export {$ent} ({$fmt}) valid, non-error, and contains 0 password hashes, 2FA secrets, recovery codes, or tokens"
            );
        }
    }

    // Revert user batch 1 cleanly now
    $revU1 = DataTransferService::revertBatch((int)$uRes1['batch_id'], $adminId);
    assertDe($revU1['deleted_created_records'] === 1 && (int)$db->query("SELECT COUNT(*) FROM users WHERE email = '{$u1}'")->fetchColumn() === 0, "Final user batch revert leaves 0 test users");

    // -----------------------------------------------------------------
    // 8. 20,000 Rows Chunked Import + Revert Benchmark
    // -----------------------------------------------------------------
    echo "\n--- 8. 20,000-Row Chunked Import & Full Revert ---\n";
    $rows20k = [];
    for ($i = 1; $i <= 20000; $i++) {
        $rows20k[] = ["ext_20k_{$uid}_{$i}", "Scale Engineer {$i}", "ScaleCorp {$uid}", "scale_{$uid}@example.test", 'Bengaluru', 'remote', 'full_time', 'active'];
    }
    $csv20k = makeDeCsv($tmpDir . '/jobs_20k.csv', ['external_id', 'title', 'company_name', 'recruiter_email', 'city', 'work_type', 'job_type', 'status'], $rows20k);

    $tP0 = microtime(true);
    $prev20k = DataTransferService::preview('jobs', $csv20k, 'csv', 'skip');
    $tPrev = round(microtime(true) - $tP0, 3);
    assertDe($prev20k['total_rows'] === 20000 && $prev20k['valid_count'] === 20000 && $tPrev < 10.0, "20,000-row dry-run preview completed cleanly in {$tPrev}s (< 10s)");

    $tI0 = microtime(true);
    $init20k = DataTransferService::startBatchImport('jobs', $csv20k, 'csv', 'skip', $adminId);
    $createdBatches[] = (int)$init20k['batch_id'];
    $off = 0; $cSize = (int)$init20k['chunk_size']; $chunks = 0; $totalImp = 0;
    while ($off < 20000) {
        $chunks++;
        $cr = DataTransferService::processBatchChunk((int)$init20k['batch_id'], $csv20k, 'csv', $off, $cSize, 'skip', $adminId);
        $totalImp += (int)($cr['imported'] ?? 0);
        $off = (int)$cr['next_offset'];
        if (!empty($cr['is_done'])) break;
    }
    DataTransferService::finalizeBatchImport((int)$init20k['batch_id'], true, null, $csv20k);
    $tImp = round(microtime(true) - $tI0, 3);
    $inDb20k = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE external_id LIKE 'ext_20k_{$uid}_%'")->fetchColumn();
    assertDe($chunks === 80 && $totalImp === 20000 && $inDb20k === 20000, "20,000 rows imported across {$chunks} x {$cSize}-row chunks in {$tImp}s (DB count={$inDb20k})");

    $tR0 = microtime(true);
    $rev20k = DataTransferService::revertBatch((int)$init20k['batch_id'], $adminId);
    $tRev = round(microtime(true) - $tR0, 3);
    $left20k = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE external_id LIKE 'ext_20k_{$uid}_%'")->fetchColumn();
    $leftComp20k = (int)$db->query("SELECT COUNT(*) FROM companies WHERE name = 'ScaleCorp {$uid}'")->fetchColumn();
    $leftRec20k = (int)$db->query("SELECT COUNT(*) FROM users WHERE email = 'scale_{$uid}@example.test'")->fetchColumn();
    assertDe(
        $rev20k['deleted_created_records'] === 20000 && $left20k === 0 && $leftComp20k === 0 && $leftRec20k === 0,
        "20,000-row batch revert deleted all 20,000 jobs + company + placeholder recruiter in {$tRev}s (0 left)"
    );

    assertDe(empty($notices), "Zero PHP notices/warnings emitted (e.g. UTF-8 iconv transliteration): " . count($notices));
} finally {
    // Cleanup temporary files & test batches
    foreach ($createdBatches as $bId) {
        $db->prepare("DELETE FROM data_import_batch_items WHERE batch_id = ?")->execute([$bId]);
        $db->prepare("DELETE FROM data_import_batches WHERE id = ?")->execute([$bId]);
    }
    array_map('unlink', glob($tmpDir . '/*') ?: []);
    @rmdir($tmpDir);
}

echo "\n========================================================================\n";
echo " Results: Passed={$pass}, Failed={$fail}\n";
echo "========================================================================\n";
exit($fail > 0 ? 1 : 0);
