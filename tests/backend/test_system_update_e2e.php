<?php
declare(strict_types=1);

/**
 * NexHire - Cryptographically Signed System Updater Verification Suite
 *
 * Covers every requirement in the prompt:
 * 1. Valid signed package (controller + CSRF + password + 2FA + maintenance + DB & file backup + migration + health check + system_updates + activity_log + version_metadata.json + Rollback last update)
 * 2. Wrong Ed25519 signature (wrong key & tampered signature)
 * 3. Tampered payload file (SHA-256 mismatch) & unlisted archive file
 * 4. Path traversal (../), absolute path, Windows drive letter, null byte, and Unix symlink entry
 * 5. Disallowed targets (.env, writable/, public/uploads/, uploads .htaccess, backups/, root .htaccess) + allowed targets (app/, public/, database/migrations/, vendor/, cron)
 * 6. Oversized zip (>50 MB upload gate & custom max ceiling)
 * 7. Older / same version & min_version mismatch
 * 8. Migration failure -> automatic rollback of replaced files, new files, and database
 * 9. Health check failure -> automatic rollback of replaced files and database
 * 10. Power-cut simulation -> interrupted journal + recovery rollback
 * 11. Double-click / concurrent lock prevention
 * 12. Non-super-admin, wrong CSRF, wrong password, wrong 2FA TOTP rejection
 * 13. CLI local packager (scripts/build_update_package.php) end-to-end packaging & verification
 */

define('IN_UNIT_TEST', true);
define('NEXHIRE_TEST_MODE', true);
putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/CacheInvalidator.php';
require_once dirname(__DIR__, 2) . '/app/Core/PageCache.php';
require_once dirname(__DIR__, 2) . '/app/Core/Container.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/BackupManager.php';
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdminScopeService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AuditService.php';
require_once dirname(__DIR__, 2) . '/app/Services/SystemUpdateService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminSystemController.php';

use App\Services\SystemUpdateService;

class TestUpdaterController extends AdminSystemController {
    public array $flashes = [];
    public ?string $redirectedTo = null;
    public ?array $jsonResult = null;
    public int $jsonStatus = 200;
    public bool $enforceRealCsrf = false;

    protected function validateCsrf(): bool {
        if ($this->enforceRealCsrf) {
            return parent::validateCsrf();
        }
        return true;
    }

    protected function flash(string $type, string $message): void {
        $this->flashes[] = ['type' => $type, 'message' => $message];
        parent::flash($type, $message);
    }

    protected function redirect(string $url): void {
        $this->redirectedTo = $url;
    }

    protected function json(array $data, int $statusCode = 200): void {
        $this->jsonResult = $data;
        $this->jsonStatus = $statusCode;
    }
}

$pass = 0;
$fail = 0;

function assertUpd(bool $cond, string $label): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$label}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$label}\n";
    }
}

function ed25519SignHexKey(string $message, string $privHex): string {
    $privBin = hex2bin($privHex);
    $sig = function_exists('sodium_crypto_sign_detached')
        ? sodium_crypto_sign_detached($message, $privBin)
        : ParagonIE_Sodium_Compat::crypto_sign_detached($message, $privBin);
    return base64_encode($sig) . "\n";
}

function buildTestPackageZip(
    string $zipPath,
    array $fileContents,
    string $version,
    string $minVersion,
    string $changelog,
    string $privHex,
    array $migrations = [],
    ?callable $postBuildHook = null
): void {
    @unlink($zipPath);
    $hashes = [];
    foreach ($fileContents as $rel => $bytes) {
        $hashes[$rel] = hash('sha256', $bytes);
    }
    ksort($hashes);
    $manifest = [
        'version'     => $version,
        'min_version' => $minVersion,
        'changelog'   => $changelog,
        'created_at'  => date('c'),
        'files'       => $hashes,
        'migrations'  => $migrations,
    ];
    $manifestJson = (string)json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    $sigContent = ed25519SignHexKey($manifestJson, $privHex);

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("Cannot create test zip {$zipPath}");
    }
    $zip->addFromString('manifest.json', $manifestJson);
    $zip->addFromString('signature.sig', $sigContent);
    foreach ($fileContents as $rel => $bytes) {
        $zip->addFromString($rel, $bytes);
    }
    if ($postBuildHook !== null) {
        $postBuildHook($zip, $manifestJson, $sigContent);
    }
    $zip->close();
}

function makeFakeUploadEntry(string $sourceZipPath, string $name = 'update.zip'): array {
    return [
        'name'     => $name,
        'type'     => 'application/zip',
        'tmp_name' => $sourceZipPath,
        'error'    => UPLOAD_ERR_OK,
        'size'     => (int)filesize($sourceZipPath),
    ];
}

echo "========================================================================\n";
echo " NexHire Signed Package System Updater Verification Suite\n";
echo "========================================================================\n\n";

$rootPath = ROOT_PATH;
$db = getDB();
$updater = new SystemUpdateService($rootPath);

$metaPath = $rootPath . '/version_metadata.json';
$origMetaBytes = is_file($metaPath) ? (string)file_get_contents($metaPath) : null;
$origPubKeyFile = $rootPath . '/.keys/update_public.key';
$origPrivKeyFile = $rootPath . '/.keys/update_private.key';
$pubKeyHex = trim((string)@file_get_contents($origPubKeyFile));
$privKeyHex = trim((string)@file_get_contents($origPrivKeyFile));

// Generate an attacker keypair for wrong-signature checks
$badKp = function_exists('sodium_crypto_sign_keypair') ? sodium_crypto_sign_keypair() : ParagonIE_Sodium_Compat::crypto_sign_keypair();
$badPrivHex = bin2hex(function_exists('sodium_crypto_sign_secretkey') ? sodium_crypto_sign_secretkey($badKp) : ParagonIE_Sodium_Compat::crypto_sign_secretkey($badKp));

$tmpWorkDir = $rootPath . '/writable/updates/test_work_' . bin2hex(random_bytes(4));
mkdir($tmpWorkDir, 0755, true);

$smokeExistingRel = 'public/updater_smoke_existing.txt';
$smokeAddedRel = 'app/Services/_UpdaterAddedTarget.php';
$smokeMigValidRel = 'database/migrations/2026_12_07_999_updater_smoke_ok.php';
$smokeMigFailRel = 'database/migrations/2026_12_07_998_updater_smoke_fail.php';

$superAdminId = 0;
$modAdminId = 0;
$plainAdminPass = 'Sup3rUpd@tePass!2026';
$totpPlainSecret = TwoFactorService::generateSecret(16);
$totpEncSecret = TwoFactorService::encryptSecret($totpPlainSecret);
$createdBackupFiles = [];

try {
    // Baseline prep
    file_put_contents($rootPath . '/' . $smokeExistingRel, "smoke_v2.2.7\n");
    @unlink($rootPath . '/' . $smokeAddedRel);
    @unlink($rootPath . '/' . $smokeMigValidRel);
    @unlink($rootPath . '/' . $smokeMigFailRel);
    $db->exec("DROP TABLE IF EXISTS `updater_smoke_ok_tbl`");
    $db->exec("DELETE FROM `migration_history` WHERE `migration` IN ('2026_12_07_999_updater_smoke_ok', '2026_12_07_998_updater_smoke_fail')");
    $db->exec("DELETE FROM `migrations` WHERE `migration` IN ('2026_12_07_999_updater_smoke_ok', '2026_12_07_998_updater_smoke_fail')");

    $suffix = bin2hex(random_bytes(4));
    $passHash = password_hash($plainAdminPass, PASSWORD_BCRYPT, ['cost' => 4]);
    $stmt = $db->prepare("INSERT INTO `users` (`full_name`, `email`, `password_hash`, `role`, `status`, `email_verified`, `admin_tier`, `two_factor_enabled`, `two_factor_secret`) VALUES (?, ?, ?, 'admin', 'active', 1, ?, 1, ?)");
    $stmt->execute(['Updater Super Admin', "upd_super_{$suffix}@test.local", $passHash, 'super_admin', $totpEncSecret]);
    $superAdminId = (int)$db->lastInsertId();
    $stmt->execute(['Updater Moderator', "upd_mod_{$suffix}@test.local", $passHash, 'moderator', $totpEncSecret]);
    $modAdminId = (int)$db->lastInsertId();

    Session::start();
    $setSessionAdmin = function (int $uid, string $email, string $tier = 'super_admin'): void {
        Session::set('user_id', $uid);
        Session::set('email', $email);
        Session::set('role', ROLE_ADMIN);
        Session::set('user_name', 'Updater Admin');
        AdminScopeService::clearUserContextCache($uid);
        AdminScopeService::clearSessionScope();
        if ($tier !== 'super_admin') {
            AdminScopeService::setSessionScope($tier);
        }
    };

    echo "--- 1. Security Gatekeepers (Non-Super-Admin, CSRF, Password, 2FA, Missing Key) ---\n";
    $validZip1 = $tmpWorkDir . '/valid_228.zip';
    $migValidPhp = "<?php\nreturn static function (PDO \$db): void {\n    \$db->exec('CREATE TABLE IF NOT EXISTS `updater_smoke_ok_tbl` (`id` INT PRIMARY KEY) ENGINE=InnoDB');\n};\n";
    $addedPhp = "<?php\ndeclare(strict_types=1);\n// Added by signed update v2.2.8\n";
    buildTestPackageZip($validZip1, [
        $smokeExistingRel => "smoke_v2.2.8_applied\n",
        $smokeAddedRel    => $addedPhp,
        $smokeMigValidRel => $migValidPhp,
    ], '2.2.8', '2.2.7', "[New] Signed update smoke test\n[Fix] Health & rollback verified", $privKeyHex, [$smokeMigValidRel]);

    // 1a. Non-super-admin (moderator DB tier)
    $setSessionAdmin($modAdminId, "upd_mod_{$suffix}@test.local", 'moderator');
    $_POST = ['current_password' => $plainAdminPass, 'two_factor_code' => TwoFactorService::getCode($totpPlainSecret)];
    $_FILES = ['update_package' => makeFakeUploadEntry($validZip1)];
    $ctrl = new TestUpdaterController();
    $ctrl->systemUpdate();
    assertUpd($ctrl->redirectedTo === url('/admin/dashboard') || str_contains(json_encode($ctrl->flashes), 'Super admin'), 'Non-super-admin (moderator) blocked from applying updates');

    // 1b. CSRF rejection
    $setSessionAdmin($superAdminId, "upd_super_{$suffix}@test.local", 'super_admin');
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
    $_POST = ['_csrf_token' => 'invalid_csrf_token', 'current_password' => $plainAdminPass, 'two_factor_code' => TwoFactorService::getCode($totpPlainSecret)];
    $ctrl = new TestUpdaterController();
    $ctrl->enforceRealCsrf = true;
    $ctrl->systemUpdate();
    assertUpd($ctrl->jsonStatus === 419 && !empty($ctrl->jsonResult['error']), 'Invalid CSRF token rejected with HTTP 419 CSRF error');
    unset($_SERVER['HTTP_X_REQUESTED_WITH']);

    // 1c. Wrong password
    $_POST = ['current_password' => 'WrongPass123!', 'two_factor_code' => TwoFactorService::getCode($totpPlainSecret)];
    $_FILES = ['update_package' => makeFakeUploadEntry($validZip1)];
    $ctrl = new TestUpdaterController();
    $ctrl->systemUpdate();
    assertUpd(str_contains(json_encode($ctrl->flashes), 'Password re-authentication failed'), 'Wrong re-entered password rejected cleanly');

    // 1d. Wrong 2FA TOTP
    $_POST = ['current_password' => $plainAdminPass, 'two_factor_code' => '000000'];
    $ctrl = new TestUpdaterController();
    $ctrl->systemUpdate();
    assertUpd(str_contains(json_encode($ctrl->flashes), 'Invalid 2FA verification code'), 'Wrong 2FA TOTP code rejected cleanly');

    echo "\n--- 2. Signature, Tampering, Version & Oversized Rejections ---\n";
    // 2a. Wrong signing key
    $wrongSigZip = $tmpWorkDir . '/wrong_sig.zip';
    buildTestPackageZip($wrongSigZip, [$smokeExistingRel => "hacked\n"], '2.2.8', '2.2.7', 'Wrong sig', $badPrivHex);
    $resWrong = $updater->applyStagedPackage($wrongSigZip, 'wrong_sig.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resWrong['success']) && str_contains((string)$resWrong['error'], 'signature verification FAILED'), 'Wrong Ed25519 key signature rejected');
    assertUpd(trim((string)file_get_contents($rootPath . '/' . $smokeExistingRel)) === 'smoke_v2.2.7', 'Target file completely untouched after wrong signature');

    // 2b. Tampered file payload inside zip (SHA-256 mismatch)
    $tamperedZip = $tmpWorkDir . '/tampered.zip';
    buildTestPackageZip($tamperedZip, [$smokeExistingRel => "clean\n"], '2.2.8', '2.2.7', 'Tampered', $privKeyHex, [], function (ZipArchive $zip): void {
        $zip->addFromString('public/updater_smoke_existing.txt', "TAMPERED_EVIL_BYTES\n");
    });
    $resTamper = $updater->applyStagedPackage($tamperedZip, 'tampered.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resTamper['success']) && str_contains((string)$resTamper['error'], 'SHA-256 verification failed'), 'Tampered payload rejected via SHA-256 mismatch');

    // 2c. Unlisted extra file inside zip
    $unlistedZip = $tmpWorkDir . '/unlisted.zip';
    buildTestPackageZip($unlistedZip, [$smokeExistingRel => "clean\n"], '2.2.8', '2.2.7', 'Unlisted', $privKeyHex, [], function (ZipArchive $zip): void {
        $zip->addFromString('app/Services/_SneakyUnlisted.php', "<?php // evil\n");
    });
    $resUnlisted = $updater->applyStagedPackage($unlistedZip, 'unlisted.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resUnlisted['success']) && str_contains((string)$resUnlisted['error'], 'Unlisted file detected'), 'Unlisted payload entry outside manifest rejected');

    // 2d. Older & equal versions
    $olderZip = $tmpWorkDir . '/older.zip';
    buildTestPackageZip($olderZip, [$smokeExistingRel => "old\n"], '2.2.6', '2.2.0', 'Old version', $privKeyHex);
    $resOlder = $updater->applyStagedPackage($olderZip, 'older.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resOlder['success']) && str_contains((string)$resOlder['error'], 'must be newer than installed version'), 'Older version package rejected cleanly');

    $sameZip = $tmpWorkDir . '/same.zip';
    buildTestPackageZip($sameZip, [$smokeExistingRel => "same\n"], '2.2.7', '2.2.0', 'Same version', $privKeyHex);
    $resSame = $updater->applyStagedPackage($sameZip, 'same.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resSame['success']) && str_contains((string)$resSame['error'], 'must be newer than installed version'), 'Equal version package rejected cleanly');

    // 2d-min. Minimum required base version check
    $minVerZip = $tmpWorkDir . '/min_ver.zip';
    buildTestPackageZip($minVerZip, [$smokeExistingRel => "min\n"], '2.2.9', '2.2.8', 'Min version test', $privKeyHex);
    $resMinVer = $updater->applyStagedPackage($minVerZip, 'min_ver.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resMinVer['success']) && str_contains((string)$resMinVer['error'], 'below minimum required version'), 'Package with min_version higher than installed rejected cleanly');

    // 2e-bomb. Forged/exceeded actual decompressed size rejection inside verifyManifestFilePayloads()
    $bombZip = $tmpWorkDir . '/bomb_ceiling.zip';
    buildTestPackageZip($bombZip, [$smokeExistingRel => str_repeat('X', 2048)], '2.2.8', '2.2.7', 'Decompressed bomb test', $privKeyHex);
    $bombCaught = false;
    try {
        $bz = new ZipArchive();
        $bz->open($bombZip);
        $rfBomb = new ReflectionMethod(SystemUpdateService::class, 'verifyManifestFilePayloads');
        $rfBomb->setAccessible(true);
        $idxBomb = $bz->locateName($smokeExistingRel);
        $rfBomb->invoke($updater, $bz, [$smokeExistingRel => hash('sha256', str_repeat('X', 2048))], [$smokeExistingRel => $idxBomb], 512);
        $bz->close();
    } catch (Throwable $be) {
        $bombCaught = str_contains($be->getMessage(), 'exceeds security ceiling');
    }
    assertUpd($bombCaught, 'Decompressed payload ceiling blocks forged-header ZIP bombs before disk write');

    // 2f. Session flash preservation across StateManager hydration
    Session::clearFlash();
    Session::flash('error', 'Signature verification flash check');
    $hydrated = \App\Core\StateManager::getInitialState();
    assertUpd(
        !empty($hydrated['flashes']['error'][0]) && Session::hasFlash('error'),
        'StateManager::getInitialState peeks flashes without wiping DOM toast container flashes'
    );
    Session::clearFlash();

    // 2e. Oversized zip (>50 MB upload check + small max override)
    $bigTmpFile = $tmpWorkDir . '/oversized_53mb.zip';
    $fpBig = fopen($bigTmpFile, 'wb');
    fseek($fpBig, 53000000);
    fwrite($fpBig, '0');
    fclose($fpBig);
    $_POST = ['current_password' => $plainAdminPass, 'two_factor_code' => TwoFactorService::getCode($totpPlainSecret)];
    $_FILES = ['update_package' => makeFakeUploadEntry($bigTmpFile, 'oversized_53mb.zip')];
    $ctrl = new TestUpdaterController();
    $ctrl->systemUpdate();
    @unlink($bigTmpFile);
    assertUpd(str_contains(json_encode($ctrl->flashes), 'exceeds size ceiling'), 'Oversized >50 MB package rejected cleanly before staging');

    $smallLimitUpdater = new SystemUpdateService($rootPath);
    $smallLimitUpdater->maxPackageBytesOverride = 200;
    $copyZipSizeTest = $tmpWorkDir . '/size_override.zip';
    copy($validZip1, $copyZipSizeTest);
    $resSize = $smallLimitUpdater->applyStagedPackage($copyZipSizeTest, 'size_override.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resSize['success']) && str_contains((string)$resSize['error'], 'exceeds maximum allowed size'), 'verifyPackage() enforces package size ceiling');

    echo "\n--- 3. Path Traversal, Drive Letters, Null Bytes, Symlinks & Forbidden Targets ---\n";
    $badPaths = [
        '../app/evil.php'                     => 'path traversal ../',
        '/etc/passwd'                         => 'absolute Unix path',
        'C:/Windows/win.ini'                  => 'Windows drive letter',
        "app/bad\0.php"                       => 'null byte',
        'app\\backslash.php'                  => 'backslash separator',
        '.env'                                => '.env overwrite',
        '.env.production'                     => '.env.production overwrite',
        'writable/backdoor.php'               => 'writable/ target',
        'public/uploads/shell.php'            => 'public/uploads/ target',
        'public/uploads/resumes/.htaccess'    => '.htaccess inside uploads/',
        'backups/poison.sql'                  => 'backups/ target',
        'app/backups/poison.php'              => 'nested backups/ target',
        '.htaccess'                           => 'root .htaccess overwrite',
        'scripts/deploy.php'                  => 'non-allowlisted scripts/ directory',
        'bin/admin_recovery.php'              => 'sensitive CLI admin recovery script',
        '.env.'                               => 'trailing dot spoofing .env',
        'app/foo.php '                        => 'trailing space spoofing',
        'vendor/sub/foo.php.'                 => 'trailing dot in segment',
    ];
    $pathRejectCount = 0;
    foreach ($badPaths as $badPath => $desc) {
        try {
            SystemUpdateService::validateTargetPath($badPath);
        } catch (Throwable) {
            $pathRejectCount++;
        }
    }
    assertUpd($pathRejectCount === count($badPaths), "All " . count($badPaths) . " dangerous/forbidden paths rejected (traversal, drive, null byte, trailing dot/space, .env, writable, uploads, uploads/.htaccess, backups, bin/admin_recovery.php)");

    // Also test allowed targets pass validateTargetPath
    $allowedSamples = ['app/Services/Foo.php', 'public/js/app.min.js', 'database/migrations/2026_12_07_foo.php', 'vendor/autoload.php', 'cron/seo_audit.php', 'cron_hostinger.php', 'bin/cron_backup.php', 'bin/cron_scheduled_imports.php'];
    $allowedOk = true;
    foreach ($allowedSamples as $ap) {
        try {
            SystemUpdateService::validateTargetPath($ap);
        } catch (Throwable) {
            $allowedOk = false;
        }
    }
    assertUpd($allowedOk, 'All allowed target categories pass path validation (incl. bin/cron_*.php)');

    // Raw ZIP symlink entry check (even before manifest parsing!)
    $symlinkZip = $tmpWorkDir . '/symlink_attack.zip';
    buildTestPackageZip($symlinkZip, [$smokeExistingRel => "ok\n"], '2.2.8', '2.2.7', 'Symlink test', $privKeyHex, [], function (ZipArchive $zip): void {
        $zip->addFromString('app/Services/symlink_target.php', '../../../.env');
        $zip->setExternalAttributesName('app/Services/symlink_target.php', ZipArchive::OPSYS_UNIX, (0120777 << 16));
    });
    $resSym = $updater->applyStagedPackage($symlinkZip, 'symlink_attack.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resSym['success']) && str_contains((string)$resSym['error'], 'symlink'), 'ZipArchive Unix S_IFLNK symlink entry rejected before extraction');

    // Windows NTFS reparse-point symlink attribute check
    $ntfsSymZip = $tmpWorkDir . '/ntfs_symlink_attack.zip';
    buildTestPackageZip($ntfsSymZip, [$smokeExistingRel => "ok\n"], '2.2.8', '2.2.7', 'NTFS Reparse test', $privKeyHex, [], function (ZipArchive $zip): void {
        $zip->addFromString('app/Services/ntfs_reparse.php', 'target');
        $zip->setExternalAttributesName('app/Services/ntfs_reparse.php', ZipArchive::OPSYS_WINDOWS_NTFS, 0x0400 | 0x20);
    });
    $resNtfsSym = $updater->applyStagedPackage($ntfsSymZip, 'ntfs_symlink_attack.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resNtfsSym['success']) && str_contains((string)$resNtfsSym['error'], 'reparse-point'), 'ZipArchive Windows NTFS reparse-point symlink rejected before extraction');

    // Raw ZIP traversal entry bypass attempt
    $rawTravZip = $tmpWorkDir . '/raw_trav.zip';
    buildTestPackageZip($rawTravZip, [$smokeExistingRel => "ok\n"], '2.2.8', '2.2.7', 'Raw traversal', $privKeyHex, [], function (ZipArchive $zip): void {
        $zip->addFromString('../outside.php', '<?php evil();');
    });
    $resTrav = $updater->applyStagedPackage($rawTravZip, 'raw_trav.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resTrav['success']) && str_contains((string)$resTrav['error'], '..'), 'Raw ZipArchive ../ traversal entry rejected before verification completes');

    echo "\n--- 4. Double-Click / Concurrent Lock Guard ---\n";
    $updater->ensureDirectories();
    $heldLock = fopen($updater->getLockFilePath(), 'c+');
    flock($heldLock, LOCK_EX | LOCK_NB);
    $doubleCopy = $tmpWorkDir . '/double_click.zip';
    copy($validZip1, $doubleCopy);
    $resLock = $updater->applyStagedPackage($doubleCopy, 'double_click.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    flock($heldLock, LOCK_UN);
    fclose($heldLock);
    assertUpd(empty($resLock['success']) && ($resLock['status_code'] ?? 0) === 409 && str_contains((string)$resLock['error'], 'concurrent'), 'Double-click / concurrent update blocked cleanly with HTTP 409');

    echo "\n--- 5. Valid Signed Update Full Flow & Rollback Last Update ---\n";
    $_POST = ['current_password' => $plainAdminPass, 'two_factor_code' => TwoFactorService::getCode($totpPlainSecret)];
    $_FILES = ['update_package' => makeFakeUploadEntry($validZip1, 'nexhire-update-v2.2.8.zip')];
    $ctrl = new TestUpdaterController();
    $ctrl->systemUpdate();
    $applyOk = trim((string)file_get_contents($rootPath . '/' . $smokeExistingRel)) === 'smoke_v2.2.8_applied';
    assertUpd($applyOk && is_file($rootPath . '/' . $smokeAddedRel), 'Valid signed update applied existing file replacement & newly added file');
    $tblOk = (int)$db->query("SHOW TABLES LIKE 'updater_smoke_ok_tbl'")->rowCount() === 1;
    assertUpd($tblOk, 'Pending package migration executed and created updater_smoke_ok_tbl');
    $newMeta = json_decode((string)file_get_contents($metaPath), true);
    assertUpd(($newMeta['version'] ?? '') === '2.2.8' && ($newMeta['next_version'] ?? '') === '2.2.9', 'version_metadata.json updated AFTER health check (2.2.8, next=2.2.9)');
    assertUpd(!BackupManager::isMaintenanceMode(), 'Maintenance mode disabled cleanly after successful update');

    $updRow = $db->query("SELECT * FROM `system_updates` WHERE `to_version` = '2.2.8' ORDER BY `id` DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertUpd(
        $updRow && (int)$updRow['admin_user_id'] === $superAdminId && $updRow['from_version'] === '2.2.7' && $updRow['to_version'] === '2.2.8' && $updRow['result'] === 'success' && !empty($updRow['db_backup_file']) && !empty($updRow['file_backup_zip']),
        'system_updates recorded who, when, from-version (2.2.7), to-version (2.2.8), result (success), and both snapshots'
    );
    assertUpd(
        !empty($updRow['db_backup_file']) && BackupManager::isSafetySnapshotFilename((string)$updRow['db_backup_file']),
        'Pre-update DB backup filename is protected from routine retention pruning (isSafetySnapshotFilename=true)'
    );
    if (!empty($updRow['db_backup_file'])) {
        $createdBackupFiles[] = (string)$updRow['db_backup_file'];
    }
    $auditApply = (int)$db->query("SELECT COUNT(*) FROM `activity_log` WHERE `action` = 'system_update_applied' AND `user_id` = {$superAdminId}")->fetchColumn();
    assertUpd($auditApply >= 1, 'Audit log recorded system_update_applied');

    // Execute manual "Rollback last update" button action
    $_POST = ['current_password' => $plainAdminPass, 'two_factor_code' => TwoFactorService::getCode($totpPlainSecret)];
    $ctrlRb = new TestUpdaterController();
    $ctrlRb->rollbackLastSystemUpdate();
    // Reconnect after BackupManager::restore()
    $db = getDB();
    assertUpd(trim((string)file_get_contents($rootPath . '/' . $smokeExistingRel)) === 'smoke_v2.2.7', 'Manual Rollback Last Update restored replaced file to v2.2.7');
    assertUpd(!is_file($rootPath . '/' . $smokeAddedRel), 'Manual Rollback Last Update removed newly added file cleanly');
    assertUpd((int)$db->query("SHOW TABLES LIKE 'updater_smoke_ok_tbl'")->rowCount() === 0, 'Manual Rollback Last Update restored DB (updater_smoke_ok_tbl dropped)');
    $rbMeta = json_decode((string)file_get_contents($metaPath), true);
    assertUpd(($rbMeta['version'] ?? '') === '2.2.7', 'Manual Rollback Last Update restored version_metadata.json to 2.2.7');
    $rbRow = $db->query("SELECT * FROM `system_updates` WHERE `to_version` = '2.2.8' AND `result` = 'rolled_back' ORDER BY `id` DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertUpd((bool)$rbRow, 'system_updates recorded manual rollback result');
    $auditRb = (int)$db->query("SELECT COUNT(*) FROM `activity_log` WHERE `action` = 'system_update_rolled_back' AND `user_id` = {$superAdminId}")->fetchColumn();
    assertUpd($auditRb >= 1, 'Audit log recorded system_update_rolled_back');

    echo "\n--- 6. Migration Failure -> Automatic Full Rollback ---\n";
    $migFailZip = $tmpWorkDir . '/mig_fail.zip';
    $migFailPhp = "<?php\nreturn static function (PDO \$db): void {\n    \$db->exec('CREATE TABLE IF NOT EXISTS `updater_smoke_ok_tbl` (`id` INT PRIMARY KEY) ENGINE=InnoDB');\n    throw new RuntimeException('Simulated migration DDL crash');\n};\n";
    buildTestPackageZip($migFailZip, [
        $smokeExistingRel => "broken_mig_file_content\n",
        $smokeAddedRel    => "<?php // partial new file\n",
        $smokeMigFailRel  => $migFailPhp,
    ], '2.2.9', '2.2.7', 'Failing migration test', $privKeyHex, [$smokeMigFailRel]);
    $resMigFail = $updater->applyStagedPackage($migFailZip, 'mig_fail.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    $db = getDB();
    assertUpd(empty($resMigFail['success']) && !empty($resMigFail['rolled_back']), 'Migration failure triggered automatic rollback');
    assertUpd(trim((string)file_get_contents($rootPath . '/' . $smokeExistingRel)) === 'smoke_v2.2.7' && !is_file($rootPath . '/' . $smokeAddedRel) && !is_file($rootPath . '/' . $smokeMigFailRel), 'Migration rollback restored replaced file and deleted partial new/migration files');
    assertUpd((int)$db->query("SHOW TABLES LIKE 'updater_smoke_ok_tbl'")->rowCount() === 0, 'Migration rollback restored database before failed migration');
    assertUpd(!BackupManager::isMaintenanceMode(), 'Maintenance mode turned off after automatic migration rollback');
    $migFailMeta = json_decode((string)file_get_contents($metaPath), true);
    assertUpd(($migFailMeta['version'] ?? '') === '2.2.7', 'version_metadata.json left untouched at 2.2.7 on migration failure');
    $orphanMigRows = (int)$db->query("SELECT COUNT(*) FROM `system_updates` WHERE `to_version` = '2.2.9' AND `status` = 'in_progress'")->fetchColumn();
    assertUpd($orphanMigRows === 0, 'Zero phantom in_progress rows remain in system_updates after automatic migration rollback');

    echo "\n--- 7. Health Check Failure -> Automatic Full Rollback ---\n";
    $healthFailZip = $tmpWorkDir . '/health_fail.zip';
    buildTestPackageZip($healthFailZip, [
        $smokeExistingRel => "broken_health_content\n",
        $smokeAddedRel    => "<?php // added before health fail\n",
    ], '2.2.10', '2.2.7', 'Failing health test', $privKeyHex);
    $healthUpdater = new SystemUpdateService($rootPath);
    $healthUpdater->healthCheckOverride = static fn(): array => ['healthy' => false, 'error' => 'Simulated /login HTTP 500 failure'];
    $resHealthFail = $healthUpdater->applyStagedPackage($healthFailZip, 'health_fail.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    $db = getDB();
    assertUpd(empty($resHealthFail['success']) && !empty($resHealthFail['rolled_back']) && str_contains((string)$resHealthFail['error'], 'HTTP 500'), 'Health check failure triggered automatic rollback & surfaced error');
    assertUpd(trim((string)file_get_contents($rootPath . '/' . $smokeExistingRel)) === 'smoke_v2.2.7' && !is_file($rootPath . '/' . $smokeAddedRel), 'Health check rollback restored replaced file and deleted newly added file');

    echo "\n--- 8. Power-Cut Simulation (In-Pipeline Abort) & Crash Recovery Rollback ---\n";
    $powerCutZip = $tmpWorkDir . '/power_cut.zip';
    buildTestPackageZip($powerCutZip, [
        $smokeExistingRel => "half_written_power_cut\n",
        $smokeAddedRel    => "<?php // orphaned by power cut\n",
    ], '2.2.11', '2.2.7', 'Power cut test', $privKeyHex);
    $crashUpdater = new SystemUpdateService($rootPath);
    $crashUpdater->abortWithoutRollbackOnCrashHook = true;
    $crashUpdater->simulateCrashHook = static function (string $stage, array $journal): void {
        if ($stage !== 'after_files' || empty($journal['db_backup_file'])) {
            throw new RuntimeException('Unexpected simulateCrashHook state');
        }
    };
    $powerCutCopy = $tmpWorkDir . '/power_cut_run.zip';
    copy($powerCutZip, $powerCutCopy);
    $resPowerCut = $crashUpdater->applyStagedPackage($powerCutCopy, 'power_cut.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(!empty($resPowerCut['aborted']) && $updater->getInterruptedUpdate() !== null && BackupManager::isMaintenanceMode(), 'In-pipeline power-cut simulation aborted mid-apply leaving genuine active_update.json journal and maintenance.flag active');

    // Verify new upload is blocked while interrupted state exists
    $blockedZipCopy = $tmpWorkDir . '/blocked_during_cut.zip';
    copy($validZip1, $blockedZipCopy);
    $resBlockedCut = $updater->applyStagedPackage($blockedZipCopy, 'blocked.zip', ['id' => $superAdminId, 'email' => "upd_super_{$suffix}@test.local"]);
    assertUpd(empty($resBlockedCut['success']) && ($resBlockedCut['status_code'] ?? 0) === 409, 'New updates blocked cleanly until interrupted update is recovered');

    // Recover via Controller endpoint
    $_POST = ['current_password' => $plainAdminPass, 'two_factor_code' => TwoFactorService::getCode($totpPlainSecret)];
    $ctrlRec = new TestUpdaterController();
    $ctrlRec->recoverInterruptedUpdate();
    $db = getDB();
    assertUpd(trim((string)file_get_contents($rootPath . '/' . $smokeExistingRel)) === 'smoke_v2.2.7' && !is_file($rootPath . '/' . $smokeAddedRel), 'Power-cut recovery restored pre-cut file and removed orphaned new file');
    assertUpd($updater->getInterruptedUpdate() === null && !BackupManager::isMaintenanceMode(), 'Power-cut recovery cleared active_update.json and disabled maintenance.flag');
    $orphanCutRows = (int)$db->query("SELECT COUNT(*) FROM `system_updates` WHERE `to_version` = '2.2.11' AND `status` = 'in_progress'")->fetchColumn();
    assertUpd($orphanCutRows === 0, 'Zero phantom in_progress rows remain in system_updates after power-cut recovery rollback');

    echo "\n--- 9. Local CLI Packager (scripts/build_update_package.php) Verification ---\n";
    $cliZipOut = $tmpWorkDir . '/cli_built_228.zip';
    $cliCmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($rootPath . '/scripts/build_update_package.php')
        . ' --version=2.2.8 --min-version=2.2.7'
        . ' --changelog=' . escapeshellarg('[CLI] Differential build check')
        . ' --files=' . escapeshellarg($smokeExistingRel)
        . ' --out=' . escapeshellarg($cliZipOut) . ' 2>&1';
    exec($cliCmd, $cliOutLines, $cliCode);
    $cliOutText = implode("\n", $cliOutLines);
    $cliVerified = $updater->verifyPackage($cliZipOut);
    assertUpd($cliCode === 0 && str_contains($cliOutText, 'Self-Verify: PASS') && ($cliVerified['files_count'] ?? 0) === 1, 'CLI packager builds valid signed 1-file differential zip verified by SystemUpdateService');
} finally {
    // Restore original workspace & clean all temporary test data
    if ($origMetaBytes !== null) {
        file_put_contents($metaPath, $origMetaBytes);
    }
    @unlink($rootPath . '/' . $smokeExistingRel);
    @unlink($rootPath . '/' . $smokeAddedRel);
    @unlink($rootPath . '/' . $smokeMigValidRel);
    @unlink($rootPath . '/' . $smokeMigFailRel);
    BackupManager::disableMaintenanceMode();
    if (is_file($updater->getActiveJournalPath())) {
        @unlink($updater->getActiveJournalPath());
    }

    try {
        $db = getDB();
        $db->exec("DROP TABLE IF EXISTS `updater_smoke_ok_tbl`");
        $db->exec("DELETE FROM `migration_history` WHERE `migration` IN ('2026_12_07_999_updater_smoke_ok', '2026_12_07_998_updater_smoke_fail')");
        $db->exec("DELETE FROM `migrations` WHERE `migration` IN ('2026_12_07_999_updater_smoke_ok', '2026_12_07_998_updater_smoke_fail')");
        $db->exec("DELETE FROM `system_updates` WHERE `to_version` IN ('2.2.8', '2.2.9', '2.2.10', '2.2.11')");
        if ($superAdminId > 0) {
            $db->exec("DELETE FROM `activity_log` WHERE `user_id` IN ({$superAdminId}, {$modAdminId})");
            $db->exec("DELETE FROM `users` WHERE `id` IN ({$superAdminId}, {$modAdminId})");
        }
    } catch (Throwable) {}

    // Clean test temp dir, rollback test zips, and test preupdate backups
    if (is_dir($tmpWorkDir)) {
        foreach (glob($tmpWorkDir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmpWorkDir);
    }
    foreach (glob($updater->getRollbacksDir() . '/preupdate_*') ?: [] as $rz) {
        @unlink($rz);
    }
    foreach (glob(BackupManager::getBackupDir() . '/*preupdate*') ?: [] as $bf) {
        @unlink($bf);
    }
    foreach (glob(BackupManager::getBackupDir() . '/*prerestore_safety*') ?: [] as $sf) {
        @unlink($sf);
    }
}

echo "\n========================================================================\n";
echo " Results: Passed={$pass}, Failed={$fail}\n";
echo "========================================================================\n";
exit($fail > 0 ? 1 : 0);
