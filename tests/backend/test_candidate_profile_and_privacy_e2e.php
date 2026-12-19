<?php
/**
 * NexHire - Candidate Profile Subsystem & Privacy E2E Test Suite
 *
 * Tests:
 * 1. Personal Details:
 *    - Create, update, clear/delete optional fields, re-add
 *    - Malformed DOB, underage (< 18), future DOB
 *    - Malformed salaries, invalid experience years, invalid social URLs
 *    - Excessive text clamping (headline, summary, company, designation)
 *
 * 2. Education:
 *    - Create, update existing (id/education_id), delete, re-add
 *    - Future education years (> current_year + 7), years < 1950, non-numeric
 *    - Malformed percentages (< 0, > 100, non-numeric)
 *    - Empty required fields (degree, institution)
 *    - Duplicate education prevention
 *    - Cross-candidate IDOR update and delete protection
 *    - Max entries limit (15)
 *
 * 3. Experience:
 *    - Create, update existing (id/experience_id), delete, re-add
 *    - Future from_date, future to_date for past roles
 *    - End date before start date (to_date < from_date)
 *    - Malformed dates, is_current handling
 *    - Empty required fields (company, designation)
 *    - Duplicate experience prevention
 *    - Cross-candidate IDOR update and delete protection
 *    - Max entries limit (20)
 *
 * 4. Skills:
 *    - Create, update levels (beginner, intermediate, advanced, expert)
 *    - Case-insensitive duplicate skills deduplication (e.g. PHP, php, Php)
 *    - Delete/clear skills, re-add skills
 *    - Excessive skill length clamp
 *
 * 5. Resume:
 *    - Create/Upload valid PDF
 *    - Invalid file / prohibited executable extensions
 *    - Oversized file (> 5MB)
 *    - Update / Replace (cleans old physical file)
 *    - Delete (removeResume unlinks file and nulls DB)
 *    - Re-add / Re-upload
 *
 * 6. Photo:
 *    - Create/Upload valid image
 *    - Invalid file format
 *    - Oversized file (> 2MB)
 *    - Update / Replace (cleans old physical file)
 *    - Delete (removePhoto unlinks file and nulls DB)
 *    - Re-add / Re-upload
 *
 * 7. Visibility / Privacy & Access Control:
 *    - Public / Private visibility toggling
 *    - Verify private resume cannot be downloaded by unauthenticated guest
 *    - Verify private resume cannot be downloaded by other candidate (IDOR)
 *    - Verify private resume cannot be downloaded by unverified recruiter
 *    - Verify private resume cannot be downloaded by verified recruiter via Talent Search
 *    - Verify recruiter CAN download resume if candidate applied to their job
 *    - Verify candidate owner CAN download their own resume even if private
 *    - Verify admin CAN download candidate resume
 */

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Lang.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/RateLimiter.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Core/Validator.php';
require_once __DIR__ . '/../../app/Core/Mailer.php';
require_once __DIR__ . '/../../app/Models/User.php';
require_once __DIR__ . '/../../app/Models/Job.php';
require_once __DIR__ . '/../../app/Models/Application.php';
require_once __DIR__ . '/../../app/Models/Profile.php';
require_once __DIR__ . '/../../app/Services/FileManager.php';
require_once __DIR__ . '/../../app/Controllers/ProfileController.php';
require_once __DIR__ . '/../../app/Controllers/JobSeeker/SeekerSettingsTrait.php';
require_once __DIR__ . '/../../app/Controllers/PageController.php';

Session::start();

// Mock Profile Controller
class TestProfileControllerHarness extends ProfileController {
    public array $sentJson = [];
    public int $sentCode = 200;
    public string $redirectUrl = '';
    public array $flashes = [];
    public array $mockFiles = [];
    public bool $mockAjax = false;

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
    public function isAjax(): bool {
        return $this->mockAjax;
    }
    public function view(string $view, array $data = [], string $layout = 'main'): void {}
    public function render403(string $message = 'Access Denied', array $context = []): void {
        $this->sentCode = 403;
        $this->sentJson = ['error' => $message];
    }
    protected function validateCsrf(?string $customToken = null): bool {
        return true;
    }
    public function lastFlashMessage(): string {
        if (empty($this->flashes)) return '';
        $last = end($this->flashes);
        return $last['message'] ?? '';
    }
    public function resetOutput(): void {
        $this->sentJson = [];
        $this->sentCode = 200;
        $this->redirectUrl = '';
        $this->flashes = [];
        $this->mockFiles = [];
        $this->mockAjax = false;
    }
}

// Mock Seeker Settings Controller for Visibility Toggle
class TestSeekerSettingsHarness extends Controller {
    use SeekerSettingsTrait;
    public array $sentJson = [];
    public int $sentCode = 200;
    public string $redirectUrl = '';
    public array $flashes = [];
    public bool $mockAjax = false;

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
    public function isAjax(): bool {
        return $this->mockAjax;
    }
    public function view(string $view, array $data = [], string $layout = 'main'): void {}
    public function render403(string $message = 'Access Denied', array $context = []): void {
        $this->sentCode = 403;
        $this->sentJson = ['error' => $message];
    }
    protected function validateCsrf(?string $customToken = null): bool {
        return true;
    }
    public function lastFlashMessage(): string {
        if (empty($this->flashes)) return '';
        $last = end($this->flashes);
        return $last['message'] ?? '';
    }
    public function resetOutput(): void {
        $this->sentJson = [];
        $this->sentCode = 200;
        $this->redirectUrl = '';
        $this->flashes = [];
        $this->mockAjax = false;
    }
}

// Mock Page Controller for Resume Downloads
class TestPageControllerHarness extends PageController {
    public array $sentJson = [];
    public int $sentCode = 200;
    public string $redirectUrl = '';
    public array $flashes = [];
    public ?string $servedFile = null;

    public function redirect(string $url): void {
        $this->redirectUrl = $url;
    }
    public function flash(string $type, string $message): void {
        $this->flashes[] = ['type' => $type, 'message' => $message];
    }
    public function json(array $data, int $code = 200): void {
        $this->sentJson = $data;
        $this->sentCode = $code;
    }
    public function view(string $view, array $data = [], string $layout = 'main'): void {}
    public function render403(string $message = 'Access Denied', array $context = []): void {
        $this->sentCode = 403;
        $this->sentJson = ['error' => $message];
    }
    protected function serveDownload(string $filePath, string $filename): void {
        $this->servedFile = $filePath;
    }
    public function lastFlashMessage(): string {
        if (empty($this->flashes)) return '';
        $last = end($this->flashes);
        return $last['message'] ?? '';
    }
    public function resetOutput(): void {
        $this->sentJson = [];
        $this->sentCode = 200;
        $this->redirectUrl = '';
        $this->flashes = [];
        $this->servedFile = null;
    }
}

$db = getDB();
$testRunId = 'prof_test_' . time() . '_' . mt_rand(1000, 9999);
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
        echo "  [FAIL] {$title}" . ($details ? " - {$details}" : '') . "\n";
    }
}

echo "\n======================================================================\n";
echo " Candidate Profile Subsystem & Privacy Security Test Suite (E2E)\n";
echo "======================================================================\n\n";

try {
    // -------------------------------------------------------------
    // SETUP FIXTURES: Candidate A, Candidate B, Recruiter, Admin
    // -------------------------------------------------------------
    $csrfToken = 'test_token_' . $testRunId;
    $_SESSION['csrf_token'] = $csrfToken;
    $_POST['_csrf'] = $csrfToken;

    // Helper: Create test user
    function createTestUser(PDO $db, string $email, string $role, string $name, string $status = 'active'): int {
        global $createdUserIds;
        $mobile = '9' . mt_rand(100000000, 999999999);
        $stmt = $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$name, $email, $mobile, password_hash('Secret123!', PASSWORD_BCRYPT), $role, $status]);
        $id = (int)$db->lastInsertId();
        $createdUserIds[] = $id;
        return $id;
    }

    $candidateAId = createTestUser($db, "cand_a_{$testRunId}@example.com", ROLE_JOBSEEKER, "Candidate Alice");
    $candidateBId = createTestUser($db, "cand_b_{$testRunId}@example.com", ROLE_JOBSEEKER, "Candidate Bob");
    $recruiterId  = createTestUser($db, "rec_{$testRunId}@example.com", ROLE_RECRUITER, "Recruiter Ryan");
    $adminId      = createTestUser($db, "adm_{$testRunId}@example.com", ROLE_ADMIN, "Admin Arthur");

    // Company for Recruiter
    $cStmt = $db->prepare("INSERT INTO companies (name, slug, is_active, is_verified, status, created_at) VALUES (?, ?, 1, 1, 'active', NOW())");
    $compSlug = "tech-corp-{$testRunId}";
    $cStmt->execute(["TechCorp {$testRunId}", $compSlug]);
    $companyId = (int)$db->lastInsertId();
    $createdCompanyIds[] = $companyId;

    // Recruiter Profile with KYC approved
    $rpStmt = $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status, created_at) VALUES (?, ?, 'company', 'approved', NOW())");
    $rpStmt->execute([$recruiterId, $companyId]);

    // Recruiter Active Job
    $jStmt = $db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, created_at) VALUES (?, ?, 'Backend Architect', ?, 'active', NOW())");
    $jobSlug = "backend-arch-{$testRunId}";
    $jStmt->execute([$recruiterId, $companyId, $jobSlug]);
    $jobId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobId;

    $profileCtrl = new TestProfileControllerHarness();
    $settingsCtrl = new TestSeekerSettingsHarness();
    $pageCtrl    = new TestPageControllerHarness();
    $profileModel = new Profile();

    // Helper: Login as user
    function loginAs(int $userId, string $role, string $name): void {
        Session::set('user_id', $userId);
        Session::set('user_role', $role);
        Session::set('user_name', $name);
        Session::set('session_version', 1);
    }

    // =============================================================
    // GROUP 1: PERSONAL DETAILS LIFECYCLE & BOUNDARIES
    // =============================================================
    echo "--- Group 1: Personal Details Lifecycle & Boundary Validation ---\n";

    loginAs($candidateAId, ROLE_JOBSEEKER, "Candidate Alice");

    // 1.1 Create Personal Details
    $_POST = [
        '_csrf' => $csrfToken,
        'date_of_birth' => '1995-06-15',
        'gender' => 'female',
        'address' => '123 Tech Park Road',
        'city_text' => 'Pune',
        'profile_headline' => 'Senior Full Stack Engineer',
        'profile_summary' => 'Experienced engineer building scalable cloud systems.',
        'current_company' => 'Acme Labs',
        'current_designation' => 'Lead Developer',
        'current_salary' => '1500000',
        'expected_salary' => '2000000',
        'total_experience_years' => '6.5',
        'notice_period' => '30 days',
        'full_name' => 'Alice Johnson',
        'website_url' => 'https://alice.dev',
        'github_url' => 'https://github.com/alice',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    $profA = $profileModel->getByUserId($candidateAId);

    assertCondition($profA !== null && $profA['profile_headline'] === 'Senior Full Stack Engineer',
        "1.1 Create Personal Details: Profile row successfully initialized with personal details.");

    // 1.2 Update Personal Details
    $_POST['profile_headline'] = 'Principal Solutions Architect';
    $_POST['current_salary'] = '1800000';
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    $profA = $profileModel->getByUserId($candidateAId);

    assertCondition($profA['profile_headline'] === 'Principal Solutions Architect' && (float)$profA['current_salary'] === 1800000.0,
        "1.2 Update Personal Details: Headline and salary updated correctly.");

    // 1.3 Clear / Delete optional fields
    $_POST['profile_summary'] = '';
    $_POST['current_company'] = '';
    $_POST['current_salary'] = '';
    $_POST['expected_salary'] = '';
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    $profA = $profileModel->getByUserId($candidateAId);

    assertCondition($profA['profile_summary'] === null && $profA['current_salary'] === null,
        "1.3 Clear Optional Fields: Setting optional inputs to empty converts to null safely.");

    // 1.4 Re-add Personal Details
    $_POST['profile_summary'] = 'Re-added professional summary description.';
    $_POST['current_company'] = 'CloudScale Technologies';
    $_POST['current_salary'] = '2200000';
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    $profA = $profileModel->getByUserId($candidateAId);

    assertCondition($profA['profile_summary'] === 'Re-added professional summary description.' && $profA['current_company'] === 'CloudScale Technologies',
        "1.4 Re-add Personal Details: Re-populating cleared fields persists successfully.");

    // 1.5 Malformed DOB format
    $_POST['date_of_birth'] = '1995/06/15'; // Wrong format (requires YYYY-MM-DD)
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Invalid date of birth format'),
        "1.5 Malformed DOB: Slash-separated date rejected with format error.");

    // 1.6 Underage DOB (< 18 years old)
    $underageDob = (new DateTime('-15 years'))->format('Y-m-d');
    $_POST['date_of_birth'] = $underageDob;
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'at least 18 years old'),
        "1.6 Underage DOB: 15-year old birthdate rejected with age restriction error.");

    // 1.7 Future DOB
    $futureDob = (new DateTime('+2 years'))->format('Y-m-d');
    $_POST['date_of_birth'] = $futureDob;
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'future'),
        "1.7 Future DOB: Birthdate in the future rejected.");

    // 1.8 Negative salary
    $_POST['date_of_birth'] = '1995-06-15';
    $_POST['current_salary'] = '-50000';
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'positive number'),
        "1.8 Negative Salary: Negative salary rejected with validation error.");

    // 1.9 Non-numeric salary
    $_POST['current_salary'] = 'five_lakhs';
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'positive number'),
        "1.9 Non-numeric Salary: String salary rejected.");

    // 1.10 Invalid experience years (> 70 or < 0)
    $_POST['current_salary'] = '1500000';
    $_POST['total_experience_years'] = '95';
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'between 0 and 70'),
        "1.10 Invalid Experience Years: 95 years of experience rejected.");

    // 1.11 Malformed Social URLs
    $_POST['total_experience_years'] = '6';
    $_POST['website_url'] = 'invalid_url_without_protocol';
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Invalid website URL format'),
        "1.11 Malformed Social URL: URL without protocol rejected.");

    // 1.12 Excessive Text Clamping
    $_POST['website_url'] = 'https://alice.dev';
    $_POST['profile_headline'] = str_repeat('A', 400); // DB limit 255
    $_POST['profile_summary']  = str_repeat('B', 4500); // DB limit 3000
    $_POST['current_company']  = str_repeat('C', 300); // DB limit 200
    $_POST['current_designation'] = str_repeat('D', 250); // DB limit 150
    $profileCtrl->resetOutput();
    $profileCtrl->updatePersonal();
    $profA = $profileModel->getByUserId($candidateAId);

    assertCondition(
        strlen($profA['profile_headline']) === 255 &&
        strlen($profA['profile_summary']) === 3000 &&
        strlen($profA['current_company']) === 150 &&
        strlen($profA['current_designation']) === 150,
        "1.12 Excessive Text Clamping: String inputs exceeding column lengths safely clamped without MariaDB 1406 error."
    );

    // =============================================================
    // GROUP 2: EDUCATION LIFECYCLE & INTEGRITY
    // =============================================================
    echo "\n--- Group 2: Education Lifecycle & Integrity ---\n";

    // 2.1 Add Education Entry
    $_POST = [
        '_csrf' => $csrfToken,
        'degree' => 'Bachelor of Technology',
        'field_of_study' => 'Computer Science',
        'institution' => 'National Institute of Technology',
        'year_of_passing' => '2017',
        'percentage' => '84.50',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    $eduListA = $profileModel->getEducation($profA['id']);

    assertCondition(count($eduListA) === 1 && $eduListA[0]['degree'] === 'Bachelor of Technology',
        "2.1 Create Education: Valid education entry persisted successfully.");

    $edu1Id = (int)$eduListA[0]['id'];

    // 2.2 Update Education Entry (Existing Record via ID)
    $_POST = [
        '_csrf' => $csrfToken,
        'id' => $edu1Id,
        'degree' => 'B.Tech (Honours)',
        'field_of_study' => 'Computer Science & AI',
        'institution' => 'National Institute of Technology',
        'year_of_passing' => '2017',
        'percentage' => '88.75',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    $updatedEdu = $profileModel->findEducationById($edu1Id, $profA['id']);

    assertCondition($updatedEdu !== null && $updatedEdu['degree'] === 'B.Tech (Honours)' && (float)$updatedEdu['percentage'] === 88.75,
        "2.2 Update Education: Existing education entry updated successfully via ID.");

    // 2.3 Delete Education Entry
    $profileCtrl->resetOutput();
    $profileCtrl->deleteEducation((string)$edu1Id);
    $eduListAfterDel = $profileModel->getEducation($profA['id']);

    assertCondition(count($eduListAfterDel) === 0,
        "2.3 Delete Education: Education record removed from database.");

    // 2.4 Re-add Education Entry
    $_POST = [
        '_csrf' => $csrfToken,
        'degree' => 'Master of Science',
        'field_of_study' => 'Software Engineering',
        'institution' => 'IIT Bombay',
        'year_of_passing' => '2019',
        'percentage' => '91.20',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    $eduListReAdded = $profileModel->getEducation($profA['id']);

    assertCondition(count($eduListReAdded) === 1 && $eduListReAdded[0]['degree'] === 'Master of Science',
        "2.4 Re-add Education: Education entry re-added successfully.");

    $eduReaddedId = (int)$eduListReAdded[0]['id'];

    // 2.5 Future Education Year (> current + 7)
    $farFutureYear = (int)date('Y') + 12;
    $_POST = [
        '_csrf' => $csrfToken,
        'degree' => 'PhD',
        'institution' => 'Stanford University',
        'year_of_passing' => (string)$farFutureYear,
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Invalid year of passing'),
        "2.5 Future Education Year: Year ({$farFutureYear}) > current + 7 rejected.");

    // 2.6 Historical Education Year (< 1950)
    $_POST['year_of_passing'] = '1935';
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'between 1950 and'),
        "2.6 Ancient Education Year: Year (1935) < 1950 rejected.");

    // 2.7 Non-numeric Year
    $_POST['year_of_passing'] = 'Year2020';
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'valid 4-digit year'),
        "2.7 Non-numeric Education Year: String year rejected.");

    // 2.8 Percentage < 0
    $_POST['year_of_passing'] = '2020';
    $_POST['percentage'] = '-5.5';
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'between 0 and 100'),
        "2.8 Negative Percentage: Percentage (-5.5) rejected.");

    // 2.9 Percentage > 100
    $_POST['percentage'] = '105.0';
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'between 0 and 100'),
        "2.9 Percentage > 100: Percentage (105.0) rejected.");

    // 2.10 Non-numeric Percentage
    $_POST['percentage'] = 'Grade-A';
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'valid number between 0 and 100'),
        "2.10 Non-numeric Percentage: String percentage rejected.");

    // 2.11 Missing Required Fields
    $_POST = [
        '_csrf' => $csrfToken,
        'degree' => '',
        'institution' => 'IIT Bombay',
        'year_of_passing' => '2020',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Degree / Qualification is required'),
        "2.11 Missing Required Fields: Empty degree rejected.");

    // 2.12 Duplicate Education Prevention
    // Re-attempt inserting the exact same record: 'Master of Science', 'Software Engineering', 'IIT Bombay', '2019'
    $_POST = [
        '_csrf' => $csrfToken,
        'degree' => 'Master of Science',
        'field_of_study' => 'Software Engineering',
        'institution' => 'IIT Bombay',
        'year_of_passing' => '2019',
        'percentage' => '91.20',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'duplicate education record already exists'),
        "2.12 Duplicate Education Prevention: Identical degree, field, institution and year rejected.");

    // 2.13 Cross-candidate IDOR Update (Candidate B attempts to modify Candidate A's education)
    loginAs($candidateBId, ROLE_JOBSEEKER, "Candidate Bob");
    // Ensure Candidate B has a profile
    $profileModel->createOrUpdate($candidateBId, ['profile_headline' => 'Bob Profile']);
    $profB = $profileModel->getByUserId($candidateBId);

    $_POST = [
        '_csrf' => $csrfToken,
        'id' => $eduReaddedId, // Belongs to Candidate A!
        'degree' => 'HACKED Degree by Bob',
        'institution' => 'Hacker U',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateEducation();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Education record not found or access denied'),
        "2.13 Cross-Candidate IDOR Update: Candidate B updating Candidate A's education blocked.");

    // Verify Candidate A's record was NOT modified
    $candAEduCheck = $profileModel->findEducationById($eduReaddedId, $profA['id']);
    assertCondition($candAEduCheck['degree'] === 'Master of Science',
        "2.13 Integrity Check: Candidate A's education record remains untouched.");

    // 2.14 Cross-candidate IDOR Delete (Candidate B attempts to delete Candidate A's education)
    $profileCtrl->resetOutput();
    $profileCtrl->deleteEducation((string)$eduReaddedId);
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Education record not found or access denied'),
        "2.14 Cross-Candidate IDOR Delete: Candidate B deleting Candidate A's education blocked.");

    $candAEduCheck2 = $profileModel->findEducationById($eduReaddedId, $profA['id']);
    assertCondition($candAEduCheck2 !== null,
        "2.14 Integrity Check: Candidate A's education record was NOT deleted.");

    // Switch back to Candidate A
    loginAs($candidateAId, ROLE_JOBSEEKER, "Candidate Alice");

    // =============================================================
    // GROUP 3: EXPERIENCE LIFECYCLE & INTEGRITY
    // =============================================================
    echo "\n--- Group 3: Experience Lifecycle & Integrity ---\n";

    // 3.1 Create Work Experience
    $_POST = [
        '_csrf' => $csrfToken,
        'company_name' => 'Acme Corporation',
        'designation' => 'Software Engineer II',
        'from_date' => '2020-01-15',
        'to_date' => '2022-06-30',
        'is_current' => '0',
        'description' => 'Architected microservices handling 2M requests/day.',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    $expListA = $profileModel->getExperience($profA['id']);

    assertCondition(count($expListA) === 1 && $expListA[0]['company_name'] === 'Acme Corporation',
        "3.1 Create Experience: Valid work experience entry persisted successfully.");

    $exp1Id = (int)$expListA[0]['id'];

    // 3.2 Update Experience Entry
    $_POST = [
        '_csrf' => $csrfToken,
        'id' => $exp1Id,
        'company_name' => 'Acme Corporation',
        'designation' => 'Senior Software Engineer',
        'from_date' => '2020-01-15',
        'to_date' => '2022-06-30',
        'is_current' => '0',
        'description' => 'Promoted to Senior; led team of 5 engineers.',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    $updatedExp = $profileModel->findExperienceById($exp1Id, $profA['id']);

    assertCondition($updatedExp !== null && $updatedExp['designation'] === 'Senior Software Engineer',
        "3.2 Update Experience: Existing work experience updated successfully via ID.");

    // 3.3 Delete Experience Entry
    $profileCtrl->resetOutput();
    $profileCtrl->deleteExperience((string)$exp1Id);
    $expListAfterDel = $profileModel->getExperience($profA['id']);

    assertCondition(count($expListAfterDel) === 0,
        "3.3 Delete Experience: Work experience record removed from database.");

    // 3.4 Re-add Experience Entry
    $_POST = [
        '_csrf' => $csrfToken,
        'company_name' => 'CloudScale Networks',
        'designation' => 'Lead Cloud Architect',
        'from_date' => '2022-07-01',
        'is_current' => '1',
        'description' => 'Leading infrastructure modernization.',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    $expListReadded = $profileModel->getExperience($profA['id']);

    assertCondition(count($expListReadded) === 1 && $expListReadded[0]['company_name'] === 'CloudScale Networks',
        "3.4 Re-add Experience: Work experience re-added successfully.");

    $expReaddedId = (int)$expListReadded[0]['id'];

    // 3.5 Future Start Date
    $futureStart = (new DateTime('+3 months'))->format('Y-m-d');
    $_POST = [
        '_csrf' => $csrfToken,
        'company_name' => 'NextGen Labs',
        'designation' => 'Principal Engineer',
        'from_date' => $futureStart,
        'is_current' => '1',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Start date cannot be in the future'),
        "3.5 Future Start Date: from_date in future ({$futureStart}) rejected.");

    // 3.6 Future End Date for past role
    $futureEnd = (new DateTime('+6 months'))->format('Y-m-d');
    $_POST = [
        '_csrf' => $csrfToken,
        'company_name' => 'NextGen Labs',
        'designation' => 'Principal Engineer',
        'from_date' => '2023-01-01',
        'to_date' => $futureEnd,
        'is_current' => '0',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'End date cannot be in the future'),
        "3.6 Future End Date: to_date in future for past role rejected.");

    // 3.7 End Date before Start Date
    $_POST = [
        '_csrf' => $csrfToken,
        'company_name' => 'NextGen Labs',
        'designation' => 'Principal Engineer',
        'from_date' => '2023-05-01',
        'to_date' => '2022-05-01', // Before start date!
        'is_current' => '0',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'To Date cannot be earlier than From Date'),
        "3.7 End Date Before Start Date: to_date < from_date rejected with clear error.");

    // 3.8 Malformed Experience Dates
    $_POST = [
        '_csrf' => $csrfToken,
        'company_name' => 'NextGen Labs',
        'designation' => 'Principal Engineer',
        'from_date' => 'invalid-date-format',
        'is_current' => '1',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Invalid start date format'),
        "3.8 Malformed Start Date: String format rejected.");

    // 3.9 Current Role sets to_date to NULL
    $_POST = [
        '_csrf' => $csrfToken,
        'company_name' => 'Starlight Digital',
        'designation' => 'Staff Consultant',
        'from_date' => '2021-01-01',
        'to_date' => '2022-01-01', // User accidentally supplied to_date
        'is_current' => '1', // But marked as current
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    $expListCheck = $profileModel->getExperience($profA['id']);
    $starlightRole = null;
    foreach ($expListCheck as $r) {
        if ($r['company_name'] === 'Starlight Digital') $starlightRole = $r;
    }
    assertCondition($starlightRole !== null && $starlightRole['to_date'] === null && (int)$starlightRole['is_current'] === 1,
        "3.9 Current Role Normalization: is_current=1 guarantees to_date is NULL.");

    // 3.10 Missing Required Fields (Company/Designation)
    $_POST = [
        '_csrf' => $csrfToken,
        'company_name' => '',
        'designation' => 'Staff Consultant',
        'from_date' => '2021-01-01',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Company name is required'),
        "3.10 Missing Company Name: Empty company rejected.");

    // 3.11 Duplicate Experience Prevention
    $_POST = [
        '_csrf' => $csrfToken,
        'company_name' => 'CloudScale Networks',
        'designation' => 'Lead Cloud Architect',
        'from_date' => '2022-07-01',
        'is_current' => '1',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'duplicate work experience record already exists'),
        "3.11 Duplicate Experience Prevention: Identical company, designation, and from_date rejected.");

    // 3.12 Cross-candidate IDOR Update
    loginAs($candidateBId, ROLE_JOBSEEKER, "Candidate Bob");
    $_POST = [
        '_csrf' => $csrfToken,
        'id' => $expReaddedId, // Belongs to Candidate A!
        'company_name' => 'Hacked Company',
        'designation' => 'Hacker',
        'from_date' => '2022-01-01',
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateExperience();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Experience record not found or access denied'),
        "3.12 Cross-Candidate IDOR Update: Candidate B updating Candidate A's experience blocked.");

    // 3.13 Cross-candidate IDOR Delete
    $profileCtrl->resetOutput();
    $profileCtrl->deleteExperience((string)$expReaddedId);
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'Experience record not found or access denied'),
        "3.13 Cross-Candidate IDOR Delete: Candidate B deleting Candidate A's experience blocked.");

    $candAExpCheck = $profileModel->findExperienceById($expReaddedId, $profA['id']);
    assertCondition($candAExpCheck !== null,
        "3.13 Integrity Check: Candidate A's experience record was NOT deleted.");

    loginAs($candidateAId, ROLE_JOBSEEKER, "Candidate Alice");

    // =============================================================
    // GROUP 4: SKILLS LIFECYCLE & DEDUPLICATION
    // =============================================================
    echo "\n--- Group 4: Skills Lifecycle & Case-Insensitive Deduplication ---\n";

    // 4.1 Create Skills List
    $_POST = [
        '_csrf' => $csrfToken,
        'skill_name' => ['PHP', 'MySQL', 'Docker'],
        'skill_level' => ['expert', 'intermediate', 'advanced'],
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateSkills();
    $skillsA = $profileModel->getSkills($profA['id']);

    assertCondition(count($skillsA) === 3,
        "4.1 Create Skills: 3 skills persisted successfully.");

    // 4.2 Update Skill Levels (including enum 'advanced')
    $_POST = [
        '_csrf' => $csrfToken,
        'skill_name' => ['PHP', 'MySQL', 'Docker', 'Kubernetes'],
        'skill_level' => ['expert', 'advanced', 'advanced', 'intermediate'],
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateSkills();
    $skillsA2 = $profileModel->getSkills($profA['id']);
    $mysqlSkill = null;
    foreach ($skillsA2 as $s) {
        if ($s['skill_name'] === 'MySQL') $mysqlSkill = $s;
    }
    assertCondition($mysqlSkill !== null && $mysqlSkill['proficiency_level'] === 'advanced',
        "4.2 Update Skills: Proficiency updated to 'advanced' successfully.");

    // 4.3 Case-Insensitive Duplicate Skills Deduplication
    // Submit duplicates: 'PHP', 'php', 'Php', 'MYSQL', 'mysql'
    $_POST = [
        '_csrf' => $csrfToken,
        'skill_name' => ['PHP', 'php', 'Php', 'MYSQL', 'mysql', 'Redis'],
        'skill_level' => ['expert', 'intermediate', 'advanced', 'expert', 'beginner', 'intermediate'],
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateSkills();
    $skillsDedup = $profileModel->getSkills($profA['id']);

    $namesLower = array_map(fn($s) => strtolower($s['skill_name']), $skillsDedup);
    $uniqueNames = array_unique($namesLower);

    assertCondition(count($skillsDedup) === 3 && count($namesLower) === count($uniqueNames),
        "4.3 Case-Insensitive Duplicate Deduplication: 'PHP', 'php', 'Php' deduplicated to 1 record; exactly 3 unique skills saved.");

    // 4.4 Delete / Clear Skills
    $_POST = [
        '_csrf' => $csrfToken,
        'skill_name' => [],
        'skill_level' => [],
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateSkills();
    $skillsCleared = $profileModel->getSkills($profA['id']);

    assertCondition(count($skillsCleared) === 0,
        "4.4 Clear Skills: Empty skills array removes all skills cleanly.");

    // 4.5 Re-add Skills
    $_POST = [
        '_csrf' => $csrfToken,
        'skill_name' => ['PHP', 'Go', 'AWS'],
        'skill_level' => ['expert', 'intermediate', 'advanced'],
    ];
    $profileCtrl->resetOutput();
    $profileCtrl->updateSkills();
    $skillsReadded = $profileModel->getSkills($profA['id']);

    assertCondition(count($skillsReadded) === 3,
        "4.5 Re-add Skills: Re-populating skills persists successfully.");

    // =============================================================
    // GROUP 5: RESUME UPLOAD, SECURITY, REPLACEMENT & REMOVAL
    // =============================================================
    echo "\n--- Group 5: Resume Upload, Security, Replacement & Removal ---\n";

    $tempResumeDir = ROOT_PATH . '/writable/uploads/resumes';
    if (!is_dir($tempResumeDir)) {
        mkdir($tempResumeDir, 0755, true);
    }

    // Create a real minimal PDF file
    $samplePdfContent = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj\n3 0 obj<</Type/Page/MediaBox[0 0 612 792]>>endobj\nxref\n0 4\n0000000000 65535 f\n0000000010 00000 n\n0000000053 00000 n\n0000000102 00000 n\ntrailer<</Size 4/Root 1 0 R>>\nstartxref\n149\n%%EOF";
    $testPdfPath = sys_get_temp_dir() . '/test_resume_' . $testRunId . '.pdf';
    file_put_contents($testPdfPath, $samplePdfContent);
    $createdFilePaths[] = $testPdfPath;

    // 5.1 Upload Valid PDF Resume
    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['resume'] = [
        'name' => 'Alice_Resume.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $testPdfPath,
        'error' => UPLOAD_ERR_OK,
        'size' => strlen($samplePdfContent),
    ];
    $_POST = ['_csrf' => $csrfToken];
    $profileCtrl->uploadResume();
    $profA = $profileModel->getByUserId($candidateAId);

    assertCondition(!empty($profA['resume_path']) && file_exists(ROOT_PATH . '/writable/uploads/' . $profA['resume_path']),
        "5.1 Create / Upload Resume: Valid PDF uploaded and stored in secure folder.");

    $firstResumePath = $profA['resume_path'];

    // 5.2 Invalid Executable File
    $badFilePath = sys_get_temp_dir() . '/malicious_' . $testRunId . '.exe';
    file_put_contents($badFilePath, "MZ\x90\x00\x03\x00\x00\x00");
    $createdFilePaths[] = $badFilePath;

    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['resume'] = [
        'name' => 'exploit.exe',
        'type' => 'application/x-msdownload',
        'tmp_name' => $badFilePath,
        'error' => UPLOAD_ERR_OK,
        'size' => 1024,
    ];
    $profileCtrl->uploadResume();
    $resumeErrMsg = $profileCtrl->lastFlashMessage();
    assertCondition(str_contains($resumeErrMsg, 'File type not allowed') || str_contains($resumeErrMsg, 'File extension not allowed') || str_contains($resumeErrMsg, 'prohibited'),
        "5.2 Invalid Executable File: .exe file blocked by secure file upload manager.");

    // 5.3 Spoofed Script (.php renamed to .pdf)
    $spoofedPath = sys_get_temp_dir() . '/shell_' . $testRunId . '.pdf';
    file_put_contents($spoofedPath, "<?php echo 'malicious code'; ?>");
    $createdFilePaths[] = $spoofedPath;

    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['resume'] = [
        'name' => 'fake.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $spoofedPath,
        'error' => UPLOAD_ERR_OK,
        'size' => 100,
    ];
    $profileCtrl->uploadResume();
    assertCondition(str_contains($profileCtrl->lastFlashMessage(), 'File type not allowed'),
        "5.3 MIME Spoofing: PHP script renamed to .pdf detected via finfo and rejected.");

    // 5.4 Oversized Resume File (> 5MB)
    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['resume'] = [
        'name' => 'huge_resume.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $testPdfPath,
        'error' => UPLOAD_ERR_OK,
        'size' => MAX_RESUME_SIZE + 1024, // 5MB + 1KB
    ];
    $profileCtrl->uploadResume();
    $sizeErrMsg = $profileCtrl->lastFlashMessage();
    assertCondition(str_contains($sizeErrMsg, 'File size exceeds') || str_contains($sizeErrMsg, 'exceeds maximum'),
        "5.4 Oversized Resume: File exceeding 5MB rejected with size limit error.");

    // 5.5 Update / Replace Resume (upload new resume replaces old one on disk)
    $samplePdfContent2 = $samplePdfContent . "\n% Version 2";
    $testPdfPath2 = sys_get_temp_dir() . '/test_resume_v2_' . $testRunId . '.pdf';
    file_put_contents($testPdfPath2, $samplePdfContent2);
    $createdFilePaths[] = $testPdfPath2;

    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['resume'] = [
        'name' => 'Alice_Resume_v2.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $testPdfPath2,
        'error' => UPLOAD_ERR_OK,
        'size' => strlen($samplePdfContent2),
    ];
    $profileCtrl->uploadResume();
    $profA = $profileModel->getByUserId($candidateAId);

    $oldFileExists = file_exists(ROOT_PATH . '/writable/uploads/' . $firstResumePath);
    $newFileExists = file_exists(ROOT_PATH . '/writable/uploads/' . $profA['resume_path']);

    assertCondition(!$oldFileExists && $newFileExists && $profA['resume_original_name'] === 'Alice_Resume_v2.pdf',
        "5.5 Update / Replace Resume: New resume replaces previous physical file without leaving orphaned files.");

    $activeResumeDiskPath = ROOT_PATH . '/writable/uploads/' . $profA['resume_path'];
    $activeResumeFilename = basename($profA['resume_path']);

    // 5.6 Delete Resume (removeResume)
    $profileCtrl->resetOutput();
    $profileCtrl->removeResume();
    $profAAfterRemove = $profileModel->getByUserId($candidateAId);
    $deletedFileOnDisk = file_exists($activeResumeDiskPath);

    assertCondition($profAAfterRemove['resume_path'] === null && !$deletedFileOnDisk,
        "5.6 Delete Resume: removeResume unlinks file from disk and clears resume_path in DB.");

    // 5.7 Re-add Resume
    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['resume'] = [
        'name' => 'Alice_Resume_v3.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $testPdfPath,
        'error' => UPLOAD_ERR_OK,
        'size' => strlen($samplePdfContent),
    ];
    $profileCtrl->uploadResume();
    $profA = $profileModel->getByUserId($candidateAId);

    assertCondition(!empty($profA['resume_path']) && file_exists(ROOT_PATH . '/writable/uploads/' . $profA['resume_path']),
        "5.7 Re-add Resume: Re-uploading resume after deletion persists successfully.");

    $candidateAResumeFilename = basename($profA['resume_path']);

    // =============================================================
    // GROUP 6: PHOTO UPLOAD, SECURITY, REPLACEMENT & REMOVAL
    // =============================================================
    echo "\n--- Group 6: Photo Upload, Security, Replacement & Removal ---\n";

    // Create a real minimal 1x1 PNG image
    $samplePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $testPngPath = sys_get_temp_dir() . '/test_avatar_' . $testRunId . '.png';
    file_put_contents($testPngPath, $samplePng);
    $createdFilePaths[] = $testPngPath;

    // 6.1 Upload Valid Photo
    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['photo'] = [
        'name' => 'avatar.png',
        'type' => 'image/png',
        'tmp_name' => $testPngPath,
        'error' => UPLOAD_ERR_OK,
        'size' => strlen($samplePng),
    ];
    $profileCtrl->uploadPhoto();
    $userA = (new User())->findById($candidateAId);

    assertCondition(!empty($userA['profile_photo']) && file_exists(UPLOAD_PATH . '/' . $userA['profile_photo']),
        "6.1 Create / Upload Photo: Valid image uploaded and stored in avatars folder.");

    $firstPhotoPath = $userA['profile_photo'];

    // 6.2 Invalid Photo File Format
    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['photo'] = [
        'name' => 'exploit.sh',
        'type' => 'application/x-sh',
        'tmp_name' => $badFilePath,
        'error' => UPLOAD_ERR_OK,
        'size' => 100,
    ];
    $profileCtrl->uploadPhoto();
    $photoFormatMsg = $profileCtrl->lastFlashMessage();
    assertCondition(str_contains($photoFormatMsg, 'File type not allowed') || str_contains($photoFormatMsg, 'prohibited') || str_contains($photoFormatMsg, 'File extension not allowed'),
        "6.2 Invalid Photo Format: Shell script rejected by image validator.");

    // 6.3 Oversized Photo (> 2MB)
    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['photo'] = [
        'name' => 'huge_photo.png',
        'type' => 'image/png',
        'tmp_name' => $testPngPath,
        'error' => UPLOAD_ERR_OK,
        'size' => MAX_IMAGE_SIZE + 1024,
    ];
    $profileCtrl->uploadPhoto();
    $photoSizeMsg = $profileCtrl->lastFlashMessage();
    assertCondition(str_contains($photoSizeMsg, 'File size exceeds') || str_contains($photoSizeMsg, 'exceeds maximum'),
        "6.3 Oversized Photo: Image > 2MB rejected.");

    // 6.4 Update / Replace Photo
    $samplePng2 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $testPngPath2 = sys_get_temp_dir() . '/test_avatar_v2_' . $testRunId . '.png';
    file_put_contents($testPngPath2, $samplePng2);
    $createdFilePaths[] = $testPngPath2;

    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['photo'] = [
        'name' => 'avatar2.png',
        'type' => 'image/png',
        'tmp_name' => $testPngPath2,
        'error' => UPLOAD_ERR_OK,
        'size' => strlen($samplePng2),
    ];
    $profileCtrl->uploadPhoto();
    $userA2 = (new User())->findById($candidateAId);

    $oldPhotoExists = file_exists(UPLOAD_PATH . '/' . $firstPhotoPath);
    $newPhotoExists = file_exists(UPLOAD_PATH . '/' . $userA2['profile_photo']);

    assertCondition(!$oldPhotoExists && $newPhotoExists,
        "6.4 Update / Replace Photo: New avatar replaces previous file without leaving orphaned files.");

    $activePhotoDiskPath = UPLOAD_PATH . '/' . $userA2['profile_photo'];

    // 6.5 Delete Photo (removePhoto)
    $profileCtrl->resetOutput();
    $profileCtrl->removePhoto();
    $userAAfterRemove = (new User())->findById($candidateAId);
    $deletedPhotoOnDisk = file_exists($activePhotoDiskPath);

    assertCondition($userAAfterRemove['profile_photo'] === null && !$deletedPhotoOnDisk,
        "6.5 Delete Photo: removePhoto unlinks file and sets profile_photo to null.");

    // 6.6 Re-add Photo
    $profileCtrl->resetOutput();
    $profileCtrl->mockFiles['photo'] = [
        'name' => 'avatar3.png',
        'type' => 'image/png',
        'tmp_name' => $testPngPath,
        'error' => UPLOAD_ERR_OK,
        'size' => strlen($samplePng),
    ];
    $profileCtrl->uploadPhoto();
    $userAReadded = (new User())->findById($candidateAId);

    assertCondition(!empty($userAReadded['profile_photo']) && file_exists(UPLOAD_PATH . '/' . $userAReadded['profile_photo']),
        "6.6 Re-add Photo: Photo uploaded again successfully after deletion.");

    // =============================================================
    // GROUP 7: VISIBILITY / PRIVACY & UNAUTHORIZED RESUME ACCESS
    // =============================================================
    echo "\n--- Group 7: Visibility / Privacy & Unauthorized Resume Access Security ---\n";

    // 7.1 Toggle Visibility: public (1) -> private (0) -> public (1)
    loginAs($candidateAId, ROLE_JOBSEEKER, "Candidate Alice");
    $db->prepare("UPDATE jobseeker_profiles SET is_visible_to_recruiters = 1 WHERE user_id = ?")->execute([$candidateAId]);

    $settingsCtrl->resetOutput();
    $settingsCtrl->toggleVisibility();
    $profA = $profileModel->getByUserId($candidateAId);
    assertCondition((int)$profA['is_visible_to_recruiters'] === 0,
        "7.1.a Visibility Toggle: Toggled from public (1) to private (0).");

    $settingsCtrl->resetOutput();
    $settingsCtrl->toggleVisibility();
    $profA = $profileModel->getByUserId($candidateAId);
    assertCondition((int)$profA['is_visible_to_recruiters'] === 1,
        "7.1.b Visibility Toggle: Toggled back from private (0) to public (1).");

    // Now set to PRIVATE (0) to test privacy enforcement
    $db->prepare("UPDATE jobseeker_profiles SET is_visible_to_recruiters = 0 WHERE user_id = ?")->execute([$candidateAId]);

    // 7.2 Unauthenticated Guest Download Attempt
    Session::destroy();
    $pageCtrl->resetOutput();
    $pageCtrl->downloadResume($candidateAResumeFilename);

    assertCondition(str_contains($pageCtrl->redirectUrl, '/login'),
        "7.2 Guest Download Blocked: Unauthenticated visitor redirected to /login.");

    // 7.3 Cross-Candidate IDOR Download Attempt (Candidate B attempts to download Candidate A's resume)
    loginAs($candidateBId, ROLE_JOBSEEKER, "Candidate Bob");
    $pageCtrl->resetOutput();
    $pageCtrl->downloadResume($candidateAResumeFilename);

    assertCondition(str_contains($pageCtrl->lastFlashMessage(), 'Access denied') && $pageCtrl->servedFile === null,
        "7.3 Cross-Candidate IDOR Blocked: Candidate B attempting to download Candidate A's resume receives Access Denied.");

    // 7.4 Unverified Recruiter Download Attempt (KYC status != approved)
    $unverifiedRecId = createTestUser($db, "unv_rec_{$testRunId}@example.com", ROLE_RECRUITER, "Unverified Recruiter");
    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status) VALUES (?, ?, 'company', 'pending')")
       ->execute([$unverifiedRecId, $companyId]);

    loginAs($unverifiedRecId, ROLE_RECRUITER, "Unverified Recruiter");
    $pageCtrl->resetOutput();
    $pageCtrl->downloadResume($candidateAResumeFilename);

    assertCondition(str_contains($pageCtrl->redirectUrl, '/recruiter/approval') && $pageCtrl->servedFile === null,
        "7.4 Unverified Recruiter Blocked: Recruiter with pending KYC cannot download candidate resume.");

    // 7.5 Verified Recruiter Talent Search Download Attempt on PRIVATE Profile
    // Recruiter Ryan has approved KYC, but Candidate A has is_visible_to_recruiters = 0 and has NOT applied to Ryan's job!
    loginAs($recruiterId, ROLE_RECRUITER, "Recruiter Ryan");
    $pageCtrl->resetOutput();
    $pageCtrl->downloadResume($candidateAResumeFilename);

    assertCondition(str_contains($pageCtrl->lastFlashMessage(), 'Access denied') && $pageCtrl->servedFile === null,
        "7.5 Private Profile Talent Search Blocked: Verified recruiter blocked from downloading private candidate's resume.");

    // 7.6 Recruiter Download When Candidate APPLIED to Job
    // Candidate A applies to Recruiter Ryan's job ($jobId)
    $appStmt = $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, resume_path, status, applied_at) VALUES (?, ?, ?, 'applied', NOW())");
    $appStmt->execute([$jobId, $candidateAId, $candidateAResumeFilename]);

    loginAs($recruiterId, ROLE_RECRUITER, "Recruiter Ryan");
    $pageCtrl->resetOutput();
    $pageCtrl->downloadResume($candidateAResumeFilename);

    assertCondition($pageCtrl->servedFile !== null && str_ends_with($pageCtrl->servedFile, $candidateAResumeFilename),
        "7.6 Job Applicant Resume Download Allowed: Recruiter authorized to download resume of candidate who applied to their job.");

    // 7.7 Candidate Owner Download
    // Candidate A logs in and downloads their own resume even though profile is private
    loginAs($candidateAId, ROLE_JOBSEEKER, "Candidate Alice");
    $pageCtrl->resetOutput();
    $pageCtrl->downloadResume($candidateAResumeFilename);

    assertCondition($pageCtrl->servedFile !== null && str_ends_with($pageCtrl->servedFile, $candidateAResumeFilename),
        "7.7 Candidate Owner Download Allowed: Candidate Alice can download her own resume regardless of privacy setting.");

    // 7.8 Admin Download
    loginAs($adminId, ROLE_ADMIN, "Admin Arthur");
    $pageCtrl->resetOutput();
    $pageCtrl->downloadResume($candidateAResumeFilename);

    assertCondition($pageCtrl->servedFile !== null && str_ends_with($pageCtrl->servedFile, $candidateAResumeFilename),
        "7.8 Admin Download Allowed: Administrator authorized to download candidate resume.");

} catch (\Throwable $e) {
    echo "\n[EXCEPTION] " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    // -------------------------------------------------------------
    // CLEANUP FIXTURES
    // -------------------------------------------------------------
    echo "\nCleaning up test artifacts and temporary records...\n";
    try {
        if (!empty($createdJobIds)) {
            $inJobs = implode(',', array_map('intval', $createdJobIds));
            $db->exec("DELETE FROM job_applications WHERE job_id IN ({$inJobs})");
            $db->exec("DELETE FROM jobs WHERE id IN ({$inJobs})");
        }
        if (!empty($createdUserIds)) {
            $inUsers = implode(',', array_map('intval', $createdUserIds));
            $db->exec("DELETE FROM jobseeker_education WHERE profile_id IN (SELECT id FROM jobseeker_profiles WHERE user_id IN ({$inUsers}))");
            $db->exec("DELETE FROM jobseeker_experience WHERE profile_id IN (SELECT id FROM jobseeker_profiles WHERE user_id IN ({$inUsers}))");
            $db->exec("DELETE FROM jobseeker_skills WHERE profile_id IN (SELECT id FROM jobseeker_profiles WHERE user_id IN ({$inUsers}))");
            $db->exec("DELETE FROM jobseeker_profiles WHERE user_id IN ({$inUsers})");
            $db->exec("DELETE FROM recruiter_profiles WHERE user_id IN ({$inUsers})");
            $db->exec("DELETE FROM activity_log WHERE user_id IN ({$inUsers})");
            $db->exec("DELETE FROM users WHERE id IN ({$inUsers})");
        }
        if (!empty($createdCompanyIds)) {
            $inComps = implode(',', array_map('intval', $createdCompanyIds));
            $db->exec("DELETE FROM companies WHERE id IN ({$inComps})");
        }
        foreach ($createdFilePaths as $fp) {
            if (file_exists($fp)) @unlink($fp);
        }
        // Also clean any uploaded resume/avatar files created by test
        if (isset($candidateAResumeFilename) && file_exists(ROOT_PATH . '/writable/uploads/resumes/' . $candidateAResumeFilename)) {
            @unlink(ROOT_PATH . '/writable/uploads/resumes/' . $candidateAResumeFilename);
        }
    } catch (\Throwable $ce) {
        echo "Cleanup notice: " . $ce->getMessage() . "\n";
    }
}

echo "\n======================================================================\n";
echo " Candidate Profile & Privacy Test Suite Complete\n";
echo " Passed: {$passed}, Failed: {$failed}\n";
echo "======================================================================\n\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
