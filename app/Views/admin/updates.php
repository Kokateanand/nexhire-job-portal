<link rel="stylesheet" href="<?= asset('css/admin/maintenance.css') ?>">

<div class="maintenance-container">
    
    <!-- Page Header -->
    <div class="maint-header">
        <h1 class="maint-title">
            <i class="fas fa-cloud-upload-alt nh-c-primary nh-mr-10"></i>System Updates &amp; Backups
        </h1>
        <p class="maint-subtitle">
            Manage database backups, restore from previous states, and track version history.
        </p>
    </div>

    <!-- Quick Stats Grid -->
    <div class="maint-stats-grid">
        <!-- Current Version -->
        <div class="nh-bg-card nh-b-border nh-br-12 nh-p-20 nh-d-flex nh-ai-center nh-gap-16">
            <div class="maint-stat-icon maint-stat-icon--primary">
                <i class="fas fa-code-branch"></i>
            </div>
            <div>
                <span class="maint-stat-label">Current Version</span>
                <span class="maint-stat-value">v<?= e($currentVersion) ?></span>
                <?php if (!empty($nextVersion)): ?>
                    <span class="nh-fs-12 nh-c-muted nh-d-block">Next target: v<?= e($nextVersion) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <!-- Backups Count -->
        <div class="nh-bg-card nh-b-border nh-br-12 nh-p-20 nh-d-flex nh-ai-center nh-gap-16">
            <div class="maint-stat-icon maint-stat-icon--green">
                <i class="fas fa-shield-alt"></i>
            </div>
            <div>
                <span class="maint-stat-label">Available Backups</span>
                <span class="maint-stat-value"><?= count($backups) ?></span>
            </div>
        </div>
        <!-- Updates Applied -->
        <div class="nh-bg-card nh-b-border nh-br-12 nh-p-20 nh-d-flex nh-ai-center nh-gap-16">
            <div class="maint-stat-icon maint-stat-icon--amber">
                <i class="fas fa-history"></i>
            </div>
            <div>
                <span class="maint-stat-label">Updates Applied</span>
                <span class="maint-stat-value"><?= count($updateHistory) ?></span>
            </div>
        </div>
    </div>

    <?php if (!empty($interruptedUpdate)): ?>
    <div class="maint-interrupted-banner">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-12 nh-mb-12">
            <div>
                <h2 class="maint-interrupted-title">
                    <i class="fas fa-exclamation-triangle"></i> Interrupted Update Detected (v<?= e($interruptedUpdate['from_version'] ?? '') ?> &rarr; v<?= e($interruptedUpdate['to_version'] ?? '') ?>)
                </h2>
                <p class="nh-m-0 nh-fs-14 nh-c-sec">
                    State: <code><?= e($interruptedUpdate['state'] ?? 'unknown') ?></code>. Maintenance mode stays active until recovered cleanly.
                </p>
            </div>
        </div>
        <form action="<?= url('/admin/updates/recover') ?>" method="POST" id="recoverInterruptedForm" class="nh-d-flex nh-gap-10 nh-flex-wrap nh-ai-end">
            <?= csrf_field() ?>
            <div>
                <label for="recoverCurrentPassword" class="nh-fs-12 nh-fw-600 nh-d-block nh-mb-4">Super-Admin Password</label>
                <input id="recoverCurrentPassword" type="password" name="current_password" required autocomplete="current-password" class="nh-p-10-14 nh-b-border nh-br-8 nh-bg-sec nh-c-text">
            </div>
            <div>
                <label for="recoverTwoFactorCode" class="nh-fs-12 nh-fw-600 nh-d-block nh-mb-4">2FA Authenticator Code</label>
                <input id="recoverTwoFactorCode" type="text" name="two_factor_code" required pattern="[0-9]{6}" maxlength="6" inputmode="numeric" placeholder="6-digit code" class="nh-p-10-14 nh-b-border nh-br-8 nh-bg-sec nh-c-text">
            </div>
            <button type="submit" id="recoverInterruptedSubmitBtn" class="btn btn-sm maint-btn-danger-solid">
                <i class="fas fa-undo"></i> Recover &amp; Rollback Interrupted Update
            </button>
        </form>
    </div>
    <?php endif; ?>

    <?php if (!empty($activeChunkJobs)): ?>
    <div id="activeChunkedJobsBanner" class="maint-interrupted-banner">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-12 nh-mb-12">
            <div>
                <h2 class="maint-interrupted-title">
                    <i class="fas fa-pause-circle"></i> Interrupted Chunked Job Detected (Ready to Resume)
                </h2>
                <p class="nh-m-0 nh-fs-14 nh-c-sec">
                    Your browser session was interrupted before completion. Resume safely from the last saved slice or discard it cleanly.
                </p>
            </div>
        </div>
        <?php foreach ($activeChunkJobs as $aj): ?>
        <div class="nh-bg-card nh-b-border nh-br-8 nh-p-14 nh-mb-10">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10 nh-mb-8">
                <div>
                    <strong><?= e(strtoupper((string)$aj['job_kind'])) ?></strong>
                    <span class="nh-fs-13 nh-c-muted">(Phase: <code><?= e((string)$aj['phase']) ?></code><?= !empty($aj['source_file']) ? ' — ' . e((string)$aj['source_file']) : '' ?>)</span>
                    <div id="resumeJobStatus_<?= e((string)$aj['job_id']) ?>" class="nh-fs-125 nh-c-sec nh-mt-4"><?= e((string)$aj['message']) ?></div>
                </div>
                <div class="nh-d-flex nh-gap-8 nh-ai-center">
                    <span id="resumeJobPct_<?= e((string)$aj['job_id']) ?>" class="badge maint-badge-chip maint-badge-chip--primary"><?= (int)$aj['percent'] ?>%</span>
                    <button type="button" class="btn btn-sm btn-primary" data-csp-click="resumeChunkedJob" data-csp-arg0="<?= e((string)$aj['job_id']) ?>" data-csp-arg1="<?= e((string)$aj['job_kind']) ?>">
                        <i class="fas fa-play"></i> Resume
                    </button>
                    <form action="<?= url('/admin/maintenance/backups/discard-job') ?>" method="POST" class="nh-m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="job_id" value="<?= e((string)$aj['job_id']) ?>">
                        <button type="submit" class="btn btn-sm btn-outline">Discard</button>
                    </form>
                </div>
            </div>
            <div class="maint-progress-track">
                <div id="resumeJobFill_<?= e((string)$aj['job_id']) ?>" class="maint-progress-fill" style="width: <?= max(3, min(100, (int)$aj['percent'])) ?>%;"></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Signed Ed25519 Package Updater -->
    <div class="maint-card nh-mb-32">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-16">
            <div class="nh-d-flex nh-ai-center nh-gap-14">
                <div class="maint-stat-icon maint-stat-icon--emerald">
                    <i class="fas fa-signature"></i>
                </div>
                <div>
                    <h2 class="maint-heading-xl">
                        Cryptographically Signed System Updates (Ed25519)
                    </h2>
                    <p class="nh-c-muted nh-fs-145 nh-m-0">
                        Apply changed files and pending database migrations while keeping your live database, <code>public/uploads/</code>, and <code>.env</code> untouched.
                    </p>
                </div>
            </div>
            <div class="nh-d-flex nh-gap-8 nh-flex-wrap nh-ai-center">
                <?php $updaterReady = !empty($publicKeyConfigured) && !empty($sodiumAvailable) && !empty($zipAvailable); ?>
                <span class="badge maint-badge-status <?= $updaterReady ? 'maint-badge-status--ok' : 'maint-badge-status--bad' ?>">
                    <i class="fas fa-key"></i> <?= !empty($publicKeyConfigured) ? 'Public Key Active' : 'Public Key Missing' ?>
                </span>
                <?php if (!empty($rollbackableUpdate)): ?>
                <button type="button" data-csp-click="openRollbackLastModal" class="btn btn-sm maint-btn-rollback-trigger">
                    <i class="fas fa-undo-alt"></i> Rollback Last Update (v<?= e($rollbackableUpdate['to_version'] ?? $rollbackableUpdate['version']) ?> &rarr; v<?= e($rollbackableUpdate['from_version'] ?: '?') ?>)
                </button>
                <?php endif; ?>
            </div>
        </div>

        <form action="<?= url('/admin/updates/apply') ?>" method="POST" enctype="multipart/form-data" id="signedUpdateApplyForm" class="nh-d-flex nh-flex-col nh-gap-14">
            <?= csrf_field() ?>
            <div class="maint-form-grid-3">
                <div>
                    <label for="updatePackageInput" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Signed Update Package (.zip, max <?= (int)($effectiveUploadMb ?? $maxPackageMb ?? 50) ?> MB<?php if (!empty($effectiveUploadMb) && !empty($maxPackageMb) && $effectiveUploadMb < $maxPackageMb): ?>, server cap <?= e($phpUploadIniLimit ?? '') ?><?php endif; ?>)</label>
                    <input id="updatePackageInput" type="file" name="update_package" accept=".zip" required class="nh-w-100 nh-p-10-14 nh-b-border nh-br-8 nh-bg-sec nh-c-text">
                </div>
                <div>
                    <label for="updateCurrentPassword" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Re-enter Super-Admin Password</label>
                    <input id="updateCurrentPassword" type="password" name="current_password" required autocomplete="current-password" placeholder="Current password" class="nh-w-100 nh-p-10-14 nh-b-border nh-br-8 nh-bg-sec nh-c-text">
                </div>
                <div>
                    <label for="updateTwoFactorCode" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">2FA Authenticator Code (6 digits)</label>
                    <input id="updateTwoFactorCode" type="text" name="two_factor_code" required pattern="[0-9]{6}" maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="123456" class="nh-w-100 nh-p-10-14 nh-b-border nh-br-8 nh-bg-sec nh-c-text">
                </div>
            </div>

            <div class="maint-info-box">
                <strong>Pre-Apply Safety Protocol:</strong> Validates Ed25519 signature, SHA-256 checksums, path boundaries (blocks <code>.env</code>, <code>writable/</code>, <code>public/uploads/</code>, traversal &amp; symlinks), enables HTTP 503 Maintenance Mode, backs up database &amp; replaced files, applies files &amp; migrations, runs Home/Login/Admin/DB health checks, and auto-rolls back everything on any error.
            </div>

            <div class="nh-d-flex nh-ai-center nh-gap-12 nh-flex-wrap">
                <button type="submit" id="applyUpdateSubmitBtn" class="btn btn-primary maint-btn-apply-upd" <?= (!$updaterReady || !empty($interruptedUpdate)) ? 'disabled' : '' ?>>
                    <i class="fas fa-shield-alt"></i> Verify Signature &amp; Apply Update
                </button>
                <span class="nh-fs-12 nh-c-muted">Built locally via <code>php scripts/build_update_package.php</code> (private key never uploaded).</span>
            </div>
        </form>
    </div>

    <!-- Split Layout -->
    <div class="maint-split">
        
        <!-- Left Column: Backup Management -->
        <div class="nh-d-flex nh-flex-col nh-gap-30">
            
            <!-- Create Backup Card -->
            <div class="maint-card">
                <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-12">
                    <h3 class="maint-card-title maint-card-title--flush">
                        <i class="fas fa-database nh-c-primary"></i>Enterprise Backup Engine
                    </h3>
                    <span class="badge maint-badge-chip maint-badge-chip--primary">
                        Hostinger Certified
                    </span>
                </div>
                <p class="maint-copy-sm">
                    Generate pure-PHP streaming SQL dumps plus <strong>public &amp; private uploads</strong> (<code>public/uploads</code> + <code>writable/uploads</code> resumes/KYC/proofs) in timeout-safe chunked steps with verified <code>manifest.json</code> and SHA-256 checksums.
                </p>
                <form id="createBackupForm" action="<?= url('/admin/maintenance/create-backup') ?>" method="POST" class="nh-d-flex nh-flex-col nh-gap-14">
                    <?= csrf_field() ?>
                    <input type="hidden" name="site_package" id="createBackupSitePackageFlag" value="0">
                    <div class="maint-form-grid-2">
                        <div>
                            <label for="backupTypeSelect" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Backup Choice</label>
                            <select id="backupTypeSelect" name="backup_type" class="nh-w-100 nh-p-10-14 nh-b-border nh-br-8 nh-fs-135 nh-bg-sec nh-c-text">
                                <option value="database" selected>Database (Pure-PHP SQL Dump)</option>
                                <option value="files">Uploads (Public + writable/uploads Resumes, KYC, Proofs)</option>
                                <option value="full">Full Site (Code + Public/Private Uploads + Database)</option>
                            </select>
                        </div>
                        <div>
                            <label for="backupLabelInput" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Label (Optional)</label>
                            <input id="backupLabelInput" type="text" name="backup_label" placeholder="e.g. pre_upgrade, site_export" class="nh-w-100 nh-p-10-14 nh-b-border nh-br-8 nh-fs-135 nh-bg-sec nh-c-text">
                        </div>
                    </div>

                    <!-- Optional AES-256-GCM Archive Encryption -->
                    <div class="maint-enc-box">
                        <label class="maint-check-label">
                            <input type="checkbox" id="encryptBackupCheckbox" name="encrypt_backup" value="1" checked class="nh-mt-2">
                            <div>
                                <strong>Encrypt backup archive with AES-256-GCM</strong>
                                <span class="nh-d-block nh-fs-115 nh-c-emerald nh-lh-14 nh-mt-2">
                                    Protects exported user emails, password hashes, and private documents at rest with authenticated encryption and per-file SHA-256 checksums.
                                </span>
                            </div>
                        </label>
                    </div>

                    <!-- Config Secrets Opt-In with Mandatory Passphrase Enforcement -->
                    <div class="maint-amber-box">
                        <label class="maint-check-label">
                            <input type="checkbox" id="includeSecretsCheckbox" name="include_secrets" value="1" data-csp-change="toggleBackupSecretsPassphrase" class="nh-mt-2">
                            <div>
                                <strong>Include secrets (.env credentials) — requires passphrase encryption</strong>
                                <span class="nh-d-block nh-fs-115 nh-c-amber-d nh-lh-14 nh-mt-2">
                                    <code>.env</code> is NEVER included unless checked here AND encrypted with a passphrase of at least 8 characters (NXHBKP2).
                                </span>
                            </div>
                        </label>
                        <div id="backupPassphraseGroup" class="nh-mt-10">
                            <label for="backupPassphraseInput" class="nh-fs-115 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">
                                Archive Passphrase (<span id="backupPassphraseReqHint">Optional for portable NXHBKP2 transfer; REQUIRED if .env secrets included</span>)
                            </label>
                            <input id="backupPassphraseInput" type="password" name="backup_passphrase" minlength="8" autocomplete="new-password" placeholder="Min 8 chars for cross-server Site Package encryption" class="maint-input">
                        </div>
                    </div>

                    <div id="chunkedBackupProgressBox" class="maint-progress-box maint-hidden" aria-live="polite">
                        <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-125 nh-fw-600 nh-c-text">
                            <span id="chunkedBackupStatusText">Starting chunked backup...</span>
                            <span id="chunkedBackupPercentText">0%</span>
                        </div>
                        <div class="maint-progress-track">
                            <div id="chunkedBackupFill" class="maint-progress-fill"></div>
                        </div>
                    </div>

                    <div class="nh-d-flex nh-gap-10 nh-flex-wrap">
                        <button type="submit" id="createBackupSubmitBtn" class="btn btn-primary maint-btn-apply-upd">
                            <i class="fas fa-file-archive"></i> Generate Chunked Backup
                        </button>
                        <button type="button" id="exportSitePackageBtn" data-csp-click="presetExportSitePackage" class="btn btn-outline nh-br-8" title="Full Site + .env (passphrase encrypted) ready to import in /install or System Updates">
                            <i class="fas fa-box-open"></i> Export Site Package
                        </button>
                    </div>
                </form>
            </div>

            <!-- Off-Site Cloud / FTP / SFTP Backup Storage Card -->
            <?php $rc = $remoteConfig ?? ['backup_remote_provider' => 'none', 'backup_remote_auto_upload' => '0']; $rProv = (string)($rc['backup_remote_provider'] ?? 'none'); ?>
            <div class="maint-card">
                <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-12">
                    <h3 class="maint-card-title maint-card-title--flush">
                        <i class="fas fa-cloud-upload-alt nh-c-emerald"></i>Off-Site Backup Storage
                    </h3>
                    <span class="badge maint-badge-chip <?= $rProv !== 'none' ? 'maint-badge-chip--emerald' : 'maint-badge-chip--primary' ?>">
                        <?= e($rProv !== 'none' ? strtoupper($rProv) : 'LOCAL ONLY') ?>
                    </span>
                </div>
                <?php if (!empty($lastRemoteUpload['synced_at'])): ?>
                <div class="maint-success-box nh-mb-12 nh-fs-12">
                    <i class="fas fa-check-circle nh-c-emerald"></i>
                    <strong>Last Off-Site Sync:</strong> <?= e(strtoupper((string)($lastRemoteUpload['provider'] ?? 'remote'))) ?> — <code><?= e((string)($lastRemoteUpload['file'] ?? '')) ?></code> (<?= e(formatDateTime((string)$lastRemoteUpload['synced_at'])) ?>)
                </div>
                <?php endif; ?>
                <p class="maint-copy-sm">
                    Mirror encrypted archives off-server to <strong>Amazon S3 / R2 / B2</strong>, <strong>SFTP</strong>, <strong>FTPS / FTP</strong>, <strong>Dropbox</strong>, or <strong>Google Drive</strong>. Credentials are encrypted with AES-256-GCM at rest.
                </p>
                <form id="remoteBackupConfigForm" action="<?= url('/admin/maintenance/backups/remote-settings') ?>" method="POST" class="nh-d-flex nh-flex-col nh-gap-12">
                    <?= csrf_field() ?>
                    <div>
                        <label for="remoteProviderSelect" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Destination Provider</label>
                        <select id="remoteProviderSelect" name="backup_remote_provider" data-csp-change="toggleRemoteProviderFields" class="maint-input">
                            <option value="none" <?= $rProv === 'none' ? 'selected' : '' ?>>Disabled (Local Storage Only)</option>
                            <option value="s3" <?= $rProv === 's3' ? 'selected' : '' ?>>S3-Compatible (AWS S3, Cloudflare R2, Backblaze B2)</option>
                            <option value="sftp" <?= $rProv === 'sftp' ? 'selected' : '' ?>>SFTP (SSH File Transfer Protocol<?= !empty($sftpSupported) ? ' — Supported' : '' ?>)</option>
                            <option value="ftp" <?= $rProv === 'ftp' ? 'selected' : '' ?>>FTP / FTPS (Explicit TLS Off-Site Server)</option>
                            <option value="dropbox" <?= $rProv === 'dropbox' ? 'selected' : '' ?>>Dropbox API (OAuth2 Refresh/Access Token)</option>
                            <option value="google_drive" <?= $rProv === 'google_drive' ? 'selected' : '' ?>>Google Drive API v3 (OAuth2 or Service Account)</option>
                        </select>
                    </div>

                    <div id="remoteFieldsS3" class="maint-remote-panel <?= $rProv === 's3' ? '' : 'maint-hidden' ?>">
                        <div class="maint-form-grid-2">
                            <div>
                                <label class="nh-fs-115 nh-fw-600 nh-c-sec">Endpoint URL (blank = AWS S3)</label>
                                <input type="url" name="backup_s3_endpoint" aria-label="S3 Endpoint URL" value="<?= e($rc['backup_s3_endpoint'] ?? '') ?>" placeholder="https://s3.us-east-1.amazonaws.com" class="maint-input">
                            </div>
                            <div>
                                <label class="nh-fs-115 nh-fw-600 nh-c-sec">Region</label>
                                <input type="text" name="backup_s3_region" aria-label="S3 Region" value="<?= e($rc['backup_s3_region'] ?? 'us-east-1') ?>" placeholder="us-east-1 or auto" class="maint-input">
                            </div>
                            <div>
                                <label class="nh-fs-115 nh-fw-600 nh-c-sec">Bucket Name</label>
                                <input type="text" name="backup_s3_bucket" aria-label="S3 Bucket Name" value="<?= e($rc['backup_s3_bucket'] ?? '') ?>" placeholder="nexhire-offsite-backups" class="maint-input">
                            </div>
                            <div>
                                <label class="nh-fs-115 nh-fw-600 nh-c-sec">Folder Prefix</label>
                                <input type="text" name="backup_s3_prefix" aria-label="S3 Object Key Prefix" value="<?= e($rc['backup_s3_prefix'] ?? 'nexhire-backups') ?>" class="maint-input">
                            </div>
                            <div>
                                <label class="nh-fs-115 nh-fw-600 nh-c-sec">Access Key ID</label>
                                <input type="text" name="backup_s3_access_key" aria-label="S3 Access Key ID" value="<?= e($rc['backup_s3_access_key'] ?? '') ?>" autocomplete="off" class="maint-input">
                            </div>
                            <div>
                                <label class="nh-fs-115 nh-fw-600 nh-c-sec">Secret Access Key</label>
                                <input type="password" name="backup_s3_secret_key" aria-label="S3 Secret Access Key" placeholder="<?= !empty($rc['has_backup_s3_secret_key']) ? '•••••••• (saved)' : 'Enter S3 secret key' ?>" autocomplete="new-password" class="maint-input">
                            </div>
                        </div>
                        <label class="maint-check-label">
                            <input type="checkbox" name="backup_s3_path_style" aria-label="Use path-style S3 endpoint" value="1" <?= (($rc['backup_s3_path_style'] ?? '0') === '1') ? 'checked' : '' ?>>
                            <span>Use Path-Style URLs (recommended for R2 / Backblaze B2 / MinIO)</span>
                        </label>
                    </div>

                    <div id="remoteFieldsFtp" class="maint-remote-panel <?= ($rProv === 'ftp' || $rProv === 'sftp') ? '' : 'maint-hidden' ?>">
                        <div class="maint-form-grid-2">
                            <div>
                                <label class="nh-fs-115 nh-fw-600 nh-c-sec">SFTP / FTP Host</label>
                                <input type="text" name="backup_ftp_host" aria-label="Remote FTP or SFTP host" value="<?= e($rc['backup_ftp_host'] ?? '') ?>" placeholder="backup.example.com" class="maint-input">
                            </div>
                            <div>
                                <label class="nh-fs-115 nh-fw-600 nh-c-sec">Port (22 SFTP / 21 FTP)</label>
                                <input type="number" name="backup_ftp_port" aria-label="Remote FTP or SFTP port" value="<?= e($rc['backup_ftp_port'] ?? ($rProv === 'sftp' ? '22' : '21')) ?>" min="1" max="65535" class="maint-input">
                            </div>
                            <div>
                                <label class="nh-fs-115 nh-fw-600 nh-c-sec">Username</label>
                                <input type="text" name="backup_ftp_username" aria-label="Remote FTP or SFTP username" value="<?= e($rc['backup_ftp_username'] ?? '') ?>" autocomplete="off" class="maint-input">
                            </div>
                            <div>
                                <label class="nh-fs-115 nh-fw-600 nh-c-sec">Password</label>
                                <input type="password" name="backup_ftp_password" aria-label="Remote FTP or SFTP password" placeholder="<?= !empty($rc['has_backup_ftp_password']) ? '•••••••• (saved)' : 'Enter FTP/SFTP password' ?>" autocomplete="new-password" class="maint-input">
                            </div>
                        </div>
                        <div>
                            <label class="nh-fs-115 nh-fw-600 nh-c-sec">Remote Folder Path</label>
                            <input type="text" name="backup_ftp_path" aria-label="Remote FTP or SFTP backup directory path" value="<?= e($rc['backup_ftp_path'] ?? 'nexhire-backups') ?>" class="maint-input">
                        </div>
                        <label id="remoteFtpTlsWrap" class="maint-check-label <?= $rProv === 'sftp' ? 'maint-hidden' : '' ?>">
                            <input type="checkbox" name="backup_ftp_tls" aria-label="Use explicit FTPS TLS encryption" value="1" <?= (($rc['backup_ftp_tls'] ?? '1') === '1') ? 'checked' : '' ?>>
                            <span>Enforce Explicit FTPS (TLS Encryption)</span>
                        </label>
                    </div>

                    <div id="remoteFieldsDropbox" class="maint-remote-panel <?= $rProv === 'dropbox' ? '' : 'maint-hidden' ?>">
                        <div class="maint-form-grid-2">
                            <div>
                                <label for="backup_dropbox_folder" class="nh-fs-115 nh-fw-600 nh-c-sec">Target Folder</label>
                                <input type="text" id="backup_dropbox_folder" name="backup_dropbox_folder" value="<?= e($rc['backup_dropbox_folder'] ?? '/NexHireBackups') ?>" class="maint-input">
                            </div>
                            <div>
                                <label for="backup_dropbox_access_token" class="nh-fs-115 nh-fw-600 nh-c-sec">Access Token (or use Refresh Token below)</label>
                                <input type="password" id="backup_dropbox_access_token" name="backup_dropbox_access_token" placeholder="<?= !empty($rc['has_backup_dropbox_access_token']) ? '•••••••• (saved)' : 'Optional short-lived token' ?>" autocomplete="new-password" class="maint-input">
                            </div>
                            <div>
                                <label for="backup_dropbox_app_key" class="nh-fs-115 nh-fw-600 nh-c-sec">App Key (for Auto-Refresh)</label>
                                <input type="text" id="backup_dropbox_app_key" name="backup_dropbox_app_key" value="<?= e($rc['backup_dropbox_app_key'] ?? '') ?>" class="maint-input">
                            </div>
                            <div>
                                <label for="backup_dropbox_app_secret" class="nh-fs-115 nh-fw-600 nh-c-sec">App Secret</label>
                                <input type="password" id="backup_dropbox_app_secret" name="backup_dropbox_app_secret" placeholder="<?= !empty($rc['has_backup_dropbox_app_secret']) ? '•••••••• (saved)' : 'App secret' ?>" autocomplete="new-password" class="maint-input">
                            </div>
                        </div>
                        <div>
                            <label for="backup_dropbox_refresh_token" class="nh-fs-115 nh-fw-600 nh-c-sec">OAuth2 Refresh Token</label>
                            <input type="password" id="backup_dropbox_refresh_token" name="backup_dropbox_refresh_token" placeholder="<?= !empty($rc['has_backup_dropbox_refresh_token']) ? '•••••••• (saved)' : 'Long-lived refresh token' ?>" autocomplete="new-password" class="maint-input">
                        </div>
                    </div>

                    <div id="remoteFieldsGdrive" class="maint-remote-panel <?= $rProv === 'google_drive' ? '' : 'maint-hidden' ?>">
                        <div class="maint-form-grid-2">
                            <div>
                                <label for="backup_gdrive_folder_id" class="nh-fs-115 nh-fw-600 nh-c-sec">Drive Folder ID</label>
                                <input type="text" id="backup_gdrive_folder_id" name="backup_gdrive_folder_id" value="<?= e($rc['backup_gdrive_folder_id'] ?? '') ?>" placeholder="Google Drive folder ID" class="maint-input">
                            </div>
                            <div>
                                <label for="backup_gdrive_client_id" class="nh-fs-115 nh-fw-600 nh-c-sec">OAuth Client ID</label>
                                <input type="text" id="backup_gdrive_client_id" name="backup_gdrive_client_id" value="<?= e($rc['backup_gdrive_client_id'] ?? '') ?>" class="maint-input">
                            </div>
                            <div>
                                <label for="backup_gdrive_client_secret" class="nh-fs-115 nh-fw-600 nh-c-sec">OAuth Client Secret</label>
                                <input type="password" id="backup_gdrive_client_secret" name="backup_gdrive_client_secret" placeholder="<?= !empty($rc['has_backup_gdrive_client_secret']) ? '•••••••• (saved)' : 'Client secret' ?>" autocomplete="new-password" class="maint-input">
                            </div>
                            <div>
                                <label for="backup_gdrive_refresh_token" class="nh-fs-115 nh-fw-600 nh-c-sec">OAuth Refresh Token</label>
                                <input type="password" id="backup_gdrive_refresh_token" name="backup_gdrive_refresh_token" placeholder="<?= !empty($rc['has_backup_gdrive_refresh_token']) ? '•••••••• (saved)' : 'Refresh token' ?>" autocomplete="new-password" class="maint-input">
                            </div>
                        </div>
                        <div>
                            <label for="backup_gdrive_service_account_json" class="nh-fs-115 nh-fw-600 nh-c-sec">OR Service Account JSON (Encrypted at Rest)</label>
                            <textarea id="backup_gdrive_service_account_json" name="backup_gdrive_service_account_json" rows="2" placeholder="<?= !empty($rc['has_backup_gdrive_service_account_json']) ? 'Service Account JSON saved encrypted (leave blank to keep)' : 'Paste Google Service Account JSON (optional alternative to OAuth)' ?>" class="maint-input nh-ff-mono nh-fs-12"></textarea>
                        </div>
                    </div>

                    <label class="maint-check-label">
                        <input type="checkbox" name="backup_remote_auto_upload" value="1" <?= (($rc['backup_remote_auto_upload'] ?? '0') === '1') ? 'checked' : '' ?>>
                        <span>Automatically push all new scheduled &amp; manual backups off-site</span>
                    </label>

                    <div id="remoteTestResultBox" class="maint-info-box maint-hidden" aria-live="polite"></div>

                    <div class="nh-d-flex nh-gap-10 nh-flex-wrap">
                        <button type="button" id="testRemoteBackupBtn" data-csp-click="testRemoteBackupConnection" class="btn btn-sm btn-outline nh-br-8">
                            <i class="fas fa-plug"></i> Test Connection
                        </button>
                        <button type="submit" class="btn btn-sm btn-primary nh-br-8">
                            <i class="fas fa-save"></i> Save Off-Site Settings
                        </button>
                    </div>
                </form>
            </div>

            <!-- Scheduled Backups, Retention & Report Card -->
            <?php
                $sc = $scheduleConfig ?? ['frequency' => 'daily', 'backup_type' => 'database', 'retention' => 10, 'notify_email' => ''];
                $scFreq = (string)($sc['frequency'] ?? 'daily');
                $scType = (string)($sc['backup_type'] ?? 'database');
                $scRetention = (int)($sc['retention'] ?? 10);
                $scEmail = (string)($sc['notify_email'] ?? '');
            ?>
            <div class="maint-card">
                <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-12">
                    <h3 class="maint-card-title maint-card-title--flush">
                        <i class="fas fa-clock nh-c-emerald"></i>Scheduled Backups &amp; Retention
                    </h3>
                    <span class="badge maint-badge-chip maint-badge-chip--emerald">
                        Keep Last <?= (int)$scRetention ?> (Safety Protected)
                    </span>
                </div>
                <p class="maint-copy-sm nh-mb-12">
                    Configure automated schedule frequency, retention count (safety snapshots are never deleted), and email status reports via existing cron scripts.
                </p>

                <form action="<?= url('/admin/maintenance/backups/save-schedule') ?>" method="POST" class="nh-d-flex nh-flex-col nh-gap-12 nh-mb-14">
                    <?= csrf_field() ?>
                    <div class="maint-form-grid-3">
                        <div>
                            <label class="nh-fs-115 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Schedule</label>
                            <select name="backup_schedule_frequency" aria-label="Scheduled backup frequency" class="maint-input">
                                <option value="disabled" <?= $scFreq === 'disabled' ? 'selected' : '' ?>>Disabled</option>
                                <option value="daily" <?= $scFreq === 'daily' ? 'selected' : '' ?>>Daily (24h)</option>
                                <option value="weekly" <?= $scFreq === 'weekly' ? 'selected' : '' ?>>Weekly (7d)</option>
                            </select>
                        </div>
                        <div>
                            <label class="nh-fs-115 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Scheduled Type</label>
                            <select name="backup_schedule_type" aria-label="Scheduled backup type" class="maint-input">
                                <option value="database" <?= $scType === 'database' ? 'selected' : '' ?>>Database Only</option>
                                <option value="files" <?= $scType === 'files' ? 'selected' : '' ?>>Uploads Only</option>
                                <option value="full" <?= $scType === 'full' ? 'selected' : '' ?>>Full Site</option>
                            </select>
                        </div>
                        <div>
                            <label for="backup_retention_limit" class="nh-fs-115 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Retention (Keep Last N)</label>
                            <input type="number" id="backup_retention_limit" name="backup_retention_limit" value="<?= (int)$scRetention ?>" min="1" max="100" required class="maint-input">
                        </div>
                    </div>
                    <div class="nh-d-flex nh-gap-10 nh-flex-wrap nh-ai-end">
                        <div class="nh-flex-1 nh-min-w-0">
                            <label for="backup_notify_email" class="nh-fs-115 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Backup Status Report Email</label>
                            <input type="email" id="backup_notify_email" name="backup_notify_email" value="<?= e($scEmail) ?>" placeholder="ops@yourdomain.com" class="maint-input">
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary nh-br-8">Save Schedule</button>
                    </div>
                </form>

                <?php
                    $cronPhpPath = defined('PHP_BINDIR') ? PHP_BINDIR . '/php' : 'php';
                    $cronScriptPath = (defined('ROOT_PATH') ? ROOT_PATH : realpath(dirname(__DIR__, 2))) . '/bin/cron_backup.php';
                    $cronPrefix = ($scFreq === 'weekly') ? '0 2 * * 0' : '0 2 * * *';
                    $cronCmd = "{$cronPrefix} {$cronPhpPath} {$cronScriptPath} --type={$scType} --encrypt --retention={$scRetention} >> /dev/null 2>&1";
                ?>
                <div class="nh-bg-sec nh-b-border nh-br-8 nh-p-12 nh-pos-rel">
                    <code class="maint-cron-cmd" id="cronCommandText"><?= e($cronCmd) ?></code>
                    <div class="nh-mt-10 nh-d-flex nh-jc-end">
                        <button type="button" class="btn btn-sm maint-btn-copy-cron" data-csp-click="copyCronCmd">
                            <i class="fas fa-copy"></i> Copy Cron Command
                        </button>
                    </div>
                </div>
            </div>

            <!-- Upload Archive / Import Site Package Card -->
            <div class="maint-card">
                <h3 class="maint-card-title maint-card-title--sm-mb">
                    <i class="fas fa-upload nh-c-blue"></i>Import Site Package / Upload Archive
                </h3>
                <p class="maint-copy-sm">
                    Upload an existing <code>.zip</code>, <code>.zip.enc</code> (Site Package), <code>.sql.gz</code>, or <code>.sql</code> archive. Validates manifest and per-file SHA-256 checksums before saving.
                </p>
                <form action="<?= url('/admin/maintenance/backups/upload') ?>" method="POST" enctype="multipart/form-data" class="nh-d-flex nh-flex-col nh-gap-10">
                    <?= csrf_field() ?>
                    <div class="nh-d-flex nh-gap-10 nh-flex-wrap nh-ai-center">
                        <input type="file" name="backup_archive" aria-label="Backup or site package file" accept=".zip,.zip.enc,.sql,.gz" required class="maint-file-bare">
                        <button type="submit" class="btn btn-sm maint-btn-upload-blue">
                            <i class="fas fa-cloud-upload-alt"></i> Import &amp; Verify
                        </button>
                    </div>
                    <div>
                        <input type="password" name="backup_passphrase" aria-label="Optional passphrase for encrypted archive" autocomplete="off" placeholder="Optional passphrase if importing encrypted NXHBKP2 Site Package" class="maint-input">
                    </div>
                </form>
            </div>

            <!-- Available Backups List -->
            <div class="maint-card">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16">
                    <h3 class="maint-card-title maint-card-title--flush">
                        <i class="fas fa-archive nh-c-green"></i>Available Backups (<?= count($backups) ?>)
                    </h3>
                    <span class="nh-fs-12 nh-c-muted">Retention: <?= (int)$scRetention ?> (Safety protected)</span>
                </div>

                <?php if (empty($backups)): ?>
                    <p class="nh-c-muted nh-fs-145 nh-ta-center nh-p-24">
                        <i class="fas fa-inbox nh-fs-2r nh-d-block nh-mb-10"></i>
                        No backups found. Create or upload one above.
                    </p>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-12">
                        <?php foreach ($backups as $backup): ?>
                            <div class="nh-d-flex nh-ai-center nh-jc-between nh-p-14-16 nh-bg-sec nh-br-8 nh-b-border nh-flex-wrap nh-gap-12">
                                <div class="nh-flex-1 nh-min-w-0">
                                    <div class="nh-fw-600 nh-fs-145 nh-c-text nh-mb-4">
                                        <i class="fas <?= $backup['is_zip'] ? 'fa-file-zipper nh-c-primary' : 'fa-file-code nh-c-green' ?> nh-mr-6"></i>
                                        <?= e($backup['file']) ?>
                                    </div>
                                    <div class="nh-fs-13 nh-c-muted nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
                                        <span><?= e($backup['date']) ?></span>
                                        <span>•</span>
                                        <span><?= e($backup['size_human']) ?></span>
                                        <span>•</span>
                                        <span class="badge maint-badge-chip <?= $backup['is_zip'] ? 'maint-badge-chip--primary' : 'maint-badge-chip--green' ?>">
                                            <?= e(strtoupper($backup['type'] ?? $backup['format'])) ?>
                                        </span>
                                        <?php if (!empty($backup['encrypted'])): ?>
                                            <span class="badge maint-badge-chip maint-badge-chip--emerald"><?= ($backup['encryption_mode'] ?? '') === 'passphrase' ? 'AES-256-GCM (PASSPHRASE)' : 'AES-256-GCM' ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($backup['is_safety'])): ?>
                                            <span class="badge maint-badge-chip maint-badge-chip--primary">SAFETY SNAPSHOT</span>
                                        <?php endif; ?>
                                         <?php if (!empty($backup['manifest']['total_tables'])): ?>
                                             <span>•</span>
                                             <span><?= (int)$backup['manifest']['total_tables'] ?> tables (<?= number_format($backup['manifest']['total_rows'] ?? 0) ?> rows)</span>
                                         <?php elseif (!empty($backup['manifest']['total_files'])): ?>
                                             <span>•</span>
                                             <span><?= (int)$backup['manifest']['total_files'] ?> files<?php if (!empty($backup['manifest']['private_files'])): ?> (<?= (int)$backup['manifest']['private_files'] ?> private)<?php endif; ?></span>
                                         <?php endif; ?>
                                         <?php $syncEntry = ($remoteSyncMap ?? [])[$backup['file']] ?? null; ?>
                                         <?php if (is_array($syncEntry) && !empty($syncEntry['success'])): ?>
                                             <span class="badge maint-badge-chip maint-badge-chip--emerald" title="<?= e((string)($syncEntry['remote_target'] ?? '')) ?>">Off-Site: <?= e(strtoupper((string)$syncEntry['provider'])) ?></span>
                                         <?php endif; ?>
                                     </div>
                                 </div>
                                 <div class="nh-d-flex nh-gap-6 nh-ai-center nh-flex-wrap">
                                     <?php if (($rProv ?? 'none') !== 'none'): ?>
                                     <form action="<?= url('/admin/maintenance/backups/push-remote') ?>" method="POST" class="nh-m-0">
                                         <?= csrf_field() ?>
                                         <input type="hidden" name="backup_file" value="<?= e($backup['file']) ?>">
                                         <button type="submit" class="btn btn-sm maint-backup-action maint-backup-action--remote" title="Upload copy to configured off-site storage">
                                             <i class="fas fa-cloud-upload-alt"></i> Off-Site
                                         </button>
                                     </form>
                                     <?php endif; ?>
                                     <!-- Inspect Button -->
                                    <button type="button" class="btn btn-sm maint-backup-action maint-backup-action--inspect" data-csp-click="openInspectModal" data-csp-arg0="<?= e($backup['file']) ?>" title="Inspect Manifest &amp; Checksum">
                                        <i class="fas fa-info-circle"></i> Inspect
                                    </button>

                                    <!-- Signed Download Button (Requires Password + 2FA) -->
                                    <button type="button" class="btn btn-sm maint-backup-action maint-backup-action--download" data-csp-click="openDownloadAuthModal" data-csp-arg0="<?= e($backup['file']) ?>" title="Verify Password &amp; 2FA to generate signed download URL">
                                        <i class="fas fa-download"></i> Download
                                    </button>

                                    <!-- Restore Trigger Button -->
                                    <button type="button" class="btn btn-sm maint-backup-action maint-backup-action--restore" data-csp-click="openRestoreModal" data-csp-arg0="<?= e($backup['file']) ?>" title="Restore Database with Mode Selection">
                                        <i class="fas fa-history"></i> Restore
                                    </button>

                                    <!-- Delete Button -->
                                    <form action="<?= url('/admin/maintenance/delete-backup') ?>" method="POST" data-confirm="Permanently delete backup <?= e($backup['file']) ?>?" class="nh-m-0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="backup_file" value="<?= e($backup['file']) ?>">
                                        <button type="submit" class="btn btn-sm maint-backup-action maint-backup-action--delete" aria-label="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right Column: URL Migration + Version History + Update History -->
        <div class="nh-d-flex nh-flex-col nh-gap-30">

            <!-- Domain / URL Search & Replace Tool -->
            <div class="maint-card">
                <h3 class="maint-card-title maint-card-title--sm-mb">
                    <i class="fas fa-exchange-alt nh-c-primary"></i>Domain / URL Migration (Search &amp; Replace)
                </h3>
                <p class="maint-copy-sm">
                    Replace old site URLs (e.g. moving from <code>http://localhost:8000</code> to your live domain) safely across plaintext columns, JSON configs, and serialized data without touching encrypted fields. Takes an automatic pre-change safety snapshot first.
                </p>
                <form id="urlMigrateForm" action="<?= url('/admin/maintenance/backups/url-migrate') ?>" method="POST" class="nh-d-flex nh-flex-col nh-gap-12">
                    <?= csrf_field() ?>
                    <div class="maint-form-grid-2">
                        <div>
                            <label for="urlSourceInput" class="nh-fs-115 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Old / Source URL</label>
                            <input id="urlSourceInput" type="url" name="source_url" placeholder="http://localhost:8000" required class="maint-input">
                        </div>
                        <div>
                            <label for="urlTargetInput" class="nh-fs-115 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">New / Live URL</label>
                            <input id="urlTargetInput" type="url" name="target_url" value="<?= e($currentBaseUrl ?? '') ?>" placeholder="https://yourdomain.com" required class="maint-input">
                        </div>
                    </div>
                    <div id="urlMigratePreviewBox" class="maint-info-box maint-hidden" aria-live="polite"></div>
                    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
                        <button type="button" id="urlDryRunBtn" data-csp-click="previewUrlMigration" class="btn btn-sm btn-outline nh-br-8">
                            <i class="fas fa-search"></i> Dry-Run Preview
                        </button>
                        <input type="text" name="confirm_text" id="urlMigrateConfirmInput" data-csp-input="checkUrlMigrateConfirm" placeholder="Type REPLACE" aria-label="Type REPLACE to confirm URL migration" autocomplete="off" class="maint-confirm-input maint-confirm-input--amber">
                        <button type="submit" id="urlMigrateSubmitBtn" class="btn btn-sm btn-accent maint-btn-confirm" disabled>
                            <i class="fas fa-check-double"></i> Run URL Replace
                        </button>
                    </div>
                </form>
            </div>

            <!-- Version History -->
            <div class="maint-card">
                <h3 class="maint-card-title">
                    <i class="fas fa-tags nh-c-indigo"></i>Version History
                </h3>
                <div class="nh-d-flex nh-flex-col nh-gap-16">
                    <?php foreach ($versionHistory as $i => $ver): ?>
                        <div class="maint-ver-card <?= $i === 0 ? 'maint-ver-card--current' : '' ?>">
                            <div class="nh-fw-700 nh-fs-15 nh-c-text nh-mb-6">
                                v<?= e($ver['version']) ?>
                                <?php if ($i === 0): ?>
                                    <span class="maint-ver-badge">CURRENT</span>
                                <?php endif; ?>
                            </div>
                            <div class="nh-fs-13 nh-c-sec nh-lh-16 nh-ws-preline"><?= e($ver['changelog']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Update History -->
            <?php if (!empty($updateHistory)): ?>
            <div class="maint-card">
                <h3 class="maint-card-title">
                    <i class="fas fa-clock nh-c-amber"></i>Update History
                </h3>
                <div class="nh-ovx-auto">
                    <table class="maint-table">
                        <thead>
                            <tr class="nh-bb-border">
                                <th scope="col" class="nh-ta-left nh-p-10-8 nh-c-muted nh-fw-600">Transition</th>
                                <th scope="col" class="nh-ta-left nh-p-10-8 nh-c-muted nh-fw-600">Who</th>
                                <th scope="col" class="nh-ta-left nh-p-10-8 nh-c-muted nh-fw-600">Date</th>
                                <th scope="col" class="nh-ta-left nh-p-10-8 nh-c-muted nh-fw-600">Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($updateHistory as $upd): ?>
                            <?php
                                $rawStatus = strtolower((string)($upd['result'] ?? $upd['status'] ?? 'success'));
                                $pillMod = ($rawStatus === 'success') ? 'ok' : (($rawStatus === 'rolled_back') ? 'rb' : 'err');
                                $fromV = trim((string)($upd['from_version'] ?? ''));
                                $toV = trim((string)($upd['to_version'] ?? $upd['version'] ?? 'N/A'));
                            ?>
                            <tr class="nh-bb-border">
                                <td class="nh-p-10-8 nh-fw-600 nh-c-text">
                                    <?= $fromV !== '' ? ('v' . e($fromV) . ' &rarr; ') : '' ?>v<?= e($toV) ?>
                                    <?php if (!empty($upd['error_log'])): ?>
                                        <span class="nh-d-block nh-fs-115 nh-c-red nh-fw-400"><?= e(mb_substr((string)$upd['error_log'], 0, 120)) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="nh-p-10-8 nh-c-sec nh-fs-12"><?= e($upd['admin_email'] ?? 'admin') ?></td>
                                <td class="nh-p-10-8 nh-c-sec nh-fs-12"><?= e($upd['updated_at'] ?? '') ?></td>
                                <td class="nh-p-10-8">
                                    <span class="maint-upd-pill maint-upd-pill--<?= e($pillMod) ?>">
                                        <?= e(strtoupper($rawStatus)) ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- RESTORE BACKUP MODAL (Replace vs Merge Mode with Auto Safety Snapshot)  -->
<!-- ======================================================================= -->
<div id="restoreBackupModal" class="modal-overlay maint-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="restoreBackupModalTitle" aria-hidden="true">
    <div class="modal-card maint-modal-card">
        <!-- Header -->
        <div class="maint-modal-head">
            <div class="nh-d-flex nh-ai-center nh-gap-10">
                <div class="maint-stat-icon-sm maint-stat-icon-sm--amber">
                    <i class="fas fa-history" aria-hidden="true"></i>
                </div>
                <div>
                    <h3 id="restoreBackupModalTitle" class="nh-m-0 nh-ff-heading nh-fs-18 nh-fw-700 nh-c-text">Restore Database</h3>
                    <span class="nh-fs-12 nh-c-muted">Choose restoration strategy</span>
                </div>
            </div>
            <button type="button" class="modal-close-btn maint-modal-close nh-modal-close-44" data-csp-click="closeRestoreModal" aria-label="Close modal">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>

        <!-- Form Body -->
        <form action="<?= url('/admin/maintenance/backups/restore') ?>" method="POST" id="restoreBackupForm" class="nh-m-0 nh-ovy-auto nh-flex-1">
            <?= csrf_field() ?>
            <input type="hidden" name="backup_file" id="modalRestoreFilename" value="">

            <div class="nh-p-24 nh-d-flex nh-flex-col nh-gap-18">
                <!-- Selected Target File -->
                <div class="nh-bg-sec nh-b-border nh-br-10 nh-p-12-16">
                    <span class="nh-fs-11 nh-fw-700 nh-tt-upper nh-c-muted nh-d-block nh-mb-4">Target Backup File</span>
                    <strong id="modalRestoreFileDisplay" class="nh-fs-135 nh-c-text"></strong>
                </div>

                <!-- Restore Mode Selector -->
                <div>
                    <label class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-8">Restoration Mode</label>
                    
                    <div class="nh-d-flex nh-flex-col nh-gap-10">
                        <!-- Replace Mode Option -->
                        <label class="nh-d-flex nh-gap-12 nh-p-12-14 nh-b-border-15 nh-br-10 nh-cur-pointer nh-bg-card nh-tr-all-200e">
                            <input type="radio" name="restore_mode" value="replace" checked class="nh-mt-3">
                            <div>
                                <strong class="nh-fs-135 nh-c-text nh-d-block">Replace Mode (Complete Overwrite)</strong>
                                <span class="nh-fs-12 nh-c-sec nh-lh-14">Drops and recreates existing tables. Restores the exact database state captured at backup time.</span>
                            </div>
                        </label>

                        <!-- Merge Mode Option -->
                        <label class="nh-d-flex nh-gap-12 nh-p-12-14 nh-b-border-15 nh-br-10 nh-cur-pointer nh-bg-card nh-tr-all-200e">
                            <input type="radio" name="restore_mode" value="merge" class="nh-mt-3" data-csp-change="toggleMergeOptions">
                            <div class="nh-flex-1">
                                <strong class="nh-fs-135 nh-c-text nh-d-block">Merge Mode (Preserve &amp; Upsert)</strong>
                                <span class="nh-fs-12 nh-c-sec nh-lh-14 nh-d-block nh-mb-6">Does NOT drop tables. Adds missing records with smart relational ID remapping (0 duplicate guarantee).</span>
                                <div id="mergeOptionsBox" class="maint-merge-opts">
                                    <label class="nh-d-flex nh-gap-8 nh-ai-center nh-fs-12 nh-c-text nh-cur-pointer">
                                        <input type="checkbox" name="overwrite_older" value="1">
                                        <span>Overwrite older live records if backup has updated data</span>
                                    </label>
                                </div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Restore Scope Selector -->
                <div>
                    <label for="modalRestoreScopeSelect" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">What to Restore</label>
                    <select id="modalRestoreScopeSelect" name="restore_scope" class="maint-input">
                        <option value="all" selected>Database + Uploads (Public &amp; Writable Private)</option>
                        <option value="database">Database Only (Keep live upload files untouched)</option>
                        <option value="uploads">Uploads Only (Public &amp; Writable Private files; keep live DB)</option>
                    </select>
                </div>

                <!-- Passphrase Input for Encrypted Site Packages -->
                <div id="modalRestorePassphraseWrap" class="maint-hidden">
                    <label for="modalRestorePassphrase" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Archive Encryption Passphrase (Required for NXHBKP2)</label>
                    <div class="nh-d-flex nh-gap-8">
                        <input id="modalRestorePassphrase" type="password" name="backup_passphrase" autocomplete="off" placeholder="Enter passphrase to unlock preview &amp; restore" class="maint-input nh-flex-1">
                        <button type="button" class="btn btn-sm btn-outline nh-br-8" data-csp-click="reinspectBackupWithPassphrase">Unlock Preview</button>
                    </div>
                </div>

                <!-- Live DB vs Backup Comparison Preview -->
                <div id="restorePreviewBox" class="nh-b-border nh-br-10 nh-p-14 nh-bg-sec">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                        <strong class="nh-fs-125 nh-c-text">Dry-Run Verification &amp; Compatibility Preview</strong>
                        <span id="restorePreviewSpinner" class="nh-fs-11 nh-c-muted"><i class="fas fa-circle-notch fa-spin"></i> Checking live state...</span>
                    </div>
                    <div id="restoreComparisonContent" class="nh-fs-12 nh-c-sec nh-lh-15"></div>
                </div>

                <!-- Optional URL Rewrite During Restore -->
                <div class="maint-enc-box">
                    <label class="maint-check-label">
                        <input type="checkbox" name="migrate_urls" id="modalRestoreMigrateUrls" value="1" class="nh-mt-2">
                        <div>
                            <strong>Rewrite backup URLs to match this server</strong>
                            <span class="nh-d-block nh-fs-115 nh-c-emerald nh-mt-2">Useful when restoring a localhost or staging backup onto a live Hostinger domain.</span>
                        </div>
                    </label>
                    <div class="maint-form-grid-2 nh-mt-10">
                        <input type="url" name="source_url" id="modalRestoreSourceUrl" placeholder="Backup Source URL (e.g. http://localhost:8000)" class="maint-input">
                        <input type="url" name="target_url" id="modalRestoreTargetUrl" value="<?= e($currentBaseUrl ?? '') ?>" placeholder="Live Target URL" class="maint-input">
                    </div>
                </div>

                <!-- Auto-Rollback Guarantee Notice -->
                <div class="maint-success-box nh-d-flex nh-gap-10 nh-ai-start">
                    <i class="fas fa-shield-alt nh-c-green nh-fs-16 nh-mt-2"></i>
                    <div>
                        <strong class="nh-c-text nh-d-block nh-mb-2">Automated Safety Snapshot &amp; Rollback Active</strong>
                        A pre-restore safety snapshot will be taken immediately before restore executes. If any error occurs, the system will automatically revert to its exact prior state.
                    </div>
                </div>

                <!-- Super-Admin Re-Authentication (Mandatory Password + 2FA) -->
                <div class="maint-form-grid-2">
                    <div>
                        <label for="modalRestorePassword" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Re-enter Super-Admin Password</label>
                        <input id="modalRestorePassword" type="password" name="current_password" required autocomplete="current-password" placeholder="Current password" class="maint-input">
                    </div>
                    <div>
                        <label for="modalRestoreTwoFactor" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">2FA Code (6 digits)</label>
                        <input id="modalRestoreTwoFactor" type="text" name="two_factor_code" required pattern="[0-9]{6}" maxlength="6" inputmode="numeric" placeholder="123456" class="maint-input">
                    </div>
                </div>

                <!-- Mandatory Confirmation Input -->
                <div class="maint-danger-box">
                    <label for="modalRestoreConfirmText" class="nh-d-block nh-fs-125 nh-fw-700 nh-c-red nh-mb-6">
                        To confirm this restore operation, type <span class="nh-ff-mono nh-p-2-6 nh-br-4">RESTORE</span> below:
                    </label>
                    <input type="text" name="confirm_text" id="modalRestoreConfirmText" data-csp-input="checkRestoreConfirmation" placeholder="Type RESTORE in capital letters" autocomplete="off" required class="maint-confirm-input maint-confirm-input--restore">
                </div>

                <div id="chunkedRestoreProgressBox" class="maint-progress-box maint-hidden" aria-live="polite">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-125 nh-fw-600 nh-c-text">
                        <span id="chunkedRestoreStatusText">Preparing chunked restore...</span>
                        <span id="chunkedRestorePercentText">0%</span>
                    </div>
                    <div class="maint-progress-track">
                        <div id="chunkedRestoreFill" class="maint-progress-fill"></div>
                    </div>
                </div>
            </div>

            <!-- Footer Actions -->
            <div class="maint-modal-foot">
                <button type="button" class="btn btn-sm btn-outline nh-br-8" data-csp-click="closeRestoreModal">Cancel</button>
                <button type="submit" id="modalRestoreSubmitBtn" class="btn btn-sm maint-btn-restore-disabled" disabled>
                    <i class="fas fa-check-circle"></i> Start Chunked Restore
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ======================================================================= -->
<!-- INSPECT BACKUP MODAL (Manifest & SHA-256 Checksum Inspection)           -->
<!-- ======================================================================= -->
<div id="inspectBackupModal" class="modal-overlay maint-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="inspectBackupModalTitle" aria-hidden="true">
    <div class="modal-card maint-modal-card maint-modal-card--lg">
        <!-- Header -->
        <div class="maint-modal-head">
            <div class="nh-d-flex nh-ai-center nh-gap-10">
                <div class="maint-stat-icon-sm maint-stat-icon-sm--primary">
                    <i class="fas fa-search-plus" aria-hidden="true"></i>
                </div>
                <div>
                    <h3 id="inspectBackupModalTitle" class="nh-m-0 nh-ff-heading nh-fs-18 nh-fw-700 nh-c-text">Backup Integrity Inspection</h3>
                    <span class="nh-fs-12 nh-c-muted" id="inspectModalFilename">Loading...</span>
                </div>
            </div>
            <button type="button" class="modal-close-btn maint-modal-close nh-modal-close-44" data-csp-click="closeInspectModal" aria-label="Close modal">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>

        <!-- Body -->
        <div id="inspectModalBody" class="nh-p-24 nh-ovy-auto nh-flex-1">
            <div id="inspectSpinner" class="nh-ta-center nh-p-32 nh-c-muted">
                <i class="fas fa-circle-notch fa-spin nh-fs-2r nh-c-primary nh-mb-12"></i>
                <p class="nh-m-0 nh-fs-14">Inspecting archive integrity and verifying SHA-256 hash...</p>
            </div>
            <div id="inspectContent" class="maint-hidden"></div>
        </div>

        <!-- Footer -->
        <div class="maint-modal-foot">
            <button type="button" class="btn btn-sm btn-outline nh-br-8" data-csp-click="closeInspectModal">Close</button>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- SIGNED BACKUP DOWNLOAD MODAL (Password + 2FA -> 120s Signed URL)        -->
<!-- ======================================================================= -->
<div id="downloadAuthModal" class="modal-overlay maint-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="downloadAuthModalTitle" aria-hidden="true">
    <div class="modal-card maint-modal-card maint-modal-card--rb">
        <div class="maint-modal-head maint-modal-head--compact">
            <h3 id="downloadAuthModalTitle" class="nh-m-0 nh-fs-17 nh-fw-700 nh-c-text"><i class="fas fa-lock nh-c-emerald" aria-hidden="true"></i> Authorize Secure Download</h3>
            <button type="button" class="modal-close-btn maint-modal-close nh-modal-close-44" data-csp-click="closeDownloadAuthModal" aria-label="Close">&times;</button>
        </div>
        <form id="downloadAuthForm" action="<?= url('/admin/maintenance/backups/request-download') ?>" method="POST" class="nh-p-20 nh-d-flex nh-flex-col nh-gap-14">
            <?= csrf_field() ?>
            <input type="hidden" name="backup_file" id="downloadAuthFilenameInput" value="">
            <div class="nh-bg-sec nh-b-border nh-br-8 nh-p-10-14 nh-fs-13">
                Archive: <strong id="downloadAuthFileDisplay"></strong>
                <div class="nh-fs-115 nh-c-muted nh-mt-4">Generates a single-use HMAC-signed download URL expiring in 120 seconds.</div>
            </div>
            <div>
                <label for="downloadAuthPassword" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Re-enter Super-Admin Password</label>
                <input id="downloadAuthPassword" type="password" name="current_password" required autocomplete="current-password" class="maint-input">
            </div>
            <div>
                <label for="downloadAuthTwoFactor" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">2FA Authenticator Code (6 digits)</label>
                <input id="downloadAuthTwoFactor" type="text" name="two_factor_code" required pattern="[0-9]{6}" maxlength="6" inputmode="numeric" placeholder="123456" class="maint-input">
            </div>
            <div id="downloadAuthErrorBox" class="maint-info-box maint-hidden" style="color:#b91c1c;"></div>
            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-4">
                <button type="button" class="btn btn-sm btn-outline" data-csp-click="closeDownloadAuthModal">Cancel</button>
                <button type="submit" id="downloadAuthSubmitBtn" class="btn btn-sm btn-primary">Verify &amp; Download</button>
            </div>
        </form>
    </div>
</div>

<?php if (!empty($rollbackableUpdate)): ?>
<div id="rollbackLastUpdateModal" class="modal-overlay maint-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="rollbackLastUpdateModalTitle" aria-hidden="true">
    <div class="modal-card maint-modal-card maint-modal-card--rb">
        <div class="maint-modal-head maint-modal-head--compact">
            <h3 id="rollbackLastUpdateModalTitle" class="nh-m-0 nh-fs-17 nh-fw-700 nh-c-text"><i class="fas fa-undo-alt nh-c-amber" aria-hidden="true"></i> Confirm Update Rollback</h3>
            <button type="button" class="modal-close-btn maint-modal-close nh-modal-close-44" data-csp-click="closeRollbackLastModal" aria-label="Close">&times;</button>
        </div>
        <form action="<?= url('/admin/updates/rollback-last') ?>" method="POST" id="rollbackLastUpdateForm" class="nh-p-20 nh-d-flex nh-flex-col nh-gap-14">
            <?= csrf_field() ?>
            <p class="nh-m-0 nh-fs-135 nh-c-sec">
                This restores replaced files, removes files added in <strong>v<?= e($rollbackableUpdate['to_version'] ?? $rollbackableUpdate['version']) ?></strong>, and restores the pre-update database snapshot back to <strong>v<?= e($rollbackableUpdate['from_version'] ?: '?') ?></strong>.
            </p>
            <div>
                <label for="rollbackCurrentPassword" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">Re-enter Super-Admin Password</label>
                <input id="rollbackCurrentPassword" type="password" name="current_password" required autocomplete="current-password" class="nh-w-100 nh-p-10-14 nh-b-border nh-br-8 nh-bg-sec nh-c-text">
            </div>
            <div>
                <label for="rollbackTwoFactorCode" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-4">2FA Authenticator Code (6 digits)</label>
                <input id="rollbackTwoFactorCode" type="text" name="two_factor_code" required pattern="[0-9]{6}" maxlength="6" inputmode="numeric" class="nh-w-100 nh-p-10-14 nh-b-border nh-br-8 nh-bg-sec nh-c-text">
            </div>
            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-4">
                <button type="button" class="btn btn-sm btn-outline" data-csp-click="closeRollbackLastModal">Cancel</button>
                <button type="submit" id="rollbackLastUpdateSubmitBtn" class="btn btn-sm maint-btn-amber-solid">Execute Rollback</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script nonce="<?= cspNonce() ?>">
(function () {
'use strict';

function escHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, function(c) {
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function getLiveCsrf() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
    const inp = document.querySelector('#createBackupForm input[name="<?= CSRF_TOKEN_NAME ?>"]') || document.querySelector('input[name="<?= CSRF_TOKEN_NAME ?>"]');
    return inp ? inp.value : '';
}

function copyCronCmd() {
    const cmdEl = document.getElementById('cronCommandText');
    const text = cmdEl ? cmdEl.textContent.trim() : '';
    if (!text) return;
    if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
        if (typeof window.showToast === 'function') window.showToast('Copy the command directly from the code box.', 'info');
        return;
    }
    navigator.clipboard.writeText(text).then(() => {
        if (typeof window.showToast === 'function') window.showToast('Cron command copied to clipboard.', 'success');
    }).catch(() => {
        if (typeof window.showToast === 'function') window.showToast('Clipboard permission denied; copy manually from box.', 'warning');
    });
}

function toggleMergeOptions() {
    const mergeRadio = document.querySelector('input[name="restore_mode"][value="merge"]');
    const box = document.getElementById('mergeOptionsBox');
    if (box) {
        box.style.display = mergeRadio && mergeRadio.checked ? 'block' : 'none';
    }
}

document.querySelectorAll('input[name="restore_mode"]').forEach(r => {
    if (!r.dataset.updBound) {
        r.dataset.updBound = '1';
        r.addEventListener('change', toggleMergeOptions);
    }
});

function checkRestoreConfirmation() {
    const input = document.getElementById('modalRestoreConfirmText');
    const btn = document.getElementById('modalRestoreSubmitBtn');
    if (!input || !btn) return;

    if (input.value.trim() === 'RESTORE') {
        btn.disabled = false;
        btn.style.background = '#d97706';
        btn.style.cursor = 'pointer';
    } else {
        btn.disabled = true;
        btn.style.background = '#9ca3af';
        btn.style.cursor = 'not-allowed';
    }
}

async function openRestoreModal(filename, passphrase = '') {
    document.getElementById('modalRestoreFilename').value = filename;
    document.getElementById('modalRestoreFileDisplay').textContent = filename;
    const confirmInput = document.getElementById('modalRestoreConfirmText');
    if (confirmInput) {
        confirmInput.value = '';
    }
    const passWrap = document.getElementById('modalRestorePassphraseWrap');
    const passInput = document.getElementById('modalRestorePassphrase');
    if (passWrap) {
        passWrap.classList.toggle('maint-hidden', !filename.toLowerCase().endsWith('.zip.enc'));
    }
    if (passInput && !passphrase) {
        passInput.value = '';
    }
    checkRestoreConfirmation();

    const previewSpinner = document.getElementById('restorePreviewSpinner');
    const previewContent = document.getElementById('restoreComparisonContent');
    previewSpinner.style.display = 'inline-block';
    previewContent.textContent = 'Verifying manifest, checksums & compatibility...';

    const modal = document.getElementById('restoreBackupModal');
    modal.style.display = 'flex';
    modal.classList.add('active');
    modal.setAttribute('aria-hidden', 'false');

    try {
        const headers = passphrase ? { 'X-Backup-Passphrase': passphrase } : {};
        const resp = await fetch('<?= url('/admin/maintenance/backups/inspect?file=') ?>' + encodeURIComponent(filename), { headers });
        const data = await resp.json();
        previewSpinner.style.display = 'none';

        if (data.requires_passphrase && passWrap) {
            passWrap.classList.remove('maint-hidden');
        }

        if (!data.valid) {
            previewContent.innerHTML = `<span style="color:#b91c1c;"><i class="fas fa-exclamation-circle"></i> ${escHtml(data.error || 'Unable to inspect backup.')}</span>`;
            return;
        }

        const m = data.manifest || {};
        const c = data.compatibility || {};
        const comp = data.live_comparison || {};
        const compKeys = Object.keys(comp);

        let compSummary = `<div><strong>Type:</strong> ${escHtml((m.backup_type || 'database').toUpperCase())} | <strong>Schema:</strong> ${escHtml(m.schema_version || 'N/A')} | <strong>Checksums:</strong> ${data.checksum_verified ? '<span style="color:#047857;">Verified (' + Object.keys(m.checksums || {}).length + ' files)</span>' : '<span style="color:#b91c1c;">Failed</span>'}</div>`;
        compSummary += `<div style="margin-top:4px;"><strong>Compatibility:</strong> PHP ${escHtml(c.php_backup || '?')} &rarr; ${escHtml(c.php_current || '?')} | MySQL ${escHtml(c.mysql_backup || '?')} &rarr; ${escHtml(c.mysql_current || '?')} | App v${escHtml(c.app_version_backup || '?')} &rarr; v${escHtml(c.app_version_current || '?')}</div>`;
        const srcUrlEl = document.getElementById('modalRestoreSourceUrl');
        if (srcUrlEl && m.app_url && !srcUrlEl.value) {
            srcUrlEl.value = m.app_url;
        }
        if (data.schema_status === 'older_schema_allowed') {
            compSummary += `<div style="color:#92400e; margin-top:4px;"><i class="fas fa-info-circle"></i> Older schema: ${Number(data.pending_migrations_count || 0)} pending migrations will run automatically after restore.</div>`;
        }

        if (compKeys.length > 0) {
            compSummary += `
                <div class="table-responsive" style="margin-top: 8px; max-height: 120px; overflow: auto; border: 1px solid var(--border-color); border-radius: 6px;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 11.5px;">
                        <thead style="background: var(--bg-card); position: sticky; top: 0;">
                            <tr>
                                <th scope="col" style="padding: 4px 8px; text-align: left;">Table</th>
                                <th scope="col" style="padding: 4px 8px; text-align: right;">Backup Rows</th>
                                <th scope="col" style="padding: 4px 8px; text-align: right;">Live Rows</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${compKeys.slice(0, 15).map(k => `
                                <tr style="border-top: 1px solid var(--border-color);">
                                    <td style="padding: 3px 8px; font-family: monospace;">${escHtml(k)}</td>
                                    <td style="padding: 3px 8px; text-align: right;">${Number(comp[k].backup_rows || 0).toLocaleString()}</td>
                                    <td style="padding: 3px 8px; text-align: right;">${Number(comp[k].live_rows || 0).toLocaleString()}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }

        previewContent.innerHTML = compSummary;
    } catch (e) {
        previewSpinner.style.display = 'none';
        previewContent.innerHTML = `<span style="color:#b91c1c;">Could not load live comparison: ${escHtml(e.message)}</span>`;
    }
}

function closeRestoreModal() {
    const modal = document.getElementById('restoreBackupModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    }
}

async function openInspectModal(filename) {
    document.getElementById('inspectModalFilename').textContent = filename;
    const modal = document.getElementById('inspectBackupModal');
    modal.style.display = 'flex';
    modal.classList.add('active');
    modal.setAttribute('aria-hidden', 'false');
    document.getElementById('inspectSpinner').style.display = 'block';
    document.getElementById('inspectContent').style.display = 'none';

    try {
        const resp = await fetch('<?= url('/admin/maintenance/backups/inspect?file=') ?>' + encodeURIComponent(filename));
        const data = await resp.json();
        document.getElementById('inspectSpinner').style.display = 'none';
        const container = document.getElementById('inspectContent');
        container.style.display = 'block';

        if (!data.valid) {
            container.innerHTML = `
                <div style="background: rgba(185, 28, 28, 0.08); border: 1px solid rgba(185, 28, 28, 0.25); border-radius: 10px; padding: 18px; color: #b91c1c;">
                    <i class="fas fa-exclamation-triangle" style="font-size: 20px; margin-bottom: 8px; display: block;"></i>
                    <strong>Archive Inspection Error:</strong> ${escHtml(data.error || 'Invalid or corrupted file.')}
                </div>
            `;
            return;
        }

        const m = data.manifest || {};
        const isVerified = data.checksum_verified;

        let tablesHtml = '';
        if (m.tables && typeof m.tables === 'object') {
            const tableEntries = Object.entries(m.tables);
            tablesHtml = `
                <div style="margin-top: 18px;">
                    <strong style="font-size: 13px; color: var(--text-primary); display: block; margin-bottom: 8px;">Table Breakdown (${tableEntries.length} tables)</strong>
                    <div class="table-responsive" style="max-height: 180px; overflow: auto; border: 1px solid var(--border-color); border-radius: 8px;">
                        <table style="width: 100%; border-collapse: collapse; font-size: 12.5px;">
                            <thead style="background: var(--bg-secondary); position: sticky; top: 0;">
                                <tr>
                                    <th scope="col" style="padding: 6px 12px; text-align: left; color: var(--text-secondary);">Table Name</th>
                                    <th scope="col" style="padding: 6px 12px; text-align: right; color: var(--text-secondary);">Row Count</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${tableEntries.map(([t, info]) => `
                                    <tr style="border-top: 1px solid var(--border-color);">
                                        <td style="padding: 6px 12px; font-weight: 600; color: var(--text-primary); font-family: monospace;">${escHtml(t)}</td>
                                        <td style="padding: 6px 12px; text-align: right; color: var(--text-secondary);">${Number(info.rows || 0).toLocaleString()}</td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        }

        container.innerHTML = `
            <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 16px;">
                <span class="badge" style="background: ${isVerified ? 'rgba(4, 120, 87, 0.12)' : 'rgba(185, 28, 28, 0.12)'}; color: ${isVerified ? '#047857' : '#b91c1c'}; padding: 6px 12px; border-radius: 6px; font-weight: 700; font-size: 12px;">
                    <i class="fas ${isVerified ? 'fa-shield-check' : 'fa-times-circle'}"></i> ${isVerified ? 'SHA-256 Checksum Verified' : 'Checksum Failed'}
                </span>
                <span class="badge" style="background: rgba(67, 56, 202, 0.12); color: #4338ca; padding: 6px 12px; border-radius: 6px; font-weight: 700; font-size: 12px;">
                    Type: ${escHtml((m.backup_type || data.format || '').toUpperCase())}
                </span>
                <span class="badge" style="background: rgba(4, 120, 87, 0.12); color: #047857; padding: 6px 12px; border-radius: 6px; font-weight: 700; font-size: 12px;">
                    <i class="fas fa-check-circle"></i> <?= e(function_exists('siteBrandName') ? siteBrandName() : 'Platform') ?> Verified
                </span>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; font-size: 13px; background: var(--bg-secondary); border-radius: 10px; padding: 14px;">
                <div><span style="color:var(--text-secondary);">Created:</span> <strong>${m.created_at ? escHtml(new Date(m.created_at).toLocaleString()) : 'N/A'}</strong></div>
                <div><span style="color:var(--text-secondary);">App Version:</span> <strong>${escHtml(m.app_version || '2.0.5')}</strong></div>
                <div><span style="color:var(--text-secondary);">Schema Version:</span> <strong>${escHtml(m.schema_version || 'N/A')}</strong></div>
                <div><span style="color:var(--text-secondary);">Total Tables:</span> <strong>${escHtml(m.total_tables || (m.tables ? Object.keys(m.tables).length : 'N/A'))}</strong></div>
                <div><span style="color:var(--text-secondary);">Total Rows:</span> <strong>${Number(m.total_rows || 0).toLocaleString()}</strong></div>
                <div><span style="color:var(--text-secondary);">Total Files:</span> <strong>${Number(m.total_files || 0).toLocaleString()}</strong></div>
                <div style="grid-column: 1 / -1; word-break: break-all; font-family: monospace; font-size: 11.5px; margin-top: 4px; padding-top: 6px; border-top: 1px solid var(--border-color);">
                    <span style="color:var(--text-secondary); font-family: sans-serif;">SHA-256:</span> ${escHtml(m.checksums && m.checksums['database.sql'] ? m.checksums['database.sql'] : 'N/A')}
                </div>
            </div>

            ${tablesHtml}
        `;
    } catch (e) {
        document.getElementById('inspectSpinner').style.display = 'none';
        const container = document.getElementById('inspectContent');
        container.style.display = 'block';
        container.innerHTML = `<div style="color: #b91c1c; font-size: 13.5px;">Failed to inspect backup archive: ${escHtml(e.message)}</div>`;
    }
}

function closeInspectModal() {
    const modal = document.getElementById('inspectBackupModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    }
}

const onUpdKeydown = function(e) {
    if (e.key === 'Escape') {
        closeRestoreModal();
        closeInspectModal();
        closeRollbackLastModal();
        closeDownloadAuthModal();
    }
};
if (typeof window.registerTabListener === 'function') {
    window.registerTabListener(document, 'keydown', onUpdKeydown);
} else if (!window.__nhUpdEscBound) {
    window.__nhUpdEscBound = true;
    document.addEventListener('keydown', onUpdKeydown);
}

[
    { id: 'restoreBackupModal', fn: closeRestoreModal },
    { id: 'inspectBackupModal', fn: closeInspectModal },
    { id: 'rollbackLastUpdateModal', fn: closeRollbackLastModal },
    { id: 'downloadAuthModal', fn: closeDownloadAuthModal }
].forEach(function(item) {
    const mEl = document.getElementById(item.id);
    if (mEl && !mEl.dataset.updBound) {
        mEl.dataset.updBound = '1';
        mEl.addEventListener('click', function(e) {
            if (e.target === mEl) item.fn();
        });
    }
});

function openRollbackLastModal() {
    const modal = document.getElementById('rollbackLastUpdateModal');
    if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
        modal.setAttribute('aria-hidden', 'false');
    }
}

function closeRollbackLastModal() {
    const modal = document.getElementById('rollbackLastUpdateModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    }
}

[
    { formId: 'signedUpdateApplyForm', btnId: 'applyUpdateSubmitBtn', busyHtml: '<i class="fas fa-circle-notch fa-spin"></i> Verifying &amp; Applying Update...' },
    { formId: 'rollbackLastUpdateForm', btnId: 'rollbackLastUpdateSubmitBtn', busyHtml: '<i class="fas fa-circle-notch fa-spin"></i> Rolling Back Update...' },
    { formId: 'recoverInterruptedForm', btnId: 'recoverInterruptedSubmitBtn', busyHtml: '<i class="fas fa-circle-notch fa-spin"></i> Recovering Interrupted Update...' }
].forEach(function(cfg) {
    const f = document.getElementById(cfg.formId);
    if (!f || f.dataset.updBound) return;
    f.dataset.updBound = '1';
    f.addEventListener('submit', function(e) {
        if (f.dataset.submitting === '1') {
            e.preventDefault();
            return;
        }
        f.dataset.submitting = '1';
        const btn = document.getElementById(cfg.btnId);
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = cfg.busyHtml;
        }
    });
});

// Timeout-Safe Chunked Browser Backup Execution
const createBackupFormEl = document.getElementById('createBackupForm');
if (createBackupFormEl && !createBackupFormEl.dataset.updBound) {
createBackupFormEl.dataset.updBound = '1';
createBackupFormEl.addEventListener('submit', async function(e) {
    if (!window.fetch || !window.FormData) return;
    e.preventDefault();

    const form = this;
    const btn = document.getElementById('createBackupSubmitBtn');
    const progBox = document.getElementById('chunkedBackupProgressBox');
    const progFill = document.getElementById('chunkedBackupFill');
    const progText = document.getElementById('chunkedBackupStatusText');
    const progPct = document.getElementById('chunkedBackupPercentText');
    const origBtnHtml = btn ? btn.innerHTML : '';

    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Running Chunked Backup...';
    }
    if (progBox) progBox.classList.remove('maint-hidden');
    if (progFill) progFill.style.width = '4%';
    if (progPct) progPct.textContent = '4%';
    if (progText) progText.textContent = 'Initializing timeout-safe backup job...';

    try {
        const startResp = await fetch('<?= url('/admin/maintenance/backups/start') ?>', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        });
        const startData = await startResp.json();
        if (!startResp.ok || !startData.success || !startData.job_id) {
            throw new Error(startData.error || 'Failed starting chunked backup');
        }

        const csrfVal = (form.querySelector('input[name="<?= CSRF_TOKEN_NAME ?>"]')?.value) || getLiveCsrf();
        await runChunkedStepLoop('<?= url('/admin/maintenance/backups/step') ?>', startData.job_id, csrfVal, progFill, progPct, progText);
    } catch (err) {
        if (progText) progText.textContent = 'Error: ' + (err.message || err);
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origBtnHtml;
        }
    }
});
}

function toggleRemoteProviderFields() {
    const sel = document.getElementById('remoteProviderSelect');
    const val = sel ? sel.value : 'none';
    const map = {
        s3: 'remoteFieldsS3',
        ftp: 'remoteFieldsFtp',
        sftp: 'remoteFieldsFtp',
        dropbox: 'remoteFieldsDropbox',
        google_drive: 'remoteFieldsGdrive'
    };
    const showFtpPanel = (val === 'ftp' || val === 'sftp');
    const ftpPanel = document.getElementById('remoteFieldsFtp');
    if (ftpPanel) ftpPanel.classList.toggle('maint-hidden', !showFtpPanel);
    const tlsWrap = document.getElementById('remoteFtpTlsWrap');
    if (tlsWrap) tlsWrap.classList.toggle('maint-hidden', val === 'sftp');
    ['s3', 'dropbox', 'google_drive'].forEach(k => {
        const panel = document.getElementById(map[k]);
        if (panel) panel.classList.toggle('maint-hidden', k !== val);
    });
}

function toggleBackupSecretsPassphrase() {
    const chk = document.getElementById('includeSecretsCheckbox');
    const encChk = document.getElementById('encryptBackupCheckbox');
    const passInp = document.getElementById('backupPassphraseInput');
    const hint = document.getElementById('backupPassphraseReqHint');
    const mustEncrypt = !!(chk && chk.checked);
    if (mustEncrypt && encChk) {
        encChk.checked = true;
    }
    if (passInp) {
        passInp.required = mustEncrypt;
    }
    if (hint) {
        hint.textContent = mustEncrypt
            ? 'REQUIRED (min 8 chars): Secrets are encrypted with NXHBKP2 passphrase key.'
            : 'Optional for portable NXHBKP2 transfer; REQUIRED if .env secrets included';
    }
}

function presetExportSitePackage() {
    const typeSel = document.getElementById('backupTypeSelect');
    const secChk = document.getElementById('includeSecretsCheckbox');
    const encChk = document.getElementById('encryptBackupCheckbox');
    const lblInp = document.getElementById('backupLabelInput');
    const flagInp = document.getElementById('createBackupSitePackageFlag');
    const passInp = document.getElementById('backupPassphraseInput');
    if (typeSel) typeSel.value = 'full';
    if (secChk) secChk.checked = true;
    if (encChk) encChk.checked = true;
    if (flagInp) flagInp.value = '1';
    if (lblInp && !lblInp.value.trim()) lblInp.value = 'site_package';
    toggleBackupSecretsPassphrase();
    if (passInp) {
        passInp.focus();
    }
}

function reinspectBackupWithPassphrase() {
    const fn = document.getElementById('modalRestoreFilename')?.value || '';
    const pp = document.getElementById('modalRestorePassphrase')?.value || '';
    if (fn) {
        openRestoreModal(fn, pp);
    }
}

function openDownloadAuthModal(filename) {
    const inp = document.getElementById('downloadAuthFilenameInput');
    const disp = document.getElementById('downloadAuthFileDisplay');
    const errBox = document.getElementById('downloadAuthErrorBox');
    const form = document.getElementById('downloadAuthForm');
    if (form) form.reset();
    if (inp) inp.value = filename;
    if (disp) disp.textContent = filename;
    if (errBox) {
        errBox.classList.add('maint-hidden');
        errBox.textContent = '';
    }
    const modal = document.getElementById('downloadAuthModal');
    if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
        modal.setAttribute('aria-hidden', 'false');
    }
}

function closeDownloadAuthModal() {
    const modal = document.getElementById('downloadAuthModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    }
}

const downloadAuthFormEl = document.getElementById('downloadAuthForm');
if (downloadAuthFormEl && !downloadAuthFormEl.dataset.updBound) {
downloadAuthFormEl.dataset.updBound = '1';
downloadAuthFormEl.addEventListener('submit', async function(e) {
    e.preventDefault();
    const form = this;
    const btn = document.getElementById('downloadAuthSubmitBtn');
    const errBox = document.getElementById('downloadAuthErrorBox');
    if (btn) btn.disabled = true;
    if (errBox) errBox.classList.add('maint-hidden');
    try {
        const resp = await fetch(form.action, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        });
        const data = await resp.json();
        if (!resp.ok || !data.success || !data.download_url) {
            throw new Error(data.error || 'Download authorization failed.');
        }
        closeDownloadAuthModal();
        window.location.assign(data.download_url);
    } catch (err) {
        if (errBox) {
            errBox.textContent = err.message || 'Authorization failed.';
            errBox.classList.remove('maint-hidden');
        }
    } finally {
        if (btn) btn.disabled = false;
    }
});
}

async function runChunkedStepLoop(stepUrl, jobId, csrfVal, progFill, progPct, progText) {
    let done = false;
    while (!done) {
        const fd = new FormData();
        fd.append('job_id', jobId);
        const tok = csrfVal || getLiveCsrf();
        if (tok) fd.append('<?= CSRF_TOKEN_NAME ?>', tok);
        const resp = await fetch(stepUrl, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        const data = await resp.json();
        if (resp.status === 409) {
            await new Promise(r => setTimeout(r, 800));
            continue;
        }
        if (!resp.ok || !data.success) {
            throw new Error(data.error || 'Chunked operation step failed');
        }
        const pct = Math.min(100, Math.max(0, Number(data.percent || 0)));
        if (progFill) progFill.style.width = pct + '%';
        if (progPct) progPct.textContent = pct + '%';
        if (progText && data.message) progText.textContent = data.message;
        if (data.completed) {
            done = true;
            setTimeout(() => window.location.reload(), 650);
        }
    }
}

const restoreBackupFormEl = document.getElementById('restoreBackupForm');
if (restoreBackupFormEl && !restoreBackupFormEl.dataset.updBound) {
restoreBackupFormEl.dataset.updBound = '1';
restoreBackupFormEl.addEventListener('submit', async function(e) {
    if (!window.fetch || !window.FormData) return;
    e.preventDefault();
    const form = this;
    const btn = document.getElementById('modalRestoreSubmitBtn');
    const progBox = document.getElementById('chunkedRestoreProgressBox');
    const progFill = document.getElementById('chunkedRestoreFill');
    const progText = document.getElementById('chunkedRestoreStatusText');
    const progPct = document.getElementById('chunkedRestorePercentText');
    const origHtml = btn ? btn.innerHTML : '';

    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Running Chunked Restore...';
    }
    if (progBox) progBox.classList.remove('maint-hidden');
    if (progFill) progFill.style.width = '4%';
    if (progPct) progPct.textContent = '4%';
    if (progText) progText.textContent = 'Verifying credentials, checksums & creating safety snapshot...';

    try {
        const startResp = await fetch('<?= url('/admin/maintenance/backups/restore-start') ?>', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        });
        const startData = await startResp.json();
        if (!startResp.ok || !startData.success || !startData.job_id) {
            throw new Error(startData.error || 'Failed to initialize restore job');
        }
        const csrfVal = form.querySelector('input[name="<?= CSRF_TOKEN_NAME ?>"]')?.value || '';
        await runChunkedStepLoop('<?= url('/admin/maintenance/backups/restore-step') ?>', startData.job_id, csrfVal, progFill, progPct, progText);
    } catch (err) {
        if (progText) progText.textContent = 'Error: ' + (err.message || err);
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }
});
}

async function resumeChunkedJob(jobId, jobKind) {
    const csrfVal = (document.querySelector('#createBackupForm input[name="<?= CSRF_TOKEN_NAME ?>"]')?.value) || getLiveCsrf();
    const fillEl = document.getElementById('resumeJobFill_' + jobId);
    const pctEl = document.getElementById('resumeJobPct_' + jobId);
    const txtEl = document.getElementById('resumeJobStatus_' + jobId);
    const stepUrl = (jobKind === 'restore')
        ? '<?= url('/admin/maintenance/backups/restore-step') ?>'
        : '<?= url('/admin/maintenance/backups/step') ?>';
    try {
        await runChunkedStepLoop(stepUrl, jobId, csrfVal, fillEl, pctEl, txtEl);
    } catch (err) {
        if (txtEl) txtEl.textContent = 'Resume failed: ' + (err.message || err);
    }
}

async function testRemoteBackupConnection() {
    const form = document.getElementById('remoteBackupConfigForm');
    const box = document.getElementById('remoteTestResultBox');
    if (!form || !box) return;
    box.classList.remove('maint-hidden');
    box.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Testing off-site storage connection...';
    try {
        const resp = await fetch('<?= url('/admin/maintenance/backups/remote-test') ?>', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        });
        const data = await resp.json();
        box.textContent = data.success ? ('✅ ' + data.message) : ('❌ ' + (data.error || 'Connection failed'));
    } catch (e) {
        box.textContent = '❌ Connection test failed: ' + e.message;
    }
}

function checkUrlMigrateConfirm() {
    const inp = document.getElementById('urlMigrateConfirmInput');
    const btn = document.getElementById('urlMigrateSubmitBtn');
    if (!inp || !btn) return;
    btn.disabled = (inp.value.trim() !== 'REPLACE');
}

async function previewUrlMigration() {
    const form = document.getElementById('urlMigrateForm');
    const box = document.getElementById('urlMigratePreviewBox');
    if (!form || !box) return;
    const fd = new FormData(form);
    fd.set('dry_run', '1');
    box.classList.remove('maint-hidden');
    box.textContent = 'Scanning tables for matching URLs...';
    try {
        const resp = await fetch('<?= url('/admin/maintenance/backups/url-migrate') ?>', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        const data = await resp.json();
        if (!data.success) {
            box.textContent = '❌ ' + (data.error || 'Dry run failed');
            return;
        }
        const entries = Object.entries(data.table_breakdown || {});
        box.textContent = '';
        const summary = document.createElement('strong');
        summary.textContent = 'Dry Run:';
        box.appendChild(summary);
        box.appendChild(document.createTextNode(` Found ${Number(data.fields_updated || 0)} fields across ${Number(data.rows_matched || 0)} rows in ${Number(data.tables_matched || 0)} tables.`));
        if (entries.length) {
            box.appendChild(document.createElement('br'));
            entries.slice(0, 8).forEach(([tbl, info], idx) => {
                if (idx > 0) box.appendChild(document.createTextNode(', '));
                const codeEl = document.createElement('code');
                codeEl.textContent = tbl;
                box.appendChild(codeEl);
                box.appendChild(document.createTextNode(` (${Number(info.matched_rows || 0)} rows)`));
            });
        } else {
            box.appendChild(document.createTextNode(' No old URL matches remaining.'));
        }
    } catch (e) {
        box.textContent = '❌ Preview failed: ' + e.message;
    }
}

if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        copyCronCmd: copyCronCmd,
        toggleMergeOptions: toggleMergeOptions,
        checkRestoreConfirmation: checkRestoreConfirmation,
        openRestoreModal: openRestoreModal,
        closeRestoreModal: closeRestoreModal,
        openInspectModal: openInspectModal,
        closeInspectModal: closeInspectModal,
        openRollbackLastModal: openRollbackLastModal,
        closeRollbackLastModal: closeRollbackLastModal,
        toggleRemoteProviderFields: toggleRemoteProviderFields,
        testRemoteBackupConnection: testRemoteBackupConnection,
        checkUrlMigrateConfirm: checkUrlMigrateConfirm,
        previewUrlMigration: previewUrlMigration,
        toggleBackupSecretsPassphrase: toggleBackupSecretsPassphrase,
        presetExportSitePackage: presetExportSitePackage,
        reinspectBackupWithPassphrase: reinspectBackupWithPassphrase,
        openDownloadAuthModal: openDownloadAuthModal,
        closeDownloadAuthModal: closeDownloadAuthModal,
        resumeChunkedJob: resumeChunkedJob
    });
}
})();
</script>
