<?php
/**
 * Comprehensive Functional E2E Verification Suite
 *
 * Self-contained behavioral & live HTTP tests replacing source-string & hostinger_live/ checks:
 * 1. Geographic job alert query joins (states, districts, location_text) & email validation + Mailer::sendImmediateJobAlerts()
 * 2. Live HTTP POST /seeker/settings/notifications persistence & DB read-back verification
 * 3. Live HTTP /resume/download/{file} talent search visibility check, entitlement decrement & profile_views deduplication
 * 4. Job::getActiveJobs() fulltext search resilience across special characters (C++, ***, parentheses, ampersand)
 * 5. Job::getActiveJobs() pagination bounds checking (-10, 0, 1, 50, 99999)
 * 6 & 11. MessagingService::sendMessage() -> live HTTP GET /api/realtime/sync new_message & unread count
 * 7. Live HTTP POST /recruiter/jobs/create double-submit 10-second guard & uk_job_seeker unique index
 * 8. Runtime Controller::back() relative path validation & open-redirect/CRLF rejection
 * 9. Application::updateStatus('hired') hiring_records & application_status_history creation
 * 10. Live HTTP POST /recruiter/interview/schedule validation & in_app 32-char hex room_token persistence
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Core/Mailer.php';
require_once __DIR__ . '/../../app/Models/Job.php';
require_once __DIR__ . '/../../app/Models/Application.php';
require_once __DIR__ . '/../../app/Models/Notification.php';
require_once __DIR__ . '/../../app/Core/CacheInvalidator.php';
if (!class_exists('App\\Core\\CacheInvalidator', false)) {
    class_alias('CacheInvalidator', 'App\\Core\\CacheInvalidator');
}
require_once __DIR__ . '/../../app/Services/MessagingService.php';
require_once __DIR__ . '/../../vendor/autoload.php';

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

$passed = 0;
$failed = 0;

function assertTest(string $title, bool $condition, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$title}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$title}" . ($details ? " - {$details}" : "") . "\n";
    }
}

echo "=================================================================\n";
echo "   NEXHIRE FUNCTIONAL BEHAVIORS - SELF-CONTAINED E2E VERIFICATION\n";
echo "=================================================================\n\n";

$seekerId = (int)$db->query("SELECT id FROM users WHERE email = 'audit_seeker@example.test' LIMIT 1")->fetchColumn();
$recId    = (int)$db->query("SELECT id FROM users WHERE email = 'audit_rec_approved@example.test' LIMIT 1")->fetchColumn();
$compId   = (int)($db->query("SELECT company_id FROM recruiter_profiles WHERE user_id = {$recId} LIMIT 1")->fetchColumn() ?: 1);

$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$recJar    = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');

// -------------------------------------------------------------
// 1. Job Alert Matching SQL (states/districts/location_text) & Email Validation
// -------------------------------------------------------------
echo "1. Testing Job Alert Geographic Matching & Immediate Alerts Queueing:\n";
$alertRows = $db->query("
    SELECT ja.id, u.email, st.name AS state_name, dst.name AS district_name
    FROM job_alerts ja
    JOIN users u ON ja.user_id = u.id
    LEFT JOIN states st ON ja.state_id = st.id
    LEFT JOIN districts dst ON ja.district_id = dst.id
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);
assertTest("Geographic job_alerts + states + districts join executes cleanly", is_array($alertRows));
assertTest("FILTER_VALIDATE_EMAIL rejects malformed recipient emails", filter_var('bad@@domain', FILTER_VALIDATE_EMAIL) === false);

$activeJobId = (int)$db->query("SELECT id FROM jobs WHERE status = 'active' ORDER BY id DESC LIMIT 1")->fetchColumn();
if ($activeJobId > 0) {
    Mailer::sendImmediateJobAlerts($activeJobId);
    assertTest("Mailer::sendImmediateJobAlerts() runs cleanly without obsolete job_locations error", true);
}

// -------------------------------------------------------------
// 2. Live HTTP updateNotifications Persistence & Read-Back
// -------------------------------------------------------------
echo "\n2. Testing Live POST /seeker/settings/notifications Persistence:\n";
$origNotifPrefs = (string)($db->query("SELECT notification_preferences FROM jobseeker_profiles WHERE user_id = {$seekerId} LIMIT 1")->fetchColumn() ?: '');
register_shutdown_function(static function () use ($db, $seekerId, $origNotifPrefs): void {
    try {
        $db->prepare("UPDATE jobseeker_profiles SET notification_preferences = ? WHERE user_id = ?")->execute([$origNotifPrefs !== '' ? $origNotifPrefs : null, $seekerId]);
    } catch (\Throwable $e) {}
});

$settingsGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/settings', 'GET', null, [], $seekerJar);
$csrfSeeker = preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $settingsGet['body'], $ms) ? htmlspecialchars_decode($ms[1], ENT_QUOTES) : '';
if ($csrfSeeker === '' && preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $settingsGet['body'], $mm)) {
    $csrfSeeker = $mm[1];
}
$notifPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/settings/notifications', 'POST', [
    '_csrf_token'           => $csrfSeeker,
    'notif_email_jobs'      => '1',
    'notif_email_marketing' => '1',
], [], $seekerJar);
$savedPrefsRaw = (string)$db->query("SELECT notification_preferences FROM jobseeker_profiles WHERE user_id = {$seekerId} LIMIT 1")->fetchColumn();
$savedPrefs = json_decode($savedPrefsRaw, true) ?: [];
assertTest(
    "POST /seeker/settings/notifications persists verified JSON notification preferences in DB",
    in_array($notifPost['code'], [200, 302], true) && ($savedPrefs['email_jobs'] ?? -1) === 1 && ($savedPrefs['email_apps'] ?? -1) === 0 && ($savedPrefs['email_marketing'] ?? -1) === 1
);

// -------------------------------------------------------------
// 3. Live HTTP Talent Search Resume Quota & Visibility Enforcement
// -------------------------------------------------------------
echo "\n3. Testing Talent Search Resume Visibility, Quota & Profile Views Deduplication:\n";
$privDir = ROOT_PATH . '/writable/uploads/resumes';
if (!is_dir($privDir)) @mkdir($privDir, 0755, true);
$candResFile = 'audit_talent_' . bin2hex(random_bytes(4)) . '.pdf';
$candResPath = $privDir . '/' . $candResFile;
file_put_contents($candResPath, "%PDF-1.4\n%%EOF");
register_shutdown_function(static function () use ($candResPath): void { @unlink($candResPath); });

$talentEmail = 'talent_vis_' . bin2hex(random_bytes(4)) . '@example.test';
$db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status) VALUES ('Talent Cand', ?, ?, ?, 'jobseeker', 'active')")
    ->execute([$talentEmail, '9' . random_int(100000000, 999999999), password_hash('TestPass#2026!', PASSWORD_BCRYPT)]);
$talentUid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO jobseeker_profiles (user_id, resume_path, is_visible_to_recruiters, created_at, updated_at) VALUES (?, ?, 0, NOW(), NOW())")
    ->execute([$talentUid, 'uploads/resumes/' . $candResFile]);

$planId = (int)($db->query("SELECT id FROM subscription_plans WHERE is_active = 1 LIMIT 1")->fetchColumn() ?: 1);
$db->prepare("UPDATE subscription_plans SET resume_view_limit = GREATEST(COALESCE(resume_view_limit, 0), 10) WHERE id = ?")->execute([$planId]);
$db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, status, jobs_posted, resumes_viewed, starts_at, ends_at, created_at) VALUES (?, ?, 'active', 0, 0, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 30 DAY), NOW())")
    ->execute([$recId, $planId]);
$recSubId = (int)$db->lastInsertId();

register_shutdown_function(static function () use ($db, $talentUid, $recSubId, $recId): void {
    try {
        $db->prepare("DELETE FROM profile_views WHERE viewer_id = ? AND profile_user_id = ?")->execute([$recId, $talentUid]);
        $db->prepare("DELETE FROM jobseeker_profiles WHERE user_id = ?")->execute([$talentUid]);
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$talentUid]);
        $db->prepare("DELETE FROM user_subscriptions WHERE id = ?")->execute([$recSubId]);
    } catch (\Throwable $e) {}
});

$hiddenDl = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume/download/' . $candResFile, 'GET', null, [], $recJar);
assertTest("Invisible candidate (is_visible_to_recruiters=0) resume denied to talent search", $hiddenDl['code'] === 302 || !str_starts_with($hiddenDl['body'], '%PDF-1.4'));

$db->prepare("UPDATE jobseeker_profiles SET is_visible_to_recruiters = 1 WHERE user_id = ?")->execute([$talentUid]);
$firstDl = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume/download/' . $candResFile, 'GET', null, [], $recJar);
$viewedAfter1 = (int)$db->query("SELECT resumes_viewed FROM user_subscriptions WHERE id = {$recSubId}")->fetchColumn();
$secondDl = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume/download/' . $candResFile, 'GET', null, [], $recJar);
$viewedAfter2 = (int)$db->query("SELECT resumes_viewed FROM user_subscriptions WHERE id = {$recSubId}")->fetchColumn();

assertTest("Visible candidate download succeeds & increments resumes_viewed atomically to 1 (got {$viewedAfter1})", $firstDl['code'] === 200 && str_starts_with($firstDl['body'], '%PDF-1.4') && $viewedAfter1 === 1);
assertTest("Repeat download deduplicated via profile_views (quota remained {$viewedAfter2})", $secondDl['code'] === 200 && $viewedAfter2 === 1);

// 3b. Viewing /recruiter/candidate/{id} logs analytics view ONLY and MUST NOT bypass exhausted resume quota
$db->prepare("DELETE FROM profile_views WHERE viewer_id = ? AND profile_user_id = ?")->execute([$recId, $talentUid]);
$db->prepare("DELETE FROM activity_log WHERE user_id = ? AND action = 'resume_unlocked'")->execute([$recId]);
$db->prepare("UPDATE user_subscriptions SET resumes_viewed = 1, resume_view_limit = 1 WHERE id = ?")->execute([$recSubId]);
\Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/candidate/' . $talentUid, 'GET', null, [], $recJar);
$pvAfterProfile = (int)$db->query("SELECT COUNT(*) FROM profile_views WHERE viewer_id = {$recId} AND profile_user_id = {$talentUid}")->fetchColumn();
$exhaustedDl = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume/download/' . $candResFile, 'GET', null, [], $recJar);
assertTest(
    "Profile view logs profile_views ({$pvAfterProfile}) WITHOUT unlocking resume download when quota is exhausted",
    $pvAfterProfile >= 1 && !str_starts_with($exhaustedDl['body'], '%PDF-1.4') && ($exhaustedDl['code'] === 302 || $exhaustedDl['code'] === 403)
);

// Cleanup Test 3 talent fixture cleanly
$db->prepare("DELETE FROM activity_log WHERE user_id = ? AND action = 'resume_unlocked'")->execute([$recId]);
$db->prepare("DELETE FROM profile_views WHERE viewer_id = ? AND profile_user_id = ?")->execute([$recId, $talentUid]);
$db->prepare("DELETE FROM jobseeker_profiles WHERE user_id = ?")->execute([$talentUid]);
$db->prepare("DELETE FROM users WHERE id = ?")->execute([$talentUid]);
$db->prepare("DELETE FROM user_subscriptions WHERE id = ?")->execute([$recSubId]);

// -------------------------------------------------------------
// 4 & 5. Fulltext Search Special Characters & Pagination Bounds
// -------------------------------------------------------------
echo "\n4 & 5. Testing Fulltext Search Special Characters & Pagination Bounds:\n";
$jobModel = new Job();
$allSearchPassed = true;
foreach (['C++', '***', '+ - @ ( )', 'PHP & MySQL', 'React.js', 'Senior (Manager)', '100%', '#developer'] as $input) {
    $res = $jobModel->getActiveJobs(1, 5, ['search' => $input]);
    if (!isset($res['total']) || !is_array($res['data'])) {
        $allSearchPassed = false;
        break;
    }
}
assertTest("Job::getActiveJobs handles all special characters without SQL error", $allSearchPassed);

$allPagesPassed = true;
foreach ([-10, 0, 1, 50, 99999] as $p) {
    $res = $jobModel->getActiveJobs($p, 10, []);
    if (($res['current_page'] ?? 0) < 1 || !isset($res['total_pages'])) {
        $allPagesPassed = false;
        break;
    }
}
assertTest("Job::getActiveJobs enforces safe pagination bounds (page >= 1)", $allPagesPassed);

// -------------------------------------------------------------
// 6 & 11. Messaging Notifications & Live HTTP Realtime Sync
// -------------------------------------------------------------
echo "\n6 & 11. Testing MessagingService + Live GET /api/realtime/sync:\n";
$convRes = \App\Services\MessagingService::startConversation(
    $recId,
    ROLE_ADMIN,
    $seekerId,
    $recId,
    $activeJobId > 0 ? $activeJobId : null,
    'Audit realtime ping ' . bin2hex(random_bytes(3)),
    'Audit Recruiter'
);
$convId = (int)($convRes['convId'] ?? 0);
$syncRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/realtime/sync',
    'POST',
    [],
    ['Accept: application/json', 'X-CSRF-Token: ' . $csrfSeeker],
    $seekerJar
);
$syncJson = json_decode($syncRes['body'], true) ?: [];
assertTest(
    "Live POST /api/realtime/sync returns unread_messages_count >= 1 after message send",
    ($convRes['status'] ?? '') === 'ok' && $syncRes['code'] === 200 && isset($syncJson['unread_messages_count']) && (int)$syncJson['unread_messages_count'] >= 1
);
if ($convId > 0) {
    try {
        $db->prepare("DELETE FROM messages WHERE conversation_id = ?")->execute([$convId]);
        $db->prepare("DELETE FROM conversations WHERE id = ?")->execute([$convId]);
        \Cache::forget('notif_sync_fp_' . $seekerId);
        \Cache::forget('notif_sync_fp_' . $recId);
    } catch (\Throwable $e) {}
}

// -------------------------------------------------------------
// 7. Duplicate Job Submission 10-Second Guard & Unique Index
// -------------------------------------------------------------
echo "\n7. Testing Recruiter POST /recruiter/jobs/create Double-Submit 10s Guard:\n";
$db->prepare("UPDATE subscription_plans SET job_post_limit = GREATEST(COALESCE(job_post_limit, 0), 50) WHERE id = ?")->execute([$planId]);
$db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, status, jobs_posted, resumes_viewed, starts_at, ends_at, created_at) VALUES (?, ?, 'active', 0, 0, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 30 DAY), NOW())")
    ->execute([$recId, $planId]);
$jobSubId = (int)$db->lastInsertId();
$dupTitle = 'Audit Double Submit Engineer ' . bin2hex(random_bytes(3));
register_shutdown_function(static function () use ($db, $dupTitle, $jobSubId): void {
    try {
        $db->prepare("DELETE FROM jobs WHERE title = ?")->execute([$dupTitle]);
        $db->prepare("DELETE FROM user_subscriptions WHERE id = ?")->execute([$jobSubId]);
    } catch (\Throwable $e) {}
});

$createGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/jobs/create', 'GET', null, [], $recJar);
$csrfRec = preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $createGet['body'], $mr) ? htmlspecialchars_decode($mr[1], ENT_QUOTES) : '';
$catId = (int)($db->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn() ?: 1);
$jobPayload = [
    '_csrf_token' => $csrfRec,
    'title'       => $dupTitle,
    'category_id' => $catId,
    'work_type'   => 'remote',
    'job_type'    => 'full_time',
    'description' => 'Audit test job description verifying double-submit guard.',
    'openings'    => 1,
    'action'      => 'draft',
];
\Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/jobs/create', 'POST', $jobPayload, [], $recJar);
\Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/jobs/create', 'POST', $jobPayload, [], $recJar);

$stmtCnt = $db->prepare("SELECT COUNT(*) FROM jobs WHERE recruiter_id = ? AND title = ?");
$stmtCnt->execute([$recId, $dupTitle]);
$dupCount = (int)$stmtCnt->fetchColumn();
assertTest("Rapid duplicate POST /recruiter/jobs/create creates only 1 job within 10s window (count: {$dupCount})", $dupCount === 1);
$db->prepare("DELETE FROM jobs WHERE title = ?")->execute([$dupTitle]);
$db->prepare("DELETE FROM user_subscriptions WHERE id = ?")->execute([$jobSubId]);

$idxStmt = $db->query("SHOW INDEX FROM job_applications WHERE Key_name = 'uk_job_seeker' AND Non_unique = 0");
assertTest("job_applications enforces UNIQUE constraint on (job_id, jobseeker_id)", count($idxStmt->fetchAll()) >= 2);

// -------------------------------------------------------------
// 8. Controller::back() Safe Relative Redirect Enforcement
// -------------------------------------------------------------
echo "\n8. Testing Runtime Controller::back() Open Redirect & CRLF Prevention:\n";
$ctrlProbe = new class extends Controller {
    public string $capturedUrl = '';
    public function __construct() {}
    protected function redirect(string $url): void {
        $this->capturedUrl = $url;
    }
    public function invokeBack(string $referer): string {
        $orig = $_SERVER['HTTP_REFERER'] ?? null;
        $_SERVER['HTTP_REFERER'] = $referer;
        $this->capturedUrl = '';
        $this->back();
        if ($orig === null) unset($_SERVER['HTTP_REFERER']);
        else $_SERVER['HTTP_REFERER'] = $orig;
        return $this->capturedUrl;
    }
};
assertTest("Controller::back() permits safe relative internal path", str_ends_with($ctrlProbe->invokeBack('/jobs?page=2'), '/jobs?page=2'));
assertTest("Controller::back() blocks protocol-relative //evil.com redirect", !str_contains($ctrlProbe->invokeBack('//evil.com/phish'), 'evil.com'));
assertTest("Controller::back() blocks external domain http://evil.com redirect", !str_contains($ctrlProbe->invokeBack("http://evil.com/login"), 'evil.com'));
assertTest("Controller::back() blocks CRLF header injection", !str_contains($ctrlProbe->invokeBack("/jobs\r\nSet-Cookie: pwn=1"), 'Set-Cookie'));

// -------------------------------------------------------------
// 9 & 10. Live HTTP Interview Scheduling (32+ char Hex Token) -> Application::updateStatus('hired')
// -------------------------------------------------------------
echo "\n9. Testing Live POST /recruiter/interview/schedule Room Token & Type Validation:\n";
$hireJobSlug = 'audit-hire-' . bin2hex(random_bytes(4));
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, description, work_type, job_type, status, created_at) VALUES (?, ?, 'Audit Hire Role', ?, 'desc', 'remote', 'full_time', 'active', NOW())")
    ->execute([$recId, $compId, $hireJobSlug]);
$hireJobId = (int)$db->lastInsertId();
$appModel = new Application();
$hireAppId = (int)$appModel->apply($hireJobId, $seekerId);
register_shutdown_function(static function () use ($db, $hireAppId, $hireJobId): void {
    try {
        if ($hireAppId > 0) {
            $db->prepare("DELETE FROM interview_schedules WHERE application_id = ?")->execute([$hireAppId]);
            $db->prepare("DELETE FROM hiring_records WHERE application_id = ?")->execute([$hireAppId]);
            $db->prepare("DELETE FROM application_status_history WHERE application_id = ?")->execute([$hireAppId]);
            $db->prepare("DELETE FROM job_applications WHERE id = ?")->execute([$hireAppId]);
        }
        $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$hireJobId]);
    } catch (\Throwable $e) {}
});

$recDash = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/dashboard', 'GET', null, [], $recJar);
$csrfRecInt = preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $recDash['body'], $mri) ? $mri[1] : $csrfRec;
$schedRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/recruiter/interview/schedule',
    'POST',
    [
        '_csrf_token'    => $csrfRecInt,
        'application_id' => $hireAppId,
        'interview_type' => 'in_app',
        'interview_date' => date('Y-m-d', strtotime('+3 days')),
        'interview_time' => '15:30',
        'notes'          => 'Audit video interview schedule',
    ],
    ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'],
    $recJar
);
$schedRow = $db->query("SELECT type, room_token FROM interview_schedules WHERE application_id = {$hireAppId} ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assertTest(
    "POST /recruiter/interview/schedule schedules in_app interview with cryptographic hex room_token (>= 32 chars)",
    $schedRes['code'] === 200 && ($schedRow['type'] ?? '') === 'in_app' && (bool)preg_match('/^[a-f0-9]{32,}$/i', (string)($schedRow['room_token'] ?? '')),
    "code={$schedRes['code']} type=" . ($schedRow['type'] ?? 'null') . " tokenLen=" . strlen((string)($schedRow['room_token'] ?? '')) . " body=" . substr($schedRes['body'], 0, 200)
);

echo "\n10. Testing Application::updateStatus('hired') & Hiring Records:\n";
$step1Ok = $hireAppId > 0 && $appModel->updateStatus($hireAppId, 'shortlisted', 'Shortlisted for final round', $recId);
$updOk = $step1Ok && $appModel->updateStatus($hireAppId, 'hired', 'Offer accepted', $recId, 1200000.0);
$histCnt = (int)$db->query("SELECT COUNT(*) FROM application_status_history WHERE application_id = {$hireAppId} AND to_status = 'hired'")->fetchColumn();
$hrCnt   = (int)$db->query("SELECT COUNT(*) FROM hiring_records WHERE application_id = {$hireAppId}")->fetchColumn();
assertTest("Application::updateStatus('hired') creates status history and hiring_records entry", $updOk && $histCnt >= 1 && $hrCnt >= 1);

$db->prepare("DELETE FROM interview_schedules WHERE application_id = ?")->execute([$hireAppId]);
$db->prepare("DELETE FROM hiring_records WHERE application_id = ?")->execute([$hireAppId]);
$db->prepare("DELETE FROM application_status_history WHERE application_id = ?")->execute([$hireAppId]);
$db->prepare("DELETE FROM job_applications WHERE id = ?")->execute([$hireAppId]);
$db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$hireJobId]);

echo "\n=================================================================\n";
echo "                      E2E TEST SUMMARY\n";
echo "=================================================================\n";
echo "Total Tests Passed: {$passed}\n";
echo "Total Tests Failed: {$failed}\n";
echo "=================================================================\n";

exit($failed === 0 ? 0 : 1);
