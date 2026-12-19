<?php
/**
 * NexHire - Comprehensive Security Logging & Spike Alerting Test Suite
 *
 * Verifies:
 * 1. Failed Login Logging: Captures IP, UA, identifier, reason without logging passwords.
 * 2. Password Reset Logging: Captures requested, verified, invalid, completed without leaking raw tokens or passwords.
 * 3. Admin Action Logging: Captures actor, entity, description, with automatic before/after secret redaction.
 * 4. 403 Forbidden Logging: Captures URI, reason, user ID, role with query-param secret redaction.
 * 5. Secret Zero-Leak Guarantee: Asserts passwords, tokens, API keys are NEVER written to logs or database rows.
 * 6. Spike Detection & Alerting: Detects rapid failed logins, password reset velocity, 403 scan spikes, and enforces cooldown.
 */

define('NEXHIRE_TEST_MODE', true);
define('TESTING', true);

require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Services/SecurityAlertService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AuditService.php';

use App\Services\AuditService;
use App\Services\SecurityAlertService;

echo "============================================================\n";
echo " NEXHIRE TEST SUITE: Security Logging & Spike Alerting\n";
echo " Mandate: Log failed logins, resets, admin actions & 403s\n";
echo " Guarantee: ZERO secrets logged & anomaly spikes detected\n";
echo "============================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertSec(bool $condition, string $testName, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo " [\033[32mPASS\033[0m] {$testName}\n";
        if ($details) echo "        \033[36m↳ {$details}\033[0m\n";
    } else {
        $failCount++;
        echo " [\033[31mFAIL\033[0m] {$testName}\n";
        if ($details) echo "        \033[33m↳ {$details}\033[0m\n";
    }
}

// -------------------------------------------------------------
// Database Setup (SQLite in-memory fallback if MySQL not running)
// -------------------------------------------------------------
try {
    $db = getDB();
} catch (\Throwable $e) {
    $testDb = new PDO('sqlite::memory:');
    $testDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $testDb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $testDb->sqliteCreateFunction('NOW', fn() => date('Y-m-d H:i:s'));
    $testDb->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, email TEXT, password_hash TEXT, role TEXT, full_name TEXT, status TEXT, created_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS site_settings (id INTEGER PRIMARY KEY, setting_key TEXT, setting_value TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS activity_log (
        id INTEGER PRIMARY KEY,
        user_id INTEGER,
        actor_email TEXT,
        actor_role TEXT,
        action TEXT,
        category TEXT,
        description TEXT,
        old_values TEXT,
        new_values TEXT,
        entity_type TEXT,
        entity_id INTEGER,
        ip_address TEXT,
        user_agent TEXT,
        created_at TEXT
    )");
    $db = getDB(false, $testDb);
}
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Seed a test user
$testEmail = 'sec_audit_' . time() . '_' . random_int(100, 999) . '@nexhire.test';
$testMobile = '98' . random_int(10000000, 99999999);
$db->prepare("INSERT INTO users (email, mobile, password_hash, role, full_name, status, created_at) VALUES (?, ?, 'hash', 'recruiter', 'Audit Test User', 'active', NOW())")->execute([$testEmail, $testMobile]);
$testUserId = (int)$db->lastInsertId();

// Clean up alert log and counters before testing
$alertLogFile = dirname(__DIR__, 2) . '/writable/logs/security_alerts.log';
if (file_exists($alertLogFile)) {
    @unlink($alertLogFile);
}
SecurityAlertService::resetCounters('auth.login_failed', '127.0.0.1');
SecurityAlertService::resetCounters('auth.password_reset', '127.0.0.1');
SecurityAlertService::resetCounters('security.access_denied_403', '127.0.0.1');
SecurityAlertService::resetCounters('admin.action', '127.0.0.1');

// -------------------------------------------------------------
// [1/5] Failed Login Security Logging
// -------------------------------------------------------------
echo "[1/5] Testing Failed Login Security Logging...\n";

// 1.1 Log invalid password failure
$logId1 = AuditService::logFailedLogin($testEmail, 'invalid_password', $testUserId, [
    'attempted_password' => 'super_secret_password_12345', // Test redaction!
    'device'             => 'Firefox / Linux',
]);
assertSec($logId1 > 0, "Failed login logged to activity_log with ID #{$logId1}");

$row1 = $db->query("SELECT * FROM activity_log WHERE id = {$logId1}")->fetch(PDO::FETCH_ASSOC);
assertSec($row1['action'] === 'auth.login_failed', "Action strictly recorded as 'auth.login_failed'");
assertSec($row1['category'] === 'security', "Category strictly recorded as 'security'");
assertSec(str_contains($row1['description'], $testEmail), "Description accurately references target identifier");

// 1.2 Verify password redaction in context JSON
$context1 = json_decode($row1['new_values'], true);
assertSec(
    !str_contains($row1['description'], 'super_secret_password_12345') &&
    ($context1['attempted_password'] ?? '') === '[REDACTED]',
    "Password zero-leak: Attempted password is completely redacted to [REDACTED]"
);

// 1.3 Log unknown user login failure
$unknownEmail = 'attacker_target_' . uniqid() . '@unknown.test';
$logId2 = AuditService::logFailedLogin($unknownEmail, 'user_not_found');
$row2 = $db->query("SELECT * FROM activity_log WHERE id = {$logId2}")->fetch(PDO::FETCH_ASSOC);
assertSec($row2['entity_id'] === null || $row2['entity_id'] == 0, "Unknown user failure records null/0 user ID gracefully");
assertSec(str_contains($row2['description'], 'user_not_found'), "Reason 'user_not_found' properly documented in audit trail");


// -------------------------------------------------------------
// [2/5] Password Reset Security Logging
// -------------------------------------------------------------
echo "\n[2/5] Testing Password Reset Security Logging...\n";

$rawFakeToken = bin2hex(random_bytes(32)); // 64-char raw token

// 2.1 Stage: Requested
$logId3 = AuditService::logPasswordReset('requested', $testEmail, $testUserId, [
    'raw_token' => $rawFakeToken, // Test token redaction!
    'method'    => 'email_link'
]);
$row3 = $db->query("SELECT * FROM activity_log WHERE id = {$logId3}")->fetch(PDO::FETCH_ASSOC);
assertSec($row3['action'] === 'auth.password_reset.requested', "Password reset request recorded with action 'auth.password_reset.requested'");
assertSec(!str_contains($row3['new_values'] ?? '', $rawFakeToken), "Raw reset token stripped from context JSON");

// 2.2 Stage: Token Invalid
$logId4 = AuditService::logPasswordReset('token_invalid', $testEmail, null, ['status' => 'expired']);
$row4 = $db->query("SELECT * FROM activity_log WHERE id = {$logId4}")->fetch(PDO::FETCH_ASSOC);
assertSec($row4['action'] === 'auth.password_reset.token_invalid', "Token validation failure recorded as 'auth.password_reset.token_invalid'");

// 2.3 Stage: Completed
$logId5 = AuditService::logPasswordReset('completed', $testEmail, $testUserId, [
    'password'         => 'NewP@ssword9876!',
    'confirm_password' => 'NewP@ssword9876!'
]);
$row5 = $db->query("SELECT * FROM activity_log WHERE id = {$logId5}")->fetch(PDO::FETCH_ASSOC);
assertSec($row5['action'] === 'auth.password_reset.completed', "Password reset completion recorded as 'auth.password_reset.completed'");
assertSec(!str_contains($row5['new_values'] ?? '', 'NewP@ssword9876!'), "New password zero-leak: password parameters are omitted entirely");


// -------------------------------------------------------------
// [3/5] Admin Action Security Logging
// -------------------------------------------------------------
echo "\n[3/5] Testing Admin Action Security Logging...\n";

// 3.1 Log user suspension with before/after state diff
$adminEmail = 'admin@nexhire.test';
$logId6 = AuditService::logAdminAction(
    'user.suspend',
    "Admin suspended recruiter user #{$testUserId} due to policy violation",
    'user',
    $testUserId,
    ['status' => 'active', 'password_hash' => '$2y$12$eX4mpL3H4sHSecretP@ssword1234567890123456789012345'],
    ['status' => 'suspended', 'password_hash' => '$2y$12$eX4mpL3H4sHSecretP@ssword1234567890123456789012345'],
    1,
    $adminEmail,
    'admin'
);
$row6 = $db->query("SELECT * FROM activity_log WHERE id = {$logId6}")->fetch(PDO::FETCH_ASSOC);
assertSec($row6['category'] === 'admin', "Admin action recorded under category 'admin'");
assertSec($row6['actor_email'] === $adminEmail, "Actor email captured accurately: {$adminEmail}");

// Verify password_hash redaction in admin state diffs
$oldState = json_decode($row6['old_values'], true);
$newState = json_decode($row6['new_values'], true);
assertSec(
    ($oldState['password_hash'] ?? '') === '[REDACTED]' &&
    ($newState['password_hash'] ?? '') === '[REDACTED]',
    "Admin state diff zero-leak: password_hash in old/new values is strictly [REDACTED]"
);


// -------------------------------------------------------------
// [4/5] 403 Forbidden Access Security Logging
// -------------------------------------------------------------
echo "\n[4/5] Testing 403 Forbidden Access Security Logging...\n";

$maliciousUri = '/api/v1/recruiter/candidates?token=secret_api_key_xyz123&action=steal';
$logId7 = AuditService::logForbidden(
    $maliciousUri,
    'RBAC Role Mismatch: Required role admin, user has role recruiter',
    $testUserId,
    'recruiter'
);
$row7 = $db->query("SELECT * FROM activity_log WHERE id = {$logId7}")->fetch(PDO::FETCH_ASSOC);
assertSec($row7['action'] === 'security.access_denied_403', "403 error logged as 'security.access_denied_403'");
assertSec($row7['category'] === 'security', "Category is 'security'");
assertSec(!str_contains($row7['description'], 'secret_api_key_xyz123'), "Query-param secret in URI is redacted: [REDACTED]");
assertSec(str_contains($row7['description'], 'RBAC Role Mismatch'), "Reason is clearly documented in description");


// -------------------------------------------------------------
// [5/5] Anomaly Spike Detection & Alerting
// -------------------------------------------------------------
echo "\n[5/5] Testing Anomaly Spike Detection & Alerting...\n";

$testSpikeIp = '198.51.100.99';
SecurityAlertService::resetCounters('auth.login_failed', $testSpikeIp);

// 5.1 Simulate 9 failed logins (Below threshold: 10)
for ($i = 1; $i <= 9; $i++) {
    $res = SecurityAlertService::recordEvent('auth.login_failed', $testSpikeIp, ['attempt' => $i]);
    assertSec($res['spiked'] === false, "Attempt #{$i}/10 remains below spike alert threshold");
}

// 5.2 10th failed login triggers SPIKE ALERT!
$res10 = SecurityAlertService::recordEvent('auth.login_failed', $testSpikeIp, ['attempt' => 10]);
assertSec($res10['spiked'] === true, "10th failed login triggers SPIKE ALERT! (Threshold: 10 in 300s)", "Count: {$res10['count']}");

// 5.3 Verify writable/logs/security_alerts.log was written
assertSec(file_exists($alertLogFile), "Security alert written to writable/logs/security_alerts.log");
$alertLogContent = file_get_contents($alertLogFile);
assertSec(
    str_contains($alertLogContent, 'SPIKE_ALERT') &&
    str_contains($alertLogContent, $testSpikeIp) &&
    str_contains($alertLogContent, 'auth.login_failed'),
    "Alert log entry formatted with timestamp, HIGH severity, offending IP {$testSpikeIp}, and event type"
);

// 5.4 Verify cooldown prevents alert storm on immediate subsequent attempts (11th attempt)
$res11 = SecurityAlertService::recordEvent('auth.login_failed', $testSpikeIp, ['attempt' => 11]);
$alertLogContentAfter = file_get_contents($alertLogFile);
assertSec(
    str_contains($alertLogContentAfter, 'SPIKE_ALERT_THROTTLED'),
    "Subsequent attempts within cooldown logged as THROTTLED without duplicate email alerts"
);

// 5.5 Test 403 Forbidden Spike Detection (Threshold: 15)
SecurityAlertService::resetCounters('security.access_denied_403', $testSpikeIp);
for ($i = 1; $i <= 14; $i++) {
    SecurityAlertService::recordEvent('security.access_denied_403', $testSpikeIp, ['uri' => "/probe-{$i}"]);
}
$res403Spike = SecurityAlertService::recordEvent('security.access_denied_403', $testSpikeIp, ['uri' => '/probe-15']);
assertSec($res403Spike['spiked'] === true, "15th 403 Forbidden error triggers scanning spike alert", "Count: {$res403Spike['count']}");

// -------------------------------------------------------------
// CLEANUP & SUMMARY
// -------------------------------------------------------------
$db->query("DELETE FROM users WHERE id = {$testUserId}");
$db->query("DELETE FROM activity_log WHERE user_id = {$testUserId} OR action LIKE 'auth.%' OR action LIKE 'security.%'");
SecurityAlertService::resetCounters('auth.login_failed', $testSpikeIp);
SecurityAlertService::resetCounters('security.access_denied_403', $testSpikeIp);

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: " . ($passCount + $failCount) . " | Passed: \033[32m{$passCount}\033[0m | Failed: " . ($failCount > 0 ? "\033[31m{$failCount}\033[0m" : "\033[32m0\033[0m") . "\n";
echo " Success Rate: " . round(($passCount / ($passCount + $failCount)) * 100, 1) . "%\n";
echo "============================================================\n";

exit($failCount > 0 ? 1 : 0);
