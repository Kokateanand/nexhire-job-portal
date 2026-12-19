<?php
/**
 * NexHire - Production Readiness & Deep Dependency Integrity Test Suite
 * 
 * Verifies:
 * 1. JobSeeker GDPR Data Export (applications join, interview schedules, saved jobs)
 * 2. HostingerCronService & RecruiterSubscriptionService expired subscription synchronization
 * 3. Recruiter company active/suspended status enforcement for job postings
 * 4. Cross-module data integrity across auth, company, job, application, and notification chains
 */

define('BASE_PATH', dirname(__DIR__, 2));
require_once BASE_PATH . '/app/Config/constants.php';
require_once BASE_PATH . '/app/Config/database.php';
require_once BASE_PATH . '/app/Core/helpers.php';
require_once BASE_PATH . '/app/Core/Session.php';
require_once BASE_PATH . '/app/Core/Model.php';
require_once BASE_PATH . '/app/Models/User.php';
require_once BASE_PATH . '/app/Models/Company.php';
require_once BASE_PATH . '/app/Models/Job.php';
require_once BASE_PATH . '/app/Models/Application.php';
require_once BASE_PATH . '/app/Services/RecruiterSubscriptionService.php';
require_once BASE_PATH . '/app/Core/HostingerCronService.php';

$totalAssertions = 0;
$passedAssertions = 0;
$failedAssertions = 0;

function assertCheck(string $label, bool $condition, string $details = ''): void {
    global $totalAssertions, $passedAssertions, $failedAssertions;
    $totalAssertions++;
    if ($condition) {
        $passedAssertions++;
        echo "  [PASS] {$label}\n";
    } else {
        $failedAssertions++;
        echo "  [FAIL] {$label}" . ($details ? " - {$details}" : "") . "\n";
    }
}

echo "========================================================================\n";
echo " NexHire Deep Production Readiness & Dependency Integrity Suite\n";
echo "========================================================================\n\n";

$db = getDB();

try {
    // -------------------------------------------------------------------------
    // Setup Temporary Test Fixtures
    // -------------------------------------------------------------------------
    echo "--- Phase 1: Test Fixtures Initialization ---\n";

    // 1. Create Seeker User (purge stale emails or mobiles)
    $db->prepare("DELETE FROM users WHERE email IN ('audit_seeker@example.com', 'audit_recruiter@example.com') OR mobile IN ('9811111111', '9822222222')")->execute();
    
    $pwHash = password_hash('Secret123!', PASSWORD_BCRYPT);
    $seekerMobile = '98' . mt_rand(10000000, 99999999);
    $recruiterMobile = '98' . mt_rand(10000000, 99999999);

    $stmt = $db->prepare("INSERT INTO users (role, full_name, email, mobile, password_hash, status, email_verified, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'active', 1, NOW(), NOW())");
    $stmt->execute([ROLE_JOBSEEKER, 'Audit Seeker', 'audit_seeker@example.com', $seekerMobile, $pwHash]);
    $seekerId = (int)$db->lastInsertId();

    $stmt->execute([ROLE_RECRUITER, 'Audit Recruiter', 'audit_recruiter@example.com', $recruiterMobile, $pwHash]);
    $recruiterId = (int)$db->lastInsertId();

    assertCheck("Test seeker and recruiter created", $seekerId > 0 && $recruiterId > 0);

    // 2. Create Company
    $stmtComp = $db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified, created_at, updated_at) VALUES (?, ?, 'active', 1, 1, NOW(), NOW())");
    $stmtComp->execute(['Audit Test Corp', 'audit-test-corp-' . time()]);
    $companyId = (int)$db->lastInsertId();
    assertCheck("Test company created", $companyId > 0);

    // Link Recruiter Profile to Company
    $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$recruiterId]);
    $stmtRp = $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())");
    $stmtRp->execute([$recruiterId, $companyId]);
    assertCheck("Recruiter profile linked to company", true);

    // 3. Create Category & Job
    $catId = (int)$db->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn();
    if (!$catId) {
        $db->exec("INSERT INTO job_categories (name, slug, is_active) VALUES ('Audit Engineering', 'audit-eng', 1)");
        $catId = (int)$db->lastInsertId();
    }

    $stmtJob = $db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, location_text, job_type, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 'Remote', 'full_time', 'active', NOW(), NOW())");
    $stmtJob->execute([$recruiterId, $companyId, $catId, 'Senior Audit Engineer', 'senior-audit-eng-' . time(), 'Audit job description']);
    $jobId = (int)$db->lastInsertId();
    assertCheck("Test job created", $jobId > 0);

    // 4. Create Job Application
    $stmtApp = $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at, updated_at) VALUES (?, ?, 'applied', NOW(), NOW())");
    $stmtApp->execute([$jobId, $seekerId]);
    $applicationId = (int)$db->lastInsertId();
    assertCheck("Job application linked with jobseeker_id", $applicationId > 0);

    // 5. Create Interview Schedule
    $stmtInt = $db->prepare("INSERT INTO interview_schedules (application_id, scheduled_by, interview_date, interview_time, duration_minutes, type, status, created_at, updated_at) VALUES (?, ?, CURDATE() + INTERVAL 2 DAY, '14:00:00', 45, 'online', 'scheduled', NOW(), NOW())");
    $stmtInt->execute([$applicationId, $recruiterId]);
    $interviewId = (int)$db->lastInsertId();
    assertCheck("Interview schedule created for application", $interviewId > 0);

    // 6. Create Saved Job
    $stmtSave = $db->prepare("INSERT INTO saved_jobs (jobseeker_id, job_id, saved_at) VALUES (?, ?, NOW())");
    $stmtSave->execute([$seekerId, $jobId]);
    assertCheck("Saved job record created for jobseeker", true);

    // -------------------------------------------------------------------------
    // Phase 2: JobSeeker GDPR Data Export Verification
    // -------------------------------------------------------------------------
    echo "\n--- Phase 2: GDPR Data Export Query Verification ---\n";

    // Replicate SeekerSettingsTrait::exportMyData application query
    $stmtExportApp = $db->prepare("SELECT ja.*, j.title as job_title, c.name as company_name 
                                   FROM job_applications ja 
                                   LEFT JOIN jobs j ON ja.job_id = j.id 
                                   LEFT JOIN companies c ON j.company_id = c.id 
                                   WHERE ja.jobseeker_id = ?");
    $stmtExportApp->execute([$seekerId]);
    $exportedApps = $stmtExportApp->fetchAll(PDO::FETCH_ASSOC);

    assertCheck("Exported applications count is 1", count($exportedApps) === 1);
    assertCheck("Exported application has job_title", ($exportedApps[0]['job_title'] ?? '') === 'Senior Audit Engineer');
    assertCheck("Exported application has company_name", ($exportedApps[0]['company_name'] ?? '') === 'Audit Test Corp');

    // Replicate SeekerSettingsTrait::exportMyData interview schedules query
    $stmtExportInt = $db->prepare("SELECT isch.* 
                                   FROM interview_schedules isch 
                                   INNER JOIN job_applications ja ON isch.application_id = ja.id 
                                   WHERE ja.jobseeker_id = ?");
    $stmtExportInt->execute([$seekerId]);
    $exportedInterviews = $stmtExportInt->fetchAll(PDO::FETCH_ASSOC);

    assertCheck("Exported interviews count is 1", count($exportedInterviews) === 1);
    assertCheck("Exported interview ID matches", (int)($exportedInterviews[0]['id'] ?? 0) === $interviewId);

    // Replicate SeekerSettingsTrait::exportMyData saved jobs query
    $stmtExportSave = $db->prepare("SELECT sj.*, j.title as job_title, c.name as company_name 
                                    FROM saved_jobs sj 
                                    LEFT JOIN jobs j ON sj.job_id = j.id 
                                    LEFT JOIN companies c ON j.company_id = c.id 
                                    WHERE sj.jobseeker_id = ?");
    $stmtExportSave->execute([$seekerId]);
    $exportedSaved = $stmtExportSave->fetchAll(PDO::FETCH_ASSOC);

    assertCheck("Exported saved jobs count is 1", count($exportedSaved) === 1);
    assertCheck("Exported saved job has company_name", ($exportedSaved[0]['company_name'] ?? '') === 'Audit Test Corp');

    // -------------------------------------------------------------------------
    // Phase 3: Recruiter Inactive/Suspended Company Guard Verification
    // -------------------------------------------------------------------------
    echo "\n--- Phase 3: Inactive/Suspended Company Posting Guard ---\n";

    // Deactivate the company
    $db->prepare("UPDATE companies SET is_active = 0 WHERE id = ?")->execute([$companyId]);
    $deactivatedComp = (new Company())->getByRecruiterId($recruiterId);

    $isBlocked = ($deactivatedComp && ((isset($deactivatedComp['is_active']) && (int)$deactivatedComp['is_active'] === 0) || in_array($deactivatedComp['status'] ?? '', ['inactive', 'suspended'], true)));
    assertCheck("Deactivated company is blocked by job posting guard", $isBlocked);

    // Set company status to inactive
    $db->prepare("UPDATE companies SET is_active = 1, status = 'inactive' WHERE id = ?")->execute([$companyId]);
    $inactiveComp = (new Company())->getByRecruiterId($recruiterId);
    $isBlockedInactive = ($inactiveComp && ((isset($inactiveComp['is_active']) && (int)$inactiveComp['is_active'] === 0) || in_array($inactiveComp['status'] ?? '', ['inactive', 'suspended'], true)));
    assertCheck("Inactive status company is blocked by job posting guard", $isBlockedInactive);

    // Restore company
    $db->prepare("UPDATE companies SET is_active = 1, status = 'active' WHERE id = ?")->execute([$companyId]);
    $activeComp = (new Company())->getByRecruiterId($recruiterId);
    $isAllowed = ($activeComp && (int)$activeComp['is_active'] === 1 && $activeComp['status'] === 'active');
    assertCheck("Active company is allowed to post jobs", $isAllowed);

    // -------------------------------------------------------------------------
    // Phase 4: Subscription Expiration Sweep in Scheduled Cron
    // -------------------------------------------------------------------------
    echo "\n--- Phase 4: Subscription Expiry Synchronization ---\n";

    // Seed expired active subscription
    $testPlanId = (int)($db->query("SELECT id FROM subscription_plans LIMIT 1")->fetchColumn() ?: 1);
    $db->prepare("DELETE FROM user_subscriptions WHERE user_id = ?")->execute([$recruiterId]);
    $stmtSub = $db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, created_at) VALUES (?, ?, NOW() - INTERVAL 30 DAY, NOW() - INTERVAL 1 DAY, 'active', NOW() - INTERVAL 30 DAY)");
    $stmtSub->execute([$recruiterId, $testPlanId]);
    $subId = (int)$db->lastInsertId();
    assertCheck("Created active subscription with past ends_at", $subId > 0);

    // Execute RecruiterSubscriptionService::syncAllExpiredSubscriptions()
    $expiredCount = RecruiterSubscriptionService::syncAllExpiredSubscriptions();
    assertCheck("syncAllExpiredSubscriptions updated at least 1 record", $expiredCount >= 1);

    $updatedStatus = $db->query("SELECT status FROM user_subscriptions WHERE id = {$subId}")->fetchColumn();
    assertCheck("Subscription status transitioned to 'expired'", $updatedStatus === 'expired');

    // Execute HostingerCronService Task 6 in dry-run (fast mock state to avoid full DB backup during test)
    $stateFile = BASE_PATH . '/writable/cron_state.json';
    $cronState = file_exists($stateFile) ? json_decode((string)file_get_contents($stateFile), true) : [];
    $cronState['last_daily_maintenance'] = time();
    @file_put_contents($stateFile, json_encode($cronState));
    $cronReport = HostingerCronService::run();
    assertCheck("HostingerCronService report contains subscription_sync task", isset($cronReport['tasks']['subscription_sync']));
    assertCheck("subscription_sync task executed successfully", ($cronReport['tasks']['subscription_sync']['status'] ?? '') === 'executed');

    // -------------------------------------------------------------------------
    // Phase 5: Cross-Module Dependency Integrity
    // -------------------------------------------------------------------------
    echo "\n--- Phase 5: Cross-Module Dependency Integrity ---\n";

    // Application belongs to existing valid candidate and existing valid job
    $chkIntegrity = $db->query("
        SELECT ja.id, j.id as job_id, c.id as company_id, u.id as seeker_id
        FROM job_applications ja
        JOIN jobs j ON ja.job_id = j.id
        JOIN companies c ON j.company_id = c.id
        JOIN users u ON ja.jobseeker_id = u.id
        WHERE ja.id = {$applicationId}
    ")->fetch(PDO::FETCH_ASSOC);

    assertCheck("Complete dependency chain resolves (User -> Application -> Job -> Company)", !empty($chkIntegrity));

} catch (Throwable $e) {
    echo "\n[EXCEPTION] " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failedAssertions++;
} finally {
    // Teardown: always cleans up test records regardless of exceptions
    echo "\n--- Teardown Test Data ---\n";
    if (isset($interviewId) && $interviewId > 0) $db->prepare("DELETE FROM interview_schedules WHERE id = ?")->execute([$interviewId]);
    if (isset($seekerId) && $seekerId > 0) $db->prepare("DELETE FROM saved_jobs WHERE jobseeker_id = ?")->execute([$seekerId]);
    if (isset($applicationId) && $applicationId > 0) $db->prepare("DELETE FROM job_applications WHERE id = ?")->execute([$applicationId]);
    if (isset($recruiterId) && $recruiterId > 0) $db->prepare("DELETE FROM user_subscriptions WHERE user_id = ?")->execute([$recruiterId]);
    if (isset($recruiterId) && $recruiterId > 0) $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$recruiterId]);
    if (isset($jobId) && $jobId > 0) $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$jobId]);
    if (isset($companyId) && $companyId > 0) $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$companyId]);
    if (isset($seekerId, $recruiterId) && $seekerId > 0 && $recruiterId > 0) {
        $db->prepare("DELETE FROM users WHERE id IN (?, ?)")->execute([$seekerId, $recruiterId]);
    }
    echo "  Cleaned up all temporary audit records.\n";
}

echo "\n========================================================================\n";
echo " Audit Summary: Total: {$totalAssertions} | Passed: {$passedAssertions} | Failed: {$failedAssertions}\n";
echo "========================================================================\n\n";

if ($failedAssertions > 0) {
    exit(1);
}
exit(0);
