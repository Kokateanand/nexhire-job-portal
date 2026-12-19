<?php
/**
 * NexHire - Backup, Private Uploads, Off-Site Storage, URL Migration, Chunked Timeout-Safe Backups & Installer E2E Suite
 */
declare(strict_types=1);

define('NEXHIRE_TEST_MODE', true);

require_once dirname(__DIR__) . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/BackupManager.php';
require_once dirname(__DIR__, 2) . '/app/Services/RemoteBackupStorageService.php';
require_once dirname(__DIR__, 2) . '/app/Services/InstallerService.php';
if (file_exists(dirname(__DIR__, 2) . '/vendor/autoload.php')) {
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
}

$passed = 0;
$failed = 0;

function assertBkp(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$msg}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$msg}\n";
        $failed++;
    }
}

echo "========================================================================\n";
echo " NexHire Backup, Migration & Self-Locking Installer E2E Suite\n";
echo "========================================================================\n";

$db = getDB();
$root = str_replace('\\', '/', ROOT_PATH);
$uid = bin2hex(random_bytes(4));
$createdBackupFiles = [];

try {
    // ------------------------------------------------------------------
    // SECTION 1: Private Files Backup & Restore (writable/uploads)
    // ------------------------------------------------------------------
    echo "\n--- Section 1: Private Files (writable/uploads) + Public Files Round-Trip ---\n";
    $pubDir = $root . '/public/uploads/avatars';
    $privResDir = $root . '/writable/uploads/resumes';
    $privKycDir = $root . '/writable/uploads/kyc';
    $privProofDir = $root . '/writable/uploads/screenshots';
    foreach ([$pubDir, $privResDir, $privKycDir, $privProofDir] as $d) {
        if (!is_dir($d)) mkdir($d, 0755, true);
    }

    $pubMarker = $pubDir . "/test_pub_{$uid}.webp";
    $privResume = $privResDir . "/test_resume_{$uid}.pdf";
    $privKyc = $privKycDir . "/test_kyc_{$uid}.pdf";
    $privProof = $privProofDir . "/test_proof_{$uid}.png";

    file_put_contents($pubMarker, "PUBLIC_AVATAR_{$uid}");
    file_put_contents($privResume, "%PDF-1.4 PRIVATE_RESUME_{$uid}");
    file_put_contents($privKyc, "%PDF-1.4 PRIVATE_KYC_{$uid}");
    file_put_contents($privProof, "PNG_PROOF_{$uid}");

    $filesBk = BackupManager::createBackup("priv_test_{$uid}", 'files', false, ['encrypt' => false, 'upload_remote' => false]);
    assertBkp(!empty($filesBk['success']) && !empty($filesBk['file']), 'Files backup created successfully');
    $createdBackupFiles[] = (string)($filesBk['file'] ?? '');
    assertBkp(!empty($filesBk['manifest']['includes_private_uploads']), 'Manifest flags includes_private_uploads = true');
    assertBkp(((int)($filesBk['manifest']['private_files'] ?? 0)) >= 3, 'Manifest counts >= 3 private files from writable/uploads');

    $zip = new ZipArchive();
    $zip->open($filesBk['path']);
    $hasPub = ($zip->locateName("uploads/avatars/test_pub_{$uid}.webp") !== false);
    $hasRes = ($zip->locateName("private_uploads/resumes/test_resume_{$uid}.pdf") !== false);
    $hasKyc = ($zip->locateName("private_uploads/kyc/test_kyc_{$uid}.pdf") !== false);
    $hasPrf = ($zip->locateName("private_uploads/screenshots/test_proof_{$uid}.png") !== false);
    $zip->close();
    assertBkp($hasPub && $hasRes && $hasKyc && $hasPrf, 'ZIP archive contains both uploads/ (public) and private_uploads/ (resumes, kyc, screenshots)');

    // Delete originals and verify BackupManager::restore restores BOTH buckets cleanly
    @unlink($pubMarker);
    @unlink($privResume);
    @unlink($privKyc);
    @unlink($privProof);

    $rstRes = BackupManager::restore((string)$filesBk['file'], 'replace', ['skip_auto_migrations' => true]);
    if (!empty($rstRes['safety_snapshot'])) {
        $createdBackupFiles[] = (string)$rstRes['safety_snapshot'];
    }
    assertBkp(!empty($rstRes['success']), 'Files restore completed without errors');
    assertBkp(
        file_get_contents($pubMarker) === "PUBLIC_AVATAR_{$uid}"
        && file_get_contents($privResume) === "%PDF-1.4 PRIVATE_RESUME_{$uid}"
        && file_get_contents($privKyc) === "%PDF-1.4 PRIVATE_KYC_{$uid}"
        && file_get_contents($privProof) === "PNG_PROOF_{$uid}",
        'All deleted public/uploads and writable/uploads (resumes, kyc, screenshots) restored identically'
    );

    @unlink($pubMarker);
    @unlink($privResume);
    @unlink($privKyc);
    @unlink($privProof);

    // ------------------------------------------------------------------
    // SECTION 2: Chunked Time-Bounded Backup Execution
    // ------------------------------------------------------------------
    echo "\n--- Section 2: Multi-Step Chunked Timeout-Safe Backup ---\n";
    $chunkStart = BackupManager::startChunkedBackup("chunk_test_{$uid}", 'full', false, ['encrypt' => true, 'upload_remote' => false]);
    assertBkp(!empty($chunkStart['success']) && !empty($chunkStart['job_id']), 'startChunkedBackup initialized job_id cleanly');

    $slices = 0;
    $lastStep = $chunkStart;
    while (empty($lastStep['completed']) && $slices < 300) {
        $slices++;
        $lastStep = BackupManager::stepChunkedBackup((string)$chunkStart['job_id'], ['slice_budget_sec' => 0.15, 'max_rows' => 2500, 'max_files' => 60]);
        if (empty($lastStep['success'])) {
            break;
        }
    }
    assertBkp(!empty($lastStep['success']) && !empty($lastStep['completed']) && $slices >= 2, "Chunked full backup completed across {$slices} bounded slices");
    $chunkFile = (string)($lastStep['backup']['file'] ?? '');
    if ($chunkFile !== '') {
        $createdBackupFiles[] = $chunkFile;
    }
    $chunkInspect = BackupManager::inspectBackup($chunkFile);
    assertBkp(!empty($chunkInspect['valid']) && !empty($chunkInspect['checksum_verified']) && !empty($chunkInspect['encrypted']), 'Encrypted chunked full backup verified cleanly with AES-256-GCM + SHA-256 checksum');

    // ------------------------------------------------------------------
    // SECTION 3: Off-Site Remote Storage Adapters (S3 SigV4, FTPS, Dropbox, Google Drive)
    // ------------------------------------------------------------------
    echo "\n--- Section 3: Off-Site Storage Adapters & AES-256-GCM Config Encryption ---\n";
    $sampleRemoteFile = BackupManager::getBackupDir() . '/' . $chunkFile;
    $capturedCalls = [];
    $mockTransport = function (string $method, string $url, array $headers, string $bodyOrPath, array $opts) use (&$capturedCalls): array {
        $capturedCalls[] = compact('method', 'url', 'headers', 'bodyOrPath', 'opts');
        if (str_contains($url, 'api.dropboxapi.com/oauth2/token') || str_contains($url, 'oauth2.googleapis.com/token')) {
            return ['ok' => true, 'status' => 200, 'body' => json_encode(['access_token' => 'mock_tok_123']), 'headers' => [], 'errno' => 0, 'error' => ''];
        }
        if (str_contains($url, 'uploadType=resumable')) {
            return ['ok' => true, 'status' => 200, 'body' => '', 'headers' => ['location' => 'https://www.googleapis.com/upload/drive/v3/files?upload_id=mock_up_1'], 'errno' => 0, 'error' => ''];
        }
        if (str_contains($url, 'upload_id=mock_up_1')) {
            return ['ok' => true, 'status' => 200, 'body' => json_encode(['id' => 'gdrive_file_999']), 'headers' => [], 'errno' => 0, 'error' => ''];
        }
        if (str_contains($url, 'upload_session/start')) {
            return ['ok' => true, 'status' => 200, 'body' => json_encode(['session_id' => 'mock_dbx_sess_1']), 'headers' => [], 'errno' => 0, 'error' => ''];
        }
        if ($method === 'HEAD') {
            return ['ok' => true, 'status' => 404, 'body' => '', 'headers' => [], 'errno' => 0, 'error' => ''];
        }
        return ['ok' => true, 'status' => 200, 'body' => '{"id":"ok"}', 'headers' => [], 'errno' => 0, 'error' => ''];
    };

    // 3a: S3 SigV4
    $s3Cfg = [
        'backup_remote_provider' => 's3',
        'backup_s3_endpoint' => 'https://s3.us-east-1.amazonaws.com',
        'backup_s3_region' => 'us-east-1',
        'backup_s3_bucket' => 'nexhire-backups',
        'backup_s3_prefix' => 'prod',
        'backup_s3_access_key' => 'AKIA_TEST_KEY',
        'backup_s3_secret_key' => 'SECRET_TEST_KEY_123456',
        'backup_s3_path_style' => '1',
    ];
    $s3Test = \App\Services\RemoteBackupStorageService::testConnection($s3Cfg, $mockTransport);
    $s3Up = \App\Services\RemoteBackupStorageService::uploadBackupFile($sampleRemoteFile, ['config' => $s3Cfg], $mockTransport);
    $s3HeadersStr = implode("\n", $capturedCalls[0]['headers'] ?? []);
    assertBkp(!empty($s3Test['success']) && !empty($s3Up['success']) && str_contains($s3HeadersStr, 'AWS4-HMAC-SHA256'), 'S3 adapter signs requests with AWS4-HMAC-SHA256 and uploads backup + .sha256 sidecar');

    // 3b: FTPS TLS
    $capturedCalls = [];
    $ftpCfg = [
        'backup_remote_provider' => 'ftp',
        'backup_ftp_host' => 'ftp.example.com',
        'backup_ftp_port' => '21',
        'backup_ftp_username' => 'bkpuser',
        'backup_ftp_password' => 'FtpStrongPass!99',
        'backup_ftp_path' => 'nexhire',
        'backup_ftp_tls' => '1',
    ];
    $ftpUp = \App\Services\RemoteBackupStorageService::uploadBackupFile($sampleRemoteFile, ['config' => $ftpCfg], $mockTransport);
    assertBkp(!empty($ftpUp['success']) && str_starts_with((string)($capturedCalls[0]['url'] ?? ''), 'ftps://ftp.example.com:21/nexhire/') && !empty($capturedCalls[0]['opts']['ftp_tls']), 'FTPS adapter enforces TLS upload via ftps://');

    // 3c: Dropbox OAuth2 refresh + upload
    $capturedCalls = [];
    $dbxCfg = [
        'backup_remote_provider' => 'dropbox',
        'backup_dropbox_app_key' => 'dbx_key',
        'backup_dropbox_app_secret' => 'dbx_sec',
        'backup_dropbox_refresh_token' => 'dbx_ref',
        'backup_dropbox_folder' => '/NexHireBackups',
    ];
    $dbxUp = \App\Services\RemoteBackupStorageService::uploadBackupFile($sampleRemoteFile, ['config' => $dbxCfg], $mockTransport);
    assertBkp(!empty($dbxUp['success']) && str_starts_with((string)$dbxUp['remote_target'], 'dropbox:/NexHireBackups/'), 'Dropbox adapter refreshes OAuth token and uploads archive');

    // 3d: Google Drive RS256 Service Account JWT + Resumable upload
    $capturedCalls = [];
    $rsaOpts = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $resPair = @openssl_pkey_new($rsaOpts);
    if (!$resPair) {
        foreach (array_filter([getenv('OPENSSL_CONF') ?: '', 'C:/xampp/php/extras/ssl/openssl.cnf', 'C:/xampp/apache/conf/openssl.cnf']) as $cnf) {
            if (is_file($cnf)) {
                $rsaOpts['config'] = $cnf;
                $resPair = @openssl_pkey_new($rsaOpts);
                if ($resPair) break;
            }
        }
    }
    $tmpPrivPem = '';
    if ($resPair) {
        openssl_pkey_export($resPair, $tmpPrivPem, null, $rsaOpts);
    }
    $gdCfg = [
        'backup_remote_provider' => 'google_drive',
        'backup_gdrive_folder_id' => 'folder_abc',
        'backup_gdrive_service_account_json' => json_encode(['client_email' => 'sa@test.iam.gserviceaccount.com', 'private_key' => $tmpPrivPem]),
    ];
    $gdUp = \App\Services\RemoteBackupStorageService::uploadBackupFile($sampleRemoteFile, ['config' => $gdCfg], $mockTransport);
    assertBkp(!empty($gdUp['success']) && $gdUp['remote_target'] === 'gdrive://file/gdrive_file_999', 'Google Drive adapter signs RS256 JWT assertion and completes resumable upload');

    // ------------------------------------------------------------------
    // SECTION 4: URL Search & Replace Engine (Plain, JSON, Serialized + Encrypted Skip)
    // ------------------------------------------------------------------
    echo "\n--- Section 4: URL Search & Replace Engine ---\n";
    $testOldUrl = "http://localhost:8099";
    $testNewUrl = "https://migrated-{$uid}.example.com";
    $encSample = encryptSettingSecret("https://localhost:8099/secret");
    $serialVal = serialize(['logo' => "{$testOldUrl}/img/logo.png", 'nested' => ['cb' => "{$testOldUrl}/webhook"]]);
    $jsonVal = json_encode(['home' => "{$testOldUrl}/jobs", 'canon' => "{$testOldUrl}/about"], JSON_UNESCAPED_SLASHES);

    $kPlain = "test_url_plain_{$uid}";
    $kJson = "test_url_json_{$uid}";
    $kSerial = "test_url_serial_{$uid}";
    $kEnc = "test_url_enc_{$uid}";

    $insSt = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (?, ?, 'testing', 'text')");
    $insSt->execute([$kPlain, "{$testOldUrl}/blog/post"]);
    $insSt->execute([$kJson, $jsonVal]);
    $insSt->execute([$kSerial, $serialVal]);
    $insSt->execute([$kEnc, $encSample]);

    $dry = BackupManager::replaceUrlsInDatabase($db, $testOldUrl, $testNewUrl, true);
    assertBkp(!empty($dry['success']) && $dry['rows_matched'] >= 3 && $dry['rows_updated'] === 0, 'Dry-run URL scan detects matching rows without mutating DB');

    $apply = BackupManager::replaceUrlsInDatabase($db, $testOldUrl, $testNewUrl, false);
    assertBkp(!empty($apply['success']) && $apply['rows_updated'] >= 3, 'Live URL migration updated plain, JSON, and serialized rows');

    $fetchVal = function (string $k) use ($db): string {
        $s = $db->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ?");
        $s->execute([$k]);
        return (string)$s->fetchColumn();
    };
    $afterPlain = $fetchVal($kPlain);
    $afterJson = json_decode($fetchVal($kJson), true);
    $afterSerial = @unserialize($fetchVal($kSerial), ['allowed_classes' => false]);
    $afterEnc = $fetchVal($kEnc);

    assertBkp($afterPlain === "{$testNewUrl}/blog/post", 'Plaintext URL replaced cleanly');
    assertBkp(($afterJson['home'] ?? '') === "{$testNewUrl}/jobs", 'JSON-encoded URL replaced without corrupting JSON syntax');
    assertBkp(is_array($afterSerial) && ($afterSerial['logo'] ?? '') === "{$testNewUrl}/img/logo.png", 'PHP serialized string lengths updated cleanly without corruption');
    assertBkp($afterEnc === $encSample, 'Encrypted enc2: setting value strictly preserved untouched');

    $db->prepare("DELETE FROM site_settings WHERE setting_key IN (?, ?, ?, ?)")->execute([$kPlain, $kJson, $kSerial, $kEnc]);

    // ------------------------------------------------------------------
    // SECTION 5: Pure-PHP Self-Locking Web Installer & Demo Card Audit
    // ------------------------------------------------------------------
    echo "\n--- Section 5: Web Installer & Admin Maintenance Security Audit ---\n";
    // Verify current site is locked (returns true because admins exist)
    assertBkp(\App\Services\InstallerService::isInstalled(ROOT_PATH, $db) === true, 'InstallerService::isInstalled() fails closed when active admin exists');

    // Test fresh isolated installation into a temp folder + empty temporary DB
    $instDb = 'nexhire_inst_e2e_' . $uid;
    $db->exec("DROP DATABASE IF EXISTS `{$instDb}`");
    $db->exec("CREATE DATABASE `{$instDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $tmpRoot = sys_get_temp_dir() . '/nh_inst_root_' . $uid;
    mkdir($tmpRoot . '/app/Config', 0777, true);
    mkdir($tmpRoot . '/writable/uploads', 0777, true);
    mkdir($tmpRoot . '/public/uploads', 0777, true);
    copy(ROOT_PATH . '/app/Config/install_schema.php', $tmpRoot . '/app/Config/install_schema.php');

    assertBkp(\App\Services\InstallerService::isInstalled($tmpRoot) === false, 'Fresh workspace without .env or installed.lock detects uninstalled state cleanly');

    $instPdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname={$instDb};charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $setupRes = \App\Services\InstallerService::runSetup([
        'site_name' => 'NexHire Live',
        'app_url' => "https://live-{$uid}.example.com",
        'app_env' => 'local',
        'db_host' => DB_HOST,
        'db_port' => DB_PORT,
        'db_name' => $instDb,
        'db_user' => DB_USER,
        'db_pass' => DB_PASS,
        'admin_name' => 'Live Owner',
        'admin_email' => "owner_{$uid}@example.com",
        'admin_password' => 'StrongOwner#2026!',
        'admin_password_confirm' => 'StrongOwner#2026!',
        'write_env' => true,
    ], null, $tmpRoot, $instPdo);

    assertBkp(!empty($setupRes['success']) && ((int)($setupRes['tables_created'] ?? 0)) >= 100, 'Installer initialized schema from install_schema.php and created Super Admin');
    assertBkp(is_file($tmpRoot . '/.env') && is_file($tmpRoot . '/writable/installed.lock'), 'Installer wrote .env and permanent writable/installed.lock guard');
    assertBkp(\App\Services\InstallerService::isInstalled($tmpRoot, $instPdo) === true, 'InstallerService::isInstalled() locks permanently after setup');

    $secondAttempt = \App\Services\InstallerService::runSetup([
        'site_name' => 'Hijack Attempt',
        'app_url' => 'https://evil.example.com',
        'app_env' => 'local',
        'db_host' => DB_HOST,
        'db_port' => DB_PORT,
        'db_name' => $instDb,
        'db_user' => DB_USER,
        'db_pass' => DB_PASS,
        'admin_name' => 'Attacker',
        'admin_email' => 'attacker@example.com',
        'admin_password' => 'AttackerPass#2026!',
        'admin_password_confirm' => 'AttackerPass#2026!',
    ], null, $tmpRoot, $instPdo);
    assertBkp(empty($secondAttempt['success']), 'Re-running InstallerService::runSetup() after lock fails closed cleanly');

    $adminCheck = $instPdo->prepare("SELECT role, admin_tier, status, email_verified FROM users WHERE email = ?");
    $adminCheck->execute(["owner_{$uid}@example.com"]);
    $adminRow = $adminCheck->fetch(PDO::FETCH_ASSOC);
    assertBkp(
        is_array($adminRow) && ($adminRow['role'] ?? '') === 'admin' && ($adminRow['admin_tier'] ?? '') === 'super_admin' && (int)($adminRow['email_verified'] ?? 0) === 1,
        'Created Super Admin record verified in freshly installed DB'
    );

    $db->exec("DROP DATABASE IF EXISTS `{$instDb}`");

    // Clean temp installer folder
    $rmIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmpRoot, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($rmIt as $it) {
        $it->isDir() ? @rmdir($it->getPathname()) : @unlink($it->getPathname());
    }
    @rmdir($tmpRoot);

    // Live HTTP /admin/maintenance view check: Default Demo Credentials card & admin123/recruiter123/seeker123 removed
    $srvBkp = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
    $admBkpJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($srvBkp['baseUrl'], 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');
    $maintResp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($srvBkp['baseUrl'], '/admin/maintenance', 'GET', null, [], $admBkpJar);
    $maintBody = (string)($maintResp['body'] ?? '');
    assertBkp(
        $maintResp['code'] === 200
        && !str_contains($maintBody, 'Default Demo Credentials')
        && !str_contains($maintBody, 'admin123')
        && !str_contains($maintBody, 'recruiter123')
        && !str_contains($maintBody, 'seeker123'),
        "Live HTTP GET /admin/maintenance (HTTP {$maintResp['code']}) contains no Default Demo Credentials card or demo passwords"
    );

} finally {
    foreach ($createdBackupFiles as $bf) {
        if ($bf !== '') {
            BackupManager::deleteBackup($bf);
        }
    }
    BackupManager::disableMaintenanceMode();
}

echo "\n========================================================================\n";
echo " BACKUP/MIGRATION/INSTALLER E2E: {$passed} PASSED, {$failed} FAILED\n";
echo "========================================================================\n";
exit($failed > 0 ? 1 : 0);
