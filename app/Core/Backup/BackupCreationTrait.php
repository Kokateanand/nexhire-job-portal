<?php
/**
 * Trait BackupCreationTrait
 * Backup archive creation, manifest checksums, and inspection.
 */
trait BackupCreationTrait {

    /**
     * Create a backup archive: Full, Database only, or Files only
     *
     * @param string $label Custom identifier (e.g. 'manual', 'pre_deploy', 'prerestore_safety')
     * @param string|bool $type 'full', 'database', 'files' (or bool for backwards compatibility)
     * @param bool $includeSecrets Whether to include .env config secrets (default: false)
     * @param array $options Additional options (e.g. selective tables)
     * @return array{success: bool, file: string, path: string, size: int, size_human: string, format: string, encrypted?: bool, sha256?: string, type: string, manifest: array, remote_upload?: array<string, mixed>, error: string}
     */
    public static function createBackup(string $label = 'manual', string|bool $type = 'database', bool $includeSecrets = false, array $options = []): array {
        self::applyLongRunningGuards(0, '512M');
        self::init();
        $db = getDB();

        // Backwards compatibility: if second argument was boolean $compress
        if (is_bool($type)) {
            $type = 'database';
        }

        $type = strtolower(trim((string)$type));
        if (!in_array($type, ['full', 'database', 'files'], true)) {
            $type = 'database';
        }

        $timestamp = date('Ymd_His');
        $cleanLabel = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $label);
        $baseName = 'nexhire_backup_' . $timestamp . '_' . $type . '_' . $cleanLabel;

        try {
            $secCfg = self::validateBackupSecurityOptions($includeSecrets, $options);
        } catch (RuntimeException $secEx) {
            return [
                'success' => false,
                'file' => '',
                'path' => '',
                'size' => 0,
                'size_human' => '0 B',
                'format' => '',
                'type' => $type,
                'manifest' => [],
                'error' => $secEx->getMessage(),
            ];
        }

        $encryptArchive = $secCfg['encrypt'];
        $passphrase = $secCfg['passphrase'];
        $packageKind = $secCfg['package_kind'];

        $zipFilename = $baseName . '.zip';
        $zipFilepath = self::$backupDir . '/' . $zipFilename;
        $finalFilename = $encryptArchive ? ($baseName . '.zip.enc') : $zipFilename;
        $finalFilepath = self::$backupDir . '/' . $finalFilename;

        $tempSqlPath = null;
        $tableStats = [];
        $totalRows = 0;
        $totalTables = 0;
        $sha256Sql = '';
        $totalFiles = 0;
        $filesSize = 0;

        try {
            // STEP 1: DATABASE DUMP (For 'database' and 'full' types)
            if ($type === 'database' || $type === 'full') {
                $tempSqlPath = self::$backupDir . '/tmp_dump_' . uniqid() . '.sql';
                $openErr = null;
                $handle = nhStreamCall(static fn () => fopen($tempSqlPath, 'w'), $openErr);
                if (!$handle) {
                    throw new RuntimeException("Unable to create temporary SQL dump file at {$tempSqlPath}" . ($openErr ? ": {$openErr}" : ''));
                }

                $isProdEnv = (defined('APP_ENV') && in_array(strtolower((string)APP_ENV), ['production', 'prod', 'live'], true))
                    || (function_exists('isProduction') && isProduction());
                $dbHost = defined('DB_HOST') ? DB_HOST : '127.0.0.1';
                $dbPort = defined('DB_PORT') ? DB_PORT : '3306';
                $dbName = defined('DB_NAME') ? DB_NAME : 'nexhire_db';
                $dbUser = defined('DB_MIGRATION_USER') ? DB_MIGRATION_USER : (defined('DB_USER') ? DB_USER : ($isProdEnv ? '' : 'root'));
                $dbPass = defined('DB_MIGRATION_PASS') ? DB_MIGRATION_PASS : (defined('DB_PASS') ? DB_PASS : '');
                if ($isProdEnv && (trim((string)$dbUser) === '' || strcasecmp(trim((string)$dbUser), 'root') === 0 || trim((string)$dbPass) === '')) {
                    throw new RuntimeException('Security Configuration Error: Refusing database dump in production with root or empty DB password.');
                }
                $dbCharset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';

                // High-performance unbuffered PDO connection for O(1) RAM streaming
                $unbufferedDb = new PDO(
                    "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset={$dbCharset}",
                    $dbUser,
                    $dbPass,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
                    ]
                );

                // Write Header & Session Guard Flags
                fwrite($handle, "-- ====================================================================\n");
                fwrite($handle, "-- NexHire Database Pure-PHP SQL Dump (Hostinger Certified)\n");
                fwrite($handle, "-- Backup Label: {$label} | Type: {$type}\n");
                fwrite($handle, "-- Generated: " . date('Y-m-d H:i:s') . " (UTC)\n");
                fwrite($handle, "-- Host: {$dbHost} | Database: {$dbName}\n");
                fwrite($handle, "-- App Version: " . self::getAppVersion() . "\n");
                fwrite($handle, "-- ====================================================================\n\n");
                fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n");
                fwrite($handle, "SET UNIQUE_CHECKS=0;\n");
                fwrite($handle, "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");
                fwrite($handle, "SET NAMES {$dbCharset};\n\n");

                // Discover target base tables
                self::dropTemporaryTables($db, 'tmp_rst_');
                self::dropTemporaryTables($db, 'stg_rst_');
                self::dropTemporaryTables($db, 'old_rst_');

                $targetTables = $options['tables'] ?? [];
                if (empty($targetTables)) {
                    $tableStmt = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
                    $tables = [];
                    while ($tRow = $tableStmt->fetch(PDO::FETCH_NUM)) {
                        $tblName = $tRow[0];
                        if (!str_starts_with($tblName, 'tmp_rst_') && !str_starts_with($tblName, 'stg_rst_') && !str_starts_with($tblName, 'old_rst_')) {
                            $tables[] = $tblName;
                        }
                    }
                    $tableStmt->closeCursor();
                } else {
                    $tables = array_values(array_filter($targetTables, function($t) {
                        return !str_starts_with($t, 'tmp_rst_') && !str_starts_with($t, 'stg_rst_') && !str_starts_with($t, 'old_rst_');
                    }));
                }
                $totalTables = count($tables);

                foreach ($tables as $table) {
                    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
                        continue;
                    }

                    // DDL: SHOW CREATE TABLE
                    $createStmt = $db->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
                    $createSql = $createStmt[1] ?? '';
                    if (!empty($createSql)) {
                        fwrite($handle, "-- --------------------------------------------------------------------\n");
                        fwrite($handle, "-- Table Structure for `{$table}`\n");
                        fwrite($handle, "-- --------------------------------------------------------------------\n");
                        fwrite($handle, "DROP TABLE IF EXISTS `{$table}`;\n");
                        fwrite($handle, $createSql . ";\n\n");
                    }

                    // Inspect column types for binary data handling
                    $colTypes = [];
                    $colStmt = $db->query("SHOW COLUMNS FROM `{$table}`");
                    while ($col = $colStmt->fetch(PDO::FETCH_ASSOC)) {
                        $field = $col['Field'];
                        $typeStr = strtolower($col['Type'] ?? '');
                        $isBinary = (str_contains($typeStr, 'blob') || str_contains($typeStr, 'binary'));
                        $colTypes[$field] = $isBinary;
                    }
                    $colStmt->closeCursor();

                    // DML: Stream rows in chunked batches
                    $tableRowsCount = 0;
                    $stmt = $unbufferedDb->query("SELECT * FROM `{$table}`");
                    $colList = null;
                    $batch = [];

                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $tableRowsCount++;
                        $totalRows++;

                        if ($colList === null) {
                            $columns = array_keys($row);
                            $colList = '`' . implode('`,`', $columns) . '`';
                        }

                        $values = [];
                        foreach ($row as $colName => $val) {
                            if ($val === null) {
                                $values[] = 'NULL';
                            } elseif (!empty($colTypes[$colName]) && is_string($val)) {
                                // Hex-encode binary / blob data
                                $values[] = '0x' . bin2hex($val);
                            } else {
                                $values[] = $db->quote((string)$val);
                            }
                        }
                        $batch[] = '(' . implode(',', $values) . ')';

                        if (count($batch) >= 250) {
                            fwrite($handle, "INSERT INTO `{$table}` ({$colList}) VALUES \n" . implode(",\n", $batch) . ";\n");
                            $batch = [];
                        }
                    }
                    $stmt->closeCursor();

                    if (!empty($batch)) {
                        fwrite($handle, "INSERT INTO `{$table}` ({$colList}) VALUES \n" . implode(",\n", $batch) . ";\n");
                        $batch = [];
                    }

                    fwrite($handle, "\n");
                    fflush($handle);

                    $tableStats[$table] = [
                        'rows' => $tableRowsCount
                    ];
                }

                // Dump Views if any
                try {
                    $viewsStmt = $db->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'");
                    while ($vRow = $viewsStmt->fetch(PDO::FETCH_NUM)) {
                        $viewName = $vRow[0];
                        $createViewStmt = $db->query("SHOW CREATE VIEW `{$viewName}`")->fetch(PDO::FETCH_NUM);
                        if (!empty($createViewStmt[1])) {
                            fwrite($handle, "-- View Structure: `{$viewName}`\n");
                            fwrite($handle, "DROP VIEW IF EXISTS `{$viewName}`;\n");
                            fwrite($handle, $createViewStmt[1] . ";\n\n");
                        }
                    }
                    $viewsStmt->closeCursor();
                } catch (Exception $ve) {
                    error_log('[BackupCreationTrait] View dump skipped (none or insufficient privileges): ' . $ve->getMessage());
                }

                // Dump Triggers if any
                try {
                    $trigStmt = $db->query("SHOW TRIGGERS");
                    while ($trig = $trigStmt->fetch(PDO::FETCH_ASSOC)) {
                        $trigName = $trig['Trigger'] ?? '';
                        if (!empty($trigName)) {
                            $createTrigStmt = $db->query("SHOW CREATE TRIGGER `{$trigName}`")->fetch(PDO::FETCH_NUM);
                            if (!empty($createTrigStmt[2])) {
                                fwrite($handle, "-- Trigger Structure: `{$trigName}`\n");
                                fwrite($handle, "DROP TRIGGER IF EXISTS `{$trigName}`;\n");
                                fwrite($handle, "DELIMITER ;;\n" . $createTrigStmt[2] . ";;\nDELIMITER ;\n\n");
                            }
                        }
                    }
                    $trigStmt->closeCursor();
                } catch (Exception $te) {
                    error_log('[BackupCreationTrait] Trigger dump skipped (none or insufficient privileges): ' . $te->getMessage());
                }

                // Footer
                fwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
                fwrite($handle, "SET UNIQUE_CHECKS=1;\n");
                fwrite($handle, "-- --------------------------------------------------------------------\n");
                fwrite($handle, "-- Dump Completed: " . date('Y-m-d H:i:s') . "\n");
                fwrite($handle, "-- --------------------------------------------------------------------\n");
                fclose($handle);

                $unbufferedDb = null;
                $sha256Sql = hash_file('sha256', $tempSqlPath);
            }

            // STEP 2: FILES INVENTORY (For 'files' and 'full': BOTH public/uploads & writable/uploads; for 'full': codebase excl. caches/sessions/backups/.env)
            $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3);
            $publicUploadsDir = $rootPath . '/public/uploads';
            $privateUploadsDir = $rootPath . '/writable/uploads';
            /** @var array<string, string> $filesList */
            $filesList = [];
            $publicFilesCount = 0;
            $privateFilesCount = 0;
            $codeFilesCount = 0;

            if ($type === 'files' || $type === 'full') {
                $pubStats = self::collectBackupDirectoryFiles($publicUploadsDir, 'uploads/', $filesList);
                $publicFilesCount = $pubStats['count'];
                $totalFiles += $pubStats['count'];
                $filesSize += $pubStats['size'];

                $privStats = self::collectBackupDirectoryFiles($privateUploadsDir, 'private_uploads/', $filesList);
                $privateFilesCount = $privStats['count'];
                $totalFiles += $privStats['count'];
                $filesSize += $privStats['size'];
            }

            if ($type === 'full' && empty($options['exclude_code'])) {
                $codeStats = self::collectCodeDirectoryFiles($rootPath, $filesList);
                $codeFilesCount = $codeStats['count'];
                $totalFiles += $codeStats['count'];
                $filesSize += $codeStats['size'];
            }

            // Compute per-file SHA-256 checksums for EVERY archive entry via O(1) streaming C-hash
            $checksums = [];
            if ($sha256Sql !== '') {
                $checksums['database.sql'] = $sha256Sql;
            }
            foreach ($filesList as $zipEntryName => $realSysPath) {
                $entryHash = is_file($realSysPath) ? (hash_file('sha256', $realSysPath) ?: '') : '';
                if ($entryHash === '') {
                    throw new RuntimeException("Unable to compute SHA-256 checksum for backup file: {$zipEntryName}");
                }
                $checksums[$zipEntryName] = $entryHash;
            }
            $envSecretPath = $rootPath . '/.env';
            $hasEnvSecrets = $includeSecrets && is_file($envSecretPath);
            if ($hasEnvSecrets) {
                $envHash = hash_file('sha256', $envSecretPath) ?: '';
                if ($envHash === '') {
                    throw new RuntimeException('Unable to compute SHA-256 checksum for configuration secrets.');
                }
                $checksums['config_secrets.env'] = $envHash;
            }

            // STEP 3: CONSTRUCT ENTERPRISE MANIFEST v3.2
            $schemaVersion = self::getExecutedMigrationCount();
            $latestMigration = self::getLatestExecutedMigration();
            $appUrl = defined('BASE_URL') ? (string)BASE_URL : (function_exists('env') ? (string)env('APP_URL', '') : '');

            $manifest = [
                'manifest_version' => '3.2',
                'app_name' => 'NexHire',
                'app_url' => rtrim($appUrl, '/'),
                'backup_id' => 'BKP-' . $timestamp . '-' . substr(strtoupper(md5($sha256Sql ?: uniqid())), 0, 8),
                'backup_type' => $type,
                'package_kind' => $packageKind,
                'label' => $cleanLabel,
                'created_at' => date('c'),
                'schema_version' => $schemaVersion,
                'schema_migration' => $latestMigration,
                'app_version' => self::getAppVersion(),
                'environment' => defined('APP_ENV') ? APP_ENV : 'production',
                'include_secrets' => (bool)$includeSecrets,
                'encrypted' => $encryptArchive,
                'encryption_mode' => $encryptArchive ? ($passphrase !== null ? 'passphrase' : 'app_key') : 'none',
                'includes_private_uploads' => ($type === 'files' || $type === 'full'),
                'includes_code' => ($type === 'full' && $codeFilesCount > 0),
                'system' => [
                    'php_version' => PHP_VERSION,
                    'mysql_version' => (string)$db->getAttribute(PDO::ATTR_SERVER_VERSION),
                    'os' => PHP_OS_FAMILY
                ],
                'total_tables' => $totalTables,
                'total_rows' => $totalRows,
                'total_files' => $totalFiles,
                'public_files' => $publicFilesCount,
                'private_files' => $privateFilesCount,
                'code_files' => $codeFilesCount,
                'files_size' => $filesSize,
                'tables' => $tableStats,
                'checksums' => $checksums
            ];

            // STEP 4: PACKAGE INTO ZIP ARCHIVE
            if (!class_exists('ZipArchive')) {
                throw new RuntimeException("ZipArchive PHP extension is required for backup packaging.");
            }

            $zip = new ZipArchive();
            if ($zip->open($zipFilepath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Failed to initialize zip archive at {$zipFilepath}");
            }

            // Add manifest.json
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            // Add database.sql if database or full
            if ($tempSqlPath && file_exists($tempSqlPath)) {
                $zip->addFile($tempSqlPath, 'database.sql');
                self::applyOptimalZipCompression($zip, 'database.sql', (int)filesize($tempSqlPath));
            }

            // Add files if files or full
            if (!empty($filesList)) {
                foreach ($filesList as $zipEntryName => $realSysPath) {
                    $zip->addFile($realSysPath, $zipEntryName);
                    self::applyOptimalZipCompression($zip, $zipEntryName, nhSafeFileSize($realSysPath));
                }
            }

            // Optional config secrets (only permitted alongside passphrase encryption)
            if ($hasEnvSecrets) {
                $zip->addFile($envSecretPath, 'config_secrets.env');
            }

            $zip->setArchiveComment("NexHire Enterprise Backup | ID: {$manifest['backup_id']} | Type: {$type} | Created: {$manifest['created_at']}");
            $zip->close();

            // Clean up temporary SQL dump file
            if ($tempSqlPath) {
                nhSafeUnlink($tempSqlPath);
            }

            // Optional AES-256-GCM authenticated encryption envelope (.zip.enc)
            $finalFormat = 'zip';
            if ($encryptArchive) {
                self::encryptArchiveFile($zipFilepath, $finalFilepath, $passphrase);
                nhSafeUnlink($zipFilepath);
                $finalFormat = 'zip.enc';
            }

            $finalSize = filesize($finalFilepath);
            $archiveSha256 = hash_file('sha256', $finalFilepath) ?: '';
            if ($archiveSha256 !== '') {
                nhWriteFileAtomic($finalFilepath . '.sha256', $archiveSha256 . "  " . $finalFilename . "\n", 0640);
            }

            // STEP 5: AUTO-PURGE RETENTION POLICY (Configurable)
            self::purgeOldBackups();

            // STEP 5b: OPTIONAL OFF-SITE BACKUP UPLOAD (S3 / FTPS / Dropbox / Google Drive)
            $remoteUpload = ['attempted' => false, 'success' => false, 'provider' => 'none', 'remote_target' => '', 'error' => ''];
            $isSafety = self::isSafetySnapshotFilename($finalFilename);
            $autoUploadSetting = function_exists('getSetting') ? (string)getSetting('backup_remote_auto_upload', '0') : '0';
            $forceRemote = $options['upload_remote'] ?? null;
            $shouldUploadRemote = ($forceRemote === true)
                || ($forceRemote !== false && !$isSafety && $autoUploadSetting === '1');
            if ($shouldUploadRemote) {
                $remoteSvcPath = $rootPath . '/app/Services/RemoteBackupStorageService.php';
                if (!class_exists('App\\Services\\RemoteBackupStorageService') && is_file($remoteSvcPath)) {
                    require_once $remoteSvcPath;
                }
                if (class_exists('App\\Services\\RemoteBackupStorageService')) {
                    $remoteUpload = \App\Services\RemoteBackupStorageService::uploadBackupFile($finalFilepath);
                }
            }

            // STEP 6: AUDIT LOGGING
            if (class_exists('App\\Services\\AuditService')) {
                \App\Services\AuditService::logAdminAction(
                    'backup_created',
                    "Backup created: {$finalFilename} [Type: {$type}, Size: " . self::humanSize($finalSize) . ($encryptArchive ? ', Encrypted' : '') . "]",
                    'system',
                    null,
                    [],
                    ['file' => $finalFilename, 'type' => $type, 'format' => $finalFormat, 'encrypted' => $encryptArchive, 'sha256' => $archiveSha256, 'size' => $finalSize, 'tables' => $totalTables, 'rows' => $totalRows, 'files' => $totalFiles, 'remote_upload' => $remoteUpload]
                );
            }
            if (function_exists('logActivity')) {
                logActivity('backup_created', "Database & system backup created: {$finalFilename} (" . self::humanSize($finalSize) . ")", 'system');
            }

            return [
                'success' => true,
                'file' => $finalFilename,
                'path' => $finalFilepath,
                'size' => $finalSize,
                'size_human' => self::humanSize($finalSize),
                'format' => $finalFormat,
                'encrypted' => $encryptArchive,
                'sha256' => $archiveSha256,
                'type' => $type,
                'manifest' => $manifest,
                'remote_upload' => $remoteUpload,
                'error' => ''
            ];

        } catch (Throwable $e) {
            if ($tempSqlPath) {
                nhSafeUnlink($tempSqlPath);
            }
            nhSafeUnlink($zipFilepath);
            if ($finalFilepath !== $zipFilepath) {
                nhSafeUnlink($finalFilepath);
            }
            nhSafeUnlink($finalFilepath . '.sha256');
            error_log("[BACKUP ERROR]: " . $e->getMessage());
            return [
                'success' => false,
                'file' => '',
                'path' => '',
                'size' => 0,
                'size_human' => '0 B',
                'format' => '',
                'type' => $type,
                'manifest' => [],
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Validate and normalize secret inclusion and encryption options across full and chunked backup flows.
     *
     * @return array{encrypt: bool, passphrase: ?string, package_kind: string}
     */
    public static function validateBackupSecurityOptions(bool $includeSecrets, array $options): array {
        $passphrase = trim((string)($options['passphrase'] ?? ''));
        $encryptArchive = !empty($options['encrypt']);
        $packageKind = trim((string)($options['package_kind'] ?? 'standard')) === 'site_package' ? 'site_package' : 'standard';

        if ($includeSecrets) {
            if (strlen($passphrase) < 8) {
                throw new RuntimeException('Including .env configuration secrets requires enabling passphrase encryption with a passphrase of at least 8 characters.');
            }
            $encryptArchive = true;
        } elseif ($passphrase !== '') {
            if (strlen($passphrase) < 8) {
                throw new RuntimeException('Backup encryption passphrase must be at least 8 characters.');
            }
            $encryptArchive = true;
        }

        return [
            'encrypt' => $encryptArchive,
            'passphrase' => $passphrase !== '' ? $passphrase : null,
            'package_kind' => $packageKind,
        ];
    }

    /**
     * Use STORE (no re-deflate) on large (>16 MB) or already-compressed binary payloads for fast O(1) packaging.
     */
    private static function applyOptimalZipCompression(ZipArchive $zip, string $entryName, int $fileSize): void {
        if ($fileSize >= 16777216) {
            $zip->setCompressionName($entryName, ZipArchive::CM_STORE);
            return;
        }
        $ext = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
        if (in_array($ext, ['zip', 'enc', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'mp4', 'webm', 'gz', 'woff2', 'woff', 'br'], true)) {
            $zip->setCompressionName($entryName, ZipArchive::CM_STORE);
        }
    }

    /**
     * Recursively collect non-symlink files inside a root directory, excluding transient/runtime/backup paths.
     *
     * @param array<string, string> $filesList Output map [zipEntryName => absoluteFilePath]
     * @param array<int, string> $excludePrefixes Normalized relative subpaths to skip
     * @return array{count: int, size: int}
     */
    public static function collectBackupDirectoryFiles(string $sourceDir, string $zipPrefix, array &$filesList, array $excludePrefixes = []): array {
        if (!is_dir($sourceDir)) {
            return ['count' => 0, 'size' => 0];
        }
        $normalizedRoot = realpath($sourceDir);
        if ($normalizedRoot === false) {
            return ['count' => 0, 'size' => 0];
        }
        $prefix = rtrim(str_replace('\\', '/', $zipPrefix), '/') . '/';
        $baseLen = strlen($normalizedRoot) + 1;
        $count = 0;
        $size = 0;

        $dirIterator = new RecursiveDirectoryIterator($normalizedRoot, RecursiveDirectoryIterator::SKIP_DOTS);
        $iterator = new RecursiveIteratorIterator($dirIterator, RecursiveIteratorIterator::LEAVES_ONLY);

        foreach ($iterator as $fileInfo) {
            if (!($fileInfo instanceof SplFileInfo) || $fileInfo->isLink() || !$fileInfo->isFile()) {
                continue;
            }
            $filePath = $fileInfo->getRealPath();
            if ($filePath === false || !str_starts_with($filePath, $normalizedRoot)) {
                continue;
            }
            $relSub = ltrim(str_replace('\\', '/', substr($filePath, $baseLen)), '/');
            $relLow = strtolower($relSub);
            if ($relSub === ''
                || str_contains($relSub, '..')
                || str_contains($relLow, '/.git')
                || str_starts_with($relLow, '.git')
                || str_ends_with($relLow, '.tmp')
                || str_ends_with($relLow, '.part')
            ) {
                continue;
            }
            $skip = false;
            foreach ($excludePrefixes as $exPref) {
                $cleanEx = strtolower(trim($exPref, '/'));
                if ($cleanEx !== '' && ($relLow === $cleanEx || str_starts_with($relLow, $cleanEx . '/'))) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }
            $filesList[$prefix . $relSub] = $filePath;
            $count++;
            $size += (int)$fileInfo->getSize();
        }

        return ['count' => $count, 'size' => $size];
    }

    /**
     * Collect production application codebase files for 'full' site backups while strictly excluding
     * backups, caches, sessions, logs, secrets (.env), dev tooling, tests, and static SEO artifacts.
     *
     * @param array<string, string> $filesList
     * @return array{count: int, size: int}
     */
    public static function collectCodeDirectoryFiles(string $rootPath, array &$filesList): array {
        $totalCount = 0;
        $totalSize = 0;

        $codeBuckets = [
            [$rootPath . '/app', 'code/app/', []],
            [$rootPath . '/bin', 'code/bin/', []],
            [$rootPath . '/database', 'code/database/', ['archive']],
            [$rootPath . '/public', 'code/public/', ['uploads', 'sitemap.xml', 'robots.txt', 'llms.txt', '.well-known/llms.txt']],
            [$rootPath . '/vendor', 'code/vendor/', ['phpunit', 'phpstan', 'nikic', 'sebastian', 'myclabs', 'phar-io', 'theseer', 'staabm']],
        ];

        foreach ($codeBuckets as [$dirPath, $zipPrefix, $exPrefixes]) {
            /** @var array<string, string> $bucketList */
            $bucketList = [];
            $stats = self::collectBackupDirectoryFiles($dirPath, $zipPrefix, $bucketList, $exPrefixes);
            foreach ($bucketList as $entry => $sysPath) {
                $low = strtolower($entry);
                if (str_ends_with($low, '.map')
                    || ($dirPath === $rootPath . '/vendor' && (str_ends_with($low, '.md') || str_contains($low, 'composer/tmp-')))
                    || ($dirPath === $rootPath . '/public' && preg_match('#^code/public/sitemap.*\.xml$#', $low))
                ) {
                    continue;
                }
                $filesList[$entry] = $sysPath;
                $totalCount++;
                $totalSize += nhSafeFileSize($sysPath);
            }
        }

        // Safe root entry/manifest files (NEVER .env*, NEVER .keys, NEVER *.sql)
        $safeRootFiles = ['index.php', '.htaccess', 'composer.json', 'composer.lock', 'version_metadata.json', 'cron_backup_db.php'];
        foreach ($safeRootFiles as $rf) {
            $fp = $rootPath . '/' . $rf;
            if (is_file($fp) && !is_link($fp)) {
                $filesList['code/' . $rf] = realpath($fp) ?: $fp;
                $totalCount++;
                $totalSize += nhSafeFileSize($fp);
            }
        }

        return ['count' => $totalCount, 'size' => $totalSize];
    }

    /**
     * Inspect backup archive integrity, parse manifest.json, verify per-file SHA-256 checksums,
     * enforce NexHire ownership, compute compatibility metadata, and compare live DB rows.
     *
     * @param string $filename Basename of backup file in writable/backups
     * @param string|null $passphrase Optional passphrase for NXHBKP2 encrypted archives
     * @return array<string, mixed>
     */
    public static function inspectBackup(string $filename, ?string $passphrase = null): array {
        self::init();
        $cleanName = basename($filename);
        $filepath = self::$backupDir . '/' . $cleanName;

        if (!file_exists($filepath) || !is_readable($filepath)) {
            return [
                'valid' => false,
                'format' => '',
                'manifest' => [],
                'checksum_verified' => false,
                'is_nexhire' => false,
                'schema_status' => 'unknown',
                'pending_migrations_count' => 0,
                'live_comparison' => [],
                'error' => 'Backup file not found or inaccessible.'
            ];
        }

        // Mandatory outer SHA-256 sidecar verification whenever companion .sha256 exists
        $sidecarOk = self::verifySidecarChecksum($filepath);
        if ($sidecarOk === false) {
            return [
                'valid' => false,
                'format' => str_ends_with(strtolower($cleanName), '.zip.enc') ? 'zip.enc' : pathinfo($cleanName, PATHINFO_EXTENSION),
                'manifest' => [],
                'checksum_verified' => false,
                'is_nexhire' => false,
                'schema_status' => 'checksum_mismatch',
                'pending_migrations_count' => 0,
                'live_comparison' => [],
                'error' => 'SHA-256 checksum mismatch: backup file failed sidecar integrity check.'
            ];
        }

        // Plain SQL file support (requires verified .sha256 sidecar before restore)
        if (str_ends_with(strtolower($cleanName), '.sql')) {
            if ($sidecarOk === null) {
                return [
                    'valid' => false,
                    'format' => 'sql',
                    'manifest' => [],
                    'checksum_verified' => false,
                    'is_nexhire' => false,
                    'schema_status' => 'missing_checksum',
                    'pending_migrations_count' => 0,
                    'live_comparison' => [],
                    'error' => 'Backup rejected: Raw .sql backup is missing its required .sha256 integrity checksum sidecar.'
                ];
            }
            return [
                'valid' => true,
                'format' => 'sql',
                'manifest' => [
                    'manifest_version' => '1.0',
                    'app_name' => 'NexHire',
                    'backup_type' => 'database',
                    'created_at' => date('c', filemtime($filepath)),
                    'schema_version' => self::getExecutedMigrationCount()
                ],
                'checksum_verified' => true,
                'is_nexhire' => true,
                'schema_status' => 'compatible',
                'pending_migrations_count' => 0,
                'live_comparison' => [],
                'error' => ''
            ];
        }

        $isEncryptedArchive = str_ends_with(strtolower($cleanName), self::ENCRYPTED_EXT);
        $archiveFormat = $isEncryptedArchive ? 'zip.enc' : 'zip';
        $encryptionMode = $isEncryptedArchive ? self::inspectEncryptionMode($filepath) : 'none';
        $zipSourcePath = $filepath;
        $tempDecryptedZip = null;

        // ZIP / Encrypted ZIP Archive Inspection
        if (!class_exists('ZipArchive')) {
            return [
                'valid' => false,
                'format' => $archiveFormat,
                'encryption_mode' => $encryptionMode,
                'requires_passphrase' => ($encryptionMode === 'passphrase'),
                'manifest' => [],
                'checksum_verified' => false,
                'is_nexhire' => false,
                'schema_status' => 'error',
                'pending_migrations_count' => 0,
                'live_comparison' => [],
                'error' => 'ZipArchive extension not available.'
            ];
        }

        if ($isEncryptedArchive) {
            $tempDecryptedZip = self::$backupDir . '/tmp_inspect_' . uniqid() . '.zip';
            try {
                self::decryptArchiveFile($filepath, $tempDecryptedZip, $passphrase);
                $zipSourcePath = $tempDecryptedZip;
            } catch (Throwable $e) {
                nhSafeUnlink($tempDecryptedZip);
                return [
                    'valid' => false,
                    'format' => 'zip.enc',
                    'encryption_mode' => $encryptionMode,
                    'requires_passphrase' => ($encryptionMode === 'passphrase'),
                    'manifest' => [],
                    'checksum_verified' => false,
                    'is_nexhire' => false,
                    'schema_status' => 'decryption_failed',
                    'pending_migrations_count' => 0,
                    'live_comparison' => [],
                    'error' => 'Encrypted backup decryption failed: ' . $e->getMessage()
                ];
            }
        }

        $zip = new ZipArchive();
        if ($zip->open($zipSourcePath) !== true) {
            if ($tempDecryptedZip) nhSafeUnlink($tempDecryptedZip);
            return [
                'valid' => false,
                'format' => $archiveFormat,
                'manifest' => [],
                'checksum_verified' => false,
                'is_nexhire' => false,
                'schema_status' => 'corrupted',
                'pending_migrations_count' => 0,
                'live_comparison' => [],
                'error' => 'Corrupted or unreadable zip archive.'
            ];
        }

        $manifestRaw = $zip->getFromName('manifest.json');
        if (!$manifestRaw) {
            $zip->close();
            if ($tempDecryptedZip) nhSafeUnlink($tempDecryptedZip);
            return [
                'valid' => false,
                'format' => $archiveFormat,
                'manifest' => [],
                'checksum_verified' => false,
                'is_nexhire' => false,
                'schema_status' => 'missing_manifest',
                'pending_migrations_count' => 0,
                'live_comparison' => [],
                'error' => "Backup rejected: Missing required 'manifest.json' metadata."
            ];
        }

        $manifest = json_decode($manifestRaw, true);
        if (!is_array($manifest)) {
            $zip->close();
            if ($tempDecryptedZip) nhSafeUnlink($tempDecryptedZip);
            return [
                'valid' => false,
                'format' => $archiveFormat,
                'manifest' => [],
                'checksum_verified' => false,
                'is_nexhire' => false,
                'schema_status' => 'invalid_manifest',
                'pending_migrations_count' => 0,
                'live_comparison' => [],
                'error' => "Backup rejected: Corrupted or non-JSON 'manifest.json'."
            ];
        }

        // RULE: App Name Verification (Reject backups from other applications)
        $appName = $manifest['app_name'] ?? '';
        if ($appName !== 'NexHire') {
            $zip->close();
            if ($tempDecryptedZip) nhSafeUnlink($tempDecryptedZip);
            return [
                'valid' => false,
                'format' => $archiveFormat,
                'manifest' => $manifest,
                'checksum_verified' => false,
                'is_nexhire' => false,
                'schema_status' => 'foreign_app',
                'pending_migrations_count' => 0,
                'live_comparison' => [],
                'error' => "Restore rejected: Backup archive belongs to external application ('" . ($appName ?: 'Unknown') . "'). Only 'NexHire' archives can be restored."
            ];
        }

        // Verify SHA-256 Checksum for EVERY entry in manifest['checksums'] + strict completeness for manifest >= 3.2
        $checksums = is_array($manifest['checksums'] ?? null) ? $manifest['checksums'] : [];
        $hasSql = ($zip->locateName('database.sql') !== false);
        $checksumVerified = true;
        $checksumFailureDetail = '';

        if ($hasSql && (empty($checksums['database.sql']) || !is_string($checksums['database.sql']))) {
            $checksumVerified = false;
            $checksumFailureDetail = 'Missing database.sql checksum in manifest.';
        }

        if ($checksumVerified) {
            foreach ($checksums as $entryName => $expectedSha) {
                if (!is_string($entryName) || !is_string($expectedSha) || $expectedSha === '') {
                    continue;
                }
                if ($zip->locateName($entryName) === false) {
                    $checksumVerified = false;
                    $checksumFailureDetail = "Missing archived entry declared in manifest: {$entryName}";
                    break;
                }
                $stream = $zip->getStream($entryName);
                if (!$stream) {
                    $checksumVerified = false;
                    $checksumFailureDetail = "Unable to stream archived entry for checksum verification: {$entryName}";
                    break;
                }
                $ctx = hash_init('sha256');
                while (!feof($stream)) {
                    $chunk = fread($stream, 65536);
                    if ($chunk === false) {
                        break;
                    }
                    hash_update($ctx, $chunk);
                }
                fclose($stream);
                $computed = hash_final($ctx);
                if (!hash_equals(strtolower($expectedSha), strtolower($computed))) {
                    $checksumVerified = false;
                    $checksumFailureDetail = "SHA-256 checksum mismatch for archive entry: {$entryName}";
                    break;
                }
            }
        }

        // Strict completeness on manifest >= 3.2: ensure no unverified file was injected into ZIP
        $manifestVer = (string)($manifest['manifest_version'] ?? '3.0');
        if ($checksumVerified && version_compare($manifestVer, '3.2', '>=')) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $eName = str_replace('\\', '/', (string)($st['name'] ?? ''));
                if ($eName === '' || str_ends_with($eName, '/') || $eName === 'manifest.json') {
                    continue;
                }
                if (empty($checksums[$eName]) || !is_string($checksums[$eName])) {
                    $checksumVerified = false;
                    $checksumFailureDetail = "Unverified file entry missing from manifest checksums: {$eName}";
                    break;
                }
            }
        }

        $zip->close();
        if ($tempDecryptedZip) {
            nhSafeUnlink($tempDecryptedZip);
        }

        if (!$checksumVerified) {
            return [
                'valid' => false,
                'format' => $archiveFormat,
                'encryption_mode' => $encryptionMode,
                'requires_passphrase' => ($encryptionMode === 'passphrase'),
                'manifest' => $manifest,
                'checksum_verified' => false,
                'is_nexhire' => true,
                'schema_status' => 'checksum_mismatch',
                'pending_migrations_count' => 0,
                'live_comparison' => [],
                'error' => $checksumFailureDetail
            ];
        }

        // RULE: Schema Version Handling
        $currentCodeMigrations = self::getCodeMigrationCount();
        $backupSchemaVersion = (int)($manifest['schema_version'] ?? 0);
        $schemaStatus = 'up_to_date';
        $pendingCount = 0;

        if ($backupSchemaVersion > $currentCodeMigrations && $currentCodeMigrations > 0) {
            // Backup is newer than running codebase: MUST REFUSE
            return [
                'valid' => false,
                'format' => $archiveFormat,
                'manifest' => $manifest,
                'checksum_verified' => true,
                'is_nexhire' => true,
                'schema_status' => 'newer_schema_refused',
                'pending_migrations_count' => 0,
                'live_comparison' => [],
                'error' => "Restore rejected: Backup schema version ({$backupSchemaVersion} migrations) is newer than current system code ({$currentCodeMigrations} migrations). Please update the codebase before restoring this backup."
            ];
        } elseif ($backupSchemaVersion < $currentCodeMigrations && $backupSchemaVersion > 0) {
            $schemaStatus = 'older_schema_allowed';
            $pendingCount = $currentCodeMigrations - $backupSchemaVersion;
        }

        // RULE: Live vs Backup Comparison (batched UNION ALL chunks instead of N+1 per-table COUNT queries)
        $liveComparison = [];
        $db = getDB();
        $backupTables = $manifest['tables'] ?? [];

        if (is_array($backupTables) && !empty($backupTables)) {
            $existingDbTables = [];
            try {
                foreach ($db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
                    $existingDbTables[strtolower((string)$tbl)] = (string)$tbl;
                }
            } catch (Exception $e) {
                error_log('[BackupCreationTrait] Live table enumeration failed during manifest check: ' . $e->getMessage());
            }

            $validTables = [];
            foreach ($backupTables as $tName => $tInfo) {
                $tStr = (string)$tName;
                if (!preg_match('/^[a-zA-Z0-9_]+$/', $tStr)) continue;
                $liveComparison[$tStr] = [
                    'backup_rows' => (int)($tInfo['rows'] ?? 0),
                    'live_rows'   => 0,
                    'diff'        => -(int)($tInfo['rows'] ?? 0),
                ];
                $tLow = strtolower($tStr);
                if (isset($existingDbTables[$tLow])) {
                    $validTables[] = $tStr;
                }
            }

            foreach (array_chunk($validTables, 25) as $chunk) {
                $unions = [];
                foreach ($chunk as $tbl) {
                    $unions[] = "SELECT " . $db->quote($tbl) . " AS tbl_name, COUNT(*) AS row_cnt FROM `{$tbl}`";
                }
                try {
                    $rows = $db->query(implode(' UNION ALL ', $unions))->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as $rcRow) {
                        $tn = (string)$rcRow['tbl_name'];
                        $cnt = (int)$rcRow['row_cnt'];
                        if (isset($liveComparison[$tn])) {
                            $liveComparison[$tn]['live_rows'] = $cnt;
                            $liveComparison[$tn]['diff'] = $cnt - $liveComparison[$tn]['backup_rows'];
                        }
                    }
                } catch (Exception $e) {
                    error_log('[BackupCreationTrait] Live row count union check skipped: ' . $e->getMessage());
                }
            }
        }

        // Compatibility metadata (PHP, MySQL/MariaDB, App Version, Schema)
        $curPhp = PHP_VERSION;
        $bkpPhp = (string)($manifest['system']['php_version'] ?? '');
        $curMysql = (string)$db->getAttribute(PDO::ATTR_SERVER_VERSION);
        $bkpMysql = (string)($manifest['system']['mysql_version'] ?? '');
        $curAppVer = self::getAppVersion();
        $bkpAppVer = (string)($manifest['app_version'] ?? '');
        $appCompatible = ($bkpAppVer === '' || version_compare($bkpAppVer, $curAppVer, '<='));
        $phpMajorOk = ($bkpPhp === '' || (int)$bkpPhp === PHP_MAJOR_VERSION);
        $compatWarnings = [];
        if (!$phpMajorOk) {
            $compatWarnings[] = "PHP major version differs (backup: {$bkpPhp}, live: {$curPhp}).";
        }
        if ($bkpAppVer !== '' && version_compare($bkpAppVer, $curAppVer, '>')) {
            $compatWarnings[] = "Backup app version (v{$bkpAppVer}) is newer than running codebase (v{$curAppVer}).";
        } elseif ($schemaStatus === 'older_schema_allowed') {
            $compatWarnings[] = "Backup is from an older schema ({$pendingCount} pending migrations will auto-run after restore).";
        }

        return [
            'valid' => true,
            'format' => $archiveFormat,
            'encryption_mode' => $encryptionMode,
            'requires_passphrase' => ($encryptionMode === 'passphrase'),
            'manifest' => $manifest,
            'encrypted' => $isEncryptedArchive || !empty($manifest['encrypted']),
            'checksum_verified' => true,
            'is_nexhire' => true,
            'schema_status' => $schemaStatus,
            'pending_migrations_count' => $pendingCount,
            'compatibility' => [
                'compatible' => $appCompatible,
                'php_backup' => $bkpPhp ?: 'unknown',
                'php_current' => $curPhp,
                'php_compatible' => $phpMajorOk,
                'mysql_backup' => $bkpMysql ?: 'unknown',
                'mysql_current' => $curMysql,
                'mysql_compatible' => true,
                'app_version_backup' => $bkpAppVer ?: 'unknown',
                'app_version_current' => $curAppVer,
                'app_version_compatible' => $appCompatible,
                'warnings' => $compatWarnings,
            ],
            'live_comparison' => $liveComparison,
            'error' => ''
        ];
    }

}
