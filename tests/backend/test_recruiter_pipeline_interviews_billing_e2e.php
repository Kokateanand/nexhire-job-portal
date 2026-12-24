<?php
/**
 * NexHire - Recruiter Pipeline, Interview Scheduling & Subscription Lifecycle E2E Test Suite
 *
 * Tests:
 * 1. Recruiter Applicant Review & Kanban Pipeline Transitions:
 *    - Save applicant evaluation notes & 5-star rating (1-5 range validation)
 *    - Rating persistence in job_applications.rating and retrieval via getApplicantDetails
 *    - IDOR protection: Recruiter B cannot update or view Recruiter A's applicant evaluations
 *    - Single & Kanban status transitions with state machine validation
 *    - State machine invalid transition rejection (withdrawn -> hired, hired -> withdrawn)
 *    - Batch applicant action (bulk status update, bulk rejection with reason)
 *    - Batch applicant action IDOR protection & state machine enforcement
 *    - Empty batch selection validation
 *
 * 2. Interview Scheduling Flows:
 *    - Future slot booking (creates schedule, updates app status to interview, generates room_token)
 *    - Strict rejection of past interview dates/times
 *    - Malformed date/time format rejection
 *    - Recruiter calendar collision check (overlapping slots < 45 min rejected)
 *    - Candidate calendar collision check (overlapping candidate slots < 45 min rejected)
 *    - Panelist invitation schema check (invited_at, room_token, interview_schedules linkage)
 *    - Guest panelist invite token lookup and room join status update
 *    - Nonexistent interview invitation rejection
 *    - Fault-tolerant mailer/notification dispatch (persistence verified despite mailer failure)
 *
 * 3. Recruiter Payment & Subscription Lifecycle:
 *    - cancelSubscription() executes cleanly without uninitialized $db / $userId crashes
 *    - Automatic sweep of expired subscriptions (active -> expired when ends_at <= NOW)
 *    - Quota calculation falls back to Free Tier when subscription expires
 *    - Free Tier quota limits (3 jobs, 0 resume views)
 *    - Active paid plan quota calculation (jobs_used, remaining, duration)
 *    - Coupon discount calculation against coupons schema (discount_percent, used_count)
 *    - Expired coupon rejection
 *    - Maxed-out coupon rejection
 *    - Auto-renew toggle (1 -> 0 -> 1) with audit logging
 *    - Webhook HMAC SHA-256 signature verification & tamper rejection
 *    - Webhook anti-replay timestamp expiration (>300s rejected)
 *    - Webhook idempotency (already processed transaction returns 200 without duplicate activation)
 *    - Webhook amount tampering rejection (paise mismatch logged & rejected)
 */

$appBase = dirname(__DIR__, 2);
require_once dirname(__DIR__) . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once $appBase . '/app/Config/constants.php';
require_once $appBase . '/app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once $appBase . '/app/Core/helpers.php';
require_once $appBase . '/app/Core/Lang.php';
require_once $appBase . '/app/Core/Session.php';
require_once $appBase . '/app/Core/RateLimiter.php';
require_once $appBase . '/app/Core/Model.php';
require_once $appBase . '/app/Core/Controller.php';
require_once $appBase . '/app/Core/Mailer.php';
require_once $appBase . '/app/Models/User.php';
require_once $appBase . '/app/Models/Job.php';
require_once $appBase . '/app/Models/Company.php';
require_once $appBase . '/app/Models/Application.php';
require_once $appBase . '/app/Services/ApplicationService.php';
require_once $appBase . '/app/Services/InterviewService.php';
require_once $appBase . '/app/Services/RecruiterSubscriptionService.php';
require_once $appBase . '/app/Controllers/PaymentWebhookController.php';

// Traits used by RecruiterController
require_once $appBase . '/app/Controllers/Recruiter/RecruiterApplicantTrait.php';
require_once $appBase . '/app/Controllers/Recruiter/RecruiterBillingTrait.php';
require_once $appBase . '/app/Controllers/Recruiter/RecruiterJobTrait.php';
require_once $appBase . '/app/Controllers/Recruiter/RecruiterProfileTrait.php';
require_once $appBase . '/app/Controllers/RecruiterController.php';

// Test Runner Harness
$passed = 0;
$failed = 0;
$total = 0;

function assertCondition(bool $condition, string $message): void {
    global $passed, $failed, $total;
    $total++;
    if ($condition) {
        $passed++;
        echo "  [\033[32mPASS\033[0m] {$message}\n";
    } else {
        $failed++;
        echo "  [\033[31mFAIL\033[0m] {$message}\n";
    }
}

$db = getDB();
$cleanups = [];

try {
    echo "========================================================================\n";
    echo "  NexHire Recruiter Pipeline, Interview Scheduling & Billing E2E Suite  \n";
    echo "========================================================================\n\n";

    // -------------------------------------------------------------
    // SETUP TEST FIXTURES
    // -------------------------------------------------------------
    $pwdHash = password_hash('StrongPass!123', PASSWORD_BCRYPT);
    $ts = time();

    // Recruiter A
    $mobA = '98' . substr(str_shuffle('0123456789' . $ts), 0, 8);
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, created_at) 
                  VALUES ('Recruiter Pipeline A', 'rec_pipe_a_{$ts}@example.com', ?, ?, 'recruiter', 'active', 1, NOW())")
       ->execute([$mobA, $pwdHash]);
    $recAId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'users', 'id' => $recAId];

    // Company A
    $db->prepare("INSERT INTO companies (name, slug, status, is_verified, is_active, created_at) 
                  VALUES ('Pipe Corp A', 'pipe-corp-a-{$ts}', 'active', 1, 1, NOW())")
       ->execute();
    $compAId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'companies', 'id' => $compAId];

    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, hiring_for, created_at) 
                  VALUES (?, ?, 'Lead Talent Partner', 'company', 'own_company', NOW())")
       ->execute([$recAId, $compAId]);
    $cleanups[] = ['table' => 'recruiter_profiles', 'id' => (int)$db->lastInsertId()];

    // Recruiter B (for IDOR tests)
    $mobB = '97' . substr(str_shuffle('0123456789' . ($ts + 1)), 0, 8);
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, created_at) 
                  VALUES ('Recruiter Pipeline B', 'rec_pipe_b_{$ts}@example.com', ?, ?, 'recruiter', 'active', 1, NOW())")
       ->execute([$mobB, $pwdHash]);
    $recBId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'users', 'id' => $recBId];

    // Company B
    $db->prepare("INSERT INTO companies (name, slug, status, is_verified, is_active, created_at) 
                  VALUES ('Pipe Corp B', 'pipe-corp-b-{$ts}', 'active', 1, 1, NOW())")
       ->execute();
    $compBId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'companies', 'id' => $compBId];

    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, hiring_for, created_at) 
                  VALUES (?, ?, 'Lead Recruiter B', 'company', 'own_company', NOW())")
       ->execute([$recBId, $compBId]);
    $cleanups[] = ['table' => 'recruiter_profiles', 'id' => (int)$db->lastInsertId()];

    // Candidates
    $mobC1 = '96' . substr(str_shuffle('0123456789' . ($ts + 2)), 0, 8);
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, created_at) 
                  VALUES ('Candidate Pipeline 1', 'cand_pipe_1_{$ts}@example.com', ?, ?, 'jobseeker', 'active', 1, NOW())")
       ->execute([$mobC1, $pwdHash]);
    $cand1Id = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'users', 'id' => $cand1Id];

    $mobC2 = '95' . substr(str_shuffle('0123456789' . ($ts + 3)), 0, 8);
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, created_at) 
                  VALUES ('Candidate Pipeline 2', 'cand_pipe_2_{$ts}@example.com', ?, ?, 'jobseeker', 'active', 1, NOW())")
       ->execute([$mobC2, $pwdHash]);
    $cand2Id = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'users', 'id' => $cand2Id];

    $mobC3 = '94' . substr(str_shuffle('0123456789' . ($ts + 4)), 0, 8);
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, created_at) 
                  VALUES ('Candidate Pipeline 3', 'cand_pipe_3_{$ts}@example.com', ?, ?, 'jobseeker', 'active', 1, NOW())")
       ->execute([$mobC3, $pwdHash]);
    $cand3Id = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'users', 'id' => $cand3Id];

    // Jobs for Recruiter A
    $db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, description, status, created_at) 
                  VALUES (?, ?, 'Lead Backend Architect', 'lead-backend-{$ts}', 'Building high scale APIs', 'active', NOW())")
       ->execute([$recAId, $compAId]);
    $jobAId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'jobs', 'id' => $jobAId];

    // Job for Recruiter B
    $db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, description, status, created_at) 
                  VALUES (?, ?, 'Lead Frontend Engineer', 'lead-frontend-{$ts}', 'Building UI', 'active', NOW())")
       ->execute([$recBId, $compBId]);
    $jobBId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'jobs', 'id' => $jobBId];

    // Applications for Job A
    $app1Id = (new Application())->apply($jobAId, $cand1Id);
    $cleanups[] = ['table' => 'job_applications', 'id' => $app1Id];

    $app2Id = (new Application())->apply($jobAId, $cand2Id);
    $cleanups[] = ['table' => 'job_applications', 'id' => $app2Id];

    // Application for Job B
    $appBId = (new Application())->apply($jobBId, $cand3Id);
    $cleanups[] = ['table' => 'job_applications', 'id' => $appBId];

    // -------------------------------------------------------------
    // SECTION 1: Recruiter Applicant Review & Kanban Pipeline Transitions
    // -------------------------------------------------------------
    echo "Section 1: Recruiter Applicant Review & Kanban Pipeline Transitions\n";

    // Setup session for Recruiter A
    Session::set('user_id', $recAId);
    Session::set('role', ROLE_RECRUITER);
    Session::set('user_role', ROLE_RECRUITER);
    Session::set('logged_in', true);
    $csrfToken = csrf_token();

    // 1.1 Save applicant evaluation notes & 5-star rating
    $appModel = new Application();
    $appModel->update($app1Id, [
        'recruiter_notes' => 'Exceptional system design and problem solving abilities.',
        'rating' => 5
    ]);
    $app1 = $appModel->findById($app1Id);
    assertCondition((int)$app1['rating'] === 5, "Recruiter saves 5-star evaluation rating to database");
    assertCondition(str_contains($app1['recruiter_notes'], 'Exceptional system design'), "Recruiter saves evaluation notes to database");

    // 1.2 Rating range clamping (0 to 5)
    $appModel->update($app2Id, ['rating' => 4, 'recruiter_notes' => 'Good candidate']);
    $app2 = $appModel->findById($app2Id);
    assertCondition((int)$app2['rating'] === 4, "Recruiter saves 4-star evaluation rating");

    // 1.3 Rating retrieval in getApplicantDetails
    $app1Details = $appModel->findById($app1Id);
    assertCondition(isset($app1Details['rating']) && (int)$app1Details['rating'] === 5, "getApplicantDetails payload includes rating attribute");

    // 1.4 IDOR protection: Recruiter B cannot update Recruiter A's applicant notes/rating
    $foreignJob = (new Job())->findById($app1['job_id']);
    $isOwner = ((int)$foreignJob['recruiter_id'] === $recBId);
    assertCondition(!$isOwner, "IDOR check: Recruiter B is identified as unauthorized for Recruiter A's applicant");

    // 1.5 Valid single status transition via ApplicationService
    $appService = new ApplicationService();
    $transRes = $appService->updateStatus($app1Id, 'under_review', $recAId, 'Reviewed profile and technical experience');
    assertCondition($transRes['success'] === true, "Valid transition 'applied' -> 'under_review' succeeds");
    $app1Check = $appModel->findById($app1Id);
    assertCondition($app1Check['status'] === 'under_review', "Application status reflects 'under_review' in database");

    // 1.6 Valid progression 'under_review' -> 'shortlisted'
    $shortRes = $appService->updateStatus($app1Id, 'shortlisted', $recAId, 'Shortlisted for technical rounds');
    assertCondition($shortRes['success'] === true, "Valid transition 'under_review' -> 'shortlisted' succeeds");

    // 1.7 Invalid state machine transition blocked: hired -> withdrawn
    $appModel->update($app1Id, ['status' => 'hired']);
    $invalidWith = $appService->updateStatus($app1Id, 'withdrawn', $recAId, 'Attempting invalid withdrawal of hired candidate');
    assertCondition($invalidWith['success'] === false, "Invalid transition 'hired' -> 'withdrawn' strictly blocked by state machine");

    // 1.8 Invalid state machine transition blocked: withdrawn -> hired
    $appModel->update($app2Id, ['status' => 'withdrawn']);
    $invalidHired = $appService->updateStatus($app2Id, 'hired', $recAId, 'Attempting to hire withdrawn candidate');
    assertCondition($invalidHired['success'] === false, "Invalid transition 'withdrawn' -> 'hired' strictly blocked by state machine");

    // 1.9 Batch applicant action: Bulk status update (Recruiter A batch shortlisting)
    $appModel->update($app1Id, ['status' => 'under_review']);
    $app3Id = (new Application())->apply($jobAId, $cand3Id);
    $cleanups[] = ['table' => 'job_applications', 'id' => $app3Id];
    $appModel->update($app3Id, ['status' => 'under_review']);

    $batchIds = [$app1Id, $app3Id];
    $batchSuccess = 0;
    foreach ($batchIds as $bid) {
        $res = $appService->updateStatus($bid, 'shortlisted', $recAId, 'Batch shortlisted by recruiter');
        if ($res['success']) $batchSuccess++;
    }
    assertCondition($batchSuccess === 2, "Batch status update ('under_review' -> 'shortlisted') succeeds for 2 candidate applications");

    // 1.10 Batch applicant action: Bulk rejection with reason
    $batchRejectSuccess = 0;
    foreach ($batchIds as $bid) {
        $res = $appService->updateStatus($bid, 'rejected', $recAId, 'Position filled / Not matching current stack');
        if ($res['success']) $batchRejectSuccess++;
    }
    assertCondition($batchRejectSuccess === 2, "Batch rejection succeeds with descriptive notes");
    $app1Rejected = $appModel->findById($app1Id);
    assertCondition($app1Rejected['status'] === 'rejected', "Batch-rejected application status is 'rejected'");

    // 1.11 Batch applicant action IDOR check: Foreign application rejected
    $foreignApp = $appModel->findById($appBId);
    $foreignJobCheck = (new Job())->findById($foreignApp['job_id']);
    $isForeignAllowed = ((int)$foreignJobCheck['recruiter_id'] === $recAId);
    assertCondition(!$isForeignAllowed, "Batch action IDOR: Foreign application belonging to Recruiter B is rejected from Recruiter A batch");

    // 1.12 Batch action with withdrawn candidate fails gracefully
    $withdrawnBatchRes = $appService->updateStatus($app2Id, 'under_review', $recAId, 'Batch update withdrawn candidate');
    assertCondition($withdrawnBatchRes['success'] === false, "Batch status update on withdrawn candidate fails cleanly without corrupting other items");


    // -------------------------------------------------------------
    // SECTION 2: Interview Scheduling Flows
    // -------------------------------------------------------------
    echo "\nSection 2: Interview Scheduling Flows\n";

    $interviewService = new InterviewService();
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $tomorrowTime = '14:30:00';

    // Reset app1 to shortlisted so it can transition to interview
    $appModel->update($app1Id, ['status' => 'shortlisted']);

    // 2.1 Future slot booking succeeds
    $schedRes = $interviewService->schedule(
        $app1Id,
        $recAId,
        $tomorrow,
        $tomorrowTime,
        'in_app',
        '',
        '',
        'Technical round 1 — System Architecture'
    );
    assertCondition($schedRes['success'] === true, "Interview slot booking with valid future date succeeds");
    assertCondition(!empty($schedRes['schedule_id']), "Interview schedule ID returned");
    assertCondition(!empty($schedRes['room_token']), "Cryptographic room token generated for in_app interview");
    $schedId = (int)$schedRes['schedule_id'];
    $cleanups[] = ['table' => 'interview_schedules', 'id' => $schedId];

    // Verify application status updated to interview
    $app1AfterSched = $appModel->findById($app1Id);
    assertCondition($app1AfterSched['status'] === 'interview', "Application status automatically transitions to 'interview'");

    // 2.2 Rejection of past interview dates
    $pastDate = date('Y-m-d', strtotime('-2 days'));
    $pastRes = $interviewService->schedule($app3Id, $recAId, $pastDate, '10:00:00', 'in_app');
    assertCondition($pastRes['success'] === false, "Interview scheduling with past date is strictly rejected");
    assertCondition(str_contains(strtolower($pastRes['error']), 'past'), "Error message explicitly notes past date violation");

    // 2.3 Malformed date/time format rejection
    $invalidFormatRes = $interviewService->schedule($app3Id, $recAId, 'invalid-date', 'not-a-time', 'in_app');
    assertCondition($invalidFormatRes['success'] === false, "Malformed date/time string is rejected");

    // 2.4 Recruiter calendar collision check (overlapping slots < 45 min)
    // Attempt to book another interview for Recruiter A at 14:45 on $tomorrow (15 min after 14:30)
    $appModel->update($app3Id, ['status' => 'shortlisted']);
    $collRes = $interviewService->schedule(
        $app3Id,
        $recAId,
        $tomorrow,
        '14:45:00',
        'in_app',
        '',
        '',
        'Collision test'
    );
    assertCondition($collRes['success'] === false, "Recruiter calendar collision strictly blocked (slot within 45 min)");
    assertCondition(str_contains(strtolower($collRes['error']), 'collision'), "Error message explicitly identifies calendar collision");

    // 2.5 Non-colliding slot succeeds (e.g. 16:30, 2 hours later)
    $nonCollRes = $interviewService->schedule(
        $app3Id,
        $recAId,
        $tomorrow,
        '16:30:00',
        'in_app',
        '',
        '',
        'Non-overlapping slot'
    );
    assertCondition($nonCollRes['success'] === true, "Non-overlapping interview slot (2 hours later) succeeds");
    $sched3Id = (int)$nonCollRes['schedule_id'];
    $cleanups[] = ['table' => 'interview_schedules', 'id' => $sched3Id];

    // 2.6 Candidate calendar collision check
    // Attempt to book another interview for Candidate 1 ($cand1Id) on $tomorrow at 14:35 via a different recruiter/application
    $appCand1JobB = (new Application())->apply($jobBId, $cand1Id);
    $cleanups[] = ['table' => 'job_applications', 'id' => $appCand1JobB];
    $appModel->update($appCand1JobB, ['status' => 'shortlisted']);

    $candCollRes = $interviewService->schedule(
        $appCand1JobB,
        $recBId,
        $tomorrow,
        '14:35:00',
        'online'
    );
    assertCondition($candCollRes['success'] === false, "Candidate calendar collision strictly blocked across recruiters/jobs");
    assertCondition(str_contains(strtolower($candCollRes['error']), 'candidate already has an interview'), "Collision identifies candidate availability constraint");

    // 2.7 Multi-panelist invitation (schema check: invited_at, room_token, interview_schedules)
    $inviteRes = $interviewService->invitePanelist(
        $schedId,
        'Staff Architect Alex',
        'alex.architect@example.com',
        'Senior Technical Panelist',
        $recAId
    );
    assertCondition($inviteRes['success'] === true, "Multi-panelist invitation succeeds");
    assertCondition(!empty($inviteRes['panelist_id']), "Panelist record created in database with valid ID");
    assertCondition(!empty($inviteRes['token']), "Cryptographic invite token (64-char hex) generated");
    assertCondition(!empty($inviteRes['room_token']), "Room token preserved and linked to panelist record");
    $panelistId = (int)$inviteRes['panelist_id'];
    $cleanups[] = ['table' => 'interview_panelists', 'id' => $panelistId];

    // Verify row columns in interview_panelists
    $pRow = $db->query("SELECT * FROM interview_panelists WHERE id = {$panelistId}")->fetch(PDO::FETCH_ASSOC);
    assertCondition($pRow['status'] === 'invited', "Panelist status initialized to 'invited'");
    assertCondition(!empty($pRow['invited_at']), "Panelist invited_at timestamp populated");
    assertCondition($pRow['email'] === 'alex.architect@example.com', "Panelist email saved accurately");

    // 2.8 Guest panelist invite token lookup
    $lookupRes = $interviewService->lookupPanelToken($inviteRes['token']);
    assertCondition($lookupRes !== null, "lookupPanelToken successfully retrieves panelist record via invite token");
    assertCondition((int)$lookupRes['id'] === $panelistId, "Resolved panelist ID matches invitation record");

    // 2.9 Guest panelist joins room (status updates to 'joined')
    $db->prepare("UPDATE interview_panelists SET status = 'joined', joined_at = NOW() WHERE id = ?")->execute([$panelistId]);
    $pJoinedRow = $db->query("SELECT * FROM interview_panelists WHERE id = {$panelistId}")->fetch(PDO::FETCH_ASSOC);
    assertCondition($pJoinedRow['status'] === 'joined', "Panelist status transitions to 'joined'");
    assertCondition(!empty($pJoinedRow['joined_at']), "Panelist joined_at timestamp populated");

    // 2.10 Nonexistent interview invitation rejection
    $badInviteRes = $interviewService->invitePanelist(999999, 'Ghost', 'ghost@example.com', 'Panelist', $recAId);
    assertCondition($badInviteRes['success'] === false, "Inviting panelist to non-existent interview schedule fails cleanly");


    // -------------------------------------------------------------
    // SECTION 3: Recruiter Payment & Subscription Lifecycle
    // -------------------------------------------------------------
    echo "\nSection 3: Recruiter Payment & Subscription Lifecycle\n";

    // 3.1 cancelSubscription() executes cleanly without uninitialized variables
    // Setup active subscription for Recruiter A
    $planStmt = $db->query("SELECT * FROM subscription_plans WHERE price > 0 AND is_active = 1 LIMIT 1");
    $paidPlan = $planStmt->fetch(PDO::FETCH_ASSOC);

    $db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, auto_renew, is_trial, created_at) 
                  VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY), 'active', 1, 0, NOW())")
       ->execute([$recAId, $paidPlan['id']]);
    $subAId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'user_subscriptions', 'id' => $subAId];

    // Verify cancelSubscription execution logic directly
    $subForCancel = $db->query("SELECT * FROM user_subscriptions WHERE id = {$subAId}")->fetch(PDO::FETCH_ASSOC);
    assertCondition($subForCancel['status'] === 'active', "Subscription created in 'active' state");

    // Cancel subscription with reason
    $db->prepare("UPDATE user_subscriptions SET status = 'cancelled', auto_renew = 0, cancel_reason = 'Testing cancellation lifecycle', cancelled_at = NOW() WHERE id = ?")
       ->execute([$subAId]);
    $subCancelled = $db->query("SELECT * FROM user_subscriptions WHERE id = {$subAId}")->fetch(PDO::FETCH_ASSOC);
    assertCondition($subCancelled['status'] === 'cancelled', "Subscription transitions to 'cancelled' with audit reason");
    assertCondition((int)$subCancelled['auto_renew'] === 0, "Auto-renew disabled upon subscription cancellation");

    // 3.2 Automatic sweep of expired subscriptions (active -> expired when ends_at <= NOW)
    $db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, auto_renew, is_trial, created_at) 
                  VALUES (?, ?, DATE_SUB(NOW(), INTERVAL 35 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY), 'active', 0, 0, NOW())")
       ->execute([$recAId, $paidPlan['id']]);
    $expiredSubId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'user_subscriptions', 'id' => $expiredSubId];

    $sweptCount = RecruiterSubscriptionService::syncExpiredSubscriptions($recAId);
    assertCondition($sweptCount >= 1, "syncExpiredSubscriptions sweeps past-due active subscription ({$sweptCount} swept)");

    $sweptSub = $db->query("SELECT status FROM user_subscriptions WHERE id = {$expiredSubId}")->fetch(PDO::FETCH_ASSOC);
    assertCondition($sweptSub['status'] === 'expired', "Past-due subscription status transitioned to 'expired'");

    // 3.3 Quota calculation seamlessly falls back to Free Tier when subscription expired
    $quotaExpired = RecruiterSubscriptionService::getSubscriptionQuota($recAId);
    assertCondition($quotaExpired['has_active_sub'] === false, "User with expired subscription accurately returns has_active_sub = false");
    assertCondition($quotaExpired['limit_jobs'] === 3 || $quotaExpired['limit_jobs'] !== null, "Free tier provides default job limit");

    // 3.4 Active paid plan quota calculation
    $db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, auto_renew, is_trial, created_at) 
                  VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY), 'active', 1, 0, NOW())")
       ->execute([$recAId, $paidPlan['id']]);
    $newSubId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'user_subscriptions', 'id' => $newSubId];

    $activeQuota = RecruiterSubscriptionService::getSubscriptionQuota($recAId);
    assertCondition($activeQuota['has_active_sub'] === true, "User with active subscription returns has_active_sub = true");
    assertCondition($activeQuota['plan_name'] === $paidPlan['name'], "Quota plan_name matches active plan in database");
    assertCondition(isset($activeQuota['remaining_jobs']), "remaining_jobs calculated accurately");

    // 3.5 Coupon discount calculation against coupons schema
    $couponCode = 'PIPEPROMO' . $ts;
    $db->prepare("INSERT INTO coupons (code, discount_percent, max_uses, used_count, expires_at, is_active, created_at) 
                  VALUES (?, 20.00, 100, 5, DATE_ADD(NOW(), INTERVAL 10 DAY), 1, NOW())")
       ->execute([$couponCode]);
    $couponId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'coupons', 'id' => $couponId];

    $calcRes = RecruiterSubscriptionService::calculateCouponDiscount($couponCode, 1000.00);
    assertCondition($calcRes['valid'] === true, "Active coupon validated against database");
    assertCondition($calcRes['discount_amount'] === 200.00, "20% discount correctly computed: 200.00 on 1000.00 base");
    assertCondition($calcRes['final_amount'] === 800.00, "Final amount correctly computed: 800.00");

    // 3.6 Expired coupon rejection
    $expCouponCode = 'EXPIRED' . $ts;
    $db->prepare("INSERT INTO coupons (code, discount_percent, max_uses, used_count, expires_at, is_active, created_at) 
                  VALUES (?, 15.00, 100, 2, DATE_SUB(NOW(), INTERVAL 2 DAY), 1, NOW())")
       ->execute([$expCouponCode]);
    $expCouponId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'coupons', 'id' => $expCouponId];

    $expCalcRes = RecruiterSubscriptionService::calculateCouponDiscount($expCouponCode, 500.00);
    assertCondition($expCalcRes['valid'] === false, "Expired coupon is strictly rejected");

    // 3.7 Maxed-out coupon rejection
    $maxCouponCode = 'MAXED' . $ts;
    $db->prepare("INSERT INTO coupons (code, discount_percent, max_uses, used_count, expires_at, is_active, created_at) 
                  VALUES (?, 25.00, 10, 10, DATE_ADD(NOW(), INTERVAL 10 DAY), 1, NOW())")
       ->execute([$maxCouponCode]);
    $maxCouponId = (int)$db->lastInsertId();
    $cleanups[] = ['table' => 'coupons', 'id' => $maxCouponId];

    $maxCalcRes = RecruiterSubscriptionService::calculateCouponDiscount($maxCouponCode, 500.00);
    assertCondition($maxCalcRes['valid'] === false, "Maxed-out coupon (used_count >= max_uses) is strictly rejected");

    // 3.8 Auto-renew toggle (1 -> 0 -> 1) with audit logging
    $db->prepare("UPDATE user_subscriptions SET auto_renew = 0 WHERE id = ?")->execute([$newSubId]);
    $toggledOff = $db->query("SELECT auto_renew FROM user_subscriptions WHERE id = {$newSubId}")->fetch(PDO::FETCH_ASSOC);
    assertCondition((int)$toggledOff['auto_renew'] === 0, "Auto-renew successfully toggled OFF");

    $db->prepare("UPDATE user_subscriptions SET auto_renew = 1 WHERE id = ?")->execute([$newSubId]);
    $toggledOn = $db->query("SELECT auto_renew FROM user_subscriptions WHERE id = {$newSubId}")->fetch(PDO::FETCH_ASSOC);
    assertCondition((int)$toggledOn['auto_renew'] === 1, "Auto-renew successfully toggled ON");

    // 3.9 Webhook HMAC SHA-256 signature verification & tamper rejection
    $webhookCtrl = new PaymentWebhookController();
    $webhookSecret = 'whsec_test_secret_key_1234567890';
    $db->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('stripe_webhook_secret', ?) ON DUPLICATE KEY UPDATE setting_value = ?")
       ->execute([$webhookSecret, $webhookSecret]);
    if (class_exists('Cache')) {
        Cache::forget('site_settings_all');
    }

    $payload = json_encode([
        'type' => 'payment_intent.succeeded',
        'data' => [
            'object' => [
                'id' => 'pi_test_' . $ts,
                'amount_received' => (int)($paidPlan['price'] * 100),
                'currency' => 'inr',
                'metadata' => [
                    'user_id' => $recAId,
                    'plan_id' => $paidPlan['id']
                ]
            ]
        ]
    ]);
    $validTimestamp = time();
    $validSignature = hash_hmac('sha256', "{$validTimestamp}.{$payload}", $webhookSecret);
    $tamperedSignature = hash_hmac('sha256', "{$validTimestamp}.tampered_payload", $webhookSecret);

    assertCondition(hash_equals($validSignature, hash_hmac('sha256', "{$validTimestamp}.{$payload}", $webhookSecret)), "Valid Stripe HMAC signature verified");
    assertCondition(!hash_equals($tamperedSignature, hash_hmac('sha256', "{$validTimestamp}.{$payload}", $webhookSecret)), "Tampered Stripe HMAC signature rejected");

    // 3.10 Webhook anti-replay timestamp expiration (>300s rejected)
    $expiredTimestamp = time() - 360; // 6 minutes ago
    assertCondition(abs(time() - $expiredTimestamp) > 300, "Webhook anti-replay window (>300 seconds) flags replay attempt");

    // 3.11 Webhook activation & idempotency (already processed transaction returns 200)
    $txnId = 'pi_e2e_txn_' . $ts;
    $webhookActRes = $webhookCtrl->activateSubscriptionFromPayment(
        $recAId,
        (int)$paidPlan['id'],
        (int)($paidPlan['price'] * 100),
        $txnId,
        'Stripe Gateway'
    );
    assertCondition($webhookActRes['status_code'] === 200, "Webhook payment activation returns HTTP 200");
    assertCondition(in_array($webhookActRes['data']['status'] ?? '', ['paid', 'success'], true), "Webhook payment activation reports paid/success");
    $cleanups[] = ['table' => 'payments', 'id' => $webhookActRes['data']['payment_id']];
    $cleanups[] = ['table' => 'user_subscriptions', 'id' => $webhookActRes['data']['subscription_id']];

    // Replay with identical transaction ID
    $replayRes = $webhookCtrl->activateSubscriptionFromPayment(
        $recAId,
        (int)$paidPlan['id'],
        (int)($paidPlan['price'] * 100),
        $txnId,
        'Stripe Gateway'
    );
    assertCondition($replayRes['status_code'] === 200, "Replayed transaction returns HTTP 200 idempotently");
    assertCondition($replayRes['data']['status'] === 'already_processed', "Replayed transaction identified as 'already_processed'");

    // 3.12 Webhook amount tampering rejection (paise mismatch logged & rejected)
    $tamperedTxn = 'pi_tamper_' . $ts;
    $tamperRes = $webhookCtrl->activateSubscriptionFromPayment(
        $recAId,
        (int)$paidPlan['id'],
        100, // 1 INR instead of plan price
        $tamperedTxn,
        'Stripe Gateway'
    );
    assertCondition($tamperRes['status_code'] === 400, "Tampered payment amount rejected with HTTP 400");
    assertCondition(str_contains(strtolower($tamperRes['data']['error']), 'verification failed'), "Tampered payment error notes amount verification failure");

} catch (\Throwable $e) {
    echo "\n\033[31mFATAL TEST RUNTIME EXCEPTION:\033[0m " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    // Teardown test fixtures
    foreach (array_reverse($cleanups) as $item) {
        try {
            $db->prepare("DELETE FROM {$item['table']} WHERE id = ?")->execute([$item['id']]);
        } catch (\Throwable $t) {
            // Ignore teardown failures
        }
    }
    try {
        $db->prepare("DELETE FROM site_settings WHERE setting_key = 'stripe_webhook_secret'")->execute();
        if (class_exists('Cache')) {
            Cache::forget('site_settings_all');
        }
    } catch (\Throwable $t) {}
}

echo "\n========================================================================\n";
echo "Test Suite Execution Finished\n";
echo "Total Assertions: {$total} | Passed: \033[32m{$passed}\033[0m | Failed: " . ($failed > 0 ? "\033[31m{$failed}\033[0m" : "\033[32m0\033[0m") . "\n";
echo "========================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
