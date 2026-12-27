<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure-PHP Self-Locking Web Installer & Site Migration Wizard Service.
 * Compatible with Hostinger Shared Hosting (no CLI, SSH, or phpMyAdmin required).
 */
class InstallerService {

    public static function resolveRootPath(?string $rootPath = null): string {
        if ($rootPath !== null && $rootPath !== '') {
            return rtrim(str_replace('\\', '/', $rootPath), '/');
        }
        if (defined('ROOT_PATH')) {
            return rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/');
        }
        return rtrim(str_replace('\\', '/', dirname(__DIR__, 2)), '/');
    }

    public static function getLockFilePath(?string $rootPath = null): string {
        return self::resolveRootPath($rootPath) . '/writable/installed.lock';
    }

    /**
     * Determine whether NexHire is already installed via installed.lock or existing active admin account (returns false if DB lookup fails without lockfile).
     */
    public static function isInstalled(?string $rootPath = null, ?\PDO $overridePdo = null): bool {
        $root = self::resolveRootPath($rootPath);
        if (is_file(self::getLockFilePath($root))) {
            return true;
        }

        if ($overridePdo === null && !is_file($root . '/.env')) {
            return false;
        }

        try {
            $pdo = $overridePdo;
            if ($pdo === null) {
                $envMap = self::parseEnvFile($root . '/.env');
                $host = trim((string)($envMap['DB_HOST'] ?? '127.0.0.1'));
                $port = trim((string)($envMap['DB_PORT'] ?? '3306'));
                $dbName = trim((string)($envMap['DB_NAME'] ?? ($envMap['DB_DATABASE'] ?? '')));
                $user = trim((string)($envMap['DB_USER'] ?? ($envMap['DB_USERNAME'] ?? '')));
                $pass = (string)($envMap['DB_PASS'] ?? ($envMap['DB_PASSWORD'] ?? ''));
                if ($dbName === '' || $user === '') {
                    return false;
                }
                $pdo = self::createPdo($host, $port, $dbName, $user, $pass, 3);
            }

            $tbl = $pdo->query("SHOW TABLES LIKE 'users'");
            if (!$tbl || !$tbl->fetchColumn()) {
                return false;
            }
            $hasDeletedAt = (bool)$pdo->query("SHOW COLUMNS FROM `users` LIKE 'deleted_at'")->fetchColumn();
            $delSql = $hasDeletedAt ? ' AND `deleted_at` IS NULL' : '';
            $cnt = (int)$pdo->query("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin' AND `status` != 'deleted'{$delSql}")->fetchColumn();
            return $cnt > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Inspect server readiness for Hostinger Shared Hosting installation.
     *
     * @return array{passed: bool, env_writable: bool, checks: array<int, array{label: string, ok: bool, detail: string, advisory?: bool}>}
     */
    public static function getSystemRequirements(?string $rootPath = null): array {
        $root = self::resolveRootPath($rootPath);
        $writableDir = $root . '/writable';
        $uploadsDir = $root . '/public/uploads';
        $autoloadPath = $root . '/vendor/autoload.php';
        if (is_file($autoloadPath)) {
            if (!defined('NEXHIRE_INSTALLER_ACTIVE') && !self::isInstalled($root)) {
                define('NEXHIRE_INSTALLER_ACTIVE', true);
            }
            require_once $autoloadPath;
        }

        $sodiumNative = extension_loaded('sodium');
        $sodiumCompat = function_exists('sodium_crypto_sign_verify_detached')
            || is_file($root . '/vendor/paragonie/sodium_compat/lib/sodium_compat.php');
        $sodiumDetail = $sodiumNative
            ? 'Enabled (ext-sodium)'
            : ($sodiumCompat ? 'OK (sodium_compat fallback; ext-sodium recommended)' : 'Missing');

        $hasGd = extension_loaded('gd');
        $hasImagick = extension_loaded('imagick');
        $imgOk = ($hasGd || $hasImagick);
        $imgDetail = ($hasGd && $hasImagick)
            ? 'GD + Imagick'
            : ($hasGd ? 'GD Enabled' : ($hasImagick ? 'Imagick Enabled' : 'Missing GD or Imagick'));

        $hasHtaccess = is_file($root . '/.htaccess') && is_file($root . '/public/.htaccess');
        if (function_exists('apache_get_modules')) {
            $mods = apache_get_modules();
            $modRewriteOk = in_array('mod_rewrite', $mods, true) && $hasHtaccess;
            $modRewriteDetail = $modRewriteOk ? 'Apache mod_rewrite Enabled' : 'Enable mod_rewrite & .htaccess';
        } else {
            $modRewriteOk = $hasHtaccess;
            $modRewriteDetail = $hasHtaccess ? '.htaccess Ready (CGI/FastCGI/LiteSpeed)' : 'Missing .htaccess';
        }

        $envPath = $root . '/.env';
        $envWritable = is_file($envPath) ? is_writable($envPath) : is_writable($root);

        $checks = [
            ['label' => 'PHP Version >= 8.2', 'ok' => version_compare(PHP_VERSION, '8.2.0', '>='), 'detail' => PHP_VERSION],
            ['label' => 'PDO MySQL Extension (pdo_mysql)', 'ok' => extension_loaded('pdo_mysql'), 'detail' => extension_loaded('pdo_mysql') ? 'Enabled' : 'Missing'],
            ['label' => 'ZipArchive Extension (zip)', 'ok' => extension_loaded('zip'), 'detail' => extension_loaded('zip') ? 'Enabled' : 'Missing'],
            ['label' => 'Sodium Cryptography (sodium)', 'ok' => ($sodiumNative || $sodiumCompat), 'detail' => $sodiumDetail],
            ['label' => 'OpenSSL Extension (openssl)', 'ok' => extension_loaded('openssl'), 'detail' => extension_loaded('openssl') ? 'Enabled' : 'Missing'],
            ['label' => 'Mbstring Extension (mbstring)', 'ok' => extension_loaded('mbstring'), 'detail' => extension_loaded('mbstring') ? 'Enabled' : 'Missing'],
            ['label' => 'Image Extension (gd or imagick)', 'ok' => $imgOk, 'detail' => $imgDetail],
            ['label' => 'cURL Extension (curl)', 'ok' => extension_loaded('curl'), 'detail' => extension_loaded('curl') ? 'Enabled' : 'Missing'],
            ['label' => 'URL Rewrite (mod_rewrite)', 'ok' => $modRewriteOk, 'detail' => $modRewriteDetail],
            ['label' => 'writable/ Directory Writable', 'ok' => is_dir($writableDir) ? is_writable($writableDir) : is_writable($root), 'detail' => is_writable($writableDir) ? 'Writable' : 'Not Writable'],
            ['label' => 'public/uploads/ Directory Writable', 'ok' => is_dir($uploadsDir) ? is_writable($uploadsDir) : is_writable($root . '/public'), 'detail' => is_writable($uploadsDir) ? 'Writable' : 'Not Writable'],
            ['label' => '.env File Writability', 'ok' => true, 'advisory' => !$envWritable, 'detail' => $envWritable ? 'Writable (auto-write)' : 'Read-only (values shown after install)'],
        ];

        $allOk = true;
        foreach ($checks as $c) {
            if (empty($c['advisory']) && !$c['ok']) {
                $allOk = false;
                break;
            }
        }
        return ['passed' => $allOk, 'env_writable' => $envWritable, 'checks' => $checks];
    }

    /**
     * Test database connectivity and report existing schema state.
     *
     * @param array<string, mixed> $cfg
     * @return array<string, mixed>
     */
    public static function testDatabaseConnection(array $cfg): array {
        $envMode = strtolower(trim((string)($cfg['app_env'] ?? 'production')));
        $isProd = in_array($envMode, ['production', 'prod', 'live'], true);
        $host = trim((string)($cfg['db_host'] ?? '127.0.0.1'));
        $rawPort = trim((string)($cfg['db_port'] ?? ''));
        if ($rawPort !== '' && (preg_match('/^\d{1,5}$/', $rawPort) !== 1 || (int)$rawPort < 1 || (int)$rawPort > 65535)) {
            return ['success' => false, 'error' => 'Database Port must be a valid number between 1 and 65535.'];
        }
        $port = $rawPort !== '' ? $rawPort : '3306';
        $dbName = trim((string)($cfg['db_name'] ?? ''));
        $user = trim((string)($cfg['db_user'] ?? ''));
        $pass = (string)($cfg['db_pass'] ?? '');

        if ($host === '' || $dbName === '' || $user === '') {
            return ['success' => false, 'error' => 'Database Host, Database Name, and Username are required.'];
        }
        if (preg_match('/^[a-zA-Z0-9.\-:]+$/', $host) !== 1) {
            return ['success' => false, 'error' => 'Database Host contains invalid characters.'];
        }
        if (preg_match('/[<>"\'\x60;\r\n\x00]/', $user) === 1) {
            return ['success' => false, 'error' => 'Database Username contains invalid characters.'];
        }
        if (preg_match('/^[a-zA-Z0-9_\-$]{1,64}$/', $dbName) !== 1) {
            return ['success' => false, 'error' => 'Database Name contains invalid characters.'];
        }
        if ($isProd && (strcasecmp($user, 'root') === 0 || trim($pass) === '')) {
            return ['success' => false, 'error' => 'Production refuses root or empty MySQL passwords. Use your least-privilege Hostinger DB user.'];
        }

        try {
            $pdo = self::createPdo($host, $port, $dbName, $user, $pass, 5);
            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_COLUMN) ?: [];
            $hasUsers = in_array('users', $tables, true);
            $adminCount = $hasUsers ? (int)$pdo->query("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin' AND `status` != 'deleted'")->fetchColumn() : 0;
            $version = (string)$pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);

            return [
                'success' => true,
                'server_version' => $version,
                'table_count' => count($tables),
                'has_users_table' => $hasUsers,
                'admin_count' => $adminCount,
                'message' => "Connected to MySQL {$version} (" . count($tables) . " existing tables).",
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => self::sanitizeInstallerError('Database connection failed: ' . $e->getMessage(), [$pass])];
        }
    }

    /**
     * Execute complete site setup: write .env, initialize schema or restore backup (+ URL replace),
     * create Super Admin user, and write writable/installed.lock.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $uploadedBackup
     * @return array{success: bool, message: string, admin_email?: string, admin_login_path?: string, two_factor_enabled?: bool, tables_created?: int, restored_from?: string, urls_replaced?: int, env_written?: bool, env_manual_required?: bool, env_manual_content?: string, app_key?: string, jwt_secret?: string, error?: string}
     */
    public static function runSetup(array $input, ?array $uploadedBackup = null, ?string $rootPath = null, ?\PDO $overridePdo = null): array {
        $root = self::resolveRootPath($rootPath);

        if (self::isInstalled($root, $overridePdo)) {
            return ['success' => false, 'message' => '', 'error' => 'Installation is already complete and locked.'];
        }

        $envMode = strtolower(trim((string)($input['app_env'] ?? 'production')));
        $envMode = in_array($envMode, ['local', 'development', 'staging'], true) ? $envMode : 'production';
        $isProd = ($envMode === 'production');

        $siteName = trim(strip_tags((string)($input['site_name'] ?? 'NexHire'))) ?: 'NexHire';
        $appUrl = rtrim(trim((string)($input['app_url'] ?? '')), '/');
        if (
            $appUrl === ''
            || preg_match('/[<>"\'\x60;\s\x00-\x1f]/', $appUrl) === 1
            || preg_match('#^https?://[a-zA-Z0-9.-]+(?::\d+)?(?:/[a-zA-Z0-9._~:/?\#\[\]@!$&()*+,;=%-]*)?$#i', $appUrl) !== 1
            || filter_var($appUrl, FILTER_VALIDATE_URL) === false
        ) {
            return ['success' => false, 'message' => '', 'error' => 'Valid Site URL is required.'];
        }
        if ($isProd && !str_starts_with(strtolower($appUrl), 'https://')) {
            return ['success' => false, 'message' => '', 'error' => 'Production Live Site URL must use https://.'];
        }

        $siteTimezone = trim((string)($input['site_timezone'] ?? 'Asia/Kolkata')) ?: 'Asia/Kolkata';
        if (!in_array($siteTimezone, \DateTimeZone::listIdentifiers(), true)) {
            return ['success' => false, 'message' => '', 'error' => 'Invalid timezone identifier selected.'];
        }

        $smtpEnabled = !empty($input['smtp_enabled']) ? '1' : '0';
        $smtpHost = trim((string)($input['smtp_host'] ?? ''));
        $rawSmtpPort = trim((string)($input['smtp_port'] ?? ''));
        if ($rawSmtpPort !== '' && (preg_match('/^\d{1,5}$/', $rawSmtpPort) !== 1 || (int)$rawSmtpPort < 1 || (int)$rawSmtpPort > 65535)) {
            return ['success' => false, 'message' => '', 'error' => 'SMTP Port must be a valid number between 1 and 65535.'];
        }
        $smtpPort = $rawSmtpPort !== '' ? (int)$rawSmtpPort : 587;
        $rawSmtpEnc = strtolower(trim((string)($input['smtp_encryption'] ?? 'tls')));
        if (!in_array($rawSmtpEnc, ['', 'tls', 'ssl', 'none'], true)) {
            return ['success' => false, 'message' => '', 'error' => 'Invalid SMTP encryption option.'];
        }
        $smtpEnc = $rawSmtpEnc !== '' ? $rawSmtpEnc : 'tls';
        $rawSmtpUser = (string)($input['smtp_username'] ?? '');
        if (preg_match('/[<>"\'\x60\r\n\x00]/', $rawSmtpUser) === 1) {
            return ['success' => false, 'message' => '', 'error' => 'SMTP Username contains invalid characters.'];
        }
        $smtpUser = trim($rawSmtpUser);
        $smtpPass = (string)($input['smtp_password'] ?? '');
        $rawFromEmail = (string)($input['from_email'] ?? '');
        if (preg_match('/[\r\n\x00<>]/', $rawFromEmail) === 1) {
            return ['success' => false, 'message' => '', 'error' => 'Sender From Email contains invalid characters.'];
        }
        $fromEmail = trim($rawFromEmail);
        $fromName = trim(strip_tags((string)($input['from_name'] ?? ($siteName . ' Support')))) ?: ($siteName . ' Support');

        if ($smtpEnabled === '1') {
            if ($smtpHost === '' || preg_match('/^[a-zA-Z0-9.-]+$/', $smtpHost) !== 1) {
                return ['success' => false, 'message' => '', 'error' => 'Valid SMTP hostname is required when email delivery is enabled.'];
            }
            if ($fromEmail !== '' && !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                return ['success' => false, 'message' => '', 'error' => 'Valid Sender From Email address is required.'];
            }
        } elseif ($smtpHost !== '' && preg_match('/^[a-zA-Z0-9.-]+$/', $smtpHost) !== 1) {
            return ['success' => false, 'message' => '', 'error' => 'SMTP hostname contains invalid characters.'];
        } elseif ($fromEmail !== '' && !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => '', 'error' => 'Valid Sender From Email address is required.'];
        }

        $dbHost = trim((string)($input['db_host'] ?? '127.0.0.1'));
        $rawDbPort = trim((string)($input['db_port'] ?? ''));
        if ($rawDbPort !== '' && (preg_match('/^\d{1,5}$/', $rawDbPort) !== 1 || (int)$rawDbPort < 1 || (int)$rawDbPort > 65535)) {
            return ['success' => false, 'message' => '', 'error' => 'Database Port must be a valid number between 1 and 65535.'];
        }
        $dbPort = $rawDbPort !== '' ? $rawDbPort : '3306';
        $dbName = trim((string)($input['db_name'] ?? ''));
        $dbUser = trim((string)($input['db_user'] ?? ''));
        $dbPass = (string)($input['db_pass'] ?? '');
        $migUser = trim((string)($input['db_migration_user'] ?? ''));
        $migPass = (string)($input['db_migration_pass'] ?? '');
        if ($migUser !== '' && preg_match('/[<>"\'\x60;\r\n\x00]/', $migUser) === 1) {
            return ['success' => false, 'message' => '', 'error' => 'Migration Database Username contains invalid characters.'];
        }
        if ($isProd && $migUser !== '' && (strcasecmp($migUser, 'root') === 0 || trim($migPass) === '')) {
            return ['success' => false, 'message' => '', 'error' => 'Production refuses root or empty passwords for DB_MIGRATION_USER.'];
        }

        if ($overridePdo === null) {
            $dbCheck = self::testDatabaseConnection([
                'app_env' => $envMode,
                'db_host' => $dbHost,
                'db_port' => $dbPort,
                'db_name' => $dbName,
                'db_user' => $dbUser,
                'db_pass' => $dbPass,
            ]);
            if (empty($dbCheck['success'])) {
                return ['success' => false, 'message' => '', 'error' => (string)($dbCheck['error'] ?? 'Database check failed.')];
            }
        }

        $rawAdminEmail = (string)($input['admin_email'] ?? '');
        $adminName = trim(strip_tags((string)($input['admin_name'] ?? '')));
        $adminEmail = strtolower(trim($rawAdminEmail));
        $adminPassword = (string)($input['admin_password'] ?? '');
        $adminPassConfirm = (string)($input['admin_password_confirm'] ?? $adminPassword);

        if ($adminName === '' || preg_match('/[\r\n\x00<>]/', $rawAdminEmail) === 1 || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => '', 'error' => 'Valid Super Admin full name and email address are required.'];
        }
        $srcUrlCheck = trim((string)($input['source_url'] ?? ''));
        if ($srcUrlCheck !== '' && (preg_match('/[<>"\'\x60;\s\x00-\x1f]/', $srcUrlCheck) === 1 || filter_var($srcUrlCheck, FILTER_VALIDATE_URL) === false)) {
            return ['success' => false, 'message' => '', 'error' => 'Old Site URL in backup must be a valid URL.'];
        }
        if ($adminPassword !== $adminPassConfirm) {
            return ['success' => false, 'message' => '', 'error' => 'Super Admin passwords do not match.'];
        }
        $pwErr = self::validateStrongPassword($adminPassword);
        if ($pwErr !== null) {
            return ['success' => false, 'message' => '', 'error' => $pwErr];
        }

        $enable2fa = !empty($input['enable_2fa']);
        $totpSecretRaw = strtoupper(preg_replace('/\s+/', '', (string)($input['totp_secret'] ?? '')));
        $totpCodeRaw = preg_replace('/\s+/', '', (string)($input['totp_code'] ?? ''));

        $envPath = $root . '/.env';
        $existingEnv = is_file($envPath) ? self::parseEnvFile($envPath) : [];
        $providedAppKey = trim((string)($input['existing_app_key'] ?? ''));
        if ($providedAppKey !== '' && strlen($providedAppKey) >= 32) {
            $existingEnv['APP_KEY'] = $providedAppKey;
        }
        $envBuilt = self::buildEnvFileContent([
            'app_name'        => $siteName,
            'app_env'         => $envMode,
            'app_url'         => $appUrl,
            'site_timezone'   => $siteTimezone,
            'db_host'         => $dbHost,
            'db_port'         => $dbPort,
            'db_name'         => $dbName,
            'db_user'         => $dbUser,
            'db_pass'         => $dbPass,
            'db_mig_user'     => $migUser,
            'db_mig_pass'     => $migPass,
            'smtp_enabled'    => $smtpEnabled,
            'smtp_host'       => $smtpHost,
            'smtp_port'       => (string)$smtpPort,
            'smtp_encryption' => $smtpEnc,
            'smtp_username'   => $smtpUser,
            'smtp_password'   => $smtpPass,
            'from_email'      => $fromEmail !== '' ? $fromEmail : $adminEmail,
            'from_name'       => $fromName,
        ], $existingEnv);

        $envContent = $envBuilt['content'];
        $envPairs = $envBuilt['pairs'];
        $generatedAppKey = $envBuilt['app_key'];
        $generatedJwtSecret = $envBuilt['jwt_secret'];
        $envWritten = false;
        $envManualRequired = false;

        try {
            $pdo = $overridePdo ?? self::createPdo($dbHost, $dbPort, $dbName, $dbUser, $dbPass, 10);
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

            // Ensure runtime constants (including APP_KEY) are loaded BEFORE encrypting 2FA/SMTP secrets
            if (!isset($input['write_env']) || !empty($input['write_env'])) {
                $canAttemptWrite = !is_file($envPath) ? is_writable($root) : is_writable($envPath);
                if ($canAttemptWrite) {
                    set_error_handler(static fn (): bool => true);
                    try {
                        $bytesWritten = file_put_contents($envPath, $envContent, LOCK_EX);
                        if ($bytesWritten !== false) {
                            $envWritten = true;
                            chmod($envPath, 0600);
                        }
                    } finally {
                        restore_error_handler();
                    }
                }
                if (!$envWritten) {
                    $envManualRequired = true;
                }
                self::defineInstallerRuntime($root, $envPairs, $appUrl, $envMode, $dbHost, $dbPort, $dbName, $dbUser, $dbPass, $migUser, $migPass);
            } else {
                self::defineInstallerRuntime($root, $envPairs, $appUrl, $envMode, $dbHost, $dbPort, $dbName, $dbUser, $dbPass, $migUser, $migPass);
            }

            // Validate optional Super Admin TOTP 2FA BEFORE schema/admin mutations if requested
            $twoFactorEnabledDb = 0;
            $twoFactorSecretEnc = null;
            if ($enable2fa) {
                if (!preg_match('/^[A-Z2-7]{16,64}$/', $totpSecretRaw)) {
                    return ['success' => false, 'message' => '', 'error' => 'Invalid TOTP setup secret generated. Refresh the installer page and retry.'];
                }
                if (!preg_match('/^\d{6}$/', $totpCodeRaw)) {
                    return ['success' => false, 'message' => '', 'error' => 'Please enter a valid 6-digit Authenticator verification code to enable 2FA.'];
                }
                if (!class_exists('TwoFactorService', false) && is_file($root . '/app/Core/TwoFactorService.php')) {
                    require_once $root . '/app/Core/TwoFactorService.php';
                }
                if (!\TwoFactorService::verifyCode($totpSecretRaw, $totpCodeRaw)) {
                    return ['success' => false, 'message' => '', 'error' => 'Invalid 6-digit 2FA verification code. Ensure your device clock is synchronized and try again.'];
                }
                $twoFactorEnabledDb = 1;
                $twoFactorSecretEnc = \TwoFactorService::encryptSecret($totpSecretRaw);
            }

            // Ensure writable directories exist with security guards
            self::ensureWritableDirs($root);

            $tablesCreated = 0;
            $restoredFrom = '';
            $urlsReplaced = 0;

            // 2. Database Initialization OR Uploaded Site Package / Backup Restore (idempotent on half-finished retries)
            if ($uploadedBackup !== null && !empty($uploadedBackup['tmp_name'])) {
                if (!class_exists('BackupManager', false)) {
                    require_once $root . '/app/Core/BackupManager.php';
                }
                $backupPassphrase = trim((string)($input['backup_passphrase'] ?? ''));
                $uploadRes = \BackupManager::uploadBackup($uploadedBackup, $backupPassphrase);
                if (empty($uploadRes['success']) || empty($uploadRes['file'])) {
                    throw new \RuntimeException('Uploaded backup archive failed validation: ' . ($uploadRes['error'] ?? 'Unknown error'));
                }
                $srcUrl = trim((string)($input['source_url'] ?? ''));
                if ($srcUrl === '') {
                    $bkpInfo = \BackupManager::inspectBackup((string)$uploadRes['file'], $backupPassphrase !== '' ? $backupPassphrase : null);
                    $srcUrl = trim((string)($bkpInfo['manifest']['app_url'] ?? ''));
                }
                $rstRes = \BackupManager::restore((string)$uploadRes['file'], 'replace', [
                    'migrate_urls' => ($srcUrl !== ''),
                    'source_url' => $srcUrl,
                    'target_url' => $appUrl,
                    'passphrase' => $backupPassphrase,
                    'restore_code' => false,
                ]);
                if (empty($rstRes['success'])) {
                    throw new \RuntimeException('Backup restore during installation failed: ' . ($rstRes['error'] !== '' ? $rstRes['error'] : 'Unknown error'));
                }
                $restoredFrom = (string)$uploadRes['file'];
                $urlsReplaced = (int)($rstRes['url_migration']['fields_updated'] ?? 0);
            } else {
                $tablesCreated = self::installSchemaFromPhp($pdo, $root);
                if (is_file($root . '/app/Core/BackupManager.php')) {
                    if (!class_exists('BackupManager', false)) {
                        require_once $root . '/app/Core/BackupManager.php';
                    }
                    try {
                        \BackupManager::runPendingMigrations(false);
                    } catch (\Throwable $_migErr) {
                        error_log('[InstallerService] runPendingMigrations notice: ' . self::sanitizeInstallerError($_migErr->getMessage(), [$dbPass, $smtpPass, $adminPassword, $generatedAppKey, $generatedJwtSecret]));
                    }
                }
            }

            // Refuse to create a second admin if schema/backup restore already contains an active admin
            $postInitAdminCnt = (int)$pdo->query("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin' AND `status` != 'deleted'")->fetchColumn();
            if ($postInitAdminCnt > 0 && $restoredFrom === '') {
                return ['success' => false, 'message' => '', 'error' => 'An active administrator already exists in this database. Installer cannot create a second admin.'];
            }

            // 3. Synchronize configured Site Name, Timezone, Mail Settings & Base URL
            if (is_file($root . '/app/Core/BackupManager.php')) {
                if (!class_exists('BackupManager', false)) {
                    require_once $root . '/app/Core/BackupManager.php';
                }
                $urlSync = \BackupManager::replaceUrlsInDatabase($pdo, 'https://yourdomain.com', $appUrl, false);
                $urlsReplaced += (int)$urlSync['fields_updated'];
            }
            self::upsertSiteSetting($pdo, 'site_name', $siteName, 'general');
            self::upsertSiteSetting($pdo, 'header_brand_name', $siteName, 'header');
            self::upsertSiteSetting($pdo, 'site_timezone', $siteTimezone, 'general');
            self::upsertSiteSetting($pdo, 'calendar_organizer_name', $siteName . ' Interviews', 'jobs');
            self::upsertSiteSetting($pdo, 'smtp_enabled', $smtpEnabled, 'mail');
            self::upsertSiteSetting($pdo, 'mail_smtp_enabled', $smtpEnabled, 'mail');
            self::upsertSiteSetting($pdo, 'from_name', $fromName, 'mail');
            $effectiveFromEmail = $fromEmail !== '' ? $fromEmail : $adminEmail;
            self::upsertSiteSetting($pdo, 'from_email', $effectiveFromEmail, 'mail');
            self::upsertSiteSetting($pdo, 'vapid_subject', 'mailto:' . $adminEmail, 'realtime');
            if ($smtpHost !== '') {
                self::upsertSiteSetting($pdo, 'smtp_host', $smtpHost, 'mail');
                self::upsertSiteSetting($pdo, 'mail_host', $smtpHost, 'mail');
            }
            self::upsertSiteSetting($pdo, 'smtp_port', (string)$smtpPort, 'mail');
            self::upsertSiteSetting($pdo, 'mail_port', (string)$smtpPort, 'mail');
            self::upsertSiteSetting($pdo, 'smtp_encryption', $smtpEnc, 'mail');
            self::upsertSiteSetting($pdo, 'mail_encryption', $smtpEnc, 'mail');
            if ($smtpUser !== '') {
                self::upsertSiteSetting($pdo, 'smtp_username', $smtpUser, 'mail');
                self::upsertSiteSetting($pdo, 'mail_username', $smtpUser, 'mail');
            }
            if ($smtpPass !== '') {
                if (!class_exists('App\\Core\\Crypto', false) && is_file($root . '/app/Core/Crypto.php')) {
                    require_once $root . '/app/Core/Crypto.php';
                }
                $encSmtpPass = class_exists('App\\Core\\Crypto', false)
                    ? \App\Core\Crypto::encrypt($smtpPass, 'setting')
                    : (is_file($root . '/app/Core/Mailer.php') ? (require_once $root . '/app/Core/Mailer.php') && \Mailer::encryptSmtpPassword($smtpPass) : $smtpPass);
                self::upsertSiteSetting($pdo, 'smtp_password', (string)$encSmtpPass, 'mail');
                self::upsertSiteSetting($pdo, 'mail_password', (string)$encSmtpPass, 'mail');
            }

            // 4. Create initial Super-Admin user cleanly inside atomic check
            if ($postInitAdminCnt === 0) {
                if (!class_exists('Model', false) && is_file($root . '/app/Core/Model.php')) {
                    require_once $root . '/app/Core/Model.php';
                }
                if (!class_exists('User', false) && is_file($root . '/app/Models/User.php')) {
                    require_once $root . '/app/Models/User.php';
                }
                if (class_exists('User')) {
                    $passwordHash = \User::hashPassword($adminPassword);
                } else {
                    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
                    $opts = defined('PASSWORD_ARGON2ID')
                        ? ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1]
                        : ['cost' => 12];
                    $passwordHash = password_hash($adminPassword, $algo, $opts);
                }

                $chkStmt = $pdo->prepare("SELECT id, role FROM users WHERE LOWER(email) = ? LIMIT 1");
                $chkStmt->execute([$adminEmail]);
                $existingUser = $chkStmt->fetch(\PDO::FETCH_ASSOC);
                if ($existingUser) {
                    throw new \RuntimeException('Selected Super Admin email already belongs to another user record.');
                }

                $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, admin_tier, status, email_verified, two_factor_enabled, two_factor_secret, created_at) VALUES (?, ?, ?, 'admin', 'super_admin', 'active', 1, ?, ?, NOW())")
                    ->execute([$adminName, $adminEmail, $passwordHash, $twoFactorEnabledDb, $twoFactorSecretEnc]);
            }

            // Optional post-setup verification email if requested during installation
            $testEmailNote = '';
            if (!empty($input['send_test_email'])) {
                $testTo = trim((string)($input['test_email_to'] ?? $adminEmail));
                $mailRes = self::sendTestEmail([
                    'test_email_to'   => $testTo ?: $adminEmail,
                    'site_name'       => $siteName,
                    'smtp_host'       => $smtpHost,
                    'smtp_port'       => (string)$smtpPort,
                    'smtp_encryption' => $smtpEnc,
                    'smtp_username'   => $smtpUser,
                    'smtp_password'   => $smtpPass,
                    'from_email'      => $effectiveFromEmail,
                    'from_name'       => $fromName,
                ], $root);
                $testEmailNote = !empty($mailRes['success'])
                    ? ' Verification test email delivered cleanly.'
                    : ' Setup succeeded, but test email failed: ' . ($mailRes['error'] ?? 'SMTP error');
            }

            // 5. Write installed.lock guard file (no secrets stored inside)
            $lockData = [
                'installed_at'  => gmdate('Y-m-d\TH:i:s\Z'),
                'app_url'       => $appUrl,
                'environment'   => $envMode,
                'restored_from' => $restoredFrom,
                'env_written'   => $envWritten,
            ];
            $lockPath = self::getLockFilePath($root);
            if (!is_dir(dirname($lockPath))) {
                set_error_handler(static fn (): bool => true);
                try {
                    mkdir(dirname($lockPath), 0755, true);
                } finally {
                    restore_error_handler();
                }
            }
            file_put_contents($lockPath, json_encode($lockData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
            set_error_handler(static fn (): bool => true);
            try {
                chmod($lockPath, 0640);
            } finally {
                restore_error_handler();
            }

            $adminLoginPath = 'admin-login';
            try {
                $apStmt = $pdo->query("SELECT setting_value FROM site_settings WHERE setting_key = 'admin_login_path' LIMIT 1");
                $rawPath = $apStmt ? trim((string)$apStmt->fetchColumn(), " \t\n\r\0\x0B/") : '';
                if ($rawPath !== '' && preg_match('/^[a-zA-Z0-9_-]{3,50}$/', $rawPath) === 1) {
                    $adminLoginPath = $rawPath;
                }
            } catch (\Throwable $_apIgnored) {
                $adminLoginPath = 'admin-login';
            }

            $out = [
                'success'             => true,
                'message'             => 'Installation complete! Setup wizard is now permanently locked (HTTP 404).' . $testEmailNote,
                'admin_email'         => $adminEmail,
                'admin_login_path'    => $adminLoginPath,
                'two_factor_enabled'  => ($twoFactorEnabledDb === 1),
                'tables_created'      => $tablesCreated,
                'restored_from'       => $restoredFrom,
                'urls_replaced'       => $urlsReplaced,
                'env_written'         => $envWritten,
                'env_manual_required' => $envManualRequired,
            ];
            if ($envManualRequired) {
                $out['env_manual_content'] = $envContent;
                $out['app_key'] = $generatedAppKey;
                $out['jwt_secret'] = $generatedJwtSecret;
            }
            return $out;
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => '',
                'error'   => self::sanitizeInstallerError($e->getMessage(), [$dbPass, $smtpPass, $adminPassword, $generatedAppKey, $generatedJwtSecret]),
            ];
        }
    }

    /**
     * Send an immediate SMTP test email during setup without exposing credentials or stack traces.
     *
     * @param array<string, mixed> $input
     * @return array{success: bool, message?: string, error?: string}
     */
    public static function sendTestEmail(array $input, ?string $rootPath = null): array {
        $root = self::resolveRootPath($rootPath);
        $rawToEmail = (string)($input['test_email_to'] ?? ($input['admin_email'] ?? ''));
        if (preg_match('/[\r\n\x00<>]/', $rawToEmail) === 1) {
            return ['success' => false, 'error' => 'Recipient email contains invalid characters.'];
        }
        $toEmail = trim($rawToEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Please enter a valid recipient email address for the test email.'];
        }

        $host = trim((string)($input['smtp_host'] ?? ''));
        $rawPort = trim((string)($input['smtp_port'] ?? ''));
        if ($rawPort !== '' && (preg_match('/^\d{1,5}$/', $rawPort) !== 1 || (int)$rawPort < 1 || (int)$rawPort > 65535)) {
            return ['success' => false, 'error' => 'SMTP Port must be a valid number between 1 and 65535.'];
        }
        $port = $rawPort !== '' ? (int)$rawPort : 587;
        $rawEnc = strtolower(trim((string)($input['smtp_encryption'] ?? 'tls')));
        if (!in_array($rawEnc, ['', 'tls', 'ssl', 'none'], true)) {
            return ['success' => false, 'error' => 'Invalid SMTP encryption option.'];
        }
        $enc = $rawEnc !== '' ? $rawEnc : 'tls';
        $rawUser = (string)($input['smtp_username'] ?? '');
        if (preg_match('/[<>"\'\x60\r\n\x00]/', $rawUser) === 1) {
            return ['success' => false, 'error' => 'SMTP Username contains invalid characters.'];
        }
        $user = trim($rawUser);
        $pass = (string)($input['smtp_password'] ?? '');
        $siteName = trim(strip_tags((string)($input['site_name'] ?? 'NexHire'))) ?: 'NexHire';
        $rawFrom = (string)($input['from_email'] ?? $user);
        if (preg_match('/[\r\n\x00<>]/', $rawFrom) === 1) {
            return ['success' => false, 'error' => 'Sender From Email contains invalid characters.'];
        }
        $fromEmail = trim($rawFrom);
        $fromName = str_replace(["\r", "\n"], '', trim(strip_tags((string)($input['from_name'] ?? ($siteName . ' Support')))) ?: ($siteName . ' Support'));

        if ($host === '' || preg_match('/^[a-zA-Z0-9.-]+$/', $host) !== 1) {
            return ['success' => false, 'error' => 'Valid SMTP Host is required before sending a test email.'];
        }
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Valid Sender From Email (or SMTP Username) is required.'];
        }

        $autoloadPath = $root . '/vendor/autoload.php';
        if (is_file($autoloadPath)) {
            if (!defined('NEXHIRE_INSTALLER_ACTIVE') && !self::isInstalled($root)) {
                define('NEXHIRE_INSTALLER_ACTIVE', true);
            }
            require_once $autoloadPath;
        }
        if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            return ['success' => false, 'error' => 'PHPMailer library is missing from vendor/. Run composer install cleanly.'];
        }

        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->Port = $port;
            $mail->Timeout = 6;
            $mail->SMTPAuth = ($user !== '');
            if ($user !== '') {
                $mail->Username = $user;
                $mail->Password = $pass;
            }
            if ($enc === 'tls') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($enc === 'ssl') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            }
            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($toEmail);
            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';
            $mail->Subject = $siteName . ' Installer SMTP Test';
            $mail->Body = '<p>This message confirms your SMTP settings work for <strong>' . htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') . '</strong>.</p>';
            $mail->AltBody = 'This message confirms your SMTP settings work for ' . $siteName . '.';
            $mail->send();
            return ['success' => true, 'message' => 'Test email dispatched successfully to ' . $toEmail . '.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => self::sanitizeInstallerError('Test email failed: ' . $e->getMessage(), [$pass])];
        }
    }

    public static function validateStrongPassword(string $password): ?string {
        if (strlen($password) < 10) {
            return 'Super Admin password must be at least 10 characters long.';
        }
        if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'Super Admin password must include uppercase letters, lowercase letters, and at least one number.';
        }
        $weakList = ['admin123', 'admin1234', 'admin@123', 'password', 'password123', '1234567890', 'qwerty1234'];
        if (in_array(strtolower(trim($password)), $weakList, true)) {
            return 'Chosen password is too predictable. Please select a unique passphrase.';
        }
        return null;
    }

    private static function installSchemaFromPhp(\PDO $pdo, string $root): int {
        $schemaPhp = $root . '/app/Config/install_schema.php';
        if (!is_file($schemaPhp)) {
            throw new \RuntimeException('Missing installer schema module at app/Config/install_schema.php.');
        }
        $statements = require $schemaPhp;
        if (!is_array($statements) || empty($statements)) {
            throw new \RuntimeException('Installer schema module returned empty statement list.');
        }
        $existingTables = array_flip(
            $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_COLUMN) ?: []
        );
        $partialRetry = !empty($existingTables);

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->exec("SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'");
        $created = 0;
        try {
            foreach ($statements as $sql) {
                $stmt = trim((string)$sql);
                if ($stmt === '' || preg_match('/^SET\s+/i', $stmt)) {
                    continue;
                }
                if ($partialRetry) {
                    if (preg_match('/^DROP\s+TABLE\s+IF\s+EXISTS\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $dm)) {
                        if (isset($existingTables[$dm[1]])) {
                            continue;
                        }
                    } elseif (preg_match('/^CREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS)(`?[a-zA-Z0-9_]+`?)/i', $stmt, $cm)) {
                        $tblName = trim($cm[1], '`');
                        if (!isset($existingTables[$tblName])) {
                            $created++;
                        }
                        $stmt = preg_replace('/^CREATE\s+TABLE\s+/i', 'CREATE TABLE IF NOT EXISTS ', $stmt, 1) ?? $stmt;
                    }
                } elseif (stripos($stmt, 'CREATE TABLE') === 0) {
                    $created++;
                }
                $pdo->exec($stmt);
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
        if ($partialRetry) {
            $afterTables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_COLUMN) ?: [];
            $created = count($afterTables);
        }
        return $created;
    }

    /**
     * Strip sensitive secret values, stack traces, and absolute disk noise from installer errors.
     *
     * @param array<int, string> $secrets
     */
    private static function sanitizeInstallerError(string $message, array $secrets = []): string {
        $clean = str_replace(["\r", "\n"], ' ', $message);
        $clean = preg_replace('/\s+Stack trace:.*$/s', '', $clean) ?? $clean;
        foreach ($secrets as $sec) {
            $sec = (string)$sec;
            if ($sec !== '' && strlen($sec) >= 3) {
                $clean = str_replace($sec, '[REDACTED]', $clean);
            }
        }
        return trim($clean) !== '' ? trim($clean) : 'Installer operation failed. Check configuration details.';
    }

    public static function parseEnvFile(string $path): array {
        $out = [];
        if (!is_file($path) || !is_readable($path)) {
            return $out;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v);
            if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
                $v = substr($v, 1, -1);
            }
            $out[$k] = $v;
        }
        return $out;
    }

    /**
     * Build sanitized .env contents plus unquoted runtime pairs and secrets.
     *
     * @return array{content: string, pairs: array<string, string>, app_key: string, jwt_secret: string}
     */
    private static function buildEnvFileContent(array $cfg, array $existing): array {
        $stripCrLf = static fn(string $s): string => str_replace(["\r", "\n"], '', $s);
        $quoteVal = static function (string $s): string {
            $clean = str_replace(["\r", "\n"], '', $s);
            if ($clean === '' || preg_match('/[\s#"\'$\\\\]/', $clean) === 1) {
                return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $clean) . '"';
            }
            return $clean;
        };

        $appKey = (!empty($existing['APP_KEY']) && strlen((string)$existing['APP_KEY']) >= 32 && !str_contains((string)$existing['APP_KEY'], 'change_this'))
            ? (string)$existing['APP_KEY']
            : bin2hex(random_bytes(32));
        $jwtSecret = (!empty($existing['JWT_SECRET']) && strlen((string)$existing['JWT_SECRET']) >= 32 && !str_contains((string)$existing['JWT_SECRET'], 'change_this'))
            ? (string)$existing['JWT_SECRET']
            : bin2hex(random_bytes(32));
        $cronToken = (!empty($existing['SCRAPER_CRON_TOKEN']) && strlen((string)$existing['SCRAPER_CRON_TOKEN']) >= 32)
            ? (string)$existing['SCRAPER_CRON_TOKEN']
            : bin2hex(random_bytes(32));

        $appEnv = $stripCrLf((string)$cfg['app_env']);
        $isHttps = str_starts_with(strtolower((string)$cfg['app_url']), 'https://');

        $rawPairs = [
            'APP_NAME'                 => $stripCrLf((string)$cfg['app_name']),
            'APP_ENV'                  => $appEnv,
            'APP_DEBUG'                => 'false',
            'APP_URL'                  => $stripCrLf((string)$cfg['app_url']),
            'APP_TIMEZONE'             => $stripCrLf((string)($cfg['site_timezone'] ?? 'Asia/Kolkata')),
            'APP_KEY'                  => $appKey,
            'JWT_SECRET'               => $jwtSecret,
            'SCRAPER_CRON_TOKEN'       => $cronToken,
            'DB_HOST'                  => $stripCrLf((string)$cfg['db_host']),
            'DB_PORT'                  => $stripCrLf((string)$cfg['db_port']),
            'DB_NAME'                  => $stripCrLf((string)$cfg['db_name']),
            'DB_USER'                  => $stripCrLf((string)$cfg['db_user']),
            'DB_PASS'                  => $stripCrLf((string)$cfg['db_pass']),
            'DB_MIGRATION_USER'        => $stripCrLf((string)(!empty($cfg['db_mig_user']) ? $cfg['db_mig_user'] : $cfg['db_user'])),
            'DB_MIGRATION_PASS'        => $stripCrLf((string)(!empty($cfg['db_mig_pass']) ? $cfg['db_mig_pass'] : $cfg['db_pass'])),
            'DB_CHARSET'               => 'utf8mb4',
            'MAIL_ENABLED'             => (($cfg['smtp_enabled'] ?? '0') === '1') ? 'true' : 'false',
            'MAIL_HOST'                => $stripCrLf((string)($cfg['smtp_host'] ?? '')),
            'MAIL_PORT'                => $stripCrLf((string)($cfg['smtp_port'] ?? '587')),
            'MAIL_ENCRYPTION'          => $stripCrLf((string)($cfg['smtp_encryption'] ?? 'tls')),
            'MAIL_USERNAME'            => $stripCrLf((string)($cfg['smtp_username'] ?? '')),
            'MAIL_PASSWORD'            => $stripCrLf((string)($cfg['smtp_password'] ?? '')),
            'MAIL_FROM_ADDRESS'        => $stripCrLf((string)($cfg['from_email'] ?? '')),
            'MAIL_FROM_NAME'           => $stripCrLf((string)($cfg['from_name'] ?? '')),
            'COOKIE_SECURE'            => $isHttps ? 'true' : 'false',
            'COOKIE_HTTPONLY'          => 'true',
            'COOKIE_SAMESITE'          => 'Lax',
            'PREFER_MINIFIED_ASSETS'   => 'true',
            'REDIS_ENABLED'            => 'false',
            'API_CORS_ALLOWED_ORIGINS' => $stripCrLf((string)$cfg['app_url']),
        ];

        $lines = ["# NexHire Environment Configuration (Generated by Installer at " . gmdate('Y-m-d\TH:i:s\Z') . ")"];
        foreach ($rawPairs as $k => $v) {
            $formatted = in_array($k, ['APP_ENV', 'APP_DEBUG', 'APP_KEY', 'JWT_SECRET', 'SCRAPER_CRON_TOKEN', 'DB_CHARSET', 'MAIL_ENABLED', 'COOKIE_SECURE', 'COOKIE_HTTPONLY', 'COOKIE_SAMESITE', 'PREFER_MINIFIED_ASSETS', 'REDIS_ENABLED'], true)
                ? $v
                : $quoteVal($v);
            $lines[] = "{$k}={$formatted}";
        }
        return [
            'content'    => implode("\n", $lines) . "\n",
            'pairs'      => $rawPairs,
            'app_key'    => $appKey,
            'jwt_secret' => $jwtSecret,
        ];
    }

    private static function createPdo(string $host, string $port, string $dbName, string $user, string $pass, int $timeout): \PDO {
        if (preg_match('/^[a-zA-Z0-9.\-:]+$/', $host) !== 1 || preg_match('/^[a-zA-Z0-9_\-$]{1,64}$/', $dbName) !== 1) {
            throw new \InvalidArgumentException('Invalid database host or database name.');
        }
        $cleanPort = (string)max(1, min(65535, (int)($port ?: '3306')));
        $portPart = ($cleanPort !== '3306' && $host !== 'localhost') ? ";port={$cleanPort}" : '';
        $dsn = "mysql:host={$host}{$portPart};dbname={$dbName};charset=utf8mb4";
        return new \PDO($dsn, $user, $pass, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_TIMEOUT => $timeout,
            \PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
        ]);
    }

    private static function defineInstallerRuntime(string $root, array $parsed, string $appUrl, string $envMode, string $host, string $port, string $dbName, string $user, string $pass, string $migUser, string $migPass): void {
        $disabledFns = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        $canPutenv = function_exists('putenv') && !in_array('putenv', $disabledFns, true);
        $hasEnvClass = class_exists('\\App\\Core\\Env', false);
        foreach ($parsed as $k => $v) {
            $_ENV[$k] = $v;
            $_SERVER[$k] = $v;
            if ($canPutenv) {
                putenv("{$k}={$v}");
            }
            if ($hasEnvClass) {
                \App\Core\Env::set($k, $v);
            }
        }
        if (!defined('ROOT_PATH')) define('ROOT_PATH', $root);
        if (!defined('APP_PATH')) define('APP_PATH', $root . '/app');
        if (!defined('PUBLIC_PATH')) define('PUBLIC_PATH', $root . '/public');
        if (!defined('APP_ENV')) define('APP_ENV', $envMode);
        if (!defined('APP_DEBUG')) define('APP_DEBUG', false);
        if (!defined('BASE_URL')) define('BASE_URL', $appUrl);
        if (!defined('APP_KEY') && !empty($parsed['APP_KEY'])) define('APP_KEY', $parsed['APP_KEY']);
        if (!defined('DB_HOST')) define('DB_HOST', $host);
        if (!defined('DB_PORT')) define('DB_PORT', $port);
        if (!defined('DB_NAME')) define('DB_NAME', $dbName);
        if (!defined('DB_USER')) define('DB_USER', $user);
        if (!defined('DB_PASS')) define('DB_PASS', $pass);
        if (!defined('DB_MIGRATION_USER')) define('DB_MIGRATION_USER', $migUser !== '' ? $migUser : $user);
        if (!defined('DB_MIGRATION_PASS')) define('DB_MIGRATION_PASS', $migPass !== '' ? $migPass : $pass);
        if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');
        if (!function_exists('env') && is_file($root . '/app/Core/helpers.php')) {
            require_once $root . '/app/Core/helpers.php';
        }
        if (!function_exists('getDB') && is_file($root . '/app/Config/database.php')) {
            require_once $root . '/app/Config/database.php';
        }
        if (!class_exists('Cache', false) && is_file($root . '/app/Core/Cache.php')) {
            require_once $root . '/app/Core/Cache.php';
        }
        if (function_exists('getDB')) {
            getDB(true);
        }
    }

    private static function ensureWritableDirs(string $root): void {
        $dirs = [
            $root . '/writable',
            $root . '/writable/logs',
            $root . '/writable/cache',
            $root . '/writable/cache/pages',
            $root . '/writable/backups',
            $root . '/writable/session',
            $root . '/writable/uploads',
            $root . '/writable/uploads/resumes',
            $root . '/writable/uploads/kyc',
            $root . '/writable/uploads/documents',
            $root . '/writable/uploads/screenshots',
        ];
        foreach ($dirs as $d) {
            if (!is_dir($d)) {
                set_error_handler(static fn (): bool => true);
                try {
                    is_dir($d) || mkdir($d, 0755, true);
                } finally {
                    restore_error_handler();
                }
            }
        }
    }

    private static function upsertSiteSetting(\PDO $pdo, string $key, string $val, string $group): void {
        try {
            $chk = $pdo->prepare("SELECT id FROM site_settings WHERE setting_key = ? LIMIT 1");
            $chk->execute([$key]);
            if ($chk->fetchColumn()) {
                $pdo->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?")->execute([$val, $key]);
            } else {
                $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (?, ?, ?, 'text')")
                    ->execute([$key, $val, $group]);
            }
        } catch (\Throwable $_ignored) {
            error_log('[InstallerService] writeDbSetting skipped for key "' . $key . '": ' . self::sanitizeInstallerError($_ignored->getMessage()));
        }
    }
}
