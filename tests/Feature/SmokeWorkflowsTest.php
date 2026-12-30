<?php
namespace Tests\Feature;

require_once dirname(__DIR__) . '/TestCase.php';

use Tests\TestCase;
use User;
use Job;
use OTP;
use Session;
use Controller;
use ApplicationService;
use BackupManager;
use PDO;

/**
 * Core PHPUnit smoke workflows covering auth, CSRF, RBAC, job lifecycle,
 * duplicate-apply prevention, password reset, and encrypted backup/restore.
 */
class SmokeWorkflowsTest extends TestCase {

    private function createTestUser(string $role = 'jobseeker', string $password = 'SmokePass#123'): array {
        $userModel = new User();
        $uniq = bin2hex(random_bytes(5));
        $email = "smoke_{$role}_{$uniq}@example.test";
        $mobile = '98' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);

        $userId = $userModel->register([
            'full_name' => 'Smoke ' . ucfirst($role) . ' ' . $uniq,
            'email'     => $email,
            'mobile'    => $mobile,
            'password'  => $password,
            'role'      => $role,
            'status'    => 'pending',
        ]);
        $userModel->activate($userId);

        $user = $userModel->findById($userId);
        return [$userModel, $userId, $user, $email, $password];
    }

    private function createTestCompany(int $recruiterId): int {
        $uniq = bin2hex(random_bytes(4));
        $stmt = $this->db->prepare("
            INSERT INTO companies (name, slug, description, website, industry, employee_count, is_verified, is_active, kyc_status, created_at)
            VALUES (:name, :slug, 'Smoke test company', 'https://example.test', 'Technology', '11-50', 1, 1, 'verified', NOW())
        ");
        $stmt->execute([
            'name' => 'Smoke Corp ' . $uniq,
            'slug' => 'smoke-corp-' . $uniq,
        ]);
        $companyId = (int)$this->db->lastInsertId();

        $rpStmt = $this->db->prepare("
            INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type)
            VALUES (:uid, :cid, 'Talent Lead', 'company')
        ");
        $rpStmt->execute(['uid' => $recruiterId, 'cid' => $companyId]);

        return $companyId;
    }

    private function createControllerProbe(): object {
        return new class extends Controller {
            public function checkCsrf(): bool {
                return $this->validateCsrf();
            }

            public function checkRoles(string ...$roles): array {
                ob_start();
                $this->requireRole(...$roles);
                $output = ob_get_clean();
                $decoded = json_decode((string)$output, true);
                $denied = is_array($decoded) && (($decoded['success'] ?? null) === false);
                $role = Session::userRole();
                return [
                    'allowed' => !$denied && Session::isLoggedIn() && in_array($role, $roles, true),
                    'output'  => (string)$output,
                ];
            }
        };
    }

    public function testRegisterLoginAndLogoutWorkflow(): void {
        $userModel = new User();
        $uniq = bin2hex(random_bytes(5));
        $email = "smoke_reg_{$uniq}@example.test";
        $password = 'StrongPass!987';

        // Self-registration cannot escalate to admin and maps 'seeker' -> 'jobseeker'
        $userId = $userModel->register([
            'full_name' => 'Smoke Candidate',
            'email'     => $email,
            'mobile'    => '97' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'password'  => $password,
            'role'      => 'admin',
            'status'    => 'pending',
        ]);
        $this->assertGreaterThan(0, $userId);

        $registered = $userModel->findById($userId);
        $this->assertNotNull($registered);
        $this->assertSame('jobseeker', $registered['role']);
        $this->assertNotSame($password, $registered['password_hash']);
        $this->assertFalse($userModel->verifyPassword('WrongPassword!', $registered['password_hash']));
        $this->assertTrue($userModel->verifyPassword($password, $registered['password_hash']));

        $userModel->activate($userId);
        $activeUser = $userModel->findById($userId);
        $this->assertSame('active', $activeUser['status']);

        $csrfBeforeLogin = Session::generateCsrfToken();
        Session::login($activeUser);

        $this->assertTrue(Session::isLoggedIn());
        $this->assertSame($userId, (int)Session::userId());
        $this->assertSame('jobseeker', Session::userRole());
        $this->assertNotSame($csrfBeforeLogin, Session::csrfToken());

        Session::logout();
        $this->assertFalse(Session::isLoggedIn());
        $this->assertNull(Session::userId());
    }

    public function testCsrfRejectionAndValidTokenAcceptance(): void {
        Session::start();
        $validToken = Session::regenerateCsrfToken();
        $this->assertNotEmpty($validToken);

        $this->assertFalse(Session::validateCsrfToken(null));
        $this->assertFalse(Session::validateCsrfToken(''));
        $this->assertFalse(Session::validateCsrfToken('tampered_invalid_csrf_token'));
        $this->assertTrue(Session::validateCsrfToken($validToken));

        $probe = $this->createControllerProbe();
        $csrfKey = defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf_token';

        $origPost = $_POST;
        $origServer = $_SERVER;
        try {
            $_SERVER['HTTP_X_REQUESTED_WITH'] = 'xmlhttprequest';
            unset($_SERVER['HTTP_X_CSRF_TOKEN'], $_SERVER['HTTP_X_XSRF_TOKEN']);

            // Missing token rejected
            $_POST = [];
            ob_start();
            $missingOk = $probe->checkCsrf();
            $missingOut = ob_get_clean();
            $this->assertFalse($missingOk);
            $this->assertStringContainsString('CSRF mismatch', $missingOut);

            // Wrong token rejected
            $_POST = [$csrfKey => 'wrong-token-value'];
            ob_start();
            $wrongOk = $probe->checkCsrf();
            $wrongOut = ob_get_clean();
            $this->assertFalse($wrongOk);
            $this->assertStringContainsString('CSRF mismatch', $wrongOut);

            // Valid token accepted
            $_POST = [$csrfKey => $validToken];
            $this->assertTrue($probe->checkCsrf());
        } finally {
            $_POST = $origPost;
            $_SERVER = $origServer;
        }
    }

    public function testRoleBasedAccessEnforcesSeekerRecruiterAndAdminBoundaries(): void {
        $probe = $this->createControllerProbe();
        $origServer = $_SERVER;
        try {
            $_SERVER['HTTP_X_REQUESTED_WITH'] = 'xmlhttprequest';
            $_SERVER['REQUEST_URI'] = '/smoke/rbac-probe';

            // 1. Seeker role (DB-backed)
            [, $seekerId, $seeker] = $this->createTestUser(ROLE_JOBSEEKER);
            \Controller::clearCachedCurrentUser();
            Session::login($seeker);
            $this->assertTrue($probe->checkRoles(ROLE_JOBSEEKER)['allowed']);
            $deniedRecruiter = $probe->checkRoles(ROLE_RECRUITER);
            $this->assertFalse($deniedRecruiter['allowed']);
            $this->assertStringContainsString('permission', strtolower($deniedRecruiter['output']));
            $deniedAdmin = $probe->checkRoles(ROLE_ADMIN);
            $this->assertFalse($deniedAdmin['allowed']);

            // 2. Recruiter role (DB-backed)
            [, $recruiterId, $recruiter] = $this->createTestUser(ROLE_RECRUITER);
            \Controller::clearCachedCurrentUser();
            Session::login($recruiter);
            $this->assertTrue($probe->checkRoles(ROLE_RECRUITER)['allowed']);
            $this->assertFalse($probe->checkRoles(ROLE_JOBSEEKER)['allowed']);
            $this->assertFalse($probe->checkRoles(ROLE_ADMIN)['allowed']);

            // 3. Admin role (explicitly promoted in DB after register() blocks self-assignment + 2FA enabled)
            [, $adminId] = $this->createTestUser(ROLE_JOBSEEKER);
            $this->db->prepare("UPDATE users SET role = 'admin', two_factor_enabled = 1, two_factor_secret = 'SMOKETESTSECRET' WHERE id = ?")
                ->execute([$adminId]);
            $admin = (new User())->findById($adminId);
            \Controller::clearCachedCurrentUser();
            Session::login($admin);
            $this->assertTrue($probe->checkRoles(ROLE_ADMIN)['allowed']);
            $this->assertFalse($probe->checkRoles(ROLE_JOBSEEKER)['allowed']);
        } finally {
            $_SERVER = $origServer;
        }
    }

    public function testRecruiterCanPostJobAndRetrieveIt(): void {
        [, $recruiterId] = $this->createTestUser(ROLE_RECRUITER);
        $companyId = $this->createTestCompany($recruiterId);

        $catId = (int)$this->db->query("SELECT id FROM job_categories ORDER BY id ASC LIMIT 1")->fetchColumn();
        $jobModel = new Job();
        $uniq = bin2hex(random_bytes(4));
        $slug = "smoke-php-engineer-{$uniq}";

        $jobId = $jobModel->create([
            'company_id'     => $companyId,
            'recruiter_id'   => $recruiterId,
            'title'          => 'Smoke PHP Engineer ' . $uniq,
            'slug'           => $slug,
            'description'    => 'Build and test scalable PHP 8.2 applications.',
            'requirements'   => 'PHP 8, MySQL PDO',
            'category_id'    => $catId ?: null,
            'location_text'  => 'Pune, Maharashtra',
            'city'           => 'Pune',
            'work_type'      => 'hybrid',
            'job_type'       => 'full_time',
            'skills_required'=> json_encode(['PHP', 'MySQL', 'PHPUnit']),
            'vacancies'      => 2,
            'status'         => 'active',
            'deadline'       => date('Y-m-d', strtotime('+30 days')),
        ]);

        $this->assertGreaterThan(0, $jobId);
        $created = $jobModel->findById($jobId);
        $this->assertNotNull($created);
        $this->assertSame($slug, $created['slug']);
        $this->assertSame('active', $created['status']);

        $bySlug = $jobModel->getJobBySlug($slug);
        $this->assertNotNull($bySlug);
        $this->assertSame($jobId, (int)$bySlug['id']);
    }

    public function testJobApplySucceedsOnceAndBlocksDuplicateApply(): void {
        [, $recruiterId] = $this->createTestUser(ROLE_RECRUITER);
        $companyId = $this->createTestCompany($recruiterId);
        [, $seekerId] = $this->createTestUser(ROLE_JOBSEEKER);

        $catId = (int)$this->db->query("SELECT id FROM job_categories ORDER BY id ASC LIMIT 1")->fetchColumn();
        $jobModel = new Job();
        $uniq = bin2hex(random_bytes(4));

        $jobId = $jobModel->create([
            'company_id'     => $companyId,
            'recruiter_id'   => $recruiterId,
            'title'          => 'Smoke Backend Developer ' . $uniq,
            'slug'           => 'smoke-backend-dev-' . $uniq,
            'description'    => 'Backend developer test job.',
            'category_id'    => $catId ?: null,
            'city'           => 'Mumbai',
            'work_type'      => 'onsite',
            'job_type'       => 'full_time',
            'status'         => 'active',
            'deadline'       => date('Y-m-d', strtotime('+15 days')),
        ]);

        $resumeDir = ROOT_PATH . '/writable/uploads/resumes';
        if (!is_dir($resumeDir)) {
            @mkdir($resumeDir, 0755, true);
        }
        $resumeFilename = 'smoke_resume_' . $uniq . '.pdf';
        $resumeAbsPath = $resumeDir . '/' . $resumeFilename;
        $resumeRelPath = 'writable/uploads/resumes/' . $resumeFilename;
        file_put_contents($resumeAbsPath, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
        // Register the resume on the seeker's own profile so ApplicationService's anti-IDOR ownership guard allows owner apply
        $this->db->prepare("INSERT INTO jobseeker_profiles (user_id, resume_path) VALUES (?, ?) ON DUPLICATE KEY UPDATE resume_path = VALUES(resume_path)")
                 ->execute([$seekerId, $resumeRelPath]);

        try {
            $appService = new ApplicationService();

            // Self-apply by job owner is blocked
            $selfAttempt = $appService->apply($jobId, $recruiterId, $resumeRelPath, 'Owner test');
            $this->assertFalse($selfAttempt['success']);

            // First valid application succeeds
            $first = $appService->apply($jobId, $seekerId, $resumeRelPath, 'First application');
            $this->assertTrue($first['success'], $first['error'] ?? 'First application should succeed');

            // Duplicate application by same candidate is blocked
            $second = $appService->apply($jobId, $seekerId, $resumeRelPath, 'Duplicate application');
            $this->assertFalse($second['success']);
            $this->assertStringContainsString('already applied', strtolower((string)$second['error']));
        } finally {
            if (file_exists($resumeAbsPath)) {
                @unlink($resumeAbsPath);
            }
        }
    }

    public function testPasswordResetOtpUpdatesPasswordAndInvalidatesTokenAndSessions(): void {
        $oldPass = 'OldPass#123';
        $newPass = 'NewPass#456!';
        [$userModel, $userId, $user, $email] = $this->createTestUser(ROLE_JOBSEEKER, $oldPass);
        $initialVersion = (int)($user['session_version'] ?? 1);

        $otpModel = new OTP();
        $otp = $otpModel->generateOTP($email, 'password_reset', $userId);
        $this->assertNotEmpty($otp);

        // Wrong OTP rejected
        $this->assertFalse($otpModel->verifyOTP($email, '000000', 'password_reset'));

        // Correct OTP accepted once
        $this->assertTrue($otpModel->verifyOTP($email, $otp, 'password_reset'));

        // Replaying the consumed OTP is blocked
        $this->assertFalse($otpModel->verifyOTP($email, $otp, 'password_reset'));
        $this->assertSame('already_used', $otpModel->getLastFailureReason());

        // Password update & global session invalidation
        $this->assertTrue($userModel->update($userId, ['password_hash' => User::hashPassword($newPass)]));
        $this->assertTrue($userModel->invalidateSessions($userId));

        $updated = $userModel->findById($userId);
        $this->assertSame($initialVersion + 1, (int)$updated['session_version']);
        $this->assertFalse($userModel->verifyPassword($oldPass, $updated['password_hash']));
        $this->assertTrue($userModel->verifyPassword($newPass, $updated['password_hash']));
    }

    public function testEncryptedBackupCreateInspectAndRestoreRoundtrip(): void {
        if (!$this->db) {
            $this->markTestSkipped('Testing DB connection unavailable.');
            return;
        }
        // DDL inside BackupManager::restore() commits transactions implicitly; clear test wrapper tx cleanly
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }

        $backupDir = BackupManager::getBackupDir();
        $createdFile = '';
        $safetyFile = '';
        $probeKey = 'smoke_restore_probe_' . bin2hex(random_bytes(4));

        try {
            $beforeUsers = (int)$this->db->query("SELECT COUNT(*) FROM users")->fetchColumn();
            $backup = BackupManager::createBackup('phpunit_smoke', 'database', false, ['encrypt' => true]);

            $this->assertTrue($backup['success'] ?? false, $backup['error'] ?? 'Backup creation failed');
            $createdFile = (string)$backup['file'];
            $this->assertStringEndsWith('.zip.enc', $createdFile);
            $this->assertFileExists($backupDir . '/' . $createdFile);

            $inspect = BackupManager::inspectBackup($createdFile);
            $this->assertTrue($inspect['valid'] ?? false);
            $this->assertTrue($inspect['checksum_verified'] ?? false);

            // Mutate DB state after snapshot to prove restore reverts the database cleanly
            $stmt = $this->db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (?, 'temp_probe', 'general', 'text')");
            $stmt->execute([$probeKey]);
            $probeVal = $this->db->query("SELECT setting_value FROM site_settings WHERE setting_key = " . $this->db->quote($probeKey))->fetchColumn();
            $this->assertSame('temp_probe', $probeVal);

            $restore = BackupManager::restore($createdFile, 'replace');
            $safetyFile = (string)($restore['safety_snapshot'] ?? '');

            $this->assertTrue($restore['success'] ?? false, $restore['error'] ?? 'Restore failed');
            $this->assertFalse(BackupManager::isMaintenanceMode());

            $afterUsers = (int)$this->db->query("SELECT COUNT(*) FROM users")->fetchColumn();
            $this->assertSame($beforeUsers, $afterUsers);

            $probeAfterRestore = $this->db->query("SELECT setting_value FROM site_settings WHERE setting_key = " . $this->db->quote($probeKey))->fetchColumn();
            $this->assertFalse($probeAfterRestore);

            $integrity = BackupManager::verifyDataIntegrity($this->db);
            $this->assertTrue($integrity['all_passed'] ?? false);
        } finally {
            $this->db->prepare("DELETE FROM site_settings WHERE setting_key = ?")->execute([$probeKey]);
            BackupManager::disableMaintenanceMode();
            if ($createdFile !== '' && file_exists($backupDir . '/' . $createdFile)) {
                @unlink($backupDir . '/' . $createdFile);
            }
            if ($safetyFile !== '' && file_exists($backupDir . '/' . $safetyFile)) {
                @unlink($backupDir . '/' . $safetyFile);
            }
        }
    }
}
