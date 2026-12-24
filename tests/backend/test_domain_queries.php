<?php
/**
 * Verification of queries across:
 * - job creation
 * - job search
 * - applications
 * - interviews
 * - users
 * - companies
 * - job alerts
 * - messaging
 * - subscriptions
 */

require_once dirname(__DIR__) . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';
require_once dirname(__DIR__, 2) . '/app/Models/Application.php';

$db = getDB();
echo "--- Testing 9 Core Domain Queries ---\n";

// 1. Job Creation
echo "1. Job Creation Query Check: ";
$recruiterId = (int)$db->query("SELECT id FROM users WHERE role = 'recruiter' AND status = 'active' LIMIT 1")->fetchColumn() ?: 3;
$companyId = (int)$db->query("SELECT id FROM companies LIMIT 1")->fetchColumn() ?: 188;
$stateId = (int)$db->query("SELECT id FROM states LIMIT 1")->fetchColumn() ?: 1;
$districtId = (int)$db->query("SELECT id FROM districts LIMIT 1")->fetchColumn() ?: 1;

$stmt = $db->prepare("
    INSERT INTO jobs (company_id, recruiter_id, title, slug, description, requirements, job_type, work_type, 
                      salary_min, salary_max, state_id, district_id, taluka_id, village_id, location_text, status, created_at)
    VALUES (?, ?, 'Temporary Test Job', ?, 'Test Description', 'Requirements', 'full_time', 'remote',
            50000, 80000, ?, ?, NULL, NULL, 'Mumbai, Maharashtra', 'draft', NOW())
");
$stmt->execute([$companyId, $recruiterId, 'test-job-' . uniqid(), $stateId, $districtId]);
$newJobId = (int)$db->lastInsertId();
echo "OK (Job ID: {$newJobId})\n";

// 2. Job Search
echo "2. Job Search Query Check: ";
$jobModel = new Job();
$jobs = $jobModel->getActiveJobs(1, 5, ['search' => 'Developer', 'state_id' => 1]);
echo "OK (Found " . count($jobs['jobs'] ?? $jobs) . " results)\n";

// 3. Applications
echo "3. Applications Query Check: ";
$appModel = new Application();
$appSeeker = $appModel->getBySeeker(2, 1, 5);
echo "OK (Seeker Apps: " . count($appSeeker['applications'] ?? $appSeeker) . ")\n";

// 4. Interviews
echo "4. Interviews Query Check: ";
$intStmt = $db->prepare("
    SELECT s.*, a.jobseeker_id, u.full_name as candidate_name, j.title as job_title
    FROM interview_schedules s
    JOIN job_applications a ON s.application_id = a.id
    JOIN users u ON a.jobseeker_id = u.id
    JOIN jobs j ON a.job_id = j.id
    WHERE s.scheduled_by = 1 AND s.interview_date >= CURDATE()
    ORDER BY s.interview_date ASC, s.interview_time ASC
    LIMIT 10
");
$intStmt->execute();
$interviews = $intStmt->fetchAll(PDO::FETCH_ASSOC);
echo "OK (Upcoming interviews: " . count($interviews) . ")\n";

// 5. Users
echo "5. Users Query Check: ";
$userStmt = $db->prepare("
    SELECT u.id, u.full_name, u.email, u.role, p.state_id, p.district_id, p.profile_headline
    FROM users u
    LEFT JOIN jobseeker_profiles p ON p.user_id = u.id
    WHERE u.status = 'active'
    LIMIT 5
");
$userStmt->execute();
$users = $userStmt->fetchAll(PDO::FETCH_ASSOC);
echo "OK (Active users: " . count($users) . ")\n";

// 6. Companies
echo "6. Companies Query Check: ";
$compModel = new Company();
$compStmt = $db->prepare("
    SELECT c.*, s.name as state_name, d.name as district_name
    FROM companies c
    LEFT JOIN states s ON c.state_id = s.id
    LEFT JOIN districts d ON c.district_id = d.id
    WHERE c.status = 'approved'
    LIMIT 5
");
$compStmt->execute();
$companies = $compStmt->fetchAll(PDO::FETCH_ASSOC);
echo "OK (Approved companies: " . count($companies) . ")\n";

// 7. Job Alerts
echo "7. Job Alerts Query Check: ";
$alertStmt = $db->prepare("
    SELECT a.*, s.name as state_name, d.name as district_name
    FROM job_alerts a
    LEFT JOIN states s ON a.state_id = s.id
    LEFT JOIN districts d ON a.district_id = d.id
    WHERE a.is_active = 1
    LIMIT 5
");
$alertStmt->execute();
$alerts = $alertStmt->fetchAll(PDO::FETCH_ASSOC);
echo "OK (Active alerts: " . count($alerts) . ")\n";

// 8. Messaging
echo "8. Messaging Query Check: ";
$msgStmt = $db->prepare("
    SELECT m.*, u.full_name as sender_name
    FROM messages m
    JOIN users u ON m.sender_id = u.id
    WHERE m.conversation_id = 1
    ORDER BY m.created_at ASC
    LIMIT 10
");
$msgStmt->execute();
$messages = $msgStmt->fetchAll(PDO::FETCH_ASSOC);
echo "OK (Messages queried: " . count($messages) . ")\n";

// 9. Subscriptions
echo "9. Subscriptions Query Check: ";
$activeSubs = $db->query("
    SELECT s.*, p.name as plan_name, p.price as plan_price
    FROM user_subscriptions s
    JOIN subscription_plans p ON s.plan_id = p.id
    WHERE s.status = 'active' AND s.ends_at > NOW()
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);
echo "OK (Active subscriptions: " . count($activeSubs) . ")\n";

// Clean up temporary test job
$db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$newJobId]);
echo "Cleaned up test job #{$newJobId}.\n";

echo "ALL 9 DOMAINS VALIDATED SUCCESSFULLY!\n";
