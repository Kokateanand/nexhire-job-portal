<?php
/**
 * NexHire - Registration vs Verification Separation & Privileged Flow Hardening Test Suite
 * Validates:
 * 1. Registration is NOT verification: accounts, recruiters, and companies are created in pending/unverified state.
 * 2. Email OTP verification activates user login, but KYC/Company verification remains separate.
 * 3. Privileged actions (publishing jobs, dispatching job alerts, exporting candidate data,
 *    scheduling interviews, downloading talent search resumes) strictly respect the verification state.
 * 4. Verification occurs ONLY through the intended verification process (KycService / Admin approval).
 * 5. Company default provisioning and scrapers never force automatic verification.
 * 6. JobSeeker dashboard loads cleanly without fatal errors.
 * 7. RequireAuth intercepts pending users.
 */
define('APP_DEBUG', true);
define('TESTING', true);
require_once dirname(__DIR__) . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Core/Container.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/Lang.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Validator.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Core/JobAlertService.php';
require_once dirname(__DIR__, 2) . '/app/Core/JobScraper.php';
require_once dirname(__DIR__, 2) . '/app/Core/CaptchaService.php';
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';

// Load domain services
foreach (glob(dirname(__DIR__, 2) . '/app/Services/*.php') as $sf) {
    require_once $sf;
}
// Load models
foreach (glob(dirname(__DIR__, 2) . '/app/Models/*.php') as $mf) {
    require_once $mf;
}
// Load controllers
require_once dirname(__DIR__, 2) . '/app/Controllers/AuthController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/JobSeekerController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/RecruiterController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/PageController.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = [];
Lang::init();

// Test Controller classes extending concrete controllers to intercept redirects & output
class TestAuthHardeningController extends AuthController {
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;
    public $backCalled = false;

    protected function redirect(string $url): void { $this->redirectUrl = $url; }
    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
        parent::flash($type, $message);
    }
    protected function back(): void { $this->backCalled = true; }
    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->flash('error', $message);
    }
}

class TestRecruiterHardeningController extends RecruiterController {
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;
    public $backCalled = false;
    public $jsonOutput = null;
    public $jsonCode = null;

    protected function redirect(string $url): void { $this->redirectUrl = $url; }
    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
        parent::flash($type, $message);
    }
    protected function back(): void { $this->backCalled = true; }
    protected function json(array $data, int $statusCode = 200): void {
        $this->jsonOutput = $data;
        $this->jsonCode = $statusCode;
    }
    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->flash('error', $message);
    }
    public function callGetKycStatus(): string {
        return $this->getKycStatus();
    }
}

class TestPageHardeningController extends PageController {
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;

    protected function redirect(string $url): void { $this->redirectUrl = $url; }
    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
        parent::flash($type, $message);
    }
    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->flash('error', $message);
    }
}

class TestJobSeekerHardeningController extends JobSeekerController {
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;
    public $viewCalled = false;
    public $viewData = [];

    protected function redirect(string $url): void { $this->redirectUrl = $url; }
    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
        parent::flash($type, $message);
    }
    public function view(string $view, array $data = [], string $layout = 'dashboard'): void {
        $this->viewCalled = true;
        $this->viewData = $data;
    }
    protected function render403(string $message = 'Access Denied', array $context = []): void {
        // Suppress in test
    }
}

echo "=== NexHire Registration vs Verification Hardening Test Suite ===\n\n";

$db = getDB();
$testSeekerEmail    = 'hardened_seeker_' . uniqid() . '@test.com';
$testRecruiterEmail = 'hardened_recruiter_' . uniqid() . '@test.com';
$testAdminEmail     = 'hardened_admin_' . uniqid() . '@test.com';
$testMobileSeeker   = '98' . rand(10000000, 99999999);
$testMobileRec      = '97' . rand(10000000, 99999999);

function cleanupHardenedTestData($db, $emails) {
    foreach ($emails as $email) {
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $uid = $stmt->fetchColumn();
        if ($uid) {
            $compStmt = $db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ?");
            $compStmt->execute([$uid]);
            $cid = $compStmt->fetchColumn();

            $db->prepare("DELETE FROM screening_answers WHERE application_id IN (SELECT id FROM job_applications WHERE jobseeker_id = ?)")->execute([$uid]);
            $db->prepare("DELETE FROM job_applications WHERE jobseeker_id = ?")->execute([$uid]);
            $db->prepare("DELETE FROM interview_schedules WHERE application_id IN (SELECT id FROM job_applications WHERE jobseeker_id = ?)")->execute([$uid]);
            $db->prepare("DELETE FROM jobs WHERE recruiter_id = ?")->execute([$uid]);
            $db->prepare("DELETE FROM jobseeker_profiles WHERE user_id = ?")->execute([$uid]);
            $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$uid]);
            $db->prepare("DELETE FROM otp_codes WHERE user_id = ?")->execute([$uid]);
            $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
            if ($cid) {
                $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$cid]);
            }
        }
    }
    $db->prepare("DELETE FROM companies WHERE name LIKE 'Hardened Ent%'")->execute();
    // Clean rate limits
    $storageDir = dirname(__DIR__, 2) . '/writable/rate_limits';
    if (is_dir($storageDir)) {
        array_map('unlink', glob("$storageDir/*.json"));
    }
}

cleanupHardenedTestData($db, [$testSeekerEmail, $testRecruiterEmail, $testAdminEmail]);

try {
    $auth = new TestAuthHardeningController();

    // ─────────────────────────────────────────────────────────────
    // TEST 1: Jobseeker Registration Creates Account in Pending / Unverified State
    // ─────────────────────────────────────────────────────────────
    echo "1. Testing Jobseeker Registration State Separation...\n";
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $csrfToken = Session::generateCsrfToken();
    $ts1 = (string)(time() - 5);
    $tok1 = 'mock_reg_hard_1_' . uniqid('', true);
    CaptchaService::clearConsumedTokens();
    CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
    $_POST = [
        CSRF_TOKEN_NAME => $csrfToken,
        'full_name' => 'Hardened Seeker',
        'email' => $testSeekerEmail,
        'mobile' => $testMobileSeeker,
        'password' => 'SecurePass123!',
        'confirm_password' => 'SecurePass123!',
        'website_hp' => '',
        '_form_key' => 'candidate_register',
        '_form_ts' => $ts1,
        '_form_sig' => CaptchaService::signFormTimestamp('candidate_register', $ts1),
        'g-recaptcha-response' => $tok1,
        'cf-turnstile-response' => $tok1,
    ];
    $auth->register();

    $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$testSeekerEmail]);
    $createdSeeker = $stmt->fetch();

    if (!$createdSeeker) {
        throw new Exception("Seeker account was not created. Flash: [" . $auth->flashType . "] " . $auth->flashMessage . " Redirect: " . $auth->redirectUrl);
    }
    if ($createdSeeker['status'] !== 'pending') {
        throw new Exception("Rule Violation: New user account did not start in 'pending' status! Found: " . $createdSeeker['status']);
    }
    if ((int)$createdSeeker['email_verified'] !== 0) {
        throw new Exception("Rule Violation: New user account automatically marked verified!");
    }
    $seekerOtp = Session::get('dev_otp');
    echo "   ✅ Pass: Account created in 'pending' state with email_verified = 0.\n";

    // ─────────────────────────────────────────────────────────────
    // TEST 2: Pending User Cannot Login or Access Authenticated Routes
    // ─────────────────────────────────────────────────────────────
    echo "\n2. Testing Pending User Login Interception & requireAuth Guard...\n";
    $ts2 = (string)(time() - 5);
    $tok2 = 'mock_reg_hard_2_' . uniqid('', true);
    CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
    $_POST = [
        CSRF_TOKEN_NAME => $csrfToken,
        'identifier' => $testSeekerEmail,
        'password' => 'SecurePass123!',
        'website_hp' => '',
        '_form_key' => 'login',
        '_form_ts' => $ts2,
        '_form_sig' => CaptchaService::signFormTimestamp('login', $ts2),
        'g-recaptcha-response' => $tok2,
        'cf-turnstile-response' => $tok2,
    ];
    Session::set('captcha_passed', true);
    $auth->flashType = null;
    $auth->redirectUrl = null;
    $auth->login();

    if ($auth->flashType !== 'warning' || !str_contains($auth->redirectUrl, 'verify-otp')) {
        throw new Exception("Pending user was allowed to log in without email verification!");
    }
    echo "   ✅ Pass: Login blocked for pending user and redirected to /verify-otp.\n";

    // Test requireAuth on pending user session
    Session::set('user_id', $createdSeeker['id']);
    Session::set('user_role', 'jobseeker');
    Session::set('logged_in', true);
    
    // Instantiate Seeker controller to invoke requireAuth
    $seekerCtrl = new TestJobSeekerHardeningController();
    // Verify requireAuth intercepted and redirected to verify-otp
    if (Session::isLoggedIn()) {
        throw new Exception("requireAuth failed to invalidate pending user session!");
    }
    if ($seekerCtrl->redirectUrl === null || !str_contains($seekerCtrl->redirectUrl, 'verify-otp')) {
        throw new Exception("requireAuth did not redirect pending user to /verify-otp! Redirect: " . ($seekerCtrl->redirectUrl ?? 'null'));
    }
    echo "   ✅ Pass: requireAuth intercepts pending status and redirects to /verify-otp.\n";

    // ─────────────────────────────────────────────────────────────
    // TEST 3: Intended Verification Flow via OTP Activates Seeker
    // ─────────────────────────────────────────────────────────────
    echo "\n3. Testing Seeker Verification via OTP...\n";
    Session::set('verify_email', $testSeekerEmail);
    Session::set('verify_user_id', $createdSeeker['id']);
    Session::set('otp_type', 'registration');

    $otpCode = $seekerOtp ?: Session::get('dev_otp');
    if (!$otpCode) {
        $otpCode = (new OTP())->generateOTP($testSeekerEmail, 'registration', $createdSeeker['id']);
    }

    $csrfToken = Session::csrfToken();
    $_POST = [
        CSRF_TOKEN_NAME => $csrfToken,
        'otp' => $otpCode
    ];
    $auth->flashType = null;
    $auth->verifyOtp();

    $stmt->execute([$testSeekerEmail]);
    $verifiedSeeker = $stmt->fetch();
    if ($verifiedSeeker['status'] !== 'active' || (int)$verifiedSeeker['email_verified'] !== 1) {
        throw new Exception("User was not activated to 'active' or email_verified was not set to 1 after valid OTP.");
    }
    echo "   ✅ Pass: Seeker verified and activated only through OTP process.\n";

    // ─────────────────────────────────────────────────────────────
    // TEST 4: JobSeeker Dashboard Loads Cleanly (No Undefined $db Fatal Error)
    // ─────────────────────────────────────────────────────────────
    echo "\n4. Testing JobSeekerController::dashboard() database initialization...\n";
    Session::set('user_id', $verifiedSeeker['id']);
    Session::set('user_role', 'jobseeker');
    Session::set('logged_in', true);

    // Add a skill to trigger recommended jobs query
    $pStmt = $db->prepare("SELECT id FROM jobseeker_profiles WHERE user_id = ?");
    $pStmt->execute([$verifiedSeeker['id']]);
    $profId = $pStmt->fetchColumn();
    if ($profId) {
        $db->prepare("INSERT INTO jobseeker_skills (profile_id, skill_name, proficiency_level) VALUES (?, 'PHP', 'expert')")->execute([$profId]);
    }

    $seekerCtrl = new TestJobSeekerHardeningController();
    $seekerCtrl->dashboard();
    if (!$seekerCtrl->viewCalled) {
        throw new Exception("JobSeeker dashboard view was not rendered.");
    }
    echo "   ✅ Pass: Dashboard executed and loaded without database or fatal errors.\n";

    // ─────────────────────────────────────────────────────────────
    // TEST 5: Recruiter Registration State Separation (Recruiter & Company)
    // ─────────────────────────────────────────────────────────────
    echo "\n5. Testing Recruiter & Company Registration State Separation...\n";
    Session::logout();
    $csrfToken = Session::csrfToken();
    $ts5 = (string)(time() - 5);
    $tok5 = 'mock_reg_hard_5_' . uniqid('', true);
    CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
    $_POST = [
        CSRF_TOKEN_NAME => $csrfToken,
        'mobile' => $testMobileRec,
        'account_type' => 'company',
        'full_name' => 'Recruiter Hardened',
        'email' => $testRecruiterEmail,
        'password' => 'SecurePass123!',
        'website_hp' => '',
        '_form_key' => 'recruiter_register',
        '_form_ts' => $ts5,
        '_form_sig' => CaptchaService::signFormTimestamp('recruiter_register', $ts5),
        'g-recaptcha-response' => $tok5,
        'cf-turnstile-response' => $tok5,
    ];
    $auth->recruiterStep1Submit();

    $testCompanyName = 'Hardened Ent ' . uniqid();
    $_POST = [
        CSRF_TOKEN_NAME => $csrfToken,
        'designation' => 'Talent Acquisition Head',
        'company_name' => $testCompanyName,
        'hiring_for' => 'own_company',
        'company_size' => '11-50',
        'industry' => 'Information Technology',
        'company_pincode' => '400001',
        'company_state_id' => 'Maharashtra',
        'company_district_id' => 'Mumbai',
        'company_taluka_id' => 'Mumbai',
        'company_village_id' => 'Nariman Point',
    ];
    $auth->recruiterStep2Submit();
    $recruiterOtp = Session::get('dev_otp');

    // Verify recruiter user in database
    $rStmt = $db->prepare("SELECT * FROM users WHERE email = ?");
    $rStmt->execute([$testRecruiterEmail]);
    $recUser = $rStmt->fetch();
    if (!$recUser || $recUser['status'] !== 'pending' || (int)$recUser['email_verified'] !== 0) {
        throw new Exception("Rule Violation: Recruiter user did not start in 'pending' unverified state!");
    }

    // Verify company in database
    $cIdStmt = $db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ?");
    $cIdStmt->execute([$recUser['id']]);
    $recCompanyId = (int)$cIdStmt->fetchColumn();

    $cStmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
    $cStmt->execute([$recCompanyId]);
    $recCompany = $cStmt->fetch();
    if (!$recCompany) {
        throw new Exception("Company record was not created during recruiter onboarding.");
    }
    if ($recCompany['status'] !== 'pending') {
        throw new Exception("Rule Violation: New company did not start in 'pending' status! Found: " . $recCompany['status']);
    }
    if ((int)$recCompany['is_verified'] !== 0) {
        throw new Exception("Rule Violation: New company was automatically marked verified!");
    }

    // Verify recruiter profile KYC state
    $rpStmt = $db->prepare("SELECT * FROM recruiter_profiles WHERE user_id = ?");
    $rpStmt->execute([$recUser['id']]);
    $rp = $rpStmt->fetch();
    if ($rp['owner_document_status'] !== 'not_submitted') {
        throw new Exception("Rule Violation: Recruiter owner document status was not 'not_submitted'!");
    }
    echo "   ✅ Pass: Recruiter user (pending, 0), Company (pending, 0), and KYC (not_submitted) correctly separated.\n";

    // ─────────────────────────────────────────────────────────────
    // TEST 6: Recruiter Email OTP Verification Activates Login, BUT KYC Remains Unverified
    // ─────────────────────────────────────────────────────────────
    echo "\n6. Testing Recruiter Email Verification vs KYC Separation...\n";
    Session::set('verify_email', $testRecruiterEmail);
    Session::set('verify_user_id', $recUser['id']);
    Session::set('otp_type', 'registration');

    $rOtp = $recruiterOtp ?: Session::get('dev_otp');
    if (!$rOtp) {
        $rOtp = (new OTP())->generateOTP($testRecruiterEmail, 'registration', $recUser['id']);
    }

    $csrfToken = Session::csrfToken();
    $_POST = [
        CSRF_TOKEN_NAME => $csrfToken,
        'otp' => $rOtp
    ];
    $auth->flashType = null;
    $auth->verifyOtp();

    $rStmt->execute([$testRecruiterEmail]);
    $recUser = $rStmt->fetch();
    if ($recUser['status'] !== 'active' || (int)$recUser['email_verified'] !== 1) {
        throw new Exception("Recruiter user email was not verified.");
    }

    // Crucial check: Verify company is STILL NOT verified and KYC is NOT approved
    $cStmt->execute([$recCompanyId]);
    $recCompany = $cStmt->fetch();
    if ((int)$recCompany['is_verified'] !== 0) {
        throw new Exception("Rule Violation: Recruiter email verification automatically verified the company!");
    }

    $recCtrl = new TestRecruiterHardeningController();
    Session::set('user_id', $recUser['id']);
    Session::set('user_role', 'recruiter');
    Session::set('logged_in', true);

    $kycStatus = $recCtrl->callGetKycStatus();
    if ($kycStatus === 'approved') {
        throw new Exception("Rule Violation: Recruiter KYC status became 'approved' automatically upon email verification!");
    }
    echo "   ✅ Pass: Recruiter email verified, but company and KYC remain unverified ({$kycStatus}).\n";

    // ─────────────────────────────────────────────────────────────
    // TEST 7: Privileged Actions Blocked for Unverified Recruiter
    // ─────────────────────────────────────────────────────────────
    echo "\n7. Testing Privileged Recruiter Actions Blocked When Unverified...\n";

    // Ensure valid category exists for foreign key constraint
    $catId = (int)$db->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn();
    if (!$catId) {
        $db->exec("INSERT INTO job_categories (name, slug, is_active, created_at, updated_at) VALUES ('Engineering', 'engineering', 1, NOW(), NOW())");
        $catId = (int)$db->lastInsertId();
    }

    // Action A: Job creation forces 'draft' status and does NOT dispatch job alerts
    $csrfToken = Session::csrfToken();
    $_POST = [
        CSRF_TOKEN_NAME => $csrfToken,
        'title' => 'Senior Security Engineer',
        'description' => 'Security testing and hardening engineering position.',
        'requirements' => '5+ years experience in PHP and application security.',
        'responsibilities' => 'Audit codebase and harden access controls.',
        'category_id' => $catId,
        'work_type' => 'remote',
        'job_type' => 'full_time',
        'salary_min' => '100000',
        'salary_max' => '180000',
        'vacancies' => 1
    ];
    $recCtrl->storeJob();

    $jobStmt = $db->prepare("SELECT * FROM jobs WHERE recruiter_id = ? AND title = 'Senior Security Engineer' LIMIT 1");
    $jobStmt->execute([$recUser['id']]);
    $draftJob = $jobStmt->fetch();

    if (!$draftJob) {
        throw new Exception("Job was not recorded in database.");
    }
    if ($draftJob['status'] !== 'draft') {
        throw new Exception("Rule Violation: Unverified recruiter was able to post an active/published job! Status: " . $draftJob['status']);
    }
    echo "   ✅ Pass: Unverified recruiter job posting saved as draft (cannot publish).\n";

    // Action B: Toggle job to active is strictly blocked
    $_POST = [CSRF_TOKEN_NAME => $csrfToken];
    $recCtrl->flashType = null;
    $recCtrl->toggleJob((string)$draftJob['id']);
    if ($recCtrl->flashType !== 'error' || !str_contains($recCtrl->flashMessage, 'KYC')) {
        throw new Exception("Rule Violation: Unverified recruiter toggled draft job to active without KYC!");
    }
    echo "   ✅ Pass: Unverified recruiter blocked from activating draft job.\n";

    // Action C: Export applicants is strictly blocked
    $recCtrl->flashType = null;
    $recCtrl->redirectUrl = null;
    $recCtrl->exportApplicants((string)$draftJob['id']);
    if ($recCtrl->flashType !== 'error' || !str_contains($recCtrl->flashMessage, 'KYC')) {
        throw new Exception("Rule Violation: Unverified recruiter was permitted to export candidate CSV data!");
    }
    echo "   ✅ Pass: Unverified recruiter blocked from exporting candidate data.\n";

    // Action D: Scheduling interview is strictly blocked
    $_POST = [
        CSRF_TOKEN_NAME => $csrfToken,
        'application_id' => 999999,
        'interview_type' => 'in_app',
        'interview_date' => date('Y-m-d', strtotime('+2 days')),
        'interview_time' => '14:00'
    ];
    $recCtrl->flashType = null;
    $recCtrl->scheduleInterview();
    if ($recCtrl->flashType !== 'error' || !str_contains($recCtrl->flashMessage, 'KYC')) {
        throw new Exception("Rule Violation: Unverified recruiter was permitted to schedule candidate interviews!");
    }
    echo "   ✅ Pass: Unverified recruiter blocked from scheduling interviews.\n";

    // Action E: Talent search resume download is strictly blocked
    $pageCtrl = new TestPageHardeningController();
    $pageCtrl->flashType = null;
    $pageCtrl->redirectUrl = null;
    $pageCtrl->downloadResume('test_candidate_resume.pdf');
    if ($pageCtrl->flashType !== 'error' || !str_contains($pageCtrl->flashMessage, 'KYC')) {
        throw new Exception("Rule Violation: Unverified recruiter downloaded talent search resume without KYC!");
    }
    echo "   ✅ Pass: Unverified recruiter blocked from downloading talent search resumes.\n";

    // ─────────────────────────────────────────────────────────────
    // TEST 8: Official Verification Flow via KycService & Privileged Unlocking
    // ─────────────────────────────────────────────────────────────
    echo "\n8. Testing Verification Flow via KycService & Privileged Action Unlocking...\n";
    $kycService = new KycService();
    
    // Seed test admin user for audit log
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified) VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute(['Admin Auditor', $testAdminEmail, '9991112222', password_hash('Pass123!', PASSWORD_BCRYPT), ROLE_ADMIN, 'active', 1]);
    $adminId = (int)$db->lastInsertId();

    // Seed uploaded document paths so KycService can authoritatively verify
    $db->prepare("UPDATE recruiter_profiles SET owner_document_path = 'uploads/documents/owner/id_card.pdf', owner_document_status = 'pending' WHERE user_id = ?")
       ->execute([$recUser['id']]);
    $db->prepare("UPDATE companies SET company_document_path = 'uploads/documents/company/business_cert.pdf', company_document_status = 'pending' WHERE id = ?")
       ->execute([$recCompany['id']]);

    // 1. Approve Recruiter Owner Document
    $resRec = $kycService->approveRecruiter($recUser['id'], $adminId);
    if (!$resRec['success']) {
        throw new Exception("KycService failed to approve recruiter: " . $resRec['error']);
    }

    // 2. Approve Company Business Document
    $resComp = $kycService->verifyCompanyDocument($recCompany['id'], 'company_document', $adminId);
    if (!$resComp['success']) {
        throw new Exception("KycService failed to approve company document: " . $resComp['error']);
    }

    // Verify KYC status now evaluates to approved
    $kycStatusAfter = $recCtrl->callGetKycStatus();
    if ($kycStatusAfter !== 'approved') {
        throw new Exception("KYC status is not approved after official approval flow! Status: " . $kycStatusAfter);
    }

    // Verify company verified badge
    $cStmt->execute([$recCompanyId]);
    $verifiedCompany = $cStmt->fetch();
    if ((int)$verifiedCompany['is_verified'] !== 1) {
        throw new Exception("Company is_verified was not set to 1 after verification!");
    }
    echo "   ✅ Pass: Official KycService approval marks company verified and KYC approved.\n";

    // ─────────────────────────────────────────────────────────────
    // TEST 9: Company Verification Toggle State & Timestamp Consistency
    // ─────────────────────────────────────────────────────────────
    echo "\n9. Testing Company Verification Toggle Consistency (verified_at = null on revoke)...\n";
    $toggleRes = $kycService->toggleCompanyVerification($recCompany['id'], $adminId);
    if ($toggleRes['is_verified'] !== 0) {
        throw new Exception("Failed to revoke company verification.");
    }
    $cStmt->execute([$recCompanyId]);
    $revokedComp = $cStmt->fetch();
    if ($revokedComp['verified_at'] !== null) {
        throw new Exception("Rule Violation: verified_at was not reset to null when verification was revoked! Found: " . $revokedComp['verified_at']);
    }
    echo "   ✅ Pass: Revoking verification resets verified_at to null.\n";

    // Re-verify company
    $kycService->toggleCompanyVerification($recCompany['id'], $adminId);

    // ─────────────────────────────────────────────────────────────
    // TEST 10: Automatic Verification Prevention in Scrapers & Provisioning
    // ─────────────────────────────────────────────────────────────
    echo "\n10. Testing Auto-Verification Prevention in Provisioning & Scrapers...\n";
    $compModel = new Company();
    $newComp = $compModel->createDefaultCompanyForRecruiter($recUser['id']);
    if ($newComp && $newComp['status'] === 'active') {
        throw new Exception("Rule Violation: createDefaultCompanyForRecruiter created company in 'active' status!");
    }

    $uniqueCompName = 'Scraper Target Corp ' . uniqid();
    $rCompId = JobScraper::getOrCreateCompany($uniqueCompName);
    $scStmt = $db->prepare("SELECT is_verified FROM companies WHERE id = ?");
    $scStmt->execute([$rCompId]);
    $scVerified = (int)$scStmt->fetchColumn();
    if ($scVerified !== 0) {
        throw new Exception("Rule Violation: JobScraper automatically set is_verified = 1 for scraped company!");
    }
    $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$rCompId]);
    echo "   ✅ Pass: Scrapers and default provisioning do not bypass verification.\n";

    // Clean up
    CaptchaService::setMockResponse(null);
    cleanupHardenedTestData($db, [$testSeekerEmail, $testRecruiterEmail, $testAdminEmail]);

    echo "\n========================================================\n";
    echo "🎉 ALL REGISTRATION VS VERIFICATION HARDENING TESTS PASSED! 🎉\n";
    echo "========================================================\n";
    exit(0);

} catch (\Throwable $e) {
    CaptchaService::setMockResponse(null);
    echo "\n❌ TEST FAILURE: " . $e->getMessage() . "\n";
    echo "   File: " . $e->getFile() . " Line: " . $e->getLine() . "\n";
    cleanupHardenedTestData($db, [$testSeekerEmail, $testRecruiterEmail, $testAdminEmail]);
    exit(1);
}
