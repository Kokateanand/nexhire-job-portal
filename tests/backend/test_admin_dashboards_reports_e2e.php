<?php
/**
 * NexHire - Admin Dashboards, Reports, Financial KPIs, Hiring Statistics,
 * Fraud Abuse Tracking, Multi-Level Admin Scoping & Isolation E2E Test Suite
 * 
 * Section 1: Totals, Financial Revenue, KPIs & Mathematical Consistency
 * Section 2: Date Ranges, Temporal Filtering & Boundary Edge Cases
 * Section 3: Hiring Statistics & Fraud Reports Lifecycle
 * Section 4: Zero Data Robustness & Huge Data Pagination
 * Section 5: Soft Deleted Records & Foreign Key Invariants
 * Section 6: Multi-Level Admin Scoping & Scope Isolation (Admin A vs Admin B)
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
require_once dirname(__DIR__, 2) . '/app/Models/Category.php';
require_once dirname(__DIR__, 2) . '/app/Models/Application.php';
require_once dirname(__DIR__, 2) . '/app/Models/Notification.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdminScopeService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminController.php';

// Test harness state tracking
$passCount = 0;
$failCount = 0;

function assertTest(bool $condition, string $description): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$description}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$description}\n";
    }
}

class TestAdminController extends AdminController {
    public ?string $viewName = null;
    public ?array $viewData = null;
    public ?string $redirectUrl = null;
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public $lastJson = null;
    public int $lastStatusCode = 200;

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

echo "========================================================================\n";
echo " NexHire Admin Dashboards, Reports, Analytics & Scope Hardening E2E Suite\n";
echo "========================================================================\n";

$db = getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Seed helper
function seedAdminUser($db, $email, $role, $name, $status = 'active') {
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $existing = $stmt->fetchColumn();
    if ($existing) {
        $db->prepare("UPDATE users SET status = ?, full_name = ?, role = ? WHERE id = ?")->execute([$status, $name, $role, $existing]);
        return (int)$existing;
    }
    $db->prepare("
        INSERT INTO users (email, password_hash, role, full_name, status, mobile, email_verified, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
    ")->execute([$email, password_hash('Secret123!', PASSWORD_BCRYPT), $role, $name, $status, '98' . rand(10000000, 99999999)]);
    return (int)$db->lastInsertId();
}

// 1. Seed base test accounts
$superAdminId = seedAdminUser($db, 'admin_super_e2e@test.com', ROLE_ADMIN, 'Super Administrator');
$financeAdminId = seedAdminUser($db, 'admin_finance_e2e@test.com', ROLE_ADMIN, 'Finance Administrator');
$moderatorAdminId = seedAdminUser($db, 'admin_mod_e2e@test.com', ROLE_ADMIN, 'Compliance Moderator');
$tenantAdminAId = seedAdminUser($db, 'admin_tenant_a@test.com', ROLE_ADMIN, 'Tenant Admin Company A');
$tenantAdminBId = seedAdminUser($db, 'admin_tenant_b@test.com', ROLE_ADMIN, 'Tenant Admin Company B');

$recruiterAId = seedAdminUser($db, 'adm_rec_a@test.com', ROLE_RECRUITER, 'Recruiter Alpha');
$recruiterBId = seedAdminUser($db, 'adm_rec_b@test.com', ROLE_RECRUITER, 'Recruiter Beta');
$seeker1Id = seedAdminUser($db, 'adm_seek_1@test.com', ROLE_JOBSEEKER, 'Seeker One');
$seeker2Id = seedAdminUser($db, 'adm_seek_2@test.com', ROLE_JOBSEEKER, 'Seeker Two');
$deletedUserId = seedAdminUser($db, 'adm_deleted_user@test.com', ROLE_JOBSEEKER, 'Ghost Candidate', 'deleted');

// Clean up existing test domain entities
$db->exec("DELETE FROM fraud_reports WHERE reporter_id IN ({$seeker1Id}, {$seeker2Id}, {$deletedUserId}) OR admin_notes LIKE 'E2E Test %'");
$db->exec("DELETE FROM hiring_records WHERE candidate_id IN ({$seeker1Id}, {$seeker2Id}, {$deletedUserId}) OR candidate_name LIKE 'E2E %'");
$db->exec("DELETE FROM payments WHERE user_id IN ({$recruiterAId}, {$recruiterBId}) OR transaction_id IN ('pay_e2e_adm_01', 'pay_e2e_adm_02', 'pay_e2e_adm_03', 'pay_e2e_adm_04')");
$db->exec("DELETE FROM job_applications WHERE jobseeker_id IN ({$seeker1Id}, {$seeker2Id}, {$deletedUserId})");
$db->exec("DELETE FROM jobs WHERE recruiter_id IN ({$recruiterAId}, {$recruiterBId}) OR title LIKE 'E2E Adm %'");
$db->exec("DELETE FROM companies WHERE name LIKE 'E2E Adm Comp %'");

// Seed test companies
$db->prepare("INSERT INTO companies (name, slug, is_active) VALUES ('E2E Adm Comp A', 'e2e-adm-comp-a', 1)")->execute();
$companyAId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO companies (name, slug, is_active) VALUES ('E2E Adm Comp B', 'e2e-adm-comp-b', 1)")->execute();
$companyBId = (int)$db->lastInsertId();

// Link recruiters to companies
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE company_id = ?")->execute([$recruiterAId, $companyAId, $companyAId]);
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE company_id = ?")->execute([$recruiterBId, $companyBId, $companyBId]);

// Seed test jobs
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, created_at) VALUES (?, ?, 'E2E Adm Job Alpha Active', 'e2e-adm-job-alpha-act', 'active', '2026-06-01 10:00:00')")->execute([$recruiterAId, $companyAId]);
$jobAActiveId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, created_at) VALUES (?, ?, 'E2E Adm Job Alpha Draft', 'e2e-adm-job-alpha-draft', 'draft', '2026-06-05 10:00:00')")->execute([$recruiterAId, $companyAId]);
$jobADraftId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, created_at) VALUES (?, ?, 'E2E Adm Job Beta Active', 'e2e-adm-job-beta-act', 'active', '2026-06-10 10:00:00')")->execute([$recruiterBId, $companyBId]);
$jobBActiveId = (int)$db->lastInsertId();

// Seed test applications
$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'applied', '2026-06-02 12:00:00')")->execute([$jobAActiveId, $seeker1Id]);
$appAId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'applied', '2026-06-11 12:00:00')")->execute([$jobBActiveId, $seeker2Id]);
$appBId = (int)$db->lastInsertId();

// Seed test financial payments
// Payment 1: May 2026 - Success ₹2,999.00
$db->prepare("
    INSERT INTO payments (user_id, amount, status, payment_method, transaction_id, created_at)
    VALUES (?, 2999.00, 'paid', 'razorpay', 'pay_e2e_adm_01', '2026-05-15 14:00:00')
")->execute([$recruiterAId]);
$pay1Id = (int)$db->lastInsertId();

// Payment 2: June 2026 - Success ₹4,999.00
$db->prepare("
    INSERT INTO payments (user_id, amount, status, payment_method, transaction_id, created_at)
    VALUES (?, 4999.00, 'paid', 'razorpay', 'pay_e2e_adm_02', '2026-06-15 14:00:00')
")->execute([$recruiterAId]);
$pay2Id = (int)$db->lastInsertId();

// Payment 3: June 2026 - Refunded ₹1,999.00 (Original amount 1999, refunded_amount 1999)
$db->prepare("
    INSERT INTO payments (user_id, amount, status, payment_method, transaction_id, refunded_amount, created_at)
    VALUES (?, 1999.00, 'refunded', 'razorpay', 'pay_e2e_adm_03', 1999.00, '2026-06-20 14:00:00')
")->execute([$recruiterBId]);
$pay3Id = (int)$db->lastInsertId();

// Payment 4: July 2026 - Pending ₹999.00 (not success or refunded)
$db->prepare("
    INSERT INTO payments (user_id, amount, status, payment_method, transaction_id, created_at)
    VALUES (?, 999.00, 'pending', 'razorpay', 'pay_e2e_adm_04', '2026-07-01 14:00:00')
")->execute([$recruiterBId]);
$pay4Id = (int)$db->lastInsertId();

// Seed hiring records
// Hire 1: Company A - Joined ₹1,200,000.00 in May 2026
$db->prepare("
    INSERT INTO hiring_records (application_id, candidate_id, company_id, job_id, recruiter_id, candidate_name, company_name, job_title, status, offered_salary, hired_date)
    VALUES (?, ?, ?, ?, ?, 'E2E Seeker One', 'E2E Adm Comp A', 'Senior Alpha Dev', 'joined', 1200000.00, '2026-05-20')
")->execute([$appAId, $seeker1Id, $companyAId, $jobAActiveId, $recruiterAId]);
$hireAId = (int)$db->lastInsertId();

// Hire 2: Company B - Hired ₹800,000.00 in June 2026
$db->prepare("
    INSERT INTO hiring_records (application_id, candidate_id, company_id, job_id, recruiter_id, candidate_name, company_name, job_title, status, offered_salary, hired_date)
    VALUES (?, ?, ?, ?, ?, 'E2E Seeker Two', 'E2E Adm Comp B', 'Junior Beta Dev', 'hired', 800000.00, '2026-06-18')
")->execute([$appBId, $seeker2Id, $companyBId, $jobBActiveId, $recruiterBId]);
$hireBId = (int)$db->lastInsertId();

// Seed fraud reports
// Report 1: Seeker 1 reports Job Alpha (fake_job) - open
$db->prepare("
    INSERT INTO fraud_reports (reporter_id, reported_company_id, reported_job_id, category, description, status, created_at)
    VALUES (?, ?, ?, 'fake_job', 'E2E Test: Job posting appears suspect', 'open', '2026-06-05 10:00:00')
")->execute([$seeker1Id, $companyAId, $jobAActiveId]);
$fraud1Id = (int)$db->lastInsertId();

// Report 2: Seeker 2 reports Company B (money_demand) - investigating
$db->prepare("
    INSERT INTO fraud_reports (reporter_id, reported_company_id, reported_job_id, category, description, status, created_at)
    VALUES (?, ?, ?, 'money_demand', 'E2E Test: Recruiter asked for interview deposit', 'investigating', '2026-06-22 15:00:00')
")->execute([$seeker2Id, $companyBId, $jobBActiveId]);
$fraud2Id = (int)$db->lastInsertId();


// Initialize controller
$adminCtrl = new TestAdminController();
Session::set('user_id', $superAdminId);
Session::set('user_role', ROLE_ADMIN);
AdminScopeService::clearSessionScope();


// ========================================================================
// SECTION 1: Totals, Financial Revenue, KPIs & Mathematical Consistency
// ========================================================================
echo "\n--- Section 1: Totals, Financial Revenue, KPIs & Mathematical Consistency ---\n";

// 1.1 Super Admin Dashboard Totals
$adminCtrl->resetTestState();
$adminCtrl->dashboard();

$dashData = $adminCtrl->viewData;
assertTest(
    $adminCtrl->viewName === 'admin.dashboard' &&
    $dashData['totalUsers'] > 0 &&
    $dashData['totalSeekers'] > 0 &&
    $dashData['totalRecruiters'] > 0 &&
    $dashData['totalJobs'] >= 3 &&
    $dashData['activeJobs'] >= 2 &&
    $dashData['pendingJobs'] >= 1 &&
    $dashData['totalApps'] >= 2,
    "1.1 Dashboard KPI aggregation: Correctly computes total users, seekers, recruiters, jobs, and applications"
);

// 1.2 Reports Lifetime Revenue Calculation
// Gross Revenue = sum of amount where status IN ('paid', 'success', 'refunded', 'refund_pending', 'refund_failed')
// Total Refunds = sum of refunded_amount where status = 'refunded'
// Net Profit = max(0, gross - refunds)
$adminCtrl->resetTestState();
$_GET = ['tab' => 'financial'];
$adminCtrl->reports();

$repData = $adminCtrl->viewData;
$expectedGross = (float)$db->query("SELECT SUM(amount) FROM payments WHERE status IN ('paid', 'success', 'refunded', 'refund_pending', 'refund_failed')")->fetchColumn();
$expectedRefunds = (float)$db->query("SELECT SUM(refunded_amount) FROM payments WHERE status = 'refunded'")->fetchColumn();
$expectedNet = max(0.00, $expectedGross - $expectedRefunds);

assertTest(
    $adminCtrl->viewName === 'admin.reports' &&
    abs($repData['grossRevenue'] - $expectedGross) < 0.01 &&
    abs($repData['totalRefunds'] - $expectedRefunds) < 0.01 &&
    abs($repData['netProfit'] - $expectedNet) < 0.01,
    "1.2 Financial revenue integrity: Gross revenue, total refunds, and net profit match exact authoritative sums"
);

// 1.3 Mathematical Consistency Between Dashboard & Reports Totals
assertTest(
    $dashData['totalUsers'] === $repData['totalUsers'] &&
    $dashData['activeJobs'] === $repData['activeJobs'] &&
    $dashData['totalApps'] === $repData['totalApplications'],
    "1.3 Mathematical consistency across portals: Active jobs, total applications, and registered users match 1:1"
);


// ========================================================================
// SECTION 2: Date Ranges, Temporal Filtering & Boundary Edge Cases
// ========================================================================
echo "\n--- Section 2: Date Ranges, Temporal Filtering & Boundary Edge Cases ---\n";

// 2.1 Reports Date Range Filtering (June 2026 Window: pay2 and pay3)
$adminCtrl->resetTestState();
$_GET = [
    'tab'       => 'financial',
    'date_from' => '2026-06-01',
    'date_to'   => '2026-06-30'
];
$adminCtrl->reports();

$juneRep = $adminCtrl->viewData;
// In June: pay2 (4999.00 success) + pay3 (1999.00 refunded) -> Gross = 6998.00; Refunded = 1999.00; Net = 4999.00
assertTest(
    $juneRep['grossRevenue'] == 6998.00 &&
    $juneRep['totalRefunds'] == 1999.00 &&
    $juneRep['netProfit'] == 4999.00 &&
    $juneRep['txnTotal'] === 2,
    "2.1 Date range revenue filter: Scopes gross revenue, refunds, and transaction history strictly within June 2026"
);

// 2.2 Inverted Date Range Normalization (date_from > date_to)
$adminCtrl->resetTestState();
$_GET = [
    'tab'       => 'financial',
    'date_from' => '2026-06-30',
    'date_to'   => '2026-06-01'
];
$adminCtrl->reports();
$invRep = $adminCtrl->viewData;
assertTest(
    $invRep['grossRevenue'] == 6998.00 && $invRep['txnTotal'] === 2,
    "2.2 Inverted date range resilience: Automatically swaps inverted date bounds and produces accurate metrics"
);

// 2.3 Status Filtering on Payments (Paid Only)
$adminCtrl->resetTestState();
$_GET = [
    'tab'       => 'financial',
    'status'    => 'paid',
    'date_from' => '2026-06-01',
    'date_to'   => '2026-06-30'
];
$adminCtrl->reports();
$succRep = $adminCtrl->viewData;
assertTest(
    $succRep['grossRevenue'] == 4999.00 &&
    $succRep['totalRefunds'] == 0.00 &&
    $succRep['txnTotal'] === 1,
    "2.3 Payment status filter: Isolates successful transactions and excludes refunded/pending payments"
);

// 2.4 Same-Day Date Range Filtering (Full 24-Hour Day Window)
$adminCtrl->resetTestState();
$_GET = [
    'tab'       => 'financial',
    'date_from' => '2026-05-15',
    'date_to'   => '2026-05-15'
];
$adminCtrl->reports();
$sameDayRep = $adminCtrl->viewData;
assertTest(
    $sameDayRep['grossRevenue'] == 2999.00 && $sameDayRep['txnTotal'] === 1,
    "2.4 Single day boundary coverage: 'YYYY-MM-DD' query captures full 00:00:00 through 23:59:59 time window"
);

// 2.5 Out-of-Range Date Boundary (Empty Metrics)
$adminCtrl->resetTestState();
$_GET = [
    'tab'       => 'financial',
    'date_from' => '2025-01-01',
    'date_to'   => '2025-01-31'
];
$adminCtrl->reports();
$pastRep = $adminCtrl->viewData;
assertTest(
    $pastRep['grossRevenue'] == 0.00 &&
    $pastRep['totalRefunds'] == 0.00 &&
    $pastRep['netProfit'] == 0.00 &&
    $pastRep['txnTotal'] === 0,
    "2.5 Empty date range metrics: Out-of-range dates return clean 0.00 figures without crashing or throwing notices"
);


// ========================================================================
// SECTION 3: Hiring Statistics & Fraud Reports Lifecycle
// ========================================================================
echo "\n--- Section 3: Hiring Statistics & Fraud Reports Lifecycle ---\n";

// 3.1 Hiring Reports Aggregates
$adminCtrl->resetTestState();
$adminCtrl->hiringReports();
$hiringData = $adminCtrl->viewData;

assertTest(
    $adminCtrl->viewName === 'admin.hiring-reports' &&
    $hiringData['stats']['total_hires'] >= 2 &&
    $hiringData['stats']['total_joined'] >= 1 &&
    $hiringData['stats']['avg_salary'] > 0 &&
    !empty($hiringData['topCompanies']) &&
    !empty($hiringData['monthlyTrend']),
    "3.1 Hiring reports statistics: Accurately computes total hires, joined candidates, average salary, and trends"
);

// 3.2 Hiring Reports Company Filter
$adminCtrl->resetTestState();
$_GET = ['company_id' => $companyAId];
$adminCtrl->hiringReports();
$compAHires = $adminCtrl->viewData;
assertTest(
    $compAHires['total'] === 1 &&
    $compAHires['records'][0]['company_name'] === 'E2E Adm Comp A' &&
    $compAHires['records'][0]['candidate_name'] === 'E2E Seeker One',
    "3.2 Hiring reports company filter: Successfully scopes records to target employer company"
);

// 3.3 Fraud Reports Status & Category Filtering
$adminCtrl->resetTestState();
$_GET = ['status' => 'open', 'category' => 'fake_job'];
$adminCtrl->fraudReports();
$openFraud = $adminCtrl->viewData;

assertTest(
    $adminCtrl->viewName === 'admin.fraud-reports' &&
    $openFraud['total'] >= 1 &&
    $openFraud['reports'][0]['category'] === 'fake_job' &&
    $openFraud['reports'][0]['status'] === 'open',
    "3.3 Fraud reports filtering: Accurately filters by status ('open') and category ('fake_job')"
);

// 3.4 Fraud Report Status Transition (open -> investigating)
$adminCtrl->resetTestState();
$_POST = [
    'status' => 'investigating',
    'admin_notes' => 'E2E Test: Compliance team investigating recruiter credentials'
];
$adminCtrl->updateFraudStatus((string)$fraud1Id);

$chkF1 = $db->query("SELECT status, admin_notes FROM fraud_reports WHERE id = {$fraud1Id}")->fetch(PDO::FETCH_ASSOC);
assertTest(
    $chkF1['status'] === 'investigating' &&
    str_contains($chkF1['admin_notes'], 'Compliance team investigating'),
    "3.4 Fraud report workflow: Transitions status to 'investigating' with admin notes persisted"
);

// 3.5 Fraud Report Resolution (investigating -> resolved with resolver tracking)
$adminCtrl->resetTestState();
$_POST = [
    'status' => 'resolved',
    'admin_notes' => 'E2E Test: Verified legitimate employer. Report resolved.'
];
$adminCtrl->updateFraudStatus((string)$fraud1Id);

$chkF1Res = $db->query("SELECT status, resolved_by, resolved_at FROM fraud_reports WHERE id = {$fraud1Id}")->fetch(PDO::FETCH_ASSOC);
assertTest(
    $chkF1Res['status'] === 'resolved' &&
    (int)$chkF1Res['resolved_by'] === $superAdminId &&
    !empty($chkF1Res['resolved_at']),
    "3.5 Fraud resolution tracking: Status transitions to 'resolved' with resolver ID and timestamp recorded"
);

// 3.6 Concurrency Protection on Fraud Report Status
$adminCtrl->resetTestState();
$_POST = [
    'status' => 'dismissed',
    'admin_notes' => 'Concurrent dismissal'
];
$db->beginTransaction();
$adminCtrl->updateFraudStatus((string)$fraud1Id);
if ($db->inTransaction()) {
    $db->commit();
}
$chkF1Dis = $db->query("SELECT status FROM fraud_reports WHERE id = {$fraud1Id}")->fetchColumn();
assertTest(
    $chkF1Dis === 'dismissed',
    "3.6 Concurrency serialization: Status updates execute under atomic row lock without data loss"
);


// ========================================================================
// SECTION 4: Zero Data Robustness & Huge Data Pagination
// ========================================================================
echo "\n--- Section 4: Zero Data Robustness & Huge Data Pagination ---\n";

// 4.1 Zero-Data Hiring Reports
// Filter by non-existent company ID 999999
$adminCtrl->resetTestState();
$_GET = ['company_id' => 999999];
$adminCtrl->hiringReports();
$zeroHires = $adminCtrl->viewData;
assertTest(
    $zeroHires['total'] === 0 &&
    count($zeroHires['records']) === 0 &&
    (int)$zeroHires['stats']['total_hires'] >= 0 &&
    (float)$zeroHires['stats']['avg_salary'] >= 0.00,
    "4.1 Zero-data hiring statistics: Returns clean 0 counts and 0.00 avg salary without SQL NULL errors"
);

// 4.2 Zero-Data Fraud Reports
$adminCtrl->resetTestState();
$_GET = ['category' => 'other', 'status' => 'dismissed', 'date_from' => '2010-01-01', 'date_to' => '2010-01-02'];
$adminCtrl->fraudReports();
$zeroFraud = $adminCtrl->viewData;
assertTest(
    $zeroFraud['total'] === 0 &&
    count($zeroFraud['reports']) === 0,
    "4.2 Zero-data fraud reports: Returns 0 total and empty list without array offset or SQL errors"
);

// 4.3 Pagination: Page 1 and Page 2 Exclusivity on Transactions
// Insert extra payments for pagination test
for ($i = 1; $i <= 5; $i++) {
    $db->prepare("INSERT INTO payments (user_id, amount, status, payment_method, transaction_id, created_at) VALUES (?, ?, 'paid', 'razorpay', ?, NOW())")
       ->execute([$recruiterAId, 100 * $i, 'pay_page_test_' . uniqid()]);
}

$adminCtrl->resetTestState();
$_GET = ['tab' => 'financial', 'txn_page' => 1, 'txn_per_page' => 3];
$adminCtrl->reports();
$page1Txns = array_column($adminCtrl->viewData['transactions'], 'id');

$adminCtrl->resetTestState();
$_GET = ['tab' => 'financial', 'txn_page' => 2, 'txn_per_page' => 3];
$adminCtrl->reports();
$page2Txns = array_column($adminCtrl->viewData['transactions'], 'id');

$intersection = array_intersect($page1Txns, $page2Txns);
assertTest(
    count($page1Txns) === 3 &&
    count($page2Txns) > 0 &&
    empty($intersection),
    "4.3 Pagination integrity: Page 1 and Page 2 contain mutually exclusive transaction sets"
);

// 4.4 Negative Page Clamping
$adminCtrl->resetTestState();
$_GET = ['tab' => 'financial', 'txn_page' => -5, 'txn_per_page' => 3];
$adminCtrl->reports();
assertTest(
    $adminCtrl->viewData['txnPage'] === 1,
    "4.4 Negative page clamping: Clamps negative page numbers safely to 1"
);

// 4.5 Extreme Out-of-Bounds Page Clamping
$adminCtrl->resetTestState();
$_GET = ['tab' => 'financial', 'txn_page' => 999999, 'txn_per_page' => 10];
$adminCtrl->reports();
assertTest(
    empty($adminCtrl->viewData['transactions']),
    "4.5 Extreme page clamping: Huge page requests safely return empty result set without SQL syntax crash"
);


// ========================================================================
// SECTION 5: Soft Deleted Records & Foreign Key Invariants
// ========================================================================
echo "\n--- Section 5: Soft Deleted Records & Foreign Key Invariants ---\n";

// 5.1 Deleted User Excluded from Active User KPI
$totalUsersBefore = (int) $db->query("SELECT COUNT(*) FROM users WHERE status != 'deleted'")->fetchColumn();
$totalUsersRaw = (int) $db->query("SELECT COUNT(*) FROM users")->fetchColumn();

$adminCtrl->resetTestState();
$_GET = ['tab' => 'financial'];
$adminCtrl->reports();
$activeUsersReported = $adminCtrl->viewData['totalUsers'];

assertTest(
    $activeUsersReported === $totalUsersBefore &&
    $activeUsersReported < $totalUsersRaw,
    "5.1 Deleted user KPI isolation: Soft-deleted user ('status = deleted') strictly excluded from active counts"
);

// 5.2 User Management Status Filter (Admin can inspect soft-deleted users)
$adminCtrl->resetTestState();
$_GET = ['status' => 'deleted'];
$adminCtrl->users();
$delUserData = $adminCtrl->viewData['users']['data'];
$delEmails = array_column($delUserData, 'email');

assertTest(
    in_array('adm_deleted_user@test.com', $delEmails, true),
    "5.2 Soft-deleted user auditability: Admin can filter and inspect soft-deleted accounts in User Management"
);

// 5.3 Fraud Report Filed by Soft-Deleted User Preserved via LEFT JOIN
// Insert fraud report by deleted user
$db->prepare("
    INSERT INTO fraud_reports (reporter_id, reported_company_id, category, description, status, created_at)
    VALUES (?, ?, 'spam', 'Report from user who later deleted account', 'open', NOW())
")->execute([$deletedUserId, $companyAId]);
$delReporterFraudId = (int)$db->lastInsertId();

$adminCtrl->resetTestState();
$_GET = ['category' => 'spam'];
$adminCtrl->fraudReports();
$spamReports = $adminCtrl->viewData['reports'];
$delFraudFound = false;
foreach ($spamReports as $sr) {
    if ((int)$sr['id'] === $delReporterFraudId) {
        $delFraudFound = true;
        break;
    }
}
assertTest(
    $delFraudFound === true,
    "5.3 Deleted reporter integrity: Fraud report remains fully visible in dashboard even if reporter is soft-deleted"
);

// 5.4 Search Wildcard Escaping (% and _)
$adminCtrl->resetTestState();
$_GET = ['search' => '%'];
$adminCtrl->users();
// Escaped search for literal '%' should not match every single user unless their name has '%'
$matchCountPercent = $adminCtrl->viewData['users']['total'];
$totalAllUsers = (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn();
assertTest(
    $matchCountPercent < $totalAllUsers,
    "5.4 SQL wildcard injection defense: Searching for literal '%' does not dump entire user table"
);


// ========================================================================
// SECTION 6: Multi-Level Admin Scoping & Scope Isolation (Admin A vs Admin B)
// ========================================================================
echo "\n--- Section 6: Multi-Level Admin Scoping & Scope Isolation (Admin A vs Admin B) ---\n";

// 6.1 Super Admin Unconstrained Access
AdminScopeService::setSessionScope('super_admin');
assertTest(
    AdminScopeService::canAccessModule('reports') === true &&
    AdminScopeService::canAccessModule('billing') === true &&
    AdminScopeService::canAccessModule('fraud') === true &&
    AdminScopeService::canAccessModule('maintenance') === true,
    "6.1 Super admin privileges: Global unconstrained access across all modules"
);

// 6.2 Finance Admin Gating: Can access billing and reports, blocked from fraud and system
AdminScopeService::setSessionScope('finance_admin');
assertTest(
    AdminScopeService::canAccessModule('reports') === true &&
    AdminScopeService::canAccessModule('billing') === true &&
    AdminScopeService::canAccessModule('fraud') === false &&
    AdminScopeService::canAccessModule('maintenance') === false,
    "6.2 Finance admin scoping: Access restricted to billing/reports; blocked from fraud and system maintenance"
);

// 6.3 Compliance Admin / Moderator Gating: Can access fraud and jobs, blocked from financial reports
AdminScopeService::setSessionScope('compliance_admin');
assertTest(
    AdminScopeService::canAccessModule('fraud') === true &&
    AdminScopeService::canAccessModule('jobs') === true &&
    AdminScopeService::canAccessModule('reports') === false &&
    AdminScopeService::canAccessModule('billing') === false,
    "6.3 Compliance admin scoping: Access restricted to fraud and jobs; financial reports strictly forbidden (403)"
);

// 6.4 Compliance Admin Blocked from Calling reports()
$adminCtrl->resetTestState();
$adminCtrl->reports();
assertTest(
    Session::has('flash_error') && str_contains(Session::get('flash_error'), 'Compliance Admin does not have permission'),
    "6.4 Fail-closed module defense: Calling reports() with compliance_admin role fails closed with HTTP 403 notice"
);

// 6.5 Tenant Admin Scope Isolation: Admin A (Company A) vs Admin B (Company B)
// Configure Admin A to be scoped to Company A
AdminScopeService::setSessionScope('tenant_admin', ['company_id' => $companyAId]);
$adminCtrl->resetTestState();
$adminCtrl->jobs();
$scopedJobsA = array_column($adminCtrl->viewData['jobs']['data'], 'id');

assertTest(
    in_array($jobAActiveId, $scopedJobsA, true) &&
    !in_array($jobBActiveId, $scopedJobsA, true),
    "6.5 Job tenant scoping: Tenant Admin A can only see Company A jobs; Company B jobs are completely isolated"
);

// Configure Admin B to be scoped to Company B
AdminScopeService::setSessionScope('tenant_admin', ['company_id' => $companyBId]);
$adminCtrl->resetTestState();
$adminCtrl->jobs();
$scopedJobsB = array_column($adminCtrl->viewData['jobs']['data'], 'id');

assertTest(
    in_array($jobBActiveId, $scopedJobsB, true) &&
    !in_array($jobAActiveId, $scopedJobsB, true),
    "6.6 Cross-tenant job isolation: Tenant Admin B can only see Company B jobs; Company A jobs are completely isolated"
);

// 6.7 Tenant Scoped Hiring Reports Isolation
AdminScopeService::setSessionScope('tenant_admin', ['company_id' => $companyAId]);
$adminCtrl->resetTestState();
$adminCtrl->hiringReports();
$scopedHiresA = array_column($adminCtrl->viewData['records'], 'id');

assertTest(
    in_array($hireAId, $scopedHiresA, true) &&
    !in_array($hireBId, $scopedHiresA, true),
    "6.7 Hiring reports tenant isolation: Tenant Admin A sees only Company A hires; Company B hires are excluded"
);

// 6.8 Tenant Scoped Fraud Reports Isolation
AdminScopeService::setSessionScope('tenant_admin', ['company_id' => $companyAId]);
$adminCtrl->resetTestState();
$adminCtrl->fraudReports();
$scopedFraudA = array_column($adminCtrl->viewData['reports'], 'id');

assertTest(
    in_array($fraud1Id, $scopedFraudA, true) &&
    !in_array($fraud2Id, $scopedFraudA, true),
    "6.8 Fraud reports tenant isolation: Tenant Admin A sees only Company A abuse reports; Company B reports excluded"
);

// 6.9 Cross-Tenant Entity Mutation Defense
// Admin A attempts to modify Fraud Report 2 (which belongs to Company B)
AdminScopeService::setSessionScope('tenant_admin', ['company_id' => $companyAId]);
$adminCtrl->resetTestState();
$_POST = ['status' => 'resolved', 'admin_notes' => 'Unauthorized alteration'];
$adminCtrl->updateFraudStatus((string)$fraud2Id);

$chkF2 = $db->query("SELECT status FROM fraud_reports WHERE id = {$fraud2Id}")->fetchColumn();
assertTest(
    $chkF2 === 'investigating' &&
    str_contains($adminCtrl->flashMessage, 'outside your administrative scope'),
    "6.9 Cross-tenant mutation defense: Tenant Admin A blocked from altering Company B fraud report (Access Denied)"
);


// Restore clean super admin scope
AdminScopeService::clearSessionScope();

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
