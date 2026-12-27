<?php
/**
 * Trait BackupRestoreEngineTrait
 * Atomic table-swap restore, merge restore, SQL streaming, and post-restore integrity.
 */
trait BackupRestoreEngineTrait {

    /**
     * Restore database and uploads from backup archive.
     * Modes:
     * - 'replace': Atomic Table Swapping (tmp_rst_{table} -> RENAME -> live). Leaves live site untouched if error occurs.
     * - 'merge': Smart duplicate detection with foreign key ID remapping (0 duplicate guarantee across repeated restores).
     *
     * Protected by:
     * - Pre-Restore Automatic Safety Snapshot
     * - System Maintenance Mode Toggle
     * - Automatic Rollback to Safety Snapshot on any error
     * - Post-Restore Session Invalidation (non-admin) & Cache Flush
     * - Post-Restore Data Integrity Verification
     *
     * @param string $filename Basename of backup archive
     * @param string $mode 'replace' or 'merge'
     * @param array $options Options (e.g. 'overwrite_older' => bool)
     * @return array{
     *   success: bool,
     *   mode: string,
     *   restore_scope?: string,
     *   statements: int,
     *   public_files_restored?: int,
     *   private_files_restored?: int,
     *   url_migration?: array<string, mixed>,
     *   safety_snapshot: string,
     *   rolled_back_to: string,
     *   migrated_count: int,
     *   integrity: array<string, mixed>,
     *   error: string
     * }
     */
    public static function restore(string $filename, string $mode = 'replace', array $options = []): array {
        self::applyLongRunningGuards(0, '512M');
        self::init();
        $cleanName = basename($filename);
        $filepath = self::$backupDir . '/' . $cleanName;

        if (!file_exists($filepath)) {
            return [
                'success' => false,
                'mode' => $mode,
                'statements' => 0,
                'safety_snapshot' => '',
                'rolled_back_to' => '',
                'migrated_count' => 0,
                'integrity' => [],
                'error' => "Backup file '{$cleanName}' not found."
            ];
        }

        $mode = strtolower(trim($mode));
        if (!in_array($mode, ['replace', 'merge'], true)) {
            $mode = 'replace';
        }
        $scopeOpt = strtolower(trim((string)($options['restore_scope'] ?? 'all')));
        $restoreScope = in_array($scopeOpt, ['all', 'database', 'uploads'], true) ? $scopeOpt : 'all';
        $passphrase = trim((string)($options['passphrase'] ?? ''));
        $passphraseOrNull = $passphrase !== '' ? $passphrase : null;

        // STEP 1: PRE-FLIGHT VALIDATION (verifies SHA-256 sidecar/archive checksums and zip manifest metadata before restore)
        $inspection = self::inspectBackup($cleanName, $passphraseOrNull);
        if (!$inspection['valid'] || empty($inspection['checksum_verified'])) {
            return [
                'success' => false,
                'mode' => $mode,
                'statements' => 0,
                'safety_snapshot' => '',
                'rolled_back_to' => '',
                'migrated_count' => 0,
                'integrity' => [],
                'error' => $inspection['error'] ?: 'Backup checksum validation failed.'
            ];
        }

        // STEP 2: CREATE AUTOMATIC PRE-RESTORE SAFETY SNAPSHOT (only needed when DB may change)
        $safetyFile = '';
        if ($restoreScope !== 'uploads') {
            $safetySnapshot = self::createBackup('prerestore_safety', 'database', false, ['encrypt' => ($inspection['format'] === 'zip.enc')]);
            $safetyFile = $safetySnapshot['file'];
        }

        // STEP 3: ENABLE MAINTENANCE MODE
        self::enableMaintenanceMode([
            'mode' => $mode,
            'restore_scope' => $restoreScope,
            'source_backup' => $cleanName,
            'safety_snapshot' => $safetyFile
        ]);

        $db = function_exists('getMigrationDB') ? getMigrationDB() : getDB();
        $tempExtractedSql = null;
        $tempExtractDir = null;
        $executedStatements = 0;
        $publicUploadsRestored = 0;
        $privateUploadsRestored = 0;

        try {
            // STEP 4: EXTRACT BACKUP CONTENTS
            if (in_array($inspection['format'], ['zip', 'zip.enc'], true) && class_exists('ZipArchive')) {
                $tempExtractDir = self::$backupDir . '/rst_' . uniqid();
                nhEnsureDir($tempExtractDir, 0755);

                $archiveZipPath = $filepath;
                if ($inspection['format'] === 'zip.enc') {
                    $archiveZipPath = $tempExtractDir . '/decrypted_archive.zip';
                    self::decryptArchiveFile($filepath, $archiveZipPath, $passphraseOrNull);
                }

                $zip = new ZipArchive();
                if ($zip->open($archiveZipPath) !== true) {
                    throw new RuntimeException("Failed to open backup archive {$cleanName}");
                }

                $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3);

                // Extract database.sql via 64 KiB stream if database restore is in scope
                if ($restoreScope !== 'uploads' && $zip->locateName('database.sql') !== false) {
                    $tempExtractedSql = $tempExtractDir . '/database.sql';
                    $sqlIn = $zip->getStream('database.sql');
                    $sqlOut = $sqlIn ? nhStreamCall(static fn () => fopen($tempExtractedSql, 'wb'), $_) : false;
                    if (!$sqlIn || !$sqlOut) {
                        if ($sqlIn) fclose($sqlIn);
                        throw new RuntimeException('Failed to stream database.sql from backup archive.');
                    }
                    while (!feof($sqlIn)) {
                        fwrite($sqlOut, fread($sqlIn, 65536));
                    }
                    fclose($sqlIn);
                    fclose($sqlOut);
                }

                // Extract public and private upload buckets cleanly (when uploads are in scope)
                if ($restoreScope !== 'database') {
                    $publicUploadsRestored = self::extractArchiveBucket($zip, 'uploads/', $rootPath . '/public/uploads');
                    $privateUploadsRestored = self::extractArchiveBucket($zip, 'private_uploads/', $rootPath . '/writable/uploads')
                        + self::extractArchiveBucket($zip, 'writable_uploads/', $rootPath . '/writable/uploads');
                }

                // Optional explicit code extraction only when requested cleanly (never overwrites .env or writable/)
                if (!empty($options['restore_code'])) {
                    self::extractArchiveBucket($zip, 'code/', $rootPath, false);
                }

                $zip->close();
            } elseif ($inspection['format'] === 'sql' && $restoreScope !== 'uploads') {
                $tempExtractedSql = $filepath;
            }

            // STEP 5: RESTORE DATABASE EXECUTION
            if ($restoreScope !== 'uploads' && $tempExtractedSql && file_exists($tempExtractedSql)) {
                if ($mode === 'replace') {
                    $executedStatements = self::executeReplaceRestoreAtomic($tempExtractedSql, $db, $inspection['manifest'], $options);
                } else {
                    $executedStatements = self::executeMergeRestoreSmart($tempExtractedSql, $db, $options);
                }
            }

            if ($tempExtractDir && is_dir($tempExtractDir)) {
                self::deleteDirRecursive($tempExtractDir);
            }

            // STEPS 6 & 7: AUTO-MIGRATE, URL REWRITE, CACHE FLUSH, SESSION INVALIDATION, INTEGRITY & AUDIT
            return self::finalizePostRestoreTasks(
                $db,
                $inspection,
                $cleanName,
                $mode,
                $restoreScope,
                $executedStatements,
                $publicUploadsRestored,
                $privateUploadsRestored,
                $safetyFile,
                $options
            );

        } catch (Throwable $e) {
            // STEP 8: EMERGENCY AUTOMATIC ROLLBACK GUARD
            error_log("[BACKUP RESTORE ERROR]: Restoration of {$cleanName} failed: " . $e->getMessage() . ". Initiating automatic safety rollback to {$safetyFile}...");

            if ($tempExtractDir && is_dir($tempExtractDir)) {
                self::deleteDirRecursive($tempExtractDir);
            }

            // Clean up any lingering temporary or staging tables
            self::dropTemporaryTables($db, 'tmp_rst_');
            self::dropTemporaryTables($db, 'stg_rst_');

            $rollbackSuccess = self::restoreSafetySnapshot($safetyFile, $db);

            // Ensure maintenance mode is cleared so site is not stuck
            self::disableMaintenanceMode();

            return [
                'success' => false,
                'mode' => $mode,
                'statements' => 0,
                'safety_snapshot' => $safetyFile,
                'rolled_back_to' => $rollbackSuccess ? $safetyFile : 'failed',
                'migrated_count' => 0,
                'integrity' => [],
                'error' => "Restoration failed: {$e->getMessage()}. " . 
                    ($rollbackSuccess ? "System was automatically and safely rolled back to pre-restore snapshot ({$safetyFile})." : "Emergency rollback encountered a failure.")
            ];
        }
    }

    /**
     * Shared post-restore workflow: auto-migrations, URL rewrite, cache flush,
     * non-admin session invalidation, integrity verification, maintenance clear, and audit log.
     *
     * @return array<string, mixed>
     */
    private static function finalizePostRestoreTasks(
        PDO $db,
        array $inspection,
        string $cleanName,
        string $mode,
        string $restoreScope,
        int $executedStatements,
        int $publicUploadsRestored,
        int $privateUploadsRestored,
        string $safetyFile,
        array $options = []
    ): array {
        $migratedCount = 0;
        $urlMigration = null;

        if ($restoreScope !== 'uploads') {
            if (($inspection['schema_status'] ?? '') === 'older_schema_allowed' && empty($options['skip_auto_migrations'])) {
                $applied = self::runPendingMigrations();
                $migratedCount = count($applied);
            }

            if (!empty($options['migrate_urls'])) {
                $srcUrl = trim((string)($options['source_url'] ?? ($inspection['manifest']['app_url'] ?? '')));
                $tgtUrl = trim((string)($options['target_url'] ?? (defined('BASE_URL') ? BASE_URL : '')));
                if ($srcUrl !== '' && $tgtUrl !== '' && strcasecmp(rtrim($srcUrl, '/'), rtrim($tgtUrl, '/')) !== 0) {
                    $urlMigration = self::replaceUrlsInDatabase($db, $srcUrl, $tgtUrl, false);
                }
            }

            $adminUserId = class_exists('Session') ? Session::userId() : null;
            if ($adminUserId) {
                $db->prepare("UPDATE users SET session_version = session_version + 1 WHERE id != ?")->execute([$adminUserId]);
            } else {
                $db->exec("UPDATE users SET session_version = session_version + 1 WHERE role != 'admin'");
            }
        }

        if (class_exists('Cache')) {
            Cache::flush();
        }

        $integrity = self::verifyDataIntegrity($db);
        self::disableMaintenanceMode();

        if (class_exists('App\\Services\\AuditService')) {
            \App\Services\AuditService::logAdminAction(
                'backup_restored',
                "Backup restore completed [Mode: {$mode}, Scope: {$restoreScope}] from: {$cleanName} ({$executedStatements} statements, {$publicUploadsRestored}+{$privateUploadsRestored} files, {$migratedCount} auto-migrations)",
                'system',
                null,
                [],
                ['file' => $cleanName, 'mode' => $mode, 'scope' => $restoreScope, 'statements' => $executedStatements, 'public_files' => $publicUploadsRestored, 'private_files' => $privateUploadsRestored, 'safety' => $safetyFile, 'integrity' => $integrity]
            );
        }
        if (function_exists('logActivity')) {
            logActivity('backup_restored', "System restored ({$mode}/{$restoreScope}) from {$cleanName}", 'system');
        }

        return [
            'success' => true,
            'mode' => $mode,
            'restore_scope' => $restoreScope,
            'statements' => $executedStatements,
            'public_files_restored' => $publicUploadsRestored,
            'private_files_restored' => $privateUploadsRestored,
            'url_migration' => $urlMigration,
            'safety_snapshot' => $safetyFile,
            'rolled_back_to' => '',
            'migrated_count' => $migratedCount,
            'integrity' => $integrity,
            'error' => ''
        ];
    }

    /**
     * Safely extract one upload/code bucket from an archive into a target folder using streaming 64 KiB reads.
     */
    private static function extractArchiveBucket(ZipArchive $zip, string $zipPrefix, string $targetDir, bool $blockExecutables = true): int {
        $prefix = rtrim(str_replace('\\', '/', $zipPrefix), '/') . '/';
        nhEnsureDir($targetDir, 0755);
        $realTargetRoot = realpath($targetDir);
        if ($realTargetRoot === false) {
            return 0;
        }
        $realTargetRootNorm = rtrim(str_replace('\\', '/', $realTargetRoot), '/') . '/';
        $restoredCount = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $entryName = str_replace('\\', '/', (string)($stat['name'] ?? ''));
            if (!str_starts_with($entryName, $prefix) || str_ends_with($entryName, '/')) {
                continue;
            }
            if (self::extractSingleArchiveEntry($zip, $entryName, $prefix, $realTargetRootNorm, $blockExecutables)) {
                $restoredCount++;
            }
        }

        return $restoredCount;
    }

    /**
     * Stream-extract one archive entry safely into a verified target directory.
     */
    private static function extractSingleArchiveEntry(ZipArchive $zip, string $entryName, string $zipPrefix, string $realTargetRootNorm, bool $blockExecutables = true): bool {
        if (str_contains($entryName, "\0") || str_contains($entryName, '..')) {
            return false;
        }
        $prefixLen = strlen($zipPrefix);
        $subPath = ltrim(substr($entryName, $prefixLen), '/');
        if ($subPath === '') {
            return false;
        }
        if ($blockExecutables && preg_match('#\.(php[0-9]?|phtml|phar|pht|phps|cgi|pl|py|sh|exe)$#i', $subPath) === 1) {
            return false;
        }
        if (!$blockExecutables && (preg_match('#(^|/)\.env(\.|$)#i', $subPath) === 1 || str_starts_with(strtolower($subPath), 'writable/'))) {
            return false;
        }
        $destPath = $realTargetRootNorm . $subPath;
        $destDir = dirname($destPath);
        nhEnsureDir($destDir, 0755);
        $realDestDir = realpath($destDir);
        if ($realDestDir === false) {
            return false;
        }
        $realDestDirNorm = rtrim(str_replace('\\', '/', $realDestDir), '/') . '/';
        if (!str_starts_with($realDestDirNorm, $realTargetRootNorm)) {
            return false;
        }
        $stream = $zip->getStream($entryName);
        if (!$stream) {
            return false;
        }
        $ok = false;
        $partPath = $destPath . '.part_' . bin2hex(random_bytes(4));
        $outFp = nhStreamCall(static fn () => fopen($partPath, 'wb'), $_);
        if ($outFp) {
            $writeFailed = false;
            while (!feof($stream)) {
                $buf = fread($stream, 65536);
                if ($buf === false) {
                    $writeFailed = true;
                    break;
                }
                if ($buf === '') {
                    break;
                }
                if (fwrite($outFp, $buf) === false) {
                    $writeFailed = true;
                    break;
                }
            }
            fclose($outFp);
            if (!$writeFailed) {
                $moved = false;
                for ($att = 0; $att < 4; $att++) {
                    if (nhStreamCall(static fn (): bool => rename($partPath, $destPath), $_)) {
                        $moved = true;
                        break;
                    }
                    usleep(5000);
                }
                $ok = $moved;
            }
            if (!$ok) {
                nhSafeUnlink($partPath);
            }
        }
        fclose($stream);
        return $ok;
    }

    /**
     * Restore a previously captured safety snapshot atomically (no nested safety snapshot).
     * Shared recovery helper for BackupManager::restore(), dbImport(), runMigration(), and runAllMigrations().
     */
    public static function restoreSafetySnapshot(string $safetyFile, ?PDO $db = null): bool {
        self::init();
        $cleanSafety = basename(trim($safetyFile));
        if ($cleanSafety === '' || $cleanSafety !== trim($safetyFile)) {
            return false;
        }
        $safetyPath = self::$backupDir . '/' . $cleanSafety;
        if (!file_exists($safetyPath)) {
            return false;
        }

        $targetDb = $db ?? (function_exists('getMigrationDB') ? getMigrationDB() : getDB());
        $tempRollbackSql = null;
        $tempRollbackZip = null;
        try {
            self::dropTemporaryTables($targetDb, 'tmp_rst_');
            self::dropTemporaryTables($targetDb, 'old_rst_');

            if ((str_ends_with(strtolower($safetyPath), '.zip') || str_ends_with(strtolower($safetyPath), self::ENCRYPTED_EXT)) && class_exists('ZipArchive')) {
                $rollbackZipSource = $safetyPath;
                if (str_ends_with(strtolower($safetyPath), self::ENCRYPTED_EXT)) {
                    $tempRollbackZip = self::$backupDir . '/tmp_rollback_zip_' . uniqid() . '.zip';
                    self::decryptArchiveFile($safetyPath, $tempRollbackZip);
                    $rollbackZipSource = $tempRollbackZip;
                }
                $rZip = new ZipArchive();
                if ($rZip->open($rollbackZipSource) === true) {
                    $tempRollbackSql = self::$backupDir . '/tmp_rollback_' . uniqid() . '.sql';
                    $sqlData = $rZip->getFromName('database.sql');
                    if (is_string($sqlData) && $sqlData !== '') {
                        file_put_contents($tempRollbackSql, $sqlData);
                    }
                    $rZip->close();
                }
            } else {
                $tempRollbackSql = $safetyPath;
            }

            if ($tempRollbackSql && file_exists($tempRollbackSql)) {
                self::executeReplaceRestoreAtomic($tempRollbackSql, $targetDb, []);
                return true;
            }
            return false;
        } catch (Throwable $rbEx) {
            error_log("[BACKUP ROLLBACK FATAL]: Automatic safety rollback ({$cleanSafety}) failed: " . $rbEx->getMessage());
            return false;
        } finally {
            if ($tempRollbackZip) {
                nhSafeUnlink($tempRollbackZip);
            }
            if ($tempRollbackSql && $tempRollbackSql !== $safetyPath) {
                nhSafeUnlink($tempRollbackSql);
            }
        }
    }

    /**
     * Mode A: Full Replace Restore using Atomic Table Swapping.
     * Populates tmp_rst_{table} first, verifies integrity, then swaps tables atomically.
     */
    private static function executeReplaceRestoreAtomic(string $sqlFilepath, PDO $db, array $manifest, array $options = []): int {
        $db->exec("SET FOREIGN_KEY_CHECKS = 0;");
        $db->exec("SET UNIQUE_CHECKS = 0;");

        // Ensure clean slate by dropping any stale temporary tables from prior interrupted runs
        self::dropTemporaryTables($db, 'tmp_rst_');
        self::dropTemporaryTables($db, 'old_rst_');

        // Step 1: Parse and execute into tmp_rst_{table}
        $createdTables = [];
        $postSwapFks = [];
        $executed = self::streamSqlStatements($sqlFilepath, function (string $stmt) use ($db, &$createdTables, &$postSwapFks) {
            self::executeAtomicReplaceStatement($stmt, $db, $createdTables, $postSwapFks);
        });

        self::finalizeReplaceRestoreSwap($db, $createdTables, $postSwapFks, $options);
        return $executed;
    }

    /**
     * Atomically swap tmp_rst_{table} tables into live tables, sync AUTO_INCREMENT, and re-apply FKs.
     */
    private static function finalizeReplaceRestoreSwap(PDO $db, array $createdTables, array $postSwapFks, array $options = []): void {
        $db->exec("SET FOREIGN_KEY_CHECKS = 0;");
        $db->exec("SET UNIQUE_CHECKS = 0;");

        // Atomic Table Swapping: RENAME TABLE live -> old, tmp -> live
        $currentTablesStmt = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
        $liveTables = [];
        while ($t = $currentTablesStmt->fetch(PDO::FETCH_NUM)) {
            $liveTables[] = $t[0];
        }
        $currentTablesStmt->closeCursor();

        foreach ($createdTables as $origTable => $tmpTable) {
            if (in_array($origTable, $liveTables, true)) {
                $oldTable = 'old_rst_' . $origTable;
                $db->exec("DROP TABLE IF EXISTS `{$oldTable}`;");
                $db->exec("RENAME TABLE `{$origTable}` TO `{$oldTable}`, `{$tmpTable}` TO `{$origTable}`;");
                $db->exec("DROP TABLE IF EXISTS `{$oldTable}`;");
            } else {
                $db->exec("RENAME TABLE `{$tmpTable}` TO `{$origTable}`;");
            }

            try {
                $maxId = $db->query("SELECT MAX(id) FROM `{$origTable}`")->fetchColumn();
                if ($maxId && is_numeric($maxId)) {
                    $nextAuto = (int)$maxId + 1;
                    $db->exec("ALTER TABLE `{$origTable}` AUTO_INCREMENT = {$nextAuto};");
                }
            } catch (Exception $ae) {
                if (!str_contains($ae->getMessage(), "Unknown column 'id'")) {
                    error_log('[BackupRestoreEngineTrait] AUTO_INCREMENT sync skipped for ' . $origTable . ': ' . $ae->getMessage());
                }
            }
        }

        if (!empty($options['drop_extra_tables'])) {
            foreach ($liveTables as $liveTable) {
                if (str_starts_with($liveTable, 'tmp_rst_') || str_starts_with($liveTable, 'old_rst_') || str_starts_with($liveTable, 'stg_rst_')) {
                    continue;
                }
                if (!isset($createdTables[$liveTable])) {
                    $safeDropTable = str_replace('`', '', $liveTable);
                    $db->exec("DROP TABLE IF EXISTS `{$safeDropTable}`;");
                }
            }
        }

        $fkSkipCount = 0;
        foreach (array_values(array_unique($postSwapFks)) as $fkSql) {
            try {
                $db->exec($fkSql);
            } catch (Exception $fke) {
                $fkSkipCount++;
                if ($fkSkipCount <= 3) {
                    error_log('[BackupRestoreEngineTrait] Foreign key restore skipped: ' . $fke->getMessage());
                }
            }
        }

        $db->exec("SET FOREIGN_KEY_CHECKS = 1;");
        $db->exec("SET UNIQUE_CHECKS = 1;");
    }

    /**
     * Block dangerous SQL injection and filesystem read/write primitives during SQL import/restore.
     */
    private static function assertSafeRestoreStatement(string $stmt): void {
        if (preg_match('/\b(INTO\s+OUTFILE|INTO\s+DUMPFILE|LOAD_FILE\s*\()/i', $stmt)) {
            throw new RuntimeException("Dangerous SQL command blocked for system security.");
        }
    }

    /**
     * Stream and split a large SQL dump file into individual executable SQL statements cleanly.
     * Supports byte-offset resumption ($startOffset / $nextOffset) and bounded slice budgets for shared hosting.
     */
    private static function streamSqlStatements(
        string $sqlFilepath,
        callable $onStatement,
        int $startOffset = 0,
        ?int $maxStatements = null,
        float $timeBudget = 0.0,
        int &$nextOffset = 0,
        bool &$hitEof = true
    ): int {
        $handle = is_readable($sqlFilepath) ? nhStreamCall(static fn () => fopen($sqlFilepath, 'rb'), $_) : false;
        if (!$handle) {
            throw new RuntimeException("Cannot open SQL dump for restoration: {$sqlFilepath}");
        }

        if ($startOffset > 0) {
            fseek($handle, $startOffset);
        }

        $buffer = '';
        $inString = false;
        $quoteChar = '';
        $escaped = false;
        $inLineComment = false;
        $inBlockComment = false;
        $prevCommentChar = '';
        $executed = 0;
        $sliceStart = microtime(true);
        $nextOffset = $startOffset;
        $hitEof = true;

        try {
            while (!feof($handle)) {
                $chunkStart = (int)ftell($handle);
                $chunk = fread($handle, 65536);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $chunkLen = strlen($chunk);
                $i = 0;

                while ($i < $chunkLen) {
                    if ($inLineComment) {
                        $nl = strpos($chunk, "\n", $i);
                        if ($nl === false) {
                            break;
                        }
                        $inLineComment = false;
                        $i = $nl + 1;
                        continue;
                    }

                    if ($inBlockComment) {
                        if ($prevCommentChar === '*' && $chunk[$i] === '/') {
                            $inBlockComment = false;
                            $prevCommentChar = '';
                            $i++;
                            continue;
                        }
                        $end = strpos($chunk, '*/', $i);
                        if ($end === false) {
                            $prevCommentChar = $chunk[$chunkLen - 1];
                            break;
                        }
                        $inBlockComment = false;
                        $prevCommentChar = '';
                        $i = $end + 2;
                        continue;
                    }

                    if ($inString) {
                        if ($escaped) {
                            $buffer .= $chunk[$i];
                            $escaped = false;
                            $i++;
                            continue;
                        }

                        // C-speed scan across string payload until quote delimiter or backslash escape
                        $span = strcspn($chunk, $quoteChar . '\\', $i);
                        if ($span > 0) {
                            $buffer .= substr($chunk, $i, $span);
                            $i += $span;
                        }
                        if ($i >= $chunkLen) {
                            break;
                        }

                        $char = $chunk[$i];
                        if ($char === '\\') {
                            $buffer .= '\\';
                            $escaped = true;
                            $i++;
                            continue;
                        }

                        $buffer .= $quoteChar;
                        if ($quoteChar === "'") {
                            if ($i + 1 >= $chunkLen && !feof($handle)) {
                                $extra = fread($handle, 1);
                                if ($extra !== false && $extra !== '') {
                                    $chunk .= $extra;
                                    $chunkLen++;
                                }
                            }
                            if (($i + 1 < $chunkLen) && $chunk[$i + 1] === "'") {
                                $buffer .= "'";
                                $i += 2;
                                continue;
                            }
                        }
                        $inString = false;
                        $quoteChar = '';
                        $i++;
                        continue;
                    }

                    // Normal SQL mode: jump in C across identifiers, whitespace, numbers, commas, parens
                    $span = strcspn($chunk, "'\"`-#/;", $i);
                    if ($span > 0) {
                        $buffer .= substr($chunk, $i, $span);
                        $i += $span;
                    }
                    if ($i >= $chunkLen) {
                        break;
                    }

                    $char = $chunk[$i];
                    if ($i + 1 >= $chunkLen && !feof($handle) && ($char === '-' || $char === '/')) {
                        $extra = fread($handle, 1);
                        if ($extra !== false && $extra !== '') {
                            $chunk .= $extra;
                            $chunkLen++;
                        }
                    }

                    if ($char === '-' && ($i + 1 < $chunkLen) && $chunk[$i + 1] === '-') {
                        $inLineComment = true;
                        $i += 2;
                    } elseif ($char === '#') {
                        $inLineComment = true;
                        $i++;
                    } elseif ($char === '/' && ($i + 1 < $chunkLen) && $chunk[$i + 1] === '*') {
                        $inBlockComment = true;
                        $prevCommentChar = '';
                        $i += 2;
                    } elseif ($char === "'" || $char === '"' || $char === '`') {
                        $inString = true;
                        $quoteChar = $char;
                        $buffer .= $char;
                        $i++;
                    } elseif ($char === ';') {
                        $stmt = trim($buffer);
                        if ($stmt !== '') {
                            $onStatement($stmt);
                            $executed++;
                        }
                        $buffer = '';

                        $stmtLimitHit = ($maxStatements !== null && $executed >= $maxStatements);
                        $timeLimitHit = ($timeBudget > 0.0 && $executed > 0 && (microtime(true) - $sliceStart) >= $timeBudget);
                        if ($stmtLimitHit || $timeLimitHit) {
                            $nextOffset = $chunkStart + $i + 1;
                            $hitEof = false;
                            return $executed;
                        }
                        $i++;
                    } else {
                        $buffer .= $char;
                        $i++;
                    }
                }
                $nextOffset = $chunkStart + $chunkLen;
            }

            $remaining = trim($buffer);
            if ($remaining !== '') {
                $onStatement($remaining);
                $executed++;
            }
            $hitEof = true;
        } finally {
            fclose($handle);
        }

        return $executed;
    }

    /**
     * Stream and execute a SQL dump file safely with dangerous-command blocking.
     */
    public static function executeStreamedSql(string $sqlFilepath, PDO $db): int {
        return self::streamSqlStatements($sqlFilepath, function (string $stmt) use ($db) {
            self::assertSafeRestoreStatement($stmt);
            $db->exec($stmt);
        });
    }

    /**
     * Rewrite statements for atomic replace (redirecting CREATE/INSERT to tmp_rst_{table})
     */
    private static function executeAtomicReplaceStatement(string $stmt, PDO $db, array &$createdTables, array &$postSwapFks, bool $replaySafe = false): void {
        self::assertSafeRestoreStatement($stmt);

        // Ignore session switches inside stream to preserve FOREIGN_KEY_CHECKS=0 until all swaps complete
        if (preg_match('/^SET\s+(FOREIGN_KEY_CHECKS|UNIQUE_CHECKS)/i', $stmt)) {
            return;
        }

        if (preg_match('/^SET\s+(SQL_MODE|NAMES)/i', $stmt)) {
            $db->exec($stmt);
            return;
        }

        // Rewrite DROP TABLE IF EXISTS `table` -> DROP TABLE IF EXISTS `tmp_rst_table`
        if (preg_match('/^DROP\s+TABLE(\s+IF\s+EXISTS)?\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
            $origTable = $m[2];
            $tmpTable = 'tmp_rst_' . $origTable;
            $db->exec("DROP TABLE IF EXISTS `{$tmpTable}`;");
            return;
        }

        // Rewrite CREATE TABLE `table` -> CREATE TABLE `tmp_rst_table`
        if (preg_match('/^CREATE\s+TABLE\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
            $origTable = $m[1];
            $tmpTable = 'tmp_rst_' . $origTable;
            $createdTables[$origTable] = $tmpTable;
            $db->exec("DROP TABLE IF EXISTS `{$tmpTable}`;");
            $rewritten = preg_replace('/^CREATE\s+TABLE\s+`?' . preg_quote($origTable, '/') . '`?/i', "CREATE TABLE `{$tmpTable}`", $stmt, 1);
            
            // Extract and strip foreign keys during staging to prevent errno 121 name collisions and reference locks
            $rewritten = preg_replace_callback('/,\s*(CONSTRAINT\s+`?([a-zA-Z0-9_]+)`?\s+)?FOREIGN\s+KEY\s*\(([^)]+)\)\s*REFERENCES\s*`?([a-zA-Z0-9_]+)`?\s*\(([^)]+)\)([^,\)]*)/i', function($cm) use (&$postSwapFks, $origTable) {
                $cName = !empty($cm[2]) ? preg_replace('/^(fk_t_[a-f0-9]+_)+/i', '', $cm[2]) : 'fk_' . $origTable . '_' . uniqid();
                $refTable = preg_replace('/^(old_rst_|tmp_rst_|stg_rst_)/i', '', $cm[4]);
                $postSwapFks[] = "ALTER TABLE `{$origTable}` ADD CONSTRAINT `{$cName}` FOREIGN KEY ({$cm[3]}) REFERENCES `{$refTable}` ({$cm[5]}) {$cm[6]};";
                return '';
            }, $rewritten);

            $db->exec($rewritten);
            return;
        }

        // Rewrite INSERT INTO `table` -> INSERT [IGNORE] INTO `tmp_rst_table`
        if (preg_match('/^INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
            $origTable = $m[1];
            $tmpTable = 'tmp_rst_' . $origTable;
            $insertKw = $replaySafe ? 'INSERT IGNORE INTO' : 'INSERT INTO';
            $rewritten = preg_replace('/^INSERT\s+INTO\s+`?' . preg_quote($origTable, '/') . '`?/i', "{$insertKw} `{$tmpTable}`", $stmt, 1);
            $db->exec($rewritten);
            return;
        }

        // Any views or triggers execute directly
        $db->exec($stmt);
    }

    /**
     * Mode B: Smart Relational Merge Restore.
     * Loads backup data into staging tables `stg_rst_{table}`, then merges into live tables
     * using business-rule duplicate matching and foreign-key ID remapping.
     * 
     * GUARANTEE: Restoring the same backup 5 times in Merge mode produces 0 duplicates.
     */
    private static function executeMergeRestoreSmart(string $sqlFilepath, PDO $db, array $options): int {
        // Clean stale staging tables from prior runs
        self::dropTemporaryTables($db, 'stg_rst_');

        // Step 1: Create staging tables and load backup data
        $stgTables = [];
        $db->exec("SET FOREIGN_KEY_CHECKS = 0;");
        $db->exec("SET UNIQUE_CHECKS = 0;");

        $executed = self::streamSqlStatements($sqlFilepath, function (string $stmt) use ($db, &$stgTables) {
            self::executeStagingStatement($stmt, $db, $stgTables);
        });

        self::finalizeMergeRestoreFromStaging($db, $stgTables, $options);
        return $executed;
    }

    /**
     * Perform relational duplicate-free merge from staged stg_rst_* tables into live tables and clean up staging tables.
     */
    private static function finalizeMergeRestoreFromStaging(PDO $db, array $stgTables, array $options = []): void {
        $overwriteOlder = !empty($options['overwrite_older']);
        $db->exec("SET FOREIGN_KEY_CHECKS = 0;");
        // Keep UNIQUE_CHECKS = 1 during merge so InnoDB strictly enforces secondary UNIQUE keys on INSERT IGNORE.
        $db->exec("SET UNIQUE_CHECKS = 1;");

        // Ensure merge works cleanly even when restoring onto a completely empty database (0 live tables)
        $liveSet = [];
        foreach ($db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $lt) {
            $liveSet[strtolower((string)$lt)] = true;
        }
        foreach ($stgTables as $origT => $stgT) {
            if (!isset($liveSet[strtolower((string)$origT)]) && preg_match('/^[a-zA-Z0-9_]+$/', (string)$origT)) {
                $db->exec("CREATE TABLE IF NOT EXISTS `{$origT}` LIKE `{$stgT}`;");
            }
        }

        // Step 2: Relational ID Remapping State
        // $idMap[tableName][backupId] = liveId
        $idMap = [
            'users' => [],
            'companies' => [],
            'jobs' => []
        ];

        // 2a. MERGE USERS (preloaded lookup maps instead of per-row SELECTs)
        // Match by email OR (mobile != '' AND mobile matches)
        if (isset($stgTables['users'])) {
            $userEmailMap = [];
            $userMobileMap = [];
            foreach ($db->query("SELECT id, LOWER(TRIM(email)) AS ek, mobile, updated_at FROM users")->fetchAll(PDO::FETCH_ASSOC) as $uRow) {
                if (!empty($uRow['ek'])) $userEmailMap[$uRow['ek']] = $uRow;
                $rawLiveMob = trim((string)($uRow['mobile'] ?? ''));
                if ($rawLiveMob !== '') {
                    $decLiveMob = \App\Core\Crypto::decryptField($rawLiveMob, 'users.mobile', false);
                    $normLive = \App\Core\Crypto::normalizeMobileForIndex($decLiveMob);
                    if ($decLiveMob !== '') $userMobileMap[$decLiveMob] = $uRow;
                    if ($normLive !== null && $normLive !== '') $userMobileMap[$normLive] = $uRow;
                }
            }

            $stgUsers = $db->query("SELECT * FROM `stg_rst_users` ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($stgUsers as $bUser) {
                $bId = (int)$bUser['id'];
                $bEmail = trim((string)($bUser['email'] ?? ''));
                $bMobileRaw = trim((string)($bUser['mobile'] ?? ''));
                $bMobile = $bMobileRaw !== '' ? \App\Core\Crypto::decryptField($bMobileRaw, 'users.mobile', false) : '';
                $bMobileNorm = \App\Core\Crypto::normalizeMobileForIndex($bMobile) ?: $bMobile;
                $emailKey = strtolower($bEmail);

                $existing = null;
                if ($emailKey !== '' && isset($userEmailMap[$emailKey])) {
                    $existing = $userEmailMap[$emailKey];
                } elseif ($bMobileNorm !== '' && isset($userMobileMap[$bMobileNorm])) {
                    $existing = $userMobileMap[$bMobileNorm];
                }

                if ($existing) {
                    $idMap['users'][$bId] = (int)$existing['id'];
                    if ($overwriteOlder) {
                        $uCols = [];
                        $uVals = [];
                        foreach ($bUser as $col => $val) {
                            if ($col === 'id' || $col === 'created_at') continue;
                            $uCols[] = "`{$col}` = ?";
                            $uVals[] = $val;
                        }
                        $uVals[] = $existing['id'];
                        $db->prepare("UPDATE users SET " . implode(', ', $uCols) . " WHERE id = ?")->execute($uVals);
                    }
                } else {
                    $cols = array_keys($bUser);
                    $colsNoId = array_values(array_filter($cols, fn($c) => $c !== 'id'));
                    $colNames = '`' . implode('`, `', $colsNoId) . '`';
                    $placeholders = implode(', ', array_fill(0, count($colsNoId), '?'));
                    $vals = array_values(array_map(fn($c) => $bUser[$c], $colsNoId));

                    $insertStmt = $db->prepare("INSERT INTO users ({$colNames}) VALUES ({$placeholders})");
                    $insertStmt->execute($vals);
                    $newId = (int)$db->lastInsertId();
                    $idMap['users'][$bId] = $newId;
                    if ($emailKey !== '') $userEmailMap[$emailKey] = ['id' => $newId, 'updated_at' => $bUser['updated_at'] ?? null];
                    if ($bMobile !== '') $userMobileMap[$bMobile] = ['id' => $newId, 'updated_at' => $bUser['updated_at'] ?? null];
                }
            }
        }

        // 2b. MERGE COMPANIES (preloaded lookup maps instead of per-row SELECTs)
        // Match by slug OR name
        if (isset($stgTables['companies'])) {
            $compSlugMap = [];
            $compNameMap = [];
            foreach ($db->query("SELECT id, LOWER(TRIM(slug)) AS sk, LOWER(TRIM(name)) AS nk FROM companies")->fetchAll(PDO::FETCH_ASSOC) as $cRow) {
                if (!empty($cRow['sk'])) $compSlugMap[$cRow['sk']] = (int)$cRow['id'];
                if (!empty($cRow['nk'])) $compNameMap[$cRow['nk']] = (int)$cRow['id'];
            }

            $stgCompanies = $db->query("SELECT * FROM `stg_rst_companies` ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($stgCompanies as $bComp) {
                $bId = (int)$bComp['id'];
                $slug = trim((string)($bComp['slug'] ?? ''));
                $name = trim((string)($bComp['name'] ?? ''));
                $slugKey = strtolower($slug);
                $nameKey = strtolower($name);

                $existingId = null;
                if ($slugKey !== '' && isset($compSlugMap[$slugKey])) {
                    $existingId = $compSlugMap[$slugKey];
                } elseif ($nameKey !== '' && isset($compNameMap[$nameKey])) {
                    $existingId = $compNameMap[$nameKey];
                }

                $oldOwnerId = (int)($bComp['user_id'] ?? 0);
                $newOwnerId = $idMap['users'][$oldOwnerId] ?? $oldOwnerId;

                if ($existingId !== null) {
                    $idMap['companies'][$bId] = $existingId;
                } else {
                    $cols = array_keys($bComp);
                    $colsNoId = array_values(array_filter($cols, fn($c) => $c !== 'id'));
                    $colNames = '`' . implode('`, `', $colsNoId) . '`';
                    $placeholders = implode(', ', array_fill(0, count($colsNoId), '?'));
                    $vals = [];
                    foreach ($colsNoId as $col) {
                        if ($col === 'user_id') {
                            $vals[] = $newOwnerId;
                        } else {
                            $vals[] = $bComp[$col];
                        }
                    }

                    $insertStmt = $db->prepare("INSERT INTO companies ({$colNames}) VALUES ({$placeholders})");
                    $insertStmt->execute($vals);
                    $newCompId = (int)$db->lastInsertId();
                    $idMap['companies'][$bId] = $newCompId;
                    if ($slugKey !== '') $compSlugMap[$slugKey] = $newCompId;
                    if ($nameKey !== '') $compNameMap[$nameKey] = $newCompId;
                }
            }
        }

        // 2c. MERGE RECRUITER PROFILES (preloaded user_id map)
        if (isset($stgTables['recruiter_profiles'])) {
            $existingRpUsers = [];
            foreach ($db->query("SELECT user_id FROM recruiter_profiles")->fetchAll(PDO::FETCH_COLUMN) as $rpUid) {
                $existingRpUsers[(int)$rpUid] = true;
            }

            $stgProfiles = $db->query("SELECT * FROM `stg_rst_recruiter_profiles` ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($stgProfiles as $bProf) {
                $oldUid = (int)($bProf['user_id'] ?? 0);
                $newUid = $idMap['users'][$oldUid] ?? $oldUid;
                $oldCid = (int)($bProf['company_id'] ?? 0);
                $newCid = $idMap['companies'][$oldCid] ?? $oldCid;

                if (!isset($existingRpUsers[$newUid])) {
                    $cols = array_keys($bProf);
                    $colsNoId = array_values(array_filter($cols, fn($c) => $c !== 'id'));
                    $colNames = '`' . implode('`, `', $colsNoId) . '`';
                    $placeholders = implode(', ', array_fill(0, count($colsNoId), '?'));
                    $vals = [];
                    foreach ($colsNoId as $col) {
                        if ($col === 'user_id') $vals[] = $newUid;
                        elseif ($col === 'company_id') $vals[] = $newCid;
                        else $vals[] = $bProf[$col];
                    }
                    $db->prepare("INSERT INTO recruiter_profiles ({$colNames}) VALUES ({$placeholders})")->execute($vals);
                    $existingRpUsers[$newUid] = true;
                }
            }
        }

        // 2d. MERGE JOBS (preloaded lookup maps using real location_text column)
        // Match by external_id OR slug OR (title + recruiter_id + location_text)
        if (isset($stgTables['jobs'])) {
            $jobExtMap = [];
            $jobSlugMap = [];
            $jobTripleMap = [];
            foreach ($db->query("SELECT id, TRIM(external_id) AS ext_k, LOWER(TRIM(slug)) AS slug_k, LOWER(TRIM(title)) AS title_k, recruiter_id, LOWER(TRIM(COALESCE(location_text, ''))) AS loc_k FROM jobs")->fetchAll(PDO::FETCH_ASSOC) as $jRow) {
                $jid = (int)$jRow['id'];
                if (!empty($jRow['ext_k'])) $jobExtMap[$jRow['ext_k']] = $jid;
                if (!empty($jRow['slug_k'])) $jobSlugMap[$jRow['slug_k']] = $jid;
                if (!empty($jRow['title_k'])) {
                    $tKey = $jRow['title_k'] . '|' . (int)$jRow['recruiter_id'] . '|' . $jRow['loc_k'];
                    $jobTripleMap[$tKey] = $jid;
                }
            }

            $stgJobs = $db->query("SELECT * FROM `stg_rst_jobs` ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($stgJobs as $bJob) {
                $bId = (int)$bJob['id'];
                $extId = trim((string)($bJob['external_id'] ?? ''));
                $slug = trim((string)($bJob['slug'] ?? ''));
                $title = trim((string)($bJob['title'] ?? ''));
                $loc = trim((string)($bJob['location_text'] ?? $bJob['location'] ?? ''));

                $oldRecruiterId = (int)($bJob['recruiter_id'] ?? 0);
                $newRecruiterId = $idMap['users'][$oldRecruiterId] ?? $oldRecruiterId;
                $oldCompanyId = (int)($bJob['company_id'] ?? 0);
                $newCompanyId = $idMap['companies'][$oldCompanyId] ?? $oldCompanyId;

                $slugKey = strtolower($slug);
                $tripleKey = strtolower($title) . '|' . $newRecruiterId . '|' . strtolower($loc);

                $existingId = null;
                if ($extId !== '' && isset($jobExtMap[$extId])) {
                    $existingId = $jobExtMap[$extId];
                } elseif ($slugKey !== '' && isset($jobSlugMap[$slugKey])) {
                    $existingId = $jobSlugMap[$slugKey];
                } elseif ($title !== '' && isset($jobTripleMap[$tripleKey])) {
                    $existingId = $jobTripleMap[$tripleKey];
                }

                if ($existingId !== null) {
                    $idMap['jobs'][$bId] = $existingId;
                    if ($overwriteOlder) {
                        $uCols = [];
                        $uVals = [];
                        foreach ($bJob as $col => $val) {
                            if ($col === 'id' || $col === 'created_at') continue;
                            if ($col === 'recruiter_id') $val = $newRecruiterId;
                            elseif ($col === 'company_id') $val = $newCompanyId;
                            $uCols[] = "`{$col}` = ?";
                            $uVals[] = $val;
                        }
                        $uVals[] = $existingId;
                        $db->prepare("UPDATE jobs SET " . implode(', ', $uCols) . " WHERE id = ?")->execute($uVals);
                    }
                } else {
                    $cols = array_keys($bJob);
                    $colsNoId = array_values(array_filter($cols, fn($c) => $c !== 'id'));
                    $colNames = '`' . implode('`, `', $colsNoId) . '`';
                    $placeholders = implode(', ', array_fill(0, count($colsNoId), '?'));
                    $vals = [];
                    foreach ($colsNoId as $col) {
                        if ($col === 'recruiter_id') $vals[] = $newRecruiterId;
                        elseif ($col === 'company_id') $vals[] = $newCompanyId;
                        else $vals[] = $bJob[$col];
                    }

                    $insertStmt = $db->prepare("INSERT INTO jobs ({$colNames}) VALUES ({$placeholders})");
                    $insertStmt->execute($vals);
                    $newJobId = (int)$db->lastInsertId();
                    $idMap['jobs'][$bId] = $newJobId;
                    if ($extId !== '') $jobExtMap[$extId] = $newJobId;
                    if ($slugKey !== '') $jobSlugMap[$slugKey] = $newJobId;
                    if ($title !== '') $jobTripleMap[$tripleKey] = $newJobId;
                }
            }
        }

        // 2e. MERGE JOB APPLICATIONS (preloaded (job_id, jobseeker_id) pair set)
        // Match by (job_id + jobseeker_id)
        if (isset($stgTables['job_applications'])) {
            $existingAppPairs = [];
            foreach ($db->query("SELECT job_id, jobseeker_id FROM job_applications")->fetchAll(PDO::FETCH_ASSOC) as $aRow) {
                $existingAppPairs[(int)$aRow['job_id'] . ':' . (int)$aRow['jobseeker_id']] = true;
            }

            $stgApps = $db->query("SELECT * FROM `stg_rst_job_applications` ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($stgApps as $bApp) {
                $oldJid = (int)($bApp['job_id'] ?? 0);
                $newJid = $idMap['jobs'][$oldJid] ?? $oldJid;
                $oldSid = (int)($bApp['jobseeker_id'] ?? 0);
                $newSid = $idMap['users'][$oldSid] ?? $oldSid;
                $pairKey = $newJid . ':' . $newSid;

                if (!isset($existingAppPairs[$pairKey])) {
                    $cols = array_keys($bApp);
                    $colsNoId = array_values(array_filter($cols, fn($c) => $c !== 'id'));
                    $colNames = '`' . implode('`, `', $colsNoId) . '`';
                    $placeholders = implode(', ', array_fill(0, count($colsNoId), '?'));
                    $vals = [];
                    foreach ($colsNoId as $col) {
                        if ($col === 'job_id') $vals[] = $newJid;
                        elseif ($col === 'jobseeker_id') $vals[] = $newSid;
                        else $vals[] = $bApp[$col];
                    }
                    $db->prepare("INSERT INTO job_applications ({$colNames}) VALUES ({$placeholders})")->execute($vals);
                    $existingAppPairs[$pairKey] = true;
                }
            }
        }

        // 2f. MERGE REMAINING TABLES WITH FOREIGN KEYS AND UNIQUE CONSTRAINTS (CHUNKED STREAMING)
        // Auto-increment leaf tables enforced by a non-PK UNIQUE index omit `id` on INSERT IGNORE so
        // staging rows with `id` 1..N are deduplicated by their natural unique key instead of colliding on live IDs.
        $naturalKeyLeafTables = [
            'site_settings' => true,
            'translations' => true,
            'redirects' => true,
            'seo_page_metadata' => true,
            'seo_schema_settings' => true,
            'seo_integrations' => true,
            'seo_automation_jobs' => true,
            'email_suppressions' => true,
            'email_templates' => true,
            'pages' => true,
            'saved_jobs' => true,
            'blocked_companies' => true,
            'company_reviews' => true,
            'hiring_records' => true,
            'referrals' => true,
            'idempotency_keys' => true,
            'webhook_events' => true,
            'optimized_images' => true,
            'push_subscriptions' => true,
            'personal_access_tokens' => true,
            'jobseeker_languages' => true,
            'interview_question_upvotes' => true,
            'interview_room_participants' => true,
            'community_members' => true,
            'llm_providers' => true,
            'migration_history' => true,
            'migrations' => true,
        ];
        $chunkSize = 500;
        foreach ($stgTables as $origTable => $stgTable) {
            if (in_array($origTable, ['users', 'companies', 'recruiter_profiles', 'jobs', 'job_applications'], true)) {
                continue;
            }

            try {
                $offset = 0;
                $cols = null;
                $colNames = null;
                $colCount = 0;
                $maxBatch = 1;
                $rowTemplate = '';
                $omitAutoId = isset($naturalKeyLeafTables[$origTable]);

                while (true) {
                    $stmt = $db->query("SELECT * FROM `{$stgTable}` LIMIT {$chunkSize} OFFSET {$offset}");
                    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
                    if ($stmt) {
                        $stmt->closeCursor();
                    }
                    if (empty($rows)) {
                        break;
                    }

                    if ($colNames === null) {
                        $cols = array_keys($rows[0]);
                        if ($omitAutoId) {
                            $cols = array_values(array_filter($cols, static fn(string $c): bool => $c !== 'id'));
                        }
                        $colCount = count($cols);
                        if ($colCount === 0) {
                            break;
                        }
                        $colNames = '`' . implode('`, `', $cols) . '`';
                        $rowTemplate = '(' . implode(', ', array_fill(0, $colCount, '?')) . ')';
                        // Keep placeholders well below MySQL's 65,535 limit per prepared statement
                        $maxBatch = max(1, min(250, intdiv(30000, $colCount)));
                    }

                    $batchTuples = [];
                    $batchVals = [];
                    $batchRows = 0;

                    foreach ($rows as $row) {
                        if (isset($row['user_id']) && isset($idMap['users'][$row['user_id']])) {
                            $row['user_id'] = $idMap['users'][$row['user_id']];
                        }
                        if (isset($row['job_id']) && isset($idMap['jobs'][$row['job_id']])) {
                            $row['job_id'] = $idMap['jobs'][$row['job_id']];
                        }
                        if (isset($row['company_id']) && isset($idMap['companies'][$row['company_id']])) {
                            $row['company_id'] = $idMap['companies'][$row['company_id']];
                        }
                        if (isset($row['recruiter_id']) && isset($idMap['users'][$row['recruiter_id']])) {
                            $row['recruiter_id'] = $idMap['users'][$row['recruiter_id']];
                        }

                        $batchTuples[] = $rowTemplate;
                        foreach ($cols as $colName) {
                            $batchVals[] = $row[$colName] ?? null;
                        }
                        $batchRows++;

                        if ($batchRows >= $maxBatch) {
                            $sql = "INSERT IGNORE INTO `{$origTable}` ({$colNames}) VALUES " . implode(', ', $batchTuples);
                            $insStmt = $db->prepare($sql);
                            $insStmt->execute($batchVals);
                            $insStmt->closeCursor();
                            $batchTuples = [];
                            $batchVals = [];
                            $batchRows = 0;
                        }
                    }

                    if ($batchRows > 0) {
                        $sql = "INSERT IGNORE INTO `{$origTable}` ({$colNames}) VALUES " . implode(', ', $batchTuples);
                        $insStmt = $db->prepare($sql);
                        $insStmt->execute($batchVals);
                        $insStmt->closeCursor();
                    }

                    $fetched = count($rows);
                    unset($rows, $batchTuples, $batchVals);
                    if ($fetched < $chunkSize) {
                        break;
                    }
                    $offset += $chunkSize;
                }
            } catch (Exception $oe) {
                error_log('[BackupRestoreEngineTrait] Non-essential/schema-mismatched table skipped during merge restore (' . $origTable . '): ' . $oe->getMessage());
            }
        }

        // Step 3: Clean up staging tables
        self::dropTemporaryTables($db, 'stg_rst_');

        $db->exec("SET FOREIGN_KEY_CHECKS = 1;");
        $db->exec("SET UNIQUE_CHECKS = 1;");
    }

    /**
     * Staging table statement handler for Merge mode
     */
    private static function executeStagingStatement(string $stmt, PDO $db, array &$stgTables, bool $replaySafe = false): void {
        self::assertSafeRestoreStatement($stmt);
        if (preg_match('/^SET\s+(FOREIGN_KEY_CHECKS|UNIQUE_CHECKS)/i', $stmt)) {
            return;
        }

        if (preg_match('/^SET\s+(SQL_MODE|NAMES)/i', $stmt)) {
            $db->exec($stmt);
            return;
        }

        if (preg_match('/^DROP\s+TABLE(\s+IF\s+EXISTS)?\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
            $origTable = $m[2];
            $stgTable = 'stg_rst_' . $origTable;
            $db->exec("DROP TABLE IF EXISTS `{$stgTable}`;");
            return;
        }

        if (preg_match('/^CREATE\s+TABLE\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
            $origTable = $m[1];
            $stgTable = 'stg_rst_' . $origTable;
            $stgTables[$origTable] = $stgTable;
            $db->exec("DROP TABLE IF EXISTS `{$stgTable}`;");
            $rewritten = preg_replace('/^CREATE\s+TABLE\s+`?' . preg_quote($origTable, '/') . '`?/i', "CREATE TABLE `{$stgTable}`", $stmt, 1);
            // Strip foreign keys from staging tables to avoid errno 121 and insertion order locks
            $rewritten = preg_replace('/,\s*CONSTRAINT\s+`?[a-zA-Z0-9_]+`?\s+FOREIGN\s+KEY\s*\([^)]+\)\s*REFERENCES\s*`?[a-zA-Z0-9_]+`?\s*\([^)]+\)[^,)]*/i', '', $rewritten);
            $rewritten = preg_replace('/,\s*FOREIGN\s+KEY\s*\([^)]+\)\s*REFERENCES\s*`?[a-zA-Z0-9_]+`?\s*\([^)]+\)[^,)]*/i', '', $rewritten);
            $db->exec($rewritten);
            return;
        }

        if (preg_match('/^INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
            $origTable = $m[1];
            $stgTable = 'stg_rst_' . $origTable;
            $insertKw = $replaySafe ? 'INSERT IGNORE INTO' : 'INSERT INTO';
            $rewritten = preg_replace('/^INSERT\s+INTO\s+`?' . preg_quote($origTable, '/') . '`?/i', "{$insertKw} `{$stgTable}`", $stmt, 1);
            $db->exec($rewritten);
            return;
        }
    }

    /**
     * Drop temporary/staging tables matching a prefix
     */
    private static function dropTemporaryTables(PDO $db, string $prefix): void {
        try {
            $stmt = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
            $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $stmt->closeCursor();

            foreach ($tables as $tbl) {
                if (str_starts_with($tbl, $prefix)) {
                    $db->exec("DROP TABLE IF EXISTS `{$tbl}`;");
                }
            }
        } catch (Exception $e) {
            error_log('[BackupRestoreEngineTrait] Temporary staging table cleanup error: ' . $e->getMessage());
        }
    }

    /**
     * Verify data integrity post-restore
     */
    public static function verifyDataIntegrity(PDO $db): array {
        $integrity = [
            'orphan_jobs' => 0,
            'orphan_applications' => 0,
            'duplicate_emails' => 0,
            'all_passed' => true
        ];

        try {
            // 1. Orphan Jobs
            $chk1 = $db->query("SELECT COUNT(*) FROM jobs WHERE recruiter_id NOT IN (SELECT id FROM users)");
            if ($chk1) {
                $integrity['orphan_jobs'] = (int)$chk1->fetchColumn();
            }

            // 2. Orphan Applications
            $chk2 = $db->query("SELECT COUNT(*) FROM job_applications WHERE job_id NOT IN (SELECT id FROM jobs) OR jobseeker_id NOT IN (SELECT id FROM users)");
            if ($chk2) {
                $integrity['orphan_applications'] = (int)$chk2->fetchColumn();
            }

            // 3. Duplicate Emails
            $chk3 = $db->query("SELECT COUNT(*) FROM (SELECT email FROM users WHERE email IS NOT NULL AND email != '' GROUP BY email HAVING COUNT(*) > 1) as t");
            if ($chk3) {
                $integrity['duplicate_emails'] = (int)$chk3->fetchColumn();
            }

            if ($integrity['orphan_jobs'] > 0 || $integrity['orphan_applications'] > 0 || $integrity['duplicate_emails'] > 0) {
                $integrity['all_passed'] = false;
            }
        } catch (Exception $e) {
            $integrity['all_passed'] = false;
            $integrity['check_error'] = $e->getMessage();
        }

        return $integrity;
    }

}
