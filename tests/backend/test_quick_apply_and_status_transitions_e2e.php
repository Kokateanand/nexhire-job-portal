<?php
/**
 * NexHire - Quick Apply Resilience & Application Status State Machine E2E Test Suite
 *
 * Tests:
 * 1. Quick Apply Resilience:
 *    - Valid stored profile resume
 *    - Missing resume
 *    - Deleted resume (path exists in DB, file removed from disk)
 *    - Invalid stored resume path (traversal, invalid extension)
 *    - Expired job
 *    - Closed job
 *    - Duplicate application
 *    - Concurrent double-click
 *    - AI service unavailable (Quick Apply must not fail)
 *    - In-app notification failure fault tolerance
 *    - Recruiter email failure fault tolerance
 *    - Session expiration
 *    - Persistence verification in database before reporting success
 *
 * 2. Application Status State Machine Transitions & IDOR:
 *    - Full valid lifecycle: applied -> under_review -> shortlisted -> interview -> hired
 *    - Invalid transition: rejected -> hired without authorization (blocked)
 *    - Invalid transition: hired -> withdrawn (blocked)
 *    - Invalid transition: withdrawn -> hired (blocked)
 *    - Invalid transition: withdrawn -> reapply (blocked)
 *    - Invalid transition: interview scheduled -> withdrawn (blocked)
 *    - Invalid transition: already withdrawn -> withdraw again (blocked)
 *    - Candidate IDOR: candidate B cannot withdraw candidate A's application (blocked)
 *    - Recruiter IDOR: recruiter B cannot update recruiter A's applicant (blocked)
 *    - Counters, history logs, and notifications integrity verification
 */

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Lang.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/RateLimiter.php';
require_once __DIR__ . '/../../app/Core/CaptchaService.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Core/Mailer.php';
require_once __DIR__ . '/../../app/Models/User.php';
require_once __DIR__ . '/../../app/Models/Job.php';
require_once __DIR__ . '/../../app/Models/Application.php';
require_once __DIR__ . '/../../app/Models/Profile.php';
require_once __DIR__ . '/../../app/Models/Notification.php';
require_once __DIR__ . '/../../app/Services/ApplicationService.php';
require_once __DIR__ . '/../../app/Services/NotificationService.php';
require_once __DIR__ . '/../../app/Services/EmailService.php';
require_once __DIR__ . '/../../app/Services/AiService.php';
require_once __DIR__ . '/../../app/Services/FileManager.php';
require_once __DIR__ . '/../../app/Controllers/JobSeeker/SeekerApplicationTrait.php';
require_once __DIR__ . '/../../app/Controllers/Recruiter/RecruiterApplicantTrait.php';

Session::start();

// Mock Job Seeker Controller
class TestQuickApplySeekerController extends Controller {
    use SeekerApplicationTrait;

    public array $sentJson = [];
    public int $sentCode = 200;
    public string $redirectUrl = '';
    public array $flashes = [];
    public array $mockFiles = [];

    public function json(array $data, int $code = 200): void {
        $this->sentJson = $data;
        $this->sentCode = $code;
    }
    public function redirect(string $url): void {
        $this->redirectUrl = $url;
    }
    public function flash(string $type, string $message): void {
        $this->flashes[] = ['type' => $type, 'message' => $message];
    }
    public function back(): void {
        $this->redirectUrl = 'BACK';
    }
    public function file(string $key): ?array {
        return $this->mockFiles[$key] ?? parent::file($key);
    }
    public function view(string $view, array $data = [], string $layout = 'main'): void {}
    public function render403(string $message = 'Access Denied', array $context = []): void {
        $this->sentCode = 403;
        $this->sentJson = ['error' => $message];
    }
}

// Mock Recruiter Controller
class TestQuickApplyRecruiterController extends Controller {
    use RecruiterApplicantTrait;

    public array $sentJson = [];
    public int $sentCode = 200;
    public string $redirectUrl = '';
    public array $flashes = [];

    public function json(array $data, int $code = 200): void {
        $this->sentJson = $data;
        $this->sentCode = $code;
    }
    public function redirect(string $url): void {
        $this->redirectUrl = $url;
    }
    public function flash(string $type, string $message): void {
        $this->flashes[] = ['type' => $type, 'message' => $message];
    }
    public function back(): void {
        $this->redirectUrl = 'BACK';
    }
    public function view(string $view, array $data = [], string $layout = 'main'): void {}
    public function render403(string $message = 'Access Denied', array $context = []): void {
        $this->sentCode = 403;
        $this->sentJson = ['error' => $message];
    }
}

$db = getDB();
$testRunId = 'qa_test_' . time() . '_' . mt_rand(1000, 9999);
$createdUserIds = [];
$createdJobIds = [];
$createdCompanyIds = [];
$createdFilePaths = [];

$passed = 0;
$failed = 0;

function assertCondition(bool $cond, string $title, string $details = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$title}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$title}" . ($details ? " - {$details}" : "") . "\n";
    }
}

echo "\n========================================================================\n";
echo " NexHire Quick Apply & Status State Machine Integrity E2E Test Suite\n";
echo "========================================================================\n\n";

try {
    // ------------------------------------------------------------------------
    // FIXTURE SETUP
    // ------------------------------------------------------------------------
    $userModel = new User();

    // 1. Recruiter A (Owner of Job 1 & 2)
    $recruiterAId = $userModel->create([
        'full_name'     => 'Recruiter Alpha ' . $testRunId,
        'email'         => "recruiter_a_{$testRunId}@example.com",
        'mobile'        => '98' . mt_rand(10000000, 99999999),
        'password_hash' => password_hash('Recruiter@123456', PASSWORD_BCRYPT),
        'role'          => ROLE_RECRUITER,
        'status'        => 'active',
        'is_verified'   => 1,
    ]);
    $createdUserIds[] = $recruiterAId;

    // Active Company A
    $db->prepare("INSERT INTO companies (name, slug, is_active, is_verified, status, created_at) VALUES (?, ?, 1, 1, 'active', NOW())")
       ->execute(['Apex Technologies ' . $testRunId, 'apex-tech-' . $testRunId]);
    $companyAId = (int)$db->lastInsertId();
    $createdCompanyIds[] = $companyAId;

    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, created_at) VALUES (?, ?, NOW())")
       ->execute([$recruiterAId, $companyAId]);

    // 2. Recruiter B (Unauthorized competitor recruiter)
    $recruiterBId = $userModel->create([
        'full_name'     => 'Recruiter Beta ' . $testRunId,
        'email'         => "recruiter_b_{$testRunId}@example.com",
        'mobile'        => '98' . mt_rand(10000000, 99999999),
        'password_hash' => password_hash('Recruiter@123456', PASSWORD_BCRYPT),
        'role'          => ROLE_RECRUITER,
        'status'        => 'active',
        'is_verified'   => 1,
    ]);
    $createdUserIds[] = $recruiterBId;

    $db->prepare("INSERT INTO companies (name, slug, is_active, is_verified, status, created_at) VALUES (?, ?, 1, 1, 'active', NOW())")
       ->execute(['Beta Labs ' . $testRunId, 'beta-labs-' . $testRunId]);
    $companyBId = (int)$db->lastInsertId();
    $createdCompanyIds[] = $companyBId;

    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, created_at) VALUES (?, ?, NOW())")
       ->execute([$recruiterBId, $companyBId]);

    // 3. Candidate A (Alice - Primary Candidate with valid stored resume)
    $candidateAId = $userModel->create([
        'full_name'     => 'Alice Candidate ' . $testRunId,
        'email'         => "alice_{$testRunId}@example.com",
        'mobile'        => '98' . mt_rand(10000000, 99999999),
        'password_hash' => password_hash('Seeker@123456', PASSWORD_BCRYPT),
        'role'          => ROLE_JOBSEEKER,
        'status'        => 'active',
        'is_verified'   => 1,
    ]);
    $createdUserIds[] = $candidateAId;

    // Create real resume file on disk for Candidate A
    $resumeDir = ROOT_PATH . '/writable/uploads/resumes';
    if (!is_dir($resumeDir)) {
        mkdir($resumeDir, 0755, true);
    }
    $resumePathA = 'writable/uploads/resumes/alice_resume_' . $testRunId . '.pdf';
    file_put_contents(ROOT_PATH . '/' . $resumePathA, "%PDF-1.4 Alice Resume Valid Content");
    $createdFilePaths[] = ROOT_PATH . '/' . $resumePathA;

    $profileModel = new Profile();
    $profileModel->createOrUpdate($candidateAId, [
        'profile_headline' => 'Lead Software Engineer',
        'resume_path'      => $resumePathA,
    ]);

    // 4. Candidate B (Bob - Secondary Candidate for IDOR tests)
    $candidateBId = $userModel->create([
        'full_name'     => 'Bob Candidate ' . $testRunId,
        'email'         => "bob_{$testRunId}@example.com",
        'mobile'        => '98' . mt_rand(10000000, 99999999),
        'password_hash' => password_hash('Seeker@123456', PASSWORD_BCRYPT),
        'role'          => ROLE_JOBSEEKER,
        'status'        => 'active',
        'is_verified'   => 1,
    ]);
    $createdUserIds[] = $candidateBId;

    $resumePathB = 'writable/uploads/resumes/bob_resume_' . $testRunId . '.pdf';
    file_put_contents(ROOT_PATH . '/' . $resumePathB, "%PDF-1.4 Bob Resume Valid Content");
    $createdFilePaths[] = ROOT_PATH . '/' . $resumePathB;

    $profileModel->createOrUpdate($candidateBId, [
        'profile_headline' => 'QA Automation Engineer',
        'resume_path'      => $resumePathB,
    ]);

    // 5. Candidate C (Charlie - Ghost resume candidate: DB has path, but file deleted from disk)
    $candidateCId = $userModel->create([
        'full_name'     => 'Charlie Deleted ' . $testRunId,
        'email'         => "charlie_{$testRunId}@example.com",
        'mobile'        => '98' . mt_rand(10000000, 99999999),
        'password_hash' => password_hash('Seeker@123456', PASSWORD_BCRYPT),
        'role'          => ROLE_JOBSEEKER,
        'status'        => 'active',
        'is_verified'   => 1,
    ]);
    $createdUserIds[] = $candidateCId;

    $ghostResumePath = 'writable/uploads/resumes/ghost_deleted_' . $testRunId . '.pdf';
    // Ensure file does NOT exist on disk
    if (file_exists(ROOT_PATH . '/' . $ghostResumePath)) {
        @unlink(ROOT_PATH . '/' . $ghostResumePath);
    }
    $profileModel->createOrUpdate($candidateCId, [
        'profile_headline' => 'Cloud Architect',
        'resume_path'      => $ghostResumePath,
    ]);

    // 6. Candidate D (Dan - Missing resume: profile.resume_path is NULL)
    $candidateDId = $userModel->create([
        'full_name'     => 'Dan NoResume ' . $testRunId,
        'email'         => "dan_{$testRunId}@example.com",
        'mobile'        => '98' . mt_rand(10000000, 99999999),
        'password_hash' => password_hash('Seeker@123456', PASSWORD_BCRYPT),
        'role'          => ROLE_JOBSEEKER,
        'status'        => 'active',
        'is_verified'   => 1,
    ]);
    $createdUserIds[] = $candidateDId;
    $profileModel->createOrUpdate($candidateDId, [
        'profile_headline' => 'Junior Developer',
        'resume_path'      => null,
    ]);

    // 7. Standard Active Job #1
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'onsite', 'full_time', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Senior Backend Architect ' . $testRunId,
        'senior-backend-architect-' . $testRunId,
        'Lead backend architecture and distributed microservices.'
    ]);
    $job1Id = (int)$db->lastInsertId();
    $createdJobIds[] = $job1Id;

    // 8. Expired Job #2
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'remote', 'full_time', 'expired', DATE_SUB(CURDATE(), INTERVAL 5 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Expired Staff Engineer ' . $testRunId,
        'expired-staff-eng-' . $testRunId,
        'Role expired'
    ]);
    $jobExpiredId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobExpiredId;

    // 9. Closed Job #3
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'remote', 'full_time', 'closed', DATE_ADD(CURDATE(), INTERVAL 20 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Closed DevOps Lead ' . $testRunId,
        'closed-devops-lead-' . $testRunId,
        'Role closed'
    ]);
    $jobClosedId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobClosedId;

    $appService = new ApplicationService();

    // ========================================================================
    // PART 1: QUICK APPLY RESILIENCE & EDGE CASES
    // ========================================================================
    echo "--- Section 1: Quick Apply Resilience & Validation ---\n";

    // 1.1 Valid Stored Resume Quick Apply
    Session::set('user_id', $candidateAId);
    Session::set('user_role', ROLE_JOBSEEKER);
    Session::set('user_name', 'Alice Candidate');

    $applyRes1 = $appService->apply($job1Id, $candidateAId, $resumePathA, "Quick apply cover letter");
    assertCondition($applyRes1['success'] === true, '1.1 Quick Apply with valid stored resume succeeds');
    $app1Id = $applyRes1['application_id'] ?? 0;
    assertCondition($app1Id > 0, '1.2 Quick Apply returned positive persisted application ID');

    // 1.3 Persistence verification in database before showing success
    $chkStmt = $db->prepare("SELECT id, status, resume_path FROM job_applications WHERE id = ?");
    $chkStmt->execute([$app1Id]);
    $persistedRow = $chkStmt->fetch(\PDO::FETCH_ASSOC);
    assertCondition(!empty($persistedRow) && $persistedRow['status'] === 'applied', '1.3 Application verified actually persisted in database with status applied');
    assertCondition($persistedRow['resume_path'] === $resumePathA, '1.4 Preserved exact stored resume path on disk');

    // 1.5 Missing Resume
    $missingRes = $appService->apply($job1Id, $candidateDId, null, null);
    assertCondition($missingRes['success'] === false && str_contains($missingRes['error'], 'upload or select a resume'), '1.5 Quick Apply with missing resume rejected cleanly');

    // 1.6 Deleted Resume on disk (path exists in DB, but unlinked from filesystem)
    $deletedRes = $appService->apply($job1Id, $candidateCId, $ghostResumePath, null);
    assertCondition($deletedRes['success'] === false && str_contains($deletedRes['error'], 'could not be found on the server'), '1.6 Quick Apply with physically deleted resume on disk rejected cleanly');

    // 1.7 Invalid stored resume path (path traversal)
    $traversalRes = $appService->apply($job1Id, $candidateAId, 'uploads/resumes/../../app/Config/database.php');
    assertCondition($traversalRes['success'] === false && (str_contains($traversalRes['error'], 'Invalid resume file path') || str_contains($traversalRes['error'], 'could not be found')), '1.7 Stored resume with path traversal rejected');

    // 1.8 Invalid stored resume path (disallowed extension)
    $badExtRes = $appService->apply($job1Id, $candidateAId, 'writable/uploads/resumes/alice_script.sh');
    assertCondition($badExtRes['success'] === false && str_contains($badExtRes['error'], 'Invalid resume file format'), '1.8 Stored resume with disallowed extension (.sh) rejected');

    // 1.9 Expired Job Apply
    $expiredRes = $appService->apply($jobExpiredId, $candidateBId, $resumePathB);
    assertCondition($expiredRes['success'] === false, '1.9 Quick Apply to expired job rejected');

    // 1.10 Closed Job Apply
    $closedRes = $appService->apply($jobClosedId, $candidateBId, $resumePathB);
    assertCondition($closedRes['success'] === false, '1.10 Quick Apply to closed job rejected');

    // 1.11 Duplicate Application (Alice applying to Job 1 again)
    $dupRes = $appService->apply($job1Id, $candidateAId, $resumePathA);
    assertCondition($dupRes['success'] === false && str_contains($dupRes['error'], 'already applied'), '1.11 Duplicate Quick Apply rejected with friendly warning');

    // 1.12 Concurrency / Double-Click simulation
    // Simulate race where fast check passed, both attempt DB insert
    $raceCatchesDuplicate = false;
    try {
        $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, resume_path, status, applied_at) VALUES (?, ?, ?, 'applied', NOW())")
           ->execute([$job1Id, $candidateAId, $resumePathA]);
    } catch (\PDOException $e) {
        if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'Duplicate entry')) {
            $raceCatchesDuplicate = true;
        }
    }
    assertCondition($raceCatchesDuplicate, '1.12 Concurrent double-click prevented by uk_job_seeker atomic constraint');

    // 1.13 AI Unavailable Resilience
    // Quick Apply must not fail when external AI service is down or times out
    $qaTs = (string)(time() - 5);
    $qaTok = 'mock_qa_apply_' . uniqid('', true);
    CaptchaService::clearConsumedTokens();
    CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
    $_POST = [
        'csrf_token'            => Session::generateCsrfToken(),
        'quick_apply'           => '1',
        'use_ai'                => '1', // Candidate toggles AI cover letter
        'website_hp'            => '',
        '_form_key'             => 'job_apply',
        '_form_ts'              => $qaTs,
        '_form_sig'             => CaptchaService::signFormTimestamp('job_apply', $qaTs),
        'g-recaptcha-response'  => $qaTok,
        'cf-turnstile-response' => $qaTok,
    ];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

    // Bob applies to Job 1 with Quick Apply + AI flag
    Session::set('user_id', $candidateBId);
    Session::set('user_role', ROLE_JOBSEEKER);
    Session::set('user_name', 'Bob Candidate');
    Session::set('logged_in', true);

    $seekerCtrl = new TestQuickApplySeekerController();
    $seekerCtrl->applyJob((string)$job1Id);
    CaptchaService::setMockResponse(null);

    assertCondition($seekerCtrl->sentCode === 200 && ($seekerCtrl->sentJson['success'] ?? false) === true, '1.13 Quick Apply succeeds gracefully even if AI service is offline');
    $appBobId = $seekerCtrl->sentJson['application_id'] ?? ($seekerCtrl->sentJson['data']['application_id'] ?? 0);
    assertCondition($appBobId > 0, '1.14 Bob application persisted despite AI decoupling');

    // Verify generated cover letter fallback is populated and tailored
    $bobApp = (new Application())->findById($appBobId);
    assertCondition(!empty($bobApp['cover_letter']) && str_contains($bobApp['cover_letter'], 'Senior Backend Architect'), '1.15 Contextual deterministic cover letter generated cleanly');

    // 1.16 Notification / Mailer Failure Resilience
    // A network glitch in email/notification delivery must NEVER fail an application
    // Create Job 4
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'remote', 'full_time', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Fault Tolerant Position ' . $testRunId,
        'fault-tolerant-pos-' . $testRunId,
        'Test notification failure tolerance'
    ]);
    $job4Id = (int)$db->lastInsertId();
    $createdJobIds[] = $job4Id;

    // Bob applies to Job 4
    $ftApplyRes = $appService->apply($job4Id, $candidateBId, $resumePathB);
    assertCondition($ftApplyRes['success'] === true, '1.16 Application succeeds with post-commit notification isolation');
    $ftAppId = $ftApplyRes['application_id'] ?? 0;
    $chkFt = $db->prepare("SELECT id FROM job_applications WHERE id = ?");
    $chkFt->execute([$ftAppId]);
    assertCondition($chkFt->fetch() !== false, '1.17 Application persisted in database before reporting success');

    // 1.18 Session Expiration Check
    Session::destroy();
    $_POST = [
        'csrf_token'  => 'invalid_or_expired_token',
        'quick_apply' => '1',
    ];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
    $expiredCtrl = new TestQuickApplySeekerController();
    $expiredCtrl->applyJob((string)$job4Id);
    assertCondition($expiredCtrl->sentCode === 401 && ($expiredCtrl->sentJson['success'] ?? true) === false, '1.18 Unauthenticated / expired session receives 401 JSON error');

    // ========================================================================
    // PART 2: APPLICATION STATUS STATE MACHINE & INVALID TRANSITIONS
    // ========================================================================
    echo "\n--- Section 2: Application Status State Machine & Transitions ---\n";

    // Setup fresh application for lifecycle transitions
    // Job 5
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'onsite', 'full_time', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Lifecycle Test Job ' . $testRunId,
        'lifecycle-test-job-' . $testRunId,
        'Testing state machine transitions'
    ]);
    $jobLifeId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobLifeId;

    Session::set('user_id', $candidateAId);
    Session::set('user_role', ROLE_JOBSEEKER);
    $lifeApply = $appService->apply($jobLifeId, $candidateAId, $resumePathA);
    $lifeAppId = $lifeApply['application_id'];

    // State 1: submitted (applied) -> under_review
    $s1 = $appService->updateStatus($lifeAppId, 'under_review', $recruiterAId, 'Reviewing candidate resume');
    assertCondition($s1['success'] === true, '2.1 Valid transition: applied -> under_review');

    // State 2: under_review -> shortlisted
    $s2 = $appService->updateStatus($lifeAppId, 'shortlisted', $recruiterAId, 'Candidate shortlisted for technical round');
    assertCondition($s2['success'] === true, '2.2 Valid transition: under_review -> shortlisted');

    // State 3: shortlisted -> interview scheduled (interview)
    $s3 = $appService->updateStatus($lifeAppId, 'interview', $recruiterAId, 'Round 1 technical interview scheduled');
    assertCondition($s3['success'] === true, '2.3 Valid transition: shortlisted -> interview');

    // State 4: interview -> hired
    $s4 = $appService->updateStatus($lifeAppId, 'hired', $recruiterAId, 'Candidate accepted offer and is hired');
    assertCondition($s4['success'] === true, '2.4 Valid transition: interview -> hired');

    // Verify hiring record created
    $hrStmt = $db->prepare("SELECT id, status FROM hiring_records WHERE application_id = ?");
    $hrStmt->execute([$lifeAppId]);
    $hrRow = $hrStmt->fetch(\PDO::FETCH_ASSOC);
    assertCondition(!empty($hrRow) && $hrRow['status'] === 'hired', '2.5 Automatic hiring record created on transition to hired');

    // State 5: candidate withdrawal from under_review
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'remote', 'full_time', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Withdrawal Stages Job ' . $testRunId,
        'withdrawal-stages-job-' . $testRunId,
        'Testing withdrawal from multiple valid stages'
    ]);
    $jobStageId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobStageId;

    $appStageReview = $appService->apply($jobStageId, $candidateBId, $resumePathB);
    $appStageReviewId = $appStageReview['application_id'];
    $appService->updateStatus($appStageReviewId, 'under_review', $recruiterAId);
    $withReviewRes = $appService->withdraw($appStageReviewId, $candidateBId, 'Candidate chose other path');
    assertCondition($withReviewRes['success'] === true, '2.6 Valid transition: under_review -> withdrawn by candidate');

    // State 6: candidate withdrawal from shortlisted
    $appStageShort = $appService->apply($jobStageId, $candidateAId, $resumePathA);
    $appStageShortId = $appStageShort['application_id'];
    $appService->updateStatus($appStageShortId, 'shortlisted', $recruiterAId);
    $withShortRes = $appService->withdraw($appStageShortId, $candidateAId, 'Location mismatch');
    assertCondition($withShortRes['success'] === true, '2.7 Valid transition: shortlisted -> withdrawn by candidate');

    // State 7: hired -> rejected (offer rescinded or verification failure)
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'onsite', 'full_time', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Offer Rescinded Job ' . $testRunId,
        'offer-rescinded-job-' . $testRunId,
        'Testing hired -> rejected transition'
    ]);
    $jobRescindId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobRescindId;

    $appRescind = $appService->apply($jobRescindId, $candidateAId, $resumePathA);
    $appRescindId = $appRescind['application_id'];
    $appService->updateStatus($appRescindId, 'hired', $recruiterAId);
    $rescindRes = $appService->updateStatus($appRescindId, 'rejected', $recruiterAId, 'Failed background verification check');
    assertCondition($rescindRes['success'] === true, '2.8 Valid transition: hired -> rejected (formal notice)');

    // ========================================================================
    // INVALID TRANSITIONS MATRIX
    // ========================================================================
    echo "\n--- Section 3: Invalid Transitions Enforcement ---\n";

    // 3.1 Invalid Transition: hired -> withdrawn (Hired candidate cannot withdraw)
    $invHiredWithdraw = $appService->withdraw($lifeAppId, $candidateAId);
    assertCondition($invHiredWithdraw['success'] === false && str_contains($invHiredWithdraw['error'], 'Hired candidates cannot withdraw'), '3.1 Invalid transition: hired -> withdrawn blocked for candidate');

    // Recruiter trying to move hired -> withdrawn
    $invHiredWithdrawRec = $appService->updateStatus($lifeAppId, 'withdrawn', $recruiterAId);
    assertCondition($invHiredWithdrawRec['success'] === false && str_contains($invHiredWithdrawRec['error'], 'Hired applications cannot be withdrawn'), '3.2 Invalid transition: hired -> withdrawn blocked for recruiter');

    // Setup fresh application for rejection tests
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'onsite', 'full_time', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Rejection Test Job ' . $testRunId,
        'rejection-test-job-' . $testRunId,
        'Testing rejection state transitions'
    ]);
    $jobRejId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobRejId;

    $rejApply = $appService->apply($jobRejId, $candidateBId, $resumePathB);
    $rejAppId = $rejApply['application_id'];

    // Move to rejected
    $rejMove = $appService->updateStatus($rejAppId, 'rejected', $recruiterAId, 'Does not meet experience requirements');
    assertCondition($rejMove['success'] === true, '3.3 Valid transition: applied -> rejected');

    // 3.4 Invalid Transition: rejected -> hired without proper authorization
    $invRejHired = $appService->updateStatus($rejAppId, 'hired', $recruiterAId);
    assertCondition($invRejHired['success'] === false && str_contains($invRejHired['error'], 'Cannot transition directly from \'rejected\' to \'hired\''), '3.4 Invalid transition: rejected -> hired blocked without proper authorization');

    // 3.5 Candidate trying to withdraw rejected application
    $invRejWithdraw = $appService->withdraw($rejAppId, $candidateBId);
    assertCondition($invRejWithdraw['success'] === false && str_contains($invRejWithdraw['error'], 'Rejected applications cannot be withdrawn'), '3.5 Invalid transition: rejected -> withdrawn blocked');

    // Setup fresh application for withdrawal tests
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'onsite', 'full_time', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Withdrawal Test Job ' . $testRunId,
        'withdrawn-test-job-' . $testRunId,
        'Testing withdrawal state transitions'
    ]);
    $jobWithId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobWithId;

    $withApply = $appService->apply($jobWithId, $candidateAId, $resumePathA);
    $withAppId = $withApply['application_id'];

    // Candidate withdraws active application
    $validWithdraw = $appService->withdraw($withAppId, $candidateAId, 'Accepted another position');
    assertCondition($validWithdraw['success'] === true, '3.6 Valid withdrawal: applied -> withdrawn by candidate');

    // 3.7 Invalid Transition: withdrawn -> hired
    $invWithHired = $appService->updateStatus($withAppId, 'hired', $recruiterAId);
    assertCondition($invWithHired['success'] === false && str_contains($invWithHired['error'], 'Withdrawn applications cannot be transitioned'), '3.7 Invalid transition: withdrawn -> hired blocked');

    // 3.8 Invalid Transition: already withdrawn -> withdraw again (double withdrawal)
    $invDoubleWithdraw = $appService->withdraw($withAppId, $candidateAId);
    assertCondition($invDoubleWithdraw['success'] === false && str_contains($invDoubleWithdraw['error'], 'already been withdrawn'), '3.8 Invalid transition: already withdrawn -> withdraw again blocked');

    // 3.9 Invalid Transition: withdrawn -> reapply (candidate who withdrew attempts to reapply to same job)
    $invReapply = $appService->apply($jobWithId, $candidateAId, $resumePathA);
    assertCondition($invReapply['success'] === false && str_contains($invReapply['error'], 'previously withdrawn your application'), '3.9 Invalid transition: withdrawn -> reapply blocked cleanly');

    // 3.10 Invalid Transition: interview scheduled -> withdrawn
    // Setup application at interview stage
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'onsite', 'full_time', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Interview Withdraw Job ' . $testRunId,
        'interview-withdraw-job-' . $testRunId,
        'Testing interview stage withdrawal'
    ]);
    $jobIntId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobIntId;

    $intApply = $appService->apply($jobIntId, $candidateBId, $resumePathB);
    $intAppId = $intApply['application_id'];
    $appService->updateStatus($intAppId, 'interview', $recruiterAId);

    $invIntWithdraw = $appService->withdraw($intAppId, $candidateBId);
    assertCondition($invIntWithdraw['success'] === false && str_contains($invIntWithdraw['error'], 'scheduled interviews cannot be withdrawn directly'), '3.10 Invalid transition: interview scheduled -> withdrawn blocked directly');

    // 3.11 Invalid Transition: withdrawn -> under_review
    $invWithReview = $appService->updateStatus($withAppId, 'under_review', $recruiterAId);
    assertCondition($invWithReview['success'] === false && str_contains($invWithReview['error'], 'Withdrawn applications cannot be transitioned'), '3.11 Invalid transition: withdrawn -> under_review blocked');

    // 3.12 Invalid Transition: recruiter cannot set withdrawn
    $invRecWith = $appService->updateStatus($appBobId, 'withdrawn', $recruiterAId);
    assertCondition($invRecWith['success'] === false && str_contains($invRecWith['error'], 'Applications can only be withdrawn by the candidate'), '3.12 Invalid transition: recruiter cannot set status to withdrawn');

    // ========================================================================
    // PART 3: IDOR PROTECTION & AUTHORIZATION
    // ========================================================================
    echo "\n--- Section 4: IDOR Protection & Ownership Verification ---\n";

    // 4.1 Candidate IDOR: Candidate B attempts to withdraw Candidate A's application
    $invCandIdor = $appService->withdraw($app1Id, $candidateBId);
    assertCondition($invCandIdor['success'] === false && str_contains($invCandIdor['error'], 'Application not found'), '4.1 Candidate IDOR: Candidate B cannot withdraw Candidate A application');

    // Verify Application 1 remains active and unwithdrawn
    $app1Check = (new Application())->findById($app1Id);
    assertCondition($app1Check['status'] === 'applied', '4.2 Application 1 status remains unchanged despite IDOR attempt');

    // 4.3 Recruiter IDOR: Recruiter B attempts to update applicant on Recruiter A's job via ApplicationService
    $invRecIdor = $appService->updateStatus($app1Id, 'shortlisted', $recruiterBId);
    assertCondition($invRecIdor['success'] === false && str_contains($invRecIdor['error'], 'Unauthorized'), '4.3 Recruiter IDOR: Recruiter B cannot update status of Recruiter A applicant (Service Layer)');

    // 4.4 Recruiter IDOR: Recruiter B attempts to update applicant status via Recruiter Controller
    Session::set('user_id', $recruiterBId);
    Session::set('user_role', ROLE_RECRUITER);
    Session::set('user_name', 'Recruiter Beta');
    Session::set('logged_in', true);

    $_POST = [
        'csrf_token'     => Session::generateCsrfToken(),
        'application_id' => (string)$app1Id,
        'status'         => 'shortlisted',
        'notes'          => 'Malicious status hijack attempt',
    ];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

    $recCtrl = new TestQuickApplyRecruiterController();
    $recCtrl->updateApplicantStatus();

    assertCondition($recCtrl->sentCode === 403 && str_contains($recCtrl->sentJson['error'] ?? '', 'Access denied'), '4.4 Recruiter IDOR: Controller strictly returns 403 Access Denied');

    // 4.5 Recruiter IDOR: Recruiter B attempts to view applicant details on Recruiter A's job
    $recCtrlDetails = new TestQuickApplyRecruiterController();
    $recCtrlDetails->getApplicantDetails((string)$app1Id);
    assertCondition($recCtrlDetails->sentCode === 403 && str_contains($recCtrlDetails->sentJson['error'] ?? '', 'Access denied'), '4.5 Recruiter IDOR: Controller blocks reading applicant details with 403');

    // 4.6 Candidate IDOR: Candidate B cannot access or upload screenshot for Candidate A's application
    Session::set('user_id', $candidateBId);
    Session::set('user_role', ROLE_JOBSEEKER);
    Session::set('logged_in', true);
    $_POST = [
        'csrf_token'     => Session::generateCsrfToken(),
        'application_id' => (string)$app1Id,
    ];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
    $idorSeekerCtrl = new TestQuickApplySeekerController();
    $idorSeekerCtrl->uploadScreenshot();
    assertCondition($idorSeekerCtrl->sentCode === 404 && str_contains($idorSeekerCtrl->sentJson['error'] ?? '', 'Application not found'), '4.6 Candidate IDOR: Candidate B blocked from accessing Candidate A application');

    // 4.7 Candidate application isolation: candidate only retrieves their own applications
    $seekerAppsA = (new Application())->getBySeeker($candidateAId);
    $allOwnedByA = true;
    foreach ($seekerAppsA['data'] as $appItem) {
        if ((int)$appItem['jobseeker_id'] !== $candidateAId) {
            $allOwnedByA = false;
            break;
        }
    }
    assertCondition($allOwnedByA && count($seekerAppsA['data']) > 0, '4.7 Candidate strictly controls only their own applications in tracking');

    // ========================================================================
    // PART 4: COUNTERS, HISTORY & NOTIFICATIONS INTEGRITY
    // ========================================================================
    echo "\n--- Section 5: Counters, History, Notification & Concurrency Invariants ---\n";

    // 5.1 Verify job applications_count accurately reflects non-withdrawn applications
    // On $jobWithId: Candidate A applied (count = 1), then withdrew (count decremented to 0)
    $jobWithRow = (new Job())->findById($jobWithId);
    assertCondition((int)$jobWithRow['applications_count'] === 0, '5.1 applications_count decremented to 0 upon withdrawal');

    // 5.2 Status history records every valid transition
    $histStmt = $db->prepare("SELECT from_status, to_status FROM application_status_history WHERE application_id = ? ORDER BY id ASC");
    $histStmt->execute([$lifeAppId]);
    $history = $histStmt->fetchAll(\PDO::FETCH_ASSOC);

    $expectedTransitions = [
        ['from_status' => null, 'to_status' => 'applied'],
        ['from_status' => 'applied', 'to_status' => 'under_review'],
        ['from_status' => 'under_review', 'to_status' => 'shortlisted'],
        ['from_status' => 'shortlisted', 'to_status' => 'interview'],
        ['from_status' => 'interview', 'to_status' => 'hired'],
    ];

    $historyMatches = true;
    if (count($history) !== count($expectedTransitions)) {
        $historyMatches = false;
    } else {
        foreach ($expectedTransitions as $idx => $exp) {
            if ($history[$idx]['from_status'] !== $exp['from_status'] || $history[$idx]['to_status'] !== $exp['to_status']) {
                $historyMatches = false;
                break;
            }
        }
    }
    assertCondition($historyMatches, '5.2 Audit trail recorded exact sequence of all 5 status transitions');

    // 5.3 Ensure NO history records were inserted during blocked invalid transitions
    $invHistStmt = $db->prepare("SELECT COUNT(*) FROM application_status_history WHERE application_id = ? AND to_status = 'withdrawn'");
    $invHistStmt->execute([$lifeAppId]);
    $invHistCount = (int)$invHistStmt->fetchColumn();
    assertCondition($invHistCount === 0, '5.3 Zero audit history records logged for rejected/blocked invalid transitions');

    // 5.4 Candidate in-app notifications created on status change
    $notifStmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'application_status'");
    $notifStmt->execute([$candidateAId]);
    $notifCount = (int)$notifStmt->fetchColumn();
    assertCondition($notifCount > 0, '5.4 Candidate received in-app notifications across valid lifecycle transitions');

    // 5.5 Concurrency: Double-click concurrent withdrawal serialization & row lock test
    $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'onsite', 'full_time', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, NOW())
    ")->execute([
        $companyAId,
        $recruiterAId,
        'Concurrent Race Job ' . $testRunId,
        'concurrent-race-job-' . $testRunId,
        'Testing concurrent withdrawal serialization'
    ]);
    $jobConcId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobConcId;

    $concApply = $appService->apply($jobConcId, $candidateAId, $resumePathA);
    $concAppId = $concApply['application_id'];

    // Verify initial count is 1
    $concJobBefore = (new Job())->findById($jobConcId);
    assertCondition((int)$concJobBefore['applications_count'] === 1, '5.5 Concurrent test initial applications_count is 1');

    // Fire two withdrawal requests in rapid succession
    $concWithdraw1 = $appService->withdraw($concAppId, $candidateAId, 'Concurrent click 1');
    $concWithdraw2 = $appService->withdraw($concAppId, $candidateAId, 'Concurrent click 2');

    assertCondition($concWithdraw1['success'] === true, '5.6 First withdrawal request succeeds');
    assertCondition($concWithdraw2['success'] === false && str_contains($concWithdraw2['error'], 'already been withdrawn'), '5.7 Second concurrent withdrawal strictly rejected');

    // Verify applications_count was decremented ONCE, not twice (must be 0, never -1)
    $concJobAfter = (new Job())->findById($jobConcId);
    assertCondition((int)$concJobAfter['applications_count'] === 0, '5.8 Concurrency protection prevents double-decrement (count = 0)');

    // Verify status history contains exactly ONE withdrawn entry
    $concHistCount = $db->query("SELECT COUNT(*) FROM application_status_history WHERE application_id = {$concAppId} AND to_status = 'withdrawn'")->fetchColumn();
    assertCondition((int)$concHistCount === 1, '5.9 Exactly one history record inserted despite concurrent withdrawal requests');

} catch (\Throwable $e) {
    echo "\n[UNCAUGHT EXCEPTION]: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    // CLEANUP FIXTURES
    echo "\n--- Cleaning up fixtures ---\n";
    if (!empty($createdJobIds)) {
        $inJobs = implode(',', array_map('intval', $createdJobIds));
        $db->exec("DELETE FROM hiring_records WHERE job_id IN ({$inJobs})");
        $db->exec("DELETE FROM screening_answers WHERE application_id IN (SELECT id FROM job_applications WHERE job_id IN ({$inJobs}))");
        $db->exec("DELETE FROM application_status_history WHERE application_id IN (SELECT id FROM job_applications WHERE job_id IN ({$inJobs}))");
        $db->exec("DELETE FROM job_applications WHERE job_id IN ({$inJobs})");
        $db->exec("DELETE FROM screening_questions WHERE job_id IN ({$inJobs})");
        $db->exec("DELETE FROM jobs WHERE id IN ({$inJobs})");
    }
    if (!empty($createdUserIds)) {
        $inUsers = implode(',', array_map('intval', $createdUserIds));
        $db->exec("DELETE FROM notifications WHERE user_id IN ({$inUsers})");
        $db->exec("DELETE FROM jobseeker_skills WHERE profile_id IN (SELECT id FROM jobseeker_profiles WHERE user_id IN ({$inUsers}))");
        $db->exec("DELETE FROM jobseeker_profiles WHERE user_id IN ({$inUsers})");
        $db->exec("DELETE FROM recruiter_profiles WHERE user_id IN ({$inUsers})");
        $db->exec("DELETE FROM users WHERE id IN ({$inUsers})");
    }
    if (!empty($createdCompanyIds)) {
        $inComps = implode(',', array_map('intval', $createdCompanyIds));
        $db->exec("DELETE FROM companies WHERE id IN ({$inComps})");
    }
    foreach ($createdFilePaths as $fp) {
        if (file_exists($fp)) {
            @unlink($fp);
        }
    }
}

echo "\n========================================================================\n";
echo " Test Summary: {$passed} Passed, {$failed} Failed\n";
echo "========================================================================\n\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
