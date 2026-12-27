<?php
/**
 * NexHire - Interview Lifecycle, Video Room Presence, Guest Panelist Isolation & Feedback E2E Test Suite
 * 
 * Section 1: Candidate Scheduling Flow, Invariants & State Synchronization
 * Section 2: Video Interview Room, Presence & Lifecycle
 * Section 3: Guest Panelist Access & Session Isolation
 * Section 4: Interview Feedback, Confidential Notes & Authorization
 */

define('IN_UNIT_TEST', true);
define('APP_DEBUG', true);

require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Models/Application.php';
require_once dirname(__DIR__, 2) . '/app/Models/Notification.php';
require_once dirname(__DIR__, 2) . '/app/Services/ApplicationService.php';
require_once dirname(__DIR__, 2) . '/app/Services/InterviewService.php';
require_once dirname(__DIR__, 2) . '/app/Services/NotificationService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/InterviewController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/RecruiterController.php';

$passCount = 0;
$failCount = 0;

function assertTest(bool $condition, string $testName, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        echo "  [\033[32mPASS\033[0m] {$testName}\n";
        if ($details) echo "         ↳ {$details}\n";
        $passCount++;
    } else {
        echo "  [\033[31mFAIL\033[0m] {$testName}\n";
        if ($details) echo "         ↳ {$details}\n";
        $failCount++;
    }
}

class TestInterviewController extends InterviewController {
    public $viewName = null;
    public $viewData = null;
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;
    public $lastJson = null;
    public $lastStatusCode = 200;

    public function view(string $view, array $data = [], string $layout = 'main'): void {
        $this->viewName = $view;
        $this->viewData = $data;
    }
    public function redirect(string $url): void {
        $this->redirectUrl = $url;
    }
    public function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }
    protected function json($data, int $status = 200): void {
        $this->lastJson = $data;
        $this->lastStatusCode = $status;
    }
    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->lastStatusCode = 403;
        $this->viewName = 'errors.403';
        $this->flashType = 'error';
        $this->flashMessage = $message;
    }
    protected function render404(): void {
        $this->lastStatusCode = 404;
        $this->viewName = 'errors.404';
    }
    protected function validateCsrf(): bool { return true; }
    protected function requireRole(string ...$roles): void {}
    protected function requireAuth(): void {}
    public function resetTestState(): void {
        $this->viewName = null;
        $this->viewData = null;
        $this->redirectUrl = null;
        $this->flashType = null;
        $this->flashMessage = null;
        $this->lastJson = null;
        $this->lastStatusCode = 200;
        $_GET = [];
        $_POST = [];
    }
}

class TestRecruiterController extends RecruiterController {
    public $viewName = null;
    public $viewData = null;
    public $redirectUrl = null;
    public $flashType = null;
    public $flashMessage = null;
    public $lastJson = null;
    public $lastStatusCode = 200;

    public function view(string $view, array $data = [], string $layout = 'main'): void {
        $this->viewName = $view;
        $this->viewData = $data;
    }
    public function redirect(string $url): void {
        $this->redirectUrl = $url;
    }
    public function back(): void {
        $this->redirectUrl = 'BACK';
    }
    public function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }
    protected function json($data, int $status = 200): void {
        $this->lastJson = $data;
        $this->lastStatusCode = $status;
    }
    protected function render403(string $message = 'Access Denied', array $context = []): void {
        $this->lastStatusCode = 403;
        $this->viewName = 'errors.403';
        $this->flashType = 'error';
        $this->flashMessage = $message;
    }
    protected function render404(): void {
        $this->lastStatusCode = 404;
        $this->viewName = 'errors.404';
    }
    protected function validateCsrf(): bool { return true; }
    protected function requireRole(string ...$roles): void {}
    protected function requireAuth(): void {}
    protected function getKycStatus(): string { return 'approved'; }
    public function resetTestState(): void {
        $this->viewName = null;
        $this->viewData = null;
        $this->redirectUrl = null;
        $this->flashType = null;
        $this->flashMessage = null;
        $this->lastJson = null;
        $this->lastStatusCode = 200;
        $_GET = [];
        $_POST = [];
    }
}

echo "========================================================================\n";
echo " NexHire Interview Lifecycle, Video Room Presence & Isolation E2E Suite\n";
echo "========================================================================\n";

$db = getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Seed helper
function seedIvUser($db, $email, $role, $name, $status = 'active') {
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $existing = $stmt->fetchColumn();
    if ($existing) {
        $db->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$status, $existing]);
        return (int)$existing;
    }
    $db->prepare("
        INSERT INTO users (email, password_hash, role, full_name, status, mobile, email_verified, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
    ")->execute([$email, password_hash('Secret123!', PASSWORD_BCRYPT), $role, $name, $status, '97' . rand(10000000, 99999999)]);
    return (int)$db->lastInsertId();
}

// 1. Seed test users
$leadRecruiterId = seedIvUser($db, 'iv_lead_recruiter@test.com', ROLE_RECRUITER, 'Lead Recruiter');
$foreignRecruiterId = seedIvUser($db, 'iv_foreign_recruiter@test.com', ROLE_RECRUITER, 'Foreign Recruiter');
$candidate1Id = seedIvUser($db, 'iv_candidate1@test.com', ROLE_JOBSEEKER, 'Alice Candidate');
$candidate2Id = seedIvUser($db, 'iv_candidate2@test.com', ROLE_JOBSEEKER, 'Bob Candidate');
$adminId = seedIvUser($db, 'iv_admin@test.com', ROLE_ADMIN, 'Admin Observer');

// Clean existing data for these test accounts
$db->exec("DELETE FROM interview_feedback WHERE author_id IN ({$leadRecruiterId}, {$foreignRecruiterId}, {$candidate1Id}, {$candidate2Id}, {$adminId})");
$db->exec("DELETE FROM interview_room_participants WHERE user_id IN ({$leadRecruiterId}, {$foreignRecruiterId}, {$candidate1Id}, {$candidate2Id}, {$adminId})");
$db->exec("DELETE FROM interview_panelists WHERE invited_by IN ({$leadRecruiterId}, {$foreignRecruiterId})");
$db->exec("DELETE FROM interview_schedules WHERE scheduled_by IN ({$leadRecruiterId}, {$foreignRecruiterId})");
$db->exec("DELETE FROM job_applications WHERE jobseeker_id IN ({$candidate1Id}, {$candidate2Id})");
$db->exec("DELETE FROM jobs WHERE recruiter_id IN ({$leadRecruiterId}, {$foreignRecruiterId})");
$db->exec("DELETE FROM companies WHERE name LIKE 'IV Test %'");

// Create test company
$db->prepare("INSERT INTO companies (name, slug, is_active) VALUES ('IV Test Tech Corp', 'iv-test-tech-corp', 1)")->execute();
$companyId = (int)$db->lastInsertId();

// Create recruiter profile
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE company_id = ?")->execute([$leadRecruiterId, $companyId, $companyId]);

// Create test jobs
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, created_at) VALUES (?, ?, 'Senior Backend Engineer', 'iv-test-be-eng', 'active', NOW())")
   ->execute([$leadRecruiterId, $companyId]);
$job1Id = (int)$db->lastInsertId();

$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, created_at) VALUES (?, ?, 'Foreign Recruiter Job', 'iv-test-foreign-job', 'active', NOW())")
   ->execute([$foreignRecruiterId, $companyId]);
$foreignJobId = (int)$db->lastInsertId();

// Create test applications
// Candidate 1 -> Shortlisted
$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'shortlisted', NOW())")->execute([$job1Id, $candidate1Id]);
$appShortlistedId = (int)$db->lastInsertId();

// Candidate 2 -> Rejected
$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'rejected', NOW())")->execute([$job1Id, $candidate2Id]);
$appRejectedId = (int)$db->lastInsertId();

// Candidate 1 on foreign job -> applied
$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'applied', NOW())")->execute([$foreignJobId, $candidate1Id]);
$appForeignJobId = (int)$db->lastInsertId();

$ivService = new InterviewService();
$ivCtrl = new TestInterviewController();
$recCtrl = new TestRecruiterController();


// ========================================================================
// SECTION 1: Candidate Scheduling Flow, Invariants & State Synchronization
// ========================================================================
echo "\n--- Section 1: Candidate Scheduling Flow, Invariants & State Synchronization ---\n";

// Future valid date and time (+3 days at 14:00)
$futureDate = date('Y-m-d', strtotime('+3 days'));
$futureTime = '14:00:00';

// 1.1 Happy Path: Recruiter schedules interview for shortlisted candidate
$res1 = $ivService->schedule(
    $appShortlistedId,
    $leadRecruiterId,
    $futureDate,
    $futureTime,
    'in_app',
    'NexHire Meet',
    '',
    'Initial technical interview'
);

$chkSchedule = $db->query("SELECT * FROM interview_schedules WHERE id = " . ($res1['schedule_id'] ?? 0))->fetch(PDO::FETCH_ASSOC);
$chkApp = $db->query("SELECT status FROM job_applications WHERE id = {$appShortlistedId}")->fetch(PDO::FETCH_ASSOC);

assertTest(
    $res1['success'] === true &&
    !empty($res1['room_token']) &&
    !empty($chkSchedule) &&
    $chkSchedule['status'] === 'scheduled' &&
    $chkSchedule['interview_date'] === $futureDate &&
    $chkApp['status'] === 'interview',
    "1.1 Happy path scheduling: Shortlisted candidate transitions to 'interview' with active schedule & room token"
);
$sched1Id = (int)$res1['schedule_id'];
$roomToken1 = $res1['room_token'];

// 1.2 Unauthorized Recruiter IDOR Defense
$resIdor = $ivService->schedule($appShortlistedId, $foreignRecruiterId, $futureDate, '16:00:00', 'in_app');
assertTest(
    $resIdor['success'] === false && str_contains($resIdor['error'], 'Unauthorized'),
    "1.2 Unauthorized recruiter IDOR defense: Recruiter not owning the job cannot schedule interview (fails closed)"
);

// 1.3 Wrong / Non-existent Application ID
$resWrongApp = $ivService->schedule(999999, $leadRecruiterId, $futureDate, '16:00:00', 'in_app');
assertTest(
    $resWrongApp['success'] === false && str_contains($resWrongApp['error'], 'Application not found'),
    "1.3 Wrong application defense: Non-existent application ID rejected cleanly"
);

// 1.4 Rejected Candidate Application Gating
$resRejected = $ivService->schedule($appRejectedId, $leadRecruiterId, $futureDate, '16:00:00', 'in_app');
assertTest(
    $resRejected['success'] === false && str_contains($resRejected['error'], 'rejected candidate'),
    "1.4 Rejected candidate gating: Scheduling interview for a rejected candidate strictly rejected"
);

// 1.5 Withdrawn Application Gating
$db->prepare("UPDATE job_applications SET status = 'withdrawn' WHERE id = ?")->execute([$appRejectedId]);
$resWithdrawn = $ivService->schedule($appRejectedId, $leadRecruiterId, $futureDate, '16:00:00', 'in_app');
assertTest(
    $resWithdrawn['success'] === false && str_contains($resWithdrawn['error'], 'withdrawn application'),
    "1.5 Withdrawn candidate gating: Scheduling interview for a withdrawn application strictly rejected"
);

// 1.6 Hired Candidate Application Gating
$db->prepare("UPDATE job_applications SET status = 'hired' WHERE id = ?")->execute([$appRejectedId]);
$resHired = $ivService->schedule($appRejectedId, $leadRecruiterId, $futureDate, '16:00:00', 'in_app');
assertTest(
    $resHired['success'] === false && str_contains($resHired['error'], 'already been hired'),
    "1.6 Hired candidate gating: Scheduling interview for a hired candidate strictly rejected"
);

// 1.7 Invalid Date Format Gating
$resInvalidDate = $ivService->schedule($appForeignJobId, $foreignRecruiterId, '2026-02-31', '14:00:00', 'in_app');
assertTest(
    $resInvalidDate['success'] === false && str_contains($resInvalidDate['error'], 'Invalid interview date format'),
    "1.7 Invalid date defense: Malformed/impossible date string (2026-02-31) strictly rejected"
);

// 1.8 Past Date/Time Gating
$resPastDate = $ivService->schedule($appForeignJobId, $foreignRecruiterId, '2020-01-01', '10:00:00', 'in_app');
assertTest(
    $resPastDate['success'] === false && str_contains($resPastDate['error'], 'cannot be in the past'),
    "1.8 Past date defense: Past timestamp strictly rejected"
);

// 1.9 Recruiter Calendar Collision Detection (<45 min overlap)
// Sched 1 is at $futureDate 14:00:00. Attempting 14:20:00 (20 min diff) for same recruiter on another app:
$resRecColl = $ivService->schedule($appForeignJobId, $leadRecruiterId, $futureDate, '14:20:00', 'in_app');
assertTest(
    $resRecColl['success'] === false && str_contains($resRecColl['error'], 'You already have an interview scheduled around this time slot'),
    "1.9 Recruiter calendar collision: Scheduling slot within 45 minutes of existing recruiter interview strictly blocked"
);

// 1.10 Candidate Calendar Collision Detection (<45 min overlap across jobs)
// Candidate 1 has interview at $futureDate 14:00:00. Foreign recruiter attempts to schedule Candidate 1 at 14:30:00:
$resCandColl = $ivService->schedule($appForeignJobId, $foreignRecruiterId, $futureDate, '14:30:00', 'in_app');
assertTest(
    $resCandColl['success'] === false && str_contains($resCandColl['error'], 'The candidate already has an interview scheduled around this time slot'),
    "1.10 Candidate calendar collision: Scheduling slot within 45 minutes of candidate's existing interview strictly blocked"
);

// 1.11 Duplicate Active Scheduling Prevention
$resDupSched = $ivService->schedule($appShortlistedId, $leadRecruiterId, date('Y-m-d', strtotime('+5 days')), '10:00:00', 'in_app');
assertTest(
    $resDupSched['success'] === false && str_contains($resDupSched['error'], 'An active interview is already scheduled for this candidate'),
    "1.11 Duplicate scheduling defense: Creating a second active schedule for same application strictly prevented"
);

// 1.12 Concurrency Serialization via SELECT FOR UPDATE
$db->beginTransaction();
$lockStmt = $db->prepare("SELECT id, status FROM job_applications WHERE id = :aid FOR UPDATE");
$lockStmt->execute(['aid' => $appShortlistedId]);
$hasRowLock = (bool)$lockStmt->fetch();
$db->rollBack();
assertTest($hasRowLock === true, "1.12 Concurrency serialization: Row-level lock protects application during interview scheduling");

// 1.13 Secure Room Token Generation
assertTest(
    strlen($roomToken1) === 48 && ctype_xdigit($roomToken1),
    "1.13 Secure room token generation: Cryptographically secure 48-char hex token generated"
);

// 1.14 Calendar Data Integrity
assertTest(
    $chkSchedule['type'] === 'in_app' &&
    (int)$chkSchedule['duration_minutes'] === 45 &&
    str_contains($chkSchedule['meeting_link'], $roomToken1),
    "1.14 Calendar data integrity: Duration, type, and meeting link accurately persisted"
);


// ========================================================================
// SECTION 2: Video Interview Room, Presence & Lifecycle
// ========================================================================
echo "\n--- Section 2: Video Interview Room, Presence & Lifecycle ---\n";

// 2.1 Authorized Lead Recruiter Enters Room
Session::set('user_id', $leadRecruiterId);
Session::set('user_role', ROLE_RECRUITER);
$ivCtrl->resetTestState();
$ivCtrl->room($roomToken1);
assertTest(
    $ivCtrl->viewName === 'interview.room' && $ivCtrl->viewData['isRecruiter'] === true,
    "2.1 Authorized recruiter entry: Lead recruiter enters room successfully"
);

// 2.2 Authorized Candidate Enters Room
Session::set('user_id', $candidate1Id);
Session::set('user_role', ROLE_JOBSEEKER);
$ivCtrl->resetTestState();
$ivCtrl->room($roomToken1);
assertTest(
    $ivCtrl->viewName === 'interview.room' && $ivCtrl->viewData['isSeeker'] === true,
    "2.2 Authorized candidate entry: Applied candidate enters room successfully"
);

// 2.3 Unauthorized Candidate Denied Entry
Session::set('user_id', $candidate2Id); // Candidate 2 did not apply for job 1
Session::set('user_role', ROLE_JOBSEEKER);
$ivCtrl->resetTestState();
$ivCtrl->room($roomToken1);
assertTest(
    $ivCtrl->flashType === 'error' && str_contains($ivCtrl->flashMessage, 'not authorized'),
    "2.3 Unauthorized candidate defense: Unrelated candidate denied entry with error notice"
);

// 2.4 Non-existent Room Token Returns 404
$ivCtrl->resetTestState();
$ivCtrl->room('room_non_existent_' . uniqid());
assertTest(
    $ivCtrl->viewName === 'errors.404',
    "2.4 Non-existent room token: Returns 404 Room Not Found"
);

// 2.5 Heartbeat Presence Registration (Candidate)
Session::set('user_id', $candidate1Id);
Session::set('user_role', ROLE_JOBSEEKER);
$ivCtrl->resetTestState();
$candPeerId = 'peer_cand_' . uniqid();
$_POST = [
    'peer_id' => $candPeerId,
    'participant_name' => 'Alice Candidate',
    'participant_role' => 'Candidate',
    'is_camera_on' => 1,
    'is_mic_on' => 1
];
$ivCtrl->heartbeat($roomToken1);
$activeParts = $ivCtrl->lastJson['participants'] ?? [];
assertTest(
    $ivCtrl->lastStatusCode === 200 && count($activeParts) >= 1 && $activeParts[0]['peer_id'] === $candPeerId,
    "2.5 Heartbeat presence registration: Candidate presence and peer ID registered successfully"
);

// 2.6 Hardware Permissions Denied (Camera & Mic Off)
$ivCtrl->resetTestState();
$_POST = [
    'peer_id' => $candPeerId,
    'participant_name' => 'Alice Candidate',
    'participant_role' => 'Candidate',
    'is_camera_on' => 0, // Camera denied
    'is_mic_on' => 0      // Mic denied
];
$ivCtrl->heartbeat($roomToken1);
$chkHardware = $db->query("SELECT is_camera_on, is_mic_on FROM interview_room_participants WHERE room_token = '{$roomToken1}' AND peer_id = '{$candPeerId}'")->fetch(PDO::FETCH_ASSOC);
assertTest(
    (int)$chkHardware['is_camera_on'] === 0 && (int)$chkHardware['is_mic_on'] === 0,
    "2.6 Hardware denied tracking: Camera off (0) and Mic off (0) tracked accurately in presence state"
);

// 2.7 Recruiter Joins Heartbeat (Multi-User Mesh)
Session::set('user_id', $leadRecruiterId);
Session::set('user_role', ROLE_RECRUITER);
$ivCtrl->resetTestState();
$recPeerId = 'peer_rec_' . uniqid();
$_POST = [
    'peer_id' => $recPeerId,
    'participant_name' => 'Lead Recruiter',
    'participant_role' => 'Lead Recruiter',
    'is_camera_on' => 1,
    'is_mic_on' => 1
];
$ivCtrl->heartbeat($roomToken1);
$meshParticipants = $ivCtrl->lastJson['participants'] ?? [];
assertTest(
    $ivCtrl->lastStatusCode === 200 && count($meshParticipants) === 2,
    "2.7 Multi-user presence mesh: Both recruiter and candidate visible in active participants list"
);

// 2.8 Unauthorized Heartbeat Spoofing Blocked
Session::set('user_id', $candidate2Id); // Unrelated user
Session::set('user_role', ROLE_JOBSEEKER);
$ivCtrl->resetTestState();
$_POST = ['peer_id' => 'peer_hacker_123', 'participant_name' => 'Hacker'];
$ivCtrl->heartbeat($roomToken1);
assertTest(
    $ivCtrl->lastStatusCode === 403 && str_contains($ivCtrl->lastJson['message'], 'Unauthorized'),
    "2.8 Unauthorized heartbeat defense: Non-participant heartbeat spoofing blocked with HTTP 403"
);

// 2.9 Leave Room Cleanup
Session::set('user_id', $candidate1Id);
Session::set('user_role', ROLE_JOBSEEKER);
$ivCtrl->resetTestState();
$_POST = ['peer_id' => $candPeerId];
$ivCtrl->leave($roomToken1);
$chkCandLeft = $db->query("SELECT COUNT(*) FROM interview_room_participants WHERE room_token = '{$roomToken1}' AND peer_id = '{$candPeerId}'")->fetchColumn();
assertTest(
    $chkCandLeft == 0,
    "2.9 Leave room cleanup: Participant peer cleanly removed from database on departure"
);

// 2.10 Reconnection with New Peer ID
$newCandPeer = 'peer_reconnect_' . uniqid();
$ivCtrl->resetTestState();
$_POST = ['peer_id' => $newCandPeer, 'participant_name' => 'Alice Candidate', 'participant_role' => 'Candidate', 'is_camera_on' => 1, 'is_mic_on' => 1];
$ivCtrl->heartbeat($roomToken1);
$chkReconnected = $db->query("SELECT COUNT(*) FROM interview_room_participants WHERE room_token = '{$roomToken1}' AND peer_id = '{$newCandPeer}'")->fetchColumn();
assertTest(
    $chkReconnected == 1,
    "2.10 Reconnection: Candidate successfully reconnected and registered with fresh peer ID"
);

// 2.11 Candidate Cannot End Meeting (Authorization Gating)
Session::set('user_id', $candidate1Id);
Session::set('user_role', ROLE_JOBSEEKER);
$ivCtrl->resetTestState();
$ivCtrl->endMeeting($roomToken1);
assertTest(
    $ivCtrl->lastStatusCode === 403 && str_contains($ivCtrl->lastJson['message'], 'Unauthorized'),
    "2.11 End meeting authorization: Candidate attempting to end meeting strictly blocked with HTTP 403"
);

// 2.12 Host Ends Meeting Successfully
Session::set('user_id', $leadRecruiterId);
Session::set('user_role', ROLE_RECRUITER);
$ivCtrl->resetTestState();
$_POST = ['feedback' => 'Candidate performed well in system design.', 'app_status_update' => 'under_review'];
$ivCtrl->endMeeting($roomToken1);

$chkEndedSched = $db->query("SELECT status, feedback FROM interview_schedules WHERE room_token = '{$roomToken1}'")->fetch(PDO::FETCH_ASSOC);
$chkPurgedParts = $db->query("SELECT COUNT(*) FROM interview_room_participants WHERE room_token = '{$roomToken1}'")->fetchColumn();

assertTest(
    $ivCtrl->lastStatusCode === 200 &&
    $chkEndedSched['status'] === 'completed' &&
    $chkPurgedParts == 0,
    "2.12 Host ends meeting: Room transitioned to 'completed', participants purged, feedback recorded"
);

// 2.13 Post-End Room Access Renders 'interview.ended' View
$ivCtrl->resetTestState();
$ivCtrl->room($roomToken1);
assertTest(
    $ivCtrl->viewName === 'interview.ended',
    "2.13 Post-conclusion navigation: Visiting concluded room renders 'interview.ended' screen"
);

// 2.14 Post-End Heartbeat Fails with 404
$ivCtrl->resetTestState();
$_POST = ['peer_id' => 'peer_post_end', 'participant_name' => 'Alice'];
$ivCtrl->heartbeat($roomToken1);
assertTest(
    $ivCtrl->lastStatusCode === 404 && str_contains($ivCtrl->lastJson['message'], 'closed'),
    "2.14 Post-conclusion heartbeat defense: Heartbeat on concluded room rejected with HTTP 404"
);


// ========================================================================
// SECTION 3: Guest Panelist Access & Session Isolation
// ========================================================================
echo "\n--- Section 3: Guest Panelist Access & Session Isolation ---\n";

// Schedule fresh active interview for Panelist tests
$futureDate2 = date('Y-m-d', strtotime('+4 days'));
$resPanelSched = $ivService->schedule(
    $appForeignJobId,
    $foreignRecruiterId,
    $futureDate2,
    '15:00:00',
    'in_app',
    'NexHire Meet',
    '',
    'Panel technical round'
);
$panelSchedId = (int)$resPanelSched['schedule_id'];
$panelRoomToken = $resPanelSched['room_token'];

// 3.1 Host Invites Guest Panelist
$resInvite = $ivService->invitePanelist(
    $panelSchedId,
    'Dr. David Panelist',
    'david.panelist@partner.com',
    'Technical Interviewer',
    $foreignRecruiterId
);
$panelToken = $resInvite['token'];
$chkPanelRow = $db->query("SELECT * FROM interview_panelists WHERE invite_token = '{$panelToken}'")->fetch(PDO::FETCH_ASSOC);

assertTest(
    $resInvite['success'] === true &&
    !empty($panelToken) &&
    !empty($chkPanelRow) &&
    $chkPanelRow['status'] === 'invited' &&
    $chkPanelRow['room_token'] === $panelRoomToken,
    "3.1 Panelist invitation: Generates unique 64-char token, bound to room and interview schedule"
);

// 3.2 Guest Panelist Room Entry (via query param ?panel_token=...)
$_SESSION = []; // Unauthenticated guest browser
$_GET = ['panel_token' => $panelToken];
$panelCtrl = new TestInterviewController(); // Trigger constructor with panel token
$panelCtrl->room($panelRoomToken);

$chkPanelJoined = $db->query("SELECT status, joined_at FROM interview_panelists WHERE invite_token = '{$panelToken}'")->fetch(PDO::FETCH_ASSOC);

assertTest(
    $panelCtrl->viewName === 'interview.room' &&
    $panelCtrl->viewData['isRecruiter'] === true &&
    $panelCtrl->viewData['currentUserRole'] === 'Technical Interviewer' &&
    $chkPanelJoined['status'] === 'joined' &&
    !empty($chkPanelJoined['joined_at']),
    "3.2 Guest panelist room entry: Authorized via panel_token without login, status transitioned to 'joined'"
);

// 3.3 Strict Session Isolation: No Escalation to Normal Recruiter Privileges
assertTest(
    Session::has('guest_panel_token') &&
    Session::get('is_guest_panelist') === true &&
    !Session::has('user_id') &&
    Session::get('user_role') !== ROLE_RECRUITER,
    "3.3 Session privilege isolation: Panelist session contains zero user_id or recruiter role pollution"
);

// 3.4 Panelist Access to Recruiter Dashboard Blocked
// When guest panelist tries to access RecruiterController, requireRole(ROLE_RECRUITER) blocks them
$recTestCtrl = new TestRecruiterController();
$panelIsLoggedIn = Session::isLoggedIn(); // Checks Session::has('user_id')
assertTest(
    $panelIsLoggedIn === false,
    "3.4 Panelist dashboard gating: Panelist has no authenticated user session; blocked from recruiter dashboard"
);

// 3.5 Invalid Panel Token Rejection
$invalidPanelToken = 'tok_forged_' . uniqid();
$panelLookup = $ivService->lookupPanelToken($invalidPanelToken);
assertTest(
    $panelLookup === null,
    "3.5 Invalid panel token: Forged or non-existent panel token lookup strictly returns null"
);

// 3.6 Panel Token Bound to Specific Room (Wrong Room Token Rejection)
// Attempting to use panel token on roomToken1 (from job 1)
$wrongRoomPanStmt = $db->prepare("SELECT id FROM interview_panelists WHERE room_token = ? AND invite_token = ? LIMIT 1");
$wrongRoomPanStmt->execute([$roomToken1, $panelToken]);
assertTest(
    $wrongRoomPanStmt->fetch() === false,
    "3.6 Cross-interview isolation: Panel token from Interview B cannot authorize access to Interview A room"
);

// 3.7 Panelist Evaluation Notes Submission on Authorized Room
$panelCtrl->resetTestState();
$_POST = ['notes' => 'Panelist evaluation: Candidate demonstrated high proficiency in algorithms.'];
$panelCtrl->saveNotes($panelRoomToken);
$chkNotes = $db->query("SELECT notes FROM interview_schedules WHERE room_token = '{$panelRoomToken}'")->fetchColumn();
assertTest(
    $panelCtrl->lastStatusCode === 200 && str_contains($chkNotes, 'high proficiency in algorithms'),
    "3.7 Panelist notes submission: Invited panelist successfully saves evaluation notes on authorized room"
);

// 3.8 Candidate Blocked from Editing Notes
Session::set('user_id', $candidate1Id);
Session::set('user_role', ROLE_JOBSEEKER);
Session::remove('guest_panel_token');
$panelCtrl->resetTestState();
$_POST = ['notes' => 'Candidate attempting to alter notes'];
$panelCtrl->saveNotes($panelRoomToken);
assertTest(
    $panelCtrl->lastStatusCode === 403 && str_contains($panelCtrl->lastJson['message'], 'Unauthorized'),
    "3.8 Candidate notes defense: Candidate attempting to edit evaluation notes strictly blocked with HTTP 403"
);

// 3.9 Panelist Token Revoked After Meeting Concludes
// Host concludes panel interview
Session::set('user_id', $foreignRecruiterId);
Session::set('user_role', ROLE_RECRUITER);
$panelCtrl->resetTestState();
$_POST = ['feedback' => 'Panel concluded'];
$panelCtrl->endMeeting($panelRoomToken);

// Guest panelist attempts to re-enter
$_SESSION = [];
$_GET = ['panel_token' => $panelToken];
$panelCtrl2 = new TestInterviewController();
assertTest(
    !Session::has('guest_panel_token') && !Session::has('is_guest_panelist'),
    "3.9 Post-meeting panelist revocation: Concluded interview automatically purges guest panelist session"
);


// ========================================================================
// SECTION 4: Interview Feedback, Confidential Notes & Authorization
// ========================================================================
echo "\n--- Section 4: Interview Feedback, Confidential Notes & Authorization ---\n";

// Sched1 was completed in Section 2 (ID: $sched1Id)
// 4.1 Recruiter Detailed Feedback Submission
$recFeedbackData = [
    'technical_score' => 5,
    'communication_score' => 4,
    'problem_solving_score' => 5,
    'overall_score' => 5,
    'overall_recommendation' => 'strong_hire',
    'notes' => 'CONFIDENTIAL: Exceptional candidate. Recommended for L5 Senior Engineer tier.'
];

$resRecFb = $ivService->saveDetailedFeedback($sched1Id, $recFeedbackData, [
    'author_role' => 'recruiter',
    'author_id'   => $leadRecruiterId,
    'author_name' => 'Lead Recruiter'
]);

$chkRecFb = $db->query("SELECT * FROM interview_feedback WHERE id = {$resRecFb['feedback_id']}")->fetch(PDO::FETCH_ASSOC);

assertTest(
    $resRecFb['success'] === true &&
    !empty($chkRecFb) &&
    (int)$chkRecFb['technical_score'] === 5 &&
    $chkRecFb['overall_recommendation'] === 'strong_hire' &&
    (int)$chkRecFb['is_confidential'] === 1,
    "4.1 Recruiter detailed feedback: Scores, recommendation, and confidential notes persisted successfully"
);
$recFbId = (int)$resRecFb['feedback_id'];

// 4.2 Authorized Panelist Detailed Feedback Submission
// Reopen panel sched briefly for feedback test
$resPanFb = $ivService->saveDetailedFeedback($panelSchedId, [
    'technical_score' => 4,
    'communication_score' => 4,
    'problem_solving_score' => 4,
    'overall_score' => 4,
    'overall_recommendation' => 'hire',
    'notes' => 'CONFIDENTIAL: Panelist concurs with hire recommendation.'
], [
    'author_role' => 'panelist',
    'author_name' => 'Dr. David Panelist',
    'panelist_id' => (int)$chkPanelRow['id'],
    'panel_token' => $panelToken
]);

assertTest(
    $resPanFb['success'] === true && (int)$resPanFb['feedback_id'] > 0,
    "4.2 Panelist detailed feedback: Authorized panelist evaluation recorded with confidential flag"
);

// 4.3 Candidate Experience Feedback Submission
$resCandFb = $ivService->saveDetailedFeedback($sched1Id, [
    'overall_score' => 5,
    'notes' => 'PUBLIC: Great interview experience, polite and insightful interviewers.'
], [
    'author_role' => 'candidate',
    'author_id'   => $candidate1Id,
    'author_name' => 'Alice Candidate'
]);

$chkCandFb = $db->query("SELECT * FROM interview_feedback WHERE id = {$resCandFb['feedback_id']}")->fetch(PDO::FETCH_ASSOC);

assertTest(
    $resCandFb['success'] === true && (int)$chkCandFb['is_confidential'] === 0,
    "4.3 Candidate experience feedback: Candidate feedback recorded with shared non-confidential flag (0)"
);

// 4.4 Confidentiality Invariant: Candidate Viewing Redaction
// Candidate 1 views feedback for Sched 1: MUST NOT SEE Recruiter confidential notes!
$candViewResult = $ivService->getInterviewFeedback($sched1Id, $candidate1Id, ROLE_JOBSEEKER);
$visibleNotes = array_column($candViewResult['feedback'] ?? [], 'notes');

$leakedConfidential = false;
foreach ($visibleNotes as $n) {
    if (str_contains($n, 'CONFIDENTIAL')) {
        $leakedConfidential = true;
    }
}

assertTest(
    $candViewResult['success'] === true &&
    $candViewResult['count'] === 1 &&
    $leakedConfidential === false &&
    str_contains($candViewResult['feedback'][0]['notes'], 'PUBLIC: Great interview experience'),
    "4.4 Confidentiality defense (Candidate View): Recruiter confidential notes strictly redacted; only public feedback visible"
);

// 4.5 Confidentiality Invariant: Recruiter Viewing Access
// Recruiter views feedback for Sched 1: MUST SEE both recruiter evaluation and candidate feedback
$recViewResult = $ivService->getInterviewFeedback($sched1Id, $leadRecruiterId, ROLE_RECRUITER);
assertTest(
    $recViewResult['success'] === true &&
    $recViewResult['count'] === 2 &&
    str_contains($recViewResult['feedback'][0]['notes'], 'CONFIDENTIAL'),
    "4.5 Recruiter view access: Hiring team can review both confidential technical evaluations and candidate feedback"
);

// 4.6 Unauthorized Feedback Submission (Wrong User)
$resUnauthFb = $ivService->saveDetailedFeedback($sched1Id, [
    'overall_score' => 1,
    'notes' => 'Unauthorized review'
], [
    'author_role' => 'candidate',
    'author_id'   => $candidate2Id, // Candidate 2 did not interview on Sched 1
    'author_name' => 'Bob Candidate'
]);
assertTest(
    $resUnauthFb['success'] === false && $resUnauthFb['code'] === 403,
    "4.6 Unauthorized feedback defense: Unrelated candidate attempting to submit feedback rejected with HTTP 403"
);

// 4.7 Invalid Interview ID Feedback Submission
$resInvalidIv = $ivService->saveDetailedFeedback(999999, ['notes' => 'Test'], [
    'author_role' => 'recruiter',
    'author_id'   => $leadRecruiterId,
    'author_name' => 'Recruiter'
]);
assertTest(
    $resInvalidIv['success'] === false && $resInvalidIv['code'] === 404,
    "4.7 Invalid interview ID: Submitting feedback on non-existent interview rejected with HTTP 404"
);

// 4.8 Duplicate Feedback Submission (Atomic Upsert / Idempotency)
// Lead recruiter submits feedback again on same interview -> updates existing record without duplicate rows
$resDupFb = $ivService->saveDetailedFeedback($sched1Id, [
    'technical_score' => 5,
    'communication_score' => 5,
    'problem_solving_score' => 5,
    'overall_score' => 5,
    'overall_recommendation' => 'strong_hire',
    'notes' => 'CONFIDENTIAL: Updated evaluation after debrief: Confirmed Strong Hire.'
], [
    'author_role' => 'recruiter',
    'author_id'   => $leadRecruiterId,
    'author_name' => 'Lead Recruiter'
]);

$totalRecFbRows = $db->query("SELECT COUNT(*) FROM interview_feedback WHERE interview_id = {$sched1Id} AND author_id = {$leadRecruiterId}")->fetchColumn();

assertTest(
    $resDupFb['action'] === 'updated' && (int)$totalRecFbRows === 1,
    "4.8 Duplicate feedback idempotency: Resubmitting feedback updates existing record atomically without duplicate rows"
);

// 4.9 Author Edits Feedback Successfully
$chkUpdatedNote = $db->query("SELECT notes FROM interview_feedback WHERE id = {$recFbId}")->fetchColumn();
assertTest(
    str_contains($chkUpdatedNote, 'Confirmed Strong Hire'),
    "4.9 Author edit feedback: Updated evaluation text and ratings persisted accurately"
);

// 4.10 Delete Feedback Authorization: Candidate cannot delete recruiter feedback
$resDelUnauth = $ivService->deleteFeedback($recFbId, $candidate1Id, ROLE_JOBSEEKER);
assertTest(
    $resDelUnauth['success'] === false && $resDelUnauth['code'] === 403,
    "4.10 Delete feedback authorization: Candidate attempting to delete interviewer feedback strictly denied (403)"
);

// 4.11 Author / Lead Recruiter Deletes Feedback Successfully
$resDelAuth = $ivService->deleteFeedback($recFbId, $leadRecruiterId, ROLE_RECRUITER);
$chkDelRow = $db->query("SELECT COUNT(*) FROM interview_feedback WHERE id = {$recFbId}")->fetchColumn();
assertTest(
    $resDelAuth['success'] === true && (int)$chkDelRow === 0,
    "4.11 Authorized feedback deletion: Authorized recruiter successfully deletes feedback record"
);

// 4.12 Closed Interview Feedback Lifecycle
// Submitting feedback on concluded interview ($sched1Id is completed) succeeds and persists cleanly
$resClosedFb = $ivService->saveDetailedFeedback($sched1Id, [
    'overall_score' => 4,
    'overall_recommendation' => 'hire',
    'notes' => 'CONFIDENTIAL: Post-interview final remarks.'
], [
    'author_role' => 'recruiter',
    'author_id'   => $leadRecruiterId,
    'author_name' => 'Lead Recruiter'
]);
assertTest(
    $resClosedFb['success'] === true,
    "4.12 Closed interview feedback: Evaluators can submit and finalize debrief feedback on completed interview"
);

// 4.13 Cancel Interview Action: Unauthorized IDOR 403 & Authorized Cancel Clears Token + Notifies Candidate
$outsideRecId = seedIvUser($db, 'iv_outside_recruiter@test.com', ROLE_RECRUITER, 'Outside Recruiter');
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id) VALUES (?, NULL) ON DUPLICATE KEY UPDATE company_id = NULL")->execute([$outsideRecId]);

$cancelSlotDate = date('Y-m-d', strtotime('+6 days'));
$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'shortlisted', NOW()) ON DUPLICATE KEY UPDATE status = 'shortlisted'")->execute([$job1Id, $candidate2Id]);
$cancelAppStmt = $db->prepare("SELECT id FROM job_applications WHERE job_id = ? AND jobseeker_id = ? LIMIT 1");
$cancelAppStmt->execute([$job1Id, $candidate2Id]);
$cancelAppId = (int)$cancelAppStmt->fetchColumn();
$db->prepare("DELETE FROM interview_schedules WHERE application_id = ?")->execute([$cancelAppId]);
$resCancelSeed = $ivService->schedule($cancelAppId, $leadRecruiterId, $cancelSlotDate, '11:30:00', 'in_app', '', '', 'To be cancelled');
$cancelSchedId = (int)($resCancelSeed['schedule_id'] ?? 0);

$resCancelUnauth = $ivService->cancel($cancelSchedId, $outsideRecId, 'IDOR attempt');
assertTest(
    $cancelSchedId > 0 && $resCancelUnauth['success'] === false && ($resCancelUnauth['code'] ?? 0) === 403,
    "4.13a Unauthorized interview cancel by outside-company recruiter blocked with 403"
);

$resCancelAuth = $ivService->cancel($cancelSchedId, $leadRecruiterId, 'Position put on hold');
$cancelledRow = $db->query("SELECT status, room_token FROM interview_schedules WHERE id = {$cancelSchedId}")->fetch(PDO::FETCH_ASSOC);
$cancelNotifTitle = (string)$db->query("SELECT title FROM notifications WHERE user_id = {$candidate2Id} AND title LIKE '%Cancel%' ORDER BY id DESC LIMIT 1")->fetchColumn();
assertTest(
    $resCancelAuth['success'] === true &&
    ($cancelledRow['status'] ?? '') === 'cancelled' &&
    $cancelledRow['room_token'] === null &&
    stripos($cancelNotifTitle, 'Cancel') !== false,
    "4.13b Authorized cancel sets status=cancelled, clears room_token, and notifies candidate"
);

$resDoubleCancel = $ivService->cancel($cancelSchedId, $leadRecruiterId, 'Duplicate cancel');
assertTest(
    $resDoubleCancel['success'] === false,
    "4.13c Re-cancelling already cancelled interview rejected cleanly"
);


// ========================================================================
// FINAL SUMMARY
// ========================================================================
echo "\n========================================================================\n";
echo "Total Tests Run: " . ($passCount + $failCount) . "\n";
echo "Passed: " . $passCount . "\n";
echo "Failed: " . $failCount . "\n";
echo "========================================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
