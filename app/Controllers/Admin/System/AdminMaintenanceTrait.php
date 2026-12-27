<?php
/**
 * Trait AdminMaintenanceTrait
 * Migrations, DB export/import, cleanup, security scan, and update console.
 */
trait AdminMaintenanceTrait {

    public function maintenance(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['maintenance', 'system'])) return;
        
        // Fetch completed migrations (tables managed by migrations; read-only check on GET view)
        $db = getDB();

        // Trigger dynamic menus deduplication safeguard
        $this->deduplicateMenusTable($db);
        try {
            $hasHist = (bool)$db->query("SHOW TABLES LIKE 'migration_history'")->fetchColumn();
            $hasLeg = (bool)$db->query("SHOW TABLES LIKE 'migrations'")->fetchColumn();
            $completedRows = [];
            if ($hasHist && $hasLeg) {
                $completedRows = $db->query("SELECT migration FROM migration_history UNION SELECT migration FROM migrations")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            } elseif ($hasHist) {
                $completedRows = $db->query("SELECT migration FROM migration_history")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            } elseif ($hasLeg) {
                $completedRows = $db->query("SELECT migration FROM migrations")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            }
            $completed = array_map(fn($m) => BackupManager::canonicalMigrationName((string)$m), $completedRows);
        } catch (Exception $e) {
            \App\Core\ErrorHandler::logWarningThrowable($e, 'AdminMaintenanceTrait::maintenance migration history lookup failed');
            $completed = [];
        }

        // Fetch system_updates history if table is migrated
        $updatesHistory = [];
        try {
            if ($this->ensureSystemUpdatesTable($db)) {
                $updatesHistory = $db->query("SELECT id, version, description, error_log, status, updated_at FROM system_updates ORDER BY updated_at DESC")->fetchAll() ?: [];
            }
        } catch (Exception $e) {
            \App\Core\ErrorHandler::logWarningThrowable($e, 'AdminMaintenanceTrait::maintenance system_updates lookup failed');
            $updatesHistory = [];
        }
        
        // Scan migrations in database/migrations directory (with root fallback)
        $migrationsByCanonical = [];
        $migrationDirs = [
            ROOT_PATH . '/database/migrations',
            ROOT_PATH
        ];
        foreach ($migrationDirs as $dir) {
            if (is_dir($dir)) {
                $files = scandir($dir) ?: [];
                foreach ($files as $file) {
                    if (BackupManager::isRunnableMigrationFile($file)) {
                        $canonical = BackupManager::canonicalMigrationName($file);
                        if (!isset($migrationsByCanonical[$canonical])) {
                            $fullPath = $dir . '/' . $file;
                            $migrationsByCanonical[$canonical] = [
                                'filename' => $file,
                                'size' => filesize($fullPath),
                                'modified' => filemtime($fullPath),
                                'is_completed' => in_array($canonical, $completed, true)
                            ];
                        }
                    }
                }
            }
        }
        BackupManager::sortMigrationKeys($migrationsByCanonical);
        $migrations = array_values($migrationsByCanonical);
        
        // Gather unused file stats
        $unusedFiles = $this->getUnusedFiles();
        $unusedSize = 0;
        foreach ($unusedFiles as $f) {
            $unusedSize += $f['size'];
        }

        // Run security scan
        $securityIssues = $this->runSecurityScan();
        $criticalCount = 0;
        $warningCount = 0;
        $infoCount = 0;
        foreach ($securityIssues as $issue) {
            if ($issue['severity'] === 'critical') $criticalCount++;
            elseif ($issue['severity'] === 'warning') $warningCount++;
            elseif ($issue['severity'] === 'info') $infoCount++;
        }
        
        // Auto-detect next version and changelog
        $suggestedVersion = '';
        $suggestedChangelog = '';
        $metaPath = ROOT_PATH . '/version_metadata.json';
        if (file_exists($metaPath)) {
            $meta = json_decode(file_get_contents($metaPath), true);
            if (json_last_error() === JSON_ERROR_NONE && $meta) {
                if (!empty($meta['versions']) && is_array($meta['versions'])) {
                    $suggestedVersion = $meta['versions'][0]['version'] ?? '';
                    $suggestedChangelog = $meta['versions'][0]['changelog'] ?? '';
                } else {
                    $suggestedVersion = $meta['next_version'] ?? '';
                    $suggestedChangelog = $meta['changelog'] ?? '';
                }
            }
        }
        
        if (empty($suggestedVersion)) {
            $latestVersion = '2.2.0';
            if (!empty($updatesHistory)) {
                $latestVersion = $updatesHistory[0]['version'];
            }
            $parts = explode('.', $latestVersion);
            if (count($parts) === 3) {
                $suggestedVersion = $parts[0] . '.' . $parts[1] . '.' . ((int)$parts[2] + 1);
            } else {
                $suggestedVersion = $latestVersion . '.1';
            }
        }
        
        if (empty($suggestedChangelog)) {
            $suggestedChangelog = "[New] System updates and modifications\n[Fix] Cleaned up and verified all code paths";
        }

        $flagPath = ROOT_PATH . '/writable/maintenance.flag';
        $metaMsgPath = ROOT_PATH . '/writable/maintenance_message.json';
        $maintenanceEnabled = is_file($flagPath);
        $maintenanceMessage = '';
        if (is_file($metaMsgPath)) {
            $metaMsg = json_decode(nhReadFile($metaMsgPath) ?? '', true);
            if (is_array($metaMsg) && !empty($metaMsg['message'])) {
                $maintenanceMessage = (string)$metaMsg['message'];
            }
        }

        $systemHealth = \App\Services\AdminHealthService::getHealthReport($db);

        $this->view('admin.maintenance', [
            'pageTitle' => 'System Maintenance & DB Tools',
            'maintenanceEnabled' => $maintenanceEnabled,
            'maintenanceMessage' => $maintenanceMessage,
            'migrations' => $migrations,
            'unusedCount' => count($unusedFiles),
            'unusedSize' => $unusedSize,
            'securityIssues' => $securityIssues,
            'criticalCount' => $criticalCount,
            'warningCount' => $warningCount,
            'infoCount' => $infoCount,
            'updatesHistory' => $updatesHistory,
            'suggestedVersion' => $suggestedVersion,
            'suggestedChangelog' => $suggestedChangelog,
            'systemHealth' => $systemHealth,
        ], 'dashboard');
    }

    public function securityFix(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        
        $issues = $this->runSecurityScan();
        $fixedCount = 0;
        
        foreach ($issues as $issue) {
            if ($issue['fixable']) {
                if ($issue['type'] === 'missing_index') {
                    if (nhWriteFileAtomic($issue['path'], '<!DOCTYPE html><html><body style="background:#000;color:#fff;text-align:center;padding:100px;"><h1>Access Denied</h1></body></html>', 0644)) {
                        $fixedCount++;
                    }
                } else {
                    if (nhSafeUnlink($issue['path'])) {
                        $fixedCount++;
                    }
                }
            }
        }
        
        $this->flash('success', "Security scan clean-up complete! Safely resolved {$fixedCount} vulnerabilities/issues.");
        $this->redirect(url('/admin/maintenance'));
    }

    /**
     * Overridable upload check (supports unit/integration testing in CLI harnesses).
     */
    protected function isUploadedSqlFile(string $path): bool {
        return is_uploaded_file($path);
    }

    /**
     * Verify super_admin privilege for high-risk maintenance operations
     */
    private function assertSuperAdminMaintenance(): bool {
        $this->requireRole(ROLE_ADMIN);
        if (!class_exists('Session') || !Session::isLoggedIn() || Session::userRole() !== ROLE_ADMIN) {
            return false;
        }
        $adminCtx = class_exists('AdminScopeService') ? AdminScopeService::getAdminContext() : ['is_super_admin' => true];
        if (empty($adminCtx['is_super_admin'])) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Unauthorized: Super admin privileges required for this maintenance operation.', 'code' => 403], 403);
                return false;
            }
            $this->flash('error', 'Unauthorized: Super admin privileges required for this maintenance operation.');
            $this->redirect(url('/admin/dashboard'));
            return false;
        }
        return true;
    }

    /**
     * Acquire a non-blocking mutex lock for maintenance tasks
     * @return resource|false Lock handle or false if already locked
     */
    private function acquireMaintenanceLock() {
        $lockFile = sys_get_temp_dir() . '/nexhire_maint.lock';
        $lockFp = nhStreamCall(static fn () => fopen($lockFile, 'c+'), $_);
        if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
            if (is_resource($lockFp)) {
                fclose($lockFp);
            }
            return false;
        }
        return $lockFp;
    }

    /**
     * Release maintenance lock
     * @param resource $lockFp
     */
    private function releaseMaintenanceLock($lockFp): void {
        if (is_resource($lockFp)) {
            flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }

    /**
     * Toggle manual site-wide HTTP 503 Maintenance Mode flag from Admin -> Maintenance.
     */
    public function toggleMaintenanceMode(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        BackupManager::applyLongRunningGuards(0, '512M');

        $writableDir = ROOT_PATH . '/writable';
        nhEnsureDir($writableDir, 0755);

        $flagPath = $writableDir . '/maintenance.flag';
        $metaPath = $writableDir . '/maintenance_message.json';
        $targetState = strtolower(trim((string)$this->input('target_state', '')));
        $enable = ($targetState === 'on') || ($targetState === '' && !is_file($flagPath));

        if ($enable) {
            $customMsg = cleanUtf8(substr(strip_tags(trim((string)$this->input('maintenance_message', ''))), 0, 300));
            nhWriteFileAtomic($flagPath, "Enabled manually by admin #" . (int)Session::userId() . " at " . date('c') . "\n", 0640);
            if ($customMsg !== '') {
                nhWriteFileAtomic($metaPath, (string) json_encode([
                    'message' => $customMsg,
                    'updated_by' => (int)Session::userId(),
                    'updated_at' => date('c'),
                ], JSON_UNESCAPED_UNICODE), 0640);
            } elseif (is_file($metaPath)) {
                nhSafeUnlink($metaPath);
            }
            if (class_exists('PageCache')) {
                PageCache::purgeAll();
            }
            logActivity('maintenance_mode_enabled', 'Admin enabled site maintenance mode (HTTP 503)');
            $this->flash('warning', 'Maintenance mode enabled. Non-admin visitors now see HTTP 503 Maintenance page.');
        } else {
            if (is_file($flagPath)) {
                nhSafeUnlink($flagPath);
            }
            if (is_file($metaPath)) {
                nhSafeUnlink($metaPath);
            }
            if (class_exists('PageCache')) {
                PageCache::purgeAll();
            }
            logActivity('maintenance_mode_disabled', 'Admin disabled site maintenance mode (Site Live)');
            $this->flash('success', 'Maintenance mode disabled. Site is back online for all visitors.');
        }

        $this->redirect(url('/admin/maintenance'));
    }

    /**
     * Validate mandatory exact uppercase typed confirmation before destructive maintenance actions.
     */
    private function assertMaintenanceTypedConfirm(string $expectedWord, string $actionLabel): bool {
        $raw = $this->input('confirm_text', '');
        $confirmText = is_string($raw) ? trim($raw) : '';
        if ($confirmText === $expectedWord) {
            return true;
        }
        $msg = "{$actionLabel} aborted: You must type '{$expectedWord}' in all capital letters to confirm.";
        if ($this->isAjax()) {
            $this->json(['success' => false, 'error' => $msg, 'code' => 422], 422);
            return false;
        }
        $this->flash('error', $msg);
        $this->redirect(url('/admin/maintenance'));
        return false;
    }

    /**
     * Create a mandatory pre-operation safety database snapshot or abort cleanly.
     */
    private function createSafetyBackupOrAbort(string $label, string $operationLabel): ?string {
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        $safetyBackup = BackupManager::createBackup($label, 'database', false);
        if (empty($safetyBackup['success']) || empty($safetyBackup['file'])) {
            $err = $safetyBackup['error'] !== '' ? $safetyBackup['error'] : 'Unknown backup error';
            $this->flash('error', "{$operationLabel} aborted before modifying the database: failed to create automatic safety backup ({$err}).");
            $this->redirect(url('/admin/maintenance'));
            return null;
        }
        return (string)$safetyBackup['file'];
    }

    /**
     * Ensure migration_history and migrations tracking tables exist consistently.
     */
    private function ensureMigrationTrackingTables(\PDO $db): void {
        $db->exec("CREATE TABLE IF NOT EXISTS migration_history (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(255) NOT NULL UNIQUE,
            batch INT UNSIGNED NOT NULL DEFAULT 1,
            executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS migrations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(255) NOT NULL UNIQUE,
            batch INT UNSIGNED NOT NULL DEFAULT 1,
            executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /**
     * Record a successfully applied migration in both tracking tables.
     */
    private function recordMigrationHistory(\PDO $db, string $canonical, int $batch): void {
        $this->ensureMigrationTrackingTables($db);
        $db->prepare("INSERT IGNORE INTO migration_history (migration, batch) VALUES (?, ?)")->execute([$canonical, $batch]);
        $db->prepare("INSERT IGNORE INTO migrations (migration, batch) VALUES (?, ?)")->execute([$canonical, $batch]);
    }

    /**
     * Flush application/page caches cleanly after schema or DB imports.
     */
    private function purgeMaintenanceCaches(): void {
        if (class_exists('Cache')) {
            Cache::flush();
        }
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onSettingsMutated();
        }
        if (class_exists('PageCache')) {
            PageCache::purgeAll();
        }
    }

    public function runMigration(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        BackupManager::applyLongRunningGuards(0, '512M');
        if (!$this->assertMaintenanceTypedConfirm('MIGRATE', 'Migration')) return;

        $script = trim((string)$this->input('script'));
        if (!preg_match('/^(migrate_|add_|\d{4}_\d{2}_\d{2}_)[a-zA-Z0-9_]+(\.(php|sql))?$/', $script)) {
            $this->flash('error', 'Invalid migration script name.');
            $this->redirect(url('/admin/maintenance'));
            return;
        }

        $canonical = BackupManager::canonicalMigrationName($script);
        $candidates = (str_ends_with($script, '.php') || str_ends_with($script, '.sql'))
            ? [$script]
            : [$canonical . '.php', $canonical . '.sql'];

        $path = '';
        foreach ($candidates as $candFile) {
            if (is_file(ROOT_PATH . '/database/migrations/' . $candFile)) {
                $path = ROOT_PATH . '/database/migrations/' . $candFile;
                break;
            }
            if (is_file(ROOT_PATH . '/' . $candFile)) {
                $path = ROOT_PATH . '/' . $candFile;
                break;
            }
        }
        if ($path === '') {
            $this->flash('error', 'Migration script not found.');
            $this->redirect(url('/admin/maintenance'));
            return;
        }

        $lock = $this->acquireMaintenanceLock();
        if (!$lock) {
            $this->flash('error', 'Another maintenance operation is currently running. Please wait.');
            $this->redirect(url('/admin/maintenance'));
            return;
        }

        $wasMaintenance = false;
        $safetyFile = null;
        $db = function_exists('getMigrationDB') ? getMigrationDB() : getDB();

        try {
            BackupManager::applyLongRunningGuards(0, '512M');
            $safetyFile = $this->createSafetyBackupOrAbort('premigration_safety', 'Migration');
            if ($safetyFile === null) {
                return;
            }

            $wasMaintenance = BackupManager::isMaintenanceMode();
            if (!$wasMaintenance) {
                BackupManager::enableMaintenanceMode([
                    'reason' => "Executing migration {$canonical}",
                    'safety_snapshot' => $safetyFile,
                ]);
            }

            $success = true;
            ob_start();
            try {
                BackupManager::executeMigrationFile($db, $path);
            } catch (\Throwable $e) {
                $success = false;
                echo "\nException: " . $e->getMessage();
            }
            $output = (string)ob_get_clean();

            if ($success) {
                try {
                    $this->ensureMigrationTrackingTables($db);
                    $batch = (int)($db->query("SELECT MAX(batch) as b FROM migration_history")->fetchColumn() ?: 0) + 1;
                    $this->recordMigrationHistory($db, $canonical, $batch);
                } catch (\Throwable $e) {
                    error_log("AdminSystemTrait: Failed to record migration execution in history for {$canonical}: " . $e->getMessage());
                }

                $this->deduplicateMenusTable($db);
                $this->purgeMaintenanceCaches();
                logActivity('migration_executed', "Executed migration '{$canonical}' (safety backup: {$safetyFile})", 'system');
                $this->flash('success', "Migration '{$canonical}' executed successfully. Pre-migration safety backup: {$safetyFile}.");
            } else {
                $reverted = BackupManager::restoreSafetySnapshot($safetyFile, $db);
                $this->purgeMaintenanceCaches();
                $rbMsg = $reverted
                    ? " Database automatically rolled back to safety backup: {$safetyFile}."
                    : " Safety backup saved as: {$safetyFile}.";
                logActivity('migration_failed', "Migration '{$canonical}' failed (reverted=" . ($reverted ? 'yes' : 'no') . ", snapshot={$safetyFile})", 'system');
                $this->flash('error', "Migration '{$canonical}' failed to execute cleanly.{$rbMsg} Check console log.");
                $output .= "\n[Safety Snapshot] " . ($reverted ? "Auto-reverted database to {$safetyFile}." : "Rollback failed; manual safety snapshot available at {$safetyFile}.");
            }

            Session::set('migration_output', "Pre-migration safety backup: {$safetyFile}\n\n" . $output);
            Session::set('migration_script_run', $canonical);
        } finally {
            if ($safetyFile !== null && !$wasMaintenance) {
                BackupManager::disableMaintenanceMode();
            }
            $this->releaseMaintenanceLock($lock);
        }
        $this->redirect(url('/admin/maintenance'));
    }

    public function runAllMigrations(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        BackupManager::applyLongRunningGuards(0, '512M');
        if (!$this->assertMaintenanceTypedConfirm('MIGRATE', 'Migration runner')) return;

        $lock = $this->acquireMaintenanceLock();
        if (!$lock) {
            $this->flash('error', 'Another maintenance operation is currently running. Please wait.');
            $this->redirect(url('/admin/maintenance'));
            return;
        }

        $wasMaintenance = false;
        $safetyFile = null;

        try {
            $db = function_exists('getMigrationDB') ? getMigrationDB() : getDB();
            try {
                $this->ensureMigrationTrackingTables($db);
                $rows = $db->query("SELECT migration FROM migration_history UNION SELECT migration FROM migrations")->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $completed = array_map(fn($m) => BackupManager::canonicalMigrationName((string)$m), $rows);
            } catch (Exception $e) {
                \App\Core\ErrorHandler::logWarningThrowable($e, 'AdminMaintenanceTrait::runAllMigrations migration tracking lookup failed');
                $completed = [];
            }

            $pendingScripts = [];
            $migrationDirs = [
                ROOT_PATH . '/database/migrations',
                ROOT_PATH
            ];
            $seenPending = [];
            foreach ($migrationDirs as $dir) {
                if (is_dir($dir)) {
                    $files = scandir($dir) ?: [];
                    foreach ($files as $file) {
                        if (BackupManager::isRunnableMigrationFile($file)) {
                            $canonical = BackupManager::canonicalMigrationName($file);
                            if (!isset($seenPending[$canonical])) {
                                $seenPending[$canonical] = true;
                                if (!in_array($canonical, $completed, true)) {
                                    $pendingScripts[$canonical] = $dir . '/' . $file;
                                }
                            }
                        }
                    }
                }
            }
            BackupManager::sortMigrationKeys($pendingScripts);

            if (empty($pendingScripts)) {
                $this->flash('success', 'All available migration scripts have already been executed.');
                $this->redirect(url('/admin/maintenance'));
                return;
            }

            BackupManager::applyLongRunningGuards(0, '512M');
            $safetyFile = $this->createSafetyBackupOrAbort('premigration_safety', 'Migration runner');
            if ($safetyFile === null) {
                return;
            }

            $wasMaintenance = BackupManager::isMaintenanceMode();
            if (!$wasMaintenance) {
                BackupManager::enableMaintenanceMode([
                    'reason' => 'Running ' . count($pendingScripts) . ' pending database migrations',
                    'safety_snapshot' => $safetyFile,
                ]);
            }

            $overallSuccess = true;
            $logs = ["Pre-migration safety backup created: {$safetyFile}"];
            $executedCount = 0;
            $batch = (int)($db->query("SELECT MAX(batch) as b FROM migration_history")->fetchColumn() ?: 0) + 1;

            foreach ($pendingScripts as $canonical => $path) {
                if (!file_exists($path)) continue;

                $scriptSuccess = true;
                ob_start();
                try {
                    BackupManager::executeMigrationFile($db, $path);
                } catch (\Throwable $e) {
                    $scriptSuccess = false;
                    echo "\nException: " . $e->getMessage();
                }
                $output = (string)ob_get_clean();

                $logs[] = "=== Running: {$canonical} ===";
                $logs[] = trim($output) ?: "(No output)";

                if ($scriptSuccess) {
                    try {
                        $this->recordMigrationHistory($db, $canonical, $batch);
                    } catch (Exception $e) {
                        error_log("AdminSystemTrait: Failed to record batch migration in history for {$canonical}: " . $e->getMessage());
                    }
                    $executedCount++;
                } else {
                    $logs[] = "Failed executing: {$canonical}. Aborting subsequent migrations and rolling back to {$safetyFile}.";
                    $overallSuccess = false;
                    break;
                }
            }

            if ($overallSuccess) {
                $this->deduplicateMenusTable($db);
                $this->purgeMaintenanceCaches();
                logActivity('migrations_run_all', "Executed {$executedCount} pending migrations (safety backup: {$safetyFile})", 'system');
                $this->flash('success', "Successfully executed {$executedCount} pending migrations! Pre-migration safety backup: {$safetyFile}.");
            } else {
                $reverted = BackupManager::restoreSafetySnapshot($safetyFile, $db);
                $this->purgeMaintenanceCaches();
                $rbMsg = $reverted
                    ? " Database automatically rolled back to safety snapshot: {$safetyFile}."
                    : " Safety backup saved: {$safetyFile}.";
                $logs[] = $reverted
                    ? "[Safety Snapshot] Database auto-reverted to {$safetyFile}."
                    : "[Safety Snapshot] Auto-rollback failed; snapshot remains at {$safetyFile}.";
                logActivity('migrations_run_failed', "Pending migration batch aborted after {$executedCount} executed (reverted=" . ($reverted ? 'yes' : 'no') . ", snapshot={$safetyFile})", 'system');
                $this->flash('error', "Migration runner aborted due to errors.{$rbMsg}");
            }

            Session::set('migration_output', implode("\n\n", $logs));
            Session::set('migration_script_run', 'Run All Pending Migrations');
        } finally {
            if ($safetyFile !== null && !$wasMaintenance) {
                BackupManager::disableMaintenanceMode();
            }
            $this->releaseMaintenanceLock($lock);
        }

        $this->redirect(url('/admin/maintenance'));
    }

    public function dbExport(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        BackupManager::applyLongRunningGuards(0, '512M');
        
        // Clean all output buffers to prevent memory bloat
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $brandName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $brandSlug = function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal';
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $brandSlug . '_backup_' . date('Ymd_His') . '.sql"');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        $out = fopen('php://output', 'w');
        fwrite($out, "-- {$brandName} Database Backup\n");
        fwrite($out, "-- Generated: " . date('Y-m-d H:i:s') . "\n\n");
        fwrite($out, "SET FOREIGN_KEY_CHECKS=0;\n\n");

        $db = getDB();
        // Unbuffered connection for streaming large tables directly without memory buffering
        $unbufferedDb = new PDO(
            "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
            ]
        );
        
        $tableStmt = $db->query("SHOW TABLES");
        $tables = [];
        while ($row = $tableStmt->fetch(PDO::FETCH_NUM)) {
            $tables[] = $row[0];
        }
        $tableStmt->closeCursor();
        
        foreach ($tables as $table) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
                continue;
            }
            $createResult = $db->query("SHOW CREATE TABLE `{$table}`");
            $createRow = $createResult->fetch(PDO::FETCH_NUM);
            fwrite($out, "DROP TABLE IF EXISTS `{$table}`;\n");
            fwrite($out, $createRow[1] . ";\n\n");
            
            $dataResult = $unbufferedDb->query("SELECT * FROM `{$table}`");
            $colList = null;
            $batch = [];
            
            while ($row = $dataResult->fetch(PDO::FETCH_ASSOC)) {
                if ($colList === null) {
                    $columns = array_keys($row);
                    $colList = '`' . implode('`, `', $columns) . '`';
                }
                
                $escapedVals = [];
                foreach ($row as $val) {
                    if ($val === null) {
                        $escapedVals[] = 'NULL';
                    } else {
                        $escapedVals[] = $db->quote($val);
                    }
                }
                $batch[] = '(' . implode(', ', $escapedVals) . ')';
                
                if (count($batch) >= 250) {
                    fwrite($out, "INSERT INTO `{$table}` ({$colList}) VALUES \n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            $dataResult->closeCursor();
            
            if (!empty($batch)) {
                fwrite($out, "INSERT INTO `{$table}` ({$colList}) VALUES \n" . implode(",\n", $batch) . ";\n");
                $batch = [];
            }
            
            fwrite($out, "\n");
            fflush($out);
        }
        
        $unbufferedDb = null;
        fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($out);
        exit;
    }

    public function dbImport(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        BackupManager::applyLongRunningGuards(0, '512M');
        if (!$this->assertMaintenanceTypedConfirm('IMPORT', 'Database import')) return;

        if (!isset($_FILES['sql_file']) || $_FILES['sql_file']['error'] !== UPLOAD_ERR_OK) {
            $this->flash('error', 'Please upload a valid SQL file.');
            $this->redirect(url('/admin/maintenance'));
            return;
        }

        $origName = (string)($_FILES['sql_file']['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'sql' && $ext !== 'gz') {
            $this->flash('error', 'Only .sql or .gz database backup files are permitted.');
            $this->redirect(url('/admin/maintenance'));
            return;
        }

        $file = (string)($_FILES['sql_file']['tmp_name'] ?? '');
        if (!$this->isUploadedSqlFile($file) || !is_readable($file) || ((int)filesize($file)) <= 0) {
            $this->flash('error', 'Invalid or empty SQL upload file.');
            $this->redirect(url('/admin/maintenance'));
            return;
        }

        if ($ext === 'gz') {
            $gzCheck = function_exists('gzopen') ? nhStreamCall(static fn () => gzopen($file, 'rb'), $_) : false;
            if ($gzCheck === false) {
                $this->flash('error', 'Uploaded .gz archive could not be opened as a valid gzip file.');
                $this->redirect(url('/admin/maintenance'));
                return;
            }
            gzclose($gzCheck);
        }

        $lock = $this->acquireMaintenanceLock();
        if (!$lock) {
            $this->flash('error', 'Another maintenance operation is currently running. Please wait.');
            $this->redirect(url('/admin/maintenance'));
            return;
        }

        $db = function_exists('getMigrationDB') ? getMigrationDB() : getDB();
        $wasMaintenance = false;
        $safetyFile = null;

        try {
            BackupManager::applyLongRunningGuards(0, '512M');
            $safetyFile = $this->createSafetyBackupOrAbort('preimport_safety', 'Database import');
            if ($safetyFile === null) {
                return;
            }

            $wasMaintenance = BackupManager::isMaintenanceMode();
            if (!$wasMaintenance) {
                BackupManager::enableMaintenanceMode([
                    'reason' => 'Database SQL import in progress',
                    'source_file' => basename($origName),
                    'safety_snapshot' => $safetyFile,
                ]);
            }

            $db->exec("SET FOREIGN_KEY_CHECKS = 0;");
            $executed = BackupManager::executeStreamedSql($file, $db);
            $db->exec("SET FOREIGN_KEY_CHECKS = 1;");

            if ($executed <= 0) {
                throw new RuntimeException('Uploaded SQL file contained zero executable SQL statements.');
            }

            $this->deduplicateMenusTable($db);
            $this->purgeMaintenanceCaches();
            logActivity('database_imported', "Imported SQL file '" . basename($origName) . "' ({$executed} statements; safety backup: {$safetyFile})", 'system');
            $this->flash('success', "Database imported successfully! Executed {$executed} statements. Pre-import safety backup: {$safetyFile}.");
        } catch (Throwable $e) {
            try { $db->exec("SET FOREIGN_KEY_CHECKS = 1;"); } catch (Throwable $_ignored) { error_log('[AdminMaintenanceTrait] Failed to re-enable FK checks after import error: ' . $_ignored->getMessage()); }
            $reverted = false;
            if (!empty($safetyFile)) {
                $reverted = BackupManager::restoreSafetySnapshot($safetyFile, $db);
                $this->purgeMaintenanceCaches();
            }
            $safetyNote = !empty($safetyFile)
                ? ($reverted ? " Database automatically rolled back to safety backup: {$safetyFile}." : " Safety backup saved as: {$safetyFile}.")
                : "";
            logActivity('database_import_failed', "Database import failed for '" . basename($origName) . "': " . $e->getMessage() . " (reverted=" . ($reverted ? 'yes' : 'no') . ")", 'system');
            $this->flash('error', 'Database import failed: ' . $e->getMessage() . $safetyNote);
        } finally {
            if ($safetyFile !== null && !$wasMaintenance) {
                BackupManager::disableMaintenanceMode();
            }
            $this->releaseMaintenanceLock($lock);
        }

        $this->redirect(url('/admin/maintenance'));
    }

    /**
     * Deduplicate menus table rows sharing same menu_group, label, and link_path
     */
    private function deduplicateMenusTable(\PDO $db): void {
        try {
            $db->exec("DELETE m1 FROM menus m1
                      INNER JOIN menus m2 ON m1.menu_group = m2.menu_group 
                                         AND m1.label = m2.label 
                                         AND m1.link_path = m2.link_path
                      WHERE m1.id > m2.id");
        } catch (\Exception $e) {
            error_log('[AdminMaintenanceTrait] Menu deduplication skipped: ' . $e->getMessage());
        }
    }

    /**
     * Check whether system_updates table exists (schema managed via database/migrations).
     */
    private function ensureSystemUpdatesTable(\PDO $db): bool {
        try {
            $stmt = $db->query("SHOW TABLES LIKE 'system_updates'");
            $exists = (bool)($stmt && $stmt->fetchColumn());
            if ($stmt) {
                $stmt->closeCursor();
            }
            return $exists;
        } catch (\Exception $e) {
            error_log('[AdminMaintenanceTrait] ensureSystemUpdatesTable non-fatal error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Scan public uploads for temporary, backup, or orphan files
     * @return array<int, array{filename: string, relative_path: string, size: int, modified: int}>
     */
    private function getUnusedFiles(): array {
        $unused = [];
        $uploadDir = PUBLIC_PATH . '/uploads';
        if (!is_dir($uploadDir)) {
            return $unused;
        }

        // Directories typically holding ephemeral or test files
        $checkDirs = [
            $uploadDir . '/test_uploads',
            $uploadDir . '/temp',
            $uploadDir . '/tmp'
        ];

        foreach ($checkDirs as $dir) {
            if (is_dir($dir)) {
                $files = nhStreamCall(static fn () => scandir($dir), $_) ?: [];
                foreach ($files as $f) {
                    if ($f === '.' || $f === '..' || $f === '.gitignore' || $f === '.htaccess') continue;
                    $fullPath = $dir . '/' . $f;
                    if (is_file($fullPath)) {
                        $unused[] = [
                            'filename' => $f,
                            'relative_path' => str_replace(PUBLIC_PATH . '/', '', $fullPath),
                            'size' => filesize($fullPath),
                            'modified' => filemtime($fullPath)
                        ];
                    }
                }
            }
        }

        // Also check for temporary/backup files in uploads root (.tmp, .bak, .old)
        $rootFiles = nhStreamCall(static fn () => scandir($uploadDir), $_) ?: [];
        foreach ($rootFiles as $f) {
            if ($f === '.' || $f === '..' || $f === '.gitignore' || $f === '.htaccess') continue;
            $fullPath = $uploadDir . '/' . $f;
            if (is_file($fullPath) && (str_ends_with($f, '.tmp') || str_ends_with($f, '.bak') || str_ends_with($f, '.old'))) {
                $unused[] = [
                    'filename' => $f,
                    'relative_path' => 'uploads/' . $f,
                    'size' => filesize($fullPath),
                    'modified' => filemtime($fullPath)
                ];
            }
        }

        return $unused;
    }

    public function cleanupFiles(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        BackupManager::applyLongRunningGuards(0, '512M');
        
        try {
            $unused = $this->getUnusedFiles();
        } catch (Exception $e) {
            error_log("Cleanup files aborted: " . $e->getMessage());
            $this->flash('error', "Cleanup aborted: " . $e->getMessage());
            $this->redirect(url('/admin/maintenance'));
            return;
        }

        $deletedCount = 0;
        $freedBytes = 0;
        
        foreach ($unused as $file) {
            $fullPath = PUBLIC_PATH . '/' . $file['relative_path'];
            if (nhSafeUnlink($fullPath)) {
                $deletedCount++;
                $freedBytes += $file['size'];
            }
        }
        
        $freedMb = number_format($freedBytes / (1024 * 1024), 2);
        $this->flash('success', "Cleanup complete! Deleted {$deletedCount} unused files, freeing {$freedMb} MB of server space.");
        $this->redirect(url('/admin/maintenance'));
    }

    /**
     * Stage uploaded update archive strictly outside the web root (writable/updates/staging).
     *
     * @param array<string, mixed> $file
     */
    protected function stageUploadedUpdatePackage(array $file, int $maxBytes): string {
        $errCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
            throw new \RuntimeException('Update package exceeds allowed upload size limit.');
        }
        if ($errCode !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Please upload a valid .zip update package (upload error code: ' . $errCode . ').');
        }

        $origName = (string)($file['name'] ?? '');
        if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'zip') {
            throw new \RuntimeException('Invalid package extension: only .zip signed update packages are accepted.');
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new \RuntimeException('Uploaded update package temporary file is missing.');
        }
        if (!defined('IN_UNIT_TEST') && !is_uploaded_file($tmpPath)) {
            throw new \RuntimeException('Invalid HTTP file upload source rejected.');
        }

        $size = (int)filesize($tmpPath);
        if ($size <= 0) {
            throw new \RuntimeException('Uploaded update package is empty.');
        }
        if ($size > $maxBytes) {
            throw new \RuntimeException("Uploaded package ({$size} bytes) exceeds size ceiling ({$maxBytes} bytes).");
        }

        $updater = new \App\Services\SystemUpdateService();
        $updater->ensureDirectories();
        $dest = $updater->getStagingDir() . '/pkg_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.zip';

        $moved = defined('IN_UNIT_TEST')
            ? nhStreamCall(static fn (): bool => copy($tmpPath, $dest), $_)
            : nhStreamCall(static fn (): bool => move_uploaded_file($tmpPath, $dest), $_);
        if (!$moved || !is_file($dest)) {
            throw new \RuntimeException('Failed staging update package outside web root.');
        }
        nhStreamCall(static fn (): bool => chmod($dest, 0640), $_);
        return $dest;
    }

    /**
     * Re-verify active super-admin password AND 2FA TOTP code before privileged update/rollback actions.
     *
     * @return array{id:int,email:string,role:string}|null
     */
    private function verifySuperAdminPasswordAnd2FA(string $actionLabel): ?array {
        $uid = (int)Session::userId();
        $db = getDB();
        $stmt = $db->prepare("SELECT id, email, role, status, password_hash, two_factor_enabled, two_factor_secret, admin_tier FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$uid]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || ($user['role'] ?? '') !== ROLE_ADMIN || ($user['status'] ?? '') !== USER_STATUS_ACTIVE) {
            $this->respondUpdateError('Unauthorized: Active administrator account required.', 403);
            return null;
        }
        $tier = trim((string)($user['admin_tier'] ?? 'super_admin')) ?: 'super_admin';
        if ($tier !== 'super_admin') {
            $this->respondUpdateError('Unauthorized: Super admin tier required.', 403);
            return null;
        }

        $password = (string)($_POST['current_password'] ?? '');
        if ($password === '' || !password_verify($password, (string)($user['password_hash'] ?? ''))) {
            \App\Services\AuditService::log('system_update_auth_failed', "Password verification failed for {$actionLabel}.", 'system_update', null, null, ['reason' => 'bad_password'], \App\Services\AuditService::CATEGORY_SECURITY, $uid, (string)$user['email'], ROLE_ADMIN);
            $this->respondUpdateError('Password re-authentication failed.', 403);
            return null;
        }

        if (empty($user['two_factor_enabled']) || empty($user['two_factor_secret'])) {
            $this->respondUpdateError('Two-Factor Authentication (2FA) must be enabled on your super-admin account to perform updates.', 403);
            return null;
        }

        $totpCode = trim((string)($_POST['two_factor_code'] ?? $_POST['totp_code'] ?? ''));
        if (!class_exists('TwoFactorService')) {
            require_once ROOT_PATH . '/app/Core/TwoFactorService.php';
        }
        $slice = TwoFactorService::verifyCodeWithSlice((string)$user['two_factor_secret'], $totpCode);
        if ($slice === null) {
            \App\Services\AuditService::log('system_update_auth_failed', "2FA TOTP verification failed for {$actionLabel}.", 'system_update', null, null, ['reason' => 'bad_2fa'], \App\Services\AuditService::CATEGORY_SECURITY, $uid, (string)$user['email'], ROLE_ADMIN);
            $this->respondUpdateError('Invalid 2FA verification code. Enter the current 6-digit authenticator code.', 403);
            return null;
        }

        return [
            'id'    => (int)$user['id'],
            'email' => (string)$user['email'],
            'role'  => (string)$user['role'],
        ];
    }

    private function respondUpdateError(string $message, int $statusCode = 400): void {
        if ($this->isAjax()) {
            $this->json(['success' => false, 'error' => $message], $statusCode);
            return;
        }
        $this->flash('error', $message);
        $this->redirect(url('/admin/updates'));
    }

    private function parseIniByteSize(string $val): int {
        $v = trim($val);
        if ($v === '' || $v === '-1') {
            return 0;
        }
        $unit = strtolower(substr($v, -1));
        $num = (float)$v;
        return match ($unit) {
            'g'     => (int)round($num * 1073741824),
            'm'     => (int)round($num * 1048576),
            'k'     => (int)round($num * 1024),
            default => (int)round($num),
        };
    }

    /**
     * Apply a cryptographically signed Ed25519 system update package.
     */
    public function systemUpdate(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        $contentLen = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        $postMax = $this->parseIniByteSize((string)ini_get('post_max_size'));
        if ($contentLen > 0 && $postMax > 0 && $contentLen > $postMax && empty($_POST) && empty($_FILES)) {
            $this->respondUpdateError('Uploaded update package exceeds server post_max_size (' . (string)ini_get('post_max_size') . ').', 413);
            return;
        }
        if (!$this->validateCsrf()) return;
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        BackupManager::applyLongRunningGuards(0, '512M');

        $actor = $this->verifySuperAdminPasswordAnd2FA('apply_system_update');
        if ($actor === null) {
            return;
        }

        if (empty($_FILES['update_package']) || !is_array($_FILES['update_package'])) {
            $this->respondUpdateError('Please select a signed .zip update package.', 422);
            return;
        }

        $updater = new \App\Services\SystemUpdateService();
        try {
            $stagedZip = $this->stageUploadedUpdatePackage($_FILES['update_package'], $updater->getMaxPackageBytes());
        } catch (\Throwable $e) {
            \App\Services\AuditService::log('system_update_rejected', 'Staged upload rejected: ' . $e->getMessage(), 'system_update', null, null, ['error' => $e->getMessage()], \App\Services\AuditService::CATEGORY_SECURITY, $actor['id'], $actor['email'], ROLE_ADMIN);
            $this->respondUpdateError($e->getMessage(), 422);
            return;
        }

        $res = $updater->applyStagedPackage($stagedZip, (string)($_FILES['update_package']['name'] ?? 'package.zip'), $actor);
        if (!empty($res['success'])) {
            $msg = "System updated cleanly from v{$res['from_version']} to v{$res['to_version']} ({$res['files_count']} files updated; DB backup: {$res['db_backup_file']}; File backup: {$res['file_backup_zip']}).";
            if ($this->isAjax()) {
                $this->json(['success' => true, 'message' => $msg, 'result' => $res]);
                return;
            }
            $this->flash('success', $msg);
            $this->redirect(url('/admin/updates'));
            return;
        }

        $statusCode = (int)($res['status_code'] ?? 500);
        $this->respondUpdateError((string)($res['error'] ?? 'System update failed.'), $statusCode);
    }

    /**
     * Roll back the most recently applied successful system update (files + DB).
     */
    public function rollbackLastSystemUpdate(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        BackupManager::applyLongRunningGuards(0, '512M');

        $actor = $this->verifySuperAdminPasswordAnd2FA('rollback_last_update');
        if ($actor === null) {
            return;
        }

        $updater = new \App\Services\SystemUpdateService();
        $res = $updater->rollbackLastUpdate($actor);
        if (!empty($res['success'])) {
            $msg = "Successfully rolled back update v{$res['to_version']} back to v{$res['from_version']} (files and database restored).";
            if ($this->isAjax()) {
                $this->json(['success' => true, 'message' => $msg, 'result' => $res]);
                return;
            }
            $this->flash('success', $msg);
            $this->redirect(url('/admin/updates'));
            return;
        }

        $this->respondUpdateError((string)($res['error'] ?? 'Update rollback failed.'), (int)($res['status_code'] ?? 500));
    }

    /**
     * Recover and roll back an interrupted update journal left behind after a crash/power cut.
     */
    public function recoverInterruptedUpdate(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        BackupManager::applyLongRunningGuards(0, '512M');

        $actor = $this->verifySuperAdminPasswordAnd2FA('recover_interrupted_update');
        if ($actor === null) {
            return;
        }

        $updater = new \App\Services\SystemUpdateService();
        $res = $updater->recoverInterruptedUpdate($actor);
        if (!empty($res['success'])) {
            $msg = (string)($res['message'] ?? 'Interrupted update recovered cleanly.');
            if ($this->isAjax()) {
                $this->json(['success' => true, 'message' => $msg, 'result' => $res]);
                return;
            }
            $this->flash('success', $msg);
            $this->redirect(url('/admin/updates'));
            return;
        }

        $this->respondUpdateError((string)($res['error'] ?? 'Recovery failed.'), (int)($res['status_code'] ?? 500));
    }

    public function security(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('settings') && !AdminScopeService::canAccessModule('system')) {
            AdminScopeService::assertModuleAccess('settings');
            return;
        }
        $db = getDB();
        $settings = $db->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_group IN ('security', 'auth')")->fetchAll();
        $grouped = [];
        foreach ($settings as $s) {
            $grouped[$s['setting_key']] = $s['setting_value'];
        }
        
        // Scan for vulnerabilities
        $securityIssues = $this->runSecurityScan();
        
        // Resolve effective non-secret & masked CAPTCHA configuration cleanly
        $grouped['security_emergency_mode']  = (getSetting('security_emergency_mode', $grouped['security_emergency_mode'] ?? '0') === '1' || RateLimiter::isEmergencyMode()) ? '1' : '0';
        $grouped['csp_report_only']          = getSetting('csp_report_only', $grouped['csp_report_only'] ?? '0');
        $grouped['recaptcha_enabled']        = getSetting('recaptcha_enabled', $grouped['recaptcha_enabled'] ?? '1');
        $grouped['captcha_localhost_bypass'] = getSetting('captcha_localhost_bypass', $grouped['captcha_localhost_bypass'] ?? '0');
        $grouped['captcha_provider']         = CaptchaService::getProvider();
        $grouped['recaptcha_site_key'] = $grouped['recaptcha_site_key'] ?? '';
        $grouped['turnstile_site_key'] = $grouped['turnstile_site_key'] ?? '';

        $captchaMeta = [
            'recaptcha_source'         => getSettingSource('recaptcha_site_key') !== 'none' ? getSettingSource('recaptcha_site_key') : getSettingSource('recaptcha_secret_key'),
            'recaptcha_secret_source'  => getSettingSource('recaptcha_secret_key'),
            'recaptcha_env_site_key'   => CaptchaService::sanitizeConfiguredKey((string) (function_exists('env') ? env('RECAPTCHA_SITE_KEY', '') : '')),
            'recaptcha_masked_secret'  => getSetting('recaptcha_secret_key', '') !== '' ? maskSecret(getSetting('recaptcha_secret_key', '')) : '',
            'recaptcha_has_db_keys'    => (!empty($grouped['recaptcha_site_key']) || !empty($grouped['recaptcha_secret_key'])),
            'turnstile_source'         => getSettingSource('turnstile_site_key') !== 'none' ? getSettingSource('turnstile_site_key') : getSettingSource('turnstile_secret_key'),
            'turnstile_secret_source'  => getSettingSource('turnstile_secret_key'),
            'turnstile_env_site_key'   => CaptchaService::sanitizeConfiguredKey((string) (function_exists('env') ? env('TURNSTILE_SITE_KEY', '') : '')),
            'turnstile_masked_secret'  => getSetting('turnstile_secret_key', '') !== '' ? maskSecret(getSetting('turnstile_secret_key', '')) : '',
            'turnstile_has_db_keys'    => (!empty($grouped['turnstile_site_key']) || !empty($grouped['turnstile_secret_key'])),
        ];

        // Fetch last 15 security-relevant activity logs
        $logs = $db->query("SELECT id, user_id, actor_email, action, description, ip_address, created_at FROM activity_log WHERE action IN ('auth.login_failed', 'login_failed', 'admin_captcha_failed', 'bot_attempt_blocked', 'security_fix', 'settings_updated', 'security_settings_updated', 'admin_login_path_changed') ORDER BY id DESC LIMIT 15")->fetchAll();
        
        $this->view('admin.security', [
            'pageTitle'   => 'Security Shield Panel', 
            'security'    => $grouped,
            'captchaMeta' => $captchaMeta,
            'issues'      => $securityIssues,
            'logs'        => $logs
        ], 'dashboard');
    }

    public function updateSecurity(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('settings') && !AdminScopeService::canAccessModule('system')) {
            AdminScopeService::assertModuleAccess('settings');
            return;
        }
        if (!$this->validateCsrf()) return;
        $db = getDB();
        
        // Validate admin_login_path if provided
        if (isset($_POST['admin_login_path'])) {
            $path = trim($_POST['admin_login_path']);
            if (empty($path) || !preg_match('/^[a-zA-Z0-9\-]+$/', $path)) {
                $this->flash('error', 'Error: Admin Secure Login URL Path must contain only letters, numbers, and dashes.');
                $this->redirect(url('/admin/security'));
                return;
            }
            $reserved = ['login', 'register', 'admin', 'seeker', 'recruiter', 'dashboard', 'tools', 'communities', 'jobs', 'api', 'companies', 'sitemap'];
            if (in_array(strtolower($path), $reserved)) {
                $this->flash('error', 'Error: The path "' . htmlspecialchars($path) . '" is reserved and cannot be used.');
                $this->redirect(url('/admin/security'));
                return;
            }
            $_POST['admin_login_path'] = $path;
        }

        // Optional explicit clear-DB-key toggles so Admin can revert to .env defaults or unset
        $clearKeys = [];
        if (!empty($_POST['clear_recaptcha_keys'])) {
            $clearKeys[] = 'recaptcha_site_key';
            $clearKeys[] = 'recaptcha_secret_key';
        }
        if (!empty($_POST['clear_turnstile_keys'])) {
            $clearKeys[] = 'turnstile_site_key';
            $clearKeys[] = 'turnstile_secret_key';
        }
        if (!empty($clearKeys)) {
            $clearPlaceholders = implode(',', array_fill(0, count($clearKeys), '?'));
            $db->prepare("UPDATE site_settings SET setting_value = '' WHERE setting_key IN ({$clearPlaceholders})")->execute($clearKeys);
        }

        $encryptedSecretKeys = [
            'recaptcha_secret_key', 'turnstile_secret_key', 'hcaptcha_secret_key',
            'gemini_api_key', 'chatgpt_api_key', 'stripe_secret_key',
            'razorpay_key_secret', 'sms_gateway_api_key'
        ];

        $oldSecSettings = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $this->syncWhiteLabelSettingsOnRename($db);

        $existingKeys = array_flip($db->query("SELECT setting_key FROM site_settings")->fetchAll(PDO::FETCH_COLUMN));
        $updStmt = $db->prepare("UPDATE site_settings SET setting_value = :val WHERE setting_key = :key");
        $insStmt = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (:key, :val, :grp, 'text')");

        foreach ($_POST as $key => $value) {
            if ($key === CSRF_TOKEN_NAME || $key === 'clear_recaptcha_keys' || $key === 'clear_turnstile_keys') continue;
            if (in_array($key, $clearKeys, true)) continue;
            
            // Skip updating sensitive keys if left blank or containing masked characters
            if (is_string($value)) {
                $trimmed = trim($value);
                if (in_array($key, $encryptedSecretKeys, true) && ($trimmed === '' || str_starts_with($trimmed, '••••') || str_contains($trimmed, '***'))) {
                    continue;
                }
            }
            
            $valToSave = is_string($value) ? trim($value) : $value;
            if ($key === 'captcha_provider' && !in_array($valToSave, ['recaptcha', 'turnstile'], true)) {
                $valToSave = 'recaptcha';
            } elseif (in_array($key, ['recaptcha_enabled', 'captcha_localhost_bypass', 'security_emergency_mode', 'csp_report_only'], true)) {
                $valToSave = ((string)$valToSave === '1') ? '1' : '0';
            } elseif ($key === 'max_login_attempts') {
                $valToSave = (string) max(3, min(50, (int) $valToSave));
            } elseif ($key === 'lockout_duration_minutes') {
                $valToSave = (string) max(1, min(1440, (int) $valToSave));
            } elseif ($key === 'otp_expiry_minutes') {
                $valToSave = (string) max(2, min(60, (int) $valToSave));
            } elseif ($key === 'session_timeout_minutes') {
                $valToSave = (string) max(5, min(1440, (int) $valToSave));
            } elseif ($key === 'remember_me_days') {
                $valToSave = (string) max(1, min(90, (int) $valToSave));
            } elseif (in_array($key, ['max_resume_mb', 'max_image_mb', 'max_doc_mb'], true)) {
                $valToSave = (string) max(1, min(20, (int) $valToSave));
            } elseif ($key === 'allowed_upload_extensions') {
                $safeFloor = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp', 'ico'];
                $parts = array_filter(array_map(static fn(string $s): string => strtolower(ltrim(trim($s), '.')), explode(',', (string) $valToSave)));
                $cleanExts = array_values(array_unique(array_intersect($parts, $safeFloor)));
                $valToSave = !empty($cleanExts) ? implode(',', $cleanExts) : 'pdf,jpg,jpeg,png';
            }
            if (in_array($key, $encryptedSecretKeys, true) && is_string($valToSave) && $valToSave !== '') {
                $valToSave = encryptSettingSecret($valToSave);
            }
            if (isset($existingKeys[$key])) {
                $updStmt->execute(['val' => $valToSave, 'key' => $key]);
            } else {
                $grp = ($key === 'admin_login_path') ? 'auth' : 'security';
                $insStmt->execute(['key' => $key, 'val' => $valToSave, 'grp' => $grp]);
                $existingKeys[$key] = true;
            }
        }
        
        Cache::forget('site_settings_all');
        if (class_exists('SettingsRegistry')) {
            SettingsRegistry::invalidateCache();
        } elseif (class_exists('CacheInvalidator')) {
            CacheInvalidator::onSettingsMutated();
        }
        getSetting('recaptcha_enabled', '1', true);
        if (isset($_POST['security_emergency_mode'])) {
            $emEnabled = ((string)$_POST['security_emergency_mode'] === '1');
            RateLimiter::setEmergencyModeFlag($emEnabled);
        }
        if (class_exists('PageCache')) {
            PageCache::purgeAll();
        }
        $newSecSettings = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        if (class_exists('App\\Services\\AuditService')) {
            $secDiff = \App\Services\AuditService::computeDiff($oldSecSettings, $newSecSettings);
            if (!empty($secDiff['new'])) {
                \App\Services\AuditService::logAdminAction(
                    'settings_updated',
                    'Security Shield settings updated (' . count($secDiff['new']) . ' setting(s) changed)',
                    'settings',
                    null,
                    $secDiff['old'],
                    $secDiff['new']
                );
            }
        }
        if (class_exists('CaptchaService')) {
            // Admin lockout guard: never leave recaptcha_enabled='1' without valid provider keys
            if (($_POST['recaptcha_enabled'] ?? '') === '1' && !CaptchaService::isConfigured()) {
                $db->prepare("UPDATE site_settings SET setting_value = '0' WHERE setting_key = 'recaptcha_enabled'")->execute();
                Cache::forget('site_settings_all');
                if (class_exists('SettingsRegistry')) {
                    SettingsRegistry::invalidateCache();
                }
                getSetting('recaptcha_enabled', '0', true);
                $this->flash('error', 'Admin lockout guard: Cannot enable CAPTCHA without valid site and secret keys configured. Toggle kept disabled to prevent blocking logins.');
            } else {
                $postSaveCaptchaWarn = CaptchaService::getAdminWarning();
                if ($postSaveCaptchaWarn) {
                    $this->flash(
                        $postSaveCaptchaWarn['severity'] === 'critical' ? 'error' : 'warning',
                        $postSaveCaptchaWarn['title'] . ': ' . $postSaveCaptchaWarn['message']
                    );
                }
            }
        }
        if (function_exists('getServerPhpUploadInfo')) {
            $srvInfo = getServerPhpUploadInfo();
            $reqSizes = array_filter([
                isset($_POST['max_resume_mb']) ? (int)$_POST['max_resume_mb'] : null,
                isset($_POST['max_image_mb']) ? (int)$_POST['max_image_mb'] : null,
                isset($_POST['max_doc_mb']) ? (int)$_POST['max_doc_mb'] : null,
            ], static fn($v) => $v !== null);
            if (!empty($reqSizes) && max($reqSizes) > $srvInfo['effective_max_mb']) {
                $this->flash('warning', "Note: Server PHP ceiling ({$srvInfo['upload_max_filesize']} / post_max_size {$srvInfo['post_max_size']}) caps effective runtime uploads at {$srvInfo['effective_max_mb']} MB.");
            }
        }
        logActivity('security_settings_updated', 'Security Shield configurations updated');
        $this->flash('success', 'Security configurations saved successfully!');
        $this->redirect(url('/admin/security'));
    }

    /**
     * Run real-time security vulnerability scan on file structure and configurations
     */
    private function runSecurityScan(): array {
        $issues = [];
        $publicDir = ROOT_PATH . '/public';

        // 1. Check for exposed sensitive files in public directory
        if (is_dir($publicDir)) {
            $publicFiles = scandir($publicDir) ?: [];
            foreach ($publicFiles as $file) {
                if ($file === '.' || $file === '..') continue;
                $fullPath = $publicDir . '/' . $file;
                if (is_file($fullPath)) {
                    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                    $base = strtolower($file);
                    if (in_array($ext, ['sql', 'bak', 'backup', 'env', 'log', 'swp', 'tar', 'gz', 'zip']) ||
                        str_starts_with($base, '.env') || str_starts_with($base, '.git') || $base === 'database.sql' ||
                        ($ext === 'php' && $base !== 'index.php')) {
                        $issues[] = [
                            'title' => "Exposed Sensitive File in Web Root: {$file}",
                            'description' => "File {$file} is directly accessible via web root. It may expose sensitive credentials, diagnostic info, or database dumps.",
                            'severity' => 'critical',
                            'type' => 'exposed_file',
                            'path' => $fullPath,
                            'fixable' => true
                        ];
                    }
                }
            }
        }

        // 1b. Flag non-bcrypt/argon2 / placeholder password hashes in active user accounts
        try {
            $badStmt = getDB()->prepare("SELECT COUNT(*) FROM users WHERE status != 'deleted' AND (CHAR_LENGTH(password_hash) < 50 OR (password_hash NOT LIKE ? AND password_hash NOT LIKE ?))");
            $badStmt->execute(['$2%', '$argon2%']);
            $badUsers = (int)$badStmt->fetchColumn();
            if ($badUsers > 0) {
                $issues[] = [
                    'title' => "Invalid / Unrecognized Password Hashes Detected ({$badUsers} accounts)",
                    'description' => "Found {$badUsers} active/non-deleted user rows without valid bcrypt or argon2 password hashes (e.g. test dummy hashes). Remove test accounts or force password reset.",
                    'severity' => 'critical',
                    'type' => 'config_warning',
                    'path' => 'db:users',
                    'fixable' => false
                ];
            }
        } catch (\Throwable $e) {
            error_log('[AdminMaintenanceTrait] Invalid password hash check failed: ' . $e->getMessage());
        }

        // 1c. Flag active legacy/demo-style emails or weak default passphrases imported from local dev copies
        try {
            $demoStmt = getDB()->query("
                SELECT id, email, role, password_hash
                FROM users
                WHERE status != 'deleted'
                  AND deleted_at IS NULL
                  AND (
                      LOWER(email) IN (
                          'admin@nexhire.com', 'recruiter@nexhire.com', 'seeker@nexhire.com',
                          'demo@nexhire.com', 'demo@example.com',
                          'admin@demo.com', 'recruiter@demo.com', 'seeker@demo.com'
                      )
                      OR LOWER(email) LIKE 'demo%@%'
                      OR LOWER(email) LIKE '%@nexhire.local'
                      OR LOWER(email) LIKE '%@demo.local'
                      OR role = 'admin'
                  )
                LIMIT 25
            ");
            $demoRows = $demoStmt->fetchAll(PDO::FETCH_ASSOC);
            $demoSigParts = [];
            foreach ($demoRows as $dr) {
                $demoSigParts[] = ($dr['id'] ?? '') . ':' . ($dr['email'] ?? '') . ':' . substr((string)($dr['password_hash'] ?? ''), -16);
            }
            $demoScanCacheKey = 'security_demo_scan_' . sha1(implode('|', $demoSigParts));
            $runWeakScan = static function () use ($demoRows): array {
                $matches = [];
                $legacyEmails = [
                    'admin@nexhire.com', 'recruiter@nexhire.com', 'seeker@nexhire.com',
                    'demo@nexhire.com', 'demo@example.com',
                    'admin@demo.com', 'recruiter@demo.com', 'seeker@demo.com',
                ];
                foreach ($demoRows as $uRow) {
                    $em = strtolower((string)($uRow['email'] ?? ''));
                    $isLegacyDemoEmail = in_array($em, $legacyEmails, true)
                        || str_starts_with($em, 'demo')
                        || str_ends_with($em, '@nexhire.local')
                        || str_ends_with($em, '@demo.local');
                    $pwCandidates = $isLegacyDemoEmail
                        ? ['admin123', 'recruiter123', 'seeker123', 'demo123', 'Admin@123', 'password', '123456', '12345678']
                        : ['admin123', 'demo123', 'Admin@123', 'password', '123456', '12345678'];
                    $matchedWeak = false;
                    foreach ($pwCandidates as $wp) {
                        if (!empty($uRow['password_hash']) && password_verify($wp, (string)$uRow['password_hash'])) {
                            $matchedWeak = true;
                            break;
                        }
                    }
                    if ($matchedWeak || $isLegacyDemoEmail) {
                        $matches[] = $em . ($matchedWeak ? ' [WEAK PASSWORD]' : ' [legacy email]');
                    }
                }
                return $matches;
            };
            $demoMatches = class_exists('Cache')
                ? Cache::remember($demoScanCacheKey, 300, $runWeakScan)
                : $runWeakScan();
            if (!empty($demoMatches)) {
                $issues[] = [
                    'title' => 'Legacy / Weak Demo Accounts Detected (' . count($demoMatches) . ')',
                    'description' => 'Active user accounts matching legacy demo emails or weak passphrases were found in the database: ' . implode(', ', array_slice($demoMatches, 0, 5)) . '. Delete test accounts or enforce strong unique passwords immediately.',
                    'severity' => 'critical',
                    'type' => 'config_warning',
                    'path' => 'db:users:demo_accounts',
                    'fixable' => false
                ];
            }
        } catch (\Throwable $e) {
            error_log('[AdminMaintenanceTrait] Legacy demo account scan failed: ' . $e->getMessage());
        }

        // 2. Check for directory index protection in sensitive directories
        $dirsToCheck = [
            $publicDir . '/uploads' => 'Uploads Directory',
            $publicDir . '/uploads/resumes' => 'Resumes Directory',
            $publicDir . '/uploads/avatars' => 'Avatars Directory',
            $publicDir . '/uploads/company_logos' => 'Logos Directory',
            ROOT_PATH . '/writable' => 'Writable Cache/Log Directory',
        ];

        foreach ($dirsToCheck as $dirPath => $dirLabel) {
            if (is_dir($dirPath)) {
                $indexPath = $dirPath . '/index.html';
                $indexPhp = $dirPath . '/index.php';
                if (!file_exists($indexPath) && !file_exists($indexPhp)) {
                    $issues[] = [
                        'title' => "Missing Index Protection: {$dirLabel}",
                        'description' => "The directory {$dirPath} does not contain an index.html or index.php file to prevent directory listing of sensitive files.",
                        'severity' => 'warning',
                        'type' => 'missing_index',
                        'path' => $indexPath,
                        'fixable' => true
                    ];
                }
            }
        }

        // 3. Check if public/.env exists (Critical security risk)
        $publicEnv = $publicDir . '/.env';
        if (file_exists($publicEnv)) {
            $issues[] = [
                'title' => 'Exposed .env in Public Directory',
                'description' => 'A .env file was discovered inside the public/ web root! This directly exposes database passwords and API keys to the internet.',
                'severity' => 'critical',
                'type' => 'exposed_file',
                'path' => $publicEnv,
                'fixable' => true
            ];
        }

        // 4. Check application debug mode in production
        $env = defined('APP_ENV') ? APP_ENV : (function_exists('env') ? env('APP_ENV', 'production') : 'production');
        $debug = defined('APP_DEBUG') ? APP_DEBUG : (function_exists('env') ? env('APP_DEBUG', false) : false);
        if ($env === 'production' && ($debug === true || $debug === 'true' || $debug === '1')) {
            $issues[] = [
                'title' => 'Debug Mode Active in Production',
                'description' => 'APP_DEBUG is enabled while APP_ENV is set to production. Detailed stack traces and configuration values could be leaked to visitors upon unhandled exceptions.',
                'severity' => 'warning',
                'type' => 'config_warning',
                'path' => ROOT_PATH . '/.env',
                'fixable' => false
            ];
        }

        // 5. Check CAPTCHA provider configuration state
        if (class_exists('CaptchaService')) {
            $captchaWarn = CaptchaService::getAdminWarning();
            if ($captchaWarn) {
                $issues[] = [
                    'title' => $captchaWarn['title'],
                    'description' => $captchaWarn['message'],
                    'severity' => $captchaWarn['severity'],
                    'type' => 'config_warning',
                    'path' => 'site_settings:captcha',
                    'fixable' => false
                ];
            }
        }

        return $issues;
    }

    /**
     * Admin Updates & Version Management page
     */
    public function updates(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;

        $updater = new \App\Services\SystemUpdateService();
        $versionData = $updater->readVersionMetadata();
        $backups = BackupManager::listBackups();

        $db = getDB();
        $hasSysUpdates = $this->ensureSystemUpdatesTable($db);
        $updateHistory = $hasSysUpdates
            ? ($db->query("SELECT id, admin_user_id, admin_email, version, from_version, to_version, description, package_filename, status, result, error_log, updated_at, rolled_back_at FROM system_updates ORDER BY id DESC LIMIT 30")->fetchAll() ?: [])
            : [];

        $rollbackableRow = $hasSysUpdates ? ($db->query(
            "SELECT id, from_version, to_version, version, updated_at FROM system_updates WHERE status = 'success' AND COALESCE(file_backup_zip, '') != '' AND COALESCE(db_backup_file, '') != '' ORDER BY id DESC LIMIT 1"
        )->fetch(PDO::FETCH_ASSOC) ?: null) : null;

        $serviceMaxBytes = $updater->getMaxPackageBytes();
        $iniUploadBytes = $this->parseIniByteSize((string)ini_get('upload_max_filesize'));
        $iniPostBytes = $this->parseIniByteSize((string)ini_get('post_max_size'));
        $effectiveMaxBytes = $serviceMaxBytes;
        if ($iniUploadBytes > 0) {
            $effectiveMaxBytes = min($effectiveMaxBytes, $iniUploadBytes);
        }
        if ($iniPostBytes > 0) {
            $effectiveMaxBytes = min($effectiveMaxBytes, $iniPostBytes);
        }

        $this->view('admin.updates', [
            'pageTitle'           => 'System Updates & Backups',
            'currentVersion'      => $versionData['version'] ?? 'unknown',
            'nextVersion'         => $versionData['next_version'] ?? '',
            'versionHistory'      => $versionData['versions'] ?? [],
            'backups'             => $backups,
            'updateHistory'       => $updateHistory,
            'rollbackableUpdate'  => $rollbackableRow,
            'interruptedUpdate'   => $updater->getInterruptedUpdate(),
            'publicKeyConfigured' => $updater->isPublicKeyConfigured(),
            'sodiumAvailable'     => $updater->isSodiumAvailable(),
            'zipAvailable'        => class_exists('ZipArchive'),
            'maxPackageMb'        => (int)round($serviceMaxBytes / (1024 * 1024)),
            'effectiveUploadMb'   => max(1, (int)floor($effectiveMaxBytes / (1024 * 1024))),
            'phpUploadIniLimit'   => (string)ini_get('upload_max_filesize'),
            'remoteConfig'        => \App\Services\RemoteBackupStorageService::getConfig(false),
            'remoteSyncMap'       => \App\Services\RemoteBackupStorageService::getSyncStatusMap(),
            'lastRemoteUpload'    => \App\Services\RemoteBackupStorageService::getLastSuccessfulUpload(),
            'sftpSupported'       => function_exists('curl_version') && in_array('sftp', curl_version()['protocols'] ?? [], true),
            'scheduleConfig'      => BackupManager::getScheduleConfig(),
            'activeChunkJobs'     => BackupManager::getActiveChunkedJobs(),
            'currentBaseUrl'      => defined('BASE_URL') ? BASE_URL : '',
        ], 'dashboard');
    }

    /**
     * Admin System & Application Error Log Viewer (reads writable/logs/*.log safely).
     */
    public function systemLogs(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['maintenance', 'system'])) return;

        $logFiles = \App\Core\ErrorHandler::getLogFiles();
        $requestedFile = basename(trim((string)$this->input('file', '')));
        $selectedFile = '';
        if ($requestedFile !== '' && \App\Core\ErrorHandler::resolveSafeLogPath($requestedFile) !== null) {
            $selectedFile = $requestedFile;
        } elseif (!empty($logFiles)) {
            $selectedFile = (string)$logFiles[0]['name'];
        }

        $severity = strtoupper(trim((string)$this->input('severity', 'ALL')));
        if (!in_array($severity, ['ALL', 'ERROR', 'EXCEPTION', 'CRITICAL', 'WARNING', 'INFO'], true)) {
            $severity = 'ALL';
        }
        $search = trim((string)$this->input('q', ''));
        $maxLines = max(50, min(1000, (int)$this->input('lines', 250)));

        $tailData = $selectedFile !== ''
            ? \App\Core\ErrorHandler::readLogTail($selectedFile, $maxLines, $search, $severity === 'ALL' ? '' : $severity)
            : ['file' => '', 'total_lines' => 0, 'matched_lines' => 0, 'entries' => [], 'size' => 0, 'modified_at' => null];

        $this->view('admin.system-logs', [
            'title' => 'System Error Logs',
            'active_menu' => 'system-logs',
            'logFiles' => $logFiles,
            'selectedFile' => $selectedFile,
            'severity' => $severity,
            'search' => $search,
            'maxLines' => $maxLines,
            'tailData' => $tailData,
            'currentRequestId' => \App\Core\ErrorHandler::getRequestId(),
            'runtimeStatus' => [
                'display_errors' => ini_get('display_errors'),
                'error_reporting' => error_reporting(),
                'app_env' => defined('APP_ENV') ? APP_ENV : 'production',
                'debug_mode' => defined('DEBUG_MODE') ? (bool)DEBUG_MODE : false,
                'log_dir' => defined('LOG_PATH') ? LOG_PATH : (ROOT_PATH . '/writable/logs'),
            ],
        ], 'dashboard');
    }

    /**
     * Download a selected log file securely (maintenance/system admin only).
     */
    public function downloadSystemLog(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['maintenance', 'system'])) return;

        $requestedFile = basename(trim((string)$this->input('file', '')));
        $safePath = \App\Core\ErrorHandler::resolveSafeLogPath($requestedFile);
        if ($safePath === null || !is_file($safePath)) {
            $this->flash('error', 'Requested log file was not found or is not accessible.');
            $this->redirect(url('/admin/system-logs'));
            return;
        }

        \App\Services\AuditService::logAdminAction(
            'system_log_downloaded',
            "Downloaded log file: {$requestedFile}",
            'system_log',
            null,
            null,
            ['file' => $requestedFile, 'size' => nhSafeFileSize($safePath)]
        );

        if (!headers_sent()) {
            while (ob_get_level() > 0) {
                nhStreamCall(static fn (): bool => ob_end_clean());
            }
            header('Content-Type: text/plain; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . str_replace('"', '', $requestedFile) . '"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            clearstatcache(true, $safePath);
            header('Content-Length: ' . nhSafeFileSize($safePath));
        }
        readfile($safePath);
        if (!defined('IN_UNIT_TEST')) {
            exit;
        }
    }

    /**
     * Truncate a selected log file cleanly with CSRF verification and audit logging.
     */
    public function clearSystemLog(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['maintenance', 'system'])) return;
        if (!$this->validateCsrf()) return;

        $requestedFile = basename(trim((string)$this->input('file', '')));
        if ($requestedFile === '' || !\App\Core\ErrorHandler::clearLogFile($requestedFile)) {
            $this->flash('error', 'Unable to clear log file (invalid file name or file missing).');
            $this->redirect(url('/admin/system-logs'));
            return;
        }

        \App\Services\AuditService::logAdminAction(
            'system_log_cleared',
            "Truncated log file: {$requestedFile}",
            'system_log',
            null,
            null,
            ['file' => $requestedFile]
        );
        $this->flash('success', "Log file '{$requestedFile}' has been cleared.");
        $this->redirect(url('/admin/system-logs?file=' . urlencode($requestedFile)));
    }

}
