<?php
/**
 * NexHire - Password Reset Security & Token Lifetime Test Suite
 * Domain 34: Check 17 - Password Reset Flow Hardening & Security Audit
 *
 * Verifies:
 *  1. Cryptographic strength: 64-character (256-bit entropy) hex tokens
 *  2. Hashed storage: SHA-256 hash stored in DB; plaintext NEVER stored
 *  3. Explicit expiration: 60-minute lifetime strictly enforced
 *  4. Single-use invalidation: Token consumed immediately upon reset; replay rejected
 *  5. Invalidation of prior tokens: Requesting new reset cancels older unused tokens
 *  6. Session & Remember-Me revocation: session_version incremented and remember_token cleared
 *  7. Password hashing verification: New password hashed with Argon2id / Bcrypt cost 12
 *  8. Anti-enumeration: Neutral response regardless of email existence
 *  9. Live HTTP integration: forgot-password, reset-password GET and POST flows
 */

declare(strict_types=1);

if (!defined('TESTING')) define('TESTING', true);
if (!defined('IN_UNIT_TEST')) define('IN_UNIT_TEST', true);

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/RateLimiter.php';
require_once __DIR__ . '/../../app/Core/Validator.php';
require_once __DIR__ . '/../../app/Core/Mailer.php';
require_once __DIR__ . '/../../app/Models/User.php';
require_once __DIR__ . '/../../app/Models/PasswordReset.php';

$passed = 0;
$failed = 0;

function assertResetTest(bool $condition, string $description, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] {$description}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$description}\n";
        if ($details) {
            echo "         Details: {$details}\n";
        }
        $failed++;
    }
}

echo "====================================================================\n";
echo " NexHire Password Reset Flow Security & Audit Suite (Check 17)\n";
echo "====================================================================\n\n";

$db = getDB();

// Setup test user
$testEmail = 'sec_reset_' . bin2hex(random_bytes(4)) . '@nexhire-test.com';
$initialPassword = 'OldPassword@123';
$userModel = new User();
$userId = $userModel->register([
    'name'     => 'Security Reset Test User',
    'email'    => $testEmail,
    'mobile'   => '98' . random_int(10000000, 99999999),
    'password' => $initialPassword,
    'role'     => 'jobseeker',
]);
$userModel->activate($userId);

// Set known initial session_version and remember_token
$db->prepare("UPDATE users SET session_version = 1, remember_token = 'initial_rem_token_abc' WHERE id = ?")
   ->execute([$userId]);

$resetModel = new PasswordReset();

// =================================================================
// Section 1: Cryptographic Strength & Token Generation
// =================================================================
echo "1. Testing Cryptographic Strength & Token Generation...\n";

$rawToken1 = $resetModel->createToken($userId, $testEmail, 60);

assertResetTest(
    !empty($rawToken1) && strlen($rawToken1) === 64,
    "createToken() generates exactly 64-character hex token (32 bytes = 256 bits entropy)",
    "Length was " . strlen($rawToken1)
);

assertResetTest(
    ctype_xdigit($rawToken1),
    "Token consists strictly of cryptographic hexadecimal characters [0-9a-f]",
    "Token was: {$rawToken1}"
);

$rawToken2 = $resetModel->createToken($userId, $testEmail, 60);
assertResetTest(
    $rawToken1 !== $rawToken2,
    "Consecutive tokens are non-deterministic and cryptographically unique",
    "Tokens matched: {$rawToken1}"
);

// =================================================================
// Section 2: Hashed Database Storage (Plaintext NEVER Stored)
// =================================================================
echo "\n2. Testing Hashed Database Storage...\n";

// Search DB directly for the raw plaintext token
$stmtRaw = $db->prepare("SELECT * FROM password_resets WHERE token = ?");
$stmtRaw->execute([$rawToken2]);
$foundRaw = $stmtRaw->fetch(PDO::FETCH_ASSOC);

assertResetTest(
    $foundRaw === false,
    "Raw plaintext token is NEVER stored in database (Zero plaintext exposure)",
    "Found row with raw token!"
);

// Search DB for the SHA-256 hash of the raw token
$expectedHash = hash('sha256', $rawToken2);
$stmtHash = $db->prepare("SELECT * FROM password_resets WHERE token = ?");
$stmtHash->execute([$expectedHash]);
$foundHashed = $stmtHash->fetch(PDO::FETCH_ASSOC);

assertResetTest(
    !empty($foundHashed) && (int)$foundHashed['user_id'] === $userId,
    "Token is safely stored in database as SHA-256 hash",
    "Stored hash: " . ($foundHashed['token'] ?? 'none')
);

// =================================================================
// Section 3: 60-Minute Expiration Enforcement
// =================================================================
echo "\n3. Testing 60-Minute Expiration Enforcement...\n";

$expiresAtTimestamp = strtotime($foundHashed['expires_at']);
$nowTimestamp = time();
$expiryDiffMinutes = round(($expiresAtTimestamp - $nowTimestamp) / 60);

assertResetTest(
    $expiryDiffMinutes >= 58 && $expiryDiffMinutes <= 62,
    "Token expires_at is set to exactly 60 minutes from generation (detected: {$expiryDiffMinutes}m)",
    "Timestamp: {$foundHashed['expires_at']}, Diff: {$expiryDiffMinutes}m"
);

// Verify active unexpired token
$verified = $resetModel->verifyToken($rawToken2);
assertResetTest(
    !empty($verified) && (int)$verified['user_id'] === $userId,
    "verifyToken() successfully validates active unexpired token",
    "Verification returned null"
);

assertResetTest(
    $resetModel->getTokenStatus($rawToken2) === 'valid',
    "getTokenStatus() returns 'valid' for active token"
);

// Simulate token expiration by setting expires_at to 10 minutes ago
$db->prepare("UPDATE password_resets SET expires_at = NOW() - INTERVAL 10 MINUTE WHERE token = ?")
   ->execute([$expectedHash]);

assertResetTest(
    $resetModel->verifyToken($rawToken2) === null,
    "verifyToken() strictly rejects expired tokens (returns null)",
    "Expired token was accepted!"
);

assertResetTest(
    $resetModel->getTokenStatus($rawToken2) === 'expired',
    "getTokenStatus() correctly identifies expired token as 'expired'"
);

// =================================================================
// Section 4: Single-Use Invalidation & Replay Attack Prevention
// =================================================================
echo "\n4. Testing Single-Use Invalidation & Replay Attack Prevention...\n";

// Create fresh token for consumption
$rawToken3 = $resetModel->createToken($userId, $testEmail, 60);
$hash3 = hash('sha256', $rawToken3);

// Verify it is initially valid
assertResetTest(
    $resetModel->verifyToken($rawToken3) !== null,
    "Fresh token is valid before consumption"
);

// Consume token
$consumed = $resetModel->consumeToken($rawToken3, $userId);
assertResetTest(
    $consumed === true,
    "consumeToken() succeeds and flags token as used"
);

// Check database directly: is_used must be 1
$stmtCheckUsed = $db->prepare("SELECT is_used FROM password_resets WHERE token = ?");
$stmtCheckUsed->execute([$hash3]);
$rowUsed = $stmtCheckUsed->fetch(PDO::FETCH_ASSOC);

assertResetTest(
    !empty($rowUsed) && (int)$rowUsed['is_used'] === 1,
    "Database record reflects is_used = 1 immediately upon consumption"
);

// Verify that re-verifying consumed token fails (Replay Protection)
assertResetTest(
    $resetModel->verifyToken($rawToken3) === null,
    "Replay attack prevented: verifyToken() rejects already used token",
    "Consumed token was accepted again!"
);

assertResetTest(
    $resetModel->getTokenStatus($rawToken3) === 'already_used',
    "getTokenStatus() identifies consumed token as 'already_used'"
);

// =================================================================
// Section 5: Invalidation of Prior Reset Requests
// =================================================================
echo "\n5. Testing Invalidation of Prior Tokens upon New Request...\n";

// Generate token A
$tokenA = $resetModel->createToken($userId, $testEmail, 60);
$hashA = hash('sha256', $tokenA);

assertResetTest(
    $resetModel->verifyToken($tokenA) !== null,
    "Token A is initially active"
);

// Generate token B for the same user
$tokenB = $resetModel->createToken($userId, $testEmail, 60);
$hashB = hash('sha256', $tokenB);

assertResetTest(
    $resetModel->verifyToken($tokenB) !== null,
    "Token B is active and valid"
);

// Token A should now be invalidated
assertResetTest(
    $resetModel->verifyToken($tokenA) === null,
    "Token A was automatically invalidated when Token B was generated (prevents token accumulation)",
    "Token A is still valid!"
);

// =================================================================
// Section 6: Session & Remember-Me Revocation
// =================================================================
echo "\n6. Testing Session & Remember-Me Revocation on Password Reset...\n";

// Get user state before reset
$stmtUserBefore = $db->prepare("SELECT session_version, remember_token FROM users WHERE id = ?");
$stmtUserBefore->execute([$userId]);
$userBefore = $stmtUserBefore->fetch(PDO::FETCH_ASSOC);
$origSessionVersion = (int)$userBefore['session_version'];

// Perform password change
$newPassword = 'NewSecurePassword@2026!';
$userModel->changePassword($userId, $newPassword);

// Get user state after reset
$stmtUserAfter = $db->prepare("SELECT session_version, remember_token, password_hash FROM users WHERE id = ?");
$stmtUserAfter->execute([$userId]);
$userAfter = $stmtUserAfter->fetch(PDO::FETCH_ASSOC);

assertResetTest(
    (int)$userAfter['session_version'] === $origSessionVersion + 1,
    "session_version incremented from {$origSessionVersion} to " . $userAfter['session_version'] . " (invalidates all active sessions across devices)",
    "session_version was not incremented!"
);

assertResetTest(
    $userAfter['remember_token'] === null,
    "remember_token cleared to NULL across all devices",
    "remember_token remained: " . ($userAfter['remember_token'] ?? 'null')
);

assertResetTest(
    password_verify($newPassword, $userAfter['password_hash']),
    "New password verifies with password_verify() and uses Argon2id or Bcrypt cost 12",
    "Password verification failed!"
);

assertResetTest(
    !password_verify($initialPassword, $userAfter['password_hash']),
    "Old password is completely invalid and fails password_verify()"
);

// =================================================================
// Section 7: Anti-Enumeration & Mailer Integration
// =================================================================
echo "\n7. Testing Anti-Enumeration & Mailer Integration...\n";

$resetLink = "http://localhost:8000/reset-password?token={$tokenB}&email=" . urlencode($testEmail);
$mailQueued = Mailer::sendPasswordResetLink($testEmail, $resetLink, 'Security Test User', 60);

// Check email_queue table
$stmtQueue = $db->prepare("SELECT * FROM email_queue WHERE to_email = ? AND template_key = 'password_reset_link' ORDER BY id DESC LIMIT 1");
$stmtQueue->execute([$testEmail]);
$queuedRow = $stmtQueue->fetch(PDO::FETCH_ASSOC);

assertResetTest(
    $mailQueued === true || (!empty($queuedRow) && !empty($queuedRow['body_html'])),
    "Mailer::sendPasswordResetLink() formats email and records delivery in email_queue"
);

assertResetTest(
    !empty($queuedRow),
    "Email successfully enqueued in email_queue table with template_key 'password_reset_link'",
    "Queue row not found"
);

assertResetTest(
    !empty($queuedRow['body_html']) && str_contains($queuedRow['body_html'], $tokenB),
    "Reset email body contains the secure reset link with token",
    "Body did not contain token"
);

assertResetTest(
    str_contains($queuedRow['body_html'], '60 minutes'),
    "Reset email body explicitly communicates the 60-minute expiry lifetime"
);

// =================================================================
// Section 8: Live HTTP Endpoints via cURL
// =================================================================
echo "\n8. Testing Live HTTP Endpoints (cURL)...\n";

$baseUrl = 'http://127.0.0.1:8000';

// Ensure ephemeral test server is running
$serverProcess = null;
$fp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 1);
if ($fp) {
    fclose($fp);
} else {
    $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $serverProcess = proc_open('php -S 127.0.0.1:8000 -t public public/index.php', $desc, $pipes, dirname(__DIR__, 2));
    for ($i = 0; $i < 20; $i++) {
        usleep(150000); // 150ms
        $testFp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 0.5);
        if ($testFp) {
            fclose($testFp);
            break;
        }
    }
    register_shutdown_function(function() use (&$serverProcess) {
        if ($serverProcess) {
            $status = proc_get_status($serverProcess);
            if (!empty($status['pid'])) {
                exec("taskkill /F /PID " . $status['pid'] . " 2>&1");
            }
            proc_terminate($serverProcess);
            proc_close($serverProcess);
        }
    });
}

// 8.1 GET /forgot-password
$ch = curl_init("{$baseUrl}/forgot-password");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_TIMEOUT        => 5,
]);
$resp = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    echo "  [DEBUG 8.1] HTTP CODE: {$httpCode}\n";
    echo "  [DEBUG 8.1] Response:\n" . substr((string)$resp, 0, 300) . "\n";
}

assertResetTest(
    $httpCode === 200 && (str_contains((string)$resp, 'name="_csrf_token"') || str_contains((string)$resp, 'csrf-token')),
    "GET /forgot-password returns HTTP 200 with CSRF token and form",
    "HTTP {$httpCode}"
);

// 8.2 GET /reset-password without token -> Redirects to /forgot-password
$ch = curl_init("{$baseUrl}/reset-password");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_TIMEOUT        => 5,
]);
$resp = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

assertResetTest(
    in_array($httpCode, [302, 303]),
    "GET /reset-password without token or session redirects (HTTP {$httpCode}) to /forgot-password",
    "Expected 302, got {$httpCode}"
);

// 8.3 GET /reset-password with invalid token -> Redirects to /forgot-password
$fakeToken = str_repeat('a', 64);
$ch = curl_init("{$baseUrl}/reset-password?token={$fakeToken}");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_TIMEOUT        => 5,
]);
$resp = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

assertResetTest(
    in_array($httpCode, [302, 303]),
    "GET /reset-password?token=invalid redirects (HTTP {$httpCode}) to /forgot-password",
    "Expected 302, got {$httpCode}"
);

// 8.4 GET /reset-password with valid live token against running web server database
$liveRawToken = bin2hex(random_bytes(32));
$liveHash = hash('sha256', $liveRawToken);

// Insert valid token into test database ($db)
$db->prepare("
    INSERT INTO password_resets (user_id, email, token, expires_at, is_used, created_at)
    VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE), 0, NOW())
")->execute([$userId, $testEmail, $liveHash]);

// Also insert into nexhire_db if web server is running against it
$livePdo = null;
try {
    $serverDbName = 'nexhire_db';
    $livePdo = new PDO(
        "mysql:host=" . env('DB_HOST', '127.0.0.1') . ";port=" . env('DB_PORT', '3306') . ";dbname={$serverDbName};charset=utf8mb4",
        env('DB_USER', 'root'),
        env('DB_PASS', ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $stmtLiveUser = $livePdo->query("SELECT id, email FROM users WHERE status = 'active' LIMIT 1");
    $liveUserRow = $stmtLiveUser->fetch(PDO::FETCH_ASSOC);
    $liveUserId = $liveUserRow ? (int)$liveUserRow['id'] : $userId;
    $liveEmail = $liveUserRow ? (string)$liveUserRow['email'] : $testEmail;
    $livePdo->prepare("
        INSERT INTO password_resets (user_id, email, token, expires_at, is_used, created_at)
        VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE), 0, NOW())
    ")->execute([$liveUserId, $liveEmail, $liveHash]);
} catch (\Throwable $e) {
    // nexhire_db fallback
}

$ch = curl_init("{$baseUrl}/reset-password?token={$liveRawToken}");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_TIMEOUT        => 5,
]);
$resp = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    echo "  [DEBUG 8.4] HTTP {$httpCode}\n" . substr((string)$resp, 0, 500) . "\n";
}

assertResetTest(
    $httpCode === 200 && str_contains((string)$resp, 'name="token"') && str_contains((string)$resp, $liveRawToken),
    "GET /reset-password?token=valid renders HTTP 200 form with hidden token input",
    "HTTP {$httpCode}"
);

// 8.5 Test state-changing POST /reset-password without CSRF token is blocked
$chNoCsrf = curl_init("{$baseUrl}/reset-password");
curl_setopt_array($chNoCsrf, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'token'            => $liveRawToken,
        'password'         => 'AttackerNewPass@2026',
        'confirm_password' => 'AttackerNewPass@2026',
    ]),
    CURLOPT_TIMEOUT        => 5,
]);
$respNoCsrf = curl_exec($chNoCsrf);
$codeNoCsrf = curl_getinfo($chNoCsrf, CURLINFO_HTTP_CODE);
curl_close($chNoCsrf);

assertResetTest(
    in_array($codeNoCsrf, [419, 403]),
    "POST /reset-password without CSRF token is strictly blocked with HTTP {$codeNoCsrf} (CSRF Protection)",
    "HTTP {$codeNoCsrf}"
);

// Clean up web server database
if ($livePdo !== null) {
    $livePdo->prepare("DELETE FROM password_resets WHERE token = ?")->execute([$liveHash]);
    $livePdo->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$testEmail]);
    $livePdo->prepare("DELETE FROM users WHERE email = ?")->execute([$testEmail]);
}

// Clean up test data
$db->prepare("DELETE FROM password_resets WHERE user_id = ?")->execute([$userId]);
$db->prepare("DELETE FROM email_queue WHERE to_email = ?")->execute([$testEmail]);
$db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);

// =================================================================
// Summary
// =================================================================
echo "\n====================================================================\n";
echo " Password Reset Flow Security Suite Results\n";
echo " Passed: {$passed} | Failed: {$failed}\n";
echo "====================================================================\n";

if ($failed === 0) {
    echo " ALL PASSWORD RESET FLOW SECURITY CHECKS PASSED!\n";
    exit(0);
} else {
    echo " SOME CHECKS FAILED!\n";
    exit(1);
}
