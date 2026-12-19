<?php
declare(strict_types=1);

/**
 * Priority 4 Verification Suite:
 * 1. Soft deletes (deleted_at, deleted_by) across users, companies, jobs, job_applications:
 *    - Default reads/searches/SEO exclude soft-deleted records
 *    - Child relational records remain preserved (no ON DELETE CASCADE wipeout)
 *    - withTrashed() / onlyTrashed() / restore() work cleanly
 *    - Permanent user delete blocks accounts with financial or hiring records
 * 2. Field-level AES-256-GCM encryption + keyed HMAC-SHA256 blind-index lookup:
 *    - users.mobile (+ mobile_hash), jobseeker_profiles.{date_of_birth,address},
 *      recruiter_profiles.{phone,alternate_phone}, companies.{phone,address,pan,gstin,cin,kyc_document_hash},
 *      contact_messages.phone
 *    - Raw DB values use 'enc2:' ciphertext (zero plaintext leakage)
 *    - Model & service reads decrypt transparently
 *    - Cross-column AAD swap & GCM tag tampering fail closed
 */

define('IN_UNIT_TEST', true);
define('NEXHIRE_TEST_MODE', true);
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Crypto.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/CacheInvalidator.php';
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AuditService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdMarketplaceService.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Profile.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Models/Application.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminController.php';

use App\Core\Crypto;

$pass = 0;
$fail = 0;

function assertP4(bool $cond, string $label): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$label}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$label}\n";
    }
}

class P4TestAdminController extends AdminController {
    public int $lastStatusCode = 200;
    public ?array $lastJson = null;

    public function __construct() {
        // Bypass parent constructor auth redirect in unit test context
    }

    protected function requireRole(string ...$roles): void {}
    protected function validateCsrf(): bool { return true; }
    protected function isAjax(): bool { return true; }

    public function json(mixed $data, int $status = 200): void {
        $this->lastStatusCode = $status;
        $this->lastJson = is_array($data) ? $data : null;
    }

    public function redirect(string $url): void {}
    public function back(): void {}
}

echo "\n========================================================================\n";
echo " NexHire Priority 4: Soft Deletes & PII/KYC Field Encryption Verification\n";
echo "========================================================================\n";

$db = getDB();
$userModel = new User();
$profileModel = new Profile();
$companyModel = new Company();
$jobModel = new Job();
$appModel = new Application();

$adminRow = $db->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' AND deleted_at IS NULL ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$adminId = $adminRow ? (int)$adminRow['id'] : 1;

Session::set('user_id', $adminId);
Session::set('user_role', ROLE_ADMIN);

// ---------------------------------------------------------
// SECTION 1: Schema & Live Unencrypted Sweep
// ---------------------------------------------------------
echo "\n--- Section 1: Schema Columns, Indexes & Zero Plaintext Leak ---\n";

foreach (['users', 'companies', 'jobs', 'job_applications'] as $tbl) {
    $cols = $db->query("SHOW COLUMNS FROM `{$tbl}`")->fetchAll(PDO::FETCH_COLUMN);
    assertP4(in_array('deleted_at', $cols, true) && in_array('deleted_by', $cols, true), "Table '{$tbl}' contains deleted_at and deleted_by columns");
}

$mobHashIdx = $db->query("SHOW INDEX FROM `users` WHERE Key_name = 'uq_users_mobile_hash'")->fetchAll(PDO::FETCH_ASSOC);
assertP4(!empty($mobHashIdx) && (int)$mobHashIdx[0]['Non_unique'] === 0, "UNIQUE KEY uq_users_mobile_hash exists on users.mobile_hash");

$plainSweeps = [
    ['table' => 'users',              'col' => 'mobile'],
    ['table' => 'users',              'col' => 'two_factor_secret'],
    ['table' => 'jobseeker_profiles', 'col' => 'date_of_birth'],
    ['table' => 'jobseeker_profiles', 'col' => 'address'],
    ['table' => 'recruiter_profiles', 'col' => 'phone'],
    ['table' => 'recruiter_profiles', 'col' => 'alternate_phone'],
    ['table' => 'companies',          'col' => 'phone'],
    ['table' => 'companies',          'col' => 'address'],
    ['table' => 'companies',          'col' => 'pan'],
    ['table' => 'companies',          'col' => 'gstin'],
    ['table' => 'companies',          'col' => 'cin'],
    ['table' => 'companies',          'col' => 'kyc_document_hash'],
    ['table' => 'contact_messages',   'col' => 'phone'],
];
// Verify the primary local/audit databases (.env DB_NAME & nexhire_db) have ZERO plaintext PII/KYC rows remaining
$liveDbCandidates = array_values(array_unique(array_filter([
    isset($mainEnv['DB_NAME']) ? trim((string)$mainEnv['DB_NAME']) : 'nexhire_audit_dba',
    'nexhire_db',
])));
foreach ($liveDbCandidates as $liveDbName) {
    try {
        $livePdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname={$liveDbName};charset=" . DB_CHARSET,
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        foreach ($plainSweeps as $sw) {
            $cnt = (int)$livePdo->query("SELECT COUNT(*) FROM `{$sw['table']}` WHERE `{$sw['col']}` IS NOT NULL AND `{$sw['col']}` <> '' AND `{$sw['col']}` NOT LIKE 'enc2:%'")->fetchColumn();
            assertP4($cnt === 0, "Zero plaintext rows remain in {$liveDbName}.{$sw['table']}.{$sw['col']} (plain={$cnt})");
        }
    } catch (\Throwable $e) {
        assertP4(false, "Live DB plaintext sweep check failed for {$liveDbName}: " . $e->getMessage());
    }
}

$recruiterId = 0;
$candId = 0;
$companyId = 0;
$jobId = 0;
$appId = 0;
$contactId = 0;
$paymentId = 0;
$planId = 0;

$suffix = bin2hex(random_bytes(4));
$digits5 = sprintf('%05d', random_int(10000, 99999));
$digits5b = sprintf('%05d', random_int(10000, 99999));
$recMobile = '98111' . $digits5;
$candMobile = '97222' . $digits5b;
$altPhone = '96333' . $digits5;
$compPhone = '95444' . $digits5;
$candDob = '1996-08-19';
$candAddr = 'Flat 402, Lotus Enclave, Andheri West, Mumbai 400053';
$compAddr = 'Tower B, Cyber Hub, Gurugram 122002';
$pan = 'ABCDE1234F';
$gstin = '27ABCDE1234F1Z5';
$cin = 'U72900MH2022PTC123456';
$kycHash = hash('sha256', 'p4_kyc_doc_' . $suffix);

try {
    // ---------------------------------------------------------
    // SECTION 2: Encrypted Write, Raw Ciphertext & Blind-Index Lookup
    // ---------------------------------------------------------
    echo "\n--- Section 2: AES-256-GCM Field Encryption & Blind-Index Lookups ---\n";

    $recEmail = "p4_rec_{$suffix}@example.test";
    $candEmail = "p4_cand_{$suffix}@example.test";

    $recId = $userModel->create([
        'full_name' => 'Priority4 Recruiter',
        'email' => $recEmail,
        'mobile' => $recMobile,
        'password_hash' => User::hashPassword('StrongP4!@#99'),
        'role' => 'recruiter',
        'status' => 'active',
        'email_verified' => 1,
        'mobile_verified' => 1,
    ]);
    $recruiterId = $recId;

    $candId = $userModel->create([
        'full_name' => 'Priority4 Candidate',
        'email' => $candEmail,
        'mobile' => $candMobile,
        'password_hash' => User::hashPassword('StrongP4!@#99'),
        'role' => 'jobseeker',
        'status' => 'active',
        'email_verified' => 1,
        'mobile_verified' => 1,
    ]);

    $rawUserStmt = $db->prepare("SELECT mobile, mobile_hash FROM users WHERE id = ?");
    $rawUserStmt->execute([$candId]);
    $rawCand = $rawUserStmt->fetch(PDO::FETCH_ASSOC);
    assertP4(
        Crypto::isEncrypted($rawCand['mobile']) && !str_contains($rawCand['mobile'], $candMobile) && strlen((string)$rawCand['mobile_hash']) === 64,
        "users.mobile stored as enc2 AES-256-GCM ciphertext with 64-char HMAC blind index"
    );

    $foundPlain = $userModel->findByMobile($candMobile);
    $foundIntl = $userModel->findByEmailOrMobile('+91 ' . $candMobile);
    $foundLeadZero = $userModel->findByEmailOrMobile('0' . $candMobile);
    $foundSearch = $userModel->search($candMobile);
    assertP4(
        $foundPlain && (int)$foundPlain['id'] === $candId
        && $foundIntl && (int)$foundIntl['id'] === $candId
        && $foundLeadZero && (int)$foundLeadZero['id'] === $candId
        && count($foundSearch['data'] ?? []) === 1,
        "Blind-index lookups (10-digit, +91, 0-prefix, User::search) resolve encrypted users.mobile cleanly"
    );
    assertP4(($foundPlain['mobile'] ?? '') === $candMobile, "User::findByMobile decrypts mobile transparently");

    $profileModel->createOrUpdate($candId, [
        'date_of_birth' => $candDob,
        'address' => $candAddr,
        'city' => 'Mumbai',
        'gender' => 'female',
    ]);
    $rawProfStmt = $db->prepare("SELECT date_of_birth, address FROM jobseeker_profiles WHERE user_id = ?");
    $rawProfStmt->execute([$candId]);
    $rawProf = $rawProfStmt->fetch(PDO::FETCH_ASSOC);
    $decProf = $profileModel->getByUserId($candId);
    assertP4(
        Crypto::isEncrypted($rawProf['date_of_birth']) && Crypto::isEncrypted($rawProf['address'])
        && ($decProf['date_of_birth'] ?? '') === $candDob && ($decProf['address'] ?? '') === $candAddr,
        "jobseeker_profiles.{date_of_birth,address} encrypted at rest and decrypted via Profile model"
    );

    $companyId = $companyModel->create([
        'name' => "Priority4 Co {$suffix}",
        'slug' => "priority4-co-{$suffix}",
        'phone' => $compPhone,
        'address' => $compAddr,
        'pan' => $pan,
        'gstin' => $gstin,
        'cin' => $cin,
        'kyc_document_hash' => $kycHash,
        'city' => 'Gurugram',
        'status' => 'active',
        'is_active' => 1,
        'is_verified' => 1,
    ]);
    $companyModel->upsertRecruiterOnboardingProfile($recruiterId, $companyId, 'HR Head', $recMobile, 'company', 'own_company');
    $db->prepare("UPDATE recruiter_profiles SET alternate_phone = ? WHERE user_id = ?")
       ->execute([Crypto::encryptField($altPhone, 'recruiter_profiles.alternate_phone'), $recruiterId]);

    $rawCompStmt = $db->prepare("SELECT phone, address, pan, gstin, cin, kyc_document_hash FROM companies WHERE id = ?");
    $rawCompStmt->execute([$companyId]);
    $rawComp = $rawCompStmt->fetch(PDO::FETCH_ASSOC);
    $decComp = $companyModel->findById($companyId);
    assertP4(
        Crypto::isEncrypted($rawComp['phone']) && Crypto::isEncrypted($rawComp['address'])
        && Crypto::isEncrypted($rawComp['pan']) && Crypto::isEncrypted($rawComp['gstin'])
        && Crypto::isEncrypted($rawComp['cin']) && Crypto::isEncrypted($rawComp['kyc_document_hash'])
        && ($decComp['phone'] ?? '') === $compPhone && ($decComp['address'] ?? '') === $compAddr
        && ($decComp['pan'] ?? '') === $pan && ($decComp['gstin'] ?? '') === $gstin
        && ($decComp['cin'] ?? '') === $cin && ($decComp['kyc_document_hash'] ?? '') === $kycHash,
        "companies.{phone,address,pan,gstin,cin,kyc_document_hash} encrypted at rest and decrypted cleanly"
    );

    $byRec = $companyModel->getByRecruiterId($recruiterId);
    assertP4(
        $byRec && ($byRec['phone'] ?? '') === $recMobile && ($byRec['address'] ?? '') === $compAddr && ($byRec['user_mobile'] ?? '') === $recMobile,
        "Company::getByRecruiterId avoids rp.phone/c.phone AAD collision and decrypts joined recruiter & company fields cleanly"
    );

    $db->prepare("INSERT INTO contact_messages (name, email, phone, subject, message) VALUES (?, ?, ?, ?, ?)")
       ->execute(['Test Visitor', $candEmail, Crypto::encryptField($candMobile, 'contact_messages.phone'), 'P4 Subject', 'P4 Body']);
    $contactId = (int)$db->lastInsertId();
    $rawContactPhone = (string)$db->query("SELECT phone FROM contact_messages WHERE id = {$contactId}")->fetchColumn();
    assertP4(
        Crypto::isEncrypted($rawContactPhone) && Crypto::decryptField($rawContactPhone, 'contact_messages.phone') === $candMobile,
        "contact_messages.phone stores enc2 ciphertext and decrypts cleanly under AAD"
    );

    // Cross-column AAD swap & tamper fail-closed
    $wrongAad = Crypto::decryptField($rawCand['mobile'], 'companies.phone', false);
    $threwTamper = false;
    try {
        Crypto::decryptField(substr($rawCand['mobile'], 0, -2) . 'XX', 'users.mobile', true);
    } catch (\RuntimeException $e) {
        $threwTamper = true;
    }
    assertP4($wrongAad === '' && $threwTamper, "Cross-column AAD swap returns empty fail-closed and tampered ciphertext throws RuntimeException");

    // ---------------------------------------------------------
    // SECTION 3: Soft Deletes, Child Preservation & Restore
    // ---------------------------------------------------------
    echo "\n--- Section 3: Soft Deletes Across Users, Companies, Jobs & Applications ---\n";

    $jobSlug = "p4-engineer-{$suffix}";
    $jobId = $jobModel->create([
        'company_id' => $companyId,
        'recruiter_id' => $recruiterId,
        'title' => "Priority4 Engineer {$suffix}",
        'slug' => $jobSlug,
        'description' => 'Backend architecture role',
        'work_type' => 'remote',
        'job_type' => 'full_time',
        'status' => 'active',
    ]);
    $db->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, is_required, sort_order) VALUES (?, 'Years of PHP experience?', 'numeric', 1, 0)")
       ->execute([$jobId]);
    $appId = $appModel->apply($jobId, $candId, 'resumes/test_p4.pdf', 'Cover letter text');

    // 3a. Application soft delete -> restore
    $appModel->delete($appId);
    $appHidden = $appModel->findById($appId);
    $hasAppliedAfterDel = $appModel->hasApplied($jobId, $candId);
    $appByJobCount = $appModel->getByJob($jobId)['total'] ?? -1;
    $appTrashed = $appModel->withTrashed()->findById($appId);
    assertP4(
        $appHidden === null && !$hasAppliedAfterDel && $appByJobCount === 0
        && $appTrashed !== null && !empty($appTrashed['deleted_at']) && (int)$appTrashed['deleted_by'] === $adminId,
        "Application soft delete hides row from default queries, records deleted_at/deleted_by, and preserves DB row"
    );
    $appModel->restore($appId);
    assertP4($appModel->findById($appId) !== null && $appModel->hasApplied($jobId, $candId), "Application restore() clears deleted_at and makes application active again");

    // 3b. Job soft delete -> child applications & screening questions preserved -> restore
    $jobModel->delete($jobId);
    $jobHidden = $jobModel->findById($jobId);
    $jobSlugHidden = $jobModel->getJobBySlug($jobSlug);
    $jobPublic = $jobModel->getActiveJobs(1, 50, ['search' => $jobSlug]);
    $appsPreserved = (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE job_id = {$jobId}")->fetchColumn();
    $sqPreserved = (int)$db->query("SELECT COUNT(*) FROM screening_questions WHERE job_id = {$jobId}")->fetchColumn();
    $jobTrashed = $jobModel->withTrashed()->findById($jobId);
    assertP4(
        $jobHidden === null && $jobSlugHidden === null && (int)($jobPublic['total'] ?? -1) === 0
        && $appsPreserved === 1 && $sqPreserved === 1 && $jobTrashed !== null && !empty($jobTrashed['deleted_at']),
        "Job soft delete hides job from findById/slug/search while preserving child applications and screening questions"
    );
    $jobModel->restore($jobId);
    assertP4($jobModel->findById($jobId) !== null, "Job restore() reinstates soft-deleted job cleanly");

    // 3c. Company soft delete -> child jobs & recruiter profile preserved -> restore
    $companyModel->delete($companyId);
    $compHidden = $companyModel->findById($companyId);
    $compByRecHidden = $companyModel->getByRecruiterId($recruiterId);
    $jobsPreserved = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE company_id = {$companyId}")->fetchColumn();
    $rpPreserved = (int)$db->query("SELECT COUNT(*) FROM recruiter_profiles WHERE company_id = {$companyId}")->fetchColumn();
    $compTrashed = $companyModel->withTrashed()->findById($companyId);
    assertP4(
        $compHidden === null && $compByRecHidden === null && $jobsPreserved === 1 && $rpPreserved === 1
        && $compTrashed !== null && !empty($compTrashed['deleted_at']),
        "Company soft delete hides company while preserving dependent jobs and recruiter profiles"
    );
    $companyModel->restore($companyId);
    assertP4($companyModel->findById($companyId) !== null, "Company restore() reinstates soft-deleted company cleanly");

    // 3d. User soft delete -> child profile & applications preserved -> restore
    $userModel->delete($candId);
    $candHidden = $userModel->findById($candId);
    $candMobHidden = $userModel->findByMobile($candMobile);
    $candAuthHidden = $userModel->findByEmailOrMobile($candEmail);
    $candAppsPreserved = (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE jobseeker_id = {$candId}")->fetchColumn();
    $candProfPreserved = (int)$db->query("SELECT COUNT(*) FROM jobseeker_profiles WHERE user_id = {$candId}")->fetchColumn();
    $candTrashed = $userModel->withTrashed()->findById($candId);
    assertP4(
        $candHidden === null && $candMobHidden === null && $candAuthHidden === null
        && $candAppsPreserved === 1 && $candProfPreserved === 1
        && $candTrashed !== null && !empty($candTrashed['deleted_at']),
        "User soft delete hides account from find/login lookups while preserving profile and application history"
    );
    $userModel->restore($candId);
    assertP4($userModel->findById($candId) !== null && $userModel->findByMobile($candMobile) !== null, "User restore() restores account and blind-index mobile login");

    // 3e. Financial/Hiring guard against permanent user delete
    $db->prepare("INSERT INTO payments (user_id, amount, currency, payment_method, status, transaction_id) VALUES (?, 999.00, 'INR', 'razorpay', 'paid', ?)")
       ->execute([$recruiterId, 'p4_txn_' . $suffix]);
    $paymentId = (int)$db->lastInsertId();

    $_POST = ['delete_type' => 'permanent', 'confirm_email' => $recEmail];
    $adminCtrl = new P4TestAdminController();
    $adminCtrl->deleteUser((string)$recruiterId);
    assertP4(
        $adminCtrl->lastStatusCode === 409 && $userModel->findById($recruiterId) !== null,
        "Permanent delete refuses removal when user has successful payment history (HTTP 409 guard)"
    );

} finally {
    // Clean up all synthetic test rows regardless of assertion results
    $_POST = [];
    if ($paymentId > 0) {
        $db->prepare("DELETE FROM payments WHERE id = ?")->execute([$paymentId]);
    }
    if ($contactId > 0) {
        $db->prepare("DELETE FROM contact_messages WHERE id = ?")->execute([$contactId]);
    }
    if ($appId > 0) {
        $db->prepare("DELETE FROM application_status_history WHERE application_id = ?")->execute([$appId]);
        $appModel->forceDelete($appId);
    }
    if ($jobId > 0) {
        $db->prepare("DELETE FROM screening_questions WHERE job_id = ?")->execute([$jobId]);
        $jobModel->forceDelete($jobId);
    }
    if ($candId > 0) {
        $db->prepare("DELETE FROM jobseeker_profiles WHERE user_id = ?")->execute([$candId]);
        $userModel->forceDelete($candId);
    }
    if ($recruiterId > 0) {
        $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$recruiterId]);
        $userModel->forceDelete($recruiterId);
    }
    if ($companyId > 0) {
        $companyModel->forceDelete($companyId);
    }
}

echo "\n========================================================================\n";
echo " Priority 4 Results: Passed={$pass}, Failed={$fail}\n";
echo "========================================================================\n";
exit($fail > 0 ? 1 : 0);
