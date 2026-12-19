<?php
/**
 * NexHire - Registration Preferences -> Notifications, Alerts & Job Suggestions E2E Suite
 * Tests city alias resolution, fresher vs experienced track isolation, Outside India remote matching,
 * opt-out handling, JobAlertService in-app notifications, Mailer immediate alerts, & cron_send_emails.php.
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Lang.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Core/JobAlertService.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Profile.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Models/Category.php';
require_once dirname(__DIR__, 2) . '/app/Models/Notification.php';
require_once dirname(__DIR__, 2) . '/app/Services/SeekerPreferenceService.php';
require_once dirname(__DIR__, 2) . '/app/Services/CandidateProfileService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AIController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/JobSeekerController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/ProfileController.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = [];

$db = getDB();
$passed = 0;
$failed = 0;

function assertAlertTest(bool $cond, string $desc, int &$passed, int &$failed): void {
    if ($cond) {
        echo "  [PASS] {$desc}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$desc}\n";
        $failed++;
    }
}

echo "========================================================================\n";
echo "  Registration -> Alerts, Notifications & Tailored Jobs E2E Suite\n";
echo "========================================================================\n";

$testUserIds = [9201, 9202, 9203, 9204, 9205];
$createdJobIds = [];
$testEmails = [
    'e2e_fresher_blr@nexhire.com',
    'e2e_exp_pune@nexhire.com',
    'e2e_london_remote@nexhire.com',
    'e2e_optout_blr@nexhire.com',
    'e2e_alert_recruiter_9205@nexhire.com',
];

$cleanupFn = function () use ($db, $testUserIds, $testEmails, &$createdJobIds) {
    try {
        if (!empty($createdJobIds)) {
            $inJobs = implode(',', array_map('intval', $createdJobIds));
            $db->exec("DELETE FROM jobs WHERE id IN ({$inJobs})");
        }
        $inUsers = implode(',', array_map('intval', $testUserIds));
        $db->exec("DELETE FROM notifications WHERE user_id IN ({$inUsers})");
        $db->exec("DELETE FROM job_alerts WHERE user_id IN ({$inUsers})");
        $db->exec("DELETE FROM jobseeker_preferred_categories WHERE user_id IN ({$inUsers})");
        $db->exec("DELETE FROM jobseeker_profiles WHERE user_id IN ({$inUsers})");
        $db->exec("DELETE FROM users WHERE id IN ({$inUsers})");
        $db->exec("DELETE FROM companies WHERE slug = 'e2e-matching-labs-9205'");
        $placeholders = implode(',', array_fill(0, count($testEmails), '?'));
        $db->prepare("DELETE FROM email_queue WHERE to_email IN ({$placeholders})")->execute($testEmails);
    } catch (\Throwable $e) {
        // Ignore cleanup errors
    }
};

$cleanupFn();

try {
    // 1. City Alias & District Resolution
    echo "\n--- 1. City Alias & Urban District Resolution ---\n";
    $locBlr = SeekerPreferenceService::resolveCityLocation($db, 'Bengaluru', false);
    assertAlertTest((int)($locBlr['district_id'] ?? 0) === 250 && ($locBlr['district'] ?? '') === 'Bengaluru Urban', "1.1 'Bengaluru' resolves to Bengaluru Urban (250) instead of Rural", $passed, $failed);

    $locBang = SeekerPreferenceService::resolveCityLocation($db, 'Bangalore', false);
    assertAlertTest((int)($locBang['district_id'] ?? 0) === 250, "1.2 'Bangalore' alias resolves to Bengaluru Urban (250)", $passed, $failed);

    $locLondon = SeekerPreferenceService::resolveCityLocation($db, 'London', true);
    assertAlertTest(($locLondon['country'] ?? '') === 'Outside India' && $locLondon['state_id'] === null && $locLondon['district_id'] === null && ($locLondon['city'] ?? '') === 'London', "1.3 'London' + Outside India keeps city without forcing Indian district", $passed, $failed);

    // Fetch existing active category IDs (1 = IT, 5 = Engineering or fallback)
    $itCatId = (int)($db->query("SELECT id FROM job_categories WHERE slug = 'information-technology' LIMIT 1")->fetchColumn() ?: 1);
    $engCatId = (int)($db->query("SELECT id FROM job_categories WHERE slug = 'engineering' LIMIT 1")->fetchColumn() ?: 5);

    // Seed Users
    $insUser = $db->prepare("INSERT INTO users (id, full_name, email, mobile, password_hash, role, status, email_verified) VALUES (?, ?, ?, ?, 'hash', ?, 'active', 1)");
    $insUser->execute([9201, 'Aarav Fresher BLR', 'e2e_fresher_blr@nexhire.com', '9898999201', 'jobseeker']);
    $insUser->execute([9202, 'Meera Exp Pune', 'e2e_exp_pune@nexhire.com', '9898999202', 'jobseeker']);
    $insUser->execute([9203, 'Rohan London Remote', 'e2e_london_remote@nexhire.com', '9898999203', 'jobseeker']);
    $insUser->execute([9204, 'Neha OptOut BLR', 'e2e_optout_blr@nexhire.com', '9898999204', 'jobseeker']);
    $insUser->execute([9205, 'Recruiter Alert Corp', 'e2e_alert_recruiter_9205@nexhire.com', '9898999205', 'recruiter']);

    $db->prepare("INSERT INTO companies (name, slug, is_active, is_verified, status) VALUES ('E2E Matching Labs', 'e2e-matching-labs-9205', 1, 1, 'active')")->execute();
    $companyId = (int)$db->lastInsertId();

    // 2. Apply Registration Profiles
    echo "\n--- 2. Registration Profile & Alert Creation ---\n";
    SeekerPreferenceService::applyRegistrationProfile($db, 9201, [
        'work_status'          => 'fresher',
        'current_city'         => 'Bengaluru',
        'work_mode_preference' => 'hybrid',
        'preferred_categories' => [$itCatId],
        'job_updates_optin'    => '1',
    ]);
    SeekerPreferenceService::applyRegistrationProfile($db, 9202, [
        'work_status'          => 'experienced',
        'experience_years'     => '5',
        'current_city'         => 'Pune',
        'work_mode_preference' => 'onsite',
        'preferred_categories' => [$itCatId],
        'job_updates_optin'    => '1',
    ]);
    SeekerPreferenceService::applyRegistrationProfile($db, 9203, [
        'work_status'          => 'experienced',
        'experience_years'     => '2',
        'outside_india'        => '1',
        'current_city'         => 'London',
        'work_mode_preference' => 'remote',
        'job_updates_optin'    => '1',
    ]);
    SeekerPreferenceService::applyRegistrationProfile($db, 9204, [
        'work_status'          => 'fresher',
        'current_city'         => 'Bengaluru',
        'work_mode_preference' => 'hybrid',
        'preferred_categories' => [$itCatId],
        'job_updates_optin'    => '0',
    ]);

    $a1Alerts = $db->query("SELECT * FROM job_alerts WHERE user_id = 9201")->fetchAll(PDO::FETCH_ASSOC);
    $c3Alerts = $db->query("SELECT * FROM job_alerts WHERE user_id = 9203")->fetchAll(PDO::FETCH_ASSOC);
    $d4Alerts = $db->query("SELECT * FROM job_alerts WHERE user_id = 9204")->fetchAll(PDO::FETCH_ASSOC);

    assertAlertTest(count($a1Alerts) === 1 && (int)$a1Alerts[0]['district_id'] === 250 && $a1Alerts[0]['work_type'] === 'hybrid', "2.1 Candidate A (Fresher BLR) alert saved with district 250 + hybrid", $passed, $failed);
    assertAlertTest(count($c3Alerts) === 1 && $c3Alerts[0]['work_type'] === 'remote' && (int)$c3Alerts[0]['is_active'] === 1, "2.2 Candidate C (Outside India London, no categories) still gets active remote alert", $passed, $failed);
    assertAlertTest(count($d4Alerts) === 0, "2.3 Candidate D (Updates opt-out = 0) gets 0 auto-created alerts", $passed, $failed);

    // 3. Seed 4 city-only / experience-differentiated jobs (state_id & district_id NULL like production dataset)
    echo "\n--- 3. Seed Differentiated Jobs (City-Only Without District IDs) ---\n";
    $insJob = $db->prepare("
        INSERT INTO jobs (title, slug, company_id, recruiter_id, category_id, city, location_text, salary_min, salary_max, experience_min, experience_max, work_type, job_type, status, deadline, approved_at, created_at)
        VALUES (?, ?, ?, 9205, ?, ?, ?, 600000, 1200000, ?, ?, ?, ?, 'active', DATE_ADD(CURDATE(), INTERVAL 30 DAY), NOW(), NOW())
    ");

    $insJob->execute(['Fresher React Associate', 'e2e-fresher-react-blr-' . uniqid(), $companyId, $itCatId, 'Bangalore', 'Bangalore, Karnataka', 0.0, 1.0, 'hybrid', 'full_time']);
    $jobFresherBlr = (int)$db->lastInsertId();
    $createdJobIds[] = $jobFresherBlr;

    $insJob->execute(['Principal Cloud Architect', 'e2e-principal-cloud-blr-' . uniqid(), $companyId, $itCatId, 'Bangalore', 'Bangalore, Karnataka', 7.0, 12.0, 'hybrid', 'full_time']);
    $jobSeniorBlr = (int)$db->lastInsertId();
    $createdJobIds[] = $jobSeniorBlr;

    $insJob->execute(['Senior PHP Tech Lead', 'e2e-senior-php-pune-' . uniqid(), $companyId, $itCatId, 'Pune', 'Pune, Maharashtra', 4.0, 7.0, 'onsite', 'full_time']);
    $jobSeniorPune = (int)$db->lastInsertId();
    $createdJobIds[] = $jobSeniorPune;

    $insJob->execute(['Distributed Systems Remote Engineer', 'e2e-remote-systems-' . uniqid(), $companyId, $engCatId, 'London', 'London / Remote', 1.0, 3.0, 'remote', 'full_time']);
    $jobRemoteEng = (int)$db->lastInsertId();
    $createdJobIds[] = $jobRemoteEng;

    // 4. Verify Activation Notification + /jobs & /seeker/job-alerts Suggestion Accuracy
    echo "\n--- 4. Activation Notification & Personalized Ranking/Suggestions ---\n";
    $initNotifId = SeekerPreferenceService::sendInitialActivationMatchNotification($db, 9201);
    assertAlertTest($initNotifId > 0, "4.1 Initial activation match notification dispatched for Candidate A", $passed, $failed);
    $dupInit = SeekerPreferenceService::sendInitialActivationMatchNotification($db, 9201);
    assertAlertTest($dupInit === 0, "4.2 Initial activation match notification deduplicates repeat call", $passed, $failed);

    $summaryA = SeekerPreferenceService::countMatchingJobsForUser(9201, 20);
    $idsA = array_map(fn($j) => (int)$j['id'], $summaryA['jobs']);
    assertAlertTest(in_array($jobFresherBlr, $idsA, true) && !in_array($jobSeniorBlr, $idsA, true) && !in_array($jobSeniorPune, $idsA, true), "4.3 Candidate A live suggestions include Bangalore Fresher job and exclude 7-12yr & Pune jobs", $passed, $failed);

    $recListA = SeekerPreferenceService::getRecommendedJobsForSeeker(9201, 10);
    $recIdsA = array_map('intval', array_column($recListA, 'id'));
    $posFresher = array_search($jobFresherBlr, $recIdsA, true);
    $posSenior = array_search($jobSeniorBlr, $recIdsA, true);
    assertAlertTest($posFresher !== false && ($posSenior === false || $posFresher < $posSenior), "4.4 /seeker/dashboard & /jobs tailored feed ranks Fresher BLR job higher than 7-12yr BLR job", $passed, $failed);

    // 5. Instant Notification + Email Dispatch Isolation Check
    echo "\n--- 5. Instant Dispatch (Notifications + Email Queue) Isolation ---\n";
    $db->exec("DELETE FROM notifications WHERE user_id IN (9201, 9202, 9203, 9204)");
    $db->prepare("DELETE FROM email_queue WHERE to_email IN ('e2e_fresher_blr@nexhire.com', 'e2e_exp_pune@nexhire.com', 'e2e_london_remote@nexhire.com', 'e2e_optout_blr@nexhire.com')")->execute();

    JobAlertService::dispatchJobAlerts($jobFresherBlr);
    $nA1 = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = 9201 AND type = 'job_alert'")->fetchColumn();
    $nB1 = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = 9202 AND type = 'job_alert'")->fetchColumn();
    $nC1 = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = 9203 AND type = 'job_alert'")->fetchColumn();
    $nD1 = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = 9204 AND type = 'job_alert'")->fetchColumn();
    $eA1 = (int)$db->query("SELECT COUNT(*) FROM email_queue WHERE to_email = 'e2e_fresher_blr@nexhire.com'")->fetchColumn();
    $eD1 = (int)$db->query("SELECT COUNT(*) FROM email_queue WHERE to_email = 'e2e_optout_blr@nexhire.com'")->fetchColumn();

    assertAlertTest($nA1 === 1 && $eA1 === 1, "5.1 Fresher BLR Hybrid job triggers bell notification & email for Candidate A despite Bangalore alias & null district_id", $passed, $failed);
    assertAlertTest($nB1 === 0 && $nC1 === 0, "5.2 Pune Exp & London Remote seekers NOT notified for BLR Hybrid job", $passed, $failed);
    assertAlertTest($nD1 === 0 && $eD1 === 0, "5.3 Candidate D (updates opt-out) receives 0 bell alerts & 0 emails", $passed, $failed);

    // Dispatch 7-12 yr Senior BLR job: Fresher A must NOT be notified!
    JobAlertService::dispatchJobAlerts($jobSeniorBlr);
    $nA2 = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = 9201 AND type = 'job_alert'")->fetchColumn();
    $eA2 = (int)$db->query("SELECT COUNT(*) FROM email_queue WHERE to_email = 'e2e_fresher_blr@nexhire.com'")->fetchColumn();
    assertAlertTest($nA2 === 1 && $eA2 === 1, "5.4 7-12yr Senior BLR job does NOT trigger alert notification or email for Fresher Candidate A", $passed, $failed);

    // Dispatch 4-7 yr Pune Onsite job: Experienced Pune B gets notified!
    JobAlertService::dispatchJobAlerts($jobSeniorPune);
    $nB3 = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = 9202 AND type = 'job_alert'")->fetchColumn();
    $eB3 = (int)$db->query("SELECT COUNT(*) FROM email_queue WHERE to_email = 'e2e_exp_pune@nexhire.com'")->fetchColumn();
    assertAlertTest($nB3 === 1 && $eB3 === 1, "5.5 4-7yr Pune Onsite job triggers bell notification & email for Candidate B (5yr Pune Onsite)", $passed, $failed);

    // Dispatch London Remote 1-3 yr job: London Remote C (2 yrs) gets notified!
    JobAlertService::dispatchJobAlerts($jobRemoteEng);
    $nC4 = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = 9203 AND type = 'job_alert'")->fetchColumn();
    $eC4 = (int)$db->query("SELECT COUNT(*) FROM email_queue WHERE to_email = 'e2e_london_remote@nexhire.com'")->fetchColumn();
    assertAlertTest($nC4 === 1 && $eC4 === 1, "5.6 Outside India London Remote job notifies Candidate C (2yr London Remote)", $passed, $failed);

    // Pause Candidate B alert and publish another Pune Senior job -> 0 alerts
    $db->exec("UPDATE job_alerts SET is_active = 0 WHERE user_id = 9202");
    $insJob->execute(['Staff PHP Architect Pune', 'e2e-staff-php-pune-' . uniqid(), $companyId, $itCatId, 'Pune', 'Pune, Maharashtra', 5.0, 8.0, 'onsite', 'full_time']);
    $jobPausedCheck = (int)$db->lastInsertId();
    $createdJobIds[] = $jobPausedCheck;
    JobAlertService::dispatchJobAlerts($jobPausedCheck);
    $nB5 = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = 9202 AND type = 'job_alert'")->fetchColumn();
    assertAlertTest($nB5 === 1, "5.7 Pausing job_alert stops further notifications/category bypass for Candidate B", $passed, $failed);

    // 6. Cron Digest Matching Verification
    echo "\n--- 6. Scheduled Cron Alert Matching (cron_send_emails.php) ---\n";
    // Reset last_sent_at for 9201 only (and pause non-9201 test alerts briefly? Leave 9203 reset too, ensure email_queue clears)
    $db->exec("UPDATE job_alerts SET last_sent_at = NULL WHERE user_id IN (9201, 9203)");
    $db->exec("UPDATE job_alerts SET last_sent_at = NOW() WHERE user_id NOT IN (9201, 9203)");
    $db->exec("DELETE FROM email_queue WHERE to_email IN ('e2e_fresher_blr@nexhire.com', 'e2e_london_remote@nexhire.com')");

    putenv('APP_ENV=testing');
    $cronOut = shell_exec('php ' . escapeshellarg(dirname(__DIR__, 2) . '/cron_send_emails.php'));
    $cronQueueA = $db->query("SELECT subject, body_html FROM email_queue WHERE to_email = 'e2e_fresher_blr@nexhire.com'")->fetchAll(PDO::FETCH_ASSOC);
    $cronQueueC = $db->query("SELECT subject, body_html FROM email_queue WHERE to_email = 'e2e_london_remote@nexhire.com'")->fetchAll(PDO::FETCH_ASSOC);
    $aBody = $cronQueueA[0]['body_html'] ?? '';

    assertAlertTest(count($cronQueueA) === 1 && str_contains($aBody, 'Fresher React Associate') && !str_contains($aBody, 'Principal Cloud Architect'), "6.1 cron_send_emails queues Bangalore Fresher job in Candidate A digest and excludes Senior 7-12yr job", $passed, $failed);
    assertAlertTest(count($cronQueueC) === 1 && str_contains(($cronQueueC[0]['body_html'] ?? ''), 'Distributed Systems Remote Engineer'), "6.2 cron_send_emails queues London Remote job for Candidate C", $passed, $failed);

    // 7. Auto-Prefill, Profile Completeness (Outside India), Search Aliases & Alert Editing
    echo "\n--- 7. Registration Data Reuse, Completeness, Search Aliases & Alert Update ---\n";
    $jobModel = new Job();
    $distSearchRes = $jobModel->getActiveJobs(1, 50, ['district_id' => 250]);
    $distSearchIds = array_map('intval', array_column($distSearchRes['data'] ?? [], 'id'));
    assertAlertTest(in_array($jobFresherBlr, $distSearchIds, true) && !in_array($jobSeniorPune, $distSearchIds, true), "7.1 /jobs filter district_id=250 (Bengaluru Urban) finds city-only 'Bangalore' jobs and excludes Pune", $passed, $failed);

    $stateSearchRes = $jobModel->getActiveJobs(1, 50, ['state_id' => 11]);
    $stateSearchIds = array_map('intval', array_column($stateSearchRes['data'] ?? [], 'id'));
    assertAlertTest(in_array($jobFresherBlr, $stateSearchIds, true) && !in_array($jobSeniorPune, $stateSearchIds, true), "7.2 /jobs filter state_id=11 (Karnataka) finds city-only 'Bangalore' jobs and excludes Pune", $passed, $failed);

    $db->exec("UPDATE jobseeker_profiles SET date_of_birth = '1999-05-10', gender = 'male' WHERE user_id = 9203");
    CandidateProfileService::clearCompletenessCache(9203);
    $compC = CandidateProfileService::calculateCompleteness(9203, true);
    assertAlertTest(!empty($compC['sections']['personal']['complete']) && (int)$compC['sections']['personal']['earned'] === 15, "7.3 Candidate C (Outside India London, state_id=NULL) earns 15/15 on Personal Details", $passed, $failed);

    $aiTestCtrl = new class extends AIController {
        public array $capturedJson = [];
        public function json(array $data, int $statusCode = 200): void { $this->capturedJson = $data; }
    };
    $_SESSION['user_id'] = 9203;
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    $_SESSION['user_name'] = 'Rohan London Remote';
    $aiTestCtrl->fetchProfile();
    $pData = $aiTestCtrl->capturedJson['data']['profile_data'] ?? [];
    assertAlertTest(($pData['full_name'] ?? '') === 'Rohan London Remote' && ($pData['email'] ?? '') === 'e2e_london_remote@nexhire.com' && ($pData['mobile'] ?? '') === '9898999203' && ($pData['city'] ?? '') === 'London' && ($pData['state'] ?? '') === 'Outside India', "7.4 Resume Builder fetchProfile auto-populates full registration identity & Outside India", $passed, $failed);

    $seekerCtrl = new class extends JobSeekerController {
        public ?string $flashType = null;
        public ?string $flashMsg = null;
        public ?string $redirUrl = null;
        protected function flash(string $type, string $message): void { $this->flashType = $type; $this->flashMsg = $message; }
        protected function redirect(string $url): void { $this->redirUrl = $url; }
    };
    $alertAId = (int)$db->query("SELECT id FROM job_alerts WHERE user_id = 9201 LIMIT 1")->fetchColumn();
    $_SESSION['user_id'] = 9201;
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    $_POST = [
        CSRF_TOKEN_NAME => Session::generateCsrfToken(),
        'keywords'      => 'Frontend Trainee',
        'category_id'   => $itCatId,
        'state_id'      => 11,
        'district_id'   => 250,
        'work_type'     => 'remote',
        'job_type'      => 'full_time',
        'salary_min'    => 350000,
        'frequency'     => 'weekly',
    ];
    $seekerCtrl->updateAlert((string)$alertAId);
    $updatedAlertA = $db->query("SELECT * FROM job_alerts WHERE id = {$alertAId}")->fetch(PDO::FETCH_ASSOC);
    assertAlertTest($seekerCtrl->flashType === 'success' && ($updatedAlertA['keywords'] ?? '') === 'Frontend Trainee' && ($updatedAlertA['work_type'] ?? '') === 'remote' && ($updatedAlertA['frequency'] ?? '') === 'weekly', "7.5 updateAlert saves modified alert criteria and frequency", $passed, $failed);

    // IDOR check: Candidate B (9202) cannot edit Candidate A (9201) alert
    $_SESSION['user_id'] = 9202;
    $_POST[CSRF_TOKEN_NAME] = Session::generateCsrfToken();
    $_POST['keywords'] = 'Hacked';
    $seekerCtrl->updateAlert((string)$alertAId);
    $afterIdor = $db->query("SELECT keywords FROM job_alerts WHERE id = {$alertAId}")->fetchColumn();
    assertAlertTest($afterIdor === 'Frontend Trainee', "7.6 Cross-user IDOR updateAlert strictly blocked", $passed, $failed);

    // toggleEmailAlerts toggle check for 9201
    $_SESSION['user_id'] = 9201;
    $_POST = [CSRF_TOKEN_NAME => Session::generateCsrfToken()];
    $seekerCtrl->toggleEmailAlerts();
    $npAfterPause = json_decode((string)$db->query("SELECT notification_preferences FROM jobseeker_profiles WHERE user_id = 9201")->fetchColumn(), true);
    $seekerCtrl->toggleEmailAlerts();
    $npAfterResume = json_decode((string)$db->query("SELECT notification_preferences FROM jobseeker_profiles WHERE user_id = 9201")->fetchColumn(), true);
    assertAlertTest((int)($npAfterPause['email_jobs'] ?? -1) === 0 && (int)($npAfterResume['email_jobs'] ?? -1) === 1, "7.7 toggleEmailAlerts toggles notification_preferences email_jobs 1 -> 0 -> 1", $passed, $failed);

    // Partial-tab ProfileController::updatePersonal() save (#tab-about) MUST preserve registration city & experience
    $profCtrl = new class extends ProfileController {
        protected function flash(string $type, string $message): void {}
        protected function redirect(string $url): void {}
    };
    $_SESSION['user_id'] = 9201;
    $_SESSION['user_role'] = ROLE_JOBSEEKER;
    $_POST = [
        CSRF_TOKEN_NAME    => Session::generateCsrfToken(),
        'profile_headline' => 'Fresher React Associate',
        'profile_summary'  => 'Ready to ship clean web apps.',
    ];
    $profCtrl->updatePersonal();
    $profA9201 = $db->query("SELECT city, state_id, district_id, total_experience_years, profile_headline FROM jobseeker_profiles WHERE user_id = 9201")->fetch(PDO::FETCH_ASSOC);
    assertAlertTest(($profA9201['city'] ?? '') === 'Bengaluru' && (int)($profA9201['district_id'] ?? 0) === 250 && $profA9201['total_experience_years'] !== null && (float)$profA9201['total_experience_years'] === 0.0 && ($profA9201['profile_headline'] ?? '') === 'Fresher React Associate', "7.8 Partial-tab profile save (#tab-about) preserves registration city, district & 0.0 fresher experience", $passed, $failed);

} catch (\Throwable $e) {
    echo "\n[FATAL EXCEPTION] " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    $cleanupFn();
}

echo "\n========================================================================\n";
echo "Total Tests Run: " . ($passed + $failed) . "\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "========================================================================\n";

exit($failed > 0 ? 1 : 0);
