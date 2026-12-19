<?php
/**
 * NexHire - Comprehensive Public & Authenticated Job Search E2E Test Suite
 * 
 * Verifies public and authenticated job search across:
 * - Public guest vs authenticated seeker/recruiter/admin searches
 * - Individual and combinatorial filters (keyword, category, state, district, salary, work mode, employment type, experience)
 * - Sorting modes (latest, salary_high, salary_low, invalid sort fallback)
 * - Pagination constraints & count consistency across pages
 * - Edge cases (no filters, all filters, conflicting filters, invalid IDs, nonexistent IDs, negative page, huge page, huge per_page)
 * - Technical keywords & special characters (C++, .NET, Node.js, quotes, wildcards %, _)
 * - Security & injection defense (SQL injection, XSS payloads)
 * - Lifecycle status exclusion (draft, paused, closed, expired, past-deadline, inactive company)
 * - Recruiter and company confidential data leakage prevention
 */

define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/Lang.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Validator.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Models/Category.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Application.php';
require_once dirname(__DIR__, 2) . '/app/Models/SavedJob.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/JobController.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = [];

// Subclass JobController for capturing view and JSON data during test execution
class TestSearchJobController extends JobController {
    public ?string $viewName = null;
    public ?array $viewData = null;
    public ?array $jsonResponse = null;
    public ?int $jsonStatusCode = null;

    protected function view(string $view, array $data = [], ?string $layout = 'main'): void {
        $this->viewName = $view;
        $this->viewData = $data;
    }

    protected function json(array $data, int $statusCode = 200): void {
        $this->jsonResponse = $data;
        $this->jsonStatusCode = $statusCode;
    }
}

$passed = 0;
$failed = 0;

function assertTest(string $description, bool $condition, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$description}" . ($details ? " - {$details}" : "") . "\n";
    }
}

echo "========================================================================\n";
echo " NexHire Public & Authenticated Job Search End-to-End Test Suite\n";
echo "========================================================================\n\n";

$db = getDB();
$jobModel = new Job();

// Ensure test category exists
$db->exec("INSERT IGNORE INTO job_categories (id, name, slug, is_active) VALUES (991, 'Test Search Category', 'test-search-category', 1)");

// Seed test recruiter and seeker
$recruiterEmail = 'test_search_recruiter@nexhire.com';
$seekerEmail = 'test_search_seeker@nexhire.com';

$db->prepare("DELETE FROM users WHERE email IN (?, ?)")->execute([$recruiterEmail, $seekerEmail]);
$passHash = password_hash('SearchSecure@123', PASSWORD_BCRYPT);

$db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('Search Recruiter', ?, '9888877771', ?, 'recruiter', 'active', 1, NOW(), NOW())")
   ->execute([$recruiterEmail, $passHash]);
$recruiterId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('Search Seeker', ?, '9888877772', ?, 'jobseeker', 'active', 1, NOW(), NOW())")
   ->execute([$seekerEmail, $passHash]);
$seekerId = (int)$db->lastInsertId();

// Seed active test company
$db->prepare("DELETE FROM companies WHERE slug IN ('test-active-corp', 'test-inactive-corp')")->execute();
$db->prepare("INSERT INTO companies (name, slug, is_active, status, is_verified, company_document_path, company_document_notes) VALUES ('Test Active Corp', 'test-active-corp', 1, 'active', 1, '/secure_docs/kyc_active.pdf', 'CONFIDENTIAL_NOTE_ACTIVE')")
   ->execute();
$activeCompanyId = (int)$db->lastInsertId();

// Seed inactive test company
$db->prepare("INSERT INTO companies (name, slug, is_active, status, is_verified, company_document_path, company_document_notes) VALUES ('Test Inactive Corp', 'test-inactive-corp', 0, 'inactive', 0, '/secure_docs/kyc_inactive.pdf', 'CONFIDENTIAL_NOTE_INACTIVE')")
   ->execute();
$inactiveCompanyId = (int)$db->lastInsertId();

// Seed state and district for location testing
$stateRow = $db->query("SELECT id FROM states ORDER BY id ASC LIMIT 1")->fetch();
$testStateId = $stateRow ? (int)$stateRow['id'] : 1;
$distRow = $db->query("SELECT id FROM districts WHERE state_id = {$testStateId} LIMIT 1")->fetch();
$testDistrictId = $distRow ? (int)$distRow['id'] : 1;

// Clean old test jobs
$db->prepare("DELETE FROM jobs WHERE slug LIKE 'test-search-%'")->execute();

// Insert designated test jobs representing all required lifecycle states and filter attributes
$testJobsData = [
    // 1. Eligible Active Job with C++ and .NET skills
    [
        'title' => 'Senior C++ and .NET Systems Engineer',
        'slug' => 'test-search-cpp-dotnet',
        'description' => 'Working on high-throughput C++ trading engines and .NET microservices.',
        'status' => 'active',
        'deadline' => date('Y-m-d', strtotime('+30 days')),
        'company_id' => $activeCompanyId,
        'category_id' => 991,
        'state_id' => $testStateId,
        'district_id' => $testDistrictId,
        'salary_min' => 120000.00,
        'salary_max' => 180000.00,
        'work_type' => 'remote',
        'job_type' => 'full_time',
        'experience_min' => 4.0,
        'experience_max' => 8.0,
        'skills_required' => json_encode(['C++', '.NET', 'STL', 'Multithreading']),
        'is_featured' => 1,
        'is_urgent' => 1,
    ],
    // 2. Eligible Active Job with Node.js
    [
        'title' => 'Fullstack Node.js and React Developer',
        'slug' => 'test-search-nodejs-react',
        'description' => 'Building scalable web applications using Node.js, Express, and PostgreSQL.',
        'status' => 'active',
        'deadline' => date('Y-m-d', strtotime('+45 days')),
        'company_id' => $activeCompanyId,
        'category_id' => 991,
        'state_id' => $testStateId,
        'district_id' => $testDistrictId,
        'salary_min' => 60000.00,
        'salary_max' => 95000.00,
        'work_type' => 'hybrid',
        'job_type' => 'contract',
        'experience_min' => 2.0,
        'experience_max' => 5.0,
        'skills_required' => json_encode(['Node.js', 'React', 'JavaScript']),
        'is_featured' => 0,
        'is_urgent' => 0,
    ],
    // 3. Eligible Active Job with literal percent and quotes in title
    [
        'title' => '100% Remote "Lead" Architect',
        'slug' => 'test-search-percent-quotes',
        'description' => '100% remote position for visionary software architects with _special_ talents.',
        'status' => 'active',
        'deadline' => date('Y-m-d', strtotime('+15 days')),
        'company_id' => $activeCompanyId,
        'category_id' => 991,
        'state_id' => $testStateId,
        'district_id' => $testDistrictId,
        'salary_min' => 200000.00,
        'salary_max' => 250000.00,
        'work_type' => 'remote',
        'job_type' => 'full_time',
        'experience_min' => 7.0,
        'experience_max' => 12.0,
        'skills_required' => json_encode(['Architecture', 'Cloud', '100% Remote']),
        'is_featured' => 1,
        'is_urgent' => 0,
    ],
    // 4. Ineligible: Draft Status
    [
        'title' => 'Draft Moderation Job',
        'slug' => 'test-search-ineligible-draft',
        'description' => 'This job is pending moderation review and should not be public.',
        'status' => 'draft',
        'deadline' => date('Y-m-d', strtotime('+30 days')),
        'company_id' => $activeCompanyId,
        'category_id' => 991,
        'state_id' => $testStateId,
        'district_id' => $testDistrictId,
        'salary_min' => 50000.00,
        'salary_max' => 70000.00,
        'work_type' => 'onsite',
        'job_type' => 'full_time',
        'experience_min' => 1.0,
        'experience_max' => 3.0,
        'skills_required' => json_encode(['DraftSkill']),
        'is_featured' => 0,
        'is_urgent' => 0,
    ],
    // 5. Ineligible: Paused Status
    [
        'title' => 'Paused Recruiter Job',
        'slug' => 'test-search-ineligible-paused',
        'description' => 'This job has been paused by the employer.',
        'status' => 'paused',
        'deadline' => date('Y-m-d', strtotime('+30 days')),
        'company_id' => $activeCompanyId,
        'category_id' => 991,
        'state_id' => $testStateId,
        'district_id' => $testDistrictId,
        'salary_min' => 50000.00,
        'salary_max' => 70000.00,
        'work_type' => 'onsite',
        'job_type' => 'full_time',
        'experience_min' => 1.0,
        'experience_max' => 3.0,
        'skills_required' => json_encode(['PausedSkill']),
        'is_featured' => 0,
        'is_urgent' => 0,
    ],
    // 6. Ineligible: Closed Status
    [
        'title' => 'Closed Position Job',
        'slug' => 'test-search-ineligible-closed',
        'description' => 'This job vacancy has been closed.',
        'status' => 'closed',
        'deadline' => date('Y-m-d', strtotime('+30 days')),
        'company_id' => $activeCompanyId,
        'category_id' => 991,
        'state_id' => $testStateId,
        'district_id' => $testDistrictId,
        'salary_min' => 50000.00,
        'salary_max' => 70000.00,
        'work_type' => 'onsite',
        'job_type' => 'full_time',
        'experience_min' => 1.0,
        'experience_max' => 3.0,
        'skills_required' => json_encode(['ClosedSkill']),
        'is_featured' => 0,
        'is_urgent' => 0,
    ],
    // 7. Ineligible: Expired Status
    [
        'title' => 'Expired Position Job',
        'slug' => 'test-search-ineligible-expired',
        'description' => 'This job is expired.',
        'status' => 'expired',
        'deadline' => date('Y-m-d', strtotime('-5 days')),
        'company_id' => $activeCompanyId,
        'category_id' => 991,
        'state_id' => $testStateId,
        'district_id' => $testDistrictId,
        'salary_min' => 50000.00,
        'salary_max' => 70000.00,
        'work_type' => 'onsite',
        'job_type' => 'full_time',
        'experience_min' => 1.0,
        'experience_max' => 3.0,
        'skills_required' => json_encode(['ExpiredSkill']),
        'is_featured' => 0,
        'is_urgent' => 0,
    ],
    // 8. Ineligible: Status is active BUT deadline is in the past (Past-deadline job)
    [
        'title' => 'Active Status Past-Deadline Job',
        'slug' => 'test-search-ineligible-past-deadline',
        'description' => 'Job has status active but deadline was 3 days ago.',
        'status' => 'active',
        'deadline' => date('Y-m-d', strtotime('-3 days')),
        'company_id' => $activeCompanyId,
        'category_id' => 991,
        'state_id' => $testStateId,
        'district_id' => $testDistrictId,
        'salary_min' => 50000.00,
        'salary_max' => 70000.00,
        'work_type' => 'onsite',
        'job_type' => 'full_time',
        'experience_min' => 1.0,
        'experience_max' => 3.0,
        'skills_required' => json_encode(['PastDeadlineSkill']),
        'is_featured' => 0,
        'is_urgent' => 0,
    ],
    // 9. Ineligible: Active job belonging to an INACTIVE company
    [
        'title' => 'Active Job Inactive Company',
        'slug' => 'test-search-ineligible-inactive-company',
        'description' => 'Company is inactive so this job must not be visible.',
        'status' => 'active',
        'deadline' => date('Y-m-d', strtotime('+30 days')),
        'company_id' => $inactiveCompanyId,
        'category_id' => 991,
        'state_id' => $testStateId,
        'district_id' => $testDistrictId,
        'salary_min' => 50000.00,
        'salary_max' => 70000.00,
        'work_type' => 'onsite',
        'job_type' => 'full_time',
        'experience_min' => 1.0,
        'experience_max' => 3.0,
        'skills_required' => json_encode(['InactiveCompanySkill']),
        'is_featured' => 0,
        'is_urgent' => 0,
    ]
];

$stmtInsert = $db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, status, deadline, state_id, district_id, salary_min, salary_max, work_type, job_type, experience_min, experience_max, skills_required, is_featured, is_urgent, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");

$seededJobIds = [];
foreach ($testJobsData as $jobItem) {
    $stmtInsert->execute([
        $recruiterId,
        $jobItem['company_id'],
        $jobItem['category_id'],
        $jobItem['title'],
        $jobItem['slug'],
        $jobItem['description'],
        $jobItem['status'],
        $jobItem['deadline'],
        $jobItem['state_id'],
        $jobItem['district_id'],
        $jobItem['salary_min'],
        $jobItem['salary_max'],
        $jobItem['work_type'],
        $jobItem['job_type'],
        $jobItem['experience_min'],
        $jobItem['experience_max'],
        $jobItem['skills_required'],
        $jobItem['is_featured'],
        $jobItem['is_urgent'],
    ]);
    $seededJobIds[$jobItem['slug']] = (int)$db->lastInsertId();
}

// Seed application and saved job for authenticated seeker testing
$db->prepare("DELETE FROM job_applications WHERE jobseeker_id = ?")->execute([$seekerId]);
$db->prepare("DELETE FROM saved_jobs WHERE jobseeker_id = ?")->execute([$seekerId]);

$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'applied', NOW())")
   ->execute([$seededJobIds['test-search-cpp-dotnet'], $seekerId]);
$db->prepare("INSERT INTO saved_jobs (job_id, jobseeker_id, saved_at) VALUES (?, ?, NOW())")
   ->execute([$seededJobIds['test-search-nodejs-react'], $seekerId]);

try {

    // ========================================================================
    // SECTION 1: Public vs. Authenticated Job Search
    // ========================================================================
    echo "\n--- Section 1: Public vs. Authenticated Job Search ---\n";

    // 1.1 Public Guest Search
    $_SESSION = [];
    $_GET = ['search' => 'C++'];
    $ctrl = new TestSearchJobController();
    $ctrl->index();
    assertTest("1.1 Public Guest: Executes search and renders jobs.search view",
        $ctrl->viewName === 'jobs.search' && !empty($ctrl->viewData['jobs']['data']));
    assertTest("1.2 Public Guest: appliedJobIds and savedJobIds arrays are empty for guests",
        empty($ctrl->viewData['appliedJobIds']) && empty($ctrl->viewData['savedJobIds']));

    // 1.3 Authenticated Seeker Search
    $_SESSION = [];
    $stmtUser = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmtUser->execute([$seekerId]);
    $seekerUser = $stmtUser->fetch();
    Session::login($seekerUser);

    $_GET = ['search' => 'test-search'];
    $ctrl = new TestSearchJobController();
    $ctrl->index();
    assertTest("1.3 Authenticated Seeker: Executes search without errors",
        $ctrl->viewName === 'jobs.search' && !empty($ctrl->viewData['jobs']['data']));
    assertTest("1.4 Authenticated Seeker: Applied job ID is correctly populated in view data",
        in_array($seededJobIds['test-search-cpp-dotnet'], $ctrl->viewData['appliedJobIds']));
    assertTest("1.5 Authenticated Seeker: Saved job ID is correctly populated in view data",
        in_array($seededJobIds['test-search-nodejs-react'], $ctrl->viewData['savedJobIds']));

    // 1.6 Authenticated Recruiter Search
    $_SESSION = [];
    $stmtUser->execute([$recruiterId]);
    $recruiterUser = $stmtUser->fetch();
    Session::login($recruiterUser);

    $_GET = ['search' => 'Node.js'];
    $ctrl = new TestSearchJobController();
    $ctrl->index();
    assertTest("1.6 Authenticated Recruiter: Can search public jobs seamlessly",
        $ctrl->viewName === 'jobs.search' && !empty($ctrl->viewData['jobs']['data']));

    // Reset session to public guest
    $_SESSION = [];


    // ========================================================================
    // SECTION 2: Individual and Combinatorial Filters
    // ========================================================================
    echo "\n--- Section 2: Individual and Combinatorial Filters ---\n";

    // 2.1 Keyword alone
    $resKeyword = $jobModel->getActiveJobs(1, 10, ['search' => 'Node.js']);
    $slugsKeyword = array_column($resKeyword['data'], 'slug');
    assertTest("2.1 Keyword alone ('Node.js'): Returns matching Node.js job",
        in_array('test-search-nodejs-react', $slugsKeyword));

    // 2.2 Category alone
    $resCat = $jobModel->getActiveJobs(1, 10, ['category_id' => 991]);
    $slugsCat = array_column($resCat['data'], 'slug');
    assertTest("2.2 Category alone: Matches jobs in category 991",
        in_array('test-search-cpp-dotnet', $slugsCat) && in_array('test-search-nodejs-react', $slugsCat));

    // 2.3 State alone
    $resState = $jobModel->getActiveJobs(1, 10, ['state_id' => $testStateId]);
    assertTest("2.3 State alone: Matches jobs in state",
        $resState['total'] > 0);

    // 2.4 District alone
    $resDist = $jobModel->getActiveJobs(1, 10, ['district_id' => $testDistrictId]);
    assertTest("2.4 District alone: Matches jobs in district",
        $resDist['total'] > 0);

    // 2.5 Salary filter (salary_min = 150000)
    $resSal = $jobModel->getActiveJobs(1, 10, ['category_id' => 991, 'salary_min' => 150000]);
    $slugsSal = array_column($resSal['data'], 'slug');
    assertTest("2.5 Salary filter: Returns jobs with salary_max >= 150000",
        in_array('test-search-cpp-dotnet', $slugsSal) && !in_array('test-search-nodejs-react', $slugsSal));

    // 2.6 Work mode alone (remote)
    $resRemote = $jobModel->getActiveJobs(1, 10, ['category_id' => 991, 'work_type' => 'remote']);
    $slugsRemote = array_column($resRemote['data'], 'slug');
    assertTest("2.6 Work mode (remote): Returns remote jobs",
        in_array('test-search-cpp-dotnet', $slugsRemote) && !in_array('test-search-nodejs-react', $slugsRemote));

    // 2.7 Work mode alias (work_mode in Controller)
    $_GET = ['work_mode' => 'hybrid', 'category_id' => 991];
    $ctrl = new TestSearchJobController();
    $ctrl->index();
    $slugsAliasWM = array_column($ctrl->viewData['jobs']['data'], 'slug');
    assertTest("2.7 Work mode alias ('work_mode'): Correctly routes to work_type filter in controller",
        in_array('test-search-nodejs-react', $slugsAliasWM) && !in_array('test-search-cpp-dotnet', $slugsAliasWM));

    // 2.8 Employment type alone (contract)
    $resContract = $jobModel->getActiveJobs(1, 10, ['category_id' => 991, 'job_type' => 'contract']);
    $slugsContract = array_column($resContract['data'], 'slug');
    assertTest("2.8 Employment type (contract): Returns contract jobs",
        in_array('test-search-nodejs-react', $slugsContract) && !in_array('test-search-cpp-dotnet', $slugsContract));

    // 2.9 Employment type alias (employment_type in Controller)
    $_GET = ['employment_type' => 'full_time', 'category_id' => 991];
    $ctrl = new TestSearchJobController();
    $ctrl->index();
    $slugsAliasET = array_column($ctrl->viewData['jobs']['data'], 'slug');
    assertTest("2.9 Employment type alias ('employment_type'): Correctly routes to job_type filter in controller",
        in_array('test-search-cpp-dotnet', $slugsAliasET) && !in_array('test-search-nodejs-react', $slugsAliasET));

    // 2.10 Experience alone (experience_max = 5)
    $resExp = $jobModel->getActiveJobs(1, 10, ['category_id' => 991, 'experience_max' => 5]);
    $slugsExp = array_column($resExp['data'], 'slug');
    assertTest("2.10 Experience filter: Returns jobs with experience_min <= 5",
        in_array('test-search-nodejs-react', $slugsExp));

    // 2.11 Combinations of 3 filters: keyword + category + work_mode
    $resCombo3 = $jobModel->getActiveJobs(1, 10, [
        'search' => 'C++',
        'category_id' => 991,
        'work_type' => 'remote'
    ]);
    $slugsCombo3 = array_column($resCombo3['data'], 'slug');
    assertTest("2.11 Combination of 3 filters (keyword + category + work_type): Matches exact job",
        in_array('test-search-cpp-dotnet', $slugsCombo3) && count($slugsCombo3) >= 1);

    // 2.12 Combination of ALL filters simultaneously
    $resAllFilters = $jobModel->getActiveJobs(1, 10, [
        'search' => 'Node.js',
        'category_id' => 991,
        'state_id' => $testStateId,
        'district_id' => $testDistrictId,
        'work_type' => 'hybrid',
        'job_type' => 'contract',
        'salary_min' => 50000,
        'experience_max' => 5,
        'sort' => 'latest'
    ]);
    $slugsAll = array_column($resAllFilters['data'], 'slug');
    assertTest("2.12 Combination of ALL filters simultaneously: Accurately isolates single matching job",
        in_array('test-search-nodejs-react', $slugsAll) && count($slugsAll) === 1);


    // ========================================================================
    // SECTION 3: Sorting Options
    // ========================================================================
    echo "\n--- Section 3: Sorting Options ---\n";

    // 3.1 Sort latest
    $resSortLatest = $jobModel->getActiveJobs(1, 10, ['category_id' => 991, 'sort' => 'latest']);
    $firstJobLatest = $resSortLatest['data'][0] ?? null;
    assertTest("3.1 Sort 'latest': Returns featured job first",
        $firstJobLatest && (bool)$firstJobLatest['is_featured'] === true);

    // 3.2 Sort salary_high
    $resSortHigh = $jobModel->getActiveJobs(1, 10, ['category_id' => 991, 'sort' => 'salary_high']);
    $salariesDesc = array_column($resSortHigh['data'], 'salary_max');
    $isSortedDesc = true;
    for ($i = 0; $i < count($salariesDesc) - 1; $i++) {
        if ((float)$salariesDesc[$i] < (float)$salariesDesc[$i + 1]) {
            $isSortedDesc = false;
            break;
        }
    }
    assertTest("3.2 Sort 'salary_high': Returns jobs sorted by salary_max descending",
        $isSortedDesc && !empty($salariesDesc));

    // 3.3 Sort salary_low
    $resSortLow = $jobModel->getActiveJobs(1, 10, ['category_id' => 991, 'sort' => 'salary_low']);
    $salariesAsc = array_column($resSortLow['data'], 'salary_min');
    $isSortedAsc = true;
    for ($i = 0; $i < count($salariesAsc) - 1; $i++) {
        if ((float)$salariesAsc[$i] > (float)$salariesAsc[$i + 1]) {
            $isSortedAsc = false;
            break;
        }
    }
    assertTest("3.3 Sort 'salary_low': Returns jobs sorted by salary_min ascending",
        $isSortedAsc && !empty($salariesAsc));

    // 3.4 Invalid sort parameter
    $resSortInvalid = $jobModel->getActiveJobs(1, 10, ['category_id' => 991, 'sort' => "hack_sort' OR 1=1"]);
    assertTest("3.4 Invalid sort parameter: Falls back safely to default latest sorting without error",
        $resSortInvalid['total'] > 0);


    // ========================================================================
    // SECTION 4: Pagination Constraints & Count Consistency
    // ========================================================================
    echo "\n--- Section 4: Pagination Constraints & Count Consistency ---\n";

    // 4.1 Regular Pagination Page 1 vs Page 2
    $page1 = $jobModel->getActiveJobs(1, 2, ['category_id' => 991]);
    $page2 = $jobModel->getActiveJobs(2, 2, ['category_id' => 991]);
    $idsPage1 = array_column($page1['data'], 'id');
    $idsPage2 = array_column($page2['data'], 'id');
    $hasOverlap = !empty(array_intersect($idsPage1, $idsPage2));
    assertTest("4.1 Pagination: Page 1 and Page 2 contain mutually exclusive jobs",
        !$hasOverlap && count($idsPage1) === 2 && count($idsPage2) >= 1);

    // 4.2 Count Consistency Across All Pages
    $totalReported = $page1['total'];
    $allCollectedIds = [];
    $perPageTest = 2;
    $totalPages = $page1['total_pages'];
    for ($p = 1; $p <= $totalPages; $p++) {
        $pRes = $jobModel->getActiveJobs($p, $perPageTest, ['category_id' => 991]);
        assertTest("4.2.{$p} Consistency: Page {$p} reports exact same total ({$totalReported})",
            $pRes['total'] === $totalReported);
        foreach ($pRes['data'] as $r) {
            $allCollectedIds[] = $r['id'];
        }
    }
    assertTest("4.3 Cumulative Page Sum: Sum of items across all pages equals total",
        count($allCollectedIds) === $totalReported);

    // 4.4 Negative page number
    $pageNeg = $jobModel->getActiveJobs(-5, 10, ['category_id' => 991]);
    assertTest("4.4 Negative page number (-5): Clamped safely to page 1",
        $pageNeg['current_page'] === 1 && !empty($pageNeg['data']));

    // 4.5 Huge page number
    $pageHuge = $jobModel->getActiveJobs(999999, 10, ['category_id' => 991]);
    assertTest("4.5 Huge page number (999999): Returns empty data array with preserved total and has_prev=true",
        empty($pageHuge['data']) && $pageHuge['total'] === $totalReported && $pageHuge['has_prev'] === true && $pageHuge['has_next'] === false);

    // 4.6 Extreme limit (per_page = 1000000)
    $pageExtremeLimit = $jobModel->getActiveJobs(1, 1000000, ['category_id' => 991]);
    assertTest("4.6 Extreme limit (1000000): Clamped safely to maximum 100",
        $pageExtremeLimit['per_page'] === 100);

    // 4.7 Negative limit (per_page = -10)
    $pageNegLimit = $jobModel->getActiveJobs(1, -10, ['category_id' => 991]);
    assertTest("4.7 Negative limit (-10): Clamped safely to minimum 1",
        $pageNegLimit['per_page'] === 1);


    // ========================================================================
    // SECTION 5: Edge Cases, Special Characters & Injections
    // ========================================================================
    echo "\n--- Section 5: Edge Cases, Special Characters & Injections ---\n";

    // 5.1 No filters
    $resNoFilters = $jobModel->getActiveJobs(1, 10, []);
    assertTest("5.1 No filters: Returns all active jobs cleanly",
        $resNoFilters['total'] >= 3 && count($resNoFilters['data']) > 0);

    // 5.2 Conflicting filters (Remote + Impossible Salary)
    $resConflict = $jobModel->getActiveJobs(1, 10, [
        'category_id' => 991,
        'state_id' => 1,
        'salary_min' => 999999999 // 99 Crore
    ]);
    assertTest("5.2 Conflicting filters: Cleanly returns 0 results without errors",
        $resConflict['total'] === 0 && empty($resConflict['data']));

    // 5.3 Invalid IDs ('abc', negative)
    $resInvalidCat = $jobModel->getActiveJobs(1, 10, ['category_id' => 'invalid_abc']);
    assertTest("5.3 Invalid non-numeric category ID: Cleanly returns 0 results without SQL error",
        $resInvalidCat['total'] === 0);

    $resInvalidState = $jobModel->getActiveJobs(1, 10, ['state_id' => 'state_malicious']);
    assertTest("5.4 Invalid non-numeric state ID: Cleanly returns 0 results without SQL error",
        $resInvalidState['total'] === 0);

    // 5.5 Nonexistent IDs
    $resNonexistentCat = $jobModel->getActiveJobs(1, 10, ['category_id' => 888888]);
    assertTest("5.5 Nonexistent category ID (888888): Cleanly returns 0 results",
        $resNonexistentCat['total'] === 0);

    // 5.6 Special characters: C++
    $resCpp = $jobModel->getActiveJobs(1, 10, ['search' => 'C++']);
    $slugsCpp = array_column($resCpp['data'], 'slug');
    assertTest("5.6 Technical keyword 'C++': Successfully matches C++ systems engineer",
        in_array('test-search-cpp-dotnet', $slugsCpp));

    // 5.7 Technical keyword: .NET
    $resDotNet = $jobModel->getActiveJobs(1, 10, ['search' => '.NET']);
    $slugsDotNet = array_column($resDotNet['data'], 'slug');
    assertTest("5.7 Technical keyword '.NET': Successfully matches .NET job",
        in_array('test-search-cpp-dotnet', $slugsDotNet));

    // 5.8 Technical keyword: Node.js
    $resNode = $jobModel->getActiveJobs(1, 10, ['search' => 'Node.js']);
    $slugsNode = array_column($resNode['data'], 'slug');
    assertTest("5.8 Technical keyword 'Node.js': Successfully matches Node.js job",
        in_array('test-search-nodejs-react', $slugsNode));

    // 5.9 Quotes in search ("Lead")
    $resQuotes = $jobModel->getActiveJobs(1, 10, ['search' => '"Lead"']);
    $slugsQuotes = array_column($resQuotes['data'], 'slug');
    assertTest("5.9 Double quotes in search: Accurately finds job with quoted title",
        in_array('test-search-percent-quotes', $slugsQuotes));

    // 5.10 Dangling/unclosed quotes
    $resUnclosed = $jobModel->getActiveJobs(1, 10, ['search' => 'Lead" Architect']);
    assertTest("5.10 Dangling quote syntax: Safely executes without boolean fulltext syntax crash",
        $resUnclosed['total'] >= 1);

    // 5.11 Wildcard character '_' (Literal underscore vs wildcard)
    $resUnderscore = $jobModel->getActiveJobs(1, 10, ['search' => '_special_']);
    $slugsUnder = array_column($resUnderscore['data'], 'slug');
    assertTest("5.11 Wildcard character '_' in query: Matches literal '_special_' without matching entire table",
        in_array('test-search-percent-quotes', $slugsUnder) && $resUnderscore['total'] < 10);

    // 5.12 Wildcard character '%' (Literal percent)
    $resPercent = $jobModel->getActiveJobs(1, 10, ['search' => '100%']);
    $slugsPercent = array_column($resPercent['data'], 'slug');
    assertTest("5.12 Wildcard character '%' in query: Matches literal '100%' without wildcard blowout",
        in_array('test-search-percent-quotes', $slugsPercent));

    // 5.13 SQL Injection Payload in Search
    $resSqli1 = $jobModel->getActiveJobs(1, 10, ['search' => "' OR '1'='1' -- "]);
    assertTest("5.13 SQL Injection payload in search: Completely neutralized via prepared statement",
        $resSqli1['total'] === 0);

    $resSqli2 = $jobModel->getActiveJobs(1, 10, ['search' => '"; DROP TABLE jobs; -- ']);
    assertTest("5.14 SQL Injection drop table payload: Completely neutralized via prepared statement",
        $resSqli2['total'] === 0);

    // 5.15 XSS Payload in Search Input
    $xssPayload = "<script>alert('xss_search')</script>";
    $_GET = ['search' => $xssPayload];
    $ctrl = new TestSearchJobController();
    $ctrl->index();
    assertTest("5.15 XSS Payload in search: Handled safely and clean view data returned",
        $ctrl->viewName === 'jobs.search' && is_array($ctrl->viewData['jobs']));


    // ========================================================================
    // SECTION 6: Ineligible Job Lifecycle Status Exclusion
    // ========================================================================
    echo "\n--- Section 6: Ineligible Job Lifecycle Status Exclusion ---\n";

    // Query all active jobs in category 991
    $resAllCat = $jobModel->getActiveJobs(1, 100, ['category_id' => 991]);
    $allCatSlugs = array_column($resAllCat['data'], 'slug');

    assertTest("6.1 Draft jobs are strictly excluded from public search",
        !in_array('test-search-ineligible-draft', $allCatSlugs));

    assertTest("6.2 Paused jobs are strictly excluded from public search",
        !in_array('test-search-ineligible-paused', $allCatSlugs));

    assertTest("6.3 Closed jobs are strictly excluded from public search",
        !in_array('test-search-ineligible-closed', $allCatSlugs));

    assertTest("6.4 Expired status jobs are strictly excluded from public search",
        !in_array('test-search-ineligible-expired', $allCatSlugs));

    assertTest("6.5 Past-deadline jobs (active status but deadline passed) are strictly excluded",
        !in_array('test-search-ineligible-past-deadline', $allCatSlugs));

    assertTest("6.6 Jobs belonging to INACTIVE companies are strictly excluded from public search",
        !in_array('test-search-ineligible-inactive-company', $allCatSlugs));

    assertTest("6.7 Eligible active jobs appear successfully",
        in_array('test-search-cpp-dotnet', $allCatSlugs) &&
        in_array('test-search-nodejs-react', $allCatSlugs) &&
        in_array('test-search-percent-quotes', $allCatSlugs));


    // ========================================================================
    // SECTION 7: Privacy & Confidential Data Leakage Prevention
    // ========================================================================
    echo "\n--- Section 7: Privacy & Confidential Data Leakage Prevention ---\n";

    $forbiddenColumns = [
        'password_hash',
        'two_factor_secret',
        'two_factor_backup_codes',
        'remember_token',
        'session_version',
        'email',
        'mobile',
        'whatsapp_number',
        'company_document_path',
        'company_document_notes',
        'resolution_notes',
        'admin_reply'
    ];

    $leakedKeys = [];
    foreach ($resAllCat['data'] as $jobRow) {
        foreach ($forbiddenColumns as $col) {
            if (array_key_exists($col, $jobRow)) {
                $leakedKeys[] = $col;
            }
        }
    }
    $leakedKeys = array_unique($leakedKeys);
    assertTest("7.1 Confidential Recruiter/Company attributes are NEVER leaked in search results",
        empty($leakedKeys),
        "Leaked keys: " . implode(', ', $leakedKeys));

    // Verify API Search Compact Format as well
    $_GET = ['q' => 'C++', 'compact' => '1'];
    $apiCtrl = new TestSearchJobController();
    $apiCtrl->apiSearch();
    assertTest("7.2 API Search: Returns valid JSON response",
        $apiCtrl->jsonStatusCode === 200 && is_array($apiCtrl->jsonResponse));
    $apiJobs = $apiCtrl->jsonResponse['jobs'] ?? [];
    $apiLeaked = [];
    foreach ($apiJobs as $aj) {
        foreach ($forbiddenColumns as $col) {
            if (array_key_exists($col, $aj)) {
                $apiLeaked[] = $col;
            }
        }
    }
    assertTest("7.3 API Search: Pruned compact attributes contain zero confidential fields",
        empty($apiLeaked));

} finally {
    // ========================================================================
    // CLEANUP
    // ========================================================================
    $db->prepare("DELETE FROM job_applications WHERE jobseeker_id = ?")->execute([$seekerId]);
    $db->prepare("DELETE FROM saved_jobs WHERE jobseeker_id = ?")->execute([$seekerId]);
    $db->prepare("DELETE FROM jobs WHERE slug LIKE 'test-search-%'")->execute();
    $db->prepare("DELETE FROM companies WHERE slug IN ('test-active-corp', 'test-inactive-corp')")->execute();
    $db->prepare("DELETE FROM users WHERE email IN (?, ?)")->execute([$recruiterEmail, $seekerEmail]);
    $db->exec("DELETE FROM job_categories WHERE id = 991");
}

echo "\n========================================================================\n";
echo " Test Results: Passed: {$passed}, Failed: {$failed}\n";
echo "========================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
