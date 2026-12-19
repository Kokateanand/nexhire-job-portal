<?php
declare(strict_types=1);

/**
 * NexHire - Safe APP_KEY Re-Encryption / Rotation Utility
 *
 * Re-encrypts all database columns encrypted with APP_KEY (`enc2:` AES-256-GCM
 * and legacy `enc:` AES-256-CBC settings) from an old key to a new key inside a
 * single transaction with round-trip verification before commit.
 *
 * Usage (prefer env vars to keep secrets out of shell history):
 *   OLD_APP_KEY=<64hex> NEW_APP_KEY=<64hex> php scripts/rotate_app_key.php
 * Or via flags:
 *   php scripts/rotate_app_key.php --old-key=<old> --new-key=<new> [--dry-run]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$opts = getopt('', ['old-key::', 'new-key::', 'dry-run']);
$oldKey = trim((string)($opts['old-key'] ?? getenv('OLD_APP_KEY') ?: ''));
$newKey = trim((string)($opts['new-key'] ?? getenv('NEW_APP_KEY') ?: ''));
$dryRun = array_key_exists('dry-run', $opts);

if (strlen($oldKey) < 32 || strlen($newKey) < 32) {
    fwrite(STDERR, "ERROR: Both OLD_APP_KEY and NEW_APP_KEY must be at least 32 characters.\n");
    exit(1);
}
if (hash_equals($oldKey, $newKey)) {
    fwrite(STDERR, "ERROR: New key matches old key; nothing to rotate.\n");
    exit(1);
}
if (!function_exists('openssl_encrypt') || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
    fwrite(STDERR, "ERROR: OpenSSL AES-256-GCM support is required.\n");
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/app/Config/constants.php';
require_once $root . '/app/Config/database.php';

$db = function_exists('getMigrationDB') ? getMigrationDB() : getDB();

$targets = [
    ['table' => 'users',         'column' => 'two_factor_secret', 'aad' => 'users.two_factor_secret'],
    ['table' => 'companies',     'column' => 'gstin',             'aad' => 'companies.gstin'],
    ['table' => 'companies',     'column' => 'pan',               'aad' => 'companies.pan'],
    ['table' => 'companies',     'column' => 'cin',               'aad' => 'companies.cin'],
    ['table' => 'companies',     'column' => 'kyc_document_hash', 'aad' => 'companies.kyc_document_hash'],
    ['table' => 'site_settings', 'column' => 'setting_value',     'aad' => 'setting'],
];

$counts = ['scanned' => 0, 'rotated' => 0, 'legacy_upgraded' => 0];

$db->beginTransaction();
try {
    foreach ($targets as $spec) {
        $tbl = $spec['table'];
        $col = $spec['column'];
        $aad = $spec['aad'];

        $hasCol = $db->prepare("
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
            LIMIT 1
        ");
        $hasCol->execute([$tbl, $col]);
        $exists = (bool)$hasCol->fetchColumn();
        $hasCol->closeCursor();
        if (!$exists) {
            continue;
        }

        $rows = $db->query("SELECT id, `{$col}` AS val FROM `{$tbl}` WHERE `{$col}` LIKE 'enc2:%' OR `{$col}` LIKE 'enc:%'")->fetchAll(PDO::FETCH_ASSOC);
        $upd = $db->prepare("UPDATE `{$tbl}` SET `{$col}` = ? WHERE id = ?");

        foreach ($rows as $row) {
            $counts['scanned']++;
            $stored = (string)$row['val'];

            if (str_starts_with($stored, 'enc2:')) {
                $plaintext = decryptEnc2($stored, $oldKey, $aad);
            } else {
                $plaintext = decryptLegacyEnc($stored, $oldKey);
                $counts['legacy_upgraded']++;
            }

            $reencrypted = encryptEnc2($plaintext, $newKey, $aad);
            // Round-trip proof before persisting
            $verified = decryptEnc2($reencrypted, $newKey, $aad);
            if (!hash_equals($plaintext, $verified)) {
                throw new RuntimeException("Verification failed for {$tbl}.{$col} row #{$row['id']}");
            }

            if (!$dryRun) {
                $upd->execute([$reencrypted, (int)$row['id']]);
            }
            $counts['rotated']++;
        }
    }

    if ($dryRun) {
        $db->rollBack();
        echo "DRY-RUN COMPLETE (no changes written): " . json_encode($counts) . "\n";
    } else {
        $db->commit();
        echo "KEY ROTATION COMMITTED: " . json_encode($counts) . "\n";
        echo "NEXT STEP: Update APP_KEY in .env to your new key immediately and clear writable/cache/.\n";
    }
} catch (\Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, "KEY ROTATION FAILED (rolled back safely): " . $e->getMessage() . "\n");
    exit(1);
}

function encryptEnc2(string $plaintext, string $appKey, string $aad): string {
    $subkey = hash_hkdf('sha256', $appKey, 32, 'nexhire:aes256gcm:' . $aad, '');
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $subkey, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
    if ($cipher === false || strlen($tag) !== 16) {
        throw new RuntimeException("AES-256-GCM encryption failed for {$aad}.");
    }
    return 'enc2:' . base64_encode($iv . $tag . $cipher);
}

function decryptEnc2(string $stored, string $appKey, string $aad): string {
    $raw = base64_decode(substr($stored, 5), true);
    if ($raw === false || strlen($raw) < 28) {
        throw new RuntimeException("Malformed enc2 payload for {$aad}.");
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $subkey = hash_hkdf('sha256', $appKey, 32, 'nexhire:aes256gcm:' . $aad, '');
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', $subkey, OPENSSL_RAW_DATA, $iv, $tag, $aad);
    if ($plain === false) {
        throw new RuntimeException("Decryption failed with supplied OLD_APP_KEY for {$aad}.");
    }
    return $plain;
}

function decryptLegacyEnc(string $stored, string $appKey): string {
    $raw = base64_decode(substr($stored, 4), true);
    if ($raw === false || strlen($raw) <= 16) {
        throw new RuntimeException('Malformed legacy enc payload.');
    }
    $iv = substr($raw, 0, 16);
    $cipher = substr($raw, 16);
    $key = hash('sha256', $appKey, true);
    $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if ($plain === false) {
        throw new RuntimeException('Legacy enc decryption failed with supplied OLD_APP_KEY.');
    }
    return $plain;
}
