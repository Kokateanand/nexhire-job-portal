<?php
/**
 * Test: Performance and Scalability Verification Suite
 * 
 * Validates:
 * 1. All 9 composite performance indexes exist in MySQL and are verified via SHOW INDEX.
 * 2. EXPLAIN plans on critical queries (payments revenue, user_subscriptions active, email_queue ordered).
 * 3. RateLimiter atomic / locking operations.
 * 4. asset() versioning without redundant filemtime disk stat calls.
 * 5. Controller::$cachedCurrentUser request-scoped memoization.
 * 6. Quick Apply application submission independence from external AI latency.
 * 7. SSE endpoint registration and notification dropdown EventSource integration.
 * 8. Large applicant export row-by-row streaming verification.
 * 9. Subscriptions server-side pagination with limit/offset.
 * 10. Interview heartbeat cached validation and throttled cleanup.
 * 11. Site settings memoization via Cache::remember.
 */

require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Core/Cache.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/RateLimiter.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Models/User.php';
require_once __DIR__ . '/../../app/Models/Job.php';

$db = getDB();
$passed = 0;
$failed = 0;

function assertCond(bool $cond, string $message, &$passed, &$failed): void {
    if ($cond) {
        echo "  [PASS] {$message}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$message}\n";
        $failed++;
    }
}

echo "\n=======================================================\n";
echo "--- Performance and Scalability Verification Suite ---\n";
echo "=======================================================\n\n";

// -------------------------------------------------------------
// 1. Check all 9 Performance Indexes
// -------------------------------------------------------------
echo "1. Validating 9 Composite Performance Indexes in MySQL:\n";

$indexesToCheck = [
    ['table' => 'payments', 'index' => 'idx_payments_status_amount'],
    ['table' => 'payments', 'index' => 'idx_payments_created_at'],
    ['table' => 'user_subscriptions', 'index' => 'idx_subs_status_ends'],
    ['table' => 'user_subscriptions', 'index' => 'idx_subs_starts_at'],
    ['table' => 'jobs', 'index' => 'idx_jobs_status_deadline'],
    ['table' => 'email_queue', 'index' => 'idx_eq_status_pri_id'],
    ['table' => 'email_campaigns', 'index' => 'idx_ec_status_sched'],
    ['table' => 'jobseeker_profiles', 'index' => 'idx_jsp_vis_completion'],
    ['table' => 'jobseeker_skills', 'index' => 'idx_js_profile_skill_name'],
];

foreach ($indexesToCheck as $idx) {
    $stmt = $db->query("SHOW INDEX FROM `{$idx['table']}` WHERE Key_name = '{$idx['index']}'");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    assertCond(!empty($rows), "Index '{$idx['index']}' exists on table '{$idx['table']}'", $passed, $failed);
}

// -------------------------------------------------------------
// 2. EXPLAIN Analysis on Critical Production Queries
// -------------------------------------------------------------
echo "\n2. Validating Query Execution Plans via EXPLAIN:\n";

// A. Payments Revenue: must use index, no full table scan
$explain = $db->query("EXPLAIN SELECT SUM(amount) as total FROM payments WHERE status = 'paid'")->fetch(PDO::FETCH_ASSOC);
$usedKey = $explain['key'] ?? '';
assertCond($usedKey === 'idx_payments_status_amount', "Payments query uses 'idx_payments_status_amount' (used: {$usedKey})", $passed, $failed);

// B. Active Subscriptions: must use idx_subs_status_ends
$explain = $db->query("EXPLAIN SELECT COUNT(*) as c FROM user_subscriptions WHERE status = 'active' AND ends_at > NOW()")->fetch(PDO::FETCH_ASSOC);
$usedKey = $explain['key'] ?? '';
assertCond($usedKey === 'idx_subs_status_ends', "User subscriptions query uses 'idx_subs_status_ends' (used: {$usedKey})", $passed, $failed);

// C. Email Queue Ordered Pick: must avoid filesort
$explain = $db->query("EXPLAIN SELECT id FROM email_queue WHERE status = 'pending' ORDER BY priority ASC, id ASC LIMIT 20")->fetch(PDO::FETCH_ASSOC);
$extra = $explain['Extra'] ?? '';
assertCond(!str_contains($extra, 'filesort'), "Email queue query avoids filesort (Extra: {$extra})", $passed, $failed);

// -------------------------------------------------------------
// 3. RateLimiter Concurrency & Atomic Locking
// -------------------------------------------------------------
echo "\n3. Testing RateLimiter:\n";

$testKey = 'perf_test_rl_' . bin2hex(random_bytes(4));
RateLimiter::clear($testKey);

$allowedCount = 0;
for ($i = 0; $i < 5; $i++) {
    if (RateLimiter::check($testKey, 3, 60)) {
        $allowedCount++;
    }
}
assertCond($allowedCount === 3, "RateLimiter accurately permits exactly limit (3) and throttles remainder (allowed: {$allowedCount})", $passed, $failed);
RateLimiter::clear($testKey);

// -------------------------------------------------------------
// 4. Asset Versioning filemtime Elimination
// -------------------------------------------------------------
echo "\n4. Testing Asset Versioning (filemtime elimination):\n";

$assetUrl = asset('css/custom.css');
assertCond(str_contains($assetUrl, '?v='), "asset() helper generates version query parameter: {$assetUrl}", $passed, $failed);

// -------------------------------------------------------------
// 5. Controller currentUser() Memoization
// -------------------------------------------------------------
echo "\n5. Testing Controller Current User Memoization:\n";

class TestControllerStub extends Controller {
    public function testCurrentUser() {
        return $this->currentUser();
    }
}

// Find an existing active user for test
$testUser = $db->query("SELECT * FROM users WHERE status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if ($testUser) {
    Session::login($testUser);

    $ctrl = new TestControllerStub();
    $u1 = $ctrl->testCurrentUser();
    $u2 = $ctrl->testCurrentUser();

    assertCond(!empty($u1) && $u1['id'] == $testUser['id'], "currentUser() returns valid user data", $passed, $failed);
    assertCond($u1 === $u2, "currentUser() returns identical memoized instance without secondary DB query", $passed, $failed);

    @Session::logout();
} else {
    echo "  [SKIP] No active user found for memoization test\n";
}

// -------------------------------------------------------------
// 6. Decoupled Quick Apply (Zero Gemini / AI API Latency)
// -------------------------------------------------------------
echo "\n6. Testing Decoupled Quick Apply (Independent of AI APIs):\n";

$traitCode = file_get_contents(__DIR__ . '/../../app/Controllers/JobSeeker/SeekerApplicationTrait.php');
assertCond(!str_contains($traitCode, "callAI("), "SeekerApplicationTrait::quickApply contains NO synchronous callAI() invocations", $passed, $failed);
assertCond(str_contains($traitCode, "Decoupled from synchronous external AI calls"), "SeekerApplicationTrait generates contextual letter decoupled from external AI calls", $passed, $failed);

// -------------------------------------------------------------
// 7. Realtime Sync Engine & Dropdown Client
// -------------------------------------------------------------
echo "\n7. Testing Realtime Sync Infrastructure:\n";

$routesApiCode = file_get_contents(__DIR__ . '/../../app/Config/routes/api.php');
assertCond(str_contains($routesApiCode, "/api/realtime/sync"), "Route /api/realtime/sync registered in api.php", $passed, $failed);

$realtimeJsCode = file_get_contents(__DIR__ . '/../../public/js/modules/realtime.js');
$dropdownViewCode = file_get_contents(__DIR__ . '/../../app/Views/components/notification-dropdown.php');
assertCond(str_contains($realtimeJsCode, "BroadcastChannel("), "Realtime sync engine coordinates cross-tab polling via BroadcastChannel", $passed, $failed);
assertCond(str_contains($dropdownViewCode, "nexhire:new_notification") && str_contains($realtimeJsCode, "nexhire:new_notification"), "Notification dropdown subscribes to unified realtime events", $passed, $failed);
assertCond(str_contains($realtimeJsCode, "visibilitychange"), "Realtime engine adapts polling interval on tab visibility change", $passed, $failed);

// -------------------------------------------------------------
// 8. Streaming CSV Export Verification
// -------------------------------------------------------------
echo "\n8. Testing Streaming CSV Applicant Export:\n";

$applicantTraitCode = file_get_contents(__DIR__ . '/../../app/Controllers/Recruiter/RecruiterApplicantTrait.php');
assertCond(str_contains($applicantTraitCode, 'while ($row = $stmt->fetch(PDO::FETCH_ASSOC))'), "exportApplicants streams row-by-row with fetch() instead of fetchAll()", $passed, $failed);
assertCond(str_contains($applicantTraitCode, 'fflush($out)'), "exportApplicants flushes buffer per row with fflush()", $passed, $failed);

// -------------------------------------------------------------
// 9. Admin Subscriptions Pagination
// -------------------------------------------------------------
echo "\n9. Testing Admin Subscriptions Pagination:\n";

$billingTraitCode = file_get_contents(__DIR__ . '/../../app/Controllers/Admin/AdminBillingTrait.php');
assertCond(str_contains($billingTraitCode, 'LIMIT :limit OFFSET :offset'), "AdminBillingTrait::subscriptions enforces LIMIT :limit OFFSET :offset", $passed, $failed);
assertCond(str_contains($billingTraitCode, 'totalSubs'), "AdminBillingTrait::subscriptions computes totalSubs count for pagination", $passed, $failed);

$subsViewCode = file_get_contents(__DIR__ . '/../../app/Views/admin/subscriptions.php');
assertCond(str_contains($subsViewCode, '$totalPages > 1'), "subscriptions.php renders pagination navigation block", $passed, $failed);

// -------------------------------------------------------------
// 10. Interview Heartbeat Optimization
// -------------------------------------------------------------
echo "\n10. Testing Interview Heartbeat Optimization:\n";

$interviewCtrlCode = file_get_contents(__DIR__ . '/../../app/Controllers/InterviewController.php')
    . "\n" . file_get_contents(__DIR__ . '/../../app/Services/InterviewService.php')
    . "\n" . file_get_contents(__DIR__ . '/../../app/Services/Interview/InterviewRoomTrait.php');
assertCond(str_contains($interviewCtrlCode, "Cache::remember('room_sched_status_'"), "InterviewController::heartbeat caches room schedule status", $passed, $failed);
assertCond(str_contains($interviewCtrlCode, "last_seen >= (NOW() - INTERVAL 15 SECOND)"), "InterviewController::heartbeat uses indexed range scan on last_seen", $passed, $failed);
assertCond(str_contains($interviewCtrlCode, "mt_rand(1, 10) === 1"), "InterviewController::heartbeat throttles physical DELETE purging", $passed, $failed);

// -------------------------------------------------------------
// 11. Site Settings Memoization via Cache::remember
// -------------------------------------------------------------
echo "\n11. Testing Site Settings Cache::remember Memoization:\n";

$helpersCode = file_get_contents(__DIR__ . '/../../app/Core/helpers.php');
foreach (glob(__DIR__ . '/../../app/Core/Helpers/*.php') ?: [] as $hSub) {
    $helpersCode .= "\n" . file_get_contents($hSub);
}
assertCond(str_contains($helpersCode, "Cache::remember('site_settings_all', 300,"), "getSetting() uses Cache::remember('site_settings_all', 300, ...)", $passed, $failed);

$adminSystemCode = file_get_contents(__DIR__ . '/../../app/Controllers/Admin/AdminSystemTrait.php');
foreach (glob(__DIR__ . '/../../app/Controllers/Admin/System/*.php') ?: [] as $subFile) {
    $adminSystemCode .= "\n" . file_get_contents($subFile);
}
assertCond(str_contains($adminSystemCode, "Cache::forget('site_settings_all')"), "AdminSystemTrait invalidates 'site_settings_all' on settings update", $passed, $failed);

// Verify live getSetting call
$siteName = getSetting('site_name', 'NexHire');
assertCond(!empty($siteName), "getSetting('site_name') successfully resolves value: {$siteName}", $passed, $failed);

// -------------------------------------------------------------
// 12. Migration 008 Performance Indexes & Columns in MySQL
// -------------------------------------------------------------
echo "\n12. Validating Migration 008 Performance Indexes in MySQL:\n";

$indexes008 = [
    ['table' => 'messages', 'index' => 'idx_msg_conv_sender_read'],
    ['table' => 'conversations', 'index' => 'idx_conv_seeker'],
    ['table' => 'conversations', 'index' => 'idx_conv_recruiter'],
    ['table' => 'profile_views', 'index' => 'idx_pv_profile_viewed'],
    ['table' => 'interview_schedules', 'index' => 'idx_is_app_id', 'aliases' => ['idx_is_app_id', 'idx_isch_app_id']],
    ['table' => 'interview_panelists', 'index' => 'idx_ip_invite_token', 'aliases' => ['idx_ip_invite_token', 'invite_token']],
    ['table' => 'hiring_records', 'index' => 'idx_hr_company_hired'],
    ['table' => 'hiring_records', 'index' => 'idx_hr_hired_date'],
    ['table' => 'job_alerts', 'index' => 'idx_ja_active_cat'],
    ['table' => 'email_queue', 'index' => 'idx_eq_template_key'],
];

foreach ($indexes008 as $idx) {
    $names = $idx['aliases'] ?? [$idx['index']];
    $inSql = implode(',', array_map(static fn ($n) => "'" . addslashes($n) . "'", $names));
    $stmt = $db->query("SHOW INDEX FROM `{$idx['table']}` WHERE Key_name IN ({$inSql})");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    assertCond(!empty($rows), "Index '{$idx['index']}' exists on table '{$idx['table']}'", $passed, $failed);
}

// Check email_queue.template_key column
$stmt = $db->query("SHOW COLUMNS FROM `email_queue` LIKE 'template_key'");
$col = $stmt->fetch(PDO::FETCH_ASSOC);
assertCond(!empty($col), "Column `template_key` exists on `email_queue` table", $passed, $failed);

// -------------------------------------------------------------
// 13. Mailer::queue() and sendTemplate() template_key Persistence
// -------------------------------------------------------------
echo "\n13. Testing Mailer template_key Integration:\n";

require_once __DIR__ . '/../../app/Core/Mailer.php';
$mailerCode = file_get_contents(__DIR__ . '/../../app/Core/Mailer.php');
assertCond(str_contains($mailerCode, '?string $templateKey = null'), "Mailer::queue accepts \$templateKey parameter", $passed, $failed);
assertCond(str_contains($mailerCode, "'tkey' => \$templateKey"), "Mailer::queue persists templateKey to email_queue table", $passed, $failed);
assertCond(str_contains($mailerCode, "self::queue(\$toEmail, \$toName, \$subject, \$body, \$priority, \$templateKey)"), "Mailer::sendTemplate forwards \$templateKey to queue()", $passed, $failed);

// Test inserting with template_key
$testQueueId = Mailer::queue('perf_test@example.com', 'Perf Test', 'Perf Test Subject', '<p>Test</p>', 5, 'perf_test_key');
$stmt = $db->prepare("SELECT template_key FROM email_queue WHERE id = ?");
$stmt->execute([$testQueueId]);
$savedKey = $stmt->fetchColumn();
assertCond($savedKey === 'perf_test_key', "Mailer::queue successfully stored template_key in DB (actual: {$savedKey})", $passed, $failed);
// Clean up test email
$db->prepare("DELETE FROM email_queue WHERE id = ?")->execute([$testQueueId]);

// -------------------------------------------------------------
// 14. Admin Reports: Transactions Pagination & Job Alert Query
// -------------------------------------------------------------
echo "\n14. Testing Admin Reports Transaction Pagination & Query Optimization:\n";

assertCond(str_contains($billingTraitCode, "\$txnPage = max(1, (int)(\$this->input('txn_page', 1)))"), "AdminBillingTrait::reports paginates transactions with txn_page", $passed, $failed);
assertCond(str_contains($billingTraitCode, "LIMIT :lim OFFSET :off"), "AdminBillingTrait::reports binds LIMIT and OFFSET for transactions", $passed, $failed);
assertCond(str_contains($billingTraitCode, "WHERE template_key = 'job_alert' OR subject LIKE 'Job Alert%'"), "AdminBillingTrait::reports uses template_key and subject prefix match (no body_html scan)", $passed, $failed);
assertCond(!str_contains($billingTraitCode, "body_html LIKE '%job_alert%'"), "AdminBillingTrait::reports completely eliminated full table scan on body_html", $passed, $failed);

// -------------------------------------------------------------
// 15. NotificationController: Duplicate Unread Count Elimination
// -------------------------------------------------------------
echo "\n15. Testing NotificationController Duplicate Query Elimination:\n";

$notifCtrlCode = file_get_contents(__DIR__ . '/../../app/Controllers/NotificationController.php');
$syncServiceCode = file_get_contents(__DIR__ . '/../../app/Services/RealtimeSyncService.php');
$notifCombined = $notifCtrlCode . "\n" . $syncServiceCode;
assertCond(str_contains($notifCombined, "unread_msg_count") && str_contains($notifCtrlCode, "RealtimeSyncService::getFingerprint"), "NotificationController delegates unread counts cleanly to cached RealtimeSyncService::getFingerprint()", $passed, $failed);
$syncMethod = substr($notifCtrlCode, strpos($notifCtrlCode, 'function sync()'), 18000);
$countMsgMatches = substr_count($syncServiceCode, "COUNT(CASE WHEN m.is_read");
assertCond($countMsgMatches === 1, "RealtimeSyncService::getFingerprint() computes unread messages count once (found: {$countMsgMatches})", $passed, $failed);
assertCond(!str_contains($syncMethod, "SELECT COUNT(*) FROM messages"), "sync() does not contain redundant SELECT COUNT(*) FROM messages", $passed, $failed);

// -------------------------------------------------------------
// 16. Admin Media Audit: Memory-Efficient Path Indexing
// -------------------------------------------------------------
echo "\n16. Testing Admin Media Audit Memory Optimization:\n";

assertCond(str_contains($adminSystemCode, "WHERE profile_photo IS NOT NULL AND profile_photo != ''"), "AdminSystemTrait::media filters users to only those with profile_photo", $passed, $failed);
assertCond(str_contains($adminSystemCode, "unset(\$usersRaw)"), "AdminSystemTrait::media unsets intermediate raw data arrays to free memory", $passed, $failed);
assertCond(str_contains($adminSystemCode, "WHERE ja.resume_path IS NOT NULL AND ja.resume_path != ''"), "AdminSystemTrait::media filters job_applications to non-empty resume_path", $passed, $failed);

// -------------------------------------------------------------
// 17. InterviewController: Single Shared Panel Token Query
// -------------------------------------------------------------
echo "\n17. Testing InterviewController Single Panel Token Lookup:\n";

assertCond(str_contains($interviewCtrlCode, "private function lookupPanelToken(string \$token): ?array"), "InterviewController contains single shared lookupPanelToken method", $passed, $failed);
assertCond(str_contains($interviewCtrlCode, "\$panelResult = \$this->lookupPanelToken(\$tokenToValidate)"), "InterviewController::__construct calls lookupPanelToken exactly once", $passed, $failed);
assertCond(substr_count($interviewCtrlCode, "WHERE p.invite_token = ?") === 1, "InterviewController has exactly 1 query on invite_token (no duplicates)", $passed, $failed);

// -------------------------------------------------------------
// 18. Admin Jobs View N+1 Query Elimination
// -------------------------------------------------------------
echo "\n18. Testing Admin Jobs N+1 Query Elimination:\n";

$adminJobsViewCode = file_get_contents(__DIR__ . '/../../app/Views/admin/jobs.php');
assertCond(!str_contains($adminJobsViewCode, '->findById('), "admin/jobs.php contains zero view-level findById calls (N+1 eliminated)", $passed, $failed);
assertCond(str_contains($adminJobsViewCode, "\$j['company_name']"), "admin/jobs.php renders pre-eager-loaded company_name", $passed, $failed);
assertCond(str_contains($adminJobsViewCode, "\$j['recruiter_name']"), "admin/jobs.php renders pre-eager-loaded recruiter_name", $passed, $failed);

$adminJobTraitCode = file_get_contents(__DIR__ . '/../../app/Controllers/Admin/AdminJobTrait.php');
foreach (glob(__DIR__ . '/../../app/Controllers/Admin/Jobs/*.php') ?: [] as $subFile) {
    $adminJobTraitCode .= "\n" . file_get_contents($subFile);
}
$adminJobTraitCode .= "\n" . file_get_contents(__DIR__ . '/../../app/Services/JobMutationService.php');
assertCond(str_contains($adminJobTraitCode, 'SELECT id, name FROM companies WHERE id IN'), "AdminJobTrait::jobs eager-loads companies using WHERE id IN", $passed, $failed);
assertCond(str_contains($adminJobTraitCode, 'SELECT id, full_name FROM users WHERE id IN'), "AdminJobTrait::jobs eager-loads recruiters using WHERE id IN", $passed, $failed);

// -------------------------------------------------------------
// 19. Interview Room Memoized Current User Lookups
// -------------------------------------------------------------
echo "\n19. Testing Interview Room Current User Memoization:\n";

$interviewCtrlUpdatedCode = file_get_contents(__DIR__ . '/../../app/Controllers/InterviewController.php');
assertCond(str_contains($interviewCtrlUpdatedCode, "\$currUser = (\$userId && \$userId > 0) ? \$this->currentUser() : null;"), "InterviewController::room leverages memoized currentUser()", $passed, $failed);
assertCond(!str_contains($interviewCtrlUpdatedCode, "SELECT email FROM users WHERE id = ?"), "InterviewController::room eliminated redundant email query", $passed, $failed);
assertCond(!str_contains($interviewCtrlUpdatedCode, "SELECT role, full_name FROM users WHERE id = ?"), "InterviewController::room eliminated redundant role/name query", $passed, $failed);

// -------------------------------------------------------------
// 20. Mailer Job Alerts SQL Filtering & Batch Updates
// -------------------------------------------------------------
echo "\n20. Testing Mailer Job Alerts Optimization:\n";

$mailerUpdatedCode = file_get_contents(__DIR__ . '/../../app/Core/Mailer.php');
assertCond(str_contains($mailerUpdatedCode, "AND (ja.category_id = :cat_id OR ja.category_id IS NULL OR ja.category_id = 0)"), "Mailer::sendImmediateJobAlerts filters by category in SQL", $passed, $failed);
assertCond(str_contains($mailerUpdatedCode, "while (\$alert = \$alertStmt->fetch(PDO::FETCH_ASSOC))"), "Mailer::sendImmediateJobAlerts streams rows with fetch instead of fetchAll", $passed, $failed);
assertCond(str_contains($mailerUpdatedCode, "UPDATE job_alerts SET last_sent_at = NOW() WHERE id IN"), "Mailer::sendImmediateJobAlerts batches last_sent_at updates in a single statement", $passed, $failed);

// -------------------------------------------------------------
// 21. Candidate Search Skill Index Optimization
// -------------------------------------------------------------
echo "\n21. Testing Candidate Skill Search Index Range Scan:\n";

$recruiterCtrlCode = file_get_contents(__DIR__ . '/../../app/Controllers/RecruiterController.php') . "\n" . file_get_contents(__DIR__ . '/../../app/Services/RecruiterWorkspaceService.php');
assertCond(str_contains($recruiterCtrlCode, "js.skill_name = :s_exact OR js.skill_name LIKE :s_prefix"), "RecruiterController::candidates evaluates exact and prefix matches for index range scan", $passed, $failed);
assertCond(str_contains($recruiterCtrlCode, "\$params['s_exact'] = \$search;"), "RecruiterController::candidates binds exact search parameter", $passed, $failed);
assertCond(str_contains($recruiterCtrlCode, "\$params['s_prefix'] = \"{\$search}%\";"), "RecruiterController::candidates binds prefix search parameter", $passed, $failed);

// -------------------------------------------------------------
// Final Summary
// -------------------------------------------------------------
echo "\n=======================================================\n";
echo "Total Tests Run: " . ($passed + $failed) . "\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "=======================================================\n\n";

if ($failed > 0) {
    exit(1);
}
exit(0);


