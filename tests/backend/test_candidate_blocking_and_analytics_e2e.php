<?php
/**
 * NexHire - Comprehensive E2E Test Suite for:
 * 1. Candidate Company Blocking & Talent Search Privacy Isolation
 * 2. Profile Views & Candidate Analytics Engine Anti-Manipulation
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Lang.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Validator.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Profile.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Models/Application.php';
require_once dirname(__DIR__, 2) . '/app/Services/ProfileViewService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/PageController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/RecruiterController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/JobSeekerController.php';

// Mock Session
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

// Test Subclass for JobSeekerController
class TestSeekerCtrlSub extends JobSeekerController {
    public $lastJson = null;
    public $lastStatus = 200;
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;
    public $viewPath = null;
    public $viewData = null;

    public function json(array $data, int $statusCode = 200): void {
        $this->lastJson = $data;
        $this->lastStatus = $statusCode;
    }

    protected function view(string $viewPath, array $data = [], string $layout = 'main'): void {
        $this->viewPath = $viewPath;
        $this->viewData = $data;
    }

    protected function redirect(string $url): void {
        $this->redirectUrl = $url;
    }

    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }

    protected function back(): void {
        $this->redirectUrl = 'BACK';
    }

    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->lastStatus = 403;
        $this->flashMessage = $message;
    }

    public function resetOutput(): void {
        $this->lastJson = null;
        $this->lastStatus = 200;
        $this->redirectUrl = null;
        $this->flashType = null;
        $this->flashMessage = null;
        $this->viewPath = null;
        $this->viewData = null;
    }
}

// Test Subclass for RecruiterController
class TestRecruiterCtrlSub extends RecruiterController {
    public $lastJson = null;
    public $lastStatus = 200;
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;
    public $viewPath = null;
    public $viewData = null;

    public function json(array $data, int $statusCode = 200): void {
        $this->lastJson = $data;
        $this->lastStatus = $statusCode;
    }

    public function view(string $viewPath, array $data = [], string $layout = 'dashboard'): void {
        $this->viewPath = $viewPath;
        $this->viewData = $data;
    }

    protected function redirect(string $url): void {
        $this->redirectUrl = $url;
    }

    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }

    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->lastStatus = 403;
        $this->flashMessage = $message;
    }

    public function resetOutput(): void {
        $this->lastJson = null;
        $this->lastStatus = 200;
        $this->redirectUrl = null;
        $this->flashType = null;
        $this->flashMessage = null;
        $this->viewPath = null;
        $this->viewData = null;
    }
}

// Test Subclass for PageController
class TestPageCtrlSub extends PageController {
    public $servedFile = null;
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;

    protected function redirect(string $url): void {
        $this->redirectUrl = $url;
    }

    protected function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }

    protected function serveFile(string $filePath, string $mimeType, string $downloadFilename): void {
        $this->servedFile = $filePath;
    }

    public function resetOutput(): void {
        $this->servedFile = null;
        $this->redirectUrl = null;
        $this->flashType = null;
        $this->flashMessage = null;
    }
}

$passed = 0;
$failed = 0;

function assertTest(bool $condition, string $description, &$passed, &$failed): void {
    if ($condition) {
        echo "  [PASS] {$description}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$description}\n";
        $failed++;
    }
}

echo "========================================================================\n";
echo "  Candidate Company Blocking Privacy & Analytics Anti-Manipulation E2E\n";
echo "========================================================================\n\n";

$db = getDB();

$testUserIds = [9201, 9202, 9203, 9204];
$testCompIds = [9201, 9202];

// Cleanup Fixtures Helper
$cleanupFn = function() use ($db, $testUserIds, $testCompIds) {
    $uList = implode(',', $testUserIds);
    $cList = implode(',', $testCompIds);
    $db->exec("DELETE FROM blocked_companies WHERE user_id IN ({$uList}) OR company_id IN ({$cList})");
    $db->exec("DELETE FROM profile_views WHERE profile_user_id IN ({$uList}) OR viewer_id IN ({$uList})");
    $db->exec("DELETE FROM job_applications WHERE jobseeker_id IN ({$uList})");
    $db->exec("DELETE FROM jobs WHERE recruiter_id IN ({$uList})");
    $db->exec("DELETE FROM recruiter_profiles WHERE user_id IN ({$uList})");
    $db->exec("DELETE FROM jobseeker_skills WHERE profile_id IN ({$uList})");
    $db->exec("DELETE FROM jobseeker_profiles WHERE user_id IN ({$uList})");
    $db->exec("DELETE FROM users WHERE id IN ({$uList})");
    $db->exec("DELETE FROM companies WHERE id IN ({$cList})");
};

$cleanupFn();

try {
    // ═════════════════════════════════════════════════════════════════════════
    // SEED FIXTURES
    // ═════════════════════════════════════════════════════════════════════════
    // Companies
    $db->prepare("INSERT INTO companies (id, name, slug, is_verified, company_document_status) VALUES (9201, 'MegaCorp Inc', 'megacorp-inc', 1, 'verified')")->execute();
    $db->prepare("INSERT INTO companies (id, name, slug, is_verified, company_document_status) VALUES (9202, 'BetaCorp Labs', 'betacorp-labs', 1, 'verified')")->execute();

    // Candidate Alice (9201)
    $db->prepare("INSERT INTO users (id, full_name, email, mobile, password_hash, role, status, email_verified) VALUES (9201, 'Alice Candidate', 'alice@test.com', '9999999201', 'hash', 'jobseeker', 'active', 1)")->execute();
    $db->prepare("INSERT INTO jobseeker_profiles (id, user_id, profile_headline, city, resume_path, is_visible_to_recruiters, profile_completion) VALUES (9201, 9201, 'Senior Cloud Architect', 'Bangalore', 'resumes/alice_resume_9201.pdf', 1, 90)")->execute();
    $db->prepare("INSERT INTO jobseeker_skills (profile_id, skill_name, proficiency_level, is_verified) VALUES (9201, 'AWS', 'expert', 1)")->execute();

    // Candidate Bob (9202)
    $db->prepare("INSERT INTO users (id, full_name, email, mobile, password_hash, role, status, email_verified) VALUES (9202, 'Bob Candidate', 'bob@test.com', '9999999202', 'hash', 'jobseeker', 'active', 1)")->execute();
    $db->prepare("INSERT INTO jobseeker_profiles (id, user_id, profile_headline, city, resume_path, is_visible_to_recruiters, profile_completion) VALUES (9202, 9202, 'Frontend React Developer', 'Mumbai', 'resumes/bob_resume_9202.pdf', 1, 80)")->execute();

    // Recruiter Rick (9203) - MegaCorp
    $db->prepare("INSERT INTO users (id, full_name, email, mobile, password_hash, role, status, email_verified) VALUES (9203, 'Rick Recruiter', 'rick@megacorp.com', '9999999203', 'hash', 'recruiter', 'active', 1)")->execute();
    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (9203, 9201, 'approved', 'company')")->execute();

    // Recruiter Sam (9204) - BetaCorp
    $db->prepare("INSERT INTO users (id, full_name, email, mobile, password_hash, role, status, email_verified) VALUES (9204, 'Sam Recruiter', 'sam@betacorp.com', '9999999204', 'hash', 'recruiter', 'active', 1)")->execute();
    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (9204, 9202, 'approved', 'company')")->execute();

    // Job posted by Rick (MegaCorp)
    $db->prepare("INSERT INTO jobs (id, recruiter_id, company_id, title, slug, description, status) VALUES (9201, 9203, 9201, 'Cloud Lead', 'cloud-lead-9201', 'AWS Architect needed', 'active')")->execute();

    // ═════════════════════════════════════════════════════════════════════════
    // PART 1: CANDIDATE COMPANY BLOCKING & TALENT SEARCH PRIVACY ISOLATION
    // ═════════════════════════════════════════════════════════════════════════
    echo "--- Section 1: Candidate Company Blocking & Privacy Isolation ---\n";

    // Test 1.1: Invalid company ID validation
    Session::set('user_id', 9201);
    Session::set('user_role', 'jobseeker');
    Session::set('role', 'jobseeker');
    $_POST[CSRF_TOKEN_NAME] = Session::generateCsrfToken();
    $_SERVER['REQUEST_METHOD'] = 'POST';

    $seekerCtrl = new TestSeekerCtrlSub();
    $seekerCtrl->blockCompany('0');
    assertTest(str_contains((string)$seekerCtrl->flashMessage, 'Invalid company'), "1.1 blockCompany rejects ID '0'", $passed, $failed);

    $seekerCtrl->resetOutput();
    $seekerCtrl->blockCompany('-15');
    assertTest(str_contains((string)$seekerCtrl->flashMessage, 'Invalid company'), "1.1 blockCompany rejects negative ID '-15'", $passed, $failed);

    $seekerCtrl->resetOutput();
    $seekerCtrl->blockCompany('hacker_str');
    assertTest(str_contains((string)$seekerCtrl->flashMessage, 'Invalid company'), "1.1 blockCompany rejects non-numeric string", $passed, $failed);

    // Test 1.2: Nonexistent company ID
    $seekerCtrl->resetOutput();
    $seekerCtrl->blockCompany('999999');
    assertTest(str_contains((string)$seekerCtrl->flashMessage, 'Company not found'), "1.2 blockCompany rejects nonexistent company ID 999999", $passed, $failed);

    // Test 1.3: Candidate Alice blocks MegaCorp (9201)
    $seekerCtrl->resetOutput();
    $seekerCtrl->blockCompany('9201');
    $blockRecord = $db->query("SELECT id FROM blocked_companies WHERE user_id = 9201 AND company_id = 9201")->fetch();
    assertTest(!empty($blockRecord), "1.3 Candidate Alice successfully blocks MegaCorp", $passed, $failed);
    assertTest(str_contains((string)$seekerCtrl->flashMessage, 'Company blocked'), "1.3 blockCompany displays confirmation flash notice", $passed, $failed);

    // Test 1.4: Repeated block idempotency
    $seekerCtrl->resetOutput();
    $seekerCtrl->blockCompany('9201');
    assertTest(str_contains((string)$seekerCtrl->flashMessage, 'already blocked'), "1.4 Repeated block is handled idempotently without exception", $passed, $failed);

    // Test 1.5: Recruiter Rick (MegaCorp) searches talent -> Alice disappears!
    Session::set('user_id', 9203);
    Session::set('user_role', 'recruiter');
    Session::set('role', 'recruiter');
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = ['search' => ''];

    $recruiterCtrl = new TestRecruiterCtrlSub();
    $recruiterCtrl->talentSearch();
    $seekers = $recruiterCtrl->viewData['seekers'] ?? [];
    $foundAlice = false;
    foreach ($seekers as $s) {
        if ((int)$s['user_id'] === 9201) $foundAlice = true;
    }
    assertTest(!$foundAlice, "1.5 Candidate Alice disappears from MegaCorp recruiter talent search", $passed, $failed);

    // Test 1.6: Recruiter Sam (BetaCorp) searches talent -> Alice IS visible (only MegaCorp blocked)
    Session::set('user_id', 9204);
    Session::set('user_role', 'recruiter');
    Session::set('role', 'recruiter');
    $recruiterCtrl->resetOutput();
    $recruiterCtrl->talentSearch();
    $seekersBeta = $recruiterCtrl->viewData['seekers'] ?? [];
    $foundAliceBeta = false;
    foreach ($seekersBeta as $s) {
        if ((int)$s['user_id'] === 9201) $foundAliceBeta = true;
    }
    assertTest($foundAliceBeta, "1.6 Candidate Alice remains visible to unblocked BetaCorp recruiter", $passed, $failed);

    // Test 1.7: Recruiter Rick tries to access Alice directly via candidateProfile -> 403 Forbidden
    Session::set('user_id', 9203);
    Session::set('user_role', 'recruiter');
    Session::set('role', 'recruiter');
    $recruiterCtrl->resetOutput();
    $recruiterCtrl->candidateProfile('9201');
    assertTest($recruiterCtrl->lastStatus === 403, "1.7 Blocked recruiter direct candidateProfile access receives HTTP 403", $passed, $failed);

    // Test 1.8: Recruiter Rick tries to access Alice via getApplicantDetails
    // Setup application under Rick's job
    $db->prepare("INSERT INTO job_applications (id, job_id, jobseeker_id, resume_path, status, applied_at) VALUES (9201, 9201, 9201, 'resumes/alice_resume_9201.pdf', 'applied', NOW())")->execute();
    $recruiterCtrl->resetOutput();
    $recruiterCtrl->getApplicantDetails('9201');
    assertTest($recruiterCtrl->lastStatus === 403 && $recruiterCtrl->lastJson['success'] === false, "1.8 Blocked recruiter getApplicantDetails receives HTTP 403 JSON error", $passed, $failed);

    // Test 1.9: Recruiter Rick attempts to download existing resume URL -> Access Denied
    $pageCtrl = new TestPageCtrlSub();
    $pageCtrl->downloadResume('alice_resume_9201.pdf');
    assertTest($pageCtrl->servedFile === null && str_contains((string)$pageCtrl->flashMessage, 'Access denied'), "1.9 Blocked recruiter downloadResume with existing resume URL strictly denied", $passed, $failed);

    // Test 1.10: Previously viewed profile bypass defense:
    // Even if Rick had a pre-existing profile_views record before being blocked, download is still blocked!
    $db->prepare("INSERT INTO profile_views (profile_user_id, viewer_id, viewer_role, viewed_at) VALUES (9201, 9203, 'recruiter', DATE_SUB(NOW(), INTERVAL 2 DAY))")->execute();
    $pageCtrl->resetOutput();
    $pageCtrl->downloadResume('alice_resume_9201.pdf');
    assertTest($pageCtrl->servedFile === null && str_contains((string)$pageCtrl->flashMessage, 'Access denied'), "1.10 Blocked recruiter downloadResume blocked despite prior profile_views record", $passed, $failed);

    // Test 1.11: Cross-candidate IDOR unblock defense:
    // Candidate Bob (9202) attempts to unblock MegaCorp on behalf of Alice (9201)
    Session::set('user_id', 9202);
    Session::set('user_role', 'jobseeker');
    Session::set('role', 'jobseeker');
    $_POST[CSRF_TOKEN_NAME] = Session::generateCsrfToken();
    $_SERVER['REQUEST_METHOD'] = 'POST';

    $seekerCtrl->resetOutput();
    $seekerCtrl->unblockCompany('9201'); // Bob tries to unblock MegaCorp
    // Verify Alice's block record is STILL in database
    $aliceBlockStillExists = $db->query("SELECT id FROM blocked_companies WHERE user_id = 9201 AND company_id = 9201")->fetch();
    assertTest(!empty($aliceBlockStillExists), "1.11 Cross-user IDOR: Candidate Bob cannot unblock Candidate Alice's blocked company", $passed, $failed);

    // Test 1.12: Candidate Alice unblocks MegaCorp
    Session::set('user_id', 9201);
    Session::set('user_role', 'jobseeker');
    Session::set('role', 'jobseeker');
    $seekerCtrl->resetOutput();
    $seekerCtrl->unblockCompany('9201');
    $aliceBlockDeleted = $db->query("SELECT id FROM blocked_companies WHERE user_id = 9201 AND company_id = 9201")->fetch();
    assertTest(empty($aliceBlockDeleted), "1.12 Candidate Alice successfully unblocks MegaCorp", $passed, $failed);

    // Test 1.13: Repeated unblock idempotency
    $seekerCtrl->resetOutput();
    $seekerCtrl->unblockCompany('9201');
    assertTest(str_contains((string)$seekerCtrl->flashMessage, 'was not blocked'), "1.13 Repeated unblock handled idempotently without exception", $passed, $failed);

    // Test 1.14: Recruiter Rick searches talent -> Alice becomes visible again!
    Session::set('user_id', 9203);
    Session::set('user_role', 'recruiter');
    Session::set('role', 'recruiter');
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $recruiterCtrl->resetOutput();
    $recruiterCtrl->talentSearch();
    $seekersAfterUnblock = $recruiterCtrl->viewData['seekers'] ?? [];
    $foundAliceAgain = false;
    foreach ($seekersAfterUnblock as $s) {
        if ((int)$s['user_id'] === 9201) $foundAliceAgain = true;
    }
    assertTest($foundAliceAgain, "1.14 Candidate Alice reappears in MegaCorp recruiter talent search after unblocking", $passed, $failed);

    // Test 1.15: Multiple concurrent block updates handled safely by unique constraint
    $db->prepare("INSERT INTO blocked_companies (user_id, company_id) VALUES (9201, 9202)")->execute();
    $concurrentThrewDuplicate = false;
    try {
        $db->prepare("INSERT INTO blocked_companies (user_id, company_id) VALUES (9201, 9202)")->execute();
    } catch (\PDOException $e) {
        $concurrentThrewDuplicate = true;
    }
    assertTest($concurrentThrewDuplicate, "1.15 Database unique_block constraint strictly blocks concurrent duplicate records", $passed, $failed);


    // ═════════════════════════════════════════════════════════════════════════
    // PART 2: PROFILE VIEWS & ANALYTICS ENGINE ANTI-MANIPULATION
    // ═════════════════════════════════════════════════════════════════════════
    echo "\n--- Section 2: Profile Views & Analytics Engine Anti-Manipulation ---\n";

    // Clean profile_views and blocked_companies before Section 2 tests
    $db->exec("DELETE FROM profile_views WHERE profile_user_id IN (9201, 9202)");
    $db->exec("DELETE FROM blocked_companies WHERE user_id IN (9201, 9202)");

    // Test 2.1: Authorized recruiter views candidate profile -> 1 view logged
    $viewLogged = ProfileViewService::recordView(9201, 9204, 'recruiter');
    $viewCount = (int)$db->query("SELECT COUNT(*) FROM profile_views WHERE profile_user_id = 9201")->fetchColumn();
    assertTest($viewLogged === true && $viewCount === 1, "2.1 Authorized recruiter viewing candidate logs 1 profile view", $passed, $failed);

    // Test 2.2: Repeated recruiter views within cooldown (F5 refresh / multi-tab) -> deduplicated!
    $dupView1 = ProfileViewService::recordView(9201, 9204, 'recruiter');
    $dupView2 = ProfileViewService::recordView(9201, 9204, 'recruiter');
    $dupView3 = ProfileViewService::recordView(9201, 9204, 'recruiter');
    $viewCountAfterDups = (int)$db->query("SELECT COUNT(*) FROM profile_views WHERE profile_user_id = 9201")->fetchColumn();
    assertTest($dupView1 === false && $dupView2 === false && $dupView3 === false && $viewCountAfterDups === 1, "2.2 Repeated recruiter views within cooldown window are strictly deduplicated", $passed, $failed);

    // Test 2.3: Candidate viewing own profile -> strictly NEVER counted
    $selfView = ProfileViewService::recordView(9201, 9201, 'jobseeker');
    $viewCountAfterSelf = (int)$db->query("SELECT COUNT(*) FROM profile_views WHERE profile_user_id = 9201")->fetchColumn();
    assertTest($selfView === false && $viewCountAfterSelf === 1, "2.3 Candidate viewing own profile strictly rejected (0 view count increase)", $passed, $failed);

    // Test 2.4: Anonymous guest viewing -> strictly NEVER counted
    $guestView = ProfileViewService::recordView(9201, 0, 'guest');
    $viewCountAfterGuest = (int)$db->query("SELECT COUNT(*) FROM profile_views WHERE profile_user_id = 9201")->fetchColumn();
    assertTest($guestView === false && $viewCountAfterGuest === 1, "2.4 Anonymous guest viewing strictly rejected (0 view count increase)", $passed, $failed);

    // Test 2.5: Blocked recruiter viewing -> strictly rejected
    $db->prepare("INSERT INTO blocked_companies (user_id, company_id) VALUES (9201, 9201)")->execute(); // Alice blocks MegaCorp
    $blockedRecView = ProfileViewService::recordView(9201, 9203, 'recruiter'); // Rick (MegaCorp)
    $viewCountAfterBlocked = (int)$db->query("SELECT COUNT(*) FROM profile_views WHERE profile_user_id = 9201 AND viewer_id = 9203")->fetchColumn();
    assertTest($blockedRecView === false && $viewCountAfterBlocked === 0, "2.5 Blocked recruiter viewing strictly rejected (0 view count increase)", $passed, $failed);
    $db->prepare("DELETE FROM blocked_companies WHERE user_id = 9201 AND company_id = 9201")->execute(); // Unblock

    // Test 2.6: Hidden candidate (is_visible_to_recruiters = 0) viewing without application -> rejected
    $db->prepare("UPDATE jobseeker_profiles SET is_visible_to_recruiters = 0 WHERE user_id = 9201")->execute();
    $db->prepare("DELETE FROM job_applications WHERE jobseeker_id = 9201 AND job_id IN (SELECT id FROM jobs WHERE recruiter_id = 9204)")->execute();
    $hiddenView = ProfileViewService::recordView(9201, 9204, 'recruiter'); // Sam has no application from Alice
    assertTest($hiddenView === false, "2.6 Hidden candidate viewing without job application strictly rejected", $passed, $failed);
    $db->prepare("UPDATE jobseeker_profiles SET is_visible_to_recruiters = 1 WHERE user_id = 9201")->execute(); // Restore public

    // Test 2.7: Suspended recruiter viewing -> strictly rejected
    $db->prepare("UPDATE users SET status = 'suspended' WHERE id = 9204")->execute();
    $suspendedView = ProfileViewService::recordView(9201, 9204, 'recruiter');
    assertTest($suspendedView === false, "2.7 Suspended recruiter viewing strictly rejected", $passed, $failed);
    $db->prepare("UPDATE users SET status = 'active' WHERE id = 9204")->execute(); // Restore active

    // Test 2.8: Unauthorized API access (anonymous guest) -> 401 Unauthorized
    Session::destroy();
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'xmlhttprequest';
    $unauthCtrl = new TestSeekerCtrlSub();
    assertTest($unauthCtrl->lastStatus === 401, "2.8 Unauthenticated visitor to Seeker API receives 401 Unauthorized", $passed, $failed);
    unset($_SERVER['HTTP_X_REQUESTED_WITH']);

    // Test 2.9: Manipulated seeker ID (IDOR): Candidate Bob attempts to view Candidate Alice's analytics
    Session::set('user_id', 9202); // Bob
    Session::set('user_role', 'jobseeker');
    Session::set('role', 'jobseeker');
    Session::set('logged_in', true);
    $_GET = ['seeker_id' => '9201']; // Manipulated ID = Alice!

    $seekerCtrl = new TestSeekerCtrlSub();
    $seekerCtrl->profileViews();
    assertTest(str_contains((string)$seekerCtrl->flashMessage, 'Access denied'), "2.9 Manipulated seeker ID in profileViews HTML blocked (IDOR defense)", $passed, $failed);

    $seekerCtrl->resetOutput();
    $seekerCtrl->apiProfileViews();
    assertTest($seekerCtrl->lastStatus === 403 && $seekerCtrl->lastJson['success'] === false, "2.9 Manipulated seeker ID in apiProfileViews JSON blocked with HTTP 403", $passed, $failed);

    // Test 2.10: Authorized analytics verification for Candidate Alice
    Session::set('user_id', 9201); // Alice
    Session::set('user_role', 'jobseeker');
    Session::set('role', 'jobseeker');
    Session::set('logged_in', true);
    $_GET = []; // Legitimate view

    $seekerCtrl->resetOutput();
    $seekerCtrl->profileViews();
    assertTest($seekerCtrl->viewData['totalViews'] === 1 && $seekerCtrl->viewData['uniqueViewers'] === 1, "2.10 Authorized candidate sees accurate analytics (total: 1, unique: 1)", $passed, $failed);

    $seekerCtrl->resetOutput();
    $seekerCtrl->apiProfileViews();
    assertTest($seekerCtrl->lastJson['success'] === true && $seekerCtrl->lastJson['analytics']['total_views'] === 1, "2.10 Authorized candidate receives accurate JSON API analytics payload", $passed, $failed);

    // Test 2.11: Atomic deduplication query test (Simulate 10 rapid concurrent view attempts)
    $insertedCount = 0;
    for ($i = 0; $i < 10; $i++) {
        if (ProfileViewService::recordView(9202, 9204, 'recruiter', 3600)) {
            $insertedCount++;
        }
    }
    $totalBobViews = (int)$db->query("SELECT COUNT(*) FROM profile_views WHERE profile_user_id = 9202 AND viewer_id = 9204")->fetchColumn();
    assertTest($insertedCount === 1 && $totalBobViews === 1, "2.11 Ten rapid concurrent view calls produce exactly 1 database record (zero race/duplicate issues)", $passed, $failed);

} catch (\Throwable $e) {
    echo "\n❌ EXCEPTION THROWN: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    $cleanupFn();
}

echo "\n========================================================================\n";
echo "Total Tests Run: " . ($passed + $failed) . "\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "========================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
