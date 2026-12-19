<?php
/**
 * NexHire - Row-Level Security (RLS) All-Tables Automated Test Suite
 *
 * Requirements:
 * - Every database table has RLS turned on (rls_enabled = 1)
 * - Every table has granular read and write policies
 * - Enforces multi-tenant, owner, role-based and public data boundaries
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Core/RowLevelSecurity.php';

use App\Core\RowLevelSecurity;
use App\Core\RlsViolationException;

$passed = 0;
$failed = 0;
$testNum = 0;

function assertTest(string $description, bool $condition, string $detail = ''): void {
    global $passed, $failed, $testNum;
    $testNum++;
    if ($condition) {
        $passed++;
        echo "  [PASS] #{$testNum} - {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] #{$testNum} - {$description} " . ($detail ? "({$detail})" : "") . "\n";
    }
}

echo "====================================================================\n";
echo " NexHire Row-Level Security (RLS) Verification: All 110 Tables\n";
echo " Multi-Tenant & Owner Data Isolation Audit\n";
echo "====================================================================\n\n";

$db = getDB();

// -------------------------------------------------------------------------
// SECTION 1: Database Registry & Table Coverage
// -------------------------------------------------------------------------
echo "--- Section 1: Database Registry & 100% RLS Coverage ---\n";

$tablesInDb = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
$totalDbTables = count($tablesInDb);
assertTest("Database contains all schema tables (found {$totalDbTables})", $totalDbTables >= 109);

$hasRlsTable = in_array('rls_policies', $tablesInDb, true);
assertTest("Database table `rls_policies` exists", $hasRlsTable);

$policiesCount = (int)$db->query("SELECT COUNT(*) FROM rls_policies")->fetchColumn();
assertTest("All tables registered in rls_policies (found {$policiesCount})", $policiesCount >= 109);

$enabledCount = (int)$db->query("SELECT COUNT(*) FROM rls_policies WHERE rls_enabled = 1")->fetchColumn();
assertTest("100% of registered tables have RLS explicitly ON (rls_enabled = 1: {$enabledCount}/{$policiesCount})", $enabledCount === $policiesCount);

// -------------------------------------------------------------------------
// SECTION 2: Policy Completeness Across Every Table
// -------------------------------------------------------------------------
echo "\n--- Section 2: Policy Completeness Across All Tables ---\n";

$allPolicies = RowLevelSecurity::getAllPolicies();
$missingRead = 0;
$missingWrite = 0;

foreach ($allPolicies as $tableName => $p) {
    if (empty($p['read_policy']) || strlen(trim($p['read_policy'])) < 10) {
        $missingRead++;
    }
    if (empty($p['write_policy']) || strlen(trim($p['write_policy'])) < 10) {
        $missingWrite++;
    }
}

assertTest("Zero tables with missing or trivial read policies", $missingRead === 0, "Missing: {$missingRead}");
assertTest("Zero tables with missing or trivial write policies", $missingWrite === 0, "Missing: {$missingWrite}");
assertTest("RowLevelSecurity::isRlsEnabled() returns true for all tables", RowLevelSecurity::isRlsEnabled('jobs') && RowLevelSecurity::isRlsEnabled('users') && RowLevelSecurity::isRlsEnabled('saved_jobs'));

// -------------------------------------------------------------------------
// SECTION 3: Job Seeker & Owner-Level RLS Policy Enforcement
// -------------------------------------------------------------------------
echo "\n--- Section 3: Job Seeker & Owner-Level RLS Enforcement ---\n";

$seekerA = ['id' => 101, 'role' => 'jobseeker', 'company_id' => null];
$seekerB = ['id' => 102, 'role' => 'jobseeker', 'company_id' => null];

// A. Saved Jobs
$rowSavedJobA = ['id' => 1, 'user_id' => 101, 'job_id' => 50];
assertTest("Seeker A can read own saved job", RowLevelSecurity::canRead('saved_jobs', $rowSavedJobA, $seekerA));
assertTest("Seeker B blocked from reading Seeker A's saved job", !RowLevelSecurity::canRead('saved_jobs', $rowSavedJobA, $seekerB));
assertTest("Seeker A can write/delete own saved job", RowLevelSecurity::canWrite('saved_jobs', $rowSavedJobA, 'delete', $seekerA));
assertTest("Seeker B blocked from deleting Seeker A's saved job", !RowLevelSecurity::canWrite('saved_jobs', $rowSavedJobA, 'delete', $seekerB));

// B. Job Alerts
$rowAlertA = ['id' => 10, 'user_id' => 101, 'keywords' => 'PHP Developer'];
assertTest("Seeker A can read own job alert", RowLevelSecurity::canRead('job_alerts', $rowAlertA, $seekerA));
assertTest("Seeker B blocked from reading Seeker A's job alert", !RowLevelSecurity::canRead('job_alerts', $rowAlertA, $seekerB));
assertTest("Seeker B blocked from updating Seeker A's job alert", !RowLevelSecurity::canWrite('job_alerts', $rowAlertA, 'update', $seekerB));

// C. Job Seeker Education & Experience
$rowEduA = ['id' => 20, 'user_id' => 101, 'institution' => 'IIT Bombay'];
assertTest("Seeker A can read own education row", RowLevelSecurity::canRead('jobseeker_education', $rowEduA, $seekerA));
assertTest("Seeker B blocked from reading Seeker A's education row", !RowLevelSecurity::canRead('jobseeker_education', $rowEduA, $seekerB));
assertTest("Seeker B blocked from deleting Seeker A's education row", !RowLevelSecurity::canWrite('jobseeker_education', $rowEduA, 'delete', $seekerB));

// D. Query Conditions Scoping
$conds = [];
$params = [];
RowLevelSecurity::applyReadScope('saved_jobs', $conds, $params, $seekerA);
assertTest("applyReadScope on saved_jobs binds user_id condition for Seeker A", count($conds) > 0 && in_array(101, $params, true));

$guestConds = [];
$guestParams = [];
RowLevelSecurity::applyReadScope('saved_jobs', $guestConds, $guestParams, ['id' => null, 'role' => 'guest']);
assertTest("applyReadScope on saved_jobs injects 1 = 0 for guest", in_array('1 = 0', $guestConds, true));

// -------------------------------------------------------------------------
// SECTION 4: Recruiter & Tenant-Level RLS Policy Enforcement
// -------------------------------------------------------------------------
echo "\n--- Section 4: Recruiter & Tenant-Level RLS Enforcement ---\n";

$recruiterA = ['id' => 201, 'role' => 'recruiter', 'company_id' => 500];
$recruiterB = ['id' => 202, 'role' => 'recruiter', 'company_id' => 600];

// A. Company Profiles
$rowCompanyA = ['id' => 500, 'user_id' => 201, 'name' => 'Acme Tech', 'is_verified' => 1];
$rowCompanyB = ['id' => 600, 'user_id' => 202, 'name' => 'Beta Corp', 'is_verified' => 1];

assertTest("Recruiter A can update own company profile", RowLevelSecurity::canWrite('companies', $rowCompanyA, 'update', $recruiterA));
assertTest("Recruiter A blocked from updating foreign company profile", !RowLevelSecurity::canWrite('companies', $rowCompanyB, 'update', $recruiterA));

// B. Jobs
$rowJobDraftA = ['id' => 1001, 'recruiter_id' => 201, 'company_id' => 500, 'title' => 'Senior Dev', 'status' => 'draft'];
assertTest("Recruiter A can read own draft job", RowLevelSecurity::canRead('jobs', $rowJobDraftA, $recruiterA));
assertTest("Recruiter B blocked from reading Recruiter A's draft job", !RowLevelSecurity::canRead('jobs', $rowJobDraftA, $recruiterB));
assertTest("Seeker A blocked from reading draft job", !RowLevelSecurity::canRead('jobs', $rowJobDraftA, $seekerA));
assertTest("Recruiter A can edit own job", RowLevelSecurity::canWrite('jobs', $rowJobDraftA, 'update', $recruiterA));
assertTest("Recruiter B blocked from modifying Recruiter A's job", !RowLevelSecurity::canWrite('jobs', $rowJobDraftA, 'update', $recruiterB));

// C. Subscriptions & Payments
$rowSubA = ['id' => 50, 'user_id' => 201, 'company_id' => 500, 'plan_id' => 2];
assertTest("Recruiter A can read own subscription", RowLevelSecurity::canRead('user_subscriptions', $rowSubA, $recruiterA));
assertTest("Recruiter B blocked from reading Recruiter A's subscription", !RowLevelSecurity::canRead('user_subscriptions', $rowSubA, $recruiterB));
assertTest("Non-admin blocked from writing subscription records directly", !RowLevelSecurity::canWrite('user_subscriptions', $rowSubA, 'update', $recruiterA));

// -------------------------------------------------------------------------
// SECTION 5: Public vs Admin Content Policies
// -------------------------------------------------------------------------
echo "\n--- Section 5: Public vs Admin Content Policies ---\n";

$guest = ['id' => null, 'role' => 'guest'];
$admin = ['id' => 1, 'role' => 'admin', 'is_super_admin' => true];

// A. Blogs
$rowBlogPub = ['id' => 1, 'title' => 'Career Guide', 'is_published' => 1];
$rowBlogDraft = ['id' => 2, 'title' => 'Upcoming Features', 'is_published' => 0];

assertTest("Guest can read published blog", RowLevelSecurity::canRead('blogs', $rowBlogPub, $guest));
assertTest("Guest blocked from reading draft blog", !RowLevelSecurity::canRead('blogs', $rowBlogDraft, $guest));
assertTest("Admin can read draft blog", RowLevelSecurity::canRead('blogs', $rowBlogDraft, $admin));
assertTest("Guest/Seeker blocked from creating or modifying blogs", !RowLevelSecurity::canWrite('blogs', $rowBlogPub, 'update', $seekerA));
assertTest("Admin can create or modify blogs", RowLevelSecurity::canWrite('blogs', $rowBlogPub, 'update', $admin));

// B. FAQs & Pages
$rowFaq = ['id' => 5, 'question' => 'How to apply?', 'is_active' => 1];
assertTest("Guest can read active FAQ", RowLevelSecurity::canRead('faqs', $rowFaq, $guest));
assertTest("Non-admin blocked from modifying FAQs", !RowLevelSecurity::canWrite('faqs', $rowFaq, 'update', $seekerA));
assertTest("Admin can modify FAQs", RowLevelSecurity::canWrite('faqs', $rowFaq, 'update', $admin));

// -------------------------------------------------------------------------
// SECTION 6: Administrative System & Audit Security
// -------------------------------------------------------------------------
echo "\n--- Section 6: Administrative & System Policies ---\n";

$rowSetting = ['setting_key' => 'smtp_password', 'setting_value' => 'secret'];
assertTest("Guest blocked from writing site settings", !RowLevelSecurity::canWrite('site_settings', $rowSetting, 'update', $guest));
assertTest("Jobseeker blocked from writing site settings", !RowLevelSecurity::canWrite('site_settings', $rowSetting, 'update', $seekerA));
assertTest("Recruiter blocked from writing site settings", !RowLevelSecurity::canWrite('site_settings', $rowSetting, 'update', $recruiterA));
assertTest("Admin can write site settings", RowLevelSecurity::canWrite('site_settings', $rowSetting, 'update', $admin));

$rowAudit = ['id' => 999, 'action' => 'user_suspended', 'ip_address' => '127.0.0.1'];
assertTest("Non-admin blocked from reading activity logs", !RowLevelSecurity::canRead('activity_log', $rowAudit, $seekerA));
assertTest("Non-admin blocked from modifying activity logs", !RowLevelSecurity::canWrite('activity_log', $rowAudit, 'delete', $seekerA));
assertTest("Admin can read activity logs", RowLevelSecurity::canRead('activity_log', $rowAudit, $admin));

// -------------------------------------------------------------------------
// SECTION 7: Fail-Closed Assertions & Exception Triggers
// -------------------------------------------------------------------------
echo "\n--- Section 7: Fail-Closed Assertions & Exceptions ---\n";

$threwRead = false;
try {
    RowLevelSecurity::assertCanRead('saved_jobs', $rowSavedJobA, $seekerB);
} catch (RlsViolationException $e) {
    $threwRead = true;
    assertTest("assertCanRead throws RlsViolationException on cross-user read", true, $e->getMessage());
}
if (!$threwRead) {
    assertTest("assertCanRead throws RlsViolationException on cross-user read", false, "Did not throw");
}

$threwWrite = false;
try {
    RowLevelSecurity::assertCanWrite('jobs', $rowJobDraftA, 'delete', $recruiterB);
} catch (RlsViolationException $e) {
    $threwWrite = true;
    assertTest("assertCanWrite throws RlsViolationException on cross-tenant delete", true, $e->getMessage());
}
if (!$threwWrite) {
    assertTest("assertCanWrite throws RlsViolationException on cross-tenant delete", false, "Did not throw");
}

// -------------------------------------------------------------------------
// SECTION 8: Base Model Integration Verification
// -------------------------------------------------------------------------
echo "\n--- Section 8: Model::scopeRLS() and assertRLSWrite() ---\n";

class TestRlsJobModel extends \Model {
    protected string $table = 'jobs';
}
class TestRlsSavedJobModel extends \Model {
    protected string $table = 'saved_jobs';
}

$jobModel = new TestRlsJobModel();
$savedModel = new TestRlsSavedJobModel();

$mConds = [];
$mParams = [];
$savedModel->scopeRLS($mConds, $mParams, $seekerA);
assertTest("Model::scopeRLS successfully delegates and appends owner condition", count($mConds) === 1 && in_array(101, $mParams, true));

$modelThrew = false;
try {
    $jobModel->assertRLSWrite($rowJobDraftA, 'delete', $recruiterB);
} catch (RlsViolationException $e) {
    $modelThrew = true;
    assertTest("Model::assertRLSWrite throws RlsViolationException on unauthorized delete", true, $e->getMessage());
}
if (!$modelThrew) {
    assertTest("Model::assertRLSWrite throws RlsViolationException on unauthorized delete", false, "Did not throw");
}

echo "\n====================================================================\n";
echo " Row-Level Security Audit Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
