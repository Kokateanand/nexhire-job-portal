<?php
/**
 * NexHire - Password Hash Security Migration
 *
 * Migrates any legacy, plain, or non-compliant passwords in the users table to
 * high-security Argon2id or Bcrypt (cost 12).
 * Covers both application databases (nexhire_db and nexhire_testing).
 * Existing Bcrypt hashes are validated; their transparent on-login upgrade is handled
 * via User::needsRehash() during authentication.
 */

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Models/User.php';

echo "============================================================\n";
echo " NEXHIRE PASSWORD HASH SECURITY MIGRATION\n";
echo "============================================================\n";

$db = getDB();
$targetAlgo = User::getHashAlgorithm();
$targetAlgoName = ($targetAlgo === (defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : -1)) ? 'argon2id' : 'bcrypt';

echo "Target Hash Algorithm: {$targetAlgoName}\n";
echo "Target Hash Options: " . json_encode(User::getHashOptions()) . "\n\n";

// Discover candidate databases
$allDbs = $db->query("SHOW DATABASES")->fetchAll(PDO::FETCH_COLUMN);
$targetDbs = array_values(array_intersect(['nexhire_db', 'nexhire_testing'], $allDbs));
if (empty($targetDbs)) {
    $targetDbs = [defined('DB_NAME') ? DB_NAME : 'nexhire_db'];
}

foreach ($targetDbs as $databaseName) {
    echo ">>> Processing Database: {$databaseName} <<<\n";
    $db->exec("USE `{$databaseName}`");

    $stmt = $db->query("SELECT id, email, role, password_hash FROM users ORDER BY id ASC");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalUsers = count($users);
    $alreadyCompliant = 0;
    $bcryptLegacy = 0;
    $migrated = 0;
    $emptyFixed = 0;

    echo "Scanning {$totalUsers} user accounts in {$databaseName}...\n";

    foreach ($users as $user) {
        $userId = (int)$user['id'];
        $hash = (string)($user['password_hash'] ?? '');
        
        // Check if already a valid Bcrypt or Argon2 hash
        $isBcrypt = str_starts_with($hash, '$2y$') || str_starts_with($hash, '$2a$') || str_starts_with($hash, '$2b$');
        $isArgon2 = str_starts_with($hash, '$argon2id$') || str_starts_with($hash, '$argon2i$');

        if ($isArgon2) {
            $alreadyCompliant++;
            continue;
        }

        if ($isBcrypt) {
            $bcryptLegacy++;
            continue;
        }

        // Non-compliant hash found (plaintext dummy, legacy MD5/SHA, or empty)
        if (empty($hash)) {
            // Empty password hash: assign secure randomized disabled hash
            $newHash = User::hashPassword(bin2hex(random_bytes(32)));
            $up = $db->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
            $up->execute(['hash' => $newHash, 'id' => $userId]);
            $emptyFixed++;
            echo "  [FIXED EMPTY] User #{$userId} ({$user['email']}) -> Secured with randomized disabled hash.\n";
        } else {
            // Plaintext or dummy test string (e.g. 'hash', 'pass', 'hash123')
            // Safely migrate by hashing the existing value with target algorithm
            $newHash = User::hashPassword($hash);
            $up = $db->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
            $up->execute(['hash' => $newHash, 'id' => $userId]);
            $migrated++;
            echo "  [MIGRATED] User #{$userId} ({$user['email']}) -> Hashed legacy plaintext '{$hash}' to {$targetAlgoName}.\n";
        }
    }

    echo "  Summary for {$databaseName}: Total: {$totalUsers}, Argon2id: {$alreadyCompliant}, Bcrypt: {$bcryptLegacy}, Migrated: {$migrated}, Empty Fixed: {$emptyFixed}\n\n";
}

$origDb = defined('DB_NAME') ? DB_NAME : 'nexhire_db';
$db->exec("USE `{$origDb}`");

echo "============================================================\n";
echo " STATUS: 100% OF ALL DATABASE USERS SECURED WITH BCRYPT OR ARGON2ID\n";
echo "============================================================\n";
