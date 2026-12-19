<?php
/**
 * Trait AdminBackupGrowthTrait
 * Backups lifecycle, VAPID keys, team seats governance, referrals, and wallets.
 */
trait AdminBackupGrowthTrait {

    /**
     * Create a database backup on demand
     */
    public function createBackup(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        
        $lock = $this->acquireMaintenanceLock();
        if (!$lock) {
            $this->flash('error', 'Another maintenance operation is currently running. Please wait.');
            $this->redirect(url('/admin/updates'));
            return;
        }

        try {
            $label = trim((string)$this->input('backup_label', 'manual')) ?: 'manual';
            $type = trim((string)$this->input('backup_type', 'database')) ?: 'database';
            $includeSecrets = !empty($_POST['include_secrets']);
            $encryptBackup = !empty($_POST['encrypt_backup']) || $includeSecrets;
            $passphrase = trim((string)$this->input('backup_passphrase', ''));
            $packageKind = !empty($_POST['site_package']) ? 'site_package' : 'standard';

            $result = BackupManager::createBackup($label, $type, $includeSecrets, [
                'encrypt' => $encryptBackup,
                'passphrase' => $passphrase,
                'package_kind' => $packageKind,
            ]);
            if ($result['success']) {
                $typeLabel = ucfirst($type);
                $remoteMsg = '';
                $remoteInfo = $result['remote_upload'] ?? [];
                if (!empty($remoteInfo['attempted'])) {
                    $remoteMsg = !empty($remoteInfo['success'])
                        ? " | Uploaded off-site to {$remoteInfo['provider']}"
                        : " | Off-site upload failed ({$remoteInfo['error']})";
                }
                $this->flash('success', "{$typeLabel} backup successfully created: {$result['file']} ({$result['size_human']}){$remoteMsg}");
            } else {
                $this->flash('error', 'Backup failed: ' . $result['error']);
            }
        } finally {
            $this->releaseMaintenanceLock($lock);
        }
        $this->redirect(url('/admin/updates'));
    }

    /**
     * Initialize a timeout-safe chunked backup job from the browser (AJAX JSON).
     */
    public function startChunkedBackup(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        $lock = $this->acquireMaintenanceLock();
        if (!$lock) {
            $this->json(['success' => false, 'error' => 'Another maintenance operation is currently running. Please wait.'], 409);
            return;
        }

        try {
            $label = trim((string)$this->input('backup_label', 'manual')) ?: 'manual';
            $type = trim((string)$this->input('backup_type', 'database')) ?: 'database';
            $includeSecrets = !empty($_POST['include_secrets']);
            $encryptBackup = !empty($_POST['encrypt_backup']) || $includeSecrets;
            $passphrase = trim((string)$this->input('backup_passphrase', ''));
            $packageKind = !empty($_POST['site_package']) ? 'site_package' : 'standard';

            $res = BackupManager::startChunkedBackup($label, $type, $includeSecrets, [
                'encrypt' => $encryptBackup,
                'passphrase' => $passphrase,
                'package_kind' => $packageKind,
            ]);
            $this->json($res, !empty($res['success']) ? 200 : 422);
        } finally {
            $this->releaseMaintenanceLock($lock);
        }
    }

    /**
     * Execute one time-bounded slice of a chunked browser backup job (AJAX JSON).
     */
    public function stepChunkedBackup(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        $lock = $this->acquireMaintenanceLock();
        if (!$lock) {
            $this->json(['success' => false, 'error' => 'Backup lock busy; retrying shortly.'], 409);
            return;
        }

        try {
            $jobId = trim((string)$this->input('job_id', ''));
            $res = BackupManager::stepChunkedBackup($jobId);
            $this->json($res, !empty($res['success']) ? 200 : 422);
        } finally {
            $this->releaseMaintenanceLock($lock);
        }
    }

    /**
     * Save encrypted off-site backup storage settings (S3 / FTPS / Dropbox / Google Drive).
     */
    public function saveRemoteBackupSettings(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        try {
            \App\Services\RemoteBackupStorageService::saveConfig($_POST);
            \App\Services\AuditService::logAdminAction('backup_remote_settings_updated', 'Updated off-site backup storage settings', 'system');
            $this->flash('success', 'Off-site backup storage settings saved and credentials encrypted with AES-256-GCM.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Failed saving remote backup settings: ' . $e->getMessage());
        }
        $this->redirect(url('/admin/updates'));
    }

    /**
     * Test off-site backup destination connectivity via AJAX (uses posted credentials or saved encrypted config).
     */
    public function testRemoteBackupSettings(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        $saved = \App\Services\RemoteBackupStorageService::getConfig(true);
        $merged = $saved;
        foreach ($_POST as $k => $v) {
            if (!is_string($k) || !str_starts_with($k, 'backup_')) continue;
            $val = trim((string)$v);
            if ($val === '' || str_starts_with($val, '••••') || str_contains($val, '***')) {
                continue;
            }
            $merged[$k] = $val;
        }
        if (isset($_POST['backup_s3_path_style'])) $merged['backup_s3_path_style'] = !empty($_POST['backup_s3_path_style']) ? '1' : '0';
        if (isset($_POST['backup_ftp_tls'])) $merged['backup_ftp_tls'] = !empty($_POST['backup_ftp_tls']) ? '1' : '0';

        $res = \App\Services\RemoteBackupStorageService::testConnection($merged);
        $this->json($res, !empty($res['success']) ? 200 : 422);
    }

    /**
     * Push an existing local backup archive off-site on demand.
     */
    public function pushBackupRemote(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        $filename = basename(trim((string)$this->input('backup_file', '')));
        $filepath = BackupManager::getBackupDir() . '/' . $filename;
        if ($filename === '' || !is_file($filepath)) {
            $this->flash('error', 'Target backup archive not found.');
            $this->redirect(url('/admin/updates'));
            return;
        }

        $res = \App\Services\RemoteBackupStorageService::uploadBackupFile($filepath);
        if (!empty($res['success'])) {
            $this->flash('success', "Backup '{$filename}' uploaded off-site to {$res['provider']} ({$res['remote_target']}).");
        } else {
            $this->flash('error', 'Off-site upload failed: ' . ($res['error'] ?: 'Unknown error'));
        }
        $this->redirect(url('/admin/updates'));
    }

    /**
     * Preview or execute database domain/URL search & replace with automatic safety backup.
     */
    public function migrateUrls(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        $sourceUrl = trim((string)$this->input('source_url', ''));
        $targetUrl = trim((string)$this->input('target_url', ''));
        $dryRun = !empty($_POST['dry_run']);
        $db = function_exists('getMigrationDB') ? getMigrationDB() : getDB();

        if ($dryRun) {
            $preview = BackupManager::replaceUrlsInDatabase($db, $sourceUrl, $targetUrl, true);
            $this->json($preview, !empty($preview['success']) ? 200 : 422);
            return;
        }

        $confirmText = trim((string)$this->input('confirm_text', ''));
        if ($confirmText !== 'REPLACE') {
            $err = "URL migration aborted: You must type 'REPLACE' in all capital letters to confirm.";
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], 422);
                return;
            }
            $this->flash('error', $err);
            $this->redirect(url('/admin/updates'));
            return;
        }

        $lock = $this->acquireMaintenanceLock();
        if (!$lock) {
            $err = 'Another maintenance operation is currently running. Please wait.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], 409);
                return;
            }
            $this->flash('error', $err);
            $this->redirect(url('/admin/updates'));
            return;
        }

        try {
            $safety = BackupManager::createBackup('preurlreplace_safety', 'database', false, ['upload_remote' => false]);
            if (empty($safety['success']) || empty($safety['file'])) {
                throw new \RuntimeException('Failed to create pre-URL-replace safety backup: ' . ($safety['error'] !== '' ? $safety['error'] : 'Unknown error'));
            }
            $res = BackupManager::replaceUrlsInDatabase($db, $sourceUrl, $targetUrl, false);
            if (!empty($res['success'])) {
                \App\Services\AuditService::logAdminAction('database_urls_migrated', "Replaced URL '{$res['old_url']}' -> '{$res['new_url']}' across {$res['rows_updated']} rows (safety: {$safety['file']})", 'system');
                $msg = "URL migration complete: updated {$res['fields_updated']} fields across {$res['rows_updated']} rows ({$res['tables_matched']} tables). Safety snapshot: {$safety['file']}.";
                if ($this->isAjax()) {
                    $res['safety_snapshot'] = $safety['file'];
                    $res['message'] = $msg;
                    $this->json($res);
                    return;
                }
                $this->flash('success', $msg);
            } else {
                BackupManager::restoreSafetySnapshot((string)$safety['file'], $db);
                $err = 'URL migration failed cleanly (safety snapshot restored): ' . ($res['error'] !== '' ? $res['error'] : 'Unknown error');
                if ($this->isAjax()) {
                    $this->json(['success' => false, 'error' => $err], 500);
                    return;
                }
                $this->flash('error', $err);
            }
        } catch (\Throwable $e) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $e->getMessage()], 500);
                return;
            }
            $this->flash('error', $e->getMessage());
        } finally {
            $this->releaseMaintenanceLock($lock);
        }

        $this->redirect(url('/admin/updates'));
    }

    /**
     * Restore/Rollback database from a backup file with Replace or Merge mode
     */
    public function rollbackUpdate(): void {
        $this->restoreBackup();
    }

    /**
     * Save automated backup schedule, retention count, and notification email settings.
     */
    public function saveBackupScheduleSettings(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        try {
            $saved = BackupManager::saveScheduleConfig($_POST);
            \App\Services\AuditService::logAdminAction(
                'backup_schedule_updated',
                "Updated backup schedule ({$saved['frequency']}, type: {$saved['backup_type']}, retain last {$saved['retention']})",
                'system'
            );
            $this->flash('success', "Backup schedule saved ({$saved['frequency']}, {$saved['backup_type']}, retention: {$saved['retention']}).");
        } catch (\Throwable $e) {
            $this->flash('error', 'Failed saving backup schedule: ' . $e->getMessage());
        }
        $this->redirect(url('/admin/updates'));
    }

    /**
     * Dedicated Restore endpoint supporting Replace and Merge modes with Password + 2FA & Auto Safety Snapshot
     */
    public function restoreBackup(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        $actor = $this->verifySuperAdminPasswordAnd2FA('backup_restore');
        if ($actor === null) {
            return;
        }

        $filename = trim((string)$this->input('backup_file', ''));
        $mode = trim((string)($this->input('restore_mode') ?: 'replace'));
        $restoreScope = trim((string)$this->input('restore_scope', 'all'));
        $passphrase = trim((string)$this->input('backup_passphrase', ''));
        $overwriteOlder = !empty($_POST['overwrite_older']);
        $confirmText = trim((string)$this->input('confirm_text', ''));

        if (empty($filename)) {
            $this->flash('error', 'No backup file specified for restoration.');
            $this->redirect(url('/admin/updates'));
            return;
        }

        // Strict confirmation requirement: Admin must type "RESTORE"
        if ($confirmText !== 'RESTORE') {
            $this->flash('error', "Restoration aborted: You must type 'RESTORE' in all capital letters to confirm this action.");
            $this->redirect(url('/admin/updates'));
            return;
        }

        $lock = $this->acquireMaintenanceLock();
        if (!$lock) {
            $this->flash('error', 'Another maintenance operation is currently running. Please wait.');
            $this->redirect(url('/admin/updates'));
            return;
        }

        try {
            $migrateUrls = !empty($_POST['migrate_urls']);
            $sourceUrl = trim((string)$this->input('source_url', ''));
            $targetUrl = trim((string)$this->input('target_url', ''));

            $result = BackupManager::restore($filename, $mode, [
                'overwrite_older' => $overwriteOlder,
                'restore_scope' => $restoreScope,
                'passphrase' => $passphrase,
                'migrate_urls' => $migrateUrls,
                'source_url' => $sourceUrl,
                'target_url' => $targetUrl,
            ]);
            if ($result['success']) {
                $modeLabel = $mode === 'merge' ? 'Merge Mode (Missing rows added, 0 duplicates)' : 'Replace Mode (Atomic Table Swap)';
                $migMsg = !empty($result['migrated_count']) ? " ({$result['migrated_count']} auto-migrations applied)" : "";
                $filesRestoredMsg = "";
                $pubRest = (int)($result['public_files_restored'] ?? 0);
                $privRest = (int)($result['private_files_restored'] ?? 0);
                if ($pubRest > 0 || $privRest > 0) {
                    $filesRestoredMsg = " Files restored: {$pubRest} public, {$privRest} private.";
                }
                $urlMsg = (!empty($result['url_migration']['success']))
                    ? " URLs migrated: {$result['url_migration']['fields_updated']} fields across {$result['url_migration']['rows_updated']} rows."
                    : "";
                $integrityMsg = !empty($result['integrity']['all_passed']) ? " Data integrity verified (0 orphans, 0 duplicate emails)." : "";
                $safetyPart = !empty($result['safety_snapshot']) ? " Pre-restore safety snapshot created: {$result['safety_snapshot']}." : "";
                $this->flash('success', "System successfully restored from " . basename($filename) . " [{$modeLabel}]. {$result['statements']} statements executed{$migMsg}.{$filesRestoredMsg}{$urlMsg}{$safetyPart}{$integrityMsg}");
            } else {
                $rollbackMsg = !empty($result['rolled_back_to']) ? " Database was safely auto-reverted to pre-restore snapshot: {$result['rolled_back_to']}." : "";
                $this->flash('error', "Restoration aborted: {$result['error']}{$rollbackMsg}");
            }
        } finally {
            $this->releaseMaintenanceLock($lock);
        }
        $this->redirect(url('/admin/updates'));
    }

    /**
     * Start a timeout-safe, resumable chunked restore (requires Super-Admin Password + 2FA + RESTORE).
     */
    public function startChunkedRestore(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        $actor = $this->verifySuperAdminPasswordAnd2FA('backup_restore_chunked');
        if ($actor === null) {
            return;
        }

        $filename = trim((string)$this->input('backup_file', ''));
        $mode = trim((string)($this->input('restore_mode') ?: 'replace'));
        $restoreScope = trim((string)$this->input('restore_scope', 'all'));
        $passphrase = trim((string)$this->input('backup_passphrase', ''));
        $confirmText = trim((string)$this->input('confirm_text', ''));
        $overwriteOlder = !empty($_POST['overwrite_older']);
        $migrateUrls = !empty($_POST['migrate_urls']);
        $sourceUrl = trim((string)$this->input('source_url', ''));
        $targetUrl = trim((string)$this->input('target_url', ''));

        if ($filename === '' || $confirmText !== 'RESTORE') {
            $this->json(['success' => false, 'error' => 'Select a backup archive and type RESTORE in capital letters to confirm.'], 422);
            return;
        }

        $lock = $this->acquireMaintenanceLock();
        if (!$lock) {
            $this->json(['success' => false, 'error' => 'Another maintenance operation is currently running. Please wait.'], 409);
            return;
        }

        try {
            $res = BackupManager::startChunkedRestore($filename, $mode, [
                'overwrite_older' => $overwriteOlder,
                'restore_scope' => $restoreScope,
                'passphrase' => $passphrase,
                'migrate_urls' => $migrateUrls,
                'source_url' => $sourceUrl,
                'target_url' => $targetUrl,
            ]);
            $this->json($res, !empty($res['success']) ? 200 : 422);
        } finally {
            $this->releaseMaintenanceLock($lock);
        }
    }

    /**
     * Execute one time-bounded slice of a resumable chunked restore job (AJAX JSON).
     */
    public function stepChunkedRestore(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        $lock = $this->acquireMaintenanceLock();
        if (!$lock) {
            $this->json(['success' => false, 'error' => 'Restore lock busy; retrying shortly.'], 409);
            return;
        }

        try {
            $jobId = trim((string)$this->input('job_id', ''));
            $res = BackupManager::stepChunkedRestore($jobId);
            $this->json($res, !empty($res['success']) ? 200 : 422);
        } finally {
            $this->releaseMaintenanceLock($lock);
        }
    }

    /**
     * Return any active interrupted chunked backup or restore jobs for resume UI.
     */
    public function listActiveChunkedJobs(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        $this->json(['success' => true, 'jobs' => BackupManager::getActiveChunkedJobs()]);
    }

    /**
     * Discard a paused chunked backup or restore job cleanly.
     */
    public function discardChunkedJob(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        $jobId = trim((string)$this->input('job_id', ''));
        $ok = BackupManager::discardChunkedJob($jobId);
        if ($this->isAjax()) {
            $this->json(['success' => $ok, 'message' => $ok ? 'Paused job discarded cleanly.' : 'Job not found.'], $ok ? 200 : 404);
            return;
        }
        $this->flash($ok ? 'success' : 'error', $ok ? 'Interrupted backup/restore job discarded.' : 'Job not found or already completed.');
        $this->redirect(url('/admin/updates'));
    }

    /**
     * Verify Super-Admin Password + 6-digit TOTP 2FA and issue a short-lived single-use signed download URL.
     */
    public function requestSignedBackupDownload(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        $actor = $this->verifySuperAdminPasswordAnd2FA('backup_download');
        if ($actor === null) {
            return;
        }

        $target = basename(trim((string)$this->input('backup_file', '')));
        BackupManager::init();
        $filepath = BackupManager::getBackupDir() . '/' . $target;
        if ($target === '' || !is_file($filepath) || !is_readable($filepath)) {
            $this->json(['success' => false, 'error' => 'Requested backup archive does not exist.'], 404);
            return;
        }

        try {
            $tok = BackupManager::createSignedDownloadToken($target, (int)$actor['id'], 120);
            \App\Services\AuditService::log(
                'backup_download_authorized',
                "Issued short-lived signed download URL for {$target}",
                'system',
                null,
                [],
                ['file' => $target, 'exp' => $tok['exp'], 'admin_id' => $actor['id']],
                \App\Services\AuditService::CATEGORY_SECURITY,
                (int)$actor['id'],
                (string)$actor['email'],
                ROLE_ADMIN
            );

            $signedUrl = url('/admin/maintenance/backups/download?file=' . urlencode($target)
                . '&exp=' . $tok['exp']
                . '&nonce=' . urlencode($tok['nonce'])
                . '&sig=' . urlencode($tok['sig']));

            $this->json([
                'success' => true,
                'download_url' => $signedUrl,
                'expires_in' => 120,
                'file' => $target,
            ]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * Stream secure backup download ONLY with a valid single-use HMAC signed link.
     */
    public function downloadBackup(string $filename = ''): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        $target = trim($filename !== '' ? urldecode($filename) : (string)($this->input('file') ?? $this->input('filename') ?? ''));
        $target = basename($target);
        if ($target === '') {
            $this->flash('error', 'No backup filename specified.');
            $this->redirect(url('/admin/updates'));
            return;
        }

        $exp = (int)($_GET['exp'] ?? 0);
        $nonce = trim((string)($_GET['nonce'] ?? ''));
        $sig = trim((string)($_GET['sig'] ?? ''));
        $adminId = (int)Session::userId();

        $check = BackupManager::verifyAndConsumeSignedDownloadToken($target, $adminId, $exp, $nonce, $sig);
        if (empty($check['valid'])) {
            \App\Services\AuditService::log(
                'backup_download_denied',
                "Blocked unsigned or expired backup download attempt for {$target}: " . $check['error'],
                'system',
                null,
                [],
                ['file' => $target, 'admin_id' => $adminId],
                \App\Services\AuditService::CATEGORY_SECURITY,
                $adminId > 0 ? $adminId : null
            );
            if (!headers_sent()) {
                http_response_code(403);
            }
            $this->flash('error', 'Download blocked: ' . ($check['error'] !== '' ? $check['error'] : 'Re-enter your password & 2FA code to obtain a fresh 120s signed link.'));
            $this->redirect(url('/admin/updates'));
            return;
        }

        \App\Services\AuditService::logAdminAction('backup_downloaded', "Downloaded backup archive: {$target}", 'system');
        BackupManager::downloadBackup($target);
    }

    /**
     * Upload / import an external backup or site package archive (.zip, .zip.enc, .sql.gz, .sql)
     */
    public function uploadBackup(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;

        if (empty($_FILES['backup_archive'])) {
            $this->flash('error', 'Please select a backup archive or site package to upload.');
            $this->redirect(url('/admin/updates'));
            return;
        }

        $passphrase = trim((string)$this->input('backup_passphrase', ''));
        $result = BackupManager::uploadBackup($_FILES['backup_archive'], $passphrase);
        if ($result['success']) {
            $this->flash('success', "Backup archive successfully uploaded and verified: {$result['file']}");
        } else {
            $this->flash('error', "Upload rejected: {$result['error']}");
        }
        $this->redirect(url('/admin/updates'));
    }

    /**
     * Inspect backup archive manifest, per-file checksums, compatibility, and integrity (AJAX GET/POST)
     */
    public function inspectBackup(string $filename = ''): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        $target = trim($filename !== '' ? urldecode($filename) : (string)($this->input('file') ?? $this->input('filename') ?? ''));
        $target = basename($target);
        if ($target === '') {
            $this->json(['success' => false, 'error' => 'No backup filename specified.'], 400);
            return;
        }
        $passphrase = trim((string)($this->input('backup_passphrase', '') ?: ($_SERVER['HTTP_X_BACKUP_PASSPHRASE'] ?? '')));
        $inspection = BackupManager::inspectBackup($target, $passphrase !== '' ? $passphrase : null);
        $this->json($inspection);
    }

    /**
     * Delete a backup file
     */
    public function deleteBackupFile(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->assertSuperAdminMaintenance()) return;
        if (!$this->validateCsrf()) return;
        
        $filename = $this->input('backup_file');
        if (BackupManager::deleteBackup($filename)) {
            $this->flash('success', 'Backup deleted: ' . $filename);
        } else {
            $this->flash('error', 'Failed to delete backup.');
        }
        $this->redirect(url('/admin/updates'));
    }

    /**
     * Admin Control: Generate or rotate EC P-256 VAPID Web Push keypair
     */
    public function generateVapidKeys(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('settings')) return;
        if (!$this->validateCsrf()) return;

        $res = WebPushService::generateAndStoreVapidKeys();
        if (!empty($res['success'])) {
            \App\Services\AuditService::logAdminAction('vapid_keys_rotated', 'Regenerated VAPID P-256 keys for Web Push', 'settings');
            $this->flash('success', 'New EC P-256 VAPID Web Push keys generated and stored encrypted!');
        } else {
            $this->flash('error', $res['error'] ?? 'Failed generating VAPID keys.');
        }
        $this->redirect(url('/admin/customization?tab=growth_pwa'));
    }

    /**
     * Admin Control: Company Teams & Seat Quotas Overview
     */
    public function teams(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('users')) return;
        $db = getDB();

        $members = $db->query("
            SELECT ctm.*, c.name as company_name, c.is_verified,
                   u.full_name as user_full_name, u.status as user_status,
                   inv.full_name as invited_by_name
            FROM company_team_members ctm
            JOIN companies c ON c.id = ctm.company_id
            LEFT JOIN users u ON u.id = ctm.user_id
            LEFT JOIN users inv ON inv.id = ctm.invited_by
            ORDER BY ctm.company_id ASC, FIELD(ctm.team_role, 'owner', 'admin', 'hiring_manager', 'interviewer'), ctm.id DESC
            LIMIT 200
        ")->fetchAll(PDO::FETCH_ASSOC);

        $stats = [
            'active_seats'  => (int)$db->query("SELECT COUNT(*) FROM company_team_members WHERE status = 'active'")->fetchColumn(),
            'pending_seats' => (int)$db->query("SELECT COUNT(*) FROM company_team_members WHERE status = 'pending'")->fetchColumn(),
            'companies'     => (int)$db->query("SELECT COUNT(DISTINCT company_id) FROM company_team_members WHERE status IN ('active','pending')")->fetchColumn(),
        ];

        $this->view('admin.teams', [
            'pageTitle' => 'Admin: Company Teams & Seats',
            'members'   => $members,
            'stats'     => $stats,
        ], 'dashboard');
    }

    public function removeTeamSeat(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('users')) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM company_team_members WHERE id = ? LIMIT 1");
        $stmt->execute([(int)$id]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($m && $m['team_role'] !== 'owner') {
            $db->prepare("UPDATE company_team_members SET status = 'revoked', invite_token = NULL WHERE id = ?")->execute([(int)$id]);
            if (!empty($m['user_id'])) {
                $db->prepare("UPDATE recruiter_profiles SET company_id = NULL WHERE user_id = ? AND company_id = ?")
                   ->execute([(int)$m['user_id'], (int)$m['company_id']]);
            }
            \App\Services\AuditService::logAdminAction('team_seat_revoked', "Revoked company team seat #{$id} ({$m['email']})", 'company_team_members', (int)$id);
            $this->flash('success', 'Team seat revoked.');
        } else {
            $this->flash('error', 'Primary owner seat cannot be revoked.');
        }
        $this->redirect(url('/admin/teams'));
    }

    /**
     * Admin Control: Referral & Credit Wallet Management Hub
     */
    public function referrals(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        $db = getDB();

        $referrals = $db->query("
            SELECT r.*,
                   u1.full_name as referrer_name, u1.email as referrer_email,
                   u2.full_name as referred_name, u2.email as referred_email, u2.role as referred_role
            FROM referrals r
            JOIN users u1 ON u1.id = r.referrer_id
            JOIN users u2 ON u2.id = r.referred_user_id
            ORDER BY r.id DESC LIMIT 100
        ")->fetchAll(PDO::FETCH_ASSOC);

        $transactions = $db->query("
            SELECT ct.*, u.full_name, u.email
            FROM credit_transactions ct
            JOIN users u ON u.id = ct.user_id
            ORDER BY ct.id DESC LIMIT 50
        ")->fetchAll(PDO::FETCH_ASSOC);

        $pushCount = (int)$db->query("SELECT COUNT(*) FROM push_subscriptions WHERE is_active = 1")->fetchColumn();
        $kpis = [
            'total_referrals' => (int)$db->query("SELECT COUNT(*) FROM referrals")->fetchColumn(),
            'rewarded_refs'   => (int)$db->query("SELECT COUNT(*) FROM referrals WHERE status = 'rewarded'")->fetchColumn(),
            'pending_refs'    => (int)$db->query("SELECT COUNT(*) FROM referrals WHERE status IN ('pending','qualified')")->fetchColumn(),
            'wallet_float'    => (float)$db->query("SELECT COALESCE(SUM(balance), 0) FROM credit_wallets")->fetchColumn(),
            'active_push_devices' => $pushCount,
        ];

        $this->view('admin.referrals', [
            'pageTitle'    => 'Admin: Referrals & Credit Wallets',
            'referrals'    => $referrals,
            'transactions' => $transactions,
            'kpis'         => $kpis,
        ], 'dashboard');
    }

    public function moderateReferral(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        if (!$this->validateCsrf()) return;
        $decision = trim((string)$this->input('decision', 'approve'));
        $res = ReferralService::adminModerateReferral((int)$id, $decision, (int)Session::userId());
        if (!empty($res['success'])) {
            \App\Services\AuditService::logBillingAction('referral_moderated', "Moderated referral #{$id}: {$decision}", 'referrals', (int)$id);
            $this->flash('success', $res['message']);
        } else {
            $this->flash('error', $res['error'] ?? 'Moderation failed.');
        }
        $this->redirect(url('/admin/referrals'));
    }

    public function adjustWalletCredits(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        if (!$this->validateCsrf()) return;
        $identifier = trim((string)$this->input('user_identifier', ''));
        $delta = (float)$this->input('amount', 0);
        $reason = trim((string)$this->input('reason', 'Admin manual credit adjustment'));

        $db = getDB();
        if (ctype_digit($identifier)) {
            $targetId = (int)$identifier;
        } else {
            $uStmt = $db->prepare("SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1");
            $uStmt->execute([strtolower($identifier)]);
            $targetId = (int)$uStmt->fetchColumn();
        }

        if ($targetId <= 0) {
            $this->flash('error', 'Target user ID or email not found.');
            $this->redirect(url('/admin/referrals'));
            return;
        }

        $res = ReferralService::adminAdjustWallet($targetId, $delta, $reason, (int)Session::userId());
        if (!empty($res['success'])) {
            $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
            \App\Services\AuditService::logBillingAction('wallet_adjusted', "Adjusted user #{$targetId} credits by {$curSym}{$delta}: {$reason}", 'credit_wallets', $targetId);
            $this->flash('success', "Wallet adjusted! New balance: {$curSym}" . number_format((float)$res['new_balance'], 2));
        } else {
            $this->flash('error', $res['error'] ?? 'Failed to adjust wallet.');
        }
        $this->redirect(url('/admin/referrals'));
    }

}
