<?php
/**
 * NexHire - Admin & Billing Audit Logging Test Suite
 *
 * Verifies:
 * 1. Database schema: activity_log table has actor_email, actor_role, category, old_values, new_values, etc.
 * 2. Actor resolution (Who): Records user_id, actor_email, actor_role, IP address, user-agent.
 * 3. Action & Category segregation (What): Admin actions categorized as 'admin', Billing actions as 'billing'.
 * 4. Before/after state tracking (What): JSON-encoded diffs for old_values and new_values.
 * 5. Secret redaction: Sensitive keys (password, token, api_key, card, etc.) masked as [REDACTED].
 * 6. Timestamp verification (When): created_at correctly recorded.
 * 7. logActivity() backward & forward compatibility.
 * 8. Billing actions: Plan CRUD & toggle, Coupon CRUD & toggle, Refunds, Subscription cancellations.
 * 9. Admin actions: User status/role changes, Company verification, Job approvals/rejections/status.
 * 10. Audit log viewer filtering by category and search.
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
require_once __DIR__ . '/../../app/Services/AuditService.php';

use App\Services\AuditService;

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

echo "========================================================================\n";
echo "   NexHire Admin & Billing Audit Trail & Change Logging Tests\n";
echo "========================================================================\n\n";

$db = getDB();

// ------------------------------------------------------------------------
// SECTION 1: Database Schema & Column Verification
// ------------------------------------------------------------------------
echo "--- Section 1: Audit Log Schema & Index Integrity ---\n";

$cols = $db->query("SHOW COLUMNS FROM `activity_log`")->fetchAll(PDO::FETCH_COLUMN, 0);

assertTest("activity_log contains 'id' primary key", in_array('id', $cols, true));
assertTest("activity_log contains 'user_id' column", in_array('user_id', $cols, true));
assertTest("activity_log contains 'actor_email' column", in_array('actor_email', $cols, true));
assertTest("activity_log contains 'actor_role' column", in_array('actor_role', $cols, true));
assertTest("activity_log contains 'action' column", in_array('action', $cols, true));
assertTest("activity_log contains 'category' column", in_array('category', $cols, true));
assertTest("activity_log contains 'description' column", in_array('description', $cols, true));
assertTest("activity_log contains 'old_values' column", in_array('old_values', $cols, true));
assertTest("activity_log contains 'new_values' column", in_array('new_values', $cols, true));
assertTest("activity_log contains 'entity_type' column", in_array('entity_type', $cols, true));
assertTest("activity_log contains 'entity_id' column", in_array('entity_id', $cols, true));
assertTest("activity_log contains 'ip_address' column", in_array('ip_address', $cols, true));
assertTest("activity_log contains 'user_agent' column", in_array('user_agent', $cols, true));
assertTest("activity_log contains 'created_at' column", in_array('created_at', $cols, true));

$indexes = array_column($db->query("SHOW INDEX FROM `activity_log`")->fetchAll(), 'Key_name');
assertTest("activity_log has index on 'category'", in_array('idx_act_category', $indexes, true));
assertTest("activity_log has index on 'entity_type'", in_array('idx_act_entity_type', $indexes, true));

// ------------------------------------------------------------------------
// SECTION 2: Category Inference
// ------------------------------------------------------------------------
echo "\n--- Section 2: Automated Category Inference ---\n";

assertTest("Infers 'billing' for plan_created", AuditService::inferCategory('plan_created') === AuditService::CATEGORY_BILLING);
assertTest("Infers 'billing' for coupon_updated", AuditService::inferCategory('coupon_updated') === AuditService::CATEGORY_BILLING);
assertTest("Infers 'billing' for payment_refunded", AuditService::inferCategory('payment_refunded') === AuditService::CATEGORY_BILLING);
assertTest("Infers 'billing' for admin_subscription_cancelled", AuditService::inferCategory('admin_subscription_cancelled') === AuditService::CATEGORY_BILLING);
assertTest("Infers 'billing' for entity_type 'subscription_plans'", AuditService::inferCategory('custom_action', 'subscription_plans') === AuditService::CATEGORY_BILLING);

assertTest("Infers 'admin' for user_status_changed", AuditService::inferCategory('user_status_changed') === AuditService::CATEGORY_ADMIN);
assertTest("Infers 'admin' for company_verified", AuditService::inferCategory('company_verified') === AuditService::CATEGORY_ADMIN);
assertTest("Infers 'admin' for job_approved", AuditService::inferCategory('job_approved') === AuditService::CATEGORY_ADMIN);
assertTest("Infers 'admin' for settings_updated", AuditService::inferCategory('settings_updated') === AuditService::CATEGORY_ADMIN);
assertTest("Infers 'admin' for security_admin_promoted", AuditService::inferCategory('security_admin_promoted') === AuditService::CATEGORY_ADMIN);

assertTest("Infers 'security' for access_denied", AuditService::inferCategory('access_denied_403') === AuditService::CATEGORY_SECURITY);
assertTest("Infers 'security' for ip_blocked", AuditService::inferCategory('ip_blocked') === AuditService::CATEGORY_SECURITY);
assertTest("Infers 'auth' for login", AuditService::inferCategory('login') === AuditService::CATEGORY_AUTH);
assertTest("Infers 'auth' for logout", AuditService::inferCategory('logout') === AuditService::CATEGORY_AUTH);

// ------------------------------------------------------------------------
// SECTION 3: Secret Redaction & Sanitization in Structured Diffs
// ------------------------------------------------------------------------
echo "\n--- Section 3: Secret Redaction in Audit Logs ---\n";

$sensitivePayload = [
    'username'     => 'admin_tester',
    'password'     => 'SuperSecret123!',
    'api_key'      => 'ai_live_abcdef1234567890',
    'smtp_pass'    => 'smtpSecret999',
    'card_number'  => '4111222233334444',
    'cvv'          => '999',
    'nested'       => [
        'token'    => 'bearer_token_xyz',
        'safe_val' => 'public_config'
    ]
];

$redacted = AuditService::redactArray($sensitivePayload);
assertTest("Redacts 'password' field", $redacted['password'] === '[REDACTED]');
assertTest("Redacts 'api_key' field", $redacted['api_key'] === '[REDACTED]');
assertTest("Redacts 'card_number' field", $redacted['card_number'] === '[REDACTED]');
assertTest("Redacts 'cvv' field", $redacted['cvv'] === '[REDACTED]');
assertTest("Recursively redacts nested 'token' field", $redacted['nested']['token'] === '[REDACTED]');
assertTest("Preserves non-sensitive 'username' field", $redacted['username'] === 'admin_tester');
assertTest("Preserves non-sensitive nested 'safe_val' field", $redacted['nested']['safe_val'] === 'public_config');

// ------------------------------------------------------------------------
// SECTION 4: State Diff Computation
// ------------------------------------------------------------------------
echo "\n--- Section 4: State Diff Computation ---\n";

$beforeState = ['name' => 'Starter Plan', 'price' => 499.00, 'duration' => 30, 'active' => 1];
$afterState  = ['name' => 'Starter Plan Pro', 'price' => 799.00, 'duration' => 30, 'active' => 1, 'badge' => 'POPULAR'];

$diff = AuditService::computeDiff($beforeState, $afterState);
assertTest("Diff identifies modified 'name'", isset($diff['old']['name']) && $diff['old']['name'] === 'Starter Plan' && $diff['new']['name'] === 'Starter Plan Pro');
assertTest("Diff identifies modified 'price'", isset($diff['old']['price']) && $diff['old']['price'] === 499.00 && $diff['new']['price'] === 799.00);
assertTest("Diff ignores unchanged 'duration'", !isset($diff['old']['duration']) && !isset($diff['new']['duration']));
assertTest("Diff ignores unchanged 'active'", !isset($diff['old']['active']) && !isset($diff['new']['active']));
assertTest("Diff identifies newly added 'badge'", $diff['old']['badge'] === null && $diff['new']['badge'] === 'POPULAR');

// ------------------------------------------------------------------------
// SECTION 5: Actor Resolution & Direct AuditService Logging
// ------------------------------------------------------------------------
echo "\n--- Section 5: Actor Resolution & Direct Logging (Who, What, When) ---\n";

// Ensure a valid user exists for foreign-key testing
$testUserStmt = $db->query("SELECT id, email, role FROM users LIMIT 1");
$testUser = $testUserStmt->fetch(PDO::FETCH_ASSOC);
if (!$testUser) {
    $db->prepare("INSERT INTO users (email, password_hash, full_name, role, status) VALUES ('audit_admin_test@example.com', 'dummyhash', 'Audit Admin', 'admin', 'active')")->execute();
    $testUserId = (int)$db->lastInsertId();
    $testUserEmail = 'audit_admin_test@example.com';
    $testUserRole = 'admin';
} else {
    $testUserId = (int)$testUser['id'];
    $testUserEmail = $testUser['email'];
    $testUserRole = $testUser['role'];
}

// Set environment context
$_SERVER['REMOTE_ADDR'] = '198.51.100.42';
$_SERVER['HTTP_USER_AGENT'] = 'AuditTestRunner/1.0';

// Test explicit valid actor logging
$logId = AuditService::log(
    'test_explicit_actor',
    'Test explicit actor recording',
    'test_entity',
    101,
    ['status' => 'inactive'],
    ['status' => 'active'],
    AuditService::CATEGORY_ADMIN,
    $testUserId,
    $testUserEmail,
    $testUserRole
);

assertTest("AuditService::log returns inserted ID", $logId !== null && $logId > 0);

$stmt = $db->prepare("SELECT * FROM activity_log WHERE id = :id");
$stmt->execute(['id' => $logId]);
$logRow = $stmt->fetch(PDO::FETCH_ASSOC);

assertTest("Records user_id correctly", (int)$logRow['user_id'] === $testUserId);
assertTest("Records actor_email correctly", $logRow['actor_email'] === $testUserEmail);
assertTest("Records actor_role correctly", $logRow['actor_role'] === $testUserRole);
assertTest("Records category correctly", $logRow['category'] === 'admin');
assertTest("Records action correctly", $logRow['action'] === 'test_explicit_actor');
assertTest("Records entity_type correctly", $logRow['entity_type'] === 'test_entity');
assertTest("Records entity_id correctly", (int)$logRow['entity_id'] === 101);
assertTest("Records client IP correctly", $logRow['ip_address'] === '198.51.100.42');
assertTest("Records user-agent correctly", $logRow['user_agent'] === 'AuditTestRunner/1.0');
assertTest("Records valid created_at timestamp", !empty($logRow['created_at']) && strtotime($logRow['created_at']) > 0);

$savedOld = json_decode($logRow['old_values'], true);
$savedNew = json_decode($logRow['new_values'], true);
assertTest("Decodes old_values JSON matching input", is_array($savedOld) && $savedOld['status'] === 'inactive');
assertTest("Decodes new_values JSON matching input", is_array($savedNew) && $savedNew['status'] === 'active');

// Test non-existent user fallback (FK safety): preserves email/role, nullifies user_id
$fallbackLogId = AuditService::log(
    'test_fk_safety',
    'Test FK safety on deleted user',
    'test_entity',
    102,
    null,
    null,
    AuditService::CATEGORY_SYSTEM,
    99999999, // Non-existent user ID
    'former_user@test.com',
    'admin'
);
assertTest("FK safety prevents exception and logs successfully", $fallbackLogId !== null && $fallbackLogId > 0);
$fbRow = $db->query("SELECT * FROM activity_log WHERE id = {$fallbackLogId}")->fetch(PDO::FETCH_ASSOC);
assertTest("FK safety sets user_id to NULL to avoid constraint crash", $fbRow['user_id'] === null);
assertTest("FK safety preserves actor_email", $fbRow['actor_email'] === 'former_user@test.com');
assertTest("FK safety preserves actor_role", $fbRow['actor_role'] === 'admin');

// ------------------------------------------------------------------------
// SECTION 6: Admin Action Helpers & Logging
// ------------------------------------------------------------------------
echo "\n--- Section 6: logAdminAction Helper ---\n";

$adminLogId = AuditService::logAdminAction(
    'user_status_changed',
    "Admin suspended user #55 (malicious spam activity)",
    'user',
    55,
    ['status' => 'active', 'role' => 'recruiter'],
    ['status' => 'suspended', 'role' => 'recruiter'],
    $testUserId,
    $testUserEmail,
    $testUserRole
);

assertTest("logAdminAction logs successfully", $adminLogId !== null && $adminLogId > 0);
$adminRow = $db->query("SELECT * FROM activity_log WHERE id = {$adminLogId}")->fetch(PDO::FETCH_ASSOC);
assertTest("Category is strictly 'admin'", $adminRow['category'] === 'admin');
assertTest("Entity type is 'user'", $adminRow['entity_type'] === 'user');
assertTest("Entity id is 55", (int)$adminRow['entity_id'] === 55);

// ------------------------------------------------------------------------
// SECTION 7: Billing Action Helpers & Logging
// ------------------------------------------------------------------------
echo "\n--- Section 7: logBillingAction Helper ---\n";

$billingLogId = AuditService::logBillingAction(
    'plan_updated',
    "Subscription plan updated: Enterprise Tier (₹9999)",
    'subscription_plans',
    3,
    ['price' => 7999.00, 'job_post_limit' => 50],
    ['price' => 9999.00, 'job_post_limit' => 100],
    $testUserId,
    $testUserEmail,
    $testUserRole
);

assertTest("logBillingAction logs successfully", $billingLogId !== null && $billingLogId > 0);
$billingRow = $db->query("SELECT * FROM activity_log WHERE id = {$billingLogId}")->fetch(PDO::FETCH_ASSOC);
assertTest("Category is strictly 'billing'", $billingRow['category'] === 'billing');
assertTest("Entity type is 'subscription_plans'", $billingRow['entity_type'] === 'subscription_plans');
assertTest("Entity id is 3", (int)$billingRow['entity_id'] === 3);

$bOld = json_decode($billingRow['old_values'], true);
$bNew = json_decode($billingRow['new_values'], true);
assertTest("Old price is 7999", (float)$bOld['price'] === 7999.00);
assertTest("New price is 9999", (float)$bNew['price'] === 9999.00);

// ------------------------------------------------------------------------
// SECTION 8: Global logActivity() Helper Interoperability
// ------------------------------------------------------------------------
echo "\n--- Section 8: logActivity() Global Helper Integration ---\n";

// Test 4-argument call (backward-compatibility)
logActivity('payment_test_legacy', 'Payment refunded through legacy call', 'payment', 77);
$legacyRow = $db->query("SELECT * FROM activity_log WHERE action = 'payment_test_legacy' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assertTest("Legacy 4-arg logActivity records action", !empty($legacyRow));
assertTest("Legacy 4-arg automatically infers 'billing' category", $legacyRow['category'] === 'billing');
assertTest("Legacy 4-arg records entity_type 'payment'", $legacyRow['entity_type'] === 'payment');
assertTest("Legacy 4-arg records entity_id 77", (int)$legacyRow['entity_id'] === 77);

// Test 7-argument call (extended before/after)
logActivity(
    'coupon_updated',
    'Discount coupon SAVE20 percentage updated',
    'coupons',
    12,
    ['discount_percent' => 20.0],
    ['discount_percent' => 25.0],
    'billing'
);
$extRow = $db->query("SELECT * FROM activity_log WHERE action = 'coupon_updated' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assertTest("Extended 7-arg logActivity records old_values", !empty($extRow['old_values']));
assertTest("Extended 7-arg logActivity records new_values", !empty($extRow['new_values']));
$couponDiff = json_decode($extRow['new_values'], true);
assertTest("Extended 7-arg contains new discount_percent 25.0", (float)$couponDiff['discount_percent'] === 25.0);

// ------------------------------------------------------------------------
// SECTION 9: Activity Log Viewer Filter Queries
// ------------------------------------------------------------------------
echo "\n--- Section 9: Activity Log Viewer Filtering ---\n";

// Query for admin category
$adminCount = (int)$db->query("SELECT COUNT(*) FROM activity_log WHERE category = 'admin' OR action LIKE 'admin_%' OR action LIKE '%_promoted' OR action LIKE '%_suspended' OR action LIKE 'job_%' OR action LIKE 'company_%' OR action LIKE 'settings_%'")->fetchColumn();
assertTest("Admin filter query executes and finds records", $adminCount > 0);

// Query for billing category
$billingCount = (int)$db->query("SELECT COUNT(*) FROM activity_log WHERE category = 'billing' OR action LIKE 'plan_%' OR action LIKE 'coupon_%' OR action LIKE 'payment_%' OR action LIKE 'subscription_%' OR action LIKE 'refund_%'")->fetchColumn();
assertTest("Billing filter query executes and finds records", $billingCount > 0);

// Query for security category
$secCount = (int)$db->query("SELECT COUNT(*) FROM activity_log WHERE category = 'security' OR action LIKE 'access_denied%' OR action LIKE '%blocked%' OR action LIKE '%failed%'")->fetchColumn();
assertTest("Security filter query executes", $secCount >= 0);

// Cleanup test records
$db->exec("DELETE FROM activity_log WHERE action IN ('test_explicit_actor', 'payment_test_legacy', 'user_status_changed', 'plan_updated', 'coupon_updated') AND description LIKE '%Test%'");

// ------------------------------------------------------------------------
// SUMMARY
// ------------------------------------------------------------------------
echo "\n========================================================================\n";
echo "   Summary: {$passed} Passed, {$failed} Failed (Total {$testNum})\n";
echo "========================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
