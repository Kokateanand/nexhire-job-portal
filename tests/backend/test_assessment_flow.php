<?php
/**
 * NexHire - Verification Test Script for Skill Assessments Flows
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Validator.php';
require_once dirname(__DIR__, 2) . '/app/Models/Profile.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AssessmentController.php';

// Mock Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = [];

// Subclass AssessmentController to bypass exit calls
class TestAssessmentController extends AssessmentController {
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
}

echo "=== NexHire Skill Assessments Evaluation Test Suite ===\n\n";

$db = getDB();

// Test IDs
$testUserEmail = 'assessment_test_user@nexhire.com';
$seekerId = 888;
$profileId = 888;
$assessmentSlug = 'php-core-basics'; // Let's use php-core-basics so the reward mapping detects and maps to PHP

// Clean up any old test data
function cleanupAssessmentTest($db, $email, $seekerId, $profileId) {
    $db->prepare("DELETE FROM assessment_attempts WHERE user_id = ?")->execute([$seekerId]);
    $db->prepare("DELETE FROM jobseeker_skills WHERE profile_id = ?")->execute([$profileId]);
    $db->prepare("DELETE FROM jobseeker_profiles WHERE user_id = ?")->execute([$seekerId]);
    $db->prepare("DELETE FROM users WHERE id = ? OR email = ?")->execute([$seekerId, $email]);
    
    // Clean seeded test assessment if we created it
    $db->prepare("DELETE FROM assessment_questions WHERE assessment_id IN (SELECT id FROM skill_assessments WHERE slug = 'assessment-test-eval')")->execute();
    $db->prepare("DELETE FROM skill_assessments WHERE slug = 'assessment-test-eval'")->execute();
}

cleanupAssessmentTest($db, $testUserEmail, $seekerId, $profileId);

try {
    // 1. Setup mock user and profile
    echo "1. Initializing test jobseeker and profile in database...\n";
    
    $db->prepare("INSERT INTO users (id, full_name, email, mobile, password_hash, role, status, email_verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
       ->execute([$seekerId, 'Jane Tester', $testUserEmail, '8308078888', password_hash('pass', PASSWORD_BCRYPT), ROLE_JOBSEEKER, 'active', 1]);
       
    $db->prepare("INSERT INTO jobseeker_profiles (id, user_id, profile_headline) VALUES (?, ?, ?)")
       ->execute([$profileId, $seekerId, 'PHP QA Engineer']);

    // Set active session variables
    $_SESSION['user_id'] = $seekerId;
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    $_SESSION['user_name'] = 'Jane Tester';
    $_SESSION['logged_in'] = true;

    // 2. Setup mock assessment details
    echo "\n2. Seeding test assessment and question records...\n";
    
    $db->prepare("INSERT INTO skill_assessments (title, slug, description, passing_score, is_active) VALUES (?, ?, ?, ?, ?)")
       ->execute(['Automation Test Assessment', 'assessment-test-eval', 'Evaluates automated testing pipelines', 50, 1]);
    $assessmentId = $db->lastInsertId();

    // Insert 2 questions
    $db->prepare("INSERT INTO assessment_questions (assessment_id, question_text, option_a, option_b, option_c, option_d, correct_option) VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute([$assessmentId, 'What tool runs CLI commands?', 'run_command', 'grep_search', 'list_dir', 'read_url', 'A']);
    $q1Id = $db->lastInsertId();

    $db->prepare("INSERT INTO assessment_questions (assessment_id, question_text, option_a, option_b, option_c, option_d, correct_option) VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute([$assessmentId, 'What is the default mysql port?', '8000', '3306', '8080', '443', 'B']);
    $q2Id = $db->lastInsertId();

    // 3. Take assessment (controller rendering questions check)
    echo "\n3. Testing take() assessment action (fetching questions)...\n";
    $controller = new TestAssessmentController();
    $controller->take('assessment-test-eval');

    if ($controller->viewPath !== 'jobseeker.take-assessment' || empty($controller->viewData['questions'])) {
        throw new Exception("Assessment questions failed to load or render properly.");
    }
    if (count($controller->viewData['questions']) !== 2) {
        throw new Exception("Wrong number of questions loaded. Found: " . count($controller->viewData['questions']));
    }
    echo "   ✅ Pass: Questions correctly loaded and passed to rendering layout.\n";

    // 4. Submit with passing score (100% correct answers)
    echo "\n4. Testing submit() grading algorithm (simulating PASS, 100% score)...\n";
    
    $csrfToken = Session::generateCsrfToken();
    $_POST[CSRF_TOKEN_NAME] = $csrfToken;
    $_POST['answers'] = [
        $q1Id => 'A', // correct
        $q2Id => 'B'  // correct
    ];
    $_SERVER['REQUEST_METHOD'] = 'POST';

    $controller->submit('assessment-test-eval');

    if ($controller->viewPath !== 'jobseeker.assessment-result') {
        throw new Exception("Failed to route to assessment result view: " . $controller->flashMessage);
    }

    $resultData = $controller->viewData;
    if ($resultData['score'] !== 100 || $resultData['passed'] !== 1) {
        throw new Exception("Grading mismatch on 100% answers. Score: {$resultData['score']}%, Passed: {$resultData['passed']}");
    }

    // Verify database saved attempt
    $attStmt = $db->prepare("SELECT * FROM assessment_attempts WHERE user_id = ? AND assessment_id = ? LIMIT 1");
    $attStmt->execute([$seekerId, $assessmentId]);
    $attempt = $attStmt->fetch();
    if (!$attempt || (int)$attempt['score'] !== 100 || (int)$attempt['passed'] !== 1) {
        throw new Exception("Saved database attempt records mismatch.");
    }

    // Verify verified skill reward mapping
    // Slug 'assessment-test-eval' maps to display name 'Assessment Test Eval' (by ucwords match rule in Controller)
    $skillStmt = $db->prepare("SELECT * FROM jobseeker_skills WHERE profile_id = ? AND skill_name = ? LIMIT 1");
    $skillStmt->execute([$profileId, 'Assessment Test Eval']);
    $skill = $skillStmt->fetch();
    if (!$skill || (int)$skill['is_verified'] !== 1 || $skill['proficiency_level'] !== 'expert') {
        throw new Exception("Skill was not marked as expert verified on user profile.");
    }
    echo "   ✅ Pass: Grading algorithm calculated 100% score, persisted to DB, and rewarded expert skill badge.\n";

    // 5. Submit with failing score (0% score)
    echo "\n5. Testing submit() grading algorithm (simulating FAIL, 0% score)...\n";
    $db->prepare("DELETE FROM assessment_attempts WHERE user_id = ? AND assessment_id = ?")->execute([$seekerId, $assessmentId]);
    $_SESSION['assessment_attempt'] = [];
    
    // Setup inputs
    $_POST['answers'] = [
        $q1Id => 'B', // wrong
        $q2Id => 'A'  // wrong
    ];

    $controller->viewPath = null;
    $controller->submit('assessment-test-eval');

    if ($controller->viewPath !== 'jobseeker.assessment-result') {
        throw new Exception("Failed to route to assessment result view on failure submission.");
    }

    $resultData2 = $controller->viewData;
    if ($resultData2['score'] !== 0 || $resultData2['passed'] !== 0) {
        throw new Exception("Grading mismatch on incorrect answers. Score: {$resultData2['score']}%, Passed: {$resultData2['passed']}");
    }

    // Verify database saved fail attempt
    $failStmt = $db->prepare("SELECT COUNT(*) as cnt FROM assessment_attempts WHERE user_id = ? AND score = 0 AND passed = 0");
    $failStmt->execute([$seekerId]);
    if ($failStmt->fetch()['cnt'] < 1) {
        throw new Exception("Failing attempt record was not saved to database.");
    }
    echo "   ✅ Pass: Grading algorithm calculated 0% score and saved failure details.\n";

    // 6. Cleanup
    echo "\n6. Cleaning up database records...\n";
    cleanupAssessmentTest($db, $testUserEmail, $seekerId, $profileId);
    echo "   ✅ Pass: Test tables cleaned.\n";

    echo "\n🎉 ALL ASSESSMENT EVALUATION FLOW TESTS PASSED SUCCESSFULLY! 🎉\n";

} catch (Exception $e) {
    echo "❌ TEST RUN FAILED: " . $e->getMessage() . "\n";
    cleanupAssessmentTest($db, $testUserEmail, $seekerId, $profileId);
    exit(1);
}
