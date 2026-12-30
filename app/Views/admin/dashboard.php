<?php
$hour = (int) date('H');
if ($hour < 12) {
    $greeting = "Good Morning";
} elseif ($hour < 17) {
    $greeting = "Good Afternoon";
} else {
    $greeting = "Good Evening";
}

// Prepare JS chart data securely
$months = []; $seekersData = []; $recruitersData = [];
if (!empty($growthStats)) {
    foreach ($growthStats as $row) {
        $months[] = $row['month_label'];
        $seekersData[] = (int) $row['seekers'];
        $recruitersData[] = (int) $row['recruiters'];
    }
} else {
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'];
    $seekersData = [0, 0, 0, 0, 0, 0];
    $recruitersData = [0, 0, 0, 0, 0, 0];
}

$statusLabels = []; $statusCounts = [];
if (!empty($jobStatusStats)) {
    foreach ($jobStatusStats as $row) {
        $statusLabels[] = ucfirst($row['status']);
        $statusCounts[] = (int) $row['cnt'];
    }
} else {
    $statusLabels = ['Active', 'Draft', 'Closed'];
    $statusCounts = [0, 0, 0];
}
?>

<!-- Include self-hosted Chart.js Library (Pinned UMD Release v4.4.7) -->
<script id="chartJsCdn" nonce="<?= cspNonce() ?>" src="<?= asset('js/libs/chart.js@4.4.7/chart.umd.min.js') ?>" async></script>

<!-- Welcome Hero Banner -->
<div class="admin-welcome-hero animate-fade-in">
    <div class="admin-welcome-content">
        <div class="admin-welcome-avatar">
            <?php if (Session::get('user_photo')): ?>
                <img loading="lazy" decoding="async" src="<?= asset('uploads/' . Session::get('user_photo')) ?>" alt="Admin Profile" width="80" height="80">
            <?php else: ?>
                <?= e(getInitials(Session::get('user_name', 'A'))) ?>
            <?php endif; ?>
        </div>
        <div class="admin-welcome-text">
            <h1 id="admin-greeting-text" data-user="<?= e(Session::get('user_name', 'Administrator')) ?>"><?= e($greeting) ?>, <?= e(Session::get('user_name', 'Administrator')) ?>!</h1>
            <p>Welcome back. Here is a high-level overview of the <?= e(function_exists('siteBrandName') ? siteBrandName() : 'platform') ?> platform activity and system metrics.</p>
        </div>
    </div>
    <div class="admin-welcome-meta">
        <div class="system-status-pill">
            <span class="system-status-dot"></span>
            System Live & Operational
        </div>
        <div class="admin-welcome-time">
            <i class="far fa-calendar-alt nh-mr-6"></i><?= e(formatDate(time())) ?>
        </div>
    </div>
</div>

<?php $captchaWarn = class_exists('CaptchaService') ? CaptchaService::getAdminWarning() : null; ?>
<?php if ($captchaWarn): ?>
    <?php $isCapCrit = ($captchaWarn['severity'] ?? '') === 'critical'; ?>
    <?php $isLocalBypassBanner = !empty($captchaWarn['is_localhost_bypass']) && !CaptchaService::isProductionEnv() && CaptchaService::isLocalhostBypassActive(); ?>
    <?php if ($isLocalBypassBanner): ?>
    <div class="alert alert-warning animate-slide-up" style="background:#fffbeb; color:#92400e; border:1px solid #fde68a; border-radius:12px; padding:16px 20px; margin-bottom:24px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; box-shadow:0 2px 8px rgba(0,0,0,0.05);" role="alert">
        <div class="nh-d-flex nh-ai-center nh-gap-14 nh-min-w-0">
            <i class="fas fa-laptop-code nh-fs-24" style="color:#92400e;"></i>
            <div>
                <div class="nh-fw-700 nh-fs-14 nh-mb-2"><?= e($captchaWarn['title']) ?></div>
                <div style="font-size:12.5px; opacity:0.9;"><?= e($captchaWarn['message']) ?></div>
            </div>
        </div>
        <a href="<?= url('/admin/security?tab=recaptcha') ?>" class="btn btn-warning btn-sm" style="background:#b45309; color:#fff; border:none; padding:8px 16px; border-radius:8px; font-weight:700; text-decoration:none; flex-shrink:0;">
            <i class="fas fa-sliders-h"></i> Manage CAPTCHA
        </a>
    </div>
    <?php else: ?>
    <div class="alert <?= $isCapCrit ? 'alert-danger' : 'alert-warning' ?> animate-slide-up" style="background:<?= $isCapCrit ? '#fef2f2' : '#fff3cd' ?>; color:<?= $isCapCrit ? '#991b1b' : '#78350f' ?>; border:1px solid <?= $isCapCrit ? '#fecaca' : '#ffeeba' ?>; border-radius:12px; padding:16px 20px; margin-bottom:24px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; box-shadow:0 2px 8px rgba(0,0,0,0.05);" role="alert">
        <div class="nh-d-flex nh-ai-center nh-gap-14 nh-min-w-0">
            <i class="fas fa-shield-alt" style="font-size:24px; color:<?= $isCapCrit ? '#b91c1c' : '#92400e' ?>;"></i>
            <div>
                <div class="nh-fw-700 nh-fs-14 nh-mb-2"><?= e($captchaWarn['title']) ?></div>
                <div style="font-size:12.5px; opacity:0.9;"><?= e($captchaWarn['message']) ?></div>
            </div>
        </div>
        <a href="<?= url('/admin/security?tab=recaptcha') ?>" class="btn <?= $isCapCrit ? 'btn-danger' : 'btn-warning' ?> btn-sm" style="background:<?= $isCapCrit ? '#b91c1c' : '#92400e' ?>; color:#fff; border:none; padding:8px 16px; border-radius:8px; font-weight:700; text-decoration:none; flex-shrink:0;">
            <i class="fas fa-cog"></i> Configure CAPTCHA
        </a>
    </div>
    <?php endif; ?>
<?php endif; ?>

<?php if (!empty($systemHealth) && is_array($systemHealth)): ?>
<?php
    $shStatus = (string)($systemHealth['overall_status'] ?? 'healthy');
    $shBadge = $shStatus === 'critical' ? '#b91c1c' : ($shStatus === 'warning' ? '#92400e' : '#047857');
    $shBg = $shStatus === 'critical' ? '#fef2f2' : ($shStatus === 'warning' ? '#fffbeb' : '#ecfdf5');
    $shBorder = $shStatus === 'critical' ? '#fecaca' : ($shStatus === 'warning' ? '#fde68a' : '#a7f3d0');
    $shFreeMb = $systemHealth['disk']['free_mb'] ?? null;
    $shFailedEmails = (int)($systemHealth['email_queue']['failed'] ?? 0);
    $shPayAttn = (int)($systemHealth['payments']['needs_attention'] ?? 0) + (int)($systemHealth['payments']['refund_failed'] ?? 0);
    $shOverdueCrons = (int)($systemHealth['cron']['overdue_count'] ?? 0);
    $shNeverRunCrons = (int)($systemHealth['cron']['never_run_count'] ?? 0);
    $shLogErrs = (int)($systemHealth['logs']['recent_errors_24h'] ?? 0);
?>
<div class="dashboard-card nh-mb-20 animate-slide-up" id="adminSystemHealthPanel" style="border:1px solid <?= e($shBorder) ?>; background:var(--bg-card);">
    <div class="nh-d-flex nh-ai-center nh-jc-between nh-flex-wrap nh-gap-12 nh-mb-12">
        <div class="nh-d-flex nh-ai-center nh-gap-10">
            <span style="display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:700; color:<?= e($shBadge) ?>; background:<?= e($shBg) ?>;">
                <i class="fas fa-heartbeat"></i> System Health: <?= e(strtoupper($shStatus)) ?>
            </span>
            <span class="nh-fs-12 nh-c-muted">
                Disk Free: <strong><?= $shFreeMb !== null ? e(number_format((float)$shFreeMb, 1)) . ' MB' : 'Unknown' ?></strong>
            </span>
        </div>
        <div class="nh-d-flex nh-ai-center nh-gap-12 nh-flex-wrap nh-fs-12">
            <a href="<?= url('/admin/email-queue?tab=queue') ?>" class="<?= $shFailedEmails > 0 ? 'nh-c-danger nh-fw-700' : 'nh-c-muted' ?>">
                <i class="fas fa-envelope-open-text"></i> Failed Emails: <?= (int)$shFailedEmails ?>
            </a>
            <a href="<?= url('/admin/payments/attention') ?>" class="<?= $shPayAttn > 0 ? 'nh-c-danger nh-fw-700' : 'nh-c-muted' ?>">
                <i class="fas fa-exclamation-triangle"></i> Payment Alerts: <?= (int)$shPayAttn ?>
            </a>
            <a href="<?= url('/admin/maintenance') ?>" class="<?= ($shOverdueCrons > 0 || $shNeverRunCrons > 0) ? 'nh-c-warning nh-fw-700' : 'nh-c-muted' ?>">
                <i class="fas fa-clock"></i> Overdue Crons: <?= (int)$shOverdueCrons ?><?= $shNeverRunCrons > 0 ? ' · Never Run: ' . (int)$shNeverRunCrons : '' ?>
            </a>
            <a href="<?= url('/admin/system-logs') ?>" class="<?= $shLogErrs > 0 ? 'nh-c-warning nh-fw-700' : 'nh-c-muted' ?>">
                <i class="fas fa-file-alt"></i> 24h Log Errors: <?= (int)$shLogErrs ?>
            </a>
        </div>
    </div>
    <?php if (!empty($systemHealth['alerts'])): ?>
    <div class="nh-d-flex nh-flex-wrap nh-gap-8">
        <?php foreach ($systemHealth['alerts'] as $shAlert): ?>
            <a href="<?= url($shAlert['url'] ?? '/admin/maintenance') ?>" style="font-size:12px; padding:4px 10px; border-radius:6px; background:<?= e($shBg) ?>; color:<?= e($shBadge) ?>; text-decoration:none; border:1px solid <?= e($shBorder) ?>;">
                <strong><?= e($shAlert['title'] ?? 'Alert') ?>:</strong> <?= e($shAlert['message'] ?? '') ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Primary Stats KPI Grid -->
<div class="stats-grid animate-slide-up nh-mb-20">
    <div class="stat-card stat-card-custom primary">
        <div class="stat-card-icon"><i class="fas fa-users"></i></div>
        <div class="stat-card-value" id="admin-stat-total-users"><?= (int)$totalUsers ?></div>
        <div class="stat-card-label">Total Registered Users</div>
        <div class="stat-card-trend nh-fs-11 nh-c-muted nh-fw-400 nh-mt-10">
            <span><strong class="nh-c-primary-l" id="admin-stat-seekers-sub"><?= (int)$totalSeekers ?></strong> Seekers</span>
            <span style="margin: 0 6px;">•</span>
            <span><strong class="nh-c-accent" id="admin-stat-recruiters-sub"><?= (int)$totalRecruiters ?></strong> Recruiters</span>
        </div>
    </div>
    
    <div class="stat-card stat-card-custom accent">
        <div class="stat-card-icon"><i class="fas fa-user-tie"></i></div>
        <div class="stat-card-value" id="admin-stat-seekers"><?= (int)$totalSeekers ?></div>
        <div class="stat-card-label">Registered Job Seekers</div>
        <div class="stat-card-trend nh-fs-11 nh-c-muted nh-fw-400 nh-mt-10">
            <i class="fas fa-chart-line nh-c-accent nh-mr-4"></i>
            <span>Profile building & applying</span>
        </div>
    </div>
    
    <div class="stat-card stat-card-custom info">
        <div class="stat-card-icon"><i class="fas fa-building"></i></div>
        <div class="stat-card-value" id="admin-stat-recruiters"><?= (int)$totalRecruiters ?></div>
        <div class="stat-card-label">Registered Employers</div>
        <div class="stat-card-trend nh-fs-11 nh-c-muted nh-fw-400 nh-mt-10">
            <i class="fas fa-wallet" style="color: var(--info); margin-right: 4px;"></i>
            <span>Active subscription pipeline</span>
        </div>
    </div>
    
    <div class="stat-card stat-card-custom warning">
        <div class="stat-card-icon"><i class="fas fa-briefcase"></i></div>
        <div class="stat-card-value" id="admin-stat-total-jobs"><?= (int)$totalJobs ?></div>
        <div class="stat-card-label">Total Jobs Posted</div>
        <div class="stat-card-trend nh-fs-11 nh-c-muted nh-fw-400 nh-mt-10 nh-d-flex nh-ai-center nh-gap-8">
            <a href="<?= url('/admin/jobs?status=active') ?>" class="badge badge-success nh-fs-10 nh-p-2-6 nh-td-none" id="admin-stat-active-jobs"><?= (int)$activeJobs ?> Active</a>
            <a href="<?= url('/admin/jobs?status=pending_review') ?>" class="badge badge-warning nh-fs-10 nh-p-2-6 nh-td-none" id="admin-stat-pending-jobs"><?= (int)$pendingJobs ?> Pending</a>
        </div>
    </div>
</div>

<!-- Secondary Operational & Integrity KPI Grid -->
<link rel="stylesheet" href="<?= asset('css/admin/dashboard.css') ?>">
<div class="stats-grid animate-slide-up nh-gap-16 nh-mb-24" style="grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));">
    <a href="<?= url('/admin/reports') ?>" class="stat-card stat-card-custom" style="text-decoration:none; background: linear-gradient(135deg, rgba(16, 185, 129, 0.08), rgba(16, 185, 129, 0.02)); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 12px; transition: transform 0.2s, box-shadow 0.2s;">
        <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.15); color: #10b981;"><i class="fas fa-wallet"></i></div>
        <div class="stat-card-value nh-c-green" id="admin-stat-revenue" style="white-space:nowrap; font-size:clamp(1.15rem, 1.55vw, 1.55rem);"><?= e(formatCurrency((float)($grossRevenue ?? 0), 2)) ?></div>
        <div class="stat-card-label nh-fw-600">Platform Gross Revenue</div>
        <div class="stat-card-trend nh-fs-11 nh-c-muted nh-fw-400 nh-mt-10">
            <i class="fas fa-arrow-right nh-c-green nh-mr-4"></i>
            <span>Financial & P&L Reports →</span>
        </div>
    </a>
    
    <a href="<?= url('/admin/hiring-reports') ?>" class="stat-card stat-card-custom" style="text-decoration:none; background: linear-gradient(135deg, rgba(99, 102, 241, 0.08), rgba(99, 102, 241, 0.02)); border: 1px solid rgba(99, 102, 241, 0.25); border-radius: 12px; transition: transform 0.2s, box-shadow 0.2s;">
        <div class="stat-card-icon" style="background: rgba(99, 102, 241, 0.15); color: #6366f1;"><i class="fas fa-user-check"></i></div>
        <div class="stat-card-value nh-c-indigo" id="admin-stat-hires"><?= number_format($totalHires ?? 0) ?></div>
        <div class="stat-card-label nh-fw-600">Candidate Placements</div>
        <div class="stat-card-trend nh-fs-11 nh-c-muted nh-fw-400 nh-mt-10">
            <i class="fas fa-chart-line nh-c-indigo nh-mr-4"></i>
            <span>Hiring stats & salaries →</span>
        </div>
    </a>

    <a href="<?= url('/admin/fraud-reports') ?>" class="stat-card stat-card-custom" style="text-decoration:none; background: linear-gradient(135deg, rgba(239, 68, 68, 0.08), rgba(239, 68, 68, 0.02)); border: 1px solid rgba(239, 68, 68, 0.25); border-radius: 12px; transition: transform 0.2s, box-shadow 0.2s;">
        <div class="stat-card-icon" style="background: rgba(239, 68, 68, 0.15); color: #ef4444;"><i class="fas fa-shield-virus"></i></div>
        <div class="stat-card-value nh-c-red" id="admin-stat-fraud"><?= number_format($openFraudCount ?? 0) ?></div>
        <div class="stat-card-label nh-fw-600">Open Fraud Inquiries</div>
        <div class="stat-card-trend nh-fs-11 nh-c-muted nh-fw-400 nh-mt-10">
            <i class="fas fa-exclamation-triangle nh-c-red nh-mr-4"></i>
            <span>Inspect scam reports & abuse →</span>
        </div>
    </a>

    <a href="<?= url('/admin/companies') ?>" class="stat-card stat-card-custom" style="text-decoration:none; background: linear-gradient(135deg, rgba(245, 158, 11, 0.08), rgba(245, 158, 11, 0.02)); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: 12px; transition: transform 0.2s, box-shadow 0.2s;">
        <div class="stat-card-icon" style="background: rgba(245, 158, 11, 0.15); color: #f59e0b;"><i class="fas fa-id-card"></i></div>
        <div class="stat-card-value nh-c-amber" id="admin-stat-pending-kyc"><?= number_format($pendingKycCount ?? 0) ?></div>
        <div class="stat-card-label nh-fw-600">Pending Company KYCs</div>
        <div class="stat-card-trend nh-fs-11 nh-c-muted nh-fw-400 nh-mt-10">
            <i class="fas fa-certificate nh-c-amber nh-mr-4"></i>
            <span>Review verification documents →</span>
        </div>
    </a>

    <a href="<?= url('/admin/updates') ?>" class="stat-card stat-card-custom" style="text-decoration:none; background: linear-gradient(135deg, rgba(14, 165, 233, 0.08), rgba(14, 165, 233, 0.02)); border: 1px solid rgba(14, 165, 233, 0.25); border-radius: 12px; transition: transform 0.2s, box-shadow 0.2s;">
        <div class="stat-card-icon" style="background: rgba(14, 165, 233, 0.15); color: #0284c7;"><i class="fas fa-cloud-upload-alt"></i></div>
        <?php if (!empty($lastRemoteBackup['synced_at'])): ?>
            <div class="stat-card-value nh-c-text" id="admin-stat-remote-backup-synced" style="font-size:17px;"><?= e(ucwords(strtolower(str_replace('_', ' ', (string)($lastRemoteBackup['provider'] ?? 'Remote'))))) ?> Synced</div>
            <div class="stat-card-label nh-fw-600">Last Off-Site Backup</div>
            <div class="stat-card-trend nh-fs-11 nh-c-muted nh-fw-400 nh-mt-10" title="<?= e((string)($lastRemoteBackup['file'] ?? '')) ?>">
                <i class="fas fa-check-circle nh-c-success nh-mr-4"></i>
                <span><?= e(formatDateTime((string)$lastRemoteBackup['synced_at'])) ?> →</span>
            </div>
        <?php else: ?>
            <div class="stat-card-value nh-c-muted" id="admin-stat-remote-backup" style="font-size:17px;">Not Synced</div>
            <div class="stat-card-label nh-fw-600">Off-Site Backup Status</div>
            <div class="stat-card-trend nh-fs-11 nh-c-muted nh-fw-400 nh-mt-10">
                <i class="fas fa-cog nh-mr-4"></i>
                <span>Configure remote storage →</span>
            </div>
        <?php endif; ?>
    </a>
</div>

<!-- Interactive Analytics Charts Grid -->
<div class="charts-grid animate-slide-up">
    <!-- Platform Growth Curve -->
    <div class="dashboard-card chart-card">
        <div class="dashboard-card-header" style="margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid var(--border-color)">
            <h2 class="dashboard-card-title"><i class="fas fa-chart-area nh-c-primary nh-mr-8"></i> Platform Growth Trends</h2>
            <span class="nh-fs-12 nh-c-muted">User registrations (Last 6 Months)</span>
        </div>
        <div class="chart-card-body">
            <canvas id="growthChart" data-labels="<?= htmlspecialchars(json_encode($months ?? []), ENT_QUOTES, 'UTF-8') ?>" data-seekers="<?= htmlspecialchars(json_encode($seekersData ?? []), ENT_QUOTES, 'UTF-8') ?>" data-recruiters="<?= htmlspecialchars(json_encode($recruitersData ?? []), ENT_QUOTES, 'UTF-8') ?>"></canvas>
        </div>
    </div>

    <!-- Job Market Share doughnut -->
    <div class="dashboard-card chart-card">
        <div class="dashboard-card-header" style="margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid var(--border-color)">
            <h2 class="dashboard-card-title"><i class="fas fa-chart-pie nh-c-accent nh-mr-8"></i> Job Status Funnel</h2>
            <span class="nh-fs-12 nh-c-muted">Listing breakdown</span>
        </div>
        <div class="chart-card-body">
            <canvas id="jobStatusChart" data-labels="<?= htmlspecialchars(json_encode($statusLabels ?? []), ENT_QUOTES, 'UTF-8') ?>" data-counts="<?= htmlspecialchars(json_encode($statusCounts ?? []), ENT_QUOTES, 'UTF-8') ?>"></canvas>
        </div>
    </div>
</div>

<!-- Administrative Operations & Command Tree Hub -->
<div class="dashboard-card animate-slide-up" style="margin-bottom: 30px;">
    <div class="dashboard-card-header nh-mb-16 nh-d-flex nh-jc-between nh-ai-center">
        <h2 class="dashboard-card-title"><i class="fas fa-sitemap nh-c-primary nh-mr-8"></i> Administrative Command Hub & Reports Tree</h2>
        <span class="nh-fs-12 nh-c-muted">Direct unified access to all administrative dashboards</span>
    </div>
    <div class="grid grid-4 gap-3">
        <a href="<?= url('/admin/reports') ?>" class="glass-card text-center quick-control-card" style="text-decoration:none; padding: 20px; transition: 0.3s; display: block; --glow-color: rgba(16, 185, 129, 0.12); --border-glow: #10b981; border-radius: 12px;">
            <i class="fas fa-chart-line nh-fs-2r nh-c-green nh-mb-10 nh-d-block"></i>
            <span class="nh-fw-700 nh-c-text nh-fs-14">Financial Reports</span>
            <small class="nh-c-muted nh-fs-11 nh-d-block nh-mt-4">Gross revenue, margins & transactions</small>
        </a>
        <a href="<?= url('/admin/hiring-reports') ?>" class="glass-card text-center quick-control-card" style="text-decoration:none; padding: 20px; transition: 0.3s; display: block; --glow-color: rgba(99, 102, 241, 0.12); --border-glow: #6366f1; border-radius: 12px;">
            <i class="fas fa-user-check nh-fs-2r nh-c-indigo nh-mb-10 nh-d-block"></i>
            <span class="nh-fw-700 nh-c-text nh-fs-14">Hiring Analytics</span>
            <small class="nh-c-muted nh-fs-11 nh-d-block nh-mt-4">Recruiter placements & salary trends</small>
        </a>
        <a href="<?= url('/admin/fraud-reports') ?>" class="glass-card text-center quick-control-card" style="text-decoration:none; padding: 20px; transition: 0.3s; display: block; --glow-color: rgba(239, 68, 68, 0.12); --border-glow: #ef4444; border-radius: 12px; position: relative;">
            <span class="badge badge-danger" id="admin-hub-fraud-badge" style="position: absolute; top: 12px; right: 12px; font-size: 10px;<?= ($openFraudCount ?? 0) > 0 ? '' : ' display:none;' ?>"><?= (int)($openFraudCount ?? 0) ?> Active</span>
            <i class="fas fa-shield-virus nh-fs-2r nh-c-red nh-mb-10 nh-d-block"></i>
            <span class="nh-fw-700 nh-c-text nh-fs-14">Fraud & Abuse Watch</span>
            <small class="nh-c-muted nh-fs-11 nh-d-block nh-mt-4">Investigate fake jobs & scam reports</small>
        </a>
        <a href="<?= url('/admin/companies') ?>" class="glass-card text-center quick-control-card" style="text-decoration:none; padding: 20px; transition: 0.3s; display: block; --glow-color: rgba(245, 158, 11, 0.12); --border-glow: #f59e0b; border-radius: 12px; position: relative;">
            <span class="badge badge-warning" id="admin-hub-kyc-badge" style="position: absolute; top: 12px; right: 12px; font-size: 10px;<?= ($pendingKycCount ?? 0) > 0 ? '' : ' display:none;' ?>"><?= (int)($pendingKycCount ?? 0) ?> Unverified</span>
            <i class="fas fa-building nh-fs-2r nh-c-amber nh-mb-10 nh-d-block"></i>
            <span class="nh-fw-700 nh-c-text nh-fs-14">Employers & KYC</span>
            <small class="nh-c-muted nh-fs-11 nh-d-block nh-mt-4">Approve documents & verify badges</small>
        </a>
        <a href="<?= url('/admin/users') ?>" class="glass-card text-center quick-control-card" style="text-decoration:none; padding: 20px; transition: 0.3s; display: block; --glow-color: rgba(108, 99, 255, 0.12); --border-glow: var(--primary); border-radius: 12px;">
            <i class="fas fa-users-cog nh-fs-2r nh-c-primary nh-mb-10 nh-d-block"></i>
            <span class="nh-fw-700 nh-c-text nh-fs-14">User Management</span>
            <small class="nh-c-muted nh-fs-11 nh-d-block nh-mt-4">Candidate & recruiter accounts</small>
        </a>
        <a href="<?= url('/admin/jobs') ?>" class="glass-card text-center quick-control-card" style="text-decoration:none; padding: 20px; transition: 0.3s; display: block; --glow-color: rgba(14, 165, 233, 0.12); --border-glow: #0ea5e9; border-radius: 12px;">
            <i class="fas fa-briefcase" style="font-size:2rem; color:#0ea5e9; margin-bottom:10px; display:block"></i>
            <span class="nh-fw-700 nh-c-text nh-fs-14">Job Vacancies</span>
            <small class="nh-c-muted nh-fs-11 nh-d-block nh-mt-4">Approve, feature & manage postings</small>
        </a>
        <a href="<?= url('/admin/subscriptions') ?>" class="glass-card text-center quick-control-card" style="text-decoration:none; padding: 20px; transition: 0.3s; display: block; --glow-color: rgba(168, 85, 247, 0.12); --border-glow: #a855f7; border-radius: 12px;">
            <i class="fas fa-file-invoice-dollar" style="font-size:2rem; color:#a855f7; margin-bottom:10px; display:block"></i>
            <span class="nh-fw-700 nh-c-text nh-fs-14">Subscriptions & Sales</span>
            <small class="nh-c-muted nh-fs-11 nh-d-block nh-mt-4">Pricing packages, invoices & plans</small>
        </a>
        <a href="<?= url('/admin/maintenance') ?>" class="glass-card text-center quick-control-card" style="text-decoration:none; padding: 20px; transition: 0.3s; display: block; --glow-color: rgba(236, 72, 153, 0.12); --border-glow: #ec4899; border-radius: 12px;">
            <i class="fas fa-tools" style="font-size:2rem; color:#ec4899; margin-bottom:10px; display:block"></i>
            <span class="nh-fw-700 nh-c-text nh-fs-14">System Maintenance</span>
            <small class="nh-c-muted nh-fs-11 nh-d-block nh-mt-4">Backups, cache & database health</small>
        </a>
    </div>
</div>

<!-- Split Grid (Recent users & Live logs) -->
<div class="split-grid animate-slide-up">
    <!-- Left Column: Tabbed Lists -->
    <div class="dashboard-card nh-p-24">
        <div class="tabs-container">
            <button type="button" class="tab-btn active" data-csp-click="switchDashboardTab" data-csp-arg0="recent-users-tab" data-csp-arg1-type="this">Recent Registrations</button>
            <button type="button" class="tab-btn" data-csp-click="switchDashboardTab" data-csp-arg0="platform-stats-tab" data-csp-arg1-type="this">System Statistics</button>
        </div>

        <!-- Tab 1: Recent Users -->
        <div id="recent-users-tab" class="tab-content active">
            <div class="table-container nh-mt-10 nh-ovx-auto">
                <table class="table nh-w-100 nh-b-collapse nh-fs-11" style="table-layout:fixed;">
                    <thead>
                        <tr>
                            <th scope="col" style="padding:6px 4px; width:24%;">User</th>
                            <th scope="col" style="padding:6px 4px; width:28%;">Email</th>
                            <th scope="col" style="padding:6px 4px; width:16%;">Role</th>
                            <th scope="col" style="padding:6px 4px; width:14%;">Status</th>
                            <th scope="col" style="padding:6px 4px; width:18%; white-space:nowrap;">Registered</th>
                        </tr>
                    </thead>
                    <tbody id="admin-recent-users-tbody">
                    <?php if (!empty($recentUsers)): ?>
                        <?php foreach ($recentUsers as $u): ?>
                        <tr id="admin-user-row-<?= (int)$u['id'] ?>">
                            <td style="padding:6px 4px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><strong class="nh-c-text" title="<?= e($u['full_name']) ?>"><?= e($u['full_name']) ?></strong></td>
                            <td style="padding:6px 4px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><a href="mailto:<?= e($u['email']) ?>" class="nh-c-inherit nh-td-none" title="<?= e($u['email']) ?>"><?= e($u['email']) ?></a></td>
                            <td style="padding:6px 4px; white-space:nowrap;"><span class="badge badge-<?= $u['role'] === 'recruiter' ? 'info' : ($u['role'] === 'admin' ? 'purple' : 'primary') ?> nh-fs-10"><?= e(ucfirst($u['role'])) ?></span></td>
                            <td style="padding:6px 4px; white-space:nowrap;"><span class="badge <?= e(statusBadgeClass($u['status'])) ?> nh-fs-10"><?= e(ucfirst($u['status'])) ?></span></td>
                            <td style="padding:6px 4px; white-space:nowrap;"><?= timeAgo($u['created_at']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr id="admin-empty-users-row">
                            <td colspan="5" class="text-center nh-c-muted nh-p-20">No registered users found.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="nh-mt-20 nh-ta-right">
                <a href="<?= url('/admin/users') ?>" class="btn btn-outline btn-sm">Manage Users →</a>
            </div>
        </div>

        <!-- Tab 2: System Stats -->
        <div id="platform-stats-tab" class="tab-content">
            <div style="padding: 10px 0;">
                <div class="grid grid-2 gap-3">
                    <div class="glass-card nh-p-16">
                        <h3 class="nh-fs-13 nh-c-muted nh-tt-upper nh-mb-8">Job Applications</h3>
                        <div style="font-size: 24px; font-weight: 800; color: var(--info);" id="admin-stat-total-apps"><?= (int)$totalApps ?></div>
                        <p style="font-size: 12px; margin: 4px 0 0 0; color: var(--text-muted);">Total applicant profiles submitted</p>
                    </div>
                    <div class="glass-card nh-p-16">
                        <h3 class="nh-fs-13 nh-c-muted nh-tt-upper nh-mb-8">Active Job Listings</h3>
                        <div class="nh-fs-24 nh-fw-800 nh-c-success" id="admin-stat-system-active-jobs"><?= (int)$activeJobs ?></div>
                        <p style="font-size: 12px; margin: 4px 0 0 0; color: var(--text-muted);">Published and live vacancies</p>
                    </div>
                </div>
                <div class="glass-card nh-p-16 nh-mt-16">
                    <h3 class="nh-fs-13 nh-c-muted nh-tt-upper nh-mb-8">System Security & Sessions</h3>
                    <p style="font-size: 13px; color: var(--text-secondary); margin: 0 0 8px 0;">Secure administrative authentication via OTP verification is enforced system-wide.</p>
                    <div class="nh-fs-12 nh-c-muted nh-fw-500">
                        <i class="fas fa-shield-alt nh-c-success nh-mr-6"></i>CSRF protection enabled
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Recent Activity Logs -->
    <div class="dashboard-card nh-p-24">
        <div class="dashboard-card-header" style="margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-color)">
            <h2 class="dashboard-card-title"><i class="fas fa-history nh-c-primary nh-mr-8"></i> System Activity Log</h2>
            <a href="<?= url('/admin/activity-log') ?>" class="dashboard-card-action nh-fs-12">View All</a>
        </div>
        
        <div class="activity-timeline" id="admin-activity-timeline">
            <?php if (!empty($recentActivity)): ?>
                <?php foreach ($recentActivity as $log): ?>
                <?php
                // Choose tag color classes
                $act = strtolower($log['action']);
                $colorClass = 'info';
                if (str_contains($act, 'approved') || str_contains($act, 'verify') || str_contains($act, 'success')) {
                    $colorClass = 'success';
                } elseif (str_contains($act, 'delete') || str_contains($act, 'reject') || str_contains($act, 'fail')) {
                    $colorClass = 'danger';
                } elseif (str_contains($act, 'change') || str_contains($act, 'update') || str_contains($act, 'edit')) {
                    $colorClass = 'warning';
                } elseif (str_contains($act, 'create') || str_contains($act, 'post')) {
                    $colorClass = 'primary';
                }
                ?>
                <div class="timeline-item-custom <?= e($colorClass) ?>">
                    <span class="timeline-dot"></span>
                    <div class="timeline-content-custom">
                        <div class="timeline-header-custom"><?= e(ucwords(str_replace('_', ' ', $log['action']))) ?></div>
                        <div class="timeline-desc-custom"><?= e($log['description']) ?></div>
                        <div class="timeline-time-custom">
                            <i class="far fa-clock nh-mr-4"></i><?= timeAgo($log['created_at']) ?>
                            <?php if (!empty($log['full_name'])): ?>
                                by <span class="nh-fw-600 nh-c-sec"><?= e($log['full_name']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="text-center" style="color: var(--text-muted); padding: 40px 0;">No system logs recorded yet.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Interactive Chart & Real-Time Module -->
<script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/admin-dashboard.js') ?>" defer></script>
