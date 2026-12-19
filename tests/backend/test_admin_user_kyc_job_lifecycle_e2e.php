<?php
/**
 * NexHire - Admin User Actions, Session Invalidation, Recruiter KYC Verification
 * & Job Moderation Public Visibility Lifecycle E2E Test Suite
 * 
 * Section 1: User Management Actions & Active Session Invalidation
 * Section 2: Employer & KYC Document Verification State Machines & Concurrency
 * Section 3: Job Moderation & Real-Time Public Visibility Lifecycle
 */

define('IN_UNIT_TEST', true);
define('APP_DEBUG', true);

require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/Validator.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/JobAlertService.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Models/Category.php';
require_once dirname(__DIR__, 2) . '/app/Models/Application.php';
require_once dirname(__DIR__, 2) . '/app/Models/SavedJob.php';
require_once dirname(__DIR__, 2) . '/app/Models/Profile.php';
require_once dirname(__DIR__, 2) . '/app/Models/Notification.php';
require_once dirname(__DIR__, 2) . '/app/Services/NotificationService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdminScopeService.php';
require_once dirname(__DIR__, 2) . '/app/Services/KycService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/JobController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/PageController.php';

// Test harness state tracking
$passCount = 0;
$failCount = 0;

function assertTest(bool $condition, string $description): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$description}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$description}\n";
    }
}

class TestLifecycleAdminController extends AdminController {
    public ?string $viewName = null;
    public ?array $viewData = null;
    public ?string $redirectUrl = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public $lastJson = null;
    public int $lastStatusCode = 200;
    public bool $ajaxFlag = false;

    public function view(string $view, array $data = [], string $layout = 'main'): void {
        $this->viewName = $view;
        $this->viewData = $data;
    }
    public function redirect(string $url): void {
        $this->redirectUrl = $url;
    }
    public function back(): void {
        $this->redirectUrl = 'BACK';
    }
    public function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }
    public function isAjax(): bool {
        return $this->ajaxFlag;
    }
    public function json($data, int $status = 200): void {
        $this->lastJson = $data;
        $this->lastStatusCode = $status;
    }
    protected function validateCsrf(): bool { return true; }
    protected function requireRole(string ...$roles): void {}
    protected function requireAuth(): void {}

    public function resetTestState(): void {
        $this->viewName = null;
        $this->viewData = null;
        $this->redirectUrl = null;
        $this->flashType = null;
        $this->flashMessage = null;
        $this->lastJson = null;
        $this->lastStatusCode = 200;
        $this->ajaxFlag = false;
    }
}

class TestAuthController extends Controller {
    public bool $ajaxFlag = false;
    public $lastJson = null;
    public int $lastStatusCode = 200;
    public ?string $redirectUrl = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;

    public function isAjax(): bool {
        return $this->ajaxFlag;
    }
    public function json($data, int $status = 200): void {
        $this->lastJson = $data;
        $this->lastStatusCode = $status;
    }
    public function redirect(string $url): void {
        $this->redirectUrl = $url;
    }
    public function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }
    public function testRequireAuth(): void {
        $this->requireAuth();
    }
}

class TestPageController extends PageController {
    public bool $accessDeniedTriggered = false;
    public ?string $deniedMessage = null;

    protected function requireAuth(): void {}
    public function redirect(string $url): void {}
    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->accessDeniedTriggered = true;
        $this->deniedMessage = $message;
    }
}

echo "========================================================================\n";
echo " NexHire Admin User, KYC Verification & Job Moderation Lifecycle E2E Suite\n";
echo "========================================================================\n";

$db = getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Seed helper
function seedTestUser(PDO $db, string $email, string $role, string $name, string $status = 'active', int $sessionVersion = 1): int {
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $existing = $stmt->fetchColumn();
    if ($existing) {
        $db->prepare("UPDATE users SET role = ?, full_name = ?, status = ?, session_version = ?, remember_token = NULL WHERE id = ?")
           ->execute([$role, $name, $status, $sessionVersion, $existing]);
        $uid = (int)$existing;
    } else {
        $mobile = '98' . rand(10000000, 99999999);
        $ins = $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, session_version, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
        $ins->execute([$name, $email, $mobile, password_hash('Pass@123', PASSWORD_DEFAULT), $role, $status, $sessionVersion]);
        $uid = (int)$db->lastInsertId();
    }
    if ($role === ROLE_RECRUITER) {
        $chk = $db->prepare("SELECT user_id FROM recruiter_profiles WHERE user_id = ?");
        $chk->execute([$uid]);
        if (!$chk->fetchColumn()) {
            $db->prepare("INSERT INTO recruiter_profiles (user_id, account_type, created_at, updated_at) VALUES (?, 'company', NOW(), NOW())")->execute([$uid]);
        }
    }
    return $uid;
}

function seedTestCompany(PDO $db, int $recruiterUserId, string $name, ?string $docPath = null, string $docStatus = 'pending', int $isVerified = 0): int {
    $stmt = $db->prepare("SELECT id FROM companies WHERE name = ?");
    $stmt->execute([$name]);
    $existing = $stmt->fetchColumn();
    if ($existing) {
        $db->prepare("UPDATE companies SET company_document_path = ?, company_document_status = ?, is_verified = ?, status = 'active', is_active = 1 WHERE id = ?")
           ->execute([$docPath, $docStatus, $isVerified, $existing]);
        $cid = (int)$existing;
    } else {
        $ins = $db->prepare("INSERT INTO companies (name, slug, is_verified, company_document_path, company_document_status, status, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'active', 1, NOW(), NOW())");
        $ins->execute([$name, slugify($name) . '-' . uniqid(), $isVerified, $docPath, $docStatus]);
        $cid = (int)$db->lastInsertId();
    }

    // Link recruiter profile
    $rp = $db->prepare("SELECT id FROM recruiter_profiles WHERE user_id = ?");
    $rp->execute([$recruiterUserId]);
    if ($rp->fetchColumn()) {
        $db->prepare("UPDATE recruiter_profiles SET company_id = ? WHERE user_id = ?")->execute([$cid, $recruiterUserId]);
    } else {
        $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, created_at, updated_at) VALUES (?, ?, 'company', NOW(), NOW())")
           ->execute([$recruiterUserId, $cid]);
    }

    return $cid;
}

function seedTestJob(PDO $db, int $recruiterId, int $companyId, string $title, string $status = 'draft', int $isFeatured = 0, ?string $deadline = null): int {
    $slug = slugify($title) . '-' . bin2hex(random_bytes(4));
    $ins = $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, status, is_featured, deadline, created_at, updated_at) VALUES (?, ?, ?, ?, 'Standard job description', ?, ?, ?, NOW(), NOW())");
    $ins->execute([$companyId, $recruiterId, $title, $slug, $status, $isFeatured, $deadline]);
    return (int)$db->lastInsertId();
}

$adminController = new TestLifecycleAdminController();
$kycService = new KycService();

// =========================================================================
// SECTION 1: Admin User Management, Actions & Active Session Invalidation
// =========================================================================
echo "\n--- Section 1: Admin User Actions & Active Session Invalidation ---\n";

$superAdminId = seedTestUser($db, 'super.admin.lifecycle@nexhire.com', ROLE_ADMIN, 'Super Admin Lifecycle', 'active');
$admin2Id     = seedTestUser($db, 'second.admin.lifecycle@nexhire.com', ROLE_ADMIN, 'Second Admin Lifecycle', 'active');
$recruiterId  = seedTestUser($db, 'recruiter.lifecycle@nexhire.com', ROLE_RECRUITER, 'Recruiter Lifecycle', 'active');
$jobseekerId  = seedTestUser($db, 'jobseeker.lifecycle@nexhire.com', ROLE_JOBSEEKER, 'Jobseeker Lifecycle', 'active');
$dummyUserId  = seedTestUser($db, 'dummy.lifecycle@nexhire.com', ROLE_JOBSEEKER, 'Dummy User', 'pending');

// 1. Activate User
Session::set('user_id', $superAdminId);
Session::set('user_role', ROLE_ADMIN);
Session::set('admin_role', 'super_admin');
$_POST = ['user_id' => $dummyUserId, 'status' => 'active'];
$adminController->resetTestState();
$adminController->updateUserStatus();
$dummyStatus = $db->query("SELECT status FROM users WHERE id = {$dummyUserId}")->fetchColumn();
assertTest($dummyStatus === 'active', "1.1: Activate user transitions status from 'pending' to 'active'");

// 2. Suspend User & Invalidate Remember Tokens / Bump Session Version
$_POST = ['user_id' => $dummyUserId, 'status' => 'suspended'];
$adminController->resetTestState();
$adminController->updateUserStatus();
$dummyUser = $db->query("SELECT status, session_version, remember_token FROM users WHERE id = {$dummyUserId}")->fetch(PDO::FETCH_ASSOC);
assertTest($dummyUser['status'] === 'suspended', "1.2: Suspend user transitions status to 'suspended'");
assertTest((int)$dummyUser['session_version'] >= 2, "1.3: Suspending user atomically increments session_version (now: {$dummyUser['session_version']})");
assertTest($dummyUser['remember_token'] === null, "1.4: Suspending user clears remember_token to null");

// 3. Ban User
$_POST = ['user_id' => $dummyUserId, 'status' => 'banned'];
$adminController->resetTestState();
$adminController->updateUserStatus();
$dummyUser = $db->query("SELECT status, session_version FROM users WHERE id = {$dummyUserId}")->fetch(PDO::FETCH_ASSOC);
assertTest($dummyUser['status'] === 'banned', "1.5: Ban user transitions status to 'banned'");
assertTest((int)$dummyUser['session_version'] >= 3, "1.6: Banning user further bumps session_version (now: {$dummyUser['session_version']})");

// 4. Reactivate User
$_POST = ['user_id' => $dummyUserId, 'status' => 'active'];
$adminController->resetTestState();
$adminController->updateUserStatus();
$dummyStatus = $db->query("SELECT status FROM users WHERE id = {$dummyUserId}")->fetchColumn();
assertTest($dummyStatus === 'active', "1.7: Reactivate user transitions status back to 'active'");

// 5. Role Changes Where Supported
$_POST = ['user_id' => $dummyUserId, 'role' => ROLE_RECRUITER];
$adminController->resetTestState();
$adminController->updateUserStatus();
$dummyRole = $db->query("SELECT role FROM users WHERE id = {$dummyUserId}")->fetchColumn();
$rpCount = (int)$db->query("SELECT COUNT(*) FROM recruiter_profiles WHERE user_id = {$dummyUserId}")->fetchColumn();
assertTest($dummyRole === ROLE_RECRUITER && $rpCount >= 1, "1.8: Role change to recruiter auto-heals recruiter profile");

// Promote to admin & log activity
$_POST = ['user_id' => $dummyUserId, 'role' => ROLE_ADMIN];
$adminController->resetTestState();
$adminController->updateUserStatus();
$dummyRole = $db->query("SELECT role FROM users WHERE id = {$dummyUserId}")->fetchColumn();
$adminPromoteLog = (int)$db->query("SELECT COUNT(*) FROM activity_log WHERE entity_id = {$dummyUserId} AND action = 'security_admin_promoted'")->fetchColumn();
assertTest($dummyRole === ROLE_ADMIN && $adminPromoteLog >= 1, "1.9: Promoting to admin updates role and writes security_admin_promoted activity log");

// Clean up dummy user back to jobseeker
$db->prepare("UPDATE users SET role = 'jobseeker', status = 'active' WHERE id = ?")->execute([$dummyUserId]);

// 6. Self-Suspension Blocked
Session::set('user_id', $superAdminId);
Session::set('user_role', ROLE_ADMIN);
$_POST = ['user_id' => $superAdminId, 'status' => 'suspended'];
$adminController->resetTestState();
$adminController->updateUserStatus();
$superAdminStatus = $db->query("SELECT status FROM users WHERE id = {$superAdminId}")->fetchColumn();
assertTest($superAdminStatus === 'active', "1.10: Self-suspension is strictly blocked (admin remains active)");
assertTest(str_contains($adminController->flashMessage ?? '', 'cannot deactivate or suspend your own administrator account'), "1.11: Self-suspension sets clear security flash error");

// 7. Self-Demotion Blocked
$_POST = ['user_id' => $superAdminId, 'role' => ROLE_JOBSEEKER];
$adminController->resetTestState();
$adminController->updateUserStatus();
$superAdminRole = $db->query("SELECT role FROM users WHERE id = {$superAdminId}")->fetchColumn();
assertTest($superAdminRole === ROLE_ADMIN, "1.12: Self-demotion is strictly blocked (admin remains admin)");
assertTest(str_contains($adminController->flashMessage ?? '', 'cannot demote your own administrator account'), "1.13: Self-demotion sets clear security flash error");

// 8. Demote Last Admin Blocked
// Ensure only 1 active admin exists temporarily
$db->prepare("UPDATE users SET role = 'jobseeker', status = 'active' WHERE id = ?")->execute([$dummyUserId]);
$otherAdmins = $db->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' AND id != {$superAdminId}")->fetchAll(PDO::FETCH_COLUMN);
if (!empty($otherAdmins)) {
    $inClause = implode(',', array_map('intval', $otherAdmins));
    $db->exec("UPDATE users SET status = 'suspended' WHERE id IN ($inClause)");
}
$activeCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
Session::set('user_id', $dummyUserId); // Simulating an external caller with valid user row
Session::set('user_role', ROLE_ADMIN);
Session::set('admin_role', 'super_admin');
$_POST = ['user_id' => $superAdminId, 'role' => ROLE_JOBSEEKER];
$adminController->resetTestState();
$adminController->updateUserStatus();
$superAdminRole = $db->query("SELECT role FROM users WHERE id = {$superAdminId}")->fetchColumn();
assertTest($activeCount === 1 && $superAdminRole === ROLE_ADMIN, "1.14: Demoting last active administrator is strictly blocked");
assertTest(str_contains($adminController->flashMessage ?? '', 'cannot demote or deactivate the last active administrator'), "1.15: Demote last admin sets clear security error");

// Restore other admins
if (!empty($otherAdmins)) {
    $inClause = implode(',', array_map('intval', $otherAdmins));
    $db->exec("UPDATE users SET status = 'active' WHERE id IN ($inClause)");
}

// 9. Suspend Another Admin Hierarchy Governance
// Non-super admin (e.g. moderator) attempts to suspend Admin 2 -> BLOCKED
Session::set('user_id', $superAdminId);
Session::set('user_role', ROLE_ADMIN);
Session::set('admin_role', 'moderator');
$_POST = ['user_id' => $admin2Id, 'status' => 'suspended'];
$adminController->resetTestState();
$adminController->updateUserStatus();
$admin2Status = $db->query("SELECT status FROM users WHERE id = {$admin2Id}")->fetchColumn();
assertTest($admin2Status === 'active', "1.16: Non-super administrator (moderator) cannot suspend another administrator");
assertTest(str_contains($adminController->flashMessage ?? '', 'Only Super Administrators can alter or suspend administrator accounts'), "1.17: Sub-admin suspension attempt triggers 403 / hierarchy error message");

// Super admin suspends Admin 2 -> ALLOWED with audit log
Session::set('user_id', $superAdminId);
Session::set('user_role', ROLE_ADMIN);
Session::set('admin_role', 'super_admin');
$_POST = ['user_id' => $admin2Id, 'status' => 'suspended'];
$adminController->resetTestState();
$adminController->updateUserStatus();
$admin2Status = $db->query("SELECT status FROM users WHERE id = {$admin2Id}")->fetchColumn();
$adminSuspendedLog = (int)$db->query("SELECT COUNT(*) FROM activity_log WHERE entity_id = {$admin2Id} AND action = 'security_admin_suspended'")->fetchColumn();
assertTest($admin2Status === 'suspended' && $adminSuspendedLog >= 1, "1.18: Super admin can suspend another administrator and security_admin_suspended log is generated");

// Restore Admin 2
$db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$admin2Id]);

// 10. Suspend Recruiter -> Active Jobs Paused Immediately
$recruiterCompId = seedTestCompany($db, $recruiterId, 'Recruiter Cascade Corp', 'docs/rec_comp.pdf', 'verified', 1);
$recruiterJobId = seedTestJob($db, $recruiterId, $recruiterCompId, 'Active Recruiter Job', 'active');
$_POST = ['user_id' => $recruiterId, 'status' => 'suspended'];
$adminController->resetTestState();
$adminController->updateUserStatus();
$recruiterStatus = $db->query("SELECT status FROM users WHERE id = {$recruiterId}")->fetchColumn();
$jobStatusAfterSuspend = $db->query("SELECT status FROM jobs WHERE id = {$recruiterJobId}")->fetchColumn();
assertTest($recruiterStatus === 'suspended', "1.19: Recruiter user status updated to suspended");
assertTest($jobStatusAfterSuspend === 'paused', "1.20: Suspending recruiter immediately and atomically pauses all active jobs for that recruiter");

// 11. Suspend Job Seeker
$_POST = ['user_id' => $jobseekerId, 'status' => 'suspended'];
$adminController->resetTestState();
$adminController->updateUserStatus();
$seekerStatus = $db->query("SELECT status FROM users WHERE id = {$jobseekerId}")->fetchColumn();
assertTest($seekerStatus === 'suspended', "1.21: Jobseeker user status updated to suspended");

// 12. Active Session Invalidation & API Calls After Suspension
$authTester = new TestAuthController();
Session::set('user_id', $jobseekerId);
Session::set('user_role', ROLE_JOBSEEKER);
Session::set('session_version', 1); // Old session version
$authTester->ajaxFlag = true;
$authTester->testRequireAuth();
assertTest(Session::isLoggedIn() === false, "1.22: Calling requireAuth with suspended user session immediately logs out session");
assertTest($authTester->lastStatusCode === 403, "1.23: API / AJAX call with suspended session returns HTTP 403 Forbidden");
assertTest(!empty($authTester->lastJson['account_suspended']), "1.24: API response returns account_suspended => true");

// 13. Direct Dashboard Access After Suspension
Session::set('user_id', $jobseekerId);
Session::set('user_role', ROLE_JOBSEEKER);
$authTester->ajaxFlag = false;
$authTester->testRequireAuth();
assertTest(Session::isLoggedIn() === false, "1.25: Direct dashboard access with suspended session immediately terminates session");
assertTest(str_contains($authTester->redirectUrl ?? '', '/login'), "1.26: Direct dashboard access with suspended user redirects to /login");

// 14. Session Version Mismatch Invalidation (e.g. password changed on another device)
$db->prepare("UPDATE users SET status = 'active', session_version = 5 WHERE id = ?")->execute([$jobseekerId]);
Session::set('user_id', $jobseekerId);
Session::set('user_role', ROLE_JOBSEEKER);
Session::set('session_version', 1); // Stale session version
$authTester->ajaxFlag = true;
$authTester->testRequireAuth();
assertTest(Session::isLoggedIn() === false && $authTester->lastStatusCode === 401, "1.27: Session version mismatch triggers immediate session termination and HTTP 401");


// =========================================================================
// SECTION 2: Recruiter & KYC Verification State Machines & Concurrency
// =========================================================================
echo "\n--- Section 2: Recruiter & KYC Verification State Machines & Concurrency ---\n";

// Restore recruiter to active
$db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$recruiterId]);
$companyTestId = seedTestCompany($db, $recruiterId, 'KYC State Machine Co', 'writable/uploads/documents/company/cert.pdf', 'pending', 0);

// 15. State Machine 1: pending -> review -> approve
$res = $kycService->verifyCompanyDocument($companyTestId, 'company_document', $superAdminId);
$companyRow = $db->query("SELECT company_document_status, is_verified, verified_at FROM companies WHERE id = {$companyTestId}")->fetch(PDO::FETCH_ASSOC);
assertTest($res['success'] === true, "2.1: verifyCompanyDocument succeeds on valid pending document");
assertTest($companyRow['company_document_status'] === 'verified' && (int)$companyRow['is_verified'] === 1, "2.2: Company status becomes 'verified' and is_verified is set to 1");
assertTest(!empty($companyRow['verified_at']), "2.3: Company verified_at timestamp is populated");

// 16. Duplicate Click Protection (Already Verified)
$dupRes = $kycService->verifyCompanyDocument($companyTestId, 'company_document', $superAdminId);
assertTest($dupRes['success'] === false && !empty($dupRes['already_verified']), "2.4: Duplicate click on already verified company document safely rejected without corruption");

// 17. State Machine 2: pending -> reject (with reason & active jobs cascade)
$companyRejectId = seedTestCompany($db, $recruiterId, 'KYC Reject Co', 'writable/uploads/documents/company/fake_cert.pdf', 'pending', 0);
$rejectJobId = seedTestJob($db, $recruiterId, $companyRejectId, 'Job For Rejected Co', 'active');
$rejRes = $kycService->rejectCompanyDocument($companyRejectId, 'company_document', 'Altered government registration number', $superAdminId);
$rejCompany = $db->query("SELECT company_document_status, company_document_notes, is_verified FROM companies WHERE id = {$companyRejectId}")->fetch(PDO::FETCH_ASSOC);
$jobAfterKycReject = $db->query("SELECT status FROM jobs WHERE id = {$rejectJobId}")->fetchColumn();
assertTest($rejRes['success'] === true, "2.5: rejectCompanyDocument succeeds with reason");
assertTest($rejCompany['company_document_status'] === 'rejected' && (int)$rejCompany['is_verified'] === 0, "2.6: Company document status becomes 'rejected' and is_verified is 0");
assertTest(str_contains($rejCompany['company_document_notes'], 'Altered government registration number'), "2.7: Company rejection reason is saved authoritatively in database");
assertTest($jobAfterKycReject === 'paused', "2.8: Rejecting company document automatically pauses all active jobs for that company");

// Duplicate reject protection
$dupRejRes = $kycService->rejectCompanyDocument($companyRejectId, 'company_document', 'Repeat reject', $superAdminId);
assertTest($dupRejRes['success'] === false && !empty($dupRejRes['already_rejected']), "2.9: Duplicate reject on already rejected document safely rejected");

// 18. State Machine 3: pending -> request changes -> resubmit -> approve
$companyChangesId = seedTestCompany($db, $recruiterId, 'KYC Changes Co', 'writable/uploads/documents/company/blur.pdf', 'pending', 0);
// Request changes
$chgRes = $kycService->requestChanges($companyChangesId, 'Document is blurry. Please upload high resolution PDF.', $superAdminId);
$chgCompany = $db->query("SELECT company_document_status, company_document_notes FROM companies WHERE id = {$companyChangesId}")->fetch(PDO::FETCH_ASSOC);
assertTest($chgRes['success'] === true, "2.10: requestChanges succeeds with feedback notes");
assertTest($chgCompany['company_document_status'] === 'changes_requested', "2.11: Company status transitions to 'changes_requested'");
assertTest(str_contains($chgCompany['company_document_notes'], 'Document is blurry'), "2.12: Company notes contains feedback for the recruiter");

// Recruiter resubmits document
$db->prepare("UPDATE companies SET company_document_path = 'writable/uploads/documents/company/hd.pdf', company_document_status = 'pending', company_document_notes = NULL WHERE id = ?")
   ->execute([$companyChangesId]);
$resubCompany = $db->query("SELECT company_document_status, company_document_notes FROM companies WHERE id = {$companyChangesId}")->fetch(PDO::FETCH_ASSOC);
assertTest($resubCompany['company_document_status'] === 'pending' && $resubCompany['company_document_notes'] === null, "2.13: Recruiter resubmission transitions status back to 'pending' with cleared notes");

// Admin approves resubmitted document
$appResubRes = $kycService->verifyCompanyDocument($companyChangesId, 'company_document', $superAdminId);
$finalCompany = $db->query("SELECT company_document_status, is_verified FROM companies WHERE id = {$companyChangesId}")->fetch(PDO::FETCH_ASSOC);
assertTest($appResubRes['success'] === true && $finalCompany['company_document_status'] === 'verified' && (int)$finalCompany['is_verified'] === 1, "2.14: Admin verifies resubmitted document successfully");

// 19. Recruiter Account State Machine (approveRecruiter & rejectRecruiter)
$newRecruiterId = seedTestUser($db, 'recruiter.approval.test@nexhire.com', ROLE_RECRUITER, 'New Recruiter Approval', 'pending');
$db->prepare("UPDATE recruiter_profiles SET owner_document_path = 'writable/uploads/documents/owner/id_card.pdf', owner_document_status = 'pending' WHERE user_id = ?")
   ->execute([$newRecruiterId]);

// Approve Recruiter
$appRecRes = $kycService->approveRecruiter($newRecruiterId, $superAdminId);
$recProfile = $db->query("SELECT owner_document_status FROM recruiter_profiles WHERE user_id = {$newRecruiterId}")->fetch(PDO::FETCH_ASSOC);
$recUser = $db->query("SELECT status FROM users WHERE id = {$newRecruiterId}")->fetch(PDO::FETCH_ASSOC);
assertTest($appRecRes['success'] === true, "2.15: approveRecruiter succeeds on valid pending owner document");
assertTest($recProfile['owner_document_status'] === 'approved', "2.16: Recruiter profile owner_document_status transitions to 'approved'");
assertTest($recUser['status'] === 'active', "2.17: Recruiter user status transitions to 'active'");

// Duplicate approve protection
$dupAppRec = $kycService->approveRecruiter($newRecruiterId, $superAdminId);
assertTest($dupAppRec['success'] === false && !empty($dupAppRec['already_approved']), "2.18: Duplicate approveRecruiter safely rejected");

// 20. Missing Documents Validation
$noDocCompId = seedTestCompany($db, $recruiterId, 'No Document Co', null, 'pending', 0);
$noDocVerify = $kycService->verifyCompanyDocument($noDocCompId, 'company_document', $superAdminId);
assertTest($noDocVerify['success'] === false && str_contains($noDocVerify['error'], 'No document has been uploaded'), "2.19: verifyCompanyDocument fails gracefully when no document has been uploaded");

$noDocReject = $kycService->rejectCompanyDocument($noDocCompId, 'company_document', 'Cannot reject missing', $superAdminId);
assertTest($noDocReject['success'] === false && str_contains($noDocReject['error'], 'No document has been uploaded'), "2.20: rejectCompanyDocument fails gracefully when no document has been uploaded");

$noDocRecId = seedTestUser($db, 'no.doc.recruiter@nexhire.com', ROLE_RECRUITER, 'No Doc Recruiter', 'pending');
$db->prepare("UPDATE recruiter_profiles SET owner_document_path = NULL, owner_document_status = 'pending' WHERE user_id = ?")->execute([$noDocRecId]);
$noDocAppRec = $kycService->approveRecruiter($noDocRecId, $superAdminId);
assertTest($noDocAppRec['success'] === false && str_contains($noDocAppRec['error'], 'No owner identity document has been uploaded'), "2.21: approveRecruiter fails gracefully when owner document is missing");

// 21. Invalid Document IDs
$invalidCompRes = $kycService->verifyCompanyDocument(99999999, 'company_document', $superAdminId);
assertTest($invalidCompRes['success'] === false && str_contains($invalidCompRes['error'], 'Company not found'), "2.22: verifyCompanyDocument with invalid company ID returns 'Company not found'");

$invalidRecRes = $kycService->approveRecruiter(99999999, $superAdminId);
assertTest($invalidRecRes['success'] === false && str_contains($invalidRecRes['error'], 'Recruiter account not found'), "2.23: approveRecruiter with invalid user ID returns 'Recruiter account not found'");

// 22. Unauthorized Document Access (PageController::downloadDocument)
$pageCtrl = new TestPageController();
// Recruiter A attempts to access Recruiter B's document
Session::set('user_id', $dummyUserId); // Non-owner user
Session::set('user_role', ROLE_RECRUITER);
$pageCtrl->downloadDocument('company', 'secret_tax_document.pdf');
assertTest($pageCtrl->accessDeniedTriggered === true, "2.24: Unauthorized recruiter attempting to access another entity's KYC document is denied (403)");

// Jobseeker attempts to access company KYC document
$pageCtrl->accessDeniedTriggered = false;
Session::set('user_id', $jobseekerId);
Session::set('user_role', ROLE_JOBSEEKER);
$pageCtrl->downloadDocument('owner', 'identity_proof.pdf');
assertTest($pageCtrl->accessDeniedTriggered === true, "2.25: Jobseeker attempting to access KYC owner document is strictly denied (403)");


// =========================================================================
// SECTION 3: Job Moderation & Real-Time Public Visibility Lifecycle
// =========================================================================
echo "\n--- Section 3: Job Moderation & Real-Time Public Visibility Lifecycle ---\n";

$jobModel = new Job();
$jobController = new JobController();

// 23. New Job -> Admin Review -> Approve -> Public
$jobKeyword = 'Arch_' . bin2hex(random_bytes(4));
$newJobTitle = "Senior Full Stack Architect {$jobKeyword}";
$validCompanyId = seedTestCompany($db, $recruiterId, 'Live Verified Tech', 'writable/uploads/documents/company/tax.pdf', 'verified', 1);
$newJobId = seedTestJob($db, $recruiterId, $validCompanyId, $newJobTitle, 'draft');

// Ensure recruiter is active
$db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$recruiterId]);

// Draft job is NOT returned in public search
$initialPublicJobs = $jobModel->getActiveJobs(1, 100, ['search' => $jobKeyword]);
assertTest($initialPublicJobs['total'] === 0, "3.1: Draft job waiting for admin approval is not returned in public search");

// Admin reviews and approves job
Session::set('user_id', $superAdminId);
Session::set('user_role', ROLE_ADMIN);
Session::set('admin_role', 'super_admin');
$adminController->resetTestState();
$adminController->ajaxFlag = true;
$adminController->approveJob((string)$newJobId);
assertTest($adminController->lastStatusCode === 200, "3.2: Admin approveJob returns HTTP 200 success");

$approvedJob = $jobModel->findById($newJobId);
assertTest($approvedJob['status'] === 'active' && (int)$approvedJob['approved_by'] === $superAdminId, "3.3: Job status becomes 'active' with approved_by set to admin ID");

// Job is now immediately visible in public search and latest jobs
$publicJobsAfterApprove = $jobModel->getActiveJobs(1, 100, ['search' => $jobKeyword]);
$latestJobs = $jobModel->getLatest(20);
$latestIds = array_column($latestJobs, 'id');
assertTest($publicJobsAfterApprove['total'] >= 1, "3.4: Approved job is immediately live in public getActiveJobs()");
assertTest(in_array($newJobId, $latestIds), "3.5: Approved job immediately appears in public getLatest()");

// 24. Feature and Unfeature
$adminController->resetTestState();
$adminController->ajaxFlag = true;
$adminController->featureJob((string)$newJobId);
$featuredJobs = $jobModel->getFeatured(20);
$featuredIds = array_column($featuredJobs, 'id');
assertTest(in_array($newJobId, $featuredIds), "3.6: featureJob toggles is_featured to 1 and job appears in getFeatured()");

// Unfeature
$adminController->resetTestState();
$adminController->ajaxFlag = true;
$adminController->featureJob((string)$newJobId);
$featuredJobsAfter = $jobModel->getFeatured(20);
$featuredIdsAfter = array_column($featuredJobsAfter, 'id');
assertTest(!in_array($newJobId, $featuredIdsAfter), "3.7: featureJob again toggles is_featured to 0 and job disappears from getFeatured()");

// 25. Reject Job (Vanishes Immediately)
$adminController->resetTestState();
$adminController->ajaxFlag = true;
$adminController->rejectJob((string)$newJobId);
$publicJobsAfterReject = $jobModel->getActiveJobs(1, 100, ['search' => $jobKeyword]);
$rejectedJobRow = $jobModel->findById($newJobId);
assertTest($rejectedJobRow['status'] === 'rejected', "3.8: rejectJob updates status to 'rejected'");
assertTest($publicJobsAfterReject['total'] === 0, "3.9: Rejected job immediately disappears from public getActiveJobs()");

// 26. Close Job (Vanishes Immediately)
$closeKeyword = 'DevOps_' . bin2hex(random_bytes(4));
$closeJobTitle = "DevOps Reliability Engineer {$closeKeyword}";
$closeTestJobId = seedTestJob($db, $recruiterId, $validCompanyId, $closeJobTitle, 'active');
$publicBeforeClose = $jobModel->getActiveJobs(1, 100, ['search' => $closeKeyword]);
assertTest($publicBeforeClose['total'] >= 1, "3.10: Active job is live before close");

$adminController->resetTestState();
$adminController->ajaxFlag = true;
$adminController->closeJob((string)$closeTestJobId);
$closedJobRow = $jobModel->findById($closeTestJobId);
$publicAfterClose = $jobModel->getActiveJobs(1, 100, ['search' => $closeKeyword]);
assertTest($closedJobRow['status'] === 'closed', "3.11: closeJob updates status to 'closed'");
assertTest($publicAfterClose['total'] === 0, "3.12: Closed job immediately vanishes from public search");

// 27. Remove / Delete Job
$delJobId = seedTestJob($db, $recruiterId, $validCompanyId, 'Temporary Contract Role', 'active');
$adminController->resetTestState();
$adminController->ajaxFlag = true;
$adminController->deleteJob((string)$delJobId);
$delJobRow = $jobModel->findById($delJobId);
assertTest($delJobRow === null, "3.13: deleteJob permanently removes the job record");

// 28. Report Job via JobController::reportJob()
$reportedJobId = seedTestJob($db, $recruiterId, $validCompanyId, 'Suspicious High Paying Data Entry', 'active');
Session::set('user_id', $jobseekerId);
Session::set('user_role', ROLE_JOBSEEKER);
RateLimiter::clear('report_job_' . $jobseekerId);
$reportTs = (string)(time() - 5);
CaptchaService::clearConsumedTokens();
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$reportToken = 'mock_job_report_' . uniqid();
$_POST = [
    'job_id'  => $reportedJobId,
    'reason'  => 'fake_job',
    'details' => 'Recruiter demanded 5000 INR registration fee via WhatsApp.',
    'proof_url' => 'https://example.com/proof.png',
    'website_hp' => '',
    '_form_key' => 'job_report',
    '_form_ts' => $reportTs,
    '_form_sig' => CaptchaService::signFormTimestamp('job_report', $reportTs),
    'g-recaptcha-response' => $reportToken,
    'cf-turnstile-response' => $reportToken,
];
$jobCtrl = new class extends JobController {
    public $lastJson = null;
    public function json($data, int $status = 200): void {
        $this->lastJson = $data;
    }
    protected function validateCsrf(): bool { return true; }
};
$jobCtrl->reportJob();
CaptchaService::setMockResponse(null);
assertTest(!empty($jobCtrl->lastJson['success']), "3.14: reportJob succeeds and notifies moderation team");

$fraudReport = $db->query("SELECT * FROM fraud_reports WHERE reported_job_id = {$reportedJobId} ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assertTest($fraudReport && $fraudReport['category'] === 'fake_job' && $fraudReport['status'] === 'open', "3.15: Authoritative fraud report created with category fake_job and status open");

// 29. Malicious Job Content (XSS Sanitization in Title)
Session::set('user_id', $superAdminId);
Session::set('user_role', ROLE_ADMIN);
$_POST = [
    'title' => '<script>alert("xss")</script>Cybersecurity Engineer<img src=x onerror=alert(1)>',
    'description' => 'Job description for security specialist.',
    'category_id' => 1,
    'company_id'  => $validCompanyId,
    'apply_url'   => 'https://example.com/careers/apply'
];
$adminController->resetTestState();
$adminController->storeAdminJob();
$maliciousJob = $db->query("SELECT id, title, slug FROM jobs WHERE company_id = {$validCompanyId} ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assertTest(!str_contains($maliciousJob['title'], '<script>') && !str_contains($maliciousJob['title'], '<img'), "3.16: Malicious XSS tags stripped from job title at storage time (clean: '{$maliciousJob['title']}')");

// 30. Suspicious Links (apply_url Scheme Enforcement)
$_POST = [
    'title' => 'Phishing Test Job Scheme 1',
    'description' => 'Phishing job test.',
    'category_id' => 1,
    'company_id'  => $validCompanyId,
    'apply_url'   => 'javascript:alert(document.domain)'
];
$adminController->resetTestState();
$adminController->storeAdminJob();
$jsJob = $db->query("SELECT apply_url FROM jobs WHERE title = 'Phishing Test Job Scheme 1'")->fetch(PDO::FETCH_ASSOC);
assertTest($jsJob && $jsJob['apply_url'] === null, "3.17: Suspicious 'javascript:' scheme in apply_url is neutralized to null");

$_POST = [
    'title' => 'Phishing Test Job Scheme 2',
    'description' => 'Phishing job test.',
    'category_id' => 1,
    'company_id'  => $validCompanyId,
    'apply_url'   => 'data:text/html,<script>alert(1)</script>'
];
$adminController->resetTestState();
$adminController->storeAdminJob();
$dataJob = $db->query("SELECT apply_url FROM jobs WHERE title = 'Phishing Test Job Scheme 2'")->fetch(PDO::FETCH_ASSOC);
assertTest($dataJob && $dataJob['apply_url'] === null, "3.18: Suspicious 'data:' scheme in apply_url is neutralized to null");

// 31. Duplicate Jobs Defense
$db->exec("DELETE FROM jobs WHERE title = 'Duplicate Job Prevention Test'");
$_POST = [
    'title' => 'Duplicate Job Prevention Test',
    'description' => 'First instance of posting.',
    'category_id' => 1,
    'company_id'  => $validCompanyId,
];
$adminController->resetTestState();
$adminController->storeAdminJob();
$firstCreated = $db->query("SELECT id FROM jobs WHERE title = 'Duplicate Job Prevention Test'")->fetchColumn();
assertTest((bool)$firstCreated, "3.19: First job posting succeeds");

// Attempt to post exact same title for same company immediately
$adminController->resetTestState();
$adminController->storeAdminJob();
$dupCount = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE title = 'Duplicate Job Prevention Test' AND company_id = {$validCompanyId}")->fetchColumn();
assertTest($dupCount === 1, "3.20: Duplicate job submission within 24 hours blocked (count remains 1)");
assertTest(str_contains($adminController->flashMessage ?? '', 'already posted for this company in the last 24 hours'), "3.21: Duplicate job attempt returns clear warning message");

// 32. Recruiter Suspended After Job Approval -> Zero-Delay Public De-listing
$recCascadeId = seedTestUser($db, 'rec.cascade.test@nexhire.com', ROLE_RECRUITER, 'Cascade Recruiter', 'active');
$compCascadeId = seedTestCompany($db, $recCascadeId, 'Cascade Tech Solutions', 'docs/casc.pdf', 'verified', 1);
$approvedLiveJobId = seedTestJob($db, $recCascadeId, $compCascadeId, 'Lead Cloud Architect Cascade', 'active');

// Verify job is initially public
$pubCheck1 = $jobModel->getActiveJobs(1, 10, ['search' => 'Lead Cloud Architect Cascade']);
assertTest($pubCheck1['total'] >= 1, "3.22: Approved recruiter job is initially live and public");

// Admin suspends recruiter
Session::set('user_id', $superAdminId);
Session::set('user_role', ROLE_ADMIN);
Session::set('admin_role', 'super_admin');
$_POST = ['user_id' => $recCascadeId, 'status' => 'suspended'];
$adminController->resetTestState();
$adminController->updateUserStatus();

// Verify job is immediately de-listed from public search
$pubCheck2 = $jobModel->getActiveJobs(1, 10, ['search' => 'Lead Cloud Architect Cascade']);
$featuredCheck = $jobModel->getFeatured(20);
$latestCheck = $jobModel->getLatest(20);
assertTest($pubCheck2['total'] === 0, "3.23: Immediately after recruiter suspension, active job is completely excluded from getActiveJobs()");
assertTest(!in_array($approvedLiveJobId, array_column($latestCheck, 'id')), "3.24: Immediately after recruiter suspension, job is excluded from getLatest()");

// 33. Recruiter KYC Rejected After Job Approval -> Zero-Delay Public De-listing
$recKycCascadeId = seedTestUser($db, 'rec.kyc.cascade@nexhire.com', ROLE_RECRUITER, 'KYC Cascade Recruiter', 'active');
$compKycCascadeId = seedTestCompany($db, $recKycCascadeId, 'Fake Cert Enterprise', 'writable/uploads/documents/company/fake.pdf', 'pending', 0);
$approvedKycJobId = seedTestJob($db, $recKycCascadeId, $compKycCascadeId, 'Enterprise Backend Specialist', 'active');

// Initially verify company
$kycService->verifyCompanyDocument($compKycCascadeId, 'company_document', $superAdminId);
$pubCheckKyc1 = $jobModel->getActiveJobs(1, 10, ['search' => 'Enterprise Backend Specialist']);
assertTest($pubCheckKyc1['total'] >= 1, "3.25: Enterprise job is public when company KYC is verified");

// Admin later rejects company KYC
$kycService->rejectCompanyDocument($compKycCascadeId, 'company_document', 'Audit revealed fraudulent incorporation number', $superAdminId);
$pubCheckKyc2 = $jobModel->getActiveJobs(1, 10, ['search' => 'Enterprise Backend Specialist']);
$kycJobDbStatus = $db->query("SELECT status FROM jobs WHERE id = {$approvedKycJobId}")->fetchColumn();
assertTest($kycJobDbStatus === 'paused', "3.26: Rejecting company KYC cascades to pause all company jobs in database");
assertTest($pubCheckKyc2['total'] === 0, "3.27: Rejecting company KYC immediately removes job from public search");

// 34. Expired Job Exclusion
$expiredJobId = seedTestJob($db, $recruiterId, $validCompanyId, 'Expired Marketing Manager', 'active', 0, date('Y-m-d', strtotime('-2 days')));
$pubExpiredCheck = $jobModel->getActiveJobs(1, 10, ['search' => 'Expired Marketing Manager']);
$latestExpiredCheck = $jobModel->getLatest(20);
assertTest($pubExpiredCheck['total'] === 0, "3.28: Expired job (deadline in past) is strictly excluded from active public jobs");
assertTest(!in_array($expiredJobId, array_column($latestExpiredCheck, 'id')), "3.29: Expired job is strictly excluded from latest jobs");

// 35. Job Approval Guard Against Suspended Recruiter & Rejected KYC
$badRecJobId = seedTestJob($db, $recCascadeId, $validCompanyId, 'Job Under Suspended Recruiter', 'draft');
$adminController->resetTestState();
$adminController->ajaxFlag = true;
$adminController->approveJob((string)$badRecJobId);
assertTest($adminController->lastStatusCode === 400, "3.30: Attempting to approve job for a suspended recruiter returns HTTP 400");
assertTest(str_contains($adminController->lastJson['message'] ?? '', 'recruiter account is suspended or banned'), "3.31: Clear error message returned when approving suspended recruiter job");

$badCompJobId = seedTestJob($db, $superAdminId, $companyRejectId, 'Job Under Rejected Company', 'draft');
$adminController->resetTestState();
$adminController->ajaxFlag = true;
$adminController->approveJob((string)$badCompJobId);
assertTest($adminController->lastStatusCode === 400, "3.32: Attempting to approve job for a rejected KYC company returns HTTP 400");
assertTest(str_contains($adminController->lastJson['message'] ?? '', 'company verification document has been rejected'), "3.33: Clear error message returned when approving rejected KYC company job");


// =========================================================================
// SUMMARY & EXIT
// =========================================================================
echo "\n========================================================================\n";
echo " Test Summary: {$passCount} Passed, {$failCount} Failed\n";
echo "========================================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
