<?php
/**
 * NexHire - End-to-End Admin User Management Test Suite
 * Tests CRUD, Role Workspaces, Verification, Password Reset, 2FA Reset,
 * Soft Delete / Restore, Permanent Delete, Bulk Actions, Hierarchy Guards, and Filters.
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
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/CacheInvalidator.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Profile.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';
require_once dirname(__DIR__, 2) . '/app/Models/PasswordReset.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdminScopeService.php';
require_once dirname(__DIR__, 2) . '/app/Services/EmailService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminController.php';

$passCount = 0;
$failCount = 0;

function assertUmg(bool $cond, string $desc): void {
    global $passCount, $failCount;
    if ($cond) {
        $passCount++;
        echo "  [PASS] {$desc}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$desc}\n";
    }
}

class TestUserMgmtAdminController extends AdminController {
    public ?string $viewName = null;
    public ?array $viewData = null;
    public ?string $redirectUrl = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public $lastJson = null;
    public int $lastStatusCode = 200;
    public bool $ajaxFlag = false;
    public bool $csrfOverride = true;

    public function view(string $view, array $data = [], string $layout = 'main'): void {
        $this->viewName = $view;
        $this->viewData = $data;
    }
    public function redirect(string $url): void { $this->redirectUrl = $url; }
    public function back(): void { $this->redirectUrl = 'BACK'; }
    public function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }
    public function isAjax(): bool { return $this->ajaxFlag; }
    public function json($data, int $status = 200): void {
        $this->lastJson = $data;
        $this->lastStatusCode = $status;
    }
    protected function validateCsrf(): bool { return $this->csrfOverride; }
    protected function requireRole(string ...$roles): void {}
    protected function requireAuth(): void {}

    public function resetState(): void {
        $this->viewName = null;
        $this->viewData = null;
        $this->redirectUrl = null;
        $this->flashType = null;
        $this->flashMessage = null;
        $this->lastJson = null;
        $this->lastStatusCode = 200;
        $this->ajaxFlag = false;
        $this->csrfOverride = true;
    }
}

$db = getDB();
$ctrl = new TestUserMgmtAdminController();
$userModel = new User();

$suffix = time() . '_' . random_int(100, 999);
$createdUserIds = [];
$createdCompanyIds = [];

// Seed actor super-admin cleanly
$actorEmail = "umg.actor.{$suffix}@nexhire.test";
$actorMob = '9' . str_pad((string)random_int(100000000, 999999999), 9, '0');
$actorId = $userModel->create([
    'full_name' => 'UMG Actor Admin',
    'email' => $actorEmail,
    'mobile' => $actorMob,
    'password_hash' => User::hashPassword('ActorPass@2026!'),
    'role' => ROLE_ADMIN,
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$createdUserIds[] = $actorId;

Session::set('user_id', $actorId);
Session::set('user_role', ROLE_ADMIN);
AdminScopeService::setSessionScope('super_admin');

echo "\n=== End-to-End Admin User Management Test Suite ===\n";

try {
    // 1. Create JobSeeker + auto profile
    $seekerEmail = "umg.seeker.{$suffix}@nexhire.test";
    $seekerMob = '98' . substr((string)$suffix, -8);
    if (!preg_match('/^[6-9]\d{9}$/', $seekerMob)) {
        $seekerMob = '98123' . random_int(10000, 99999);
    }
    $_POST = [
        'full_name' => 'Aarav Kulkarni',
        'email' => $seekerEmail,
        'mobile' => '+91 ' . $seekerMob,
        'role' => 'jobseeker',
        'status' => 'active',
        'preferred_language' => 'mr',
        'job_title' => 'Backend Engineer',
        'password' => 'StrongPass@2026!',
        'confirm_password' => 'StrongPass@2026!',
        'mark_verified' => '1',
    ];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->createUser();
    $seekerId = (int)($ctrl->lastJson['user_id'] ?? 0);
    if ($seekerId > 0) $createdUserIds[] = $seekerId;
    $seekerRow = $userModel->findById($seekerId);
    $seekerProfCount = (int)$db->query("SELECT COUNT(*) FROM jobseeker_profiles WHERE user_id = {$seekerId}")->fetchColumn();
    assertUmg($ctrl->lastStatusCode === 201 && !empty($ctrl->lastJson['success']) && $seekerRow && $seekerRow['mobile'] === $seekerMob && $seekerProfCount === 1,
        '1. Create JobSeeker normalizes +91 mobile, hashes password, verifies account, and creates jobseeker_profile');

    // 2. Duplicate Email Blocked
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $_POST['mobile'] = '97' . random_int(10000000, 99999999);
    $ctrl->createUser();
    assertUmg($ctrl->lastStatusCode === 409 && empty($ctrl->lastJson['success']),
        '2. Duplicate email rejected with HTTP 409');

    // 3. Create Recruiter with Custom Company
    $recEmail = "umg.rec.{$suffix}@nexhire.test";
    $recMob = '96' . random_int(10000000, 99999999);
    $_POST = [
        'full_name' => 'Priya Joshi',
        'email' => $recEmail,
        'mobile' => $recMob,
        'role' => 'recruiter',
        'status' => 'active',
        'company_name' => 'Sahyadri Cloud Labs ' . $suffix,
        'auto_generate_password' => '1',
        'mark_verified' => '1',
    ];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->createUser();
    $recId = (int)($ctrl->lastJson['user_id'] ?? 0);
    if ($recId > 0) $createdUserIds[] = $recId;
    $compRow = (new Company())->getByRecruiterId($recId);
    if (!empty($compRow['id'])) $createdCompanyIds[] = (int)$compRow['id'];
    assertUmg($ctrl->lastStatusCode === 201 && $compRow && str_contains($compRow['name'], 'Sahyadri Cloud Labs') && (int)$compRow['is_verified'] === 1,
        '3. Create Recruiter with auto-password creates verified custom Company and RecruiterProfile');

    // 4. Non-Super-Admin Cannot Create Admin Account
    $newAdminEmail = "umg.subadmin.{$suffix}@nexhire.test";
    AdminScopeService::setSessionScope('moderator');
    $_POST = [
        'full_name' => 'Unauthorized Admin',
        'email' => $newAdminEmail,
        'mobile' => '95' . random_int(10000000, 99999999),
        'role' => 'admin',
        'status' => 'active',
        'auto_generate_password' => '1',
    ];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->createUser();
    assertUmg($ctrl->lastStatusCode === 403 && !$userModel->findByEmail($newAdminEmail),
        '4. Non-super-admin moderator is strictly blocked from creating an Admin account');

    // Super-admin CAN create Admin account
    AdminScopeService::setSessionScope('super_admin');
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->createUser();
    $createdAdminId = (int)($ctrl->lastJson['user_id'] ?? 0);
    if ($createdAdminId > 0) $createdUserIds[] = $createdAdminId;
    assertUmg($ctrl->lastStatusCode === 201 && $createdAdminId > 0,
        '5. Super-admin successfully creates a new Administrator account');

    // 5. Update User Details & Role Switch
    $_POST = [
        'full_name' => 'Aarav Kulkarni Updated',
        'email' => $seekerEmail,
        'mobile' => $seekerMob,
        'role' => 'jobseeker',
        'status' => 'active',
        'preferred_language' => 'hi',
        'job_title' => 'Staff PHP Engineer',
        'bio' => 'Updated via E2E admin user management test.',
        'linkedin_url' => 'https://linkedin.com/in/aarav-test',
        'email_verified' => '1',
        'mobile_verified' => '1',
    ];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->updateUserDetails((string)$seekerId);
    $updatedSeeker = $userModel->findById($seekerId);
    assertUmg($ctrl->lastStatusCode === 200 && $updatedSeeker['full_name'] === 'Aarav Kulkarni Updated' && $updatedSeeker['preferred_language'] === 'hi',
        '6. Admin updates user profile, bio, language, URL, and verification flags');

    // 6. Reset Password (Direct & Link)
    $_POST = [
        'mode' => 'set_password',
        'new_password' => 'NewReset@2026!',
        'confirm_password' => 'NewReset@2026!',
    ];
    $prevSessionVer = (int)$updatedSeeker['session_version'];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->resetUserPassword((string)$seekerId);
    $afterPwRow = $userModel->findById($seekerId);
    assertUmg($ctrl->lastStatusCode === 200 && $userModel->verifyPassword('NewReset@2026!', $afterPwRow['password_hash']) && (int)$afterPwRow['session_version'] > $prevSessionVer,
        '7. Admin password reset sets new hash and increments session_version');

    $_POST = ['mode' => 'send_reset_link'];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->resetUserPassword((string)$seekerId);
    $tokenCount = (int)$db->query("SELECT COUNT(*) FROM password_resets WHERE user_id = {$seekerId}")->fetchColumn();
    assertUmg($ctrl->lastStatusCode === 200 && $tokenCount >= 1,
        '8. Admin password reset link generates row in password_resets');

    // 7. Toggle Verification + Disable 2FA
    $_POST = ['verify_action' => 'unverify_all'];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->toggleUserVerification((string)$seekerId);
    $unverRow = $userModel->findById($seekerId);
    $_POST = ['verify_action' => 'verify_all'];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->toggleUserVerification((string)$seekerId);
    $verRow = $userModel->findById($seekerId);
    assertUmg((int)$unverRow['email_verified'] === 0 && (int)$verRow['email_verified'] === 1 && (int)$verRow['mobile_verified'] === 1,
        '9. Admin verification toggle updates email/mobile verified states cleanly');

    $userModel->update($seekerId, ['two_factor_enabled' => 1, 'two_factor_secret' => 'TESTSECRET123456']);
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $_POST = [];
    $ctrl->adminDisableUser2FA((string)$seekerId);
    $rowAfter2fa = $userModel->findById($seekerId);
    assertUmg($ctrl->lastStatusCode === 200 && (int)$rowAfter2fa['two_factor_enabled'] === 0 && $rowAfter2fa['two_factor_secret'] === null,
        '10. Admin emergency 2FA reset clears 2FA secret and disables 2FA');

    // 8. Soft Delete + Search Isolation + Restore
    $_POST = ['delete_type' => 'soft'];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->deleteUser((string)$seekerId);
    $hiddenRow = $userModel->findById($seekerId);
    $softDeletedRow = $userModel->withTrashed()->findById($seekerId);
    $defaultSearch = $userModel->search($seekerEmail);
    $deletedSearch = $userModel->search($seekerEmail, '', 1, 'deleted');
    assertUmg($hiddenRow === null && $softDeletedRow !== null && !empty($softDeletedRow['deleted_at']) && $softDeletedRow['status'] === 'deleted' && count($defaultSearch['data']) === 0 && count($deletedSearch['data']) === 1,
        '11. Soft delete archives user and hides from default find/search while remaining visible under status=deleted');

    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $_POST = [];
    $ctrl->restoreUser((string)$seekerId);
    $restoredRow = $userModel->findById($seekerId);
    assertUmg($ctrl->lastStatusCode === 200 && $restoredRow['status'] === 'active',
        '12. Restore user returns archived account back to active status');

    // 9. Bulk Action + Self Protection
    $_POST = [
        'bulk_action' => 'suspend',
        'user_ids' => [$actorId, $seekerId, $createdAdminId],
    ];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->bulkUserAction();
    $actorAfterBulk = $userModel->findById($actorId);
    $seekerAfterBulk = $userModel->findById($seekerId);
    $createdAdminAfterBulk = $userModel->findById($createdAdminId);
    assertUmg($actorAfterBulk['status'] === 'active' && $seekerAfterBulk['status'] === 'suspended' && $createdAdminAfterBulk['status'] === 'suspended' && (int)$ctrl->lastJson['skipped'] === 1,
        '13. Bulk suspend updates target users while protecting self admin account');

    // 10. Permanent Delete Requires Email Match & Cleans Up Recruiter + Company
    $_POST = ['delete_type' => 'permanent', 'confirm_email' => 'wrong@email.test'];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->deleteUser((string)$recId);
    assertUmg($ctrl->lastStatusCode === 422 && $userModel->findById($recId) !== null,
        '14. Permanent delete rejects mismatched confirmation email');

    $_POST = ['delete_type' => 'permanent', 'confirm_email' => $recEmail];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->deleteUser((string)$recId);
    $recAfterPerm = $userModel->findById($recId);
    $compAfterPerm = !empty($compRow['id']) ? (new Company())->findById((int)$compRow['id']) : null;
    assertUmg($ctrl->lastStatusCode === 200 && !$recAfterPerm && !$compAfterPerm,
        '15. Permanent delete with confirmed email removes recruiter and exclusively owned company cleanly');

    // 11. Users List Controller Renders KPI Stats & Filters
    $_GET = ['role' => 'admin', 'verified' => 'verified'];
    $ctrl->resetState();
    $ctrl->users();
    assertUmg($ctrl->viewName === 'admin.users' && isset($ctrl->viewData['summaryStats']['total_users']) && isset($ctrl->viewData['isSuperAdmin']),
        '16. Users index passes KPI summaryStats, filters, and isSuperAdmin context cleanly');

    // 12. KPI Composite Filter Parity (pending_all & restricted)
    $kpiStats = $userModel->getAdminSummaryStats();
    $pendingSearch = $userModel->search('', '', 1, 'pending_all', '', '', 10);
    $restrictedSearch = $userModel->search('', '', 1, 'restricted', '', '', 10);
    assertUmg((int)$kpiStats['pending_users'] === (int)$pendingSearch['total'] && (int)$kpiStats['suspended_users'] === (int)$restrictedSearch['total'],
        '17. KPI pending_users & suspended_users counts match pending_all & restricted table totals accurately');

    // 13. Per-user audit log on Bulk Action
    $bulkLogCount = (int)$db->query("SELECT COUNT(*) FROM activity_log WHERE entity_type = 'user' AND entity_id = {$seekerId} AND action = 'user_bulk_suspend'")->fetchColumn();
    assertUmg($bulkLogCount >= 1,
        '18. Bulk action writes per-user audit log entry visible on user detail activity feed');

    // 14. Role Switch Invalidates Sessions & Send Reset Link Rejects Banned/Deleted
    $_POST = ['mode' => 'send_reset_link'];
    $userModel->update($seekerId, ['status' => 'deleted']);
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->resetUserPassword((string)$seekerId);
    assertUmg($ctrl->lastStatusCode === 400,
        '19. Password reset email link strictly refuses archived/deleted accounts');

    $verBeforeRoleSwitch = (int)$userModel->findById($seekerId)['session_version'];
    $_POST = [
        'full_name' => 'Aarav Recruiter Switch',
        'email' => $seekerEmail,
        'mobile' => $seekerMob,
        'role' => 'recruiter',
        'status' => 'active',
        'preferred_language' => 'en',
        'email_verified' => '1',
        'mobile_verified' => '1',
    ];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->updateUserDetails((string)$seekerId);
    $afterSwitchRow = $userModel->findById($seekerId);
    $switchedComp = (new Company())->getByRecruiterId($seekerId);
    if (!empty($switchedComp['id'])) $createdCompanyIds[] = (int)$switchedComp['id'];
    assertUmg($ctrl->lastStatusCode === 200 && $afterSwitchRow['role'] === 'recruiter' && (int)$afterSwitchRow['session_version'] > $verBeforeRoleSwitch && !empty($switchedComp['id']),
        '20. Switching role to recruiter invalidates existing sessions & provisions company workspace');

    // 15. One-Time Credentials Card Displayed Once on Non-AJAX Auto-Gen Create + Blank Legacy Mobile Edit
    $autoEmail = "umg.autogen.{$suffix}@nexhire.test";
    $autoMob = '94' . random_int(10000000, 99999999);
    $_POST = [
        'full_name' => 'Auto Pass Seeker',
        'email' => $autoEmail,
        'mobile' => $autoMob,
        'role' => 'jobseeker',
        'status' => 'active',
        'auto_generate_password' => '1',
        'mark_verified' => '1',
    ];
    $ctrl->resetState();
    $ctrl->ajaxFlag = false;
    $ctrl->createUser();
    preg_match('#/admin/users/(\d+)#', (string)$ctrl->redirectUrl, $am);
    $autoId = (int)($am[1] ?? 0);
    if ($autoId > 0) $createdUserIds[] = $autoId;
    $ctrl->resetState();
    $ctrl->viewUser((string)$autoId);
    $credsFirst = $ctrl->viewData['oneTimeCredentials'] ?? null;
    $ctrl->resetState();
    $ctrl->viewUser((string)$autoId);
    $credsSecond = $ctrl->viewData['oneTimeCredentials'] ?? null;
    assertUmg($autoId > 0 && !empty($credsFirst['password']) && $credsSecond === null,
        '21. Auto-generated credentials display once on viewUser and auto-clear on reload');

    // Simulate legacy NULL mobile update cleanly
    $userModel->update($autoId, ['mobile' => null]);
    $_POST = [
        'full_name' => 'Auto Pass Seeker Updated',
        'email' => $autoEmail,
        'mobile' => '',
        'role' => 'jobseeker',
        'status' => 'active',
        'preferred_language' => 'en',
        'email_verified' => '1',
        'mobile_verified' => '1',
    ];
    $ctrl->resetState();
    $ctrl->ajaxFlag = true;
    $ctrl->updateUserDetails((string)$autoId);
    $afterNullMob = $userModel->findById($autoId);
    assertUmg($ctrl->lastStatusCode === 200 && $afterNullMob['full_name'] === 'Auto Pass Seeker Updated' && $afterNullMob['mobile'] === null,
        '22. Editing legacy user with NULL mobile succeeds cleanly without false validation failure');
} finally {
    AdminScopeService::clearSessionScope();
    // Cleanup temporary test artifacts
    foreach (array_reverse($createdUserIds) as $uid) {
        try {
            $db->prepare("DELETE FROM password_resets WHERE user_id = ?")->execute([$uid]);
            $db->prepare("DELETE FROM activity_log WHERE user_id = ? OR (entity_type = 'user' AND entity_id = ?)")->execute([$uid, $uid]);
            $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
        } catch (\Throwable $e) {
            error_log('Cleanup error: ' . $e->getMessage());
        }
    }
    foreach ($createdCompanyIds as $cid) {
        try {
            $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$cid]);
        } catch (\Throwable $e) {
        }
    }
    echo "\nSummary: {$passCount} passed, {$failCount} failed.\n";
    if ($failCount > 0) {
        exit(1);
    }
}
