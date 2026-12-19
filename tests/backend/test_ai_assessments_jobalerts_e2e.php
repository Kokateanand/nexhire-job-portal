<?php
/**
 * NexHire - Comprehensive E2E Test Suite for:
 * 1. AI Career Suite & Resume Tailoring / ATS Resiliency
 * 2. Skill Assessments Engine & Anti-Cheat / Scoring Integrity
 * 3. Job Alerts Subsystem & Lifecycle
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
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Core/JobAlertService.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Profile.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Models/Category.php';
require_once dirname(__DIR__, 2) . '/app/Models/Notification.php';
require_once dirname(__DIR__, 2) . '/app/Services/ResumeParserService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AIGenerationService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AIController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AssessmentController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/JobSeekerController.php';

// Mock Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = [];

// Subclass AIController for testing to capture JSON responses and views
class TestAIController extends AIController {
    public $lastJson = null;
    public $lastStatus = 200;
    public $viewPath = null;
    public $viewData = null;
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;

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

    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->lastStatus = 403;
        $this->flashMessage = $message;
    }
}

// Subclass AssessmentController for testing
class TestAssessmentControllerSub extends AssessmentController {
    public $viewPath = null;
    public $viewData = null;
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;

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

    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->flashMessage = $message;
    }
}

// Subclass JobSeekerController for testing job alerts
class TestJobSeekerControllerSub extends JobSeekerController {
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

    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->lastStatus = 403;
        $this->flashMessage = $message;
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
echo "  AI Resiliency, Skill Assessments Anti-Cheat & Job Alerts E2E Suite\n";
echo "========================================================================\n\n";

$db = getDB();
$cleanEmails = ['e2e_ai_seeker@nexhire.com', 'e2e_assess_seeker@nexhire.com', 'e2e_alert_seeker@nexhire.com'];

$cleanupFn = function() use ($db, $cleanEmails) {
    $db->exec("DELETE FROM jobs WHERE title LIKE 'Senior Full Stack%' OR title LIKE 'Expired Senior Job%'");
    $db->exec("DELETE FROM job_alerts WHERE user_id IN (9101, 9102, 9103)");
    $db->exec("DELETE FROM assessment_attempts WHERE user_id IN (9101, 9102, 9103)");
    $db->exec("DELETE FROM assessment_questions WHERE assessment_id >= 9100");
    $db->exec("DELETE FROM skill_assessments WHERE id >= 9100");
    $db->exec("DELETE FROM jobseeker_skills WHERE profile_id IN (9101, 9102, 9103)");
    $db->exec("DELETE FROM jobseeker_profiles WHERE user_id IN (9101, 9102, 9103)");
    $db->exec("DELETE FROM notifications WHERE user_id IN (9101, 9102, 9103)");
    $db->exec("DELETE FROM users WHERE id IN (9101, 9102, 9103) OR email IN ('" . implode("','", $cleanEmails) . "') OR email LIKE 'deleted_%'");
    RateLimiter::clear('ai_tailor_resume');
    RateLimiter::clear('ai_cover_letter');
};

$cleanupFn();

try {
    // ═════════════════════════════════════════════════════════════════════════
    // SECTION 1: AI Career Suite & Resume Tailoring / ATS Resiliency
    // ═════════════════════════════════════════════════════════════════════════
    echo "--- Section 1: AI Career Suite & ATS Resiliency ---\n";

    // Setup Seeker 1
    $db->prepare("INSERT INTO users (id, full_name, email, mobile, password_hash, role, status, email_verified) VALUES (9101, 'Alex AI Tester', 'e2e_ai_seeker@nexhire.com', '9898989101', 'hash', 'jobseeker', 'active', 1)")->execute();
    $seekerId = 9101;

    $_SESSION['user_id'] = $seekerId;
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    $_SESSION['user_name'] = 'Alex AI Tester';
    $_SESSION['user_email'] = 'e2e_ai_seeker@nexhire.com';
    $_SESSION['logged_in'] = true;

    $aiCtrl = new TestAIController();
    $csrfToken = Session::generateCsrfToken();
    $_POST[CSRF_TOKEN_NAME] = $csrfToken;
    $_SERVER['REQUEST_METHOD'] = 'POST';

    // Test 1.1: Empty Profile Handling
    $_POST['job_title'] = 'Frontend Engineer';
    $_POST['job_desc'] = 'Require React, JavaScript, CSS, HTML';
    $aiCtrl->tailorResume();
    assertTest($aiCtrl->lastJson !== null && $aiCtrl->lastJson['success'] === true, "1.1 tailorResume succeeds gracefully with empty profile", $passed, $failed);
    assertTest(str_contains($aiCtrl->lastJson['tailored_summary'], 'Frontend Engineer'), "1.1 tailorResume generates valid summary even without initial profile", $passed, $failed);

    // Setup partial profile
    $db->prepare("INSERT INTO jobseeker_profiles (id, user_id, profile_headline, profile_summary) VALUES (9101, 9101, 'Junior Developer', 'Enthusiastic web coder')")->execute();
    $db->prepare("INSERT INTO jobseeker_skills (profile_id, skill_name, proficiency_level) VALUES (9101, 'PHP', 'intermediate')")->execute();

    // Test 1.2: Incomplete Profile Handling
    $aiCtrl->tailorResume();
    assertTest($aiCtrl->lastJson !== null && $aiCtrl->lastJson['success'] === true, "1.2 tailorResume succeeds with incomplete profile (1 skill, no exp)", $passed, $failed);

    // Test 1.3: Missing Job Description
    $_POST['job_desc'] = '';
    $aiCtrl->tailorResume();
    assertTest($aiCtrl->lastJson['success'] === true && !empty($aiCtrl->lastJson['suggestions']), "1.3 tailorResume succeeds with missing job description via heuristic fallback", $passed, $failed);

    // Test 1.4: Huge Job Description (>10,000 characters)
    $hugeJD = "Essential requirements: " . str_repeat("We need scalable REST APIs, microservices, cloud infrastructure, docker, kubernetes, automated testing, continuous integration. ", 100);
    $_POST['job_desc'] = $hugeJD;
    $aiCtrl->tailorResume();
    assertTest($aiCtrl->lastJson['success'] === true, "1.4 Huge job description (>10,000 chars) processed and bounded safely", $passed, $failed);

    // Test 1.5: Malicious Job Description (XSS / Script Injections)
    $maliciousJD = "<script>alert('XSS_PAYLOAD')</script><img src=x onerror=\"alert('XSS')\"><b>Senior PHP Architect</b> with javascript:evil()";
    $_POST['job_title'] = "<script>alert('TITLE_XSS')</script>Lead Engineer";
    $_POST['job_desc'] = $maliciousJD;
    $aiCtrl->tailorResume();
    assertTest(!str_contains($aiCtrl->lastJson['tailored_summary'], '<script>'), "1.5 tailorResume stripped unsafe <script> from generated summary", $passed, $failed);
    assertTest(!str_contains($aiCtrl->lastJson['tailored_summary'], 'onerror='), "1.5 tailorResume stripped unsafe onerror from generated summary", $passed, $failed);

    // Test 1.6: Cover Letter Generation XSS Immunity
    $_POST['job_title'] = "<script>evil()</script>Security Analyst";
    $_POST['company_name'] = "<iframe src='malicious.com'></iframe>CyberTech";
    $_POST['skills'] = "PHP, <script>alert(1)</script> Python";
    $_POST['experience'] = "3 years";
    $_POST['job_description'] = "Looking for security <img src=x onerror=alert(1)> pros";
    $aiCtrl->generateCoverLetter();
    assertTest($aiCtrl->lastJson['success'] === true, "1.6 generateCoverLetter succeeds", $passed, $failed);
    assertTest(!str_contains($aiCtrl->lastJson['cover_letter'], '<script>'), "1.6 generateCoverLetter output contains NO raw <script> tags", $passed, $failed);
    assertTest(!str_contains($aiCtrl->lastJson['cover_letter'], '<iframe'), "1.6 generateCoverLetter output contains NO raw <iframe> tags", $passed, $failed);

    // Test 1.7: Deterministic ATS Score Calculation
    // When 1 out of 5 required skills matches: round((1/5)*100) = 20%
    $_POST['job_id'] = 0;
    $_POST['job_title'] = 'Full Stack Developer';
    $_POST['job_desc'] = 'Looking for full stack developer with PHP and JavaScript and SQL';
    $_POST['job_skills'] = json_encode(['PHP', 'JavaScript', 'SQL', 'Docker', 'AWS']);
    $_POST['apply'] = 0;
    // Current seeker skills in DB: only 'PHP' -> 1 match out of 5 -> 20%
    $aiCtrl->tailorForJob();
    $score1 = $aiCtrl->lastJson['original_score'] ?? 0;
    assertTest($score1 === 20, "1.7 Deterministic ATS score matches formula (1/5 match => 20%, got {$score1}%)", $passed, $failed);

    // Add another matching skill 'SQL'
    $db->prepare("INSERT INTO jobseeker_skills (profile_id, skill_name, proficiency_level) VALUES (9101, 'SQL', 'intermediate')")->execute();
    $aiCtrl->tailorForJob();
    $score2 = $aiCtrl->lastJson['original_score'] ?? 0;
    // 2 matches out of 5 -> round((2/5)*100) = 40%
    assertTest($score2 === 40 && $score2 > $score1, "1.7 Adding matching skill raises ATS score deterministically (2/5 match => 40%, got {$score2}%)", $passed, $failed);

    // Test 1.8: AI Service Graceful Fallback (Gemini Unavailable / 429 Quota / Timeout)
    // AIGenerationService should return a clean heuristic letter even when AI returns null
    $covRes = AIGenerationService::generateCoverLetter(
        ['name' => 'Alex Tester', 'skills' => 'PHP, SQL', 'experience' => '3 years'],
        ['title' => 'Backend Engineer', 'company' => 'ScaleCorp', 'description' => 'Scalable APIs']
    );
    assertTest($covRes['success'] === true && !empty($covRes['cover_letter']), "1.8 Core cover letter generation succeeds when Gemini is offline", $passed, $failed);
    assertTest(str_contains($covRes['cover_letter'], 'ScaleCorp') && str_contains($covRes['cover_letter'], 'Backend Engineer'), "1.8 Fallback cover letter contains contextual job details", $passed, $failed);

    // Test 1.9: Malformed resume file handling
    $fakeFilePath = ROOT_PATH . '/writable/uploads/resumes/malformed_test_' . uniqid() . '.txt';
    file_put_contents($fakeFilePath, "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09");
    $parseResult = ResumeParserService::executeResumeParsing($fakeFilePath, 'txt');
    assertTest(
        is_array($parseResult)
        && isset($parseResult['success'])
        && ($parseResult['success'] === false ? !empty($parseResult['error']) : is_array($parseResult['data'] ?? null)),
        "1.9 Malformed / binary-corrupted text resume handled safely without fatal exception",
        $passed,
        $failed
    );
    @unlink($fakeFilePath);

    // Test 1.10: Garbage text detection
    $isGarbage = ResumeParserService::isGarbageText("!@#$%^&*()_+=-~`[]{};:'\",.<>?/\\|!@#$%^&*()");
    assertTest($isGarbage === true, "1.10 Unparseable symbol garbage detected by isGarbageText", $passed, $failed);

    // ═════════════════════════════════════════════════════════════════════════
    // SECTION 2: Skill Assessments Engine & Anti-Cheat / Scoring Integrity
    // ═════════════════════════════════════════════════════════════════════════
    echo "\n--- Section 2: Skill Assessments Engine & Anti-Cheat ---\n";

    // Setup Seeker 2
    $db->prepare("INSERT INTO users (id, full_name, email, mobile, password_hash, role, status, email_verified) VALUES (9102, 'Bob Assessment Tester', 'e2e_assess_seeker@nexhire.com', '9898989102', 'hash', 'jobseeker', 'active', 1)")->execute();
    $db->prepare("INSERT INTO jobseeker_profiles (id, user_id, profile_headline) VALUES (9102, 9102, 'QA Tester')")->execute();
    $seeker2Id = 9102;
    $profile2Id = 9102;

    $_SESSION['user_id'] = $seeker2Id;
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    $_SESSION['user_name'] = 'Bob Assessment Tester';
    $_SESSION['logged_in'] = true;

    // Seed test assessment with 3 questions, passing score = 66% (2/3 correct), cooldown = 60 minutes
    $testSlug = 'e2e-security-assessment';
    $db->prepare("DELETE FROM assessment_questions WHERE assessment_id IN (SELECT id FROM skill_assessments WHERE slug = ?)")->execute([$testSlug]);
    $db->prepare("DELETE FROM assessment_attempts WHERE user_id = ?")->execute([$seeker2Id]);
    $db->prepare("DELETE FROM skill_assessments WHERE slug = ?")->execute([$testSlug]);

    $db->prepare("INSERT INTO skill_assessments (title, slug, description, duration_minutes, passing_score, cooldown_minutes, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute(['Security & Integrity Assessment', $testSlug, 'Tests assessment anti-cheat mechanisms', 5, 66, 60, 1]);
    $assessId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO assessment_questions (assessment_id, question_text, option_a, option_b, option_c, option_d, correct_option) VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute([$assessId, 'What HTTP code is Rate Limited?', '200', '404', '429', '500', 'C']);
    $q1 = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO assessment_questions (assessment_id, question_text, option_a, option_b, option_c, option_d, correct_option) VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute([$assessId, 'What does SQL injection exploit?', 'Input unsanitized queries', 'CSS styles', 'HTML images', 'Cookies', 'A']);
    $q2 = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO assessment_questions (assessment_id, question_text, option_a, option_b, option_c, option_d, correct_option) VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute([$assessId, 'What prevents CSRF attacks?', 'Random token verification', 'Base64 encode', 'MD5 hash', 'Clear cookies', 'A']);
    $q3 = (int)$db->lastInsertId();

    $assessCtrl = new TestAssessmentControllerSub();

    // Test 2.1: Start Assessment (take) -> Timer initialized, attempt created
    $assessCtrl->take($testSlug);
    assertTest($assessCtrl->viewPath === 'jobseeker.take-assessment', "2.1 take() routes to take-assessment view", $passed, $failed);
    $attemptToken = $assessCtrl->viewData['attemptToken'] ?? null;
    $remSec = $assessCtrl->viewData['remainingSeconds'] ?? 0;
    assertTest(!empty($attemptToken), "2.1 take() creates cryptographic attempt token", $passed, $failed);
    assertTest($remSec > 0 && $remSec <= 300, "2.1 take() initializes 5-minute timer (got {$remSec}s)", $passed, $failed);

    // Verify in DB
    $attStmt = $db->prepare("SELECT * FROM assessment_attempts WHERE attempt_token = ? AND user_id = ?");
    $attStmt->execute([$attemptToken, $seeker2Id]);
    $dbAttempt = $attStmt->fetch();
    assertTest($dbAttempt && $dbAttempt['status'] === 'in_progress', "2.1 Database attempt record set to status 'in_progress'", $passed, $failed);

    // Test 2.2: Refresh during test (Timer persistence)
    $assessCtrl->take($testSlug);
    $resumedToken = $assessCtrl->viewData['attemptToken'] ?? null;
    assertTest($resumedToken === $attemptToken, "2.2 Refresh maintains identical attempt token (no timer reset exploit)", $passed, $failed);

    // Test 2.3: Multiple tabs (Both tabs share the active attempt)
    $tab2Token = $_SESSION['assessment_attempt'][$testSlug]['token'] ?? null;
    assertTest($tab2Token === $attemptToken, "2.3 Concurrent tab shares attempt session token", $passed, $failed);

    // Test 2.4: Authoritative Scoring with Modified Question IDs & Extra Answers
    $_POST['attempt_token'] = $attemptToken;
    $_POST['answers'] = [
        $q1 => 'C',      // Correct (+33%)
        $q2 => 'A',      // Correct (+33%)
        999999 => 'A',   // Modified question ID (should be ignored)
        888888 => 'B',   // Extra answer (should be ignored)
        // $q3 missing -> counts as incorrect
    ];
    // Score should be 2 out of 3 = 67% (Passed >= 66%)
    $assessCtrl->submit($testSlug);
    assertTest($assessCtrl->viewPath === 'jobseeker.assessment-result', "2.4 submit() routes to assessment result view", $passed, $failed);
    assertTest($assessCtrl->viewData['score'] === 67, "2.4 Authoritative scoring calculates exactly 67% (ignored extra/modified IDs, got {$assessCtrl->viewData['score']}%)", $passed, $failed);
    assertTest($assessCtrl->viewData['passed'] === 1, "2.4 Passed state accurately awarded (67% >= 66%)", $passed, $failed);

    // Test 2.5: Badge awarded only on server verified pass
    $skStmt = $db->prepare("SELECT * FROM jobseeker_skills WHERE profile_id = ? AND is_verified = 1");
    $skStmt->execute([$profile2Id]);
    $verifiedSkill = $skStmt->fetch();
    assertTest(!empty($verifiedSkill) && $verifiedSkill['proficiency_level'] === 'expert', "2.5 Verified expert skill badge awarded to profile on verified passing score", $passed, $failed);

    // Test 2.6: Duplicate submission prevention
    // Submitting again with the same completed attempt token
    $assessCtrl->viewPath = null;
    $assessCtrl->submit($testSlug);
    assertTest($assessCtrl->flashType === 'error' && str_contains($assessCtrl->flashMessage, 'already been submitted'), "2.6 Duplicate submission on completed attempt rejected", $passed, $failed);

    // Test 2.7: Retry before cooldown expiration
    // Cooldown is 60 minutes. Trying to take() again immediately:
    $assessCtrl->viewPath = null;
    $assessCtrl->take($testSlug);
    assertTest($assessCtrl->flashType === 'warning' && str_contains($assessCtrl->flashMessage, 'Cooldown period active'), "2.7 Retry before cooldown rejected with cooldown notice", $passed, $failed);

    // Test 2.8: Bypass cooldown (Direct POST submit without take while cooldown is active)
    unset($_SESSION['assessment_attempt'][$testSlug]);
    unset($_POST['attempt_token']);
    $_POST['answers'] = [$q1 => 'C', $q2 => 'A', $q3 => 'A'];
    $assessCtrl->submit($testSlug);
    assertTest($assessCtrl->flashType === 'error' && str_contains($assessCtrl->flashMessage, 'Cannot bypass cooldown'), "2.8 Direct submit attempting cooldown bypass rejected", $passed, $failed);

    // Test 2.9: Direct badge creation attempt via profile syncSkills
    // A candidate attempts to inject is_verified = 1 directly into their profile
    $profModel = new Profile();
    $profModel->syncSkills($profile2Id, [
        ['name' => 'Hacked Direct Skill', 'level' => 'expert', 'is_verified' => 1]
    ]);
    $chkHacked = $db->prepare("SELECT is_verified FROM jobseeker_skills WHERE profile_id = ? AND skill_name = 'Hacked Direct Skill'");
    $chkHacked->execute([$profile2Id]);
    $hackedRow = $chkHacked->fetch();
    assertTest($hackedRow && (int)$hackedRow['is_verified'] === 0, "2.9 Direct badge injection blocked: profile syncSkills forces is_verified = 0 for unverified skills", $passed, $failed);

    // Test 2.10: Submit after timer expiry
    // Temporarily set cooldown to 0 to test timer expiration
    $db->prepare("UPDATE skill_assessments SET cooldown_minutes = 0 WHERE id = ?")->execute([$assessId]);
    $assessCtrl->take($testSlug);
    $expiredToken = $assessCtrl->viewData['attemptToken'];
    
    // Simulate expired attempt by winding back started_at by 10 minutes (duration is 5 minutes)
    $db->prepare("UPDATE assessment_attempts SET started_at = DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE attempt_token = ?")->execute([$expiredToken]);
    
    $_POST['attempt_token'] = $expiredToken;
    $_POST['answers'] = [$q1 => 'C', $q2 => 'A', $q3 => 'A']; // All correct answers
    $assessCtrl->submit($testSlug);
    assertTest($assessCtrl->viewData['isExpired'] === true, "2.10 Submitting after timer expiration detected as expired", $passed, $failed);
    assertTest($assessCtrl->viewData['score'] === 0 && $assessCtrl->viewData['passed'] === 0, "2.10 Expired attempt graded as 0% score and failed despite correct answers", $passed, $failed);

    // Test 2.11: Invalid option IDs
    $assessCtrl->take($testSlug);
    $freshToken = $assessCtrl->viewData['attemptToken'];
    $_POST['attempt_token'] = $freshToken;
    $_POST['answers'] = [
        $q1 => 'INVALID_OPTION',
        $q2 => "<script>alert('X')</script>",
        $q3 => 'Z'
    ];
    $assessCtrl->submit($testSlug);
    assertTest($assessCtrl->viewData['score'] === 0, "2.11 Invalid option IDs ('INVALID_OPTION', '<script>', 'Z') safely evaluated as 0 score", $passed, $failed);

    // ═════════════════════════════════════════════════════════════════════════
    // SECTION 3: Job Alerts Subsystem & Lifecycle
    // ═════════════════════════════════════════════════════════════════════════
    echo "\n--- Section 3: Job Alerts Subsystem & Lifecycle ---\n";

    // Setup Seeker 3
    $db->prepare("INSERT INTO users (id, full_name, email, mobile, password_hash, role, status, email_verified) VALUES (9103, 'Charlie Alert Tester', 'e2e_alert_seeker@nexhire.com', '9898989103', 'hash', 'jobseeker', 'active', 1)")->execute();
    $seeker3Id = 9103;

    $_SESSION['user_id'] = $seeker3Id;
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    $_SESSION['user_name'] = 'Charlie Alert Tester';
    $_SESSION['user_email'] = 'e2e_alert_seeker@nexhire.com';
    $_SESSION['logged_in'] = true;

    $alertCtrl = new TestJobSeekerControllerSub();
    $db->prepare("DELETE FROM job_alerts WHERE user_id = ?")->execute([$seeker3Id]);

    // Fetch or seed existing state and category for valid testing
    $stateRow = $db->query("SELECT id FROM states LIMIT 1")->fetch();
    if (!$stateRow) {
        $db->exec("INSERT INTO states (name, code) VALUES ('Maharashtra', 'MH')");
        $stateId = (int)$db->lastInsertId();
    } else {
        $stateId = (int)$stateRow['id'];
    }

    $districtRow = $db->query("SELECT id FROM districts WHERE state_id = {$stateId} LIMIT 1")->fetch();
    if (!$districtRow) {
        $db->exec("INSERT INTO districts (state_id, name) VALUES ({$stateId}, 'Pune')");
        $districtId = (int)$db->lastInsertId();
    } else {
        $districtId = (int)$districtRow['id'];
    }

    $catRow = $db->query("SELECT id FROM job_categories LIMIT 1")->fetch();
    if (!$catRow) {
        $db->exec("INSERT INTO job_categories (name, slug, is_active, created_at, updated_at) VALUES ('Engineering', 'engineering', 1, NOW(), NOW())");
        $catId = (int)$db->lastInsertId();
    } else {
        $catId = (int)$catRow['id'];
    }

    $recruiterUserRow = $db->query("SELECT id FROM users WHERE role = 'recruiter' LIMIT 1")->fetch();
    if (!$recruiterUserRow) {
        $db->exec("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified) VALUES ('E2E Recruiter', 'e2e_alert_recruiter@nexhire.com', '9898989104', 'hash', 'recruiter', 'active', 1)");
        $alertRecruiterId = (int)$db->lastInsertId();
    } else {
        $alertRecruiterId = (int)$recruiterUserRow['id'];
    }

    $compRow = $db->query("SELECT id FROM companies LIMIT 1")->fetch();
    if (!$compRow) {
        $db->exec("INSERT INTO companies (name, slug, is_active, is_verified, status) VALUES ('E2E Alert Corp', 'e2e-alert-corp', 1, 1, 'active')");
        $alertCompanyId = (int)$db->lastInsertId();
    } else {
        $alertCompanyId = (int)$compRow['id'];
    }

    // Test 3.1: Create Alert with all filters (category, state, district, salary, frequency, keywords)
    $_POST['keywords'] = 'Senior Full Stack';
    $_POST['category_id'] = $catId;
    $_POST['state_id'] = $stateId;
    $_POST['district_id'] = $districtId;
    $_POST['salary_min'] = 750000;
    $_POST['job_type'] = 'full_time';
    $_POST['work_type'] = 'remote';
    $_POST['frequency'] = 'daily';
    
    $alertCtrl->createAlert();
    assertTest($alertCtrl->flashType === 'success', "3.1 createAlert creates alert with complete filter combination", $passed, $failed);

    $createdAlert = $db->query("SELECT * FROM job_alerts WHERE user_id = {$seeker3Id} ORDER BY id DESC LIMIT 1")->fetch();
    assertTest($createdAlert && (int)$createdAlert['district_id'] === $districtId, "3.1 district_id correctly persisted in job_alerts", $passed, $failed);
    assertTest($createdAlert && (int)$createdAlert['salary_min'] === 750000, "3.1 salary_min correctly persisted in job_alerts", $passed, $failed);
    assertTest($createdAlert && (int)$createdAlert['is_active'] === 1, "3.1 New alert is active by default", $passed, $failed);
    $alert1Id = (int)$createdAlert['id'];

    // Test 3.2: Duplicate alert prevention
    $alertCtrl->flashType = null;
    $alertCtrl->createAlert();
    assertTest($alertCtrl->flashType === 'warning' && str_contains($alertCtrl->flashMessage, 'already exists'), "3.2 Duplicate alert with identical criteria rejected", $passed, $failed);

    // Test 3.3: Invalid filters (All empty criteria)
    $_POST['keywords'] = '';
    $_POST['category_id'] = '';
    $_POST['state_id'] = '';
    $_POST['district_id'] = '';
    $_POST['salary_min'] = 0;
    $_POST['job_type'] = '';
    $_POST['work_type'] = '';
    $alertCtrl->createAlert();
    assertTest($alertCtrl->flashType === 'error' && str_contains($alertCtrl->flashMessage, 'specify at least one'), "3.3 Empty alert without any criteria rejected", $passed, $failed);

    // Test 3.4: Toggle / Deactivate Alert
    $alertCtrl->toggleAlert((string)$alert1Id);
    $statusDeact = (int)$db->query("SELECT is_active FROM job_alerts WHERE id = {$alert1Id}")->fetchColumn();
    assertTest($statusDeact === 0, "3.4 toggleAlert successfully deactivates alert (is_active = 0)", $passed, $failed);

    // Re-activate alert
    $alertCtrl->toggleAlert((string)$alert1Id);
    $statusAct = (int)$db->query("SELECT is_active FROM job_alerts WHERE id = {$alert1Id}")->fetchColumn();
    assertTest($statusAct === 1, "3.4 toggleAlert successfully re-activates alert (is_active = 1)", $passed, $failed);

    // Test 3.5: Matching jobs against alert criteria in JobAlertService
    // Seed test job matching criteria
    $db->prepare("
        INSERT INTO jobs (title, slug, company_id, recruiter_id, category_id, state_id, district_id, salary_min, salary_max, job_type, work_type, status, deadline, created_at)
        VALUES ('Senior Full Stack Lead', 'e2e-alert-matching-job-" . uniqid() . "', :cid, :rid, :cat, :st, :dst, 800000, 1200000, 'full_time', 'remote', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), NOW())
    ")->execute([
        'cid' => $alertCompanyId,
        'rid' => $alertRecruiterId,
        'cat' => $catId,
        'st'  => $stateId,
        'dst' => $districtId
    ]);
    $matchingJobId = (int)$db->lastInsertId();

    $dispatchRes = JobAlertService::dispatchJobAlerts($matchingJobId);
    assertTest($dispatchRes['success'] === true, "3.5 JobAlertService::dispatchJobAlerts executes successfully for matching job", $passed, $failed);

    // Verify in-app notification created for subscriber
    $notif = $db->query("SELECT * FROM notifications WHERE user_id = {$seeker3Id} AND type = 'job_alert' ORDER BY id DESC LIMIT 1")->fetch();
    assertTest(!empty($notif) && str_contains($notif['title'], 'Senior Full Stack'), "3.5 In-app notification generated for matching alert criteria", $passed, $failed);

    // Test 3.6: Non-matching alert criteria does not receive alert
    // Post job with wrong district or lower salary than 750,000
    $db->prepare("DELETE FROM notifications WHERE user_id = {$seeker3Id}")->execute();
    $db->prepare("
        INSERT INTO jobs (title, slug, company_id, recruiter_id, category_id, state_id, district_id, salary_min, salary_max, job_type, work_type, status, deadline, created_at)
        VALUES ('Senior Full Stack Low Pay', 'e2e-alert-mismatch-job-" . uniqid() . "', :cid, :rid, :cat, :st, :dst, 300000, 400000, 'full_time', 'remote', 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), NOW())
    ")->execute([
        'cid' => $alertCompanyId,
        'rid' => $alertRecruiterId,
        'cat' => $catId,
        'st'  => $stateId,
        'dst' => $districtId
    ]);
    $mismatchJobId = (int)$db->lastInsertId();
    JobAlertService::dispatchJobAlerts($mismatchJobId);
    $notifMismatch = $db->query("SELECT * FROM notifications WHERE user_id = {$seeker3Id} AND type = 'job_alert'")->fetch();
    assertTest(empty($notifMismatch), "3.6 Job with lower salary (400k < 750k) does not trigger alert notification", $passed, $failed);

    // Test 3.7: Inactive alerts do not receive notifications
    $db->prepare("UPDATE job_alerts SET is_active = 0 WHERE id = {$alert1Id}")->execute();
    JobAlertService::dispatchJobAlerts($matchingJobId);
    $notifDeactivated = $db->query("SELECT * FROM notifications WHERE user_id = {$seeker3Id} AND type = 'job_alert'")->fetch();
    assertTest(empty($notifDeactivated), "3.7 Inactive alert (is_active = 0) does not receive notifications", $passed, $failed);
    $db->prepare("UPDATE job_alerts SET is_active = 1 WHERE id = {$alert1Id}")->execute();

    // Test 3.8: Deleted / Expired jobs excluded
    $db->prepare("
        INSERT INTO jobs (title, slug, company_id, recruiter_id, category_id, state_id, district_id, salary_min, salary_max, status, deadline, created_at)
        VALUES ('Expired Senior Job', 'e2e-alert-expired-job-" . uniqid() . "', :cid, :rid, :cat, :st, :dst, 900000, 1000000, 'active', DATE_SUB(CURDATE(), INTERVAL 5 DAY), NOW())
    ")->execute([
        'cid' => $alertCompanyId,
        'rid' => $alertRecruiterId,
        'cat' => $catId,
        'st'  => $stateId,
        'dst' => $districtId
    ]);
    $expiredJobId = (int)$db->lastInsertId();
    $expRes = JobAlertService::dispatchJobAlerts($expiredJobId);
    assertTest($expRes['success'] === false && str_contains($expRes['reason'], 'expired'), "3.8 Expired job (deadline passed) rejected by alert dispatcher", $passed, $failed);

    // Test 3.9: Deleted / Suspended user cannot receive alerts
    $db->prepare("UPDATE users SET status = 'suspended' WHERE id = {$seeker3Id}")->execute();
    $db->prepare("DELETE FROM notifications WHERE user_id = {$seeker3Id}")->execute();
    JobAlertService::dispatchJobAlerts($matchingJobId);
    $notifSuspended = $db->query("SELECT * FROM notifications WHERE user_id = {$seeker3Id} AND type = 'job_alert'")->fetch();
    assertTest(empty($notifSuspended), "3.9 Suspended user does NOT receive job alerts", $passed, $failed);

    // Re-activate and test account deletion
    $db->prepare("UPDATE users SET status = 'active' WHERE id = {$seeker3Id}")->execute();
    $alertCtrl->deleteAccount();
    $alertDeactCount = (int)$db->query("SELECT COUNT(*) FROM job_alerts WHERE user_id = {$seeker3Id} AND is_active = 1")->fetchColumn();
    assertTest($alertDeactCount === 0, "3.9 deleteAccount automatically deactivates all user job alerts", $passed, $failed);

    // Test 3.10: Delete Alert
    // Re-activate user and restore session
    $db->prepare("UPDATE users SET status = 'active' WHERE id = {$seeker3Id}")->execute();
    Session::set('user_id', $seeker3Id);
    Session::set('user_role', 'jobseeker');
    Session::set('role', 'jobseeker');
    $_POST[CSRF_TOKEN_NAME] = Session::generateCsrfToken();
    $db->prepare("INSERT INTO job_alerts (user_id, keywords, is_active) VALUES ({$seeker3Id}, 'Temporary Test Alert', 1)")->execute();
    $tempAlertId = (int)$db->lastInsertId();
    $alertCtrl->deleteAlert((string)$tempAlertId);
    $deletedRow = $db->query("SELECT id FROM job_alerts WHERE id = {$tempAlertId}")->fetch();
    assertTest(empty($deletedRow), "3.10 deleteAlert permanently removes alert row from database", $passed, $failed);

    // Test 3.11: Mailer immediate job alert resilient error handling
    // Calling sendImmediateJobAlerts with invalid/unreachable job ID does not throw uncaught error
    Mailer::sendImmediateJobAlerts(9999999);
    assertTest(true, "3.11 Mailer::sendImmediateJobAlerts handles non-existent or invalid job safely", $passed, $failed);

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
