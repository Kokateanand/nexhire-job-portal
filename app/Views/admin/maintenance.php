<link rel="stylesheet" href="<?= asset('css/admin/maintenance.css') ?>">

<div class="maintenance-container">
    
    <!-- Page Header -->
    <div class="maint-header">
        <h1 class="maint-title">
            <i class="fas fa-tools nh-c-primary nh-mr-10"></i>System Maintenance &amp; Tools
        </h1>
        <p class="maint-subtitle">
            Manage maintenance mode, backend migrations, export or import database backups, and clean up orphan file storage.
        </p>
    </div>

    <!-- Live Site Maintenance Mode Control -->
    <?php $isMaintOn = !empty($maintenanceEnabled); ?>
    <div class="maint-gate-card <?= $isMaintOn ? 'maint-gate-card--active' : '' ?>">
        <div class="maint-gate-info">
            <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-6">
                <span class="badge maint-gate-pill <?= $isMaintOn ? 'maint-gate-pill--on' : 'maint-gate-pill--off' ?>">
                    <?= $isMaintOn ? 'Maintenance Mode Active (HTTP 503)' : 'Site Live (Normal Traffic)' ?>
                </span>
                <strong class="nh-fs-16 nh-c-text">Public Maintenance Gate</strong>
            </div>
            <p class="maint-gate-desc">
                When enabled, non-admin visitors receive an HTTP <code>503 Service Unavailable</code> maintenance page while active admin sessions continue uninterrupted.
            </p>
        </div>
        <form action="<?= url('/admin/maintenance/toggle-mode') ?>" method="POST" class="maint-gate-form">
            <?= csrf_field() ?>
            <input type="hidden" name="target_state" value="<?= $isMaintOn ? 'off' : 'on' ?>">
            <?php if (!$isMaintOn): ?>
            <div class="maint-gate-input-wrap">
                <label for="maintenanceMessageInput" class="sr-only">Optional custom maintenance notice for visitors</label>
                <input id="maintenanceMessageInput" type="text" name="maintenance_message" maxlength="300" class="form-control maint-gate-input" value="<?= e($maintenanceMessage ?? '') ?>" placeholder="Optional notice for visitors...">
            </div>
            <?php endif; ?>
            <button type="submit" id="toggleMaintenanceBtn" class="btn maint-gate-btn <?= $isMaintOn ? 'maint-gate-btn--on' : 'maint-gate-btn--off' ?>">
                <i class="fas <?= $isMaintOn ? 'fa-play-circle' : 'fa-pause-circle' ?> nh-mr-6"></i><?= $isMaintOn ? 'Disable Maintenance Mode' : 'Enable Maintenance Mode' ?>
            </button>
        </form>
    </div>

    <?php if (!empty($systemHealth) && is_array($systemHealth)): ?>
    <?php
        $mhCrons = $systemHealth['cron']['jobs'] ?? [];
        $mhOverdue = (int)($systemHealth['cron']['overdue_count'] ?? 0);
        $mhNeverRun = (int)($systemHealth['cron']['never_run_count'] ?? 0);
        $mhFreeMb = $systemHealth['disk']['free_mb'] ?? null;
    ?>
    <div class="nh-bg-card nh-b-border nh-br-12 nh-p-20 nh-mb-20" id="maintSystemHealthCard">
        <div class="nh-d-flex nh-ai-center nh-jc-between nh-flex-wrap nh-gap-12 nh-mb-12">
            <h3 class="nh-m-0 nh-fs-16 nh-c-text"><i class="fas fa-heartbeat nh-mr-6 nh-c-primary"></i>System Health &amp; Cron Heartbeats</h3>
            <div class="nh-d-flex nh-gap-14 nh-fs-12 nh-c-muted nh-flex-wrap">
                <span>Disk Free: <strong><?= $mhFreeMb !== null ? e(number_format((float)$mhFreeMb, 1)) . ' MB' : 'Unknown' ?></strong></span>
                <span>Failed Emails: <strong class="<?= (int)($systemHealth['email_queue']['failed'] ?? 0) > 0 ? 'nh-c-danger' : '' ?>"><?= (int)($systemHealth['email_queue']['failed'] ?? 0) ?></strong></span>
                <span>Attention Payments: <strong class="<?= ((int)($systemHealth['payments']['needs_attention'] ?? 0) + (int)($systemHealth['payments']['refund_failed'] ?? 0)) > 0 ? 'nh-c-danger' : '' ?>"><?= (int)($systemHealth['payments']['needs_attention'] ?? 0) + (int)($systemHealth['payments']['refund_failed'] ?? 0) ?></strong></span>
                <span>24h Log Errors: <strong><?= (int)($systemHealth['logs']['recent_errors_24h'] ?? 0) ?></strong></span>
                <span>Overdue Crons: <strong class="<?= $mhOverdue > 0 ? 'nh-c-warning' : '' ?>"><?= (int)$mhOverdue ?></strong></span>
                <span>Never-Run Crons: <strong class="<?= $mhNeverRun > 0 ? 'nh-c-warning' : '' ?>"><?= (int)$mhNeverRun ?></strong></span>
            </div>
        </div>
        <div class="table-responsive" tabindex="0">
            <table class="table" style="width:100%; font-size:12.5px; margin:0;">
                <thead>
                    <tr>
                        <th scope="col">Cron Job</th>
                        <th scope="col">Last Run (Local)</th>
                        <th scope="col">Status</th>
                        <th scope="col">Schedule Window</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mhCrons as $cj): ?>
                    <tr>
                        <td><strong><?= e($cj['label'] ?? $cj['job']) ?></strong> <code><?= e($cj['job']) ?></code></td>
                        <td><?= !empty($cj['last_run_local']) ? e($cj['last_run_local']) : '<span class="nh-c-muted">Not recorded yet</span>' ?></td>
                        <td>
                            <?php if (!empty($cj['is_overdue'])): ?>
                                <span class="badge" style="background:#fef2f2; color:#b91c1c;">OVERDUE</span>
                            <?php elseif (($cj['status'] ?? '') === 'ok'): ?>
                                <span class="badge" style="background:#ecfdf5; color:#047857;">OK</span>
                            <?php elseif (($cj['status'] ?? '') === 'never_run'): ?>
                                <span class="badge" style="background:#fffbeb; color:#92400e;">NEVER RUN</span>
                            <?php else: ?>
                                <span class="badge" style="background:#fef2f2; color:#b91c1c;"><?= e(strtoupper((string)($cj['status'] ?? 'ERROR'))) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int)ceil(((int)($cj['expected_interval'] ?? 3600)) / 60) ?> min</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Quick Stats Grid -->
    <div class="maint-stats-grid maint-stats-grid--wide">
        <!-- Migrations Count -->
        <div class="nh-bg-card nh-b-border nh-br-12 nh-p-20 nh-d-flex nh-ai-center nh-gap-16">
            <div class="maint-stat-icon maint-stat-icon--primary">
                <i class="fas fa-database"></i>
            </div>
            <div>
                <span class="maint-stat-label">Available Migrations</span>
                <span class="maint-stat-value"><?= count($migrations) ?> Scripts</span>
            </div>
        </div>

        <!-- Orphan Storage Count -->
        <div class="nh-bg-card nh-b-border nh-br-12 nh-p-20 nh-d-flex nh-ai-center nh-gap-16">
            <div class="maint-stat-icon maint-stat-icon--amber">
                <i class="fas fa-trash-alt"></i>
            </div>
            <div>
                <span class="maint-stat-label">Orphan Uploads</span>
                <span class="maint-stat-value"><?= (int)$unusedCount ?> Files</span>
            </div>
        </div>

        <!-- Orphan Storage Size -->
        <div class="nh-bg-card nh-b-border nh-br-12 nh-p-20 nh-d-flex nh-ai-center nh-gap-16">
            <div class="maint-stat-icon maint-stat-icon--red">
                <i class="fas fa-hdd"></i>
            </div>
            <div>
                <span class="maint-stat-label">Cleanable Storage</span>
                <span class="maint-stat-value"><?= number_format($unusedSize / (1024 * 1024), 2) ?> MB</span>
            </div>
        </div>
    </div>

    <!-- Split Workspace -->
    <div class="maint-split">
        
        <!-- Left Column: Database backup/import and Cleanup -->
        <div class="nh-d-flex nh-flex-col nh-gap-30">
            <!-- Database Backup and Restore Card -->
            <div class="maint-card">
                <h3 class="maint-card-title maint-card-title--lg-mb">
                    <i class="fas fa-cloud-download-alt nh-c-primary"></i>Database Backup &amp; Restore
                </h3>

                <!-- Export Database -->
                <div class="maint-section-divider">
                    <p class="maint-copy">
                        Export all tables, schemas, and records from your active database. The SQL backup is compiled into a highly-compatible format that can be directly restored.
                    </p>
                    <form action="<?= url('/admin/maintenance/db-export') ?>" method="POST" class="nh-d-inline">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-primary maint-btn-inline">
                            <i class="fas fa-file-export"></i>Export SQL Backup
                        </button>
                    </form>
                </div>

                <!-- Import Database -->
                <div>
                    <p class="maint-copy">
                        Upload a `.sql` backup file to restore your database. 
                    </p>
                    <div class="maint-warn-box">
                        <span class="maint-warn-title">
                            <i class="fas fa-exclamation-triangle"></i> WARNING
                        </span>
                        <span class="maint-warn-text">
                            Importing executes the uploaded SQL file directly. An automatic pre-import safety backup is created first (and automatically rolled back if an error occurs); type <code>IMPORT</code> in ALL CAPS below to confirm.
                        </span>
                    </div>

                    <form action="<?= url('/admin/maintenance/db-import') ?>" method="POST" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
                            <input type="file" name="sql_file" aria-label="Database SQL file to import" accept=".sql,.gz" required class="maint-file-input">
                            <input type="text" name="confirm_text" id="dbImportConfirmText" data-csp-input="checkDbImportConfirm" placeholder="Type IMPORT" aria-label="Type IMPORT to confirm database import" autocomplete="off" required class="maint-confirm-input">
                            <button type="submit" id="dbImportSubmitBtn" class="btn btn-accent maint-btn-confirm" disabled>
                                <i class="fas fa-file-import nh-mr-4"></i>Import
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Active Security Checkup Card -->
            <div class="maint-card">
                <h3 class="maint-card-title">
                    <i class="fas fa-shield-alt nh-c-red"></i>Active Security Checkup
                </h3>
                <p class="maint-copy">
                    Scan files and settings for common security vulnerabilities (e.g. PHP shells in uploads, exposed raw backups, open environment configuration permissions, or debug modes).
                </p>

                <!-- Scan Badges Summary -->
                <div class="nh-d-flex nh-gap-10 nh-mb-20">
                    <span class="maint-pill maint-pill--crit">
                        <i class="fas fa-exclamation-circle"></i> <?= (int)$criticalCount ?> Critical
                    </span>
                    <span class="maint-pill maint-pill--warn">
                        <i class="fas fa-exclamation-triangle"></i> <?= (int)$warningCount ?> Warnings
                    </span>
                    <span class="maint-pill maint-pill--info">
                        <i class="fas fa-info-circle"></i> <?= (int)$infoCount ?> Info
                    </span>
                </div>

                <!-- Issue List -->
                <div class="maint-issue-scroll" tabindex="0">
                    <?php if (empty($securityIssues)): ?>
                        <div class="maint-empty-body-box">
                            <i class="fas fa-check-circle nh-fs-18 nh-mr-6"></i> All security checks passed! No vulnerabilities found.
                        </div>
                    <?php else: ?>
                        <?php foreach ($securityIssues as $issue):
                            $sev = $issue['severity'] ?? 'info';
                            $sevMod = in_array($sev, ['critical', 'warning'], true) ? $sev : 'info';
                        ?>
                            <div class="maint-issue-card maint-issue-card--<?= e($sevMod) ?>">
                                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                                    <strong class="nh-fs-135 nh-c-text"><?= e($issue['title']) ?></strong>
                                    <span class="maint-issue-sev maint-issue-sev--<?= e($sevMod) ?>">
                                        <?= e($sev) ?>
                                    </span>
                                </div>
                                <p class="nh-fs-13 nh-c-sec nh-m-0 nh-lh-14">
                                    <?= e($issue['description']) ?>
                                </p>
                                <span class="nh-d-block nh-ff-mono nh-fs-11 nh-c-muted nh-mt-6">
                                    Target: <?= e(basename($issue['path'])) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Fix button -->
                <?php 
                    $hasFixable = false;
                    foreach ($securityIssues as $i) { if ($i['fixable']) { $hasFixable = true; break; } }
                ?>
                <form action="<?= url('/admin/maintenance/security-fix') ?>" method="POST" data-confirm="Do you want to automatically resolve all fixable security vulnerabilities (e.g. deleting executable files in uploads or exposed sql backups)?">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-accent maint-btn-full-center" <?= !$hasFixable ? 'disabled' : '' ?>>
                        <i class="fas fa-magic"></i>Resolve Fixable Vulnerabilities
                    </button>
                </form>
            </div>

            <!-- Storage Cleanup Card -->
            <div class="maint-card">
                <h3 class="maint-card-title">
                    <i class="fas fa-recycle nh-c-amber"></i>Storage Cleanup Tools
                </h3>
                <p class="maint-copy">
                    Scan the file system for "orphan files" in the upload folder that are no longer referenced anywhere in the active database.
                </p>

                <div class="maint-well">
                    <div>
                        <span class="nh-fs-135 nh-c-muted nh-d-block">Unused files detected</span>
                        <strong class="nh-fs-18 nh-c-text"><?= (int)$unusedCount ?> items</strong>
                    </div>
                    <div>
                        <span class="nh-fs-135 nh-c-muted nh-d-block">Cleanable Space</span>
                        <strong class="nh-fs-18 nh-c-red"><?= number_format($unusedSize / (1024 * 1024), 2) ?> MB</strong>
                    </div>
                </div>

                <form action="<?= url('/admin/maintenance/cleanup') ?>" method="POST" data-confirm="Are you sure you want to delete all unused files? This action is permanent.">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline maint-btn-full-center maint-btn-prune" <?= $unusedCount === 0 ? 'disabled' : '' ?>>
                        <i class="fas fa-trash-alt"></i>Prune Unused Upload Files
                    </button>
                </form>
            </div>
        </div>

        <!-- Right Column: Migration execution -->
        <div class="maint-card nh-d-flex nh-flex-col nh-gap-20">
            <div class="maint-runner-head">
                <h3 class="maint-card-title maint-card-title--flush">
                    <i class="fas fa-rocket nh-c-primary"></i>Migration Script Runner
                </h3>
                <div class="nh-d-flex nh-gap-8 nh-ai-center">
                    <form action="<?= url('/admin/maintenance/run-all-migrations') ?>" method="POST" class="nh-m-0 nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
                        <?= csrf_field() ?>
                        <input type="text" name="confirm_text" id="runAllMigrationsConfirmText" data-csp-input="checkRunAllMigrationsConfirm" placeholder="Type MIGRATE" autocomplete="off" required aria-label="Type MIGRATE to confirm pending migrations" class="maint-confirm-input maint-confirm-input--amber">
                        <button type="submit" id="runAllMigrationsSubmitBtn" class="btn btn-accent btn-sm maint-btn-runall maint-btn-disabled" disabled title="Creates an automatic pre-migration database backup before running pending scripts">
                            <i class="fas fa-play"></i> Run All Pending
                        </button>
                    </form>
                </div>
            </div>
            <p class="nh-c-sec nh-fs-145 nh-lh-15 nh-m-0">
                Execute pending or individual database migrations safely. An automatic pre-migration safety backup is created first (with automatic rollback on failure), and typed <code>MIGRATE</code> confirmation is required.
            </p>

            <!-- Table of Migrations -->
            <div class="table-responsive maint-table-wrap">
                <table class="maint-table">
                    <thead>
                        <tr class="nh-bg-card nh-bb-border">
                            <th scope="col" class="nh-p-12-16 nh-fw-600 nh-c-sec">Migration Script</th>
                            <th scope="col" class="maint-th-action">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($migrations)): ?>
                            <tr>
                                <td colspan="2" class="nh-p-20 nh-ta-center nh-c-muted">No migrate_*.php scripts found in root directory.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($migrations as $m): ?>
                                <tr class="nh-bb-border <?= $m['is_completed'] ? 'maint-tr-completed' : '' ?>">
                                    <td class="nh-p-12-16 nh-ff-mono nh-c-text">
                                        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                                            <strong><?= e($m['filename']) ?></strong>
                                            <?php if ($m['is_completed']): ?>
                                                <span class="maint-pill maint-pill--ok">
                                                    <i class="fas fa-check-circle"></i> Completed
                                                </span>
                                            <?php else: ?>
                                                <span class="maint-pill maint-pill--pend">
                                                    <i class="fas fa-clock"></i> Pending
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="nh-d-block nh-fs-12 nh-c-muted nh-mt-2">
                                            Size: <?= number_format($m['size'] / 1024, 1) ?> KB • Modified: <?= e(formatDateTime((int)$m['modified'])) ?>
                                        </span>
                                    </td>
                                    <td class="nh-p-12-16 nh-ta-right">
                                        <div class="nh-d-flex nh-gap-6 nh-jc-end nh-ai-center">
                                            <?php if ($m['is_completed']): ?>
                                                <button type="button" data-csp-click="openSingleMigrationModal" data-csp-args='["__THIS__"]' data-migration-script="<?= e($m['filename']) ?>" data-migration-completed="1" class="btn btn-outline btn-sm maint-btn-run-again">
                                                    Run Again
                                                </button>
                                            <?php else: ?>
                                                <button type="button" data-csp-click="openSingleMigrationModal" data-csp-args='["__THIS__"]' data-migration-script="<?= e($m['filename']) ?>" data-migration-completed="0" class="btn btn-primary btn-sm maint-btn-run">
                                                    Run
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Console Output Log -->
            <?php if (Session::has('migration_script_run')): ?>
                <div class="nh-mt-10">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                        <span class="nh-fs-135 nh-fw-600 nh-c-text">
                            <i class="fas fa-terminal nh-c-primary nh-mr-4"></i>Execution Log: <span class="maint-console-tag"><?= e(Session::get('migration_script_run')) ?></span>
                        </span>
                        <button type="button" data-csp-click="clearMigrationConsole" class="btn btn-ghost btn-sm nh-fs-12 nh-p-2-6">Clear</button>
                    </div>
                    <div id="migrationConsole" class="maint-console">
                        <?= e(Session::get('migration_output') ?: 'Migration finished with no console output.') ?>
                    </div>
                </div>
                <?php 
                    Session::remove('migration_output');
                    Session::remove('migration_script_run');
                ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- System Update, Dynamic Changelog, & Interactive Admin Guide Dashboard -->
    <div class="maint-card nh-mt-24">
        
        <!-- Tabbed Navigation Bar -->
        <div class="maint-tabs-bar">
            <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
                <button type="button" data-csp-click="switchTab" data-csp-arg0="updates-tab" data-csp-arg1-type="this" class="tab-btn active">
                    <i class="fas fa-sync-alt"></i>System Updates &amp; Changelog
                </button>
                <button type="button" data-csp-click="switchTab" data-csp-arg0="guide-tab" data-csp-arg1-type="this" class="tab-btn">
                    <i class="fas fa-book"></i>Admin Handbook &amp; System Map
                </button>
            </div>
            <span class="maint-version-pill">
                Current Version: <strong>v<?= e((new \App\Services\SystemUpdateService())->getInstalledVersion()) ?></strong>
            </span>
        </div>

        <!-- TAB 1: SYSTEM UPDATES & CHANGELOG -->
        <div id="updates-tab" class="tab-content">
            <div class="maint-updates-grid">
                <!-- Left Side: Deployment & Git Release Status -->
                <div>
                    <h4 class="maint-sub-title">
                        <i class="fas fa-shield-alt nh-c-primary"></i>Signed System Updates &amp; Releases
                    </h4>
                    <p class="maint-copy-xs">
                        Super-admins can apply minimal Ed25519 cryptographically signed update packages without touching your database, <code>public/uploads/</code>, or <code>.env</code>. Unsigned or tampered ZIP archives are rejected before any file is extracted.
                    </p>

                    <div class="maint-kv-box">
                        <div class="maint-kv-row">
                            <span class="nh-fs-135 nh-c-sec">Application Version</span>
                            <span class="nh-fw-700 nh-c-text nh-ff-mono nh-fs-15"><?= e((new \App\Services\SystemUpdateService())->getInstalledVersion()) ?></span>
                        </div>
                        <div class="maint-kv-row">
                            <span class="nh-fs-135 nh-c-sec">Environment</span>
                            <span class="badge maint-badge-chip <?= APP_ENV === 'production' ? 'maint-badge-chip--green' : 'maint-pill--warn' ?> nh-tt-upper"><?= APP_ENV ?></span>
                        </div>
                        <div class="maint-kv-row">
                            <span class="nh-fs-135 nh-c-sec">PHP Engine</span>
                            <span class="nh-fw-600 nh-c-sec nh-ff-mono"><?= PHP_VERSION ?></span>
                        </div>
                        <div class="maint-kv-row">
                            <span class="nh-fs-135 nh-c-sec">Security Hardening</span>
                            <span class="nh-fw-600 nh-c-success nh-d-iflex nh-ai-center nh-gap-4"><i class="fas fa-check-circle"></i> Ed25519 Signed Packages Only</span>
                        </div>
                    </div>

                    <div class="nh-mt-16">
                        <a href="<?= url('/admin/updates') ?>" class="btn btn-primary nh-td-none maint-btn-apply-upd">
                            <i class="fas fa-cloud-upload-alt"></i> Open System Updates Console
                        </a>
                    </div>
                </div>

                <!-- Right Side: Release History Timeline -->
                <div>
                    <h4 class="maint-sub-title">
                        <i class="fas fa-history nh-c-primary"></i>Release Changelog History
                    </h4>
                    <p class="maint-copy-xs">
                        Timeline of applied upgrades, release details, and deployment outcomes.
                    </p>

                    <div class="maint-changelog-scroll">
                        <?php if (empty($updatesHistory)): ?>
                            <div class="maint-changelog-empty">
                                No registered system updates. Initial install base version: 2.2.0
                            </div>
                        <?php else: ?>
                            <div class="changelog-timeline">
                                <?php foreach ($updatesHistory as $upd): ?>
                                    <div class="changelog-item">
                                        <div class="nh-d-flex nh-jc-between nh-ai-start nh-gap-12 nh-mb-12 nh-flex-wrap">
                                            <div>
                                                <strong class="nh-fs-16 nh-c-text">Version v<?= e($upd['version']) ?></strong>
                                                <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-2">
                                                    <i class="far fa-calendar-alt nh-mr-4"></i> <?= formatDate($upd['updated_at'], 'd M Y H:i') ?>
                                                </span>
                                            </div>
                                            <span class="maint-status-tag <?= $upd['status'] === 'success' ? 'maint-status-tag--success' : 'maint-status-tag--failed' ?>">
                                                <?= e(strtoupper($upd['status'])) ?>
                                            </span>
                                        </div>

                                        <?php if (!empty($upd['description'])): ?>
                                            <?php $lines = explode("\n", $upd['description']); ?>
                                            <div class="maint-changelog-desc">
                                                <?php foreach ($lines as $line): ?>
                                                    <?php 
                                                        $line = trim($line);
                                                        if (empty($line)) continue;
                                                        
                                                        if (preg_match('/^\[(Fix|Improve|New)\](.*)$/i', $line, $matches)):
                                                            $tag = strtolower($matches[1]);
                                                            $content = trim($matches[2]);
                                                            $badgeClass = 'badge-' . $tag;
                                                            $badgeLabel = ($tag === 'fix') ? 'Fix' : (($tag === 'improve') ? 'Improve' : 'New');
                                                    ?>
                                                        <div class="nh-mb-6 nh-d-flex nh-ai-start">
                                                            <span class="badge-custom <?= e($badgeClass) ?>"><?= e($badgeLabel) ?></span>
                                                            <span><?= e($content) ?></span>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="nh-mb-6"><?= e($line) ?></div>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($upd['status'] === 'failed' && !empty($upd['error_log'])): ?>
                                            <div class="maint-changelog-err">
                                                <strong>Error Log:</strong><br><?= e($upd['error_log']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: INTERACTIVE ADMIN HANDBOOK & SYSTEM MAP -->
        <div id="guide-tab" class="tab-content maint-hidden">
            <!-- Section 1: Initial Setup & Account Security Policy -->
            <div class="nh-mb-32">
                <h4 class="maint-sub-title nh-mb-6">
                    <i class="fas fa-user-shield nh-c-primary nh-mr-6"></i>Super-Admin Provisioning &amp; Credential Hygiene
                </h4>
                <p class="nh-c-sec nh-fs-135 nh-mb-12">
                    <?= e(function_exists('siteBrandName') ? siteBrandName() : APP_NAME) ?> does <strong>not</strong> ship seeded default passwords or demo user accounts in fresh installations. On new deployments, the self-locking <code>/install</code> wizard generates unique 64-char secrets, initializes the database (or restores a backup with domain URL migration), creates the first Super Administrator, and locks setup permanently via <code>writable/installed.lock</code>.
                </p>
                <div class="maint-success-box">
                    <i class="fas fa-shield-alt nh-mr-6"></i>
                    All administrator accounts require mandatory TOTP Two-Factor Authentication (2FA). If this database was imported from a legacy local copy, confirm under <strong>Active Security Checkup</strong> above that zero test or legacy demo credentials remain active.
                </div>
            </div>

            <!-- Split View: Feature Directory & Interactive Flow Map -->
            <div class="maint-guide-split">
                <!-- Feature directory -->
                <div>
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-10">
                        <h4 class="maint-sub-title nh-m-0">
                            <i class="fas fa-map-marked-alt nh-c-primary nh-mr-6"></i>System Feature Directory
                        </h4>
                        <div class="maint-search-wrap">
                            <input type="text" id="maintFeatureSearchInput" aria-label="Search features" data-csp-keyup="filterFeatures" data-csp-arg0-type="value" placeholder="Search features..." class="maint-search-input">
                            <i class="fas fa-search maint-search-icon"></i>
                        </div>
                    </div>

                    <div class="guide-grid">
                        <!-- AI Career Suite -->
                        <div class="feature-guide-card">
                            <span class="maint-feature-icon nh-c-primary"><i class="fas fa-wand-magic-sparkles"></i></span>
                            <div>
                                <h5 class="feature-title maint-feature-title">AI Career Suite &amp; ATS</h5>
                                <p class="feature-desc maint-feature-desc">
                                    Job seeker dashboard containing the ATS Resume Builder, AI Resume Tailor, and structured Skill Assessments (multiple-choice or coding exams).
                                </p>
                                <span class="maint-feature-path">
                                    Path: Seeker Portal &gt; AI Tools Suite
                                </span>
                            </div>
                        </div>

                        <!-- Dynamic Menus -->
                        <div class="feature-guide-card">
                            <span class="maint-feature-icon nh-c-blue"><i class="fas fa-bars"></i></span>
                            <div>
                                <h5 class="feature-title maint-feature-title">Dynamic Navigation Menus</h5>
                                <p class="feature-desc maint-feature-desc">
                                    Manage public header, footer, seeker, and recruiter sidebars dynamically. Add, edit, delete, or drag-reorder navigation links.
                                </p>
                                <a href="<?= url('/admin/menus') ?>" class="maint-feature-link">
                                    Path: Admin &gt; System &gt; Menus <i class="fas fa-arrow-right nh-fs-10"></i>
                                </a>
                            </div>
                        </div>

                        <!-- Job Scrapers -->
                        <div class="feature-guide-card">
                            <span class="maint-feature-icon nh-c-green"><i class="fas fa-spider"></i></span>
                            <div>
                                <h5 class="feature-title maint-feature-title">Automated Job Scrapers</h5>
                                <p class="feature-desc maint-feature-desc">
                                    Google and LinkedIn job scrapers. Import batch configs, set keywords, run manual cron loops, and auto-populate the active jobs catalog.
                                </p>
                                <a href="<?= url('/admin/scrapers') ?>" class="maint-feature-link">
                                    Path: Admin &gt; System &gt; Job Scrapers <i class="fas fa-arrow-right nh-fs-10"></i>
                                </a>
                            </div>
                        </div>

                        <!-- Data Import & Export -->
                        <div class="feature-guide-card">
                            <span class="maint-feature-icon nh-c-amber"><i class="fas fa-exchange-alt"></i></span>
                            <div>
                                <h5 class="feature-title maint-feature-title">Data Import &amp; Export</h5>
                                <p class="feature-desc maint-feature-desc">
                                    Import or export 20 core entities (CSV/XLSX/JSON) and Site Settings JSON with column mapping, encoding normalization, dry-run preview, duplicate rules, batch revert, scheduled feeds, and secret sanitization.
                                </p>
                                <a href="<?= url('/admin/data-exchange') ?>" class="maint-feature-link">
                                    Path: Admin &gt; System &gt; Data Import &amp; Export <i class="fas fa-arrow-right nh-fs-10"></i>
                                </a>
                            </div>
                        </div>

                        <!-- Email Campaigns -->
                        <div class="feature-guide-card">
                            <span class="maint-feature-icon nh-c-danger"><i class="fas fa-envelope-open-text"></i></span>
                            <div>
                                <h5 class="feature-title maint-feature-title">Email Campaigns &amp; Automation</h5>
                                <p class="feature-desc maint-feature-desc">
                                    Compile campaigns targeting users by role, build automated automation drip funnels (e.g. on new signup), and schedule queue loops.
                                </p>
                                <a href="<?= url('/admin/email-queue') ?>" class="maint-feature-link">
                                    Path: Admin &gt; System &gt; Email Queue <i class="fas fa-arrow-right nh-fs-10"></i>
                                </a>
                            </div>
                        </div>

                        <!-- Maintenance & Security -->
                        <div class="feature-guide-card">
                            <span class="maint-feature-icon nh-c-indigo"><i class="fas fa-shield-alt"></i></span>
                            <div>
                                <h5 class="feature-title maint-feature-title">Security check &amp; DB Tools</h5>
                                <p class="feature-desc maint-feature-desc">
                                    Scan for server shells/vulnerabilities, backup/import database, prune orphan upload files, execute SQL migrations, and apply ZIP OTA upgrades.
                                </p>
                                <span class="maint-feature-path">
                                    Path: Admin &gt; System &gt; Maintenance (Here)
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Interactive Step-by-Step Flow Map -->
                <div>
                    <h4 class="maint-sub-title nh-mb-12">
                        <i class="fas fa-route nh-c-primary"></i>Interactive Flow Explorer
                    </h4>
                    
                    <!-- Flow Mini Toggles -->
                    <div class="nh-d-flex nh-gap-6 nh-mb-20 nh-flex-wrap">
                        <button type="button" data-csp-click="switchFlow" data-csp-arg0="scraper-flow" data-csp-arg1-type="this" class="flow-tab-btn active">Bulk Scraper</button>
                        <button type="button" data-csp-click="switchFlow" data-csp-arg0="ai-resume-flow" data-csp-arg1-type="this" class="flow-tab-btn">AI Resume</button>
                        <button type="button" data-csp-click="switchFlow" data-csp-arg0="update-flow" data-csp-arg1-type="this" class="flow-tab-btn">Updates &amp; Maintenance</button>
                    </div>

                    <!-- Flow Content 1: Scraper Flow -->
                    <div id="scraper-flow" class="flow-content">
                        <p class="maint-flow-summary">
                            <strong>Bulk Job Scraper Flow</strong>: Sequential operations for importing scrapers, running them, and managing crawled job records.
                        </p>
                        
                        <div class="flow-step">
                            <div class="flow-step-num">1</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Configure &amp; Download Template</strong>
                                <span class="maint-flow-step-desc">
                                    Navigate to <strong>System &gt; Job Scrapers</strong>. Click "Download Template" to get the standard CSV layout containing keywords and locations.
                                </span>
                            </div>
                        </div>

                        <div class="flow-step">
                            <div class="flow-step-num">2</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Bulk Import Scrapers</strong>
                                <span class="maint-flow-step-desc">
                                    Upload the configured CSV using the "Bulk Import Scrapers" file picker to register multiple scraping target feeds into the database.
                                </span>
                            </div>
                        </div>

                        <div class="flow-step">
                            <div class="flow-step-num">3</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Execute Crawler Loop</strong>
                                <span class="maint-flow-step-desc">
                                    Click "Run Scrapers" to initiate the scraping engine. Alternatively, configure the server cron or run <code>run_scraper_loop.bat</code> for automatic, background crawl loops.
                                </span>
                            </div>
                        </div>

                        <div class="flow-step">
                            <div class="flow-step-num">4</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Approve Scraped Jobs</strong>
                                <span class="maint-flow-step-desc">
                                    Go to <strong>System &gt; Job Moderation</strong> to review scraped listings. Admin can edit, categorize, approve (make public), or delete them.
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Flow Content 2: AI Resume Flow -->
                    <div id="ai-resume-flow" class="flow-content maint-hidden">
                        <p class="maint-flow-summary">
                            <strong>AI Resume Tailoring Flow</strong>: How candidates use the AI Career Suite to customize their resumes for specific job descriptions.
                        </p>

                        <div class="flow-step">
                            <div class="flow-step-num">1</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Candidate Onboarding</strong>
                                <span class="maint-flow-step-desc">
                                    Candidate logs in, navigates to <strong>My Profile</strong>, uploads their base resume (PDF/DOC), and fills in education, skills, and experience details.
                                </span>
                            </div>
                        </div>

                        <div class="flow-step">
                            <div class="flow-step-num">2</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Initiate AI Tailoring</strong>
                                <span class="maint-flow-step-desc">
                                    Candidate finds a job posting, clicks "Tailor Resume with AI". This launches the AI Tailor Wizard and pulls the target job description.
                                </span>
                            </div>
                        </div>

                        <div class="flow-step">
                            <div class="flow-step-num">3</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">AI Engine Analysis</strong>
                                <span class="maint-flow-step-desc">
                                    The AI engine parses keywords from the job description, compares them with the candidate's base CV, and optimizes experience summaries and skill phrases to maximize ATS score.
                                </span>
                            </div>
                        </div>

                        <div class="flow-step">
                            <div class="flow-step-num">4</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Download &amp; Apply</strong>
                                <span class="maint-flow-step-desc">
                                    Candidate reviews the tailored resume, exports it as an ATS-compliant PDF document, and submits it to the job application directly.
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Flow Content 3: Update & Maintenance Flow -->
                    <div id="update-flow" class="flow-content maint-hidden">
                        <p class="maint-flow-summary">
                            <strong>OTA Updates &amp; System Maintenance Flow</strong>: Steps for applying ZIP upgrades, running migrations, and scanning system security.
                        </p>

                        <div class="flow-step">
                            <div class="flow-step-num">1</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Upload Upgrade ZIP</strong>
                                <span class="maint-flow-step-desc">
                                    Upload the latest <code>nexhire_deploy.zip</code> in the "Apply System Upgrade" form, enter the version tag, and submit. Files are unpacked safely in-place.
                                </span>
                            </div>
                        </div>

                        <div class="flow-step">
                            <div class="flow-step-num">2</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Run Database Migrations</strong>
                                <span class="maint-flow-step-desc">
                                    If the update contains new tables or columns, click "Run All Pending" in the <strong>Migration Runner</strong>. This executes the schema changes safely without data loss.
                                </span>
                            </div>
                        </div>

                        <div class="flow-step">
                            <div class="flow-step-num">3</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Resolve Security &amp; Clean Storage</strong>
                                <span class="maint-flow-step-desc">
                                    Run the **Active Security Checkup** and click "Resolve Fixable Vulnerabilities" to prune exposed backups or block directories. Click "Prune Unused Uploads" to delete orphaned files.
                                </span>
                            </div>
                        </div>

                        <div class="flow-step">
                            <div class="flow-step-num">4</div>
                            <div>
                                <strong class="nh-fs-145 nh-c-text">Delete Migration Scripts</strong>
                                <span class="maint-flow-step-desc">
                                    For high security on live servers, click "Delete All Scripts" to remove <code>migrate_*.php</code> files from the server filesystem so malicious actors cannot execute them.
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Single Migration Safety Confirmation Modal -->
<div id="singleMigrationModal" role="dialog" aria-modal="true" aria-labelledby="singleMigrationModalTitle" aria-hidden="true" class="maint-modal-overlay maint-modal-overlay--soft">
    <div class="maint-modal-card maint-modal-card--sm">
        <div class="maint-modal-head maint-modal-head--compact">
            <h3 id="singleMigrationModalTitle" class="nh-m-0 nh-fs-17 nh-fw-700 nh-c-text">
                <i class="fas fa-shield-alt nh-c-amber nh-mr-8"></i>Confirm Migration Execution
            </h3>
            <button type="button" data-csp-click="closeSingleMigrationModal" aria-label="Close modal" class="maint-modal-close maint-modal-close--sm nh-modal-close-44">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form action="<?= url('/admin/maintenance/run-migration') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="script" id="singleMigrationScriptInput" value="">
            <div class="nh-p-18-24 nh-d-flex nh-flex-col nh-gap-14">
                <div class="nh-bg-sec nh-b-border nh-br-8 nh-p-10-14">
                    <span class="nh-d-block nh-fs-115 nh-tt-upper nh-fw-700 nh-c-muted nh-mb-4">Target Script</span>
                    <code id="singleMigrationScriptLabel" class="nh-fs-135 nh-c-text"></code>
                </div>
                <div class="maint-success-box">
                    <strong class="nh-c-text nh-d-block nh-mb-2">Automatic Safety Backup Active</strong>
                    A pre-migration database safety snapshot is taken before this script runs, and automatically rolled back if execution fails.
                </div>
                <div>
                    <label for="singleMigrationConfirmText" class="nh-d-block nh-fs-13 nh-fw-700 nh-c-amber-d nh-mb-6">
                        Type <code>MIGRATE</code> in all capital letters to confirm:
                    </label>
                    <input type="text" name="confirm_text" id="singleMigrationConfirmText" data-csp-input="checkSingleMigrationConfirm" placeholder="Type MIGRATE" autocomplete="off" required class="maint-confirm-input maint-confirm-input--full">
                </div>
            </div>
            <div class="maint-modal-foot maint-modal-foot--compact">
                <button type="button" class="btn btn-sm btn-outline" data-csp-click="closeSingleMigrationModal">Cancel</button>
                <button type="submit" id="singleMigrationSubmitBtn" class="btn btn-sm btn-primary maint-btn-disabled nh-fw-600" disabled>
                    <i class="fas fa-play nh-mr-4"></i> Backup &amp; Run Migration
                </button>
            </div>
        </form>
    </div>
</div>

<!-- JAVASCRIPT FOR TABS, SEARCH, AND COPY UTILS -->
<script nonce="<?= cspNonce() ?>">
(function () {
    'use strict';

    function switchTab(tabId, btn) {
        document.querySelectorAll('.tab-content').forEach(el => el.style.display = 'none');
        const target = document.getElementById(tabId);
        if (target) target.style.display = 'block';
        document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
        if (btn) btn.classList.add('active');
    }

    function switchFlow(flowId, btn) {
        document.querySelectorAll('.flow-content').forEach(el => el.style.display = 'none');
        const target = document.getElementById(flowId);
        if (target) target.style.display = 'block';
        document.querySelectorAll('.flow-tab-btn').forEach(el => el.classList.remove('active'));
        if (btn) btn.classList.add('active');
    }

    function copyToClipboard(text, btn) {
        if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
            if (typeof window.showToast === 'function') window.showToast('Clipboard API unavailable in this browser context.', 'warning');
            return;
        }
        navigator.clipboard.writeText(text).then(() => {
            if (btn) {
                const originalText = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check" style="color:#047857;"></i> Copied!';
                btn.style.borderColor = '#047857';
                setTimeout(() => {
                    btn.innerHTML = originalText;
                    btn.style.borderColor = '';
                }, 2000);
            }
            if (typeof window.showToast === 'function') window.showToast('Copied to clipboard.', 'success');
        }).catch(() => {
            if (typeof window.showToast === 'function') window.showToast('Failed to copy to clipboard.', 'error');
        });
    }

    function filterFeatures(query) {
        const q = String(query || '').toLowerCase();
        document.querySelectorAll('.feature-guide-card').forEach(card => {
            const titleEl = card.querySelector('.feature-title');
            const descEl = card.querySelector('.feature-desc');
            const title = titleEl ? titleEl.innerText.toLowerCase() : '';
            const desc = descEl ? descEl.innerText.toLowerCase() : '';
            card.style.display = (title.includes(q) || desc.includes(q)) ? 'block' : 'none';
        });
    }

    function toggleConfirmSubmit(inputId, btnId, expectedWord) {
        const inp = document.getElementById(inputId);
        const btn = document.getElementById(btnId);
        if (!inp || !btn) return;
        const ok = inp.value.trim() === expectedWord;
        btn.disabled = !ok;
        btn.style.opacity = ok ? '1' : '0.55';
        btn.style.cursor = ok ? 'pointer' : 'not-allowed';
    }

    function checkDbImportConfirm() {
        toggleConfirmSubmit('dbImportConfirmText', 'dbImportSubmitBtn', 'IMPORT');
    }

    function checkRunAllMigrationsConfirm() {
        toggleConfirmSubmit('runAllMigrationsConfirmText', 'runAllMigrationsSubmitBtn', 'MIGRATE');
    }

    function checkSingleMigrationConfirm() {
        toggleConfirmSubmit('singleMigrationConfirmText', 'singleMigrationSubmitBtn', 'MIGRATE');
    }

    function openSingleMigrationModal(btn) {
        const modal = document.getElementById('singleMigrationModal');
        const scriptInput = document.getElementById('singleMigrationScriptInput');
        const scriptLabel = document.getElementById('singleMigrationScriptLabel');
        const confirmInput = document.getElementById('singleMigrationConfirmText');
        if (!modal || !scriptInput || !scriptLabel || !btn) return;
        const scriptName = btn.getAttribute('data-migration-script') || '';
        scriptInput.value = scriptName;
        scriptLabel.textContent = scriptName;
        if (confirmInput) {
            confirmInput.value = '';
            checkSingleMigrationConfirm();
        }
        modal.style.display = 'flex';
        modal.setAttribute('aria-hidden', 'false');
        if (confirmInput) confirmInput.focus();
    }

    function closeSingleMigrationModal() {
        const modal = document.getElementById('singleMigrationModal');
        if (modal) {
            modal.style.display = 'none';
            modal.setAttribute('aria-hidden', 'true');
        }
    }

    function clearMigrationConsole() {
        const el = document.getElementById('migrationConsole');
        if (el) el.textContent = 'Console cleared.';
    }

    const singleModal = document.getElementById('singleMigrationModal');
    if (singleModal && !singleModal.dataset.maintBound) {
        singleModal.dataset.maintBound = '1';
        singleModal.addEventListener('click', function(e) {
            if (e.target === singleModal) closeSingleMigrationModal();
        });
    }

    const onEscapeMaint = function(e) {
        if (e.key === 'Escape') closeSingleMigrationModal();
    };
    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener(document, 'keydown', onEscapeMaint);
    } else if (!window.__nhMaintEscBound) {
        window.__nhMaintEscBound = true;
        document.addEventListener('keydown', onEscapeMaint);
    }

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            clearMigrationConsole: clearMigrationConsole,
            checkDbImportConfirm: checkDbImportConfirm,
            checkRunAllMigrationsConfirm: checkRunAllMigrationsConfirm,
            checkSingleMigrationConfirm: checkSingleMigrationConfirm,
            openSingleMigrationModal: openSingleMigrationModal,
            closeSingleMigrationModal: closeSingleMigrationModal,
            switchTab: switchTab,
            switchFlow: switchFlow,
            copyToClipboard: copyToClipboard,
            filterFeatures: filterFeatures
        });
    }
})();
</script>
