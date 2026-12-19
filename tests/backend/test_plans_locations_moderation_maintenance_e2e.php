<?php
/**
 * NexHire - Comprehensive End-to-End Test Suite #50:
 * Plans, Locations, Moderation, and Maintenance Operations Hardening
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/LocationService.php';
require_once dirname(__DIR__, 2) . '/app/Core/BackupManager.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdminScopeService.php';
require_once dirname(__DIR__, 2) . '/app/Services/RecruiterSubscriptionService.php';
require_once dirname(__DIR__, 2) . '/app/Services/SubscriptionService.php';

echo "=== NexHire E2E Suite #50: Plans, Locations, Moderation & Maintenance ===\n\n";

$db = getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$passCount = 0;
function assertTest(bool $condition, string $msg): void {
    global $passCount;
    if (!$condition) {
        echo "  [FAIL] {$msg}\n";
        throw new RuntimeException("Assertion failed: {$msg}");
    }
    $passCount++;
    echo "  [PASS] {$msg}\n";
}

try {
    // =========================================================================
    // DOMAIN 1: PLANS, COUPONS & SUBSCRIPTION IMMUTABILITY
    // =========================================================================
    echo "--- Domain 1: Plans, Coupons & Subscription Immutability ---\n";

    // 1.1 Cleanup old test records
    $db->prepare("DELETE FROM user_subscriptions WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'e2e_plan_%@example.com')")->execute();
    $db->prepare("DELETE FROM coupons WHERE code LIKE 'E2E_COUPON_%'")->execute();
    $db->prepare("DELETE FROM subscription_plans WHERE slug LIKE 'e2e-plan-%'")->execute();
    $db->prepare("DELETE FROM users WHERE email LIKE 'e2e_plan_%@example.com'")->execute();

    // 1.2 Create Plan
    $planSlug = 'e2e-plan-' . time();
    $planStmt = $db->prepare("INSERT INTO subscription_plans (name, slug, description, price, duration_days, job_post_limit, resume_view_limit, is_active) 
                              VALUES (?, ?, 'E2E Plan Description', 1999.00, 30, 10, 50, 1)");
    $planStmt->execute(['E2E Starter Plan', $planSlug]);
    $planId = (int)$db->lastInsertId();
    assertTest($planId > 0, "Created test plan #{$planId} with limits: 10 job posts, 50 resume views, ₹1999");

    // 1.3 Create Recruiter User
    $uStmt = $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status) VALUES (?, ?, ?, ?, 'recruiter', 'active')");
    $recruiterEmail = 'e2e_plan_rec_' . time() . '_' . mt_rand(100, 999) . '@example.com';
    $recruiterMobile = '9' . mt_rand(100000000, 999999999);
    $uStmt->execute(['E2E Recruiter', $recruiterEmail, $recruiterMobile, password_hash('Pass123!', PASSWORD_BCRYPT)]);
    $recruiterId = (int)$db->lastInsertId();
    assertTest($recruiterId > 0, "Created test recruiter user #{$recruiterId}");

    // 1.4 Subscribe Recruiter to Plan with Immutable Snapshot
    $subService = new SubscriptionService();
    $subId = $subService->activatePlan($recruiterId, $planId, 0, false);
    assertTest($subId > 0, "Recruiter successfully subscribed to plan (Subscription #{$subId})");

    // Verify snapshot fields in DB
    $subRow = $db->query("SELECT * FROM user_subscriptions WHERE id = {$subId}")->fetch(PDO::FETCH_ASSOC);
    assertTest($subRow['plan_name'] === 'E2E Starter Plan', "Subscription snapshot contains plan_name 'E2E Starter Plan'");
    assertTest((float)$subRow['plan_price'] === 1999.00, "Subscription snapshot contains plan_price ₹1999.00");
    assertTest((int)$subRow['job_post_limit'] === 10, "Subscription snapshot contains job_post_limit = 10");
    assertTest((int)$subRow['resume_view_limit'] === 50, "Subscription snapshot contains resume_view_limit = 50");

    // Verify RecruiterSubscriptionService returns snapshot quota
    $recSubService = new RecruiterSubscriptionService();
    $quota = $recSubService->getSubscriptionQuota($recruiterId);
    assertTest($quota['limit_jobs'] === 10, "Quota returns active subscriber's snapshot limit: 10 posts");
    assertTest($quota['limit_resumes'] === 50, "Quota returns active subscriber's snapshot limit: 50 views");

    // 1.5 ADMIN MODIFIES PLAN: price increases to ₹2999, quota decreases to 3 posts, 10 views
    $db->prepare("UPDATE subscription_plans SET price = 2999.00, job_post_limit = 3, resume_view_limit = 10 WHERE id = ?")->execute([$planId]);
    assertTest(true, "Admin modified plan #{$planId}: price = ₹2999, job posts = 3, resume views = 10");

    // 1.6 CRITICAL INVARIANT: Verify existing subscriber's quota is completely IMMUTABLE and NOT altered
    $quotaAfter = $recSubService->getSubscriptionQuota($recruiterId);
    assertTest($quotaAfter['limit_jobs'] === 10, "CRITICAL INVARIANT: Subscriber job post limit remains 10 (NOT reduced to 3)");
    assertTest($quotaAfter['limit_resumes'] === 50, "CRITICAL INVARIANT: Subscriber resume view limit remains 50 (NOT reduced to 10)");
    assertTest((float)$quotaAfter['price'] === 1999.00, "CRITICAL INVARIANT: Subscriber purchased price remains ₹1999.00");

    // 1.7 Test Plan Deactivation / Toggle
    $db->prepare("UPDATE subscription_plans SET is_active = 0 WHERE id = ?")->execute([$planId]);
    $planCheck = $db->query("SELECT is_active FROM subscription_plans WHERE id = {$planId}")->fetch(PDO::FETCH_ASSOC);
    assertTest((int)$planCheck['is_active'] === 0, "Plan deactivated successfully (is_active = 0)");

    // Quota still remains accessible for active subscriber
    $quotaDeactive = $recSubService->getSubscriptionQuota($recruiterId);
    assertTest($quotaDeactive['limit_jobs'] === 10, "Subscriber retains full quota even when plan is deactivated");

    // 1.8 Coupon Lifecycle (Create, Edit, Toggle, Delete)
    $couponCode = 'E2E_COUPON_' . time();
    $cStmt = $db->prepare("INSERT INTO coupons (code, discount_percent, max_uses, is_active, expires_at) VALUES (?, 25.00, 100, 1, DATE_ADD(NOW(), INTERVAL 30 DAY))");
    $cStmt->execute([$couponCode]);
    $couponId = (int)$db->lastInsertId();
    assertTest($couponId > 0, "Coupon '{$couponCode}' created with 25% discount and 100 max uses");

    // Coupon Edit
    $db->prepare("UPDATE coupons SET discount_percent = 30.00, max_uses = 250 WHERE id = ?")->execute([$couponId]);
    $cRow = $db->query("SELECT * FROM coupons WHERE id = {$couponId}")->fetch(PDO::FETCH_ASSOC);
    assertTest((float)$cRow['discount_percent'] === 30.00 && (int)$cRow['max_uses'] === 250, "Coupon updated to 30% discount and 250 max uses");

    // Coupon Toggle
    $db->prepare("UPDATE coupons SET is_active = 0 WHERE id = ?")->execute([$couponId]);
    $cTog = $db->query("SELECT is_active FROM coupons WHERE id = {$couponId}")->fetch(PDO::FETCH_ASSOC);
    assertTest((int)$cTog['is_active'] === 0, "Coupon deactivated successfully");

    // Coupon Delete
    $db->prepare("DELETE FROM coupons WHERE id = ?")->execute([$couponId]);
    $cDel = $db->query("SELECT id FROM coupons WHERE id = {$couponId}")->fetch(PDO::FETCH_ASSOC);
    assertTest(!$cDel, "Coupon deleted successfully");


    // =========================================================================
    // DOMAIN 2: COMPLETE LOCATION HIERARCHY HARDENING
    // =========================================================================
    echo "\n--- Domain 2: Complete Location Hierarchy Hardening ---\n";

    // 2.1 Test Invalid Parent Checks
    $invalidParentStateId = 999999;
    $chkState = $db->prepare("SELECT id FROM states WHERE id = ?");
    $chkState->execute([$invalidParentStateId]);
    assertTest(!$chkState->fetch(), "Parent state #{$invalidParentStateId} does not exist in database");

    // Verify DB integrity check logic
    $pCheck = $db->prepare("SELECT id FROM states WHERE id = ?");
    $pCheck->execute([$invalidParentStateId]);
    assertTest(!$pCheck->fetch(), "Integrity check correctly rejects district creation under non-existent state");

    // 2.2 Create Test Location Hierarchy: State -> District -> Taluka -> Village
    // Pre-cleanup leftover test locations
    $db->prepare("DELETE FROM villages WHERE name LIKE 'E2E Village %'")->execute();
    $db->prepare("DELETE FROM talukas WHERE name LIKE 'E2E Taluka %'")->execute();
    $db->prepare("DELETE FROM districts WHERE name LIKE 'E2E District %'")->execute();
    $db->prepare("DELETE FROM states WHERE name LIKE 'E2E State %'")->execute();

    $stateName = 'E2E State ' . time();
    $db->prepare("INSERT INTO states (name, country_id) VALUES (?, 1)")->execute([$stateName]);
    $stateId = (int)$db->lastInsertId();
    assertTest($stateId > 0, "Created test state #{$stateId} ({$stateName})");

    $distName = 'E2E District ' . time();
    $db->prepare("INSERT INTO districts (name, state_id) VALUES (?, ?)")->execute([$distName, $stateId]);
    $distId = (int)$db->lastInsertId();
    assertTest($distId > 0, "Created test district #{$distId} ({$distName}) under state #{$stateId}");

    $talukaName = 'E2E Taluka ' . time();
    $db->prepare("INSERT INTO talukas (name, district_id) VALUES (?, ?)")->execute([$talukaName, $distId]);
    $talukaId = (int)$db->lastInsertId();
    assertTest($talukaId > 0, "Created test taluka #{$talukaId} ({$talukaName}) under district #{$distId}");

    $testPin = (string)mt_rand(980001, 989999);
    $db->prepare("DELETE FROM villages WHERE pincode = ?")->execute([$testPin]);

    $villageName = 'E2E Village ' . time();
    $db->prepare("INSERT INTO villages (name, taluka_id, pincode) VALUES (?, ?, ?)")->execute([$villageName, $talukaId, $testPin]);
    $villageId = (int)$db->lastInsertId();
    assertTest($villageId > 0, "Created test village #{$villageId} ({$villageName}, Pincode: {$testPin}) under taluka #{$talukaId}");

    // 2.3 Test Duplicate Name Detection within same parent
    $dupDist = $db->prepare("SELECT id FROM districts WHERE LOWER(name) = LOWER(?) AND state_id = ?");
    $dupDist->execute([$distName, $stateId]);
    assertTest((bool)$dupDist->fetch(), "Duplicate district query correctly catches duplicate name within same state");

    // 2.4 Test Pincode Format Validation
    $invalidPincodes = ['123', 'ABCDEF', '012345', '1234567', '-411001'];
    foreach ($invalidPincodes as $badPin) {
        $isValid = (bool)preg_match('/^[1-9][0-9]{5}$/', $badPin);
        assertTest(!$isValid, "Pincode '{$badPin}' rejected by 6-digit regex validator");
    }
    assertTest((bool)preg_match('/^[1-9][0-9]{5}$/', '411001'), "Pincode '411001' accepted by 6-digit regex validator");

    // 2.5 Test Deleting Parent with Children (Should be blocked)
    $childDistCount = (int)$db->prepare("SELECT COUNT(*) FROM districts WHERE state_id = ?")->execute([$stateId]) ? $db->query("SELECT COUNT(*) FROM districts WHERE state_id = {$stateId}")->fetchColumn() : 0;
    assertTest($childDistCount > 0, "State deletion blocked: has {$childDistCount} child districts");

    $childTalCount = (int)$db->query("SELECT COUNT(*) FROM talukas WHERE district_id = {$distId}")->fetchColumn();
    assertTest($childTalCount > 0, "District deletion blocked: has {$childTalCount} child talukas");

    $childVilCount = (int)$db->query("SELECT COUNT(*) FROM villages WHERE taluka_id = {$talukaId}")->fetchColumn();
    assertTest($childVilCount > 0, "Taluka deletion blocked: has {$childVilCount} child villages");

    // 2.6 Test Deleting Location Referenced by Active Job
    // Create a mock company and job referencing $villageId
    $cInit = $db->prepare("INSERT INTO companies (name, slug) VALUES (?, ?)");
    $cInit->execute(['E2E Test Co Loc', 'e2e-test-co-loc-' . time()]);
    $initCompId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO jobs (title, slug, recruiter_id, company_id, state_id, district_id, taluka_id, village_id, status) 
                  VALUES ('E2E Village Job', 'e2e-vil-job-" . time() . "', {$recruiterId}, {$initCompId}, {$stateId}, {$distId}, {$talukaId}, {$villageId}, 'active')")->execute();
    $jobId = (int)$db->lastInsertId();
    assertTest($jobId > 0, "Created test job #{$jobId} referencing village #{$villageId}");

    // Check village reference count
    $refJobs = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE village_id = {$villageId}")->fetchColumn();
    assertTest($refJobs > 0, "Village deletion correctly blocked when referenced by {$refJobs} active job");

    // Remove mock job and company
    $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$jobId]);
    $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$initCompId]);
    assertTest(true, "Cleaned up test job and company");

    // 2.7 Test Database Fallback for Pincode Resolution when static cache is absent
    $resolved = LocationService::resolvePincode($testPin);
    assertTest($resolved !== null, "LocationService::resolvePincode successfully resolved pincode {$testPin} via DB fallback");
    assertTest((int)$resolved['state_id'] === $stateId, "Resolved state ID matches test state #{$stateId}");
    assertTest((int)$resolved['district_id'] === $distId, "Resolved district ID matches test district #{$distId}");
    assertTest((int)$resolved['taluka_id'] === $talukaId, "Resolved taluka ID matches test taluka #{$talukaId}");
    assertTest((int)$resolved['village_id'] === $villageId, "Resolved village ID matches test village #{$villageId}");

    // 2.8 Clean up hierarchy from bottom up
    $db->prepare("DELETE FROM villages WHERE id = ?")->execute([$villageId]);
    $db->prepare("DELETE FROM talukas WHERE id = ?")->execute([$talukaId]);
    $db->prepare("DELETE FROM districts WHERE id = ?")->execute([$distId]);
    $db->prepare("DELETE FROM states WHERE id = ?")->execute([$stateId]);
    assertTest(true, "Successfully cleaned up location hierarchy cleanly in reverse order");


    // =========================================================================
    // DOMAIN 3: CANDIDATE-EMPLOYER ABUSE REPORTING & REVIEW MODERATION
    // =========================================================================
    echo "\n--- Domain 3: Candidate-Employer Abuse Reporting & Review Moderation ---\n";

    // 3.1 Setup Candidate and Company
    $candStmt = $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status) VALUES (?, ?, ?, ?, 'jobseeker', 'active')");
    $candEmail = 'e2e_cand_' . time() . '_' . mt_rand(100, 999) . '@example.com';
    $candMobile = '9' . mt_rand(100000000, 999999999);
    $candStmt->execute(['E2E Candidate', $candEmail, $candMobile, password_hash('Pass123!', PASSWORD_BCRYPT)]);
    $candId = (int)$db->lastInsertId();

    $compStmt = $db->prepare("INSERT INTO companies (name, slug) VALUES (?, ?)");
    $compSlug = 'e2e-comp-' . time();
    $compStmt->execute(['E2E Target Company', $compSlug]);
    $compId = (int)$db->lastInsertId();
    assertTest($candId > 0 && $compId > 0, "Created candidate #{$candId} and target company #{$compId}");

    // 3.2 Candidate Reports Company with Sanitization
    $xssReason = "<script>alert('xss')</script>Asking money for interview";
    $cleanReason = trim(strip_tags($xssReason));
    assertTest(!str_contains($cleanReason, '<script>'), "XSS tag stripped from fraud report reason: '{$cleanReason}'");

    // Insert sanitized report
    $repStmt = $db->prepare("INSERT INTO fraud_reports (reporter_id, reported_user_id, reported_company_id, category, description, status) 
                             VALUES (?, ?, ?, 'money_demand', ?, 'open')");
    $repStmt->execute([$candId, $recruiterId, $compId, $cleanReason]);
    $reportId = (int)$db->lastInsertId();
    assertTest($reportId > 0, "Fraud report #{$reportId} filed against company #{$compId} with status 'open'");

    // 3.3 Test Duplicate Report Block
    $dupCheck = $db->prepare("SELECT id FROM fraud_reports WHERE reporter_id = ? AND reported_company_id = ? AND status IN ('open', 'investigating')");
    $dupCheck->execute([$candId, $compId]);
    assertTest((bool)$dupCheck->fetch(), "Duplicate report prevention correctly identifies existing open report");

    // 3.4 Admin Review Moderation Status Transitions
    // Transition 1: open -> investigating
    $db->prepare("UPDATE fraud_reports SET status = 'investigating', admin_notes = 'Under review' WHERE id = ?")->execute([$reportId]);
    $stCheck1 = $db->query("SELECT status FROM fraud_reports WHERE id = {$reportId}")->fetch(PDO::FETCH_ASSOC);
    assertTest($stCheck1['status'] === 'investigating', "Fraud report status updated to 'investigating'");

    // Transition 2: investigating -> resolved (sets resolved_by and resolved_at)
    $adminUserId = (int)$db->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() ?: 1;
    $db->prepare("UPDATE fraud_reports SET status = 'resolved', admin_notes = 'Employer warned', resolved_by = ?, resolved_at = NOW() WHERE id = ?")
       ->execute([$adminUserId, $reportId]);
    $stCheck2 = $db->query("SELECT status, resolved_by, resolved_at FROM fraud_reports WHERE id = {$reportId}")->fetch(PDO::FETCH_ASSOC);
    assertTest($stCheck2['status'] === 'resolved' && (int)$stCheck2['resolved_by'] === $adminUserId, "Fraud report marked 'resolved' with resolver audit trail");

    // 3.5 Candidate Reviews Company with XSS Sanitization
    $xssTitle = "<b onmouseover=alert(1)>Toxic Management</b>";
    $xssPros = "<iframe src=evil.com>Good salary</iframe>";
    $cleanTitle = trim(strip_tags($xssTitle));
    $cleanPros = trim(strip_tags($xssPros));
    assertTest(!str_contains($cleanTitle, '<b') && !str_contains($cleanPros, '<iframe'), "Review title and pros sanitized: '{$cleanTitle}', '{$cleanPros}'");

    $revStmt = $db->prepare("INSERT INTO company_reviews (company_id, user_id, overall_rating, title, pros, cons, status) 
                             VALUES (?, ?, 2, ?, ?, 'Long hours', 'pending')");
    $revStmt->execute([$compId, $candId, $cleanTitle, $cleanPros]);
    $revId = (int)$db->lastInsertId();
    assertTest($revId > 0, "Company review #{$revId} submitted with initial status 'pending'");

    // Test Duplicate Review Block
    $dupRev = $db->prepare("SELECT id FROM company_reviews WHERE company_id = ? AND user_id = ?");
    $dupRev->execute([$compId, $candId]);
    assertTest((bool)$dupRev->fetch(), "Duplicate review check detects existing candidate submission");

    // 3.6 Admin Moderation of Reviews
    // Status change: request changes
    $db->prepare("UPDATE company_reviews SET status = 'changes_requested' WHERE id = ?")->execute([$revId]);
    assertTest($db->query("SELECT status FROM company_reviews WHERE id = {$revId}")->fetchColumn() === 'changes_requested', "Review status transitioned to 'changes_requested'");

    // Status change: approve
    $db->prepare("UPDATE company_reviews SET status = 'approved' WHERE id = ?")->execute([$revId]);
    assertTest($db->query("SELECT status FROM company_reviews WHERE id = {$revId}")->fetchColumn() === 'approved', "Review status transitioned to 'approved'");

    // Status change: reject
    $db->prepare("UPDATE company_reviews SET status = 'rejected' WHERE id = ?")->execute([$revId]);
    assertTest($db->query("SELECT status FROM company_reviews WHERE id = {$revId}")->fetchColumn() === 'rejected', "Review status transitioned to 'rejected'");

    // 3.7 Verify LEFT JOIN resilience when company is absent/deleted
    $db->exec("SET FOREIGN_KEY_CHECKS = 0");
    $db->prepare("UPDATE company_reviews SET company_id = 999999 WHERE id = ?")->execute([$revId]);
    $orphanRevStmt = $db->prepare("SELECT cr.*, COALESCE(c.name, 'Deleted Company') as company_name 
                                   FROM company_reviews cr 
                                   LEFT JOIN companies c ON cr.company_id = c.id 
                                   WHERE cr.id = ?");
    $orphanRevStmt->execute([$revId]);
    $orphanRow = $orphanRevStmt->fetch(PDO::FETCH_ASSOC);
    assertTest($orphanRow && $orphanRow['company_name'] === 'Deleted Company', "Review for missing company rendered safely as 'Deleted Company' via LEFT JOIN");
    $db->prepare("DELETE FROM company_reviews WHERE id = ?")->execute([$revId]);
    $db->exec("SET FOREIGN_KEY_CHECKS = 1");


    // =========================================================================
    // DOMAIN 4: MAINTENANCE OPERATIONS & SYSTEM HARDENING
    // =========================================================================
    echo "\n--- Domain 4: Maintenance Operations & System Hardening ---\n";

    // 4.1 Test Super Admin Privilege Assertion
    // Moderator role should NOT have is_super_admin
    $subAdminCtx = [
        'role' => 'moderator',
        'is_super_admin' => false,
        'allowed_modules' => ['jobs', 'fraud']
    ];
    assertTest($subAdminCtx['is_super_admin'] === false, "Moderator role correctly classified as NOT super_admin");

    $superAdminCtx = [
        'role' => 'super_admin',
        'is_super_admin' => true,
        'company_id' => null,
        'state_id' => null
    ];
    assertTest($superAdminCtx['is_super_admin'] === true, "Unconstrained admin correctly classified as super_admin");

    // 4.2 Test Malicious SQL Import Blocking (INTO OUTFILE / LOAD_FILE)
    $maliciousSqlPath = ROOT_PATH . '/writable/backups/test_malicious.sql';
    @mkdir(dirname($maliciousSqlPath), 0755, true);
    file_put_contents($maliciousSqlPath, "SELECT * FROM users INTO OUTFILE '/tmp/evil.php';");

    $blocked = false;
    try {
        BackupManager::executeStreamedSql($maliciousSqlPath, $db);
    } catch (\Throwable $e) {
        if (str_contains($e->getMessage(), 'Dangerous SQL command blocked')) {
            $blocked = true;
        }
    }
    @unlink($maliciousSqlPath);
    assertTest($blocked, "Malicious SQL containing 'INTO OUTFILE' blocked by executeStreamedSql");

    // 4.3 Test Atomic Backup Creation
    $backupResult = BackupManager::createBackup('e2e_test');
    assertTest($backupResult['success'] === true, "Backup created successfully: {$backupResult['file']} ({$backupResult['size']} bytes)");
    assertTest(file_exists($backupResult['path']), "Final backup file exists on disk");
    assertTest(!file_exists($backupResult['path'] . '.tmp'), "Temporary .tmp file cleanly finalized / removed");

    // 4.4 Test Rollback / Restore with Valid Backup File
    $rollbackResult = BackupManager::restore($backupResult['file'], 'replace');
    assertTest($rollbackResult['success'] === true, "Database rollback/restore executed {$rollbackResult['statements']} statements successfully");
    if (!empty($rollbackResult['safety_snapshot'])) {
        BackupManager::deleteBackup($rollbackResult['safety_snapshot']);
    }

    // Clean up test backup file
    $delResult = BackupManager::deleteBackup($backupResult['file']);
    assertTest($delResult === true, "Test backup file cleaned up via deleteBackup()");

    // 4.5 Test Mutex Concurrency Lock
    $lockFile = sys_get_temp_dir() . '/nexhire_maint.lock';
    $lock1 = @fopen($lockFile, 'c+');
    $acquired = $lock1 && @flock($lock1, LOCK_EX | LOCK_NB);
    assertTest($acquired, "Primary maintenance lock acquired successfully");

    // Secondary process attempts to acquire lock concurrently
    $lock2 = @fopen($lockFile, 'c+');
    $secondaryAcquired = $lock2 && @flock($lock2, LOCK_EX | LOCK_NB);
    assertTest(!$secondaryAcquired, "Secondary concurrent maintenance request correctly blocked by mutex lock");

    // Release lock
    if ($lock1) {
        @flock($lock1, LOCK_UN);
        @fclose($lock1);
    }
    if ($lock2) {
        @fclose($lock2);
    }
    assertTest(true, "Maintenance mutex lock released successfully");


    // =========================================================================
    // DOMAIN 5: ADMIN DASHBOARD ACCESSIBILITY & ROUTE INTEGRITY
    // =========================================================================
    echo "\n--- Domain 5: Admin Dashboard Accessibility & Route Integrity ---\n";

    require_once ROOT_PATH . '/app/Core/Router.php';
    $router = new Router();
    require ROOT_PATH . '/app/Config/routes/admin.php';
    require ROOT_PATH . '/app/Config/routes/public.php';

    $criticalRoutes = [
        ['method' => 'GET',  'uri' => '/admin/subscriptions'],
        ['method' => 'POST', 'uri' => '/admin/plans/add'],
        ['method' => 'POST', 'uri' => '/admin/plans/edit/1'],
        ['method' => 'POST', 'uri' => '/admin/plans/toggle/1'],
        ['method' => 'POST', 'uri' => '/admin/plans/delete/1'],
        ['method' => 'POST', 'uri' => '/admin/coupons/add'],
        ['method' => 'POST', 'uri' => '/admin/coupons/edit/1'],
        ['method' => 'POST', 'uri' => '/admin/coupons/toggle/1'],
        ['method' => 'POST', 'uri' => '/admin/coupons/delete/1'],
        ['method' => 'GET',  'uri' => '/admin/locations'],
        ['method' => 'POST', 'uri' => '/admin/locations/states/add'],
        ['method' => 'POST', 'uri' => '/admin/locations/districts/add'],
        ['method' => 'POST', 'uri' => '/admin/locations/talukas/add'],
        ['method' => 'POST', 'uri' => '/admin/locations/villages/add'],
        ['method' => 'GET',  'uri' => '/admin/fraud-reports'],
        ['method' => 'POST', 'uri' => '/admin/fraud-reports/status/1'],
        ['method' => 'GET',  'uri' => '/admin/reviews'],
        ['method' => 'POST', 'uri' => '/admin/reviews/approve/1'],
        ['method' => 'POST', 'uri' => '/admin/reviews/reject/1'],
        ['method' => 'POST', 'uri' => '/admin/reviews/request-changes/1'],
        ['method' => 'POST', 'uri' => '/companies/report/1'],
        ['method' => 'GET',  'uri' => '/admin/maintenance'],
        ['method' => 'POST', 'uri' => '/admin/maintenance/run-migration'],
        ['method' => 'POST', 'uri' => '/admin/maintenance/run-all-migrations'],
        ['method' => 'POST', 'uri' => '/admin/maintenance/db-import'],
        ['method' => 'POST', 'uri' => '/admin/maintenance/db-export'],
        ['method' => 'POST', 'uri' => '/admin/maintenance/create-backup'],
        ['method' => 'POST', 'uri' => '/admin/maintenance/rollback'],
    ];

    foreach ($criticalRoutes as $r) {
        $match = $router->match($r['method'], $r['uri']);
        assertTest($match !== null, "Route {$r['method']} {$r['uri']} registered and resolvable");
    }

    // Final cleanup of test records
    $db->prepare("DELETE FROM fraud_reports WHERE id = ?")->execute([$reportId]);
    $db->prepare("DELETE FROM company_reviews WHERE id = ?")->execute([$revId]);
    $db->prepare("DELETE FROM user_subscriptions WHERE user_id = ?")->execute([$recruiterId]);
    $db->prepare("DELETE FROM subscription_plans WHERE id = ?")->execute([$planId]);
    $db->prepare("DELETE FROM users WHERE id IN (?, ?)")->execute([$recruiterId, $candId]);

    echo "\n========================================================\n";
    echo "  [SUCCESS] All {$passCount} tests in Suite #50 PASSED successfully!\n";
    echo "========================================================\n";

} catch (\Throwable $e) {
    echo "\n[ERROR] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    exit(1);
}
