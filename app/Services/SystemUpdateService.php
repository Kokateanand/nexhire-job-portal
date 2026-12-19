<?php
declare(strict_types=1);

namespace App\Services;

use BackupManager;
use Cache;
use PageCache;
use PDO;
use ParseError;
use Router;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Signed-Package System Updater Service
 *
 * Enforces Ed25519 signature verification, SHA-256 file integrity checks,
 * path-traversal & target-allowlist boundaries, pre-update DB + file backups,
 * maintenance mode, migration execution, health checks, crash recovery, and
 * full automatic or manual rollback.
 */
class SystemUpdateService {
    public const MAX_PACKAGE_BYTES = 52428800;       // 50 MiB upload ceiling
    public const MAX_UNCOMPRESSED_BYTES = 157286400; // 150 MiB zip-bomb ceiling
    public const MAX_FILE_COUNT = 10000;
    public const MIN_FREE_DISK_BYTES = 20971520;     // 20 MiB free headroom minimum
    public const ED25519_PUBLIC_KEY_BYTES = 32;
    public const ED25519_SIGNATURE_BYTES = 64;

    public ?string $publicKeyOverride = null;
    public ?int $maxPackageBytesOverride = null;
    /** @var callable|null */
    public $healthCheckOverride = null;
    /** @var callable|null */
    public $simulateCrashHook = null;
    public bool $abortWithoutRollbackOnCrashHook = false;

    private string $rootPath;

    public function __construct(?string $rootPath = null) {
        $this->rootPath = rtrim(str_replace('\\', '/', $rootPath ?? (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2))), '/');
    }

    public function getUpdatesDir(): string {
        return $this->rootPath . '/writable/updates';
    }

    public function getStagingDir(): string {
        return $this->getUpdatesDir() . '/staging';
    }

    public function getRollbacksDir(): string {
        return $this->getUpdatesDir() . '/rollbacks';
    }

    public function getLockFilePath(): string {
        return $this->getUpdatesDir() . '/update.lock';
    }

    public function getActiveJournalPath(): string {
        return $this->getUpdatesDir() . '/active_update.json';
    }

    public function getMaxPackageBytes(): int {
        if ($this->maxPackageBytesOverride !== null && $this->maxPackageBytesOverride > 0) {
            return $this->maxPackageBytesOverride;
        }
        $cfg = $this->loadConfig();
        return max(1024, (int)($cfg['max_package_bytes'] ?? self::MAX_PACKAGE_BYTES));
    }

    /**
     * @return array<string, mixed>
     */
    public function loadConfig(): array {
        $cfgFile = $this->rootPath . '/app/Config/update.php';
        if (is_file($cfgFile)) {
            $loaded = require $cfgFile;
            if (is_array($loaded)) {
                return $loaded;
            }
        }
        return [];
    }

    /**
     * Ensure writable/updates/* directories exist outside the web root with deny-all guards.
     */
    public function ensureDirectories(): void {
        $denyHt = "Require all denied\nOptions -Indexes -ExecCGI\n";
        $guardHtml = '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><h1>Directory access is forbidden.</h1></body></html>';
        foreach ([$this->getUpdatesDir(), $this->getStagingDir(), $this->getRollbacksDir()] as $dir) {
            if (!nhEnsureDir($dir, 0755)) {
                throw new RuntimeException("Unable to create protected updates directory: {$dir}");
            }
            if (!is_file($dir . '/.htaccess')) {
                nhWriteFileAtomic($dir . '/.htaccess', $denyHt, 0644);
            }
            if (!is_file($dir . '/index.html')) {
                nhWriteFileAtomic($dir . '/index.html', $guardHtml, 0644);
            }
        }
    }

    public function isSodiumAvailable(): bool {
        $this->loadComposerAutoloadIfNeeded();
        return function_exists('sodium_crypto_sign_verify_detached')
            || class_exists('ParagonIE_Sodium_Compat');
    }

    public function isPublicKeyConfigured(): bool {
        try {
            $this->decodePublicKeyBinary();
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Read configured installed version metadata cleanly.
     *
     * @return array<string, mixed>
     */
    public function readVersionMetadata(): array {
        $metaPath = $this->rootPath . '/version_metadata.json';
        if (!is_file($metaPath)) {
            return [
                'version'      => defined('APP_VERSION') ? APP_VERSION : '0.0.0',
                'next_version' => '0.0.1',
                'changelog'    => '',
                'versions'     => [],
                'last_update'  => '',
            ];
        }
        $decoded = json_decode(nhReadFile($metaPath) ?? '', true);
        if (!is_array($decoded)) {
            return [
                'version'      => defined('APP_VERSION') ? APP_VERSION : '0.0.0',
                'next_version' => '0.0.1',
                'changelog'    => '',
                'versions'     => [],
                'last_update'  => '',
            ];
        }
        if (empty($decoded['version']) && !empty($decoded['versions'][0]['version'])) {
            $decoded['version'] = (string)$decoded['versions'][0]['version'];
        }
        if (empty($decoded['version'])) {
            $decoded['version'] = defined('APP_VERSION') ? APP_VERSION : '0.0.0';
        }
        return $decoded;
    }

    public function getInstalledVersion(): string {
        $meta = $this->readVersionMetadata();
        return trim((string)($meta['version'] ?? '0.0.0')) ?: '0.0.0';
    }

    /**
     * Return interrupted update journal if an earlier update aborted abnormally and lock is free.
     *
     * @return array<string, mixed>|null
     */
    public function getInterruptedUpdate(): ?array {
        $journalPath = $this->getActiveJournalPath();
        if (!is_file($journalPath)) {
            return null;
        }
        $raw = nhReadFile($journalPath) ?? '';
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return null;
        }
        return $data;
    }

    /**
     * Verify an already-staged ZIP package thoroughly BEFORE touching any application file or DB.
     *
     * @return array<string, mixed>
     */
    public function verifyPackage(string $zipPath): array {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP ZipArchive extension is required for signed system updates.');
        }
        if (!is_file($zipPath) || !is_readable($zipPath)) {
            throw new RuntimeException('Staged update package file is missing or unreadable.');
        }

        $zipSize = (int)filesize($zipPath);
        $maxBytes = $this->getMaxPackageBytes();
        if ($zipSize <= 0) {
            throw new RuntimeException('Update package file is empty.');
        }
        if ($zipSize > $maxBytes) {
            throw new RuntimeException("Update package exceeds maximum allowed size ({$maxBytes} bytes).");
        }

        $pubKeyBin = $this->decodePublicKeyBinary();

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Invalid or corrupted ZIP archive.');
        }

        try {
            $cfg = $this->loadConfig();
            $maxFiles = max(3, (int)($cfg['max_file_count'] ?? self::MAX_FILE_COUNT));
            $maxUncompressed = max(10240, (int)($cfg['max_uncompressed_bytes'] ?? self::MAX_UNCOMPRESSED_BYTES));

            if ($zip->numFiles < 3 || $zip->numFiles > $maxFiles) {
                throw new RuntimeException("Package entry count ({$zip->numFiles}) is outside valid bounds.");
            }

            $scan = $this->scanAndValidateZipEntries($zip, $maxUncompressed);
            $manifestIndex = $scan['manifest_index'];
            $sigIndex = $scan['signature_index'];
            if ($manifestIndex === null || $sigIndex === null) {
                throw new RuntimeException('Update package must contain manifest.json and signature.sig at archive root.');
            }

            $manifestRaw = $this->readBoundedEntry($zip, $manifestIndex, 5242880, 'manifest.json');
            $sigRaw = $this->readBoundedEntry($zip, $sigIndex, 2048, 'signature.sig');

            if (!$this->verifyDetachedSignature($manifestRaw, $sigRaw, $pubKeyBin)) {
                throw new RuntimeException('Cryptographic signature verification FAILED (Ed25519 signature invalid).');
            }

            $manifest = $this->parseAndValidateManifest($manifestRaw);
            $installedVersion = $this->getInstalledVersion();
            $this->assertVersionCompatible($manifest, $installedVersion);
            $this->assertSufficientDiskSpace($scan['total_uncompressed'], $zipSize);

            $verifiedFiles = $this->verifyManifestFilePayloads($zip, $manifest['files'], $scan['entries'], $maxUncompressed);
            $migrations = $this->validateManifestMigrations($manifest['migrations'] ?? [], $verifiedFiles);

            return [
                'manifest'         => $manifest,
                'from_version'     => $installedVersion,
                'to_version'       => (string)$manifest['version'],
                'changelog'        => (string)$manifest['changelog'],
                'files'            => $verifiedFiles,
                'migrations'       => $migrations,
                'total_bytes'      => $scan['total_uncompressed'],
                'files_count'      => count($verifiedFiles),
                'package_sha256'   => (string)hash_file('sha256', $zipPath),
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Validate a single target path inside the update archive against the strict allowlist/denylist.
     */
    public static function validateTargetPath(string $rawPath): string {
        if ($rawPath === '' || strlen($rawPath) > 512) {
            throw new RuntimeException('Package contains an empty or overly long path.');
        }
        if (str_contains($rawPath, "\0") || preg_match('/[\x00-\x1F\x7F]/', $rawPath) === 1) {
            throw new RuntimeException('Package contains null byte or control characters in path.');
        }
        if (str_contains($rawPath, '\\')) {
            throw new RuntimeException("Package path uses disallowed backslash separator: {$rawPath}");
        }
        if (str_starts_with($rawPath, '/')) {
            throw new RuntimeException("Absolute path rejected: {$rawPath}");
        }
        if (preg_match('/^[A-Za-z]:/', $rawPath) === 1) {
            throw new RuntimeException("Drive-letter path rejected: {$rawPath}");
        }
        if (str_contains($rawPath, '..')) {
            throw new RuntimeException("Path traversal ('..') rejected: {$rawPath}");
        }

        $segments = explode('/', $rawPath);
        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..' || $seg !== trim($seg) || str_ends_with($seg, '.')) {
                throw new RuntimeException("Invalid path segment in package entry: {$rawPath}");
            }
        }

        // Explicit Denylist (always checked BEFORE allowlist)
        $lower = strtolower($rawPath);
        $base = strtolower(basename($rawPath));
        if ($base === '.env' || str_starts_with($base, '.env.') || str_ends_with($base, '.env')) {
            throw new RuntimeException("Writing .env files is strictly forbidden: {$rawPath}");
        }
        if ($lower === 'writable' || str_starts_with($lower, 'writable/')) {
            throw new RuntimeException("Writing into writable/ is strictly forbidden: {$rawPath}");
        }
        if ($lower === 'public/uploads' || str_starts_with($lower, 'public/uploads/')) {
            throw new RuntimeException("Writing into public/uploads/ is strictly forbidden: {$rawPath}");
        }
        if ($lower === 'public/screenshots' || str_starts_with($lower, 'public/screenshots/')) {
            throw new RuntimeException("Writing into public/screenshots/ is strictly forbidden: {$rawPath}");
        }
        if (preg_match('#(^|/)uploads/.*\.htaccess$#i', $rawPath) === 1 || ($base === '.htaccess' && str_contains($lower, 'uploads'))) {
            throw new RuntimeException("Modifying .htaccess inside uploads is strictly forbidden: {$rawPath}");
        }
        if (preg_match('#(^|/)backups(/|$)#i', $rawPath) === 1) {
            throw new RuntimeException("Writing into backups directories is strictly forbidden: {$rawPath}");
        }
        if (in_array($base, ['.htaccess', '.htpasswd', '.user.ini', '.gitignore'], true)) {
            throw new RuntimeException("Modifying server access or git dotfiles is forbidden: {$rawPath}");
        }

        // Strict Allowlist: app/, public/ (non-uploads), database/migrations/, vendor/, cron files
        if (str_starts_with($rawPath, 'app/')) {
            return $rawPath;
        }
        if (str_starts_with($rawPath, 'public/')) {
            return $rawPath;
        }
        if (str_starts_with($rawPath, 'database/migrations/')) {
            $migName = basename($rawPath);
            if ($rawPath !== 'database/migrations/' . $migName || !BackupManager::isRunnableMigrationFile($migName)) {
                throw new RuntimeException("Disallowed migration file path or name: {$rawPath}");
            }
            return $rawPath;
        }
        if (str_starts_with($rawPath, 'vendor/')) {
            return $rawPath;
        }
        if (str_starts_with($rawPath, 'cron/') || preg_match('/^cron_[a-zA-Z0-9_]+\.php$/', $rawPath) === 1 || preg_match('#^bin/cron_[a-zA-Z0-9_]+\.php$#', $rawPath) === 1) {
            return $rawPath;
        }

        throw new RuntimeException("Target path outside allowed directories: {$rawPath}");
    }

    /**
     * Verify, back up DB + replaced files, apply files & migrations, run health check, and auto-rollback on error.
     *
     * @param array{id?:int,email?:string,role?:string} $actor
     * @return array<string, mixed>
     */
    public function applyStagedPackage(string $stagedZipPath, string $originalFilename, array $actor = []): array {
        $this->ensureDirectories();
        $lock = $this->acquireLock();
        if ($lock === false) {
            nhSafeUnlink($stagedZipPath);
            return [
                'success'     => false,
                'status_code' => 409,
                'error'       => 'Another system update is currently in progress. Double-click or concurrent execution blocked.',
            ];
        }

        $actorId = (int)($actor['id'] ?? 0);
        $actorEmail = trim((string)($actor['email'] ?? 'admin'));

        try {
            if ($this->getInterruptedUpdate() !== null) {
                nhSafeUnlink($stagedZipPath);
                return [
                    'success'     => false,
                    'status_code' => 409,
                    'error'       => 'An earlier update was interrupted before completion. Please run "Recover / Rollback Interrupted Update" before applying a new package.',
                ];
            }

            try {
                $verified = $this->verifyPackage($stagedZipPath);
            } catch (Throwable $e) {
                nhSafeUnlink($stagedZipPath);
                $this->recordAudit('system_update_rejected', 'Signed update package rejected: ' . $e->getMessage(), null, [
                    'package' => basename($originalFilename),
                    'error'   => $e->getMessage(),
                ], $actorId, $actorEmail);
                return ['success' => false, 'status_code' => 422, 'error' => $e->getMessage()];
            }

            return $this->executeVerifiedUpdate($stagedZipPath, $originalFilename, $verified, $actorId, $actorEmail);
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Recover cleanly from a simulated or real interrupted update recorded in active_update.json.
     *
     * @param array{id?:int,email?:string} $actor
     * @return array<string, mixed>
     */
    public function recoverInterruptedUpdate(array $actor = []): array {
        $this->ensureDirectories();
        $lock = $this->acquireLock();
        if ($lock === false) {
            return ['success' => false, 'status_code' => 409, 'error' => 'Update lock is currently active; wait for running operation to finish.'];
        }

        $actorId = (int)($actor['id'] ?? 0);
        $actorEmail = trim((string)($actor['email'] ?? 'admin'));

        try {
            $journal = $this->getInterruptedUpdate();
            if ($journal === null) {
                return ['success' => false, 'status_code' => 404, 'error' => 'No interrupted update state found on disk.'];
            }

            $fileZip = (string)($journal['file_backup_zip'] ?? '');
            $dbBackup = (string)($journal['db_backup_file'] ?? '');
            $fromVer = (string)($journal['from_version'] ?? $this->getInstalledVersion());
            $toVer = (string)($journal['to_version'] ?? 'unknown');
            $updateId = (int)($journal['db_record_id'] ?? 0);
            $wasMaint = !empty($journal['was_already_maintenance']);

            $rollbackRes = $this->performRollbackFromArtifacts(
                $fileZip,
                $dbBackup,
                $fromVer,
                $toVer,
                'Recovered and rolled back interrupted system update.',
                $actorId,
                $actorEmail,
                $updateId,
                false
            );

            $this->cleanupAfterUpdate('', !$wasMaint);
            if ($rollbackRes['success']) {
                return [
                    'success'      => true,
                    'from_version' => $fromVer,
                    'to_version'   => $toVer,
                    'message'      => "Interrupted update to v{$toVer} was cleanly rolled back to v{$fromVer}. Files and database restored.",
                ];
            }
            return ['success' => false, 'status_code' => 500, 'error' => (string)($rollbackRes['error'] ?? 'Recovery rollback failed.')];
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Roll back the most recently applied successful update using its saved file + DB snapshots.
     *
     * @param array{id?:int,email?:string} $actor
     * @return array<string, mixed>
     */
    public function rollbackLastUpdate(array $actor = []): array {
        $this->ensureDirectories();
        $lock = $this->acquireLock();
        if ($lock === false) {
            return ['success' => false, 'status_code' => 409, 'error' => 'Another update operation is currently in progress.'];
        }

        $actorId = (int)($actor['id'] ?? 0);
        $actorEmail = trim((string)($actor['email'] ?? 'admin'));

        try {
            $db = $this->db();
            $this->ensureSystemUpdatesSchema($db);
            $row = $db->query(
                "SELECT * FROM `system_updates` WHERE `status` = 'success' AND COALESCE(`file_backup_zip`, '') != '' AND COALESCE(`db_backup_file`, '') != '' ORDER BY `id` DESC LIMIT 1"
            )->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                return ['success' => false, 'status_code' => 404, 'error' => 'No rollbackable system update with intact file and database snapshots was found.'];
            }

            $wasMaint = BackupManager::isMaintenanceMode();
            BackupManager::enableMaintenanceMode(['reason' => 'Rolling back update v' . ($row['to_version'] ?? $row['version'])]);

            try {
                $fromVer = (string)($row['from_version'] ?: 'unknown');
                $toVer = (string)($row['to_version'] ?: $row['version']);
                $res = $this->performRollbackFromArtifacts(
                    (string)$row['file_backup_zip'],
                    (string)$row['db_backup_file'],
                    $fromVer,
                    $toVer,
                    'Manual super-admin rollback of system update v' . $toVer . ' back to v' . $fromVer,
                    $actorId,
                    $actorEmail,
                    (int)$row['id'],
                    true
                );

                if (!$wasMaint) {
                    BackupManager::disableMaintenanceMode();
                }
                return $res + ['from_version' => $fromVer, 'to_version' => $toVer];
            } catch (Throwable $e) {
                if (!$wasMaint) {
                    BackupManager::disableMaintenanceMode();
                }
                return ['success' => false, 'status_code' => 500, 'error' => 'Rollback failed: ' . $e->getMessage()];
            }
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Execute full health check: one DB query, home (/), login (/login), and admin dashboard (/admin/dashboard).
     *
     * @param array<int, string> $touchedFiles
     * @return array<string, mixed>
     */
    public function runHealthCheck(array $touchedFiles = []): array {
        if ($this->healthCheckOverride !== null) {
            $customResult = call_user_func($this->healthCheckOverride, $touchedFiles);
            if (!is_array($customResult) || empty($customResult['healthy'])) {
                $reason = is_array($customResult) ? (string)($customResult['error'] ?? 'Custom health check failed') : 'Health check failed';
                throw new RuntimeException($reason);
            }
            return $customResult;
        }

        // 1. Validate syntax on all updated PHP files & core dispatchers + invalidate OPcache
        $coreHealthFiles = [
            'app/Core/App.php',
            'app/Core/Router.php',
            'app/Config/routes/web.php',
            'app/Config/routes/admin.php',
            'app/Controllers/PageController.php',
            'app/Controllers/AuthController.php',
            'app/Controllers/AdminController.php',
            'app/Controllers/AdminSystemController.php',
            'app/Controllers/Admin/AdminSystemTrait.php',
            'app/Controllers/Admin/System/AdminMaintenanceTrait.php',
        ];
        foreach (array_unique(array_merge($touchedFiles, $coreHealthFiles)) as $rel) {
            if (str_ends_with(strtolower($rel), '.php')) {
                $abs = $this->rootPath . '/' . $rel;
                if (is_file($abs)) {
                    $this->assertValidPhpSyntax(nhReadFile($abs) ?? '', $rel);
                    if (in_array($rel, $touchedFiles, true)) {
                        nhSafeOpcacheInvalidate($abs);
                    }
                }
            }
        }

        // 2. Database Query Health Check
        $db = $this->db();
        $ping = (int)$db->query('SELECT 1')->fetchColumn();
        $settingsCount = (int)$db->query('SELECT COUNT(*) FROM `site_settings`')->fetchColumn();
        $usersCount = (int)$db->query('SELECT COUNT(*) FROM `users`')->fetchColumn();
        if ($ping !== 1 || $settingsCount < 0 || $usersCount < 0) {
            throw new RuntimeException('Database health query returned invalid state.');
        }

        // 3. Verify core application routes render cleanly (home /, login /login, admin dashboard /admin/dashboard)
        // Snapshot request/flash state so health rendering never consumes flashes or emits PJAX headers
        $savedMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $savedPjax = $_SERVER['HTTP_X_PJAX'] ?? null;
        $savedFrag = $_SERVER['HTTP_X_FRAGMENT'] ?? null;
        $savedTabNav = $_SERVER['HTTP_X_TAB_NAV'] ?? null;
        $savedGetFrag = $_GET['_fragment'] ?? null;
        $savedFlash = class_exists('Session') && \Session::hasFlash() ? \Session::getFlash() : [];

        $_SERVER['REQUEST_METHOD'] = 'POST'; // avoid closing active session during Controller::view()
        unset($_SERVER['HTTP_X_PJAX'], $_SERVER['HTTP_X_FRAGMENT'], $_SERVER['HTTP_X_TAB_NAV'], $_GET['_fragment']);

        try {
            $this->verifyRouteHealth('home', '/');
            $this->verifyRouteHealth('login', '/login');
            $this->verifyRouteHealth('admin_dashboard', '/admin/dashboard');
        } finally {
            $_SERVER['REQUEST_METHOD'] = $savedMethod;
            if ($savedPjax !== null) {
                $_SERVER['HTTP_X_PJAX'] = $savedPjax;
            }
            if ($savedFrag !== null) {
                $_SERVER['HTTP_X_FRAGMENT'] = $savedFrag;
            }
            if ($savedTabNav !== null) {
                $_SERVER['HTTP_X_TAB_NAV'] = $savedTabNav;
            }
            if ($savedGetFrag !== null) {
                $_GET['_fragment'] = $savedGetFrag;
            }
            if (class_exists('Session')) {
                \Session::clearFlash();
                foreach ($savedFlash as $fType => $fMsgs) {
                    foreach ((array)$fMsgs as $fMsg) {
                        \Session::flash((string)$fType, (string)$fMsg);
                    }
                }
            }
        }

        return [
            'healthy' => true,
            'checks'  => [
                'db_query'        => 'ok',
                'home'            => 'ok',
                'login'           => 'ok',
                'admin_dashboard' => 'ok',
            ],
        ];
    }

    /**
     * Execute verified update steps: maintenance mode, DB+file backup, atomic apply, migrations, health check.
     *
     * @param array<string, mixed> $verified
     * @return array<string, mixed>
     */
    private function executeVerifiedUpdate(
        string $stagedZipPath,
        string $originalFilename,
        array $verified,
        int $actorId,
        string $actorEmail
    ): array {
        $fromVer = (string)$verified['from_version'];
        $toVer = (string)$verified['to_version'];
        $changelog = (string)$verified['changelog'];
        /** @var array<string, string> $filesMap */
        $filesMap = $verified['files'];

        try {
            $this->assertNoFilesystemSymlinks(array_keys($filesMap));
        } catch (Throwable $e) {
            nhSafeUnlink($stagedZipPath);
            return ['success' => false, 'status_code' => 422, 'error' => $e->getMessage()];
        }

        $db = $this->db();
        $this->ensureSystemUpdatesSchema($db);
        $updateId = $this->insertInitialUpdateRow(
            $db,
            $actorId,
            $actorEmail,
            $fromVer,
            $toVer,
            $changelog,
            basename($originalFilename),
            (string)$verified['package_sha256'],
            (int)$verified['files_count']
        );

        $wasMaint = BackupManager::isMaintenanceMode();
        BackupManager::enableMaintenanceMode([
            'reason' => "Applying signed system update v{$toVer}",
            'version' => $toVer,
        ]);
        $this->purgeAllCaches();

        $fileBackupZip = '';
        $dbBackupFile = '';

        try {
            require_once $this->rootPath . '/app/Core/BackupManager.php';
            $safeTag = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $toVer) ?: 'update';
            $dbBackup = BackupManager::createBackup('preupdate_safety_v' . $safeTag, 'database', false);
            if (empty($dbBackup['success']) || empty($dbBackup['file'])) {
                throw new RuntimeException('Pre-update database backup failed: ' . (string)$dbBackup['error']);
            }
            $dbBackupFile = (string)$dbBackup['file'];

            $fileSnap = $this->createFileBackupArchive(array_keys($filesMap), $fromVer, $toVer);
            $fileBackupZip = $fileSnap['zip_name'];

            $this->attachBackupsToUpdateRow($db, $updateId, $dbBackupFile, $fileBackupZip);

            $journal = [
                'db_record_id'           => $updateId,
                'from_version'           => $fromVer,
                'to_version'             => $toVer,
                'admin_user_id'          => $actorId,
                'admin_email'            => $actorEmail,
                'db_backup_file'         => $dbBackupFile,
                'file_backup_zip'        => $fileBackupZip,
                'replaced_files'         => $fileSnap['replaced_files'],
                'new_files'              => $fileSnap['new_files'],
                'was_already_maintenance' => $wasMaint,
                'state'                  => 'applying_files',
                'started_at'             => date('c'),
            ];
            $this->writeActiveJournal($journal);

            // Step A: Atomic file copy from verified staged archive
            $this->applyVerifiedFilesFromZip($stagedZipPath, array_keys($filesMap));
            if ($this->simulateCrashHook !== null) {
                if (defined('NEXHIRE_TEST_MODE') && NEXHIRE_TEST_MODE === true && $this->abortWithoutRollbackOnCrashHook) {
                    call_user_func($this->simulateCrashHook, 'after_files', $journal);
                    nhSafeUnlink($stagedZipPath);
                    return [
                        'success'     => false,
                        'status_code' => 500,
                        'aborted'     => true,
                        'error'       => 'Simulated abrupt process interruption (active_update.json retained for recovery).',
                    ];
                }
                call_user_func($this->simulateCrashHook, 'after_files', $journal);
            }

            // Step B: Pending migrations
            $journal['state'] = 'running_migrations';
            $this->writeActiveJournal($journal);
            $migrationsRun = $this->runPendingMigrationsStrictly($db);

            // Step C: Clear caches & run health check
            $this->purgeAllCaches();
            $journal['state'] = 'health_check';
            $this->writeActiveJournal($journal);
            $health = $this->runHealthCheck(array_keys($filesMap));

            // Step D: Persist metadata + update history ONLY after all checks pass
            $this->updateVersionMetadataFile($toVer, $changelog);
            $this->markUpdateSuccess($db, $updateId, $migrationsRun);
            $this->recordAudit('system_update_applied', "Applied signed update from v{$fromVer} to v{$toVer}.", $updateId, [
                'from_version'    => $fromVer,
                'to_version'      => $toVer,
                'files_count'     => count($filesMap),
                'migrations_run'  => $migrationsRun,
                'db_backup_file'  => $dbBackupFile,
                'file_backup_zip' => $fileBackupZip,
                'health'          => $health['checks'] ?? [],
            ], $actorId, $actorEmail);

            $this->cleanupAfterUpdate($stagedZipPath, !$wasMaint);
            return [
                'success'         => true,
                'update_id'       => $updateId,
                'from_version'    => $fromVer,
                'to_version'      => $toVer,
                'files_count'     => count($filesMap),
                'migrations_run'  => $migrationsRun,
                'db_backup_file'  => $dbBackupFile,
                'file_backup_zip' => $fileBackupZip,
            ];
        } catch (Throwable $e) {
            $errMsg = $e->getMessage();
            $rolledBack = false;
            $rbErr = '';
            if ($fileBackupZip !== '' && $dbBackupFile !== '') {
                $rb = $this->performRollbackFromArtifacts(
                    $fileBackupZip,
                    $dbBackupFile,
                    $fromVer,
                    $toVer,
                    'Automatic rollback triggered: ' . $errMsg,
                    $actorId,
                    $actorEmail,
                    $updateId,
                    false
                );
                $rolledBack = !empty($rb['success']);
                $rbErr = (string)($rb['error'] ?? '');
            } else {
                $this->markUpdateFailed($db, $updateId, $errMsg);
            }

            $this->cleanupAfterUpdate($stagedZipPath, !$wasMaint);
            $fullErr = $rolledBack
                ? "Update failed ({$errMsg}). Files and database were automatically restored to v{$fromVer}."
                : "Update failed ({$errMsg})" . ($rbErr !== '' ? "; Rollback error: {$rbErr}" : '.');

            return [
                'success'     => false,
                'status_code' => 500,
                'rolled_back' => $rolledBack,
                'error'       => $fullErr,
            ];
        }
    }

    /**
     * Scan zip entries BEFORE reading payloads: rejects traversal, drive letters, null bytes, symlinks, duplicates, bombs.
     *
     * @return array{entries: array<string, int>, manifest_index: ?int, signature_index: ?int, total_uncompressed: int}
     */
    private function scanAndValidateZipEntries(ZipArchive $zip, int $maxUncompressed): array {
        $entries = [];
        $manifestIdx = null;
        $sigIdx = null;
        $totalUncompressed = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i, ZipArchive::FL_UNCHANGED);
            if (!is_array($stat)) {
                throw new RuntimeException("Unable to inspect zip entry at index {$i}.");
            }
            $name = (string)$stat['name'];
            $size = (int)$stat['size'];
            if ($size < 0) {
                throw new RuntimeException("Negative entry size in zip: {$name}");
            }
            $totalUncompressed += $size;
            if ($totalUncompressed > $maxUncompressed) {
                throw new RuntimeException("Uncompressed package payload exceeds security ceiling ({$maxUncompressed} bytes).");
            }

            // Detect Unix symlinks, Windows reparse points, or special devices via external attributes
            $opsys = 0;
            $attr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
                $unixMode = ($attr >> 16) & 0170000;
                if ($unixMode === 0120000) {
                    throw new RuntimeException("Rejected symlink entry inside package: {$name}");
                }
                if (in_array($opsys, [ZipArchive::OPSYS_DOS, ZipArchive::OPSYS_WINDOWS_NTFS], true) && ($attr & 0x0400) !== 0) {
                    throw new RuntimeException("Rejected Windows reparse-point/symlink entry inside package: {$name}");
                }
                if ($opsys === ZipArchive::OPSYS_UNIX && $unixMode !== 0 && $unixMode !== 0100000 && $unixMode !== 0040000) {
                    throw new RuntimeException("Rejected non-regular file entry in package: {$name}");
                }
            }

            if (str_ends_with($name, '/')) {
                $trimmedDir = rtrim($name, '/');
                if ($trimmedDir !== '') {
                    $this->assertSafeDirectoryEntry($trimmedDir);
                }
                continue;
            }

            if ($name === 'manifest.json') {
                if ($manifestIdx !== null) {
                    throw new RuntimeException('Duplicate manifest.json entry in archive.');
                }
                $manifestIdx = $i;
                continue;
            }
            if ($name === 'signature.sig') {
                if ($sigIdx !== null) {
                    throw new RuntimeException('Duplicate signature.sig entry in archive.');
                }
                $sigIdx = $i;
                continue;
            }

            $validPath = self::validateTargetPath($name);
            if (isset($entries[$validPath])) {
                throw new RuntimeException("Duplicate zip entry detected: {$validPath}");
            }
            $entries[$validPath] = $i;
        }

        return [
            'entries'            => $entries,
            'manifest_index'     => $manifestIdx,
            'signature_index'    => $sigIdx,
            'total_uncompressed' => $totalUncompressed,
        ];
    }

    private function assertSafeDirectoryEntry(string $dirPath): void {
        if (
            str_contains($dirPath, "\0")
            || str_contains($dirPath, '\\')
            || str_contains($dirPath, '..')
            || str_starts_with($dirPath, '/')
            || preg_match('/^[A-Za-z]:/', $dirPath) === 1
        ) {
            throw new RuntimeException("Unsafe directory path rejected: {$dirPath}");
        }
        foreach (explode('/', $dirPath) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..' || $seg !== trim($seg) || str_ends_with($seg, '.')) {
                throw new RuntimeException("Unsafe directory segment rejected: {$dirPath}");
            }
        }
    }

    private function readBoundedEntry(ZipArchive $zip, int $index, int $maxBytes, string $label): string {
        $stat = $zip->statIndex($index, ZipArchive::FL_UNCHANGED);
        $size = is_array($stat) ? (int)$stat['size'] : 0;
        if ($size <= 0 || $size > $maxBytes) {
            throw new RuntimeException("Entry {$label} has invalid size ({$size} bytes).");
        }
        $raw = $zip->getFromIndex($index);
        if (!is_string($raw) || strlen($raw) > $maxBytes) {
            throw new RuntimeException("Unable to read {$label} cleanly from archive.");
        }
        return $raw;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseAndValidateManifest(string $manifestRaw): array {
        $data = json_decode($manifestRaw, true);
        if (!is_array($data)) {
            throw new RuntimeException('manifest.json is not valid JSON.');
        }

        $version = trim((string)($data['version'] ?? ''));
        $minVersion = trim((string)($data['min_version'] ?? ''));
        $changelog = trim((string)($data['changelog'] ?? ''));
        $files = $data['files'] ?? null;
        $migrations = $data['migrations'] ?? [];

        if (!preg_match('/^\d+\.\d+\.\d+(?:-[a-zA-Z0-9._-]+)?$/', $version)) {
            throw new RuntimeException('manifest.json version is missing or invalid semver.');
        }
        if ($minVersion !== '' && !preg_match('/^\d+\.\d+\.\d+(?:-[a-zA-Z0-9._-]+)?$/', $minVersion)) {
            throw new RuntimeException('manifest.json min_version is invalid semver.');
        }
        if (!is_array($files) || empty($files)) {
            throw new RuntimeException('manifest.json must declare a non-empty files list.');
        }
        if (!is_array($migrations)) {
            throw new RuntimeException('manifest.json migrations must be an array.');
        }

        $normalizedFiles = [];
        foreach ($files as $k => $v) {
            if (is_array($v)) {
                $p = (string)($v['path'] ?? $k);
                $h = strtolower(trim((string)($v['sha256'] ?? '')));
            } else {
                $p = (string)$k;
                $h = strtolower(trim((string)$v));
            }
            $validP = self::validateTargetPath($p);
            if (!preg_match('/^[a-f0-9]{64}$/', $h)) {
                throw new RuntimeException("manifest.json contains invalid SHA-256 checksum for {$validP}.");
            }
            $normalizedFiles[$validP] = $h;
        }

        $data['version'] = $version;
        $data['min_version'] = $minVersion;
        $data['changelog'] = $changelog;
        $data['files'] = $normalizedFiles;
        return $data;
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function assertVersionCompatible(array $manifest, string $installedVersion): void {
        $target = (string)$manifest['version'];
        if (!version_compare($target, $installedVersion, '>')) {
            throw new RuntimeException("Package version v{$target} must be newer than installed version v{$installedVersion}.");
        }
        $minVer = trim((string)($manifest['min_version'] ?? ''));
        if ($minVer !== '' && version_compare($installedVersion, $minVer, '<')) {
            throw new RuntimeException("Installed version v{$installedVersion} is below minimum required version v{$minVer} for this package.");
        }
    }

    private function assertSufficientDiskSpace(int $uncompressedBytes, int $zipBytes): void {
        $cfg = $this->loadConfig();
        $minFree = max(self::MIN_FREE_DISK_BYTES, (int)($cfg['min_free_disk_bytes'] ?? self::MIN_FREE_DISK_BYTES));
        $needed = max($minFree, ($uncompressedBytes * 2) + $zipBytes + 10485760);
        $rootPath = $this->rootPath;
        $free = nhStreamCall(static fn (): float|false => disk_free_space($rootPath), $_);
        if ($free !== false && $free < $needed) {
            throw new RuntimeException("Insufficient free disk space to apply update cleanly (need {$needed} bytes, available {$free} bytes).");
        }
    }

    /**
     * @param array<string, string> $manifestFiles
     * @param array<string, int> $zipEntries
     * @return array<string, string>
     */
    private function verifyManifestFilePayloads(ZipArchive $zip, array $manifestFiles, array $zipEntries, int $maxUncompressed = self::MAX_UNCOMPRESSED_BYTES): array {
        // Ensure zero un-manifested files exist inside the archive
        foreach (array_keys($zipEntries) as $entryPath) {
            if (!isset($manifestFiles[$entryPath])) {
                throw new RuntimeException("Unlisted file detected in package archive: {$entryPath}");
            }
        }

        $actualTotalBytes = 0;
        foreach ($manifestFiles as $relPath => $expectedSha256) {
            if (!isset($zipEntries[$relPath])) {
                throw new RuntimeException("File listed in manifest.json is missing from zip: {$relPath}");
            }
            $content = $zip->getFromIndex($zipEntries[$relPath]);
            if (!is_string($content)) {
                throw new RuntimeException("Unable to read payload entry from archive: {$relPath}");
            }
            $actualTotalBytes += strlen($content);
            if ($actualTotalBytes > $maxUncompressed) {
                throw new RuntimeException("Actual decompressed package payload exceeds security ceiling ({$maxUncompressed} bytes).");
            }
            $actualSha = hash('sha256', $content);
            if (!hash_equals($expectedSha256, $actualSha)) {
                throw new RuntimeException("SHA-256 verification failed for {$relPath} (file tampered or corrupted).");
            }
            if (str_ends_with(strtolower($relPath), '.php')) {
                $this->assertValidPhpSyntax($content, $relPath);
            }
        }

        return $manifestFiles;
    }

    /**
     * @param array<int, mixed> $migrations
     * @param array<string, string> $verifiedFiles
     * @return array<int, string>
     */
    private function validateManifestMigrations(array $migrations, array $verifiedFiles): array {
        $clean = [];
        foreach ($migrations as $m) {
            if (!is_string($m)) {
                throw new RuntimeException('manifest.json migrations entries must be path strings.');
            }
            $valid = self::validateTargetPath($m);
            if (!str_starts_with($valid, 'database/migrations/')) {
                throw new RuntimeException("Invalid migration path in manifest.json: {$valid}");
            }
            if (!isset($verifiedFiles[$valid])) {
                throw new RuntimeException("Migration listed in manifest.json missing from signed files map: {$valid}");
            }
            $clean[] = $valid;
        }
        return $clean;
    }

    private function assertValidPhpSyntax(string $code, string $relPath): void {
        try {
            $tokens = token_get_all($code, TOKEN_PARSE);
            if (empty($tokens) && trim($code) !== '') {
                throw new RuntimeException("Unable to tokenize {$relPath}");
            }
        } catch (ParseError $e) {
            throw new RuntimeException("PHP syntax error in {$relPath}: " . $e->getMessage());
        }
    }

    private function loadComposerAutoloadIfNeeded(): void {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        $autoload = $this->rootPath . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
    }

    private function decodePublicKeyBinary(): string {
        $raw = $this->publicKeyOverride;
        if ($raw === null || trim($raw) === '') {
            $envVal = function_exists('env') ? trim((string)env('UPDATE_PUBLIC_KEY', '')) : '';
            $cfgVal = trim((string)($this->loadConfig()['public_key'] ?? ''));
            $raw = $envVal !== '' ? $envVal : $cfgVal;
        }
        $raw = trim((string)$raw);
        if ($raw === '' || str_contains(strtoupper($raw), 'CHANGE_ME')) {
            throw new RuntimeException('Update public verifying key (UPDATE_PUBLIC_KEY) is not configured.');
        }

        if (strlen($raw) === self::ED25519_PUBLIC_KEY_BYTES && !ctype_xdigit($raw)) {
            return $raw;
        }
        if (strlen($raw) === 64 && ctype_xdigit($raw)) {
            $bin = hex2bin($raw);
            if ($bin !== false && strlen($bin) === self::ED25519_PUBLIC_KEY_BYTES) {
                return $bin;
            }
        }
        $b64 = base64_decode($raw, true);
        if ($b64 !== false && strlen($b64) === self::ED25519_PUBLIC_KEY_BYTES) {
            return $b64;
        }

        throw new RuntimeException('Configured Ed25519 public key format is invalid (expected 64-char hex or base64 for 32 bytes).');
    }

    private function verifyDetachedSignature(string $message, string $sigRaw, string $pubKeyBin): bool {
        $this->loadComposerAutoloadIfNeeded();
        if (!$this->isSodiumAvailable()) {
            throw new RuntimeException('Ed25519 verification library (ext-sodium or paragonie/sodium_compat) is unavailable.');
        }

        $sigBin = null;
        if (strlen($sigRaw) === self::ED25519_SIGNATURE_BYTES) {
            $sigBin = $sigRaw;
        } else {
            $trimmed = trim($sigRaw);
            if ($trimmed !== '' && $trimmed[0] === '{') {
                $parsed = json_decode($trimmed, true);
                if (is_array($parsed) && is_string($parsed['signature'] ?? null)) {
                    $trimmed = trim($parsed['signature']);
                }
            }
            if (strlen($trimmed) === 128 && ctype_xdigit($trimmed)) {
                $sigBin = hex2bin($trimmed) ?: null;
            } else {
                $b64 = base64_decode($trimmed, true);
                if ($b64 !== false && strlen($b64) === self::ED25519_SIGNATURE_BYTES) {
                    $sigBin = $b64;
                }
            }
        }

        if ($sigBin === null || strlen($sigBin) !== self::ED25519_SIGNATURE_BYTES) {
            return false;
        }

        try {
            if (function_exists('sodium_crypto_sign_verify_detached')) {
                return sodium_crypto_sign_verify_detached($sigBin, $message, $pubKeyBin);
            }
            if (class_exists('ParagonIE_Sodium_Compat')) {
                return \ParagonIE_Sodium_Compat::crypto_sign_verify_detached($sigBin, $message, $pubKeyBin);
            }
        } catch (Throwable) {
            return false;
        }
        return false;
    }

    /**
     * @param array<int, string> $relPaths
     */
    private function assertNoFilesystemSymlinks(array $relPaths): void {
        foreach ($relPaths as $rel) {
            $parts = explode('/', $rel);
            $cur = $this->rootPath;
            foreach ($parts as $part) {
                $cur .= '/' . $part;
                if (is_link($cur)) {
                    throw new RuntimeException("Target path or ancestor on disk is a symlink: {$rel}");
                }
            }
        }
    }

    /**
     * @param array<int, string> $relPaths
     * @return array{zip_name: string, replaced_files: array<int, string>, new_files: array<int, string>}
     */
    private function createFileBackupArchive(array $relPaths, string $fromVersion, string $toVersion): array {
        $safeTo = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $toVersion) ?: 'update';
        $zipName = 'preupdate_files_' . date('Ymd_His') . '_to_v' . $safeTo . '_' . bin2hex(random_bytes(4)) . '.zip';
        $zipPath = $this->getRollbacksDir() . '/' . $zipName;

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Unable to create file rollback snapshot at {$zipPath}");
        }

        $replaced = [];
        $newFiles = [];
        try {
            foreach ($relPaths as $rel) {
                $abs = $this->rootPath . '/' . $rel;
                if (is_file($abs)) {
                    $zip->addFile($abs, 'files/' . $rel);
                    $replaced[] = $rel;
                } else {
                    $newFiles[] = $rel;
                }
            }

            $metaFile = $this->rootPath . '/version_metadata.json';
            if (is_file($metaFile)) {
                $zip->addFile($metaFile, 'files/version_metadata.json');
            }

            $zip->addFromString('rollback_meta.json', (string)json_encode([
                'created_at'     => date('c'),
                'from_version'   => $fromVersion,
                'to_version'     => $toVersion,
                'replaced_files' => $replaced,
                'new_files'      => $newFiles,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } finally {
            $zip->close();
        }

        nhStreamCall(static fn (): bool => chmod($zipPath, 0640), $_);
        return [
            'zip_name'       => $zipName,
            'replaced_files' => $replaced,
            'new_files'      => $newFiles,
        ];
    }

    /**
     * @param array<int, string> $relPaths
     */
    private function applyVerifiedFilesFromZip(string $stagedZipPath, array $relPaths): void {
        $zip = new ZipArchive();
        if ($zip->open($stagedZipPath) !== true) {
            throw new RuntimeException('Failed to reopen staged package archive for extraction.');
        }

        try {
            foreach ($relPaths as $rel) {
                $bytes = $zip->getFromName($rel);
                if (!is_string($bytes)) {
                    throw new RuntimeException("Missing file bytes during apply: {$rel}");
                }
                $dest = $this->rootPath . '/' . $rel;
                $dir = dirname($dest);
                if (!nhEnsureDir($dir, 0755)) {
                    throw new RuntimeException("Unable to create target directory: {$dir}");
                }
                if (is_link($dest) || is_link($dir)) {
                    throw new RuntimeException("Refusing to write to symlink destination: {$rel}");
                }
                $tmp = $dir . '/.nh_upd_' . bin2hex(random_bytes(6)) . '.tmp';
                $wErr = null;
                if (nhStreamCall(static fn (): int|false => file_put_contents($tmp, $bytes, LOCK_EX), $wErr) === false) {
                    nhSafeUnlink($tmp);
                    throw new RuntimeException("Failed writing temporary file for {$rel}" . ($wErr ? ": {$wErr}" : ''));
                }
                nhStreamCall(static fn (): bool => chmod($tmp, 0644), $_);
                $rErr = null;
                if (!nhStreamCall(static fn (): bool => rename($tmp, $dest), $rErr)) {
                    nhSafeUnlink($tmp);
                    throw new RuntimeException("Failed atomically moving updated file into place: {$rel}" . ($rErr ? ": {$rErr}" : ''));
                }
                if (str_ends_with(strtolower($dest), '.php')) {
                    nhSafeOpcacheInvalidate($dest);
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Execute pending migrations strictly, throwing on the first failure so automatic rollback engages.
     *
     * @return array<int, string>
     */
    private function runPendingMigrationsStrictly(PDO $db): array {
        require_once $this->rootPath . '/app/Core/BackupManager.php';
        $db->exec("CREATE TABLE IF NOT EXISTS `migration_history` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS `migrations` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $executed = [];
        foreach ($db->query("SELECT migration FROM `migration_history` UNION SELECT migration FROM `migrations`")->fetchAll(PDO::FETCH_COLUMN) ?: [] as $m) {
            $executed[BackupManager::canonicalMigrationName((string)$m)] = true;
        }

        $all = BackupManager::getCodeMigrationFiles();
        $pending = array_diff_key($all, $executed);
        if (empty($pending)) {
            return [];
        }

        $nextBatch = ((int)($db->query("SELECT COALESCE(MAX(batch), 0) FROM `migration_history`")->fetchColumn() ?: 0)) + 1;
        $applied = [];
        foreach ($pending as $canonical => $path) {
            ob_start();
            try {
                BackupManager::executeMigrationFile($db, $path);
            } catch (Throwable $e) {
                if (ob_get_level() !== 0) {
                    ob_end_clean();
                }
                throw new RuntimeException("Migration '{$canonical}' failed: " . $e->getMessage(), 0, $e);
            }
            if (ob_get_level() !== 0) {
                ob_end_clean();
            }

            $db->prepare("INSERT INTO `migration_history` (`migration`, `batch`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `batch` = VALUES(`batch`)")->execute([$canonical, $nextBatch]);
            $db->prepare("INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES (?, ?)")->execute([$canonical, $nextBatch]);
            $applied[] = $canonical;
        }

        return $applied;
    }

    private function verifyRouteHealth(string $tag, string $uri): void {
        if ($tag === 'home') {
            $pageCtrl = $this->rootPath . '/app/Controllers/PageController.php';
            $homeView = $this->rootPath . '/app/Views/home.php';
            $homeAlt = $this->rootPath . '/app/Views/pages/home.php';
            if (!is_file($pageCtrl)) {
                throw new RuntimeException('Home controller file missing after update.');
            }
            $this->assertValidPhpSyntax(nhReadFile($pageCtrl) ?? '', 'app/Controllers/PageController.php');
            require_once $pageCtrl;
            if (!class_exists('PageController')) {
                throw new RuntimeException('PageController class missing after update.');
            }
            $prevMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
            $_SERVER['REQUEST_METHOD'] = 'POST'; // keep active session open during Controller::view()
            ob_start();
            try {
                $ctrl = new \PageController();
                $ctrl->home();
                $html = (string)ob_get_clean();
            } catch (Throwable $e) {
                ob_end_clean();
                $_SERVER['REQUEST_METHOD'] = $prevMethod;
                throw new RuntimeException("Home page health check failed: " . $e->getMessage(), 0, $e);
            }
            $_SERVER['REQUEST_METHOD'] = $prevMethod;
            if (strlen(trim($html)) < 100 && !is_file($homeView) && !is_file($homeAlt)) {
                throw new RuntimeException('Home page health check rendered insufficient output.');
            }
            return;
        }

        if ($tag === 'login') {
            $authCtrl = $this->rootPath . '/app/Controllers/AuthController.php';
            $loginView = $this->rootPath . '/app/Views/auth/login.php';
            $authLayout = $this->rootPath . '/app/Views/layouts/auth.php';
            if (!is_file($authCtrl) || !is_file($loginView)) {
                throw new RuntimeException('Login controller or view file missing after update.');
            }
            $this->assertValidPhpSyntax(nhReadFile($authCtrl) ?? '', 'app/Controllers/AuthController.php');
            $this->assertValidPhpSyntax(nhReadFile($loginView) ?? '', 'app/Views/auth/login.php');
            if (is_file($authLayout)) {
                $this->assertValidPhpSyntax(nhReadFile($authLayout) ?? '', 'app/Views/layouts/auth.php');
            }
            require_once $authCtrl;
            if (!class_exists('AuthController')) {
                throw new RuntimeException('AuthController class missing after update.');
            }
            ob_start();
            try {
                $pageTitle = 'Sign In';
                $pageDescription = 'Health check render';
                require $loginView;
                $content = (string)ob_get_clean();
                if (is_file($authLayout)) {
                    ob_start();
                    require $authLayout;
                    $content = (string)ob_get_clean();
                }
            } catch (Throwable $e) {
                while (ob_get_level() !== 0) {
                    ob_end_clean();
                }
                throw new RuntimeException("Login view health check failed: " . $e->getMessage(), 0, $e);
            }
            if (trim($content) === '') {
                throw new RuntimeException('Login view rendered empty content during health check.');
            }
            return;
        }

        if ($tag === 'admin_dashboard') {
            $admCtrl = $this->rootPath . '/app/Controllers/AdminController.php';
            $admView = $this->rootPath . '/app/Views/admin/dashboard.php';
            $dashLayout = $this->rootPath . '/app/Views/layouts/dashboard.php';
            if (!is_file($admCtrl) || !is_file($admView)) {
                throw new RuntimeException('AdminController or admin dashboard view missing after update.');
            }
            $this->assertValidPhpSyntax(nhReadFile($admCtrl) ?? '', 'app/Controllers/AdminController.php');
            $this->assertValidPhpSyntax(nhReadFile($admView) ?? '', 'app/Views/admin/dashboard.php');
            if (is_file($dashLayout)) {
                $this->assertValidPhpSyntax(nhReadFile($dashLayout) ?? '', 'app/Views/layouts/dashboard.php');
            }
            require_once $admCtrl;
            if (!class_exists('AdminController')) {
                throw new RuntimeException('AdminController class missing after update.');
            }
            if (class_exists('Session') && \Session::isRole(defined('ROLE_ADMIN') ? ROLE_ADMIN : 'admin')) {
                ob_start();
                try {
                    $adminCtrl = new \AdminController();
                    $adminCtrl->dashboard();
                    $dashHtml = (string)ob_get_clean();
                } catch (Throwable $e) {
                    while (ob_get_level() !== 0) {
                        ob_end_clean();
                    }
                    throw new RuntimeException("Admin dashboard health check failed: " . $e->getMessage(), 0, $e);
                }
                if (trim($dashHtml) === '') {
                    throw new RuntimeException('Admin dashboard rendered empty content during health check.');
                }
            } elseif (class_exists(AdminDashboardService::class)) {
                $dashData = AdminDashboardService::getDashboardOverview(['is_super_admin' => true]);
                ob_start();
                try {
                    extract($dashData, EXTR_SKIP);
                    require $admView;
                    $dashHtml = (string)ob_get_clean();
                } catch (Throwable $e) {
                    while (ob_get_level() !== 0) {
                        ob_end_clean();
                    }
                    throw new RuntimeException("Admin dashboard view health check failed: " . $e->getMessage(), 0, $e);
                }
                if (trim($dashHtml) === '') {
                    throw new RuntimeException('Admin dashboard rendered empty content during health check.');
                }
            }
            return;
        }
    }

    /**
     * Restore backed-up files, remove newly added files, restore database, and persist rollback outcome.
     *
     * @return array<string, mixed>
     */
    private function performRollbackFromArtifacts(
        string $fileBackupZip,
        string $dbBackupFile,
        string $fromVersion,
        string $toVersion,
        string $reason,
        int $actorId,
        string $actorEmail,
        int $updateId,
        bool $isManualRollback
    ): array {
        try {
            $this->restoreFileSnapshotZip($fileBackupZip);
            require_once $this->rootPath . '/app/Core/BackupManager.php';
            $dbRes = BackupManager::restore($dbBackupFile, 'replace', [
                'drop_extra_tables'    => true,
                'skip_auto_migrations' => true,
            ]);
            if (empty($dbRes['success'])) {
                throw new RuntimeException('Database rollback failed: ' . (string)$dbRes['error']);
            }
            $this->purgeAllCaches();

            // Reconnect DB after restore and preserve rollback/failure audit trail
            $db = $this->db();
            $this->ensureSystemUpdatesSchema($db);
            $this->recordRollbackOutcome($db, $updateId, $fromVersion, $toVersion, $reason, $actorId, $actorEmail, $dbBackupFile, $fileBackupZip, $isManualRollback);
            $this->recordAudit('system_update_rolled_back', "Rolled back update v{$toVersion} to v{$fromVersion}. Reason: {$reason}", $updateId ?: null, [
                'from_version'    => $fromVersion,
                'to_version'      => $toVersion,
                'db_backup_file'  => $dbBackupFile,
                'file_backup_zip' => $fileBackupZip,
                'manual'          => $isManualRollback,
                'reason'          => $reason,
            ], $actorId, $actorEmail);

            return ['success' => true];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function restoreFileSnapshotZip(string $fileBackupZip): void {
        $zipPath = $this->getRollbacksDir() . '/' . basename($fileBackupZip);
        if (!is_file($zipPath)) {
            throw new RuntimeException("File rollback snapshot not found: {$fileBackupZip}");
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException("Unable to open file rollback snapshot: {$fileBackupZip}");
        }

        try {
            $metaRaw = $zip->getFromName('rollback_meta.json');
            $meta = is_string($metaRaw) ? (json_decode($metaRaw, true) ?: []) : [];
            $newFiles = is_array($meta['new_files'] ?? null) ? $meta['new_files'] : [];
            foreach ($newFiles as $nf) {
                $rel = self::validateTargetPath((string)$nf);
                $abs = $this->rootPath . '/' . $rel;
                if (is_file($abs) && !is_link($abs)) {
                    nhSafeUnlink($abs);
                    if (str_ends_with(strtolower($abs), '.php')) {
                        nhSafeOpcacheInvalidate($abs);
                    }
                    $this->pruneEmptySubdirs(dirname($abs));
                }
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = (string)$zip->getNameIndex($i);
                if (!str_starts_with($entryName, 'files/') || str_ends_with($entryName, '/')) {
                    continue;
                }
                $rel = substr($entryName, 6);
                if ($rel === '') {
                    continue;
                }
                if ($rel !== 'version_metadata.json') {
                    $rel = self::validateTargetPath($rel);
                }
                $bytes = $zip->getFromIndex($i);
                if (!is_string($bytes)) {
                    continue;
                }
                $dest = $this->rootPath . '/' . $rel;
                $dir = dirname($dest);
                nhEnsureDir($dir, 0755);
                if (is_link($dest) || is_link($dir)) {
                    throw new RuntimeException("Refusing to restore rollback entry onto symlink: {$rel}");
                }
                if (nhWriteFileAtomic($dest, $bytes, 0644) && str_ends_with(strtolower($dest), '.php')) {
                    nhSafeOpcacheInvalidate($dest);
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function pruneEmptySubdirs(string $dir): void {
        $protectedRoots = [
            $this->rootPath,
            $this->rootPath . '/app',
            $this->rootPath . '/public',
            $this->rootPath . '/database',
            $this->rootPath . '/database/migrations',
            $this->rootPath . '/vendor',
            $this->rootPath . '/cron',
            $this->rootPath . '/bin',
        ];
        $cur = rtrim(str_replace('\\', '/', $dir), '/');
        while ($cur !== '' && str_starts_with($cur, $this->rootPath . '/') && !in_array($cur, $protectedRoots, true)) {
            if (!is_dir($cur) || is_link($cur)) {
                break;
            }
            $entries = nhStreamCall(static fn (): array|false => scandir($cur), $_);
            if (!is_array($entries) || count($entries) > 2) {
                break;
            }
            if (!nhStreamCall(static fn (): bool => rmdir($cur), $_)) {
                break;
            }
            $cur = dirname($cur);
        }
    }

    private function updateVersionMetadataFile(string $toVersion, string $changelog): void {
        $metaPath = $this->rootPath . '/version_metadata.json';
        $meta = $this->readVersionMetadata();

        $nextVersion = $toVersion;
        if (preg_match('/^(\d+)\.(\d+)\.(\d+)(.*)$/', $toVersion, $m)) {
            $nextVersion = $m[1] . '.' . $m[2] . '.' . ((int)$m[3] + 1);
        }

        $versions = is_array($meta['versions'] ?? null) ? $meta['versions'] : [];
        $filtered = array_values(array_filter($versions, static fn($v): bool => is_array($v) && ($v['version'] ?? '') !== $toVersion));
        array_unshift($filtered, [
            'version'    => $toVersion,
            'changelog'  => $changelog,
            'updated_at' => date('c'),
        ]);

        $updated = [
            'next_version' => $nextVersion,
            'changelog'    => $changelog,
            'versions'     => $filtered,
            'version'      => $toVersion,
            'last_update'  => date('Y-m-d H:i:s'),
        ];

        nhWriteFileAtomic($metaPath, json_encode($updated, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL, 0644);
    }

    private function db(): PDO {
        if (function_exists('getMigrationDB')) {
            return \getMigrationDB();
        }
        return \getDB();
    }

    private function ensureSystemUpdatesSchema(PDO $db): void {
        $db->exec("CREATE TABLE IF NOT EXISTS `system_updates` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `admin_user_id` INT UNSIGNED NULL,
            `admin_email` VARCHAR(255) NULL,
            `version` VARCHAR(50) NOT NULL,
            `from_version` VARCHAR(50) NULL,
            `to_version` VARCHAR(50) NULL,
            `description` TEXT NULL,
            `package_filename` VARCHAR(255) NULL,
            `package_sha256` CHAR(64) NULL,
            `db_backup_file` VARCHAR(255) NULL,
            `file_backup_zip` VARCHAR(255) NULL,
            `files_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `migrations_run_json` TEXT NULL,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP(),
            `status` ENUM('in_progress','success','failed','rolled_back','rollback_failed') NOT NULL DEFAULT 'success',
            `result` VARCHAR(50) NULL,
            `error_log` TEXT NULL,
            `rolled_back_at` DATETIME NULL,
            `rolled_back_by` INT UNSIGNED NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function insertInitialUpdateRow(
        PDO $db,
        int $actorId,
        string $actorEmail,
        string $fromVer,
        string $toVer,
        string $changelog,
        string $pkgFile,
        string $pkgSha,
        int $filesCount
    ): int {
        $stmt = $db->prepare("INSERT INTO `system_updates` (`admin_user_id`, `admin_email`, `version`, `from_version`, `to_version`, `description`, `package_filename`, `package_sha256`, `files_count`, `status`, `result`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'in_progress', 'in_progress')");
        $stmt->execute([$actorId ?: null, $actorEmail, $toVer, $fromVer, $toVer, $changelog, $pkgFile, $pkgSha, $filesCount]);
        return (int)$db->lastInsertId();
    }

    private function attachBackupsToUpdateRow(PDO $db, int $id, string $dbBackup, string $fileZip): void {
        $db->prepare("UPDATE `system_updates` SET `db_backup_file` = ?, `file_backup_zip` = ? WHERE `id` = ?")->execute([$dbBackup, $fileZip, $id]);
    }

    /**
     * @param array<int, string> $migrationsRun
     */
    private function markUpdateSuccess(PDO $db, int $id, array $migrationsRun): void {
        $db->prepare("UPDATE `system_updates` SET `status` = 'success', `result` = 'success', `migrations_run_json` = ?, `error_log` = NULL WHERE `id` = ?")
           ->execute([json_encode($migrationsRun, JSON_UNESCAPED_SLASHES), $id]);
    }

    private function markUpdateFailed(PDO $db, int $id, string $error): void {
        $db->prepare("UPDATE `system_updates` SET `status` = 'failed', `result` = 'failed', `error_log` = ? WHERE `id` = ?")
           ->execute([$error, $id]);
    }

    private function recordRollbackOutcome(
        PDO $db,
        int $updateId,
        string $fromVer,
        string $toVer,
        string $reason,
        int $actorId,
        string $actorEmail,
        string $dbBackup,
        string $fileZip,
        bool $isManualRollback
    ): void {
        if ($updateId > 0) {
            $existsStmt = $db->prepare("SELECT `id` FROM `system_updates` WHERE `id` = ? LIMIT 1");
            $existsStmt->execute([$updateId]);
            if ($existsStmt->fetchColumn() !== false) {
                $stmt = $db->prepare("UPDATE `system_updates` SET `db_backup_file` = COALESCE(NULLIF(`db_backup_file`, ''), ?), `file_backup_zip` = COALESCE(NULLIF(`file_backup_zip`, ''), ?), `status` = 'rolled_back', `result` = 'rolled_back', `rolled_back_at` = NOW(), `rolled_back_by` = ?, `error_log` = ? WHERE `id` = ?");
                $stmt->execute([$dbBackup, $fileZip, $actorId ?: null, $reason, $updateId]);
                return;
            }
        }
        // Fallback if row did not survive DB restore: insert permanent rolled_back record cleanly
        $stmt = $db->prepare("INSERT INTO `system_updates` (`admin_user_id`, `admin_email`, `version`, `from_version`, `to_version`, `description`, `db_backup_file`, `file_backup_zip`, `status`, `result`, `error_log`, `rolled_back_at`, `rolled_back_by`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'rolled_back', 'rolled_back', ?, NOW(), ?)");
        $stmt->execute([$actorId ?: null, $actorEmail, $toVer, $fromVer, $toVer, "Update rolled back ({$fromVer} <- {$toVer})", $dbBackup, $fileZip, $reason, $actorId ?: null]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function recordAudit(string $action, string $description, ?int $entityId, array $context, int $actorId, string $actorEmail): void {
        if (class_exists(AuditService::class)) {
            AuditService::log($action, $description, 'system_update', $entityId, null, $context, AuditService::CATEGORY_SYSTEM, $actorId ?: null, $actorEmail, defined('ROLE_ADMIN') ? ROLE_ADMIN : 'admin');
        } elseif (function_exists('logActivity')) {
            \logActivity($action, $description, 'system_update', (int)($entityId ?? 0));
        }
    }

    private function writeActiveJournal(array $journal): void {
        nhWriteFileAtomic($this->getActiveJournalPath(), (string) json_encode($journal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 0640);
    }

    private function cleanupAfterUpdate(string $stagedZipPath, bool $disableMaintenance): void {
        if ($stagedZipPath !== '') {
            nhSafeUnlink($stagedZipPath);
        }
        nhSafeUnlink($this->getActiveJournalPath());
        if ($disableMaintenance) {
            BackupManager::disableMaintenanceMode();
        }
    }

    private function purgeAllCaches(): void {
        if (class_exists('Cache')) {
            Cache::flush();
        }
        if (class_exists('PageCache')) {
            PageCache::purgeAll();
        }
    }

    /**
     * @return resource|false
     */
    private function acquireLock() {
        $lockErr = null;
        $fp = nhStreamCall(fn () => fopen($this->getLockFilePath(), 'c+'), $lockErr);
        if ($fp === false) {
            if ($lockErr !== null) {
                error_log("[SystemUpdateService] Lock open failed: {$lockErr}");
            }
            return false;
        }
        if (!flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            return false;
        }
        return $fp;
    }

    /**
     * @param resource|false $fp
     */
    private function releaseLock($fp): void {
        if (is_resource($fp)) {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
