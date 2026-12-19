<?php
/**
 * Test Suite: Database Row-Level Security (RLS) & Multi-Tenant Data Isolation Audit
 * 
 * Verifies that:
 * 1. 100% of database schema tables are governed by explicit RLS policies.
 * 2. Public tables strictly enforce status/active filters to guest and authenticated actors.
 * 3. Owner-scoped tables strictly deny cross-user access (IDOR prevention for jobseekers).
 * 4. Tenant-scoped tables prevent cross-company access (multi-tenant boundary enforcement).
 * 5. Administrative and sensitive security tables deny read/write to non-admin actors.
 * 6. Migration scripts (MySQL RLS policy seeds, MySQL Views, Supabase/PostgreSQL RLS) exist and are valid.
 */

require_once __DIR__ . '/../../app/Core/RowLevelSecurity.php';

use App\Core\RowLevelSecurity;

echo "========================================================\n";
echo "   Running Database RLS & Row Isolation Security Tests  \n";
echo "========================================================\n\n";

$testsPassed = 0;
$totalTests = 6;

function runTest($name, callable $fn) {
    global $testsPassed;
    try {
        $fn();
        echo " [PASS] $name\n";
        $testsPassed++;
    } catch (Throwable $e) {
        echo " [FAIL] $name: " . $e->getMessage() . "\n";
    }
}

$root = dirname(__DIR__, 2);

// TEST 1: Schema Table RLS Coverage
runTest("Test 1: 100% of schema tables have explicit RLS policies defined", function() use ($root) {
    $schemaContent = file_get_contents($root . '/database/schema.sql');
    preg_match_all('/CREATE TABLE [`"]?([a-zA-Z0-9_]+)[`"]?\s*\(/', $schemaContent, $matches);
    $schemaTables = array_unique($matches[1]);

    $allPolicies = RowLevelSecurity::getAllPolicies();

    $uncovered = [];
    foreach ($schemaTables as $table) {
        if (!isset($allPolicies[$table])) {
            $uncovered[] = $table;
        }
    }

    if (!empty($uncovered)) {
        throw new Exception("Found " . count($uncovered) . " table(s) without RLS policy: " . implode(', ', $uncovered));
    }
});

// TEST 2: Public Read Table Status Filtering
runTest("Test 2: Public tables enforce active/published status filters for anonymous/normal actors", function() {
    // 1. Jobs table
    $conds = []; $params = [];
    RowLevelSecurity::applyReadScope('jobs', $conds, $params, ['role' => 'guest', 'user_id' => null]);
    $joined = implode(' AND ', $conds);
    if (!str_contains($joined, "`status` = 'active'")) {
        throw new Exception("Jobs public read did not enforce `status` = 'active'");
    }

    // 2. Blogs table
    $conds = []; $params = [];
    RowLevelSecurity::applyReadScope('blogs', $conds, $params, ['role' => 'guest', 'user_id' => null]);
    $joined = implode(' AND ', $conds);
    if (!str_contains($joined, "`is_published` = 1")) {
        throw new Exception("Blogs public read did not enforce `is_published` = 1");
    }

    // 3. CanRead verification
    $activeJob = ['id' => 1, 'status' => 'active'];
    $draftJob = ['id' => 2, 'status' => 'draft', 'recruiter_id' => 999];
    
    if (!RowLevelSecurity::canRead('jobs', $activeJob, ['role' => 'jobseeker', 'user_id' => 10])) {
        throw new Exception("Candidate could not read active job");
    }
    if (RowLevelSecurity::canRead('jobs', $draftJob, ['role' => 'jobseeker', 'user_id' => 10])) {
        throw new Exception("Candidate was improperly allowed to read draft job!");
    }
});

// TEST 3: Owner Row Isolation (Job Seeker IDOR Prevention)
runTest("Test 3: Owner-scoped tables strictly prevent cross-user access (IDOR)", function() {
    $userA = ['user_id' => 101, 'role' => 'jobseeker', 'is_super_admin' => false];
    $userB = ['user_id' => 202, 'role' => 'jobseeker', 'is_super_admin' => false];

    $resumeA = ['id' => 1, 'user_id' => 101, 'resume_name' => 'Resume A'];
    $resumeB = ['id' => 2, 'user_id' => 202, 'resume_name' => 'Resume B'];

    // User A can read own resume
    if (!RowLevelSecurity::canRead('user_resumes', $resumeA, $userA)) {
        throw new Exception("User A was denied access to own resume");
    }

    // User A CANNOT read User B's resume (IDOR)
    if (RowLevelSecurity::canRead('user_resumes', $resumeB, $userA)) {
        throw new Exception("CRITICAL: User A was allowed to read User B's resume!");
    }

    // User A CANNOT update User B's resume
    if (RowLevelSecurity::canWrite('user_resumes', $resumeB, 'update', $userA)) {
        throw new Exception("CRITICAL: User A was allowed to update User B's resume!");
    }

    // Unauthenticated guest reading private saved_jobs gets 1 = 0
    $conds = []; $params = [];
    RowLevelSecurity::applyReadScope('saved_jobs', $conds, $params, ['role' => 'guest', 'user_id' => null]);
    if (!in_array('1 = 0', $conds, true)) {
        throw new Exception("Guest reading saved_jobs did not get 1 = 0 denial condition");
    }
});

// TEST 4: Tenant Row Isolation (Recruiter Multi-Tenant Boundary)
runTest("Test 4: Tenant-scoped tables enforce strict company boundary", function() {
    $recruiterCo1 = ['user_id' => 501, 'role' => 'recruiter', 'company_id' => 10, 'is_super_admin' => false];
    $recruiterCo2Profile = ['id' => 99, 'user_id' => 502, 'company_id' => 20, 'full_name' => 'Competitor Recruiter'];

    // Recruiter from Co 10 CANNOT read Co 20's recruiter profile
    if (RowLevelSecurity::canRead('recruiter_profiles', $recruiterCo2Profile, $recruiterCo1)) {
        throw new Exception("CRITICAL: Recruiter from Company 10 was allowed to read Company 20's recruiter profile!");
    }

    // Recruiter from Co 10 CANNOT update Co 20's recruiter profile
    if (RowLevelSecurity::canWrite('recruiter_profiles', $recruiterCo2Profile, 'update', $recruiterCo1)) {
        throw new Exception("CRITICAL: Recruiter from Company 10 was allowed to mutate Company 20's recruiter profile!");
    }
});

// TEST 5: Administrative & Sensitive Security Tables Isolation
runTest("Test 5: Sensitive administrative tables deny access to non-admin actors", function() {
    $seeker = ['user_id' => 101, 'role' => 'jobseeker', 'is_super_admin' => false];
    $recruiter = ['user_id' => 501, 'role' => 'recruiter', 'is_super_admin' => false];
    $admin = ['user_id' => 1, 'role' => 'admin', 'is_super_admin' => true];

    $logRow = ['id' => 1, 'action' => 'admin_setting_changed'];

    if (RowLevelSecurity::canRead('activity_log', $logRow, $seeker)) {
        throw new Exception("Jobseeker was allowed to read activity_log");
    }
    if (RowLevelSecurity::canRead('activity_log', $logRow, $recruiter)) {
        throw new Exception("Recruiter was allowed to read activity_log");
    }
    if (!RowLevelSecurity::canRead('activity_log', $logRow, $admin)) {
        throw new Exception("Super Admin was denied access to activity_log");
    }
});

// TEST 6: RLS Migration Files Verification
runTest("Test 6: MySQL and Supabase/PostgreSQL RLS migration scripts exist and are populated", function() use ($root) {
    $mysqlPolicyFile = $root . '/database/migrations/2026_11_26_populate_rls_policies.sql';
    $mysqlViewsFile = $root . '/database/migrations/2026_11_26_mysql_rls_views.sql';
    $supabaseFile = $root . '/database/supabase_postgresql_rls_policies.sql';

    if (!file_exists($mysqlPolicyFile) || filesize($mysqlPolicyFile) < 10000) {
        throw new Exception("MySQL RLS policies migration is missing or incomplete");
    }
    if (!file_exists($mysqlViewsFile) || !str_contains(file_get_contents($mysqlViewsFile), 'v_my_applications')) {
        throw new Exception("MySQL RLS secure views file is missing or invalid");
    }
    if (!file_exists($supabaseFile) || !str_contains(file_get_contents($supabaseFile), 'ENABLE ROW LEVEL SECURITY')) {
        throw new Exception("Supabase PostgreSQL RLS policies script is missing or invalid");
    }
});

echo "\n--------------------------------------------------------\n";
echo "Results: $testsPassed / $totalTests tests passed.\n";
echo "========================================================\n";

if ($testsPassed === $totalTests) {
    echo "SUCCESS: All database row-level security checks passed!\n";
    exit(0);
} else {
    echo "FAILURE: Some checks failed.\n";
    exit(1);
}
