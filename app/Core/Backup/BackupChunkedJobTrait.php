<?php
/**
 * Trait BackupChunkedJobTrait
 * Time-bounded resumable multi-request backup execution for Hostinger shared hosting.
 */
trait BackupChunkedJobTrait {

    /**
     * Initialize a chunked browser backup job without holding a single long HTTP connection open.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function startChunkedBackup(string $label = 'manual', string $type = 'database', bool $includeSecrets = false, array $options = []): array {
        self::applyLongRunningGuards(60, '512M');
        self::init();
        self::cleanupStaleChunkJobs();

        $type = strtolower(trim($type));
        if (!in_array($type, ['full', 'database', 'files'], true)) {
            $type = 'database';
        }
        $cleanLabel = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $label ?: 'manual') ?: 'manual';

        try {
            $secCfg = self::validateBackupSecurityOptions($includeSecrets, $options);
        } catch (RuntimeException $secEx) {
            return ['success' => false, 'error' => $secEx->getMessage()];
        }
        $encryptArchive = $secCfg['encrypt'];
        $passphrase = $secCfg['passphrase'];
        $packageKind = $secCfg['package_kind'];

        $jobId = bin2hex(random_bytes(12));

        $jobsRoot = self::$backupDir . '/jobs';
        $jobWorkDir = $jobsRoot . '/tmp_' . $jobId;
        if (!nhEnsureDir($jobWorkDir, 0755)) {
            return ['success' => false, 'error' => 'Unable to initialize chunked backup workspace.'];
        }
        $htFile = $jobsRoot . '/.htaccess';
        if (!is_file($htFile)) {
            nhWriteFileAtomic($htFile, "Require all denied\nOptions -Indexes -ExecCGI\n", 0644);
        }

        $db = getDB();
        $tables = [];
        if ($type === 'database' || $type === 'full') {
            self::dropTemporaryTables($db, 'tmp_rst_');
            self::dropTemporaryTables($db, 'stg_rst_');
            self::dropTemporaryTables($db, 'old_rst_');
            $stmt = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
            while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
                $t = (string)$row[0];
                if (!str_starts_with($t, 'tmp_rst_') && !str_starts_with($t, 'stg_rst_') && !str_starts_with($t, 'old_rst_') && preg_match('/^[a-zA-Z0-9_]+$/', $t)) {
                    $tables[] = $t;
                }
            }
            $stmt->closeCursor();

            $sqlPath = $jobWorkDir . '/database.sql';
            $dbHost = defined('DB_HOST') ? DB_HOST : '127.0.0.1';
            $dbName = defined('DB_NAME') ? DB_NAME : 'nexhire_db';
            $dbCharset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';
            $hdr = "-- ====================================================================\n"
                 . "-- NexHire Chunked Database SQL Dump (Hostinger Timeout-Safe)\n"
                 . "-- Backup Label: {$cleanLabel} | Type: {$type}\n"
                 . "-- Generated: " . date('Y-m-d H:i:s') . " (UTC)\n"
                 . "-- Host: {$dbHost} | Database: {$dbName}\n"
                 . "-- App Version: " . self::getAppVersion() . "\n"
                 . "-- ====================================================================\n\n"
                 . "SET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET NAMES {$dbCharset};\n\n";
            file_put_contents($sqlPath, $hdr);
        }

        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3);
        /** @var array<string, string> $filesMap */
        $filesMap = [];
        $publicCount = 0;
        $privateCount = 0;
        $codeCount = 0;
        $filesSize = 0;
        if ($type === 'files' || $type === 'full') {
            $pubStats = self::collectBackupDirectoryFiles($rootPath . '/public/uploads', 'uploads/', $filesMap);
            $publicCount = $pubStats['count'];
            $filesSize += $pubStats['size'];

            $privStats = self::collectBackupDirectoryFiles($rootPath . '/writable/uploads', 'private_uploads/', $filesMap);
            $privateCount = $privStats['count'];
            $filesSize += $privStats['size'];
        }
        if ($type === 'full' && empty($options['exclude_code'])) {
            $codeStats = self::collectCodeDirectoryFiles($rootPath, $filesMap);
            $codeCount = $codeStats['count'];
            $filesSize += $codeStats['size'];
        }
        $filePairs = [];
        foreach ($filesMap as $entry => $sysPath) {
            $filePairs[] = ['entry' => $entry, 'path' => $sysPath];
        }
        file_put_contents($jobWorkDir . '/files.json', json_encode($filePairs, JSON_UNESCAPED_SLASHES));

        if ($passphrase !== null && $passphrase !== '') {
            self::sealChunkJobPassphrase($jobWorkDir, $passphrase);
        }

        $initialPhase = ($type === 'files') ? 'files' : 'db';
        if ($type === 'files' && empty($filePairs)) {
            $initialPhase = 'finalize';
        } elseif ($initialPhase === 'db' && empty($tables)) {
            $initialPhase = !empty($filePairs) ? 'files' : 'finalize';
        }

        $state = [
            'job_id' => $jobId,
            'job_kind' => 'backup',
            'timestamp' => date('Ymd_His'),
            'label' => $cleanLabel,
            'type' => $type,
            'package_kind' => $packageKind,
            'include_secrets' => $includeSecrets,
            'encrypt' => $encryptArchive,
            'has_passphrase' => ($passphrase !== null && $passphrase !== ''),
            'upload_remote' => $options['upload_remote'] ?? null,
            'phase' => $initialPhase,
            'tables' => $tables,
            'table_index' => 0,
            'row_offset' => 0,
            'current_table_rows' => 0,
            'table_stats' => [],
            'total_rows' => 0,
            'total_files' => count($filePairs),
            'public_files' => $publicCount,
            'private_files' => $privateCount,
            'code_files' => $codeCount,
            'files_size' => $filesSize,
            'file_index' => 0,
            'sha256_sql' => '',
            'percent' => 2,
            'message' => "Initialized {$type} backup job (" . count($tables) . " tables, " . count($filePairs) . " files)...",
            'created_at' => time(),
            'updated_at' => time(),
        ];
        nhWriteFileAtomic($jobsRoot . '/job_' . $jobId . '.json', json_encode($state, JSON_UNESCAPED_SLASHES), 0640);

        return [
            'success' => true,
            'completed' => false,
            'job_id' => $jobId,
            'phase' => $initialPhase,
            'percent' => 2,
            'total_tables' => count($tables),
            'total_files' => count($filePairs),
            'message' => "Initialized {$type} backup job (" . count($tables) . " tables, " . count($filePairs) . " files)...",
        ];
    }

    /**
     * Advance a chunked backup job within a bounded wall-clock slice so HTTP requests never time out.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function stepChunkedBackup(string $jobId, array $options = []): array {
        self::applyLongRunningGuards(60, '512M');
        self::init();

        if (preg_match('/^[a-f0-9]{16,32}$/', $jobId) !== 1) {
            return ['success' => false, 'completed' => false, 'error' => 'Invalid backup job identifier.'];
        }

        $jobsRoot = self::$backupDir . '/jobs';
        $statePath = $jobsRoot . '/job_' . $jobId . '.json';
        $jobWorkDir = $jobsRoot . '/tmp_' . $jobId;

        if (!is_file($statePath) || !is_dir($jobWorkDir)) {
            return ['success' => false, 'completed' => false, 'error' => 'Backup job state not found or already completed.'];
        }

        $state = json_decode((string)file_get_contents($statePath), true);
        if (!is_array($state)) {
            return ['success' => false, 'completed' => false, 'error' => 'Corrupted chunked backup state.'];
        }

        $sliceBudget = isset($options['slice_budget_sec']) ? max(0.05, (float)$options['slice_budget_sec']) : 5.0;
        $maxDbRowsPerSlice = isset($options['max_rows']) ? max(50, (int)$options['max_rows']) : 8000;
        $maxFilesPerSlice = isset($options['max_files']) ? max(1, (int)$options['max_files']) : 150;
        $sliceStart = microtime(true);

        $db = getDB();
        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3);

        try {
            // PHASE 1: STREAM DATABASE TABLES IN BOUNDED ROWS
            if (($state['phase'] ?? '') === 'db') {
                $sqlPath = $jobWorkDir . '/database.sql';
                $openErr = null;
                $fp = nhStreamCall(static fn () => fopen($sqlPath, 'ab'), $openErr);
                if (!$fp) {
                    throw new RuntimeException('Unable to append to chunked SQL dump' . ($openErr ? ": {$openErr}" : '.'));
                }

                $rowsThisSlice = 0;
                $tables = $state['tables'] ?? [];
                $totalTables = count($tables);

                try {
                    while ($state['table_index'] < $totalTables) {
                        $tIdx = (int)$state['table_index'];
                        $table = (string)$tables[$tIdx];

                        if ((int)$state['row_offset'] === 0) {
                            $createStmt = $db->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
                            $createSql = (string)($createStmt[1] ?? '');
                            if ($createSql !== '') {
                                fwrite($fp, "-- --------------------------------------------------------------------\n");
                                fwrite($fp, "-- Table Structure for `{$table}`\n");
                                fwrite($fp, "-- --------------------------------------------------------------------\n");
                                fwrite($fp, "DROP TABLE IF EXISTS `{$table}`;\n");
                                fwrite($fp, $createSql . ";\n\n");
                            }
                            $state['current_table_rows'] = 0;
                        }

                        // Discover primary key for stable LIMIT/OFFSET pagination plus binary columns
                        $colTypes = [];
                        $pkCol = null;
                        $colStmt = $db->query("SHOW COLUMNS FROM `{$table}`");
                        while ($c = $colStmt->fetch(PDO::FETCH_ASSOC)) {
                            $f = (string)$c['Field'];
                            $typeStr = strtolower((string)($c['Type'] ?? ''));
                            $colTypes[$f] = (str_contains($typeStr, 'blob') || str_contains($typeStr, 'binary'));
                            if ($pkCol === null && ($c['Key'] ?? '') === 'PRI') {
                                $pkCol = $f;
                            }
                        }
                        $colStmt->closeCursor();

                        $batchLimit = 500;
                        $offset = (int)$state['row_offset'];
                        $orderSql = $pkCol !== null ? " ORDER BY `{$pkCol}` ASC" : '';
                        $stmt = $db->query("SELECT * FROM `{$table}`{$orderSql} LIMIT {$batchLimit} OFFSET {$offset}");
                        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        $stmt->closeCursor();

                        $fetched = count($rows);
                        if ($fetched > 0) {
                            $columns = array_keys($rows[0]);
                            $colList = '`' . implode('`,`', $columns) . '`';
                            $batch = [];
                            foreach ($rows as $row) {
                                $vals = [];
                                foreach ($row as $colName => $val) {
                                    if ($val === null) {
                                        $vals[] = 'NULL';
                                    } elseif (!empty($colTypes[$colName]) && is_string($val)) {
                                        $vals[] = '0x' . bin2hex($val);
                                    } else {
                                        $vals[] = $db->quote((string)$val);
                                    }
                                }
                                $batch[] = '(' . implode(',', $vals) . ')';
                            }
                            fwrite($fp, "INSERT INTO `{$table}` ({$colList}) VALUES \n" . implode(",\n", $batch) . ";\n");
                            $state['row_offset'] += $fetched;
                            $state['current_table_rows'] += $fetched;
                            $state['total_rows'] += $fetched;
                            $rowsThisSlice += $fetched;
                        }

                        if ($fetched < $batchLimit) {
                            fwrite($fp, "\n");
                            $state['table_stats'][$table] = ['rows' => (int)$state['current_table_rows']];
                            $state['table_index']++;
                            $state['row_offset'] = 0;
                            $state['current_table_rows'] = 0;
                        }

                        if ($rowsThisSlice >= $maxDbRowsPerSlice || (microtime(true) - $sliceStart) >= $sliceBudget) {
                            break;
                        }
                    }

                    if ($state['table_index'] >= $totalTables) {
                        // Append views/triggers + footer once all base tables complete
                        try {
                            $vStmt = $db->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'");
                            while ($vRow = $vStmt->fetch(PDO::FETCH_NUM)) {
                                $vName = (string)$vRow[0];
                                $cv = $db->query("SHOW CREATE VIEW `{$vName}`")->fetch(PDO::FETCH_NUM);
                                if (!empty($cv[1])) {
                                    fwrite($fp, "-- View Structure: `{$vName}`\nDROP VIEW IF EXISTS `{$vName}`;\n{$cv[1]};\n\n");
                                }
                            }
                            $vStmt->closeCursor();
                        } catch (Throwable $_ve) {
                            error_log('[BackupChunkedJobTrait] View dump skipped during chunked backup: ' . $_ve->getMessage());
                        }

                        fwrite($fp, "SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n-- Dump Completed: " . date('Y-m-d H:i:s') . "\n");
                        fflush($fp);
                    }
                } finally {
                    fclose($fp);
                }

                if ($state['table_index'] >= $totalTables) {
                    $state['sha256_sql'] = hash_file('sha256', $sqlPath) ?: '';
                    $state['phase'] = (($state['total_files'] ?? 0) > 0) ? 'files' : 'finalize';
                }

                $pct = self::computeChunkProgressPercent($state);
                $curName = $tables[min((int)$state['table_index'], max(0, $totalTables - 1))] ?? 'database';
                $msg = ($state['phase'] === 'db')
                    ? "Dumping database table {$state['table_index']}/{$totalTables} ({$curName})..."
                    : "Database dump finished ({$state['total_rows']} rows). Packaging archive files...";
                $state['percent'] = $pct;
                $state['message'] = $msg;
                $state['updated_at'] = time();
                self::persistChunkJobState($statePath, $state);
                return [
                    'success' => true,
                    'completed' => false,
                    'job_id' => $jobId,
                    'phase' => $state['phase'],
                    'percent' => $pct,
                    'message' => $msg,
                ];
            }

            // PHASE 2: ADD PUBLIC, PRIVATE & CODE FILES IN TIME-BOUNDED BATCHES + STREAM PER-FILE SHA-256 CHECKSUMS
            if (($state['phase'] ?? '') === 'files') {
                $filePairs = json_decode((string)file_get_contents($jobWorkDir . '/files.json'), true) ?: [];
                $totalFiles = count($filePairs);
                $zipTmpPath = $jobWorkDir . '/package.zip';
                $checksumLogPath = $jobWorkDir . '/checksums.tsv';

                if (!class_exists('ZipArchive')) {
                    throw new RuntimeException('ZipArchive PHP extension is required.');
                }
                $zip = new ZipArchive();
                if ($zip->open($zipTmpPath, ZipArchive::CREATE) !== true) {
                    throw new RuntimeException('Unable to open staged backup archive.');
                }

                $addedThisSlice = 0;
                $csumFp = nhStreamCall(static fn () => fopen($checksumLogPath, 'ab'), $_);
                try {
                    while ($state['file_index'] < $totalFiles) {
                        $item = $filePairs[(int)$state['file_index']];
                        $realPath = (string)($item['path'] ?? '');
                        $entryName = (string)($item['entry'] ?? '');
                        if ($realPath !== '' && $entryName !== '' && is_file($realPath)) {
                            $entrySha = hash_file('sha256', $realPath) ?: '';
                            if ($entrySha === '') {
                                throw new RuntimeException("Unable to compute SHA-256 checksum for staged file: {$entryName}");
                            }
                            $zip->addFile($realPath, $entryName);
                            self::applyOptimalZipCompression($zip, $entryName, nhSafeFileSize($realPath));
                            if ($csumFp) {
                                fwrite($csumFp, $entryName . "\t" . $entrySha . "\n");
                            }
                        }
                        $state['file_index']++;
                        $addedThisSlice++;

                        if ($addedThisSlice >= $maxFilesPerSlice || (microtime(true) - $sliceStart) >= $sliceBudget) {
                            break;
                        }
                    }
                } finally {
                    if ($csumFp) {
                        fclose($csumFp);
                    }
                    $zip->close();
                }

                if ($state['file_index'] >= $totalFiles) {
                    $state['phase'] = 'finalize';
                }
                $pct = self::computeChunkProgressPercent($state);
                $msg = "Packaged {$state['file_index']}/{$totalFiles} files & checksums...";
                $state['percent'] = $pct;
                $state['message'] = $msg;
                $state['updated_at'] = time();
                self::persistChunkJobState($statePath, $state);
                return [
                    'success' => true,
                    'completed' => false,
                    'job_id' => $jobId,
                    'phase' => $state['phase'],
                    'percent' => $pct,
                    'message' => $msg,
                ];
            }

            // PHASE 3: FINALIZE MANIFEST v3.2, SQL ARCHIVE ENTRY, ENCRYPTION (NXHBKP1/NXHBKP2), RETENTION, REMOTE PUSH
            $zipTmpPath = $jobWorkDir . '/package.zip';
            $zip = new ZipArchive();
            if ($zip->open($zipTmpPath, ZipArchive::CREATE) !== true) {
                throw new RuntimeException('Unable to finalize staged backup archive.');
            }

            $timestamp = (string)$state['timestamp'];
            $type = (string)$state['type'];
            $packageKind = (string)($state['package_kind'] ?? 'standard');
            $cleanLabel = (string)$state['label'];
            $encryptArchive = !empty($state['encrypt']);
            $includeSecrets = !empty($state['include_secrets']);
            $passphrase = !empty($state['has_passphrase']) ? self::unsealChunkJobPassphrase($jobWorkDir) : null;
            if ($includeSecrets && ($passphrase === null || strlen($passphrase) < 8)) {
                throw new RuntimeException('Passphrase missing or invalid during secret backup finalization.');
            }
            $sha256Sql = (string)($state['sha256_sql'] ?? '');
            $appUrl = defined('BASE_URL') ? (string)BASE_URL : (function_exists('env') ? (string)env('APP_URL', '') : '');

            $checksums = [];
            if ($sha256Sql !== '') {
                $checksums['database.sql'] = $sha256Sql;
            }
            $checksumLogPath = $jobWorkDir . '/checksums.tsv';
            if (is_file($checksumLogPath)) {
                $cFp = fopen($checksumLogPath, 'rb');
                if ($cFp) {
                    while (($line = fgets($cFp)) !== false) {
                        $line = rtrim($line, "\r\n");
                        if ($line === '' || !str_contains($line, "\t")) continue;
                        [$eName, $eSha] = explode("\t", $line, 2);
                        $checksums[$eName] = $eSha;
                    }
                    fclose($cFp);
                }
            }
            $envPath = $rootPath . '/.env';
            $hasEnvSecrets = $includeSecrets && is_file($envPath);
            if ($hasEnvSecrets) {
                $envSha = hash_file('sha256', $envPath) ?: '';
                if ($envSha === '') {
                    throw new RuntimeException('Unable to checksum .env configuration secrets.');
                }
                $checksums['config_secrets.env'] = $envSha;
            }

            $manifest = [
                'manifest_version' => '3.2',
                'app_name' => 'NexHire',
                'app_url' => rtrim($appUrl, '/'),
                'backup_id' => 'BKP-' . $timestamp . '-' . substr(strtoupper(md5($sha256Sql ?: uniqid())), 0, 8),
                'backup_type' => $type,
                'package_kind' => $packageKind,
                'label' => $cleanLabel,
                'created_at' => date('c'),
                'schema_version' => self::getExecutedMigrationCount(),
                'schema_migration' => self::getLatestExecutedMigration(),
                'app_version' => self::getAppVersion(),
                'environment' => defined('APP_ENV') ? APP_ENV : 'production',
                'include_secrets' => $includeSecrets,
                'encrypted' => $encryptArchive,
                'encryption_mode' => $encryptArchive ? ($passphrase !== null ? 'passphrase' : 'app_key') : 'none',
                'includes_private_uploads' => ($type === 'files' || $type === 'full'),
                'includes_code' => ($type === 'full' && (int)($state['code_files'] ?? 0) > 0),
                'system' => [
                    'php_version' => PHP_VERSION,
                    'mysql_version' => (string)$db->getAttribute(PDO::ATTR_SERVER_VERSION),
                    'os' => PHP_OS_FAMILY,
                ],
                'total_tables' => count($state['tables'] ?? []),
                'total_rows' => (int)($state['total_rows'] ?? 0),
                'total_files' => (int)($state['total_files'] ?? 0),
                'public_files' => (int)($state['public_files'] ?? 0),
                'private_files' => (int)($state['private_files'] ?? 0),
                'code_files' => (int)($state['code_files'] ?? 0),
                'files_size' => (int)($state['files_size'] ?? 0),
                'tables' => $state['table_stats'] ?? [],
                'checksums' => $checksums,
            ];

            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $sqlPath = $jobWorkDir . '/database.sql';
            if (is_file($sqlPath)) {
                $zip->addFile($sqlPath, 'database.sql');
                self::applyOptimalZipCompression($zip, 'database.sql', nhSafeFileSize($sqlPath));
            }
            if ($hasEnvSecrets) {
                $zip->addFile($envPath, 'config_secrets.env');
            }
            $zip->setArchiveComment("NexHire Enterprise Backup | ID: {$manifest['backup_id']} | Type: {$type} | Created: {$manifest['created_at']}");
            $zip->close();

            $baseName = 'nexhire_backup_' . $timestamp . '_' . $type . '_' . $cleanLabel;
            $zipFilename = $baseName . '.zip';
            $zipFilepath = self::$backupDir . '/' . $zipFilename;
            $finalFilename = $encryptArchive ? ($baseName . '.zip.enc') : $zipFilename;
            $finalFilepath = self::$backupDir . '/' . $finalFilename;
            $finalFormat = $encryptArchive ? 'zip.enc' : 'zip';

            if ($encryptArchive) {
                self::encryptArchiveFile($zipTmpPath, $finalFilepath, $passphrase);
                nhSafeUnlink($zipTmpPath);
            } else {
                $rErr = null;
                if (!nhStreamCall(static fn (): bool => rename($zipTmpPath, $finalFilepath), $rErr)) {
                    $cErr = null;
                    if (!nhStreamCall(static fn (): bool => copy($zipTmpPath, $finalFilepath), $cErr)) {
                        throw new RuntimeException('Failed moving finalized chunked archive into backups directory' . ($cErr ? ": {$cErr}" : '.'));
                    }
                    nhSafeUnlink($zipTmpPath);
                }
            }

            $finalSize = (int)filesize($finalFilepath);
            $archiveSha256 = hash_file('sha256', $finalFilepath) ?: '';
            if ($archiveSha256 !== '') {
                nhWriteFileAtomic($finalFilepath . '.sha256', $archiveSha256 . "  " . $finalFilename . "\n", 0640);
            }

            self::purgeOldBackups();

            $remoteUpload = ['attempted' => false, 'success' => false, 'provider' => 'none', 'remote_target' => '', 'error' => ''];
            $autoUploadSetting = function_exists('getSetting') ? (string)getSetting('backup_remote_auto_upload', '0') : '0';
            $forceRemote = $state['upload_remote'] ?? null;
            if (($forceRemote === true) || ($forceRemote !== false && $autoUploadSetting === '1')) {
                $remoteSvcPath = $rootPath . '/app/Services/RemoteBackupStorageService.php';
                if (!class_exists('App\\Services\\RemoteBackupStorageService') && is_file($remoteSvcPath)) {
                    require_once $remoteSvcPath;
                }
                if (class_exists('App\\Services\\RemoteBackupStorageService')) {
                    $remoteUpload = \App\Services\RemoteBackupStorageService::uploadBackupFile($finalFilepath);
                }
            }

            if (class_exists('App\\Services\\AuditService')) {
                \App\Services\AuditService::logAdminAction(
                    'backup_created',
                    "Chunked backup created: {$finalFilename} [Type: {$type}, Size: " . self::humanSize($finalSize) . ($encryptArchive ? ', Encrypted' : '') . "]",
                    'system',
                    null,
                    [],
                    ['file' => $finalFilename, 'type' => $type, 'format' => $finalFormat, 'encrypted' => $encryptArchive, 'sha256' => $archiveSha256, 'size' => $finalSize, 'remote_upload' => $remoteUpload]
                );
            }
            if (function_exists('logActivity')) {
                logActivity('backup_created', "Database & system backup created: {$finalFilename} (" . self::humanSize($finalSize) . ")", 'system');
            }

            nhSafeUnlink($statePath);
            self::deleteDirRecursive($jobWorkDir);

            return [
                'success' => true,
                'completed' => true,
                'job_id' => $jobId,
                'phase' => 'done',
                'percent' => 100,
                'message' => "Backup created: {$finalFilename} (" . self::humanSize($finalSize) . ")",
                'backup' => [
                    'file' => $finalFilename,
                    'size' => $finalSize,
                    'size_human' => self::humanSize($finalSize),
                    'format' => $finalFormat,
                    'encrypted' => $encryptArchive,
                    'sha256' => $archiveSha256,
                    'type' => $type,
                    'manifest' => $manifest,
                    'remote_upload' => $remoteUpload,
                ],
            ];
        } catch (Throwable $e) {
            nhSafeUnlink($statePath);
            self::deleteDirRecursive($jobWorkDir);
            error_log("[CHUNKED BACKUP ERROR]: " . $e->getMessage());
            return [
                'success' => false,
                'completed' => false,
                'job_id' => $jobId,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * List incomplete chunked backup or restore jobs that can be resumed after browser close/navigation.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getActiveChunkedJobs(): array {
        self::init();
        self::cleanupStaleChunkJobs();
        $jobsRoot = self::$backupDir . '/jobs';
        if (!is_dir($jobsRoot)) {
            return [];
        }
        $jobs = [];
        foreach (scandir($jobsRoot) ?: [] as $entry) {
            if (!str_starts_with($entry, 'job_') || !str_ends_with($entry, '.json')) {
                continue;
            }
            $data = json_decode(nhReadFile($jobsRoot . '/' . $entry) ?? '', true);
            if (!is_array($data) || empty($data['job_id'])) {
                continue;
            }
            $workDir = $jobsRoot . '/tmp_' . basename((string)$data['job_id']);
            if (!is_dir($workDir)) {
                continue;
            }
            $jobs[] = [
                'job_id' => (string)$data['job_id'],
                'job_kind' => (string)($data['job_kind'] ?? 'backup'),
                'phase' => (string)($data['phase'] ?? 'db'),
                'percent' => (int)($data['percent'] ?? 0),
                'message' => (string)($data['message'] ?? 'Paused job ready to resume.'),
                'type' => (string)($data['type'] ?? ''),
                'mode' => (string)($data['mode'] ?? ''),
                'restore_scope' => (string)($data['restore_scope'] ?? ''),
                'source_file' => (string)($data['source_file'] ?? ''),
                'label' => (string)($data['label'] ?? ''),
                'created_at' => (int)($data['created_at'] ?? 0),
                'updated_at' => (int)($data['updated_at'] ?? ($data['created_at'] ?? 0)),
            ];
        }
        usort($jobs, static fn (array $a, array $b): int => $b['updated_at'] <=> $a['updated_at']);
        return $jobs;
    }

    /**
     * Discard an interrupted chunked backup or restore job and roll back temporary artifacts cleanly.
     */
    public static function discardChunkedJob(string $jobId): bool {
        self::init();
        if (preg_match('/^[a-f0-9]{16,32}$/', $jobId) !== 1) {
            return false;
        }
        $jobsRoot = self::$backupDir . '/jobs';
        $statePath = $jobsRoot . '/job_' . $jobId . '.json';
        $jobWorkDir = $jobsRoot . '/tmp_' . $jobId;

        $state = is_file($statePath) ? (json_decode(nhReadFile($statePath) ?? '', true) ?: []) : [];
        if (($state['job_kind'] ?? '') === 'restore') {
            try {
                $db = function_exists('getMigrationDB') ? getMigrationDB() : getDB();
                self::dropTemporaryTables($db, 'tmp_rst_');
                self::dropTemporaryTables($db, 'stg_rst_');
            } catch (Throwable $_e) {
                error_log('[BackupChunkedJobTrait] Cleanup temp tables during discard failed: ' . $_e->getMessage());
            }
            self::disableMaintenanceMode();
        }

        $removed = is_file($statePath) ? nhSafeUnlink($statePath) : false;
        if (is_dir($jobWorkDir)) {
            self::deleteDirRecursive($jobWorkDir);
            $removed = true;
        }
        return $removed;
    }

    /**
     * Initialize a chunked, resumable restore job (verification + safety snapshot + staged extraction).
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function startChunkedRestore(string $filename, string $mode = 'replace', array $options = []): array {
        self::applyLongRunningGuards(60, '512M');
        self::init();
        self::cleanupStaleChunkJobs();

        $cleanName = basename($filename);
        $filepath = self::$backupDir . '/' . $cleanName;
        if (!file_exists($filepath)) {
            return ['success' => false, 'error' => "Backup file '{$cleanName}' not found."];
        }

        $mode = strtolower(trim($mode));
        if (!in_array($mode, ['replace', 'merge'], true)) {
            $mode = 'replace';
        }
        $scopeOpt = strtolower(trim((string)($options['restore_scope'] ?? 'all')));
        $restoreScope = in_array($scopeOpt, ['all', 'database', 'uploads'], true) ? $scopeOpt : 'all';
        $passphrase = trim((string)($options['passphrase'] ?? ''));
        $passphraseOrNull = $passphrase !== '' ? $passphrase : null;

        // Strict pre-flight inspection (manifest, ALL per-file SHA-256 checksums, PHP/MySQL/App/schema compatibility)
        $inspection = self::inspectBackup($cleanName, $passphraseOrNull);
        if (!$inspection['valid'] || empty($inspection['checksum_verified'])) {
            return ['success' => false, 'error' => $inspection['error'] ?: 'Backup inspection or checksum check failed.'];
        }

        // Create protected automatic pre-restore safety snapshot before altering live DB
        $safetyFile = '';
        if ($restoreScope !== 'uploads') {
            $safetySnap = self::createBackup('prerestore_safety', 'database', false, ['encrypt' => ($inspection['format'] === 'zip.enc')]);
            $safetyFile = $safetySnap['file'];
        }

        self::enableMaintenanceMode([
            'mode' => $mode,
            'restore_scope' => $restoreScope,
            'source_backup' => $cleanName,
            'safety_snapshot' => $safetyFile,
        ]);

        $jobId = bin2hex(random_bytes(12));
        $jobsRoot = self::$backupDir . '/jobs';
        $jobWorkDir = $jobsRoot . '/tmp_' . $jobId;
        $statePath = $jobsRoot . '/job_' . $jobId . '.json';

        if (!nhEnsureDir($jobWorkDir, 0755)) {
            self::disableMaintenanceMode();
            return ['success' => false, 'error' => 'Unable to initialize chunked restore workspace.'];
        }
        $htFile = $jobsRoot . '/.htaccess';
        if (!is_file($htFile)) {
            nhWriteFileAtomic($htFile, "Require all denied\nOptions -Indexes -ExecCGI\n", 0644);
        }

        try {
            $db = function_exists('getMigrationDB') ? getMigrationDB() : getDB();
            $sqlPath = '';
            $sqlSize = 0;
            $archiveZipPath = '';
            $restoreFiles = [];
            $restoreCode = !empty($options['restore_code']);

            if (in_array($inspection['format'], ['zip', 'zip.enc'], true) && class_exists('ZipArchive')) {
                $archiveZipPath = $filepath;
                if ($inspection['format'] === 'zip.enc') {
                    $archiveZipPath = $jobWorkDir . '/decrypted_archive.zip';
                    self::decryptArchiveFile($filepath, $archiveZipPath, $passphraseOrNull);
                }

                $zip = new ZipArchive();
                if ($zip->open($archiveZipPath) !== true) {
                    throw new RuntimeException("Failed to open archive '{$cleanName}'.");
                }

                try {
                    if ($restoreScope !== 'uploads' && $zip->locateName('database.sql') !== false) {
                        $sqlPath = $jobWorkDir . '/database.sql';
                        $inSql = $zip->getStream('database.sql');
                        $outSql = $inSql ? nhStreamCall(static fn () => fopen($sqlPath, 'wb'), $_) : false;
                        if (!$inSql || !$outSql) {
                            if ($inSql) fclose($inSql);
                            throw new RuntimeException('Unable to extract database.sql stream for chunked restore.');
                        }
                        while (!feof($inSql)) {
                            $buf = fread($inSql, 65536);
                            if ($buf === false || $buf === '') break;
                            fwrite($outSql, $buf);
                        }
                        fclose($inSql);
                        fclose($outSql);
                        $sqlSize = nhSafeFileSize($sqlPath);
                    }

                    if ($restoreScope !== 'database' || $restoreCode) {
                        for ($i = 0; $i < $zip->numFiles; $i++) {
                            $st = $zip->statIndex($i);
                            $eName = str_replace('\\', '/', (string)($st['name'] ?? ''));
                            if ($eName === '' || str_ends_with($eName, '/') || str_contains($eName, '..') || str_contains($eName, "\0")) {
                                continue;
                            }
                            if ($restoreScope !== 'database') {
                                if (str_starts_with($eName, 'uploads/')) {
                                    $restoreFiles[] = ['entry' => $eName, 'bucket' => 'uploads'];
                                    continue;
                                }
                                if (str_starts_with($eName, 'private_uploads/') || str_starts_with($eName, 'writable_uploads/')) {
                                    $restoreFiles[] = ['entry' => $eName, 'bucket' => 'private_uploads'];
                                    continue;
                                }
                            }
                            if ($restoreCode && str_starts_with($eName, 'code/')) {
                                $restoreFiles[] = ['entry' => $eName, 'bucket' => 'code'];
                            }
                        }
                    }
                } finally {
                    $zip->close();
                }
            } elseif ($inspection['format'] === 'sql' && $restoreScope !== 'uploads') {
                $sqlPath = $jobWorkDir . '/database.sql';
                if (!copy($filepath, $sqlPath)) {
                    throw new RuntimeException('Unable to stage SQL dump for chunked restore.');
                }
                $sqlSize = nhSafeFileSize($sqlPath);
            }

            if ($sqlSize > 0) {
                self::dropTemporaryTables($db, 'tmp_rst_');
                self::dropTemporaryTables($db, 'stg_rst_');
                self::dropTemporaryTables($db, 'old_rst_');
            }

            file_put_contents($jobWorkDir . '/restore_files.json', json_encode($restoreFiles, JSON_UNESCAPED_SLASHES));

            $initialPhase = ($sqlSize > 0) ? 'sql' : (!empty($restoreFiles) ? 'files' : 'finalize');
            // Strip bulky live_comparison arrays before storing inside state JSON
            $leanInspection = $inspection;
            $leanInspection['live_comparison'] = [];

            $state = [
                'job_id' => $jobId,
                'job_kind' => 'restore',
                'source_file' => $cleanName,
                'format' => $inspection['format'],
                'archive_zip_path' => $archiveZipPath,
                'mode' => $mode,
                'restore_scope' => $restoreScope,
                'safety_snapshot' => $safetyFile,
                'options' => [
                    'migrate_urls' => !empty($options['migrate_urls']),
                    'source_url' => (string)($options['source_url'] ?? ''),
                    'target_url' => (string)($options['target_url'] ?? ''),
                    'skip_auto_migrations' => !empty($options['skip_auto_migrations']),
                    'drop_extra_tables' => !empty($options['drop_extra_tables']),
                    'overwrite_older' => !empty($options['overwrite_older']),
                    'restore_code' => $restoreCode,
                ],
                'inspection' => $leanInspection,
                'phase' => $initialPhase,
                'sql_size' => $sqlSize,
                'sql_offset' => 0,
                'slice_in_progress' => false,
                'statements' => 0,
                'created_tables' => [],
                'post_swap_fks' => [],
                'stg_tables' => [],
                'total_files' => count($restoreFiles),
                'file_index' => 0,
                'public_files_restored' => 0,
                'private_files_restored' => 0,
                'code_files_restored' => 0,
                'percent' => 4,
                'message' => "Safety snapshot created ({$safetyFile}). Initialized chunked restore job...",
                'created_at' => time(),
                'updated_at' => time(),
            ];
            nhWriteFileAtomic($statePath, json_encode($state, JSON_UNESCAPED_SLASHES), 0640);

            return [
                'success' => true,
                'completed' => false,
                'job_id' => $jobId,
                'job_kind' => 'restore',
                'phase' => $initialPhase,
                'percent' => 4,
                'safety_snapshot' => $safetyFile,
                'sql_size' => $sqlSize,
                'total_files' => count($restoreFiles),
                'message' => $state['message'],
            ];
        } catch (Throwable $e) {
            self::deleteDirRecursive($jobWorkDir);
            nhSafeUnlink($statePath);
            self::disableMaintenanceMode();
            error_log('[CHUNKED RESTORE START ERROR]: ' . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Advance a chunked, resumable restore job within a bounded wall-clock slice.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function stepChunkedRestore(string $jobId, array $options = []): array {
        self::applyLongRunningGuards(60, '512M');
        self::init();

        if (preg_match('/^[a-f0-9]{16,32}$/', $jobId) !== 1) {
            return ['success' => false, 'completed' => false, 'error' => 'Invalid restore job identifier.'];
        }

        $jobsRoot = self::$backupDir . '/jobs';
        $statePath = $jobsRoot . '/job_' . $jobId . '.json';
        $jobWorkDir = $jobsRoot . '/tmp_' . $jobId;

        if (!is_file($statePath) || !is_dir($jobWorkDir)) {
            return ['success' => false, 'completed' => false, 'error' => 'Restore job state not found or already completed.'];
        }

        $state = json_decode((string)file_get_contents($statePath), true);
        if (!is_array($state) || ($state['job_kind'] ?? '') !== 'restore') {
            return ['success' => false, 'completed' => false, 'error' => 'Corrupted chunked restore state.'];
        }

        $sliceBudget = isset($options['slice_budget_sec']) ? max(0.05, (float)$options['slice_budget_sec']) : 4.0;
        $maxStatements = isset($options['max_statements']) ? max(5, (int)$options['max_statements']) : 400;
        $maxFiles = isset($options['max_files']) ? max(1, (int)$options['max_files']) : 150;
        $sliceStart = microtime(true);

        $db = function_exists('getMigrationDB') ? getMigrationDB() : getDB();
        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3);
        $safetyFile = (string)($state['safety_snapshot'] ?? '');

        try {
            // PHASE 1: STREAM & EXECUTE SQL STATEMENTS INTO STAGING/TEMP TABLES FROM BYTE OFFSET
            if (($state['phase'] ?? '') === 'sql') {
                $sqlPath = $jobWorkDir . '/database.sql';
                $mode = (string)($state['mode'] ?? 'replace');
                $db->exec("SET FOREIGN_KEY_CHECKS = 0;");
                $db->exec("SET UNIQUE_CHECKS = 0;");

                $createdTables = is_array($state['created_tables'] ?? null) ? $state['created_tables'] : [];
                $postSwapFks = is_array($state['post_swap_fks'] ?? null) ? $state['post_swap_fks'] : [];
                $stgTables = is_array($state['stg_tables'] ?? null) ? $state['stg_tables'] : [];

                $nextOffset = (int)($state['sql_offset'] ?? 0);
                $replaySafe = !empty($state['slice_in_progress']);
                $hitEof = true;

                // Mark SQL slice active before executing statements so unexpected kills/timeouts replay safely
                if (!$replaySafe) {
                    $state['slice_in_progress'] = true;
                    $state['updated_at'] = time();
                    self::persistChunkJobState($statePath, $state);
                }

                $ran = self::streamSqlStatements(
                    $sqlPath,
                    function (string $stmt) use ($db, $mode, $replaySafe, &$createdTables, &$postSwapFks, &$stgTables): void {
                        if ($mode === 'replace') {
                            self::executeAtomicReplaceStatement($stmt, $db, $createdTables, $postSwapFks, $replaySafe);
                        } else {
                            self::executeStagingStatement($stmt, $db, $stgTables, $replaySafe);
                        }
                    },
                    $nextOffset,
                    $maxStatements,
                    $sliceBudget,
                    $nextOffset,
                    $hitEof
                );

                // Discover any staged/temp tables created prior to an interrupted uncheckpointed slice
                if ($replaySafe) {
                    $pfx = ($mode === 'replace') ? 'tmp_rst_' : 'stg_rst_';
                    foreach ($db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $tblName) {
                        $tStr = (string)$tblName;
                        if (str_starts_with($tStr, $pfx)) {
                            $orig = substr($tStr, strlen($pfx));
                            if ($orig !== '') {
                                if ($mode === 'replace') {
                                    $createdTables[$orig] = $tStr;
                                } else {
                                    $stgTables[$orig] = $tStr;
                                }
                            }
                        }
                    }
                }

                $state['sql_offset'] = $nextOffset;
                $state['slice_in_progress'] = false;
                $state['statements'] = (int)($state['statements'] ?? 0) + $ran;
                $state['created_tables'] = $createdTables;
                $state['post_swap_fks'] = $postSwapFks;
                $state['stg_tables'] = $stgTables;

                if ($hitEof) {
                    if ($mode === 'replace') {
                        self::finalizeReplaceRestoreSwap($db, $createdTables, $postSwapFks, $state['options'] ?? []);
                    } else {
                        self::finalizeMergeRestoreFromStaging($db, $stgTables, $state['options'] ?? []);
                    }
                    $state['phase'] = ((int)($state['total_files'] ?? 0) > 0) ? 'files' : 'finalize';
                }

                $pct = self::computeChunkProgressPercent($state);
                $msg = $hitEof
                    ? "Database schema & rows committed ({$state['statements']} statements)."
                    : "Restoring database SQL (" . $pct . "% — {$state['statements']} statements)...";
                $state['percent'] = $pct;
                $state['message'] = $msg;
                $state['updated_at'] = time();
                self::persistChunkJobState($statePath, $state);

                return [
                    'success' => true,
                    'completed' => false,
                    'job_id' => $jobId,
                    'job_kind' => 'restore',
                    'phase' => $state['phase'],
                    'percent' => $pct,
                    'message' => $msg,
                ];
            }

            // PHASE 2: EXTRACT UPLOADED & OPTIONAL CODE FILES IN TIME-BOUNDED STREAMED BATCHES
            if (($state['phase'] ?? '') === 'files') {
                $files = json_decode(nhReadFile($jobWorkDir . '/restore_files.json') ?? '', true) ?: [];
                $totalFiles = count($files);
                $archiveZipPath = (string)($state['archive_zip_path'] ?? '');
                if ($archiveZipPath === '' || !is_file($archiveZipPath)) {
                    throw new RuntimeException('Staged archive ZIP missing for file extraction phase.');
                }

                $zip = new ZipArchive();
                if ($zip->open($archiveZipPath) !== true) {
                    throw new RuntimeException('Unable to reopen archive ZIP during chunked restore.');
                }

                $pubRoot = $rootPath . '/public/uploads';
                $privRoot = $rootPath . '/writable/uploads';
                nhEnsureDir($pubRoot, 0755);
                nhEnsureDir($privRoot, 0755);
                $pubNorm = rtrim(str_replace('\\', '/', realpath($pubRoot) ?: $pubRoot), '/') . '/';
                $privNorm = rtrim(str_replace('\\', '/', realpath($privRoot) ?: $privRoot), '/') . '/';
                $codeNorm = rtrim(str_replace('\\', '/', realpath($rootPath) ?: $rootPath), '/') . '/';

                $doneThisSlice = 0;
                try {
                    while ((int)$state['file_index'] < $totalFiles) {
                        $item = $files[(int)$state['file_index']];
                        $entry = (string)($item['entry'] ?? '');
                        $bucket = (string)($item['bucket'] ?? 'uploads');
                        if ($bucket === 'uploads') {
                            if (self::extractSingleArchiveEntry($zip, $entry, 'uploads/', $pubNorm, true)) {
                                $state['public_files_restored'] = (int)($state['public_files_restored'] ?? 0) + 1;
                            }
                        } elseif ($bucket === 'private_uploads') {
                            $pref = str_starts_with($entry, 'writable_uploads/') ? 'writable_uploads/' : 'private_uploads/';
                            if (self::extractSingleArchiveEntry($zip, $entry, $pref, $privNorm, true)) {
                                $state['private_files_restored'] = (int)($state['private_files_restored'] ?? 0) + 1;
                            }
                        } elseif ($bucket === 'code') {
                            if (self::extractSingleArchiveEntry($zip, $entry, 'code/', $codeNorm, false)) {
                                $state['code_files_restored'] = (int)($state['code_files_restored'] ?? 0) + 1;
                            }
                        }
                        $state['file_index']++;
                        $doneThisSlice++;

                        if ($doneThisSlice >= $maxFiles || (microtime(true) - $sliceStart) >= $sliceBudget) {
                            break;
                        }
                    }
                } finally {
                    $zip->close();
                }

                if ((int)$state['file_index'] >= $totalFiles) {
                    $state['phase'] = 'finalize';
                }
                $pct = self::computeChunkProgressPercent($state);
                $msg = "Restored {$state['file_index']}/{$totalFiles} files...";
                $state['percent'] = $pct;
                $state['message'] = $msg;
                $state['updated_at'] = time();
                self::persistChunkJobState($statePath, $state);

                return [
                    'success' => true,
                    'completed' => false,
                    'job_id' => $jobId,
                    'job_kind' => 'restore',
                    'phase' => $state['phase'],
                    'percent' => $pct,
                    'message' => $msg,
                ];
            }

            // PHASE 3: FINALIZE AUTO-MIGRATIONS, URL REWRITE, CACHE FLUSH, SESSION INVALIDATION, INTEGRITY & CLEANUP
            $result = self::finalizePostRestoreTasks(
                $db,
                is_array($state['inspection'] ?? null) ? $state['inspection'] : [],
                (string)$state['source_file'],
                (string)$state['mode'],
                (string)$state['restore_scope'],
                (int)($state['statements'] ?? 0),
                (int)($state['public_files_restored'] ?? 0),
                (int)($state['private_files_restored'] ?? 0),
                $safetyFile,
                is_array($state['options'] ?? null) ? $state['options'] : []
            );

            nhSafeUnlink($statePath);
            self::deleteDirRecursive($jobWorkDir);

            return [
                'success' => true,
                'completed' => true,
                'job_id' => $jobId,
                'job_kind' => 'restore',
                'phase' => 'done',
                'percent' => 100,
                'message' => 'Restore completed and verified cleanly.',
                'restore' => $result,
            ];
        } catch (Throwable $e) {
            error_log('[CHUNKED RESTORE ERROR]: ' . $e->getMessage() . '. Initiating safety rollback to ' . $safetyFile);
            self::dropTemporaryTables($db, 'tmp_rst_');
            self::dropTemporaryTables($db, 'stg_rst_');
            $rbOk = ($safetyFile !== '') ? self::restoreSafetySnapshot($safetyFile, $db) : false;
            self::disableMaintenanceMode();
            nhSafeUnlink($statePath);
            self::deleteDirRecursive($jobWorkDir);
            return [
                'success' => false,
                'completed' => false,
                'job_id' => $jobId,
                'job_kind' => 'restore',
                'safety_snapshot' => $safetyFile,
                'rolled_back_to' => $rbOk ? $safetyFile : 'failed',
                'error' => 'Chunked restore failed: ' . $e->getMessage() . ($rbOk ? " (Rolled back automatically to {$safetyFile}.)" : ''),
            ];
        }
    }

    /**
     * Persist chunked backup/restore job state atomically or fail loudly rather than dropping offset progress.
     *
     * @param array<string, mixed> $state
     */
    private static function persistChunkJobState(string $statePath, array $state): void {
        $encoded = json_encode($state, JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded) || !nhWriteFileAtomic($statePath, $encoded, 0640)) {
            throw new RuntimeException('Unable to persist chunked backup/restore state checkpoint.');
        }
    }

    private static function computeChunkProgressPercent(array $state): int {
        if (($state['job_kind'] ?? 'backup') === 'restore') {
            $sqlSize = max(0, (int)($state['sql_size'] ?? 0));
            $totalFiles = max(0, (int)($state['total_files'] ?? 0));
            $sqlFrac = $sqlSize > 0 ? min(1.0, ((int)($state['sql_offset'] ?? 0)) / $sqlSize) : 1.0;
            $fileFrac = $totalFiles > 0 ? min(1.0, ((int)($state['file_index'] ?? 0)) / $totalFiles) : 1.0;
            if ($sqlSize > 0 && $totalFiles > 0) {
                return max(4, min(96, (int)round(5 + ($sqlFrac * 60) + ($fileFrac * 30))));
            }
            if ($sqlSize > 0) {
                return max(4, min(96, (int)round(5 + ($sqlFrac * 90))));
            }
            return max(4, min(96, (int)round(5 + ($fileFrac * 90))));
        }

        $totalTables = max(1, count($state['tables'] ?? []));
        $totalFiles = max(0, (int)($state['total_files'] ?? 0));
        $type = (string)($state['type'] ?? 'database');

        if ($type === 'database') {
            $ratio = min(1.0, ((int)$state['table_index']) / $totalTables);
            return max(3, min(95, (int)round(5 + $ratio * 88)));
        }
        if ($type === 'files') {
            $denom = max(1, $totalFiles);
            $ratio = min(1.0, ((int)$state['file_index']) / $denom);
            return max(3, min(95, (int)round(5 + $ratio * 88)));
        }

        // Full backup: 50% DB, 42% files, remainder finalize
        $dbFrac = min(1.0, ((int)$state['table_index']) / $totalTables);
        $fileFrac = $totalFiles > 0 ? min(1.0, ((int)$state['file_index']) / $totalFiles) : 1.0;
        return max(3, min(96, (int)round(5 + ($dbFrac * 48) + ($fileFrac * 42))));
    }

    private static function cleanupStaleChunkJobs(int $maxAgeSeconds = 86400): void {
        $jobsRoot = self::$backupDir . '/jobs';
        if (!is_dir($jobsRoot)) {
            return;
        }
        $now = time();
        foreach (scandir($jobsRoot) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.htaccess') {
                continue;
            }
            $p = $jobsRoot . '/' . $entry;
            $mtime = file_exists($p) ? filemtime($p) : false;
            if ($mtime !== false && ($now - $mtime) > $maxAgeSeconds) {
                is_dir($p) ? self::deleteDirRecursive($p) : nhSafeUnlink($p);
            }
        }
    }

    /**
     * Encrypt and store a temporary job passphrase inside the protected jobs workdir until finalize.
     */
    private static function sealChunkJobPassphrase(string $jobWorkDir, string $passphrase): void {
        $base = defined('APP_KEY') && APP_KEY !== '' ? (string)APP_KEY : __DIR__;
        $key = hash_hkdf('sha256', $base, 32, 'nexhire:chunk_job_pass:' . basename($jobWorkDir), '');
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($passphrase, self::ENC_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, basename($jobWorkDir), 16);
        if ($cipher === false || strlen($tag) !== 16) {
            throw new RuntimeException('Failed to seal temporary backup job credentials.');
        }
        nhWriteFileAtomic($jobWorkDir . '/pass.dat', json_encode([
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'cipher' => base64_encode($cipher),
        ]), 0600);
    }

    /**
     * Recover sealed passphrase for a resumable chunked backup or restore job.
     */
    private static function unsealChunkJobPassphrase(string $jobWorkDir): ?string {
        $file = $jobWorkDir . '/pass.dat';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode(nhReadFile($file) ?? '', true);
        if (!is_array($data)) {
            return null;
        }
        $iv = base64_decode((string)($data['iv'] ?? ''), true);
        $tag = base64_decode((string)($data['tag'] ?? ''), true);
        $cipher = base64_decode((string)($data['cipher'] ?? ''), true);
        if ($iv === false || $tag === false || $cipher === false || strlen($iv) !== 12 || strlen($tag) !== 16) {
            return null;
        }
        $base = defined('APP_KEY') && APP_KEY !== '' ? (string)APP_KEY : __DIR__;
        $key = hash_hkdf('sha256', $base, 32, 'nexhire:chunk_job_pass:' . basename($jobWorkDir), '');
        $plain = openssl_decrypt($cipher, self::ENC_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, basename($jobWorkDir));
        return $plain !== false ? $plain : null;
    }
}
