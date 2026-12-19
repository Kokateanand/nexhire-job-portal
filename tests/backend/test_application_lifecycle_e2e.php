<?php
/**
 * NexHire - Complete Job Application Lifecycle & Integrity E2E Test Suite
 * 
 * Tests the complete application pipeline:
 * Candidate -> Active Job -> Apply -> Resume Selection/Upload -> Screening Questions ->
 * Confirmation -> Application Record -> Recruiter Notification -> Candidate Notification ->
 * Application Tracking.
 * 
 * Verifies all 22 required scenarios:
 * - Active, expired, paused, closed, rejected, deleted, and inactive company jobs
 * - Duplicate application prevention & concurrent double-click race condition handling
 * - Resume validations: missing, invalid type, oversized, corrupted, malicious, traversal, and another candidate's resume
 * - Screening questions: missing required, invalid question IDs, option checks
 * - Atomic DB transaction rollback on failure
 * - Application count consistency
 * - Recruiter ownership & unauthorized recruiter access denial
 * - CSRF & session authentication gates
 */

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Lang.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/RateLimiter.php';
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
require_once __DIR__ . '/../../app/Services/FileManager.php';
require_once __DIR__ . '/../../app/Controllers/JobSeeker/SeekerApplicationTrait.php';
require_once __DIR__ . '/../../app/Controllers/Recruiter/RecruiterApplicantTrait.php';

// Mock concrete controller for trait testing
class MockSeekerController extends Controller {
    use SeekerApplicationTrait;
    public array $sentJson = [];
    public int $sentCode = 200;
    public string $redirectUrl = '';
    public array $flashes = [];
    public ?array $mockFiles = [];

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
    public function view(string $view, array $data = [], string $layout = 'main'): void {
        // Suppress HTML template output in test runner
    }
    public function render403(string $message = 'Access Denied', array $context = []): void {
        $this->sentCode = 403;
        $this->sentJson = ['error' => $message];
    }
    protected function render419(string $message = 'CSRF Expired'): void {
        $this->sentCode = 419;
        $this->sentJson = ['error' => $message];
    }
}

class MockRecruiterApplicantController extends Controller {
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
    public function view(string $view, array $data = [], string $layout = 'main'): void {
        // Suppress HTML template output in test runner
    }
    public function render403(string $message = 'Access Denied', array $context = []): void {
        $this->sentCode = 403;
        $this->sentJson = ['error' => $message];
    }
    protected function render419(string $message = 'CSRF Expired'): void {
        $this->sentCode = 419;
        $this->sentJson = ['error' => $message];
    }
}

$db = getDB();
$testRunId = 'app_test_' . time() . '_' . mt_rand(1000, 9999);
$createdUserIds = [];
$createdJobIds = [];
$createdCompanyIds = [];
$createdFilePaths = [];

$passed = 0;
$failed = 0;

function assertTest(bool $condition, string $testName, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$testName}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$testName}" . ($detail ? " - {$detail}" : "") . "\n";
    }
}

echo "\n========================================================================\n";
echo " NexHire Job Application Lifecycle & Integrity E2E Test Suite\n";
echo "========================================================================\n\n";

try {
    // ------------------------------------------------------------------------
    // SETUP FIXTURES
    // ------------------------------------------------------------------------
    // 1. Recruiter A
    $userModel = new User();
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

    // 2. Company A (Active)
    $db->prepare("INSERT INTO companies (name, slug, is_active, is_verified, status, created_at) VALUES (?, ?, 1, 1, 'active', NOW())")
       ->execute(['Alpha Corp ' . $testRunId, 'alpha-corp-' . $testRunId]);
    $companyAId = (int)$db->lastInsertId();
    $createdCompanyIds[] = $companyAId;

    // Link recruiter to company
    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, created_at) VALUES (?, ?, NOW())")
       ->execute([$recruiterAId, $companyAId]);

    // 3. Recruiter B (Unauthorized third-party recruiter)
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

    // 4. Candidate A (Eligible Job Seeker)
    $candidateAId = $userModel->create([
        'full_name'     => 'Candidate Alice ' . $testRunId,
        'email'         => "candidate_a_{$testRunId}@example.com",
        'mobile'        => '98' . mt_rand(10000000, 99999999),
        'password_hash' => password_hash('Seeker@123456', PASSWORD_BCRYPT),
        'role'          => ROLE_JOBSEEKER,
        'status'        => 'active',
        'is_verified'   => 1,
    ]);
    $createdUserIds[] = $candidateAId;

    // Create Candidate A resume file on disk
    $resumeDir = ROOT_PATH . '/writable/uploads/resumes';
    if (!is_dir($resumeDir)) {
        mkdir($resumeDir, 0755, true);
    }
    $resumePathA = 'writable/uploads/resumes/resume_cand_a_' . $testRunId . '.pdf';
    file_put_contents(ROOT_PATH . '/' . $resumePathA, "%PDF-1.4 mock resume content for Candidate A");
    $createdFilePaths[] = ROOT_PATH . '/' . $resumePathA;

    $profileModel = new Profile();
    $profileModel->createOrUpdate($candidateAId, [
        'profile_headline' => 'Senior Backend Developer',
        'resume_path'      => $resumePathA,
    ]);

    // 5. Candidate B (Another Candidate with distinct resume)
    $candidateBId = $userModel->create([
        'full_name'     => 'Candidate Bob ' . $testRunId,
        'email'         => "candidate_b_{$testRunId}@example.com",
        'mobile'        => '98' . mt_rand(10000000, 99999999),
        'password_hash' => password_hash('Seeker@123456', PASSWORD_BCRYPT),
        'role'          => ROLE_JOBSEEKER,
        'status'        => 'active',
        'is_verified'   => 1,
    ]);
    $createdUserIds[] = $candidateBId;

    $resumePathB = 'writable/uploads/resumes/resume_cand_b_' . $testRunId . '.pdf';
    file_put_contents(ROOT_PATH . '/' . $resumePathB, "%PDF-1.4 mock resume content for Candidate B");
    $createdFilePaths[] = ROOT_PATH . '/' . $resumePathB;

    $profileModel->createOrUpdate($candidateBId, [
        'profile_headline' => 'Fullstack Engineer',
        'resume_path'      => $resumePathB,
    ]);

    // 6. Active Job with Screening Questions
    $jobStmt = $db->prepare("
        INSERT INTO jobs (company_id, recruiter_id, title, slug, description, work_type, job_type, status, deadline, applications_count, created_at)
        VALUES (?, ?, ?, ?, ?, 'onsite', 'full_time', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, NOW())
    ");
    $jobStmt->execute([
        $companyAId,
        $recruiterAId,
        'Senior Software Architect ' . $testRunId,
        'senior-software-architect-' . $testRunId,
        'Design scalable distributed backend systems.'
    ]);
    $activeJobId = (int)$db->lastInsertId();
    $createdJobIds[] = $activeJobId;

    // Screening Questions for Active Job:
    // Q1: Required text
    $db->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, is_required, sort_order) VALUES (?, ?, 'text', 1, 1)")
       ->execute([$activeJobId, 'How many years of PHP & MySQL experience do you have?']);
    $q1Id = (int)$db->lastInsertId();

    // Q2: Required yesno
    $db->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, is_required, sort_order) VALUES (?, ?, 'yesno', 1, 2)")
       ->execute([$activeJobId, 'Are you comfortable working onsite in Mumbai?']);
    $q2Id = (int)$db->lastInsertId();

    // Q3: Optional choice
    $db->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, options, is_required, sort_order) VALUES (?, ?, 'choice', ?, 0, 3)")
       ->execute([$activeJobId, 'What is your primary cloud platform?', json_encode(['AWS', 'GCP', 'Azure', 'Other'])]);
    $q3Id = (int)$db->lastInsertId();

    echo "--- Section 1: Complete Happy Path Application Flow ---\n";
    $appService = new ApplicationService();

    // Candidate A applies with valid profile resume and screening answers
    $answers = [
        $q1Id => '7 years of enterprise PHP',
        $q2Id => 'Yes',
        $q3Id => 'AWS'
    ];
    $applyRes = $appService->apply($activeJobId, $candidateAId, $resumePathA, 'I am excited to apply for this role.', $answers);

    assertTest($applyRes['success'] === true, "1.1 Application submission succeeds for eligible candidate & active job");
    assertTest(!empty($applyRes['application_id']), "1.2 Returned positive application ID");
    $appAId = $applyRes['application_id'] ?? 0;

    // Verify application record in DB
    $appRecord = (new Application())->findById($appAId);
    assertTest($appRecord !== null && $appRecord['status'] === 'applied', "1.3 Application record exists with status 'applied'");
    assertTest((int)$appRecord['job_id'] === $activeJobId && (int)$appRecord['jobseeker_id'] === $candidateAId, "1.4 Application links exact job_id and jobseeker_id");
    assertTest($appRecord['resume_path'] === $resumePathA, "1.5 Application preserves submitted resume path");

    // Verify screening answers stored
    $ansStmt = $db->prepare("SELECT * FROM screening_answers WHERE application_id = ? ORDER BY question_id ASC");
    $ansStmt->execute([$appAId]);
    $savedAnswers = $ansStmt->fetchAll(PDO::FETCH_ASSOC);
    assertTest(count($savedAnswers) === 3, "1.6 All 3 screening answers stored in database");

    // Verify application status history
    $histStmt = $db->prepare("SELECT * FROM application_status_history WHERE application_id = ?");
    $histStmt->execute([$appAId]);
    $hist = $histStmt->fetch(PDO::FETCH_ASSOC);
    assertTest($hist !== false && $hist['to_status'] === 'applied' && (int)$hist['changed_by'] === $candidateAId, "1.7 Status history logged 'applied' transition by candidate");

    // Verify jobs.applications_count incremented
    $jobCheck = (new Job())->findById($activeJobId);
    assertTest((int)$jobCheck['applications_count'] === 1, "1.8 Job applications_count incremented exactly to 1");

    // Verify recruiter notification received
    $notifStmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? AND type = 'new_application' ORDER BY id DESC LIMIT 1");
    $notifStmt->execute([$recruiterAId]);
    $recNotif = $notifStmt->fetch(PDO::FETCH_ASSOC);
    assertTest($recNotif !== false && str_contains($recNotif['message'], 'Candidate Alice'), "1.9 Recruiter received in-app notification for new application");

    // Verify candidate confirmation notification received
    $candNotifStmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? AND type = 'application_submitted' ORDER BY id DESC LIMIT 1");
    $candNotifStmt->execute([$candidateAId]);
    $candNotif = $candNotifStmt->fetch(PDO::FETCH_ASSOC);
    assertTest($candNotif !== false && str_contains($candNotif['title'], 'Application Submitted'), "1.10 Candidate received application confirmation notification");

    // Verify candidate application tracking (/seeker/applications)
    $seekerApps = (new Application())->getBySeeker($candidateAId, 1);
    assertTest(!empty($seekerApps['data']), "1.11 Candidate dashboard displays submitted application in tracking list");
    assertTest((int)$seekerApps['data'][0]['id'] === $appAId, "1.12 Tracked application matches submitted application ID");


    echo "\n--- Section 2: Direct Resume Upload Validation ---\n";
    // Candidate B applies using direct file upload
    $tempUploadPath = tempnam(sys_get_temp_dir(), 'test_resume_');
    file_put_contents($tempUploadPath, "%PDF-1.5 direct upload test content");
    $createdFilePaths[] = $tempUploadPath;

    $mockFile = [
        'name'     => 'bobs_custom_cv.pdf',
        'type'     => 'application/pdf',
        'tmp_name' => $tempUploadPath,
        'error'    => UPLOAD_ERR_OK,
        'size'     => filesize($tempUploadPath),
    ];

    // Create a 2nd active job for Candidate B upload test
    $job2Stmt = $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, status, created_at) VALUES (?, ?, ?, ?, ?, 'active', NOW())");
    $job2Stmt->execute([$companyAId, $recruiterAId, 'Cloud Architect ' . $testRunId, 'cloud-architect-' . $testRunId, 'Cloud systems']);
    $job2Id = (int)$db->lastInsertId();
    $createdJobIds[] = $job2Id;

    // Attach screening question to job 2
    $db->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, is_required) VALUES (?, 'Certifications?', 'text', 0)")
       ->execute([$job2Id]);
    $job2QId = (int)$db->lastInsertId();

    $controller = new MockSeekerController();
    $controller->mockFiles['resume'] = $mockFile;
    $controller->flashes = [];
    $validToken = Session::csrfToken();
    $_POST[CSRF_TOKEN_NAME] = $validToken;
    $_POST['csrf_token'] = $validToken;
    $_SESSION['user_id'] = $candidateBId;
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    $_SESSION['user_name'] = 'Candidate Bob';
    $_SESSION['auth_fingerprint'] = hash('sha256', ($_SERVER['HTTP_USER_AGENT'] ?? 'test-agent') . '203.0.113.199');
    $_SESSION['last_activity'] = time();
    $_POST['answers'] = [$job2QId => 'AWS Solutions Architect'];
    $ts = (string)(time() - 5);
    $_POST['_form_key'] = 'job_apply';
    $_POST['_form_ts'] = $ts;
    $_POST['_form_sig'] = CaptchaService::signFormTimestamp('job_apply', $ts);
    $_POST['website_hp'] = '';
    if (CaptchaService::isActive()) {
        CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
        $_POST['g-recaptcha-response'] = 'test_apply_tok_' . uniqid();
        $_POST['cf-turnstile-response'] = $_POST['g-recaptcha-response'];
    }

    $controller->applyJob((string)$job2Id);
    CaptchaService::setMockResponse(null);
    $appRecordB = $db->query("SELECT * FROM job_applications WHERE job_id = {$job2Id} AND jobseeker_id = {$candidateBId}")->fetch(PDO::FETCH_ASSOC);
    assertTest($appRecordB !== false, "2.1 Direct modal resume upload successfully created application");
    assertTest(!empty($appRecordB['resume_path']) && str_ends_with($appRecordB['resume_path'], '.pdf'), "2.2 Uploaded resume safely saved as unique PDF");


    echo "\n--- Section 3: Job State Restrictions ---\n";
    // 3.1 Expired status job
    $expJobStmt = $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, status, created_at) VALUES (?, ?, ?, ?, ?, 'expired', NOW())");
    $expJobStmt->execute([$companyAId, $recruiterAId, 'Expired Role ' . $testRunId, 'expired-role-' . $testRunId, 'Expired description']);
    $expJobId = (int)$db->lastInsertId();
    $createdJobIds[] = $expJobId;

    $res = $appService->apply($expJobId, $candidateBId, $resumePathB);
    assertTest($res['success'] === false && str_contains($res['error'], 'no longer active'), "3.1 Application to 'expired' status job rejected");

    // 3.2 Past-deadline job (status is active, but deadline was yesterday)
    $pastDeadlineStmt = $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, status, deadline, created_at) VALUES (?, ?, ?, ?, ?, 'active', DATE_SUB(CURDATE(), INTERVAL 2 DAY), NOW())");
    $pastDeadlineStmt->execute([$companyAId, $recruiterAId, 'Past Deadline Role ' . $testRunId, 'past-deadline-' . $testRunId, 'Past deadline']);
    $pastJobId = (int)$db->lastInsertId();
    $createdJobIds[] = $pastJobId;

    $res = $appService->apply($pastJobId, $candidateBId, $resumePathB);
    assertTest($res['success'] === false && str_contains($res['error'], 'deadline for this job has passed'), "3.2 Application to past-deadline job rejected");

    // 3.3 Paused job
    $pausedJobStmt = $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, status, created_at) VALUES (?, ?, ?, ?, ?, 'paused', NOW())");
    $pausedJobStmt->execute([$companyAId, $recruiterAId, 'Paused Role ' . $testRunId, 'paused-role-' . $testRunId, 'Paused description']);
    $pausedJobId = (int)$db->lastInsertId();
    $createdJobIds[] = $pausedJobId;

    $res = $appService->apply($pausedJobId, $candidateBId, $resumePathB);
    assertTest($res['success'] === false && str_contains($res['error'], 'no longer active'), "3.3 Application to 'paused' job rejected");

    // 3.4 Closed job
    $closedJobStmt = $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, status, created_at) VALUES (?, ?, ?, ?, ?, 'closed', NOW())");
    $closedJobStmt->execute([$companyAId, $recruiterAId, 'Closed Role ' . $testRunId, 'closed-role-' . $testRunId, 'Closed description']);
    $closedJobId = (int)$db->lastInsertId();
    $createdJobIds[] = $closedJobId;

    $res = $appService->apply($closedJobId, $candidateBId, $resumePathB);
    assertTest($res['success'] === false && str_contains($res['error'], 'no longer active'), "3.4 Application to 'closed' job rejected");

    // 3.5 Rejected / Draft job
    $draftJobStmt = $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, status, created_at) VALUES (?, ?, ?, ?, ?, 'draft', NOW())");
    $draftJobStmt->execute([$companyAId, $recruiterAId, 'Draft Role ' . $testRunId, 'draft-role-' . $testRunId, 'Draft description']);
    $draftJobId = (int)$db->lastInsertId();
    $createdJobIds[] = $draftJobId;

    $res = $appService->apply($draftJobId, $candidateBId, $resumePathB);
    assertTest($res['success'] === false && str_contains($res['error'], 'no longer active'), "3.5 Application to unapproved 'draft' job rejected");

    // 3.6 Non-existent / Deleted job
    $res = $appService->apply(99999999, $candidateBId, $resumePathB);
    assertTest($res['success'] === false && str_contains($res['error'], 'Job posting not found'), "3.6 Application to non-existent/deleted job rejected");

    // 3.7 Inactive company job
    $inactCompStmt = $db->prepare("INSERT INTO companies (name, slug, is_active, status, created_at) VALUES (?, ?, 0, 'inactive', NOW())");
    $inactCompStmt->execute(['Banned Corp ' . $testRunId, 'banned-corp-' . $testRunId]);
    $inactCompId = (int)$db->lastInsertId();
    $createdCompanyIds[] = $inactCompId;

    $inactJobStmt = $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, status, created_at) VALUES (?, ?, ?, ?, ?, 'active', NOW())");
    $inactJobStmt->execute([$inactCompId, $recruiterAId, 'Inactive Company Job ' . $testRunId, 'inact-comp-job-' . $testRunId, 'Desc']);
    $inactJobId = (int)$db->lastInsertId();
    $createdJobIds[] = $inactJobId;

    $res = $appService->apply($inactJobId, $candidateBId, $resumePathB);
    assertTest($res['success'] === false && (str_contains($res['error'], 'company profile is inactive') || str_contains($res['error'], 'company profile was removed or deactivated')), "3.7 Application to job with inactive company rejected");


    echo "\n--- Section 4: Duplicate Application & Concurrency (Double-Click) ---\n";
    // 4.1 Duplicate application by Candidate A on Active Job (already applied in Section 1)
    $resDup = $appService->apply($activeJobId, $candidateAId, $resumePathA, 'Applying again', $answers);
    assertTest($resDup['success'] === false && str_contains($resDup['error'], 'already applied'), "4.1 Duplicate application rejected with clear message");

    // Count should still be 1
    $job1Count = (int)$db->query("SELECT applications_count FROM jobs WHERE id = {$activeJobId}")->fetchColumn();
    $actualRowCount = (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE job_id = {$activeJobId}")->fetchColumn();
    assertTest($job1Count === 1 && $actualRowCount === 1, "4.2 Duplicate application does not increment applications_count");

    // 4.2 Concurrent Double-Click Race Condition Simulation
    // Simulate race where both requests bypass hasApplied check simultaneously:
    // Request 1 succeeds, Request 2 hits DB UNIQUE KEY uk_job_seeker (job_id, jobseeker_id)
    $db->beginTransaction();
    $raceCatched = false;
    try {
        $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, resume_path, status, applied_at) VALUES (?, ?, ?, 'applied', NOW())")
           ->execute([$activeJobId, $candidateAId, $resumePathA]);
        $db->commit();
    } catch (\PDOException $e) {
        $db->rollBack();
        if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'Duplicate entry')) {
            $raceCatched = true;
        }
    }
    assertTest($raceCatched === true, "4.3 Database UNIQUE constraint uk_job_seeker catches concurrent double-click race");


    echo "\n--- Section 5: Resume Edge Cases & Security ---\n";
    // 5.1 No resume provided
    $res = $appService->apply($job2Id, $candidateAId, '');
    assertTest($res['success'] === false && str_contains($res['error'], 'upload or select a resume'), "5.1 Application without resume rejected");

    // 5.2 Invalid resume format / extension
    $res = $appService->apply($job2Id, $candidateAId, 'uploads/resumes/malicious.exe');
    assertTest($res['success'] === false && str_contains($res['error'], 'Invalid resume file format'), "5.2 Executable .exe resume rejected");

    $res = $appService->apply($job2Id, $candidateAId, 'uploads/resumes/notes.txt');
    assertTest($res['success'] === false && str_contains($res['error'], 'Invalid resume file format'), "5.3 Text .txt resume rejected");

    // 5.3 Oversized resume upload (> 5MB)
    $oversizedFile = [
        'name'     => 'huge_cv.pdf',
        'type'     => 'application/pdf',
        'tmp_name' => $tempUploadPath,
        'error'    => UPLOAD_ERR_OK,
        'size'     => (6 * 1024 * 1024), // 6MB
    ];
    $uploadRes = uploadFile($oversizedFile, 'resumes', ALLOWED_RESUME_TYPES, MAX_RESUME_SIZE);
    assertTest($uploadRes['success'] === false && str_contains($uploadRes['error'], 'size exceeds limit'), "5.4 Uploading resume > 5MB rejected by FileManager");

    // 5.4 Corrupted / Spoofed MIME resume
    $spoofedFile = tempnam(sys_get_temp_dir(), 'fake_pdf_');
    file_put_contents($spoofedFile, "<?php echo 'malicious code'; ?>");
    $createdFilePaths[] = $spoofedFile;
    $fakePdf = [
        'name'     => 'exploit.pdf',
        'type'     => 'application/pdf',
        'tmp_name' => $spoofedFile,
        'error'    => UPLOAD_ERR_OK,
        'size'     => filesize($spoofedFile),
    ];
    $uploadRes = uploadFile($fakePdf, 'resumes', ALLOWED_RESUME_TYPES, MAX_RESUME_SIZE);
    assertTest($uploadRes['success'] === false && str_contains($uploadRes['error'], 'type not allowed'), "5.5 Corrupted / PHP script spoofed as PDF rejected by real MIME check");

    // 5.5 Path traversal attempt
    $res = $appService->apply($job2Id, $candidateAId, '../../../../etc/passwd.pdf');
    assertTest($res['success'] === false && str_contains($res['error'], 'Invalid resume file path'), "5.6 Path traversal resume path rejected");

    // 5.6 Attempting to use another candidate's resume path
    // Candidate A tries to submit Candidate B's resume path ($resumePathB)
    $res = $appService->apply($job2Id, $candidateAId, $resumePathB);
    assertTest($res['success'] === false && str_contains($res['error'], 'belonging to another candidate'), "5.7 Submitting another candidate's resume path strictly blocked");


    echo "\n--- Section 6: Screening Questions Integrity & Transaction Rollback ---\n";
    // 6.1 Missing required screening answers
    // Q1 is required, but omitted
    $res = $appService->apply($activeJobId, $candidateBId, $resumePathB, 'Cover letter', [$q2Id => 'Yes']);
    assertTest($res['success'] === false && str_contains($res['error'], 'answer all required screening questions'), "6.1 Application with missing required screening answer rejected");

    // 6.2 Invalid / Foreign screening question ID
    $res = $appService->apply($activeJobId, $candidateBId, $resumePathB, 'Cover letter', [
        $q1Id => '5 years',
        $q2Id => 'Yes',
        999999 => 'Bogus question ID'
    ]);
    assertTest($res['success'] === false && str_contains($res['error'], 'Invalid screening question'), "6.2 Application with invalid screening question ID rejected");

    // 6.3 Transaction Rollback Verification on Child Failure
    // Verify that if any exception or failure happens after application insert, the ENTIRE transaction rolls back:
    // No job_applications record, no screening_answers, no history, and job applications_count unchanged.
    $countBefore = (int)$db->query("SELECT applications_count FROM jobs WHERE id = {$activeJobId}")->fetchColumn();
    $rowsBefore = (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE job_id = {$activeJobId}")->fetchColumn();

    $rollbackTested = false;
    $db->beginTransaction();
    try {
        // Step 1: Insert application
        $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, resume_path, status, applied_at) VALUES (?, ?, ?, 'applied', NOW())")
           ->execute([$activeJobId, $candidateBId, $resumePathB]);
        $testAppId = (int)$db->lastInsertId();

        // Step 2: Simulate invalid child insert that violates FK constraint (question_id 9999999 does not exist in screening_questions)
        $db->prepare("INSERT INTO screening_answers (application_id, question_id, answer_text, created_at) VALUES (?, 9999999, 'fail', NOW())")
           ->execute([$testAppId]);

        $db->commit();
    } catch (\PDOException $e) {
        $db->rollBack();
        $rollbackTested = true;
    }

    $countAfter = (int)$db->query("SELECT applications_count FROM jobs WHERE id = {$activeJobId}")->fetchColumn();
    $rowsAfter = (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE job_id = {$activeJobId}")->fetchColumn();

    assertTest($rollbackTested === true, "6.3 Simulated child failure correctly triggered transaction rollback");
    assertTest($countAfter === $countBefore, "6.4 Job applications_count remains strictly unchanged after rollback ({$countBefore} -> {$countAfter})");
    assertTest($rowsAfter === $rowsBefore, "6.5 Zero orphaned job_applications records created ({$rowsBefore} -> {$rowsAfter})");


    echo "\n--- Section 7: Authorization, Recruiter Ownership, CSRF & Security Invariants ---\n";
    // 7.1 Recruiter applying to their own job
    $res = $appService->apply($activeJobId, $recruiterAId, $resumePathA);
    assertTest($res['success'] === false && str_contains($res['error'], 'Recruiters cannot apply to their own job postings'), "7.1 Recruiter prevented from applying to their own job posting");

    // 7.2 Recruiter viewing applicants: Authorized Recruiter A
    $_SESSION['user_id'] = $recruiterAId;
    $_SESSION['user_role'] = ROLE_RECRUITER;
    $recController = new MockRecruiterApplicantController();
    $recController->viewApplicants((string)$activeJobId);
    assertTest(empty($recController->redirectUrl) || !str_contains($recController->redirectUrl, '/recruiter/jobs'), "7.2 Job owner (Recruiter A) allowed to view applicants for own job");

    // 7.3 Recruiter viewing applicants: Unauthorized Recruiter B (IDOR attempt)
    $_SESSION['user_id'] = $recruiterBId;
    $_SESSION['user_role'] = ROLE_RECRUITER;
    $recControllerB = new MockRecruiterApplicantController();
    $recControllerB->viewApplicants((string)$activeJobId);
    assertTest(!empty($recControllerB->redirectUrl) && str_contains($recControllerB->redirectUrl, '/recruiter/jobs'), "7.3 Unauthorized recruiter redirected when attempting to view another recruiter's job applicants");

    // 7.4 Unauthorized recruiter updating applicant status
    $validToken = Session::csrfToken();
    $_POST[CSRF_TOKEN_NAME] = $validToken;
    $_POST['csrf_token'] = $validToken;
    $_POST['application_id'] = $appAId;
    $_POST['status'] = 'shortlisted';
    $recControllerB->flashes = [];
    $recControllerB->sentCode = 200;
    $recControllerB->updateApplicantStatus();
    $hasDenied = ($recControllerB->sentCode === 403) || !empty(array_filter($recControllerB->flashes, fn($f) => str_contains($f['message'], 'Access denied')));
    assertTest($hasDenied, "7.4 Unauthorized recruiter denied when attempting to update applicant status (Access denied)");

    // 7.5 Authorized recruiter updating applicant status
    $_SESSION['user_id'] = $recruiterAId;
    $recControllerA = new MockRecruiterApplicantController();
    $recControllerA->updateApplicantStatus();
    $updatedApp = (new Application())->findById($appAId);
    assertTest($updatedApp['status'] === 'shortlisted', "7.5 Authorized recruiter successfully transitioned applicant status to 'shortlisted'");

    // 7.6 CSRF Protection on applyJob
    $_SESSION['user_id'] = $candidateAId;
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    Session::csrfToken();
    $_POST[CSRF_TOKEN_NAME] = 'tampered_invalid_csrf';
    $_POST['csrf_token'] = 'tampered_invalid_csrf';
    $seekerCtrl = new MockSeekerController();
    $seekerCtrl->applyJob((string)$job2Id);
    $appCountCandAJob2 = (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE job_id = {$job2Id} AND jobseeker_id = {$candidateAId}")->fetchColumn();
    assertTest($appCountCandAJob2 === 0 && $seekerCtrl->sentCode === 419, "7.6 Application submission blocked with HTTP 419 when CSRF token is invalid");

    // 7.7 Session Expiration Gate
    // If user_role is empty or session expired, requireRole blocks access
    $_SESSION = [];
    $seekerCtrlExpired = new MockSeekerController();
    $seekerCtrlExpired->applyJob((string)$job2Id);
    assertTest(!empty($seekerCtrlExpired->redirectUrl) && str_contains($seekerCtrlExpired->redirectUrl, '/login'), "7.7 Expired / unauthenticated session redirected to login");

    // 7.8 Global count consistency
    $totalJobApps = (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE job_id = {$activeJobId}")->fetchColumn();
    $totalJobCol = (int)$db->query("SELECT applications_count FROM jobs WHERE id = {$activeJobId}")->fetchColumn();
    assertTest($totalJobApps === $totalJobCol, "7.8 Final job applications_count ({$totalJobCol}) matches exact row count in job_applications ({$totalJobApps})");

} catch (\Throwable $e) {
    $failed++;
    echo "\n[FATAL EXCEPTION]: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
} finally {
    // ------------------------------------------------------------------------
    // CLEANUP TEST FIXTURES
    // ------------------------------------------------------------------------
    if (!empty($createdJobIds)) {
        $inJobs = implode(',', array_map('intval', $createdJobIds));
        $db->exec("DELETE FROM screening_answers WHERE application_id IN (SELECT id FROM job_applications WHERE job_id IN ($inJobs))");
        $db->exec("DELETE FROM application_status_history WHERE application_id IN (SELECT id FROM job_applications WHERE job_id IN ($inJobs))");
        $db->exec("DELETE FROM job_applications WHERE job_id IN ($inJobs)");
        $db->exec("DELETE FROM screening_questions WHERE job_id IN ($inJobs)");
        $db->exec("DELETE FROM jobs WHERE id IN ($inJobs)");
    }
    if (!empty($createdCompanyIds)) {
        $inComps = implode(',', array_map('intval', $createdCompanyIds));
        $db->exec("DELETE FROM companies WHERE id IN ($inComps)");
    }
    if (!empty($createdUserIds)) {
        $inUsers = implode(',', array_map('intval', $createdUserIds));
        $db->exec("DELETE FROM notifications WHERE user_id IN ($inUsers)");
        $db->exec("DELETE FROM jobseeker_profiles WHERE user_id IN ($inUsers)");
        $db->exec("DELETE FROM users WHERE id IN ($inUsers)");
    }
    foreach ($createdFilePaths as $fp) {
        if (file_exists($fp)) {
            @unlink($fp);
        }
    }
}

echo "\n========================================================================\n";
echo " Test Summary: {$passed} Passed, {$failed} Failed\n";
echo "========================================================================\n";

exit($failed > 0 ? 1 : 0);
