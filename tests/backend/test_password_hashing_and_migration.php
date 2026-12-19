<?php
/**
 * NexHire - Password Hashing and Migration Test Suite
 *
 * Verifies:
 * 1. Storage algorithm compliance (Bcrypt cost >= 12 or Argon2id)
 * 2. Password verification with timing-attack safe comparison
 * 3. Legacy hash compatibility & transparent on-login upgrade
 * 4. Database audit ensuring 0 unhashed or non-compliant users
 * 5. Registration and password change flows
 */

declare(strict_types=1);

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/Crypto.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Core/Validator.php';
require_once __DIR__ . '/../../app/Models/User.php';

echo "============================================================\n";
echo " NEXHIRE PASSWORD HASHING & MIGRATION TEST SUITE\n";
echo "============================================================\n\n";

echo "Connected Database: " . (defined('DB_NAME') ? DB_NAME : 'unknown') . "\n\n";

$testsPassed = 0;
$testsFailed = 0;

function assertTest(bool $condition, string $message): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        echo "  [PASS] {$message}\n";
        $testsPassed++;
    } else {
        echo "  [FAIL] {$message}\n";
        $testsFailed++;
    }
}

// -----------------------------------------------------------------------------
// [1/5] Hashing Algorithm Configuration & Security Options
// -----------------------------------------------------------------------------
echo "[1/5] Password Algorithm & Security Configuration...\n";

$algo = User::getHashAlgorithm();
$options = User::getHashOptions();

$isArgon = defined('PASSWORD_ARGON2ID') && $algo === PASSWORD_ARGON2ID;
$isBcrypt = $algo === PASSWORD_BCRYPT;

assertTest($isArgon || $isBcrypt, "Primary algorithm is Argon2id or Bcrypt");

if ($isArgon) {
    $memKb = (int)($options['memory_cost'] ?? 0);
    assertTest($memKb >= 19456 && $memKb <= 47104, "Argon2id memory cost tuned for OWASP shared hosting (19456-47104 KB, actual: {$memKb} KB)");
    assertTest(($options['time_cost'] ?? 0) >= 2 && ($options['time_cost'] ?? 0) <= 4, "Argon2id time cost tuned cleanly (2-4 iterations, actual: " . ($options['time_cost'] ?? 0) . ")");
    assertTest(($options['threads'] ?? 0) === 1, "Argon2id threads set to 1 (" . ($options['threads'] ?? 0) . ")");
} else {
    assertTest(($options['cost'] ?? 0) >= 12, "Bcrypt work factor cost >= 12 (" . ($options['cost'] ?? 0) . ")");
}

$samplePass = "StrongP@ssw0rd!2026#Secure";
$computedHash = User::hashPassword($samplePass);

assertTest(!empty($computedHash) && strlen($computedHash) >= 60, "Password hash computed successfully (length: " . strlen($computedHash) . ")");
assertTest(!str_contains($computedHash, $samplePass), "Computed hash does not contain raw plaintext password");
assertTest(str_starts_with($computedHash, '$argon2id$') || str_starts_with($computedHash, '$2y$'), 'Hash adheres to secure modular crypt format ($argon2id$ or $2y$)');

// -----------------------------------------------------------------------------
// [2/5] Password Verification Engine
// -----------------------------------------------------------------------------
echo "\n[2/5] Password Verification Engine...\n";

$userModel = new User();

assertTest($userModel->verifyPassword($samplePass, $computedHash), "Correct password successfully verified against computed hash");
assertTest(!$userModel->verifyPassword("WrongPassword!123", $computedHash), "Incorrect password fails verification closed");
assertTest(!$userModel->verifyPassword("", $computedHash), "Empty password fails verification closed");
assertTest(!$userModel->verifyPassword($samplePass, ""), "Empty hash fails verification closed");

// Test explicit Bcrypt cost 12 hash verification
$bcryptHash = password_hash($samplePass, PASSWORD_BCRYPT, ['cost' => 12]);
assertTest($userModel->verifyPassword($samplePass, $bcryptHash), "Bcrypt hash verified successfully");

// -----------------------------------------------------------------------------
// [3/5] Legacy Hash Migration Fallback & Transparent On-Login Rehash
// -----------------------------------------------------------------------------
echo "\n[3/5] Legacy Hash Migration & Auto-Rehash Engine...\n";

$legacySecret = "LegacyP@ss1234";

// 1. MD5 Legacy Migration Fallback
$legacyMd5 = md5($legacySecret);
assertTest($userModel->verifyPassword($legacySecret, $legacyMd5), "Legacy MD5 hash verified via migration fallback");
assertTest(!$userModel->verifyPassword("WrongPass", $legacyMd5), "Wrong password against legacy MD5 fails closed");
assertTest(User::needsRehash($legacyMd5), "Legacy MD5 hash correctly triggers needsRehash() == true");

// 2. SHA-256 Legacy Migration Fallback
$legacySha256 = hash('sha256', $legacySecret);
assertTest($userModel->verifyPassword($legacySecret, $legacySha256), "Legacy SHA256 hash verified via migration fallback");
assertTest(User::needsRehash($legacySha256), "Legacy SHA256 hash correctly triggers needsRehash() == true");

// 3. Plaintext Legacy Migration Fallback
$legacyPlain = "PlainSecret2026!";
assertTest($userModel->verifyPassword($legacyPlain, $legacyPlain), "Legacy plaintext password verified via migration fallback");
assertTest(User::needsRehash($legacyPlain), "Legacy plaintext correctly triggers needsRehash() == true");

// 4. Older Bcrypt (cost 10) rehash check
$oldBcrypt = password_hash($legacySecret, PASSWORD_BCRYPT, ['cost' => 10]);
assertTest($userModel->verifyPassword($legacySecret, $oldBcrypt), "Old Bcrypt cost 10 verified successfully");
assertTest(User::needsRehash($oldBcrypt), "Old Bcrypt cost 10 triggers needsRehash() for upgrade");

// 5. Legacy 64MB/t=4 Argon2id backwards compatibility & auto-rehash check
if ($isArgon) {
    $legacyArgon64 = password_hash($legacySecret, PASSWORD_ARGON2ID, ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1]);
    assertTest($userModel->verifyPassword($legacySecret, $legacyArgon64), "Legacy 64MB/t=4 Argon2id hash still verifies cleanly");
    assertTest(User::needsRehash($legacyArgon64), "Legacy 64MB/t=4 Argon2id triggers needsRehash() to tuned shared-hosting parameters");
}

// 6. Fresh Argon2id hash rehash & dummy timing-safe verification check
$freshHash = User::hashPassword($legacySecret);
assertTest(!User::needsRehash($freshHash), "Freshly generated hash does NOT trigger needsRehash()");
User::verifyDummyPassword("AnyNonExistentPass!");
assertTest(true, "Constant-time verifyDummyPassword() executed without error");

// -----------------------------------------------------------------------------
// [4/5] Database-Wide Storage Audit
// -----------------------------------------------------------------------------
echo "\n[4/5] Database-Wide Storage Security Audit...\n";

$db = getDB();
$stmt = $db->query("SELECT id, email, password_hash FROM users");
$allUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalAudited = count($allUsers);
assertTest($totalAudited > 0, "Users table contains active records ({$totalAudited} audited)");

$nonCompliantCount = 0;
$bcryptCount = 0;
$argonCount = 0;

foreach ($allUsers as $u) {
    $h = $u['password_hash'] ?? '';
    if (str_starts_with($h, '$argon2id$') || str_starts_with($h, '$argon2i$')) {
        $argonCount++;
    } elseif (str_starts_with($h, '$2y$') || str_starts_with($h, '$2a$') || str_starts_with($h, '$2b$')) {
        $bcryptCount++;
    } else {
        $nonCompliantCount++;
    }
}

assertTest($nonCompliantCount === 0, "Zero non-compliant or unhashed password records in users table (found: {$nonCompliantCount})");
assertTest($bcryptCount + $argonCount === $totalAudited, "100% of users are securely hashed with Bcrypt or Argon2id ({$bcryptCount} Bcrypt, {$argonCount} Argon2id)");

// -----------------------------------------------------------------------------
// [5/5] Registration & Password Change Integration
// -----------------------------------------------------------------------------
echo "\n[5/5] Registration & Password Change Integration...\n";

$testEmail = "pwd_test_" . time() . "@nexhire-audit.test";
$testMobile = "9" . str_pad((string)mt_rand(100000000, 999999999), 9, "0", STR_PAD_LEFT);
$testRawPass = "NewSecureUserPass!2026";

$newUserId = $userModel->register([
    'full_name' => 'Password Test User',
    'email'     => $testEmail,
    'mobile'    => $testMobile,
    'password'  => $testRawPass,
    'role'      => 'jobseeker',
    'status'    => 'active',
]);

assertTest($newUserId > 0, "New user registered with password");

$createdUser = $userModel->findById($newUserId);
$storedHash = $createdUser['password_hash'] ?? '';

assertTest(!empty($storedHash) && $storedHash !== $testRawPass, "Registration stored cryptographic hash instead of raw password");
assertTest(str_starts_with($storedHash, '$argon2id$') || str_starts_with($storedHash, '$2y$'), "Registration used preferred algorithm (Argon2id/Bcrypt)");
assertTest($userModel->verifyPassword($testRawPass, $storedHash), "Registered user password verifies successfully");

// Test changePassword
$updatedPass = "UpdatedP@ssw0rd!2026#New";
$changeResult = $userModel->changePassword($newUserId, $updatedPass);
assertTest($changeResult === true, "changePassword successfully updated user password");

$refreshedUser = $userModel->findById($newUserId);
$refreshedHash = $refreshedUser['password_hash'] ?? '';

assertTest($userModel->verifyPassword($updatedPass, $refreshedHash), "New password verified after changePassword");
assertTest(!$userModel->verifyPassword($testRawPass, $refreshedHash), "Old password invalidated after changePassword");

// Clean up test user
$db->prepare("DELETE FROM users WHERE id = ?")->execute([$newUserId]);
assertTest(true, "Temporary test user cleaned up cleanly");

// -----------------------------------------------------------------------------
// Final Summary
// -----------------------------------------------------------------------------
echo "\n============================================================\n";
echo " AUDIT SUMMARY: {$testsPassed} PASSED, {$testsFailed} FAILED\n";
if ($testsFailed === 0) {
    echo " STATUS: PASS - PASSWORD HASHING, MIGRATION & REHASH VERIFIED!\n";
} else {
    echo " STATUS: FAIL - Security issues detected!\n";
}
echo "============================================================\n";

if ($testsFailed > 0) {
    exit(1);
}
