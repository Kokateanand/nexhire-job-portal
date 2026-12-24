<?php
/**
 * NexHire - Verification Test Script for Chatbot Flows
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Validator.php';
require_once dirname(__DIR__, 2) . '/app/Core/CaptchaService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/ChatbotController.php';

// Mock Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = [];

// Subclass ChatbotController to bypass exit calls
class TestChatbotController extends ChatbotController {
    public $jsonResponse = null;
    public $jsonStatusCode = null;

    protected function json(array $data, int $statusCode = 200): void {
        $this->jsonResponse = $data;
        $this->jsonStatusCode = $statusCode;
    }
}

echo "=== NexHire Help Chatbot Assistant Test Suite ===\n\n";

$db = getDB();

try {
    $bot = new TestChatbotController();
    $csrfToken = Session::generateCsrfToken();
    $_POST[CSRF_TOKEN_NAME] = $csrfToken;
    $_SERVER['REQUEST_METHOD'] = 'POST';

    // Clear rate limits
    $storageDir = dirname(__DIR__, 2) . '/writable/rate_limits';
    if (is_dir($storageDir)) {
        array_map('unlink', glob("$storageDir/*.json"));
    }

    // ── TEST 1: Jobseeker Heuristics Response ──
    echo "1. Testing Job Seeker message heuristics...\n";
    $_SESSION['user_id'] = 500;
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    $_SESSION['user_name'] = 'Alice Seeker';
    $_SESSION['logged_in'] = true;

    $_POST['message'] = 'How can I build my resume?';
    $bot->jsonResponse = null;
    $bot->message();

    if (!$bot->jsonResponse || !$bot->jsonResponse['success']) {
        throw new Exception("Chatbot message action failed.");
    }
    if (!str_contains($bot->jsonResponse['reply'], 'Resume Builder')) {
        throw new Exception("Expected resume builder advice, got: " . $bot->jsonResponse['reply']);
    }
    if (!in_array('ATS Resume Builder', $bot->jsonResponse['suggestions'])) {
        throw new Exception("Missing ATS Resume Builder recommendation suggestion.");
    }
    echo "   ✅ Pass: Jobseeker resume heuristics matched.\n";

    // ── TEST 2: Recruiter Heuristics Response ──
    echo "\n2. Testing Recruiter message heuristics...\n";
    $_SESSION['user_id'] = 600;
    $_SESSION['user_role'] = ROLE_RECRUITER;
    $_SESSION['user_name'] = 'Bob Recruiter';

    $_POST['message'] = 'I want to post a new job opening';
    $bot->jsonResponse = null;
    if (is_dir($storageDir)) {
        array_map('unlink', glob("$storageDir/*.json"));
    }
    $bot->message();

    if (!$bot->jsonResponse || !$bot->jsonResponse['success']) {
        throw new Exception("Chatbot message action failed.");
    }
    if (!str_contains($bot->jsonResponse['reply'], 'post new job openings')) {
        throw new Exception("Expected job posting advice, got: " . $bot->jsonResponse['reply']);
    }
    echo "   ✅ Pass: Recruiter job post heuristics matched.\n";

    // ── TEST 3: Feedback Rating Insertion ──
    echo "\n3. Testing Feedback rating storage...\n";
    $_POST['user_message'] = 'Tell me about jobs';
    $_POST['bot_reply'] = 'Browse active job listings';
    $_POST['rating'] = 'like';
    
    if (is_dir($storageDir)) {
        array_map('unlink', glob("$storageDir/*.json"));
    }
    $bot->jsonResponse = null;
    $bot->feedback();

    if (!$bot->jsonResponse || !$bot->jsonResponse['success']) {
        throw new Exception("Chatbot feedback endpoint failed.");
    }

    // Verify database row
    $feedStmt = $db->prepare("SELECT * FROM chatbot_feedback WHERE user_message = ? AND rating = 'like' LIMIT 1");
    $feedStmt->execute(['Tell me about jobs']);
    $feed = $feedStmt->fetch();
    if (!$feed) {
        throw new Exception("Feedback row was not inserted into chatbot_feedback table.");
    }
    echo "   ✅ Pass: Chatbot thumbs rating stored in database.\n";

    // ── TEST 4: Support Ticket Login Restriction & Creation ──
    echo "\n4. Testing Contact/Support Ticket permissions (Login Required)...\n";
    
    // Clear session to test guest rejection (provide valid bot traps + guest mock CAPTCHA so email/auth gate executes)
    $db->prepare("DELETE FROM contact_messages WHERE subject = ?")->execute(['Trouble accessing AI Tools']);
    $_SESSION = [];
    $csrfToken = Session::generateCsrfToken();
    $tsGuest = (string)(time() - 5);
    $tokGuest = 'mock_chatbot_guest_' . uniqid();
    CaptchaService::clearConsumedTokens();
    CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
    $_POST[CSRF_TOKEN_NAME] = $csrfToken;
    $_POST['subject'] = 'Guest ticket attempt';
    $_POST['message'] = 'Should fail because guest is not logged in.';
    $_POST['website_hp'] = '';
    $_POST['_form_key'] = 'support_modal';
    $_POST['_form_ts'] = $tsGuest;
    $_POST['_form_sig'] = CaptchaService::signFormTimestamp('support_modal', $tsGuest);
    $_POST['g-recaptcha-response'] = $tokGuest;
    $_POST['cf-turnstile-response'] = $tokGuest;
    
    if (is_dir($storageDir)) {
        array_map('unlink', glob("$storageDir/*.json"));
    }
    $bot->jsonResponse = null;
    $bot->ticket();
    CaptchaService::setMockResponse(null);

    if ($bot->jsonResponse && $bot->jsonResponse['success'] === false && $bot->jsonStatusCode === 401) {
        echo "   ✅ Pass: Guest user ticket submission correctly rejected (Login Required).\n";
    } else {
        throw new Exception("Guest ticket was not rejected with 401: " . json_encode($bot->jsonResponse));
    }

    // Now test with Authenticated User
    $testUser = $db->query("SELECT id, email, full_name FROM users WHERE role = 'jobseeker' LIMIT 1")->fetch();
    if (!$testUser) {
        throw new Exception("No jobseeker user found for testing.");
    }
    $_SESSION['user_id'] = (int)$testUser['id'];
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    $_SESSION['user_name'] = $testUser['full_name'];
    $_SESSION['logged_in'] = true;

    $tsAuth = (string)(time() - 5);
    $_POST['subject'] = 'Trouble accessing AI Tools';
    $_POST['message'] = 'My cover letter generation keeps showing a loading spinner.';
    $_POST['type'] = 'ticket';
    $_POST['priority'] = 'high';
    $_POST['website_hp'] = '';
    $_POST['_form_key'] = 'support_modal';
    $_POST['_form_ts'] = $tsAuth;
    $_POST['_form_sig'] = CaptchaService::signFormTimestamp('support_modal', $tsAuth);

    if (is_dir($storageDir)) {
        array_map('unlink', glob("$storageDir/*.json"));
    }
    $bot->jsonResponse = null;
    $bot->ticket();

    if (!$bot->jsonResponse || !$bot->jsonResponse['success']) {
        throw new Exception("Chatbot ticket endpoint failed for logged-in user: " . json_encode($bot->jsonResponse));
    }

    // Verify database row
    $tktStmt = $db->prepare("SELECT * FROM contact_messages WHERE subject = ? AND ticket_type = 'ticket' ORDER BY id DESC LIMIT 1");
    $tktStmt->execute(['Trouble accessing AI Tools']);
    $tkt = $tktStmt->fetch();
    if (!$tkt || $tkt['priority'] !== 'high' || $tkt['email'] !== $testUser['email']) {
        throw new Exception("Support ticket row was not created correctly in contact_messages.");
    }
    echo "   ✅ Pass: Logged-in user support ticket created successfully.\n";

    // ── CLEANUP ──
    echo "\n5. Restoring database state (cleaning test rows)...\n";
    $db->prepare("DELETE FROM chatbot_feedback WHERE user_id = ? OR (user_message = ? AND rating = 'like')")
       ->execute([$_SESSION['user_id'] ?? null, 'Tell me about jobs']);
    $db->prepare("DELETE FROM contact_messages WHERE subject = ?")
       ->execute(['Trouble accessing AI Tools']);
    echo "   ✅ Pass: Database cleaned.\n";

    echo "\n🎉 ALL HELP CHATBOT ASSISTANT TESTS PASSED SUCCESSFULLY! 🎉\n";

} catch (Exception $e) {
    echo "❌ TEST RUN FAILED: " . $e->getMessage() . "\n";
    // Cleanup if failed
    $db->prepare("DELETE FROM chatbot_feedback WHERE user_message = ? AND rating = 'like'")
       ->execute(['Tell me about jobs']);
    $db->prepare("DELETE FROM contact_messages WHERE subject = ?")
       ->execute(['Trouble accessing AI Tools']);
    exit(1);
}
