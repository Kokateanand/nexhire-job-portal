<?php
/**
 * NexHire - Platform Reports & Analytics Hub (Admin)
 * Universal, responsive reports dashboard for Users, Jobs, Recruiters, Applications, Activity, and Executive Summary.
 */

$tab = $activeTab ?? 'summary';
$report = $reportData ?? [];
$filters = $filters ?? [];
$periods = $report['periods'] ?? [];
$totals = $report['totals'] ?? [];
$rows = $report['rows'] ?? [];

// Helper to preserve active query string for exports
$queryArray = array_merge($_GET, ['type' => $tab]);
$queryString = http_build_query($queryArray);
?>

<?= component('dashboard-header', [
    'title'       => 'Reports & Analytics Hub',
    'icon'        => 'fas fa-chart-line',
    'subtitle'    => 'Real-time performance metrics, user growth, recruitment pipelines, and audit logs.',
    'breadcrumbs' => [
        ['label' => 'Dashboard', 'url' => url('/admin/dashboard'), 'icon' => 'fas fa-th-large'],
        ['label' => 'Reports Hub']
    ],
    'actions'     => [
        ['label' => 'Data Exchange', 'url' => url('/admin/data-exchange'), 'icon' => 'fas fa-exchange-alt', 'class' => 'btn btn-outline btn-sm'],
        ['label' => 'Financial Reports', 'url' => url('/admin/reports?tab=financial'), 'icon' => 'fas fa-wallet', 'class' => 'btn btn-outline btn-sm']
    ]
]) ?>

<link rel="stylesheet" href="<?= asset('css/admin/reports-hub.css') ?>">

<!-- Report Navigation Tabs -->
<div class="reports-nav-tabs">
    <a href="<?= url('/admin/reports?tab=summary') ?>" class="reports-tab-link <?= $tab === 'summary' ? 'active' : '' ?>">
        <i class="fas fa-chart-pie"></i> Executive Summary
    </a>
    <a href="<?= url('/admin/reports?tab=users') ?>" class="reports-tab-link <?= $tab === 'users' ? 'active' : '' ?>">
        <i class="fas fa-users"></i> Users Growth
    </a>
    <a href="<?= url('/admin/reports?tab=jobs') ?>" class="reports-tab-link <?= $tab === 'jobs' ? 'active' : '' ?>">
        <i class="fas fa-briefcase"></i> Jobs Performance
    </a>
    <a href="<?= url('/admin/reports?tab=recruiters') ?>" class="reports-tab-link <?= $tab === 'recruiters' ? 'active' : '' ?>">
        <i class="fas fa-user-tie"></i> Recruiters & Employers
    </a>
    <a href="<?= url('/admin/reports?tab=applications') ?>" class="reports-tab-link <?= $tab === 'applications' ? 'active' : '' ?>">
        <i class="fas fa-file-signature"></i> Applications Pipeline
    </a>
    <a href="<?= url('/admin/reports?tab=activity') ?>" class="reports-tab-link <?= $tab === 'activity' ? 'active' : '' ?>">
        <i class="fas fa-shield-alt"></i> Activity & Audit Trail
    </a>
    <a href="<?= url('/admin/reports?tab=financial') ?>" class="reports-tab-link <?= $tab === 'financial' ? 'active' : '' ?>">
        <i class="fas fa-wallet"></i> Financial & Billing
    </a>
</div>

<!-- ========================================================================= -->
<!-- TAB: SUMMARY DASHBOARD -->
<!-- ========================================================================= -->
<?php if ($tab === 'summary'): ?>
    <?php
    $cards = $report['cards'] ?? [];
    $timeline = $report['timeline'] ?? [];
    $daysVal = (int)($days ?? 30);
    ?>

    <!-- Period Presets Bar -->
    <div class="card mb-3">
        <div class="card-body" style="padding: 14px 20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
            <div class="nh-fs-13 nh-fw-600 nh-c-sec">
                <i class="fas fa-calendar-alt text-primary"></i> Comparing Performance Over:
            </div>
            <div class="nh-d-flex nh-flex-wrap nh-gap-8">
                <a href="<?= url('/admin/reports?tab=summary&days=7') ?>" class="btn <?= $daysVal === 7 ? 'btn-primary' : 'btn-outline' ?> btn-sm">Last 7 Days</a>
                <a href="<?= url('/admin/reports?tab=summary&days=30') ?>" class="btn <?= $daysVal === 30 ? 'btn-primary' : 'btn-outline' ?> btn-sm">Last 30 Days</a>
                <a href="<?= url('/admin/reports?tab=summary&days=90') ?>" class="btn <?= $daysVal === 90 ? 'btn-primary' : 'btn-outline' ?> btn-sm">Last 90 Days</a>
            </div>
            <div class="report-export-btn-group nh-d-flex nh-flex-wrap nh-gap-6">
                <a href="<?= e(url('/admin/reports/export?' . $queryString . '&format=csv')) ?>" class="btn btn-outline btn-sm"><i class="fas fa-file-csv"></i> CSV</a>
                <a href="<?= e(url('/admin/reports/export?' . $queryString . '&format=xlsx')) ?>" class="btn btn-outline btn-sm" style="border-color:#047857; color:#047857;"><i class="fas fa-file-excel"></i> Excel</a>
                <a href="<?= e(url('/admin/reports/export?' . $queryString . '&format=pdf')) ?>" class="btn btn-outline btn-sm" style="border-color:#b91c1c; color:#b91c1c;"><i class="fas fa-file-pdf"></i> PDF</a>
                <a href="<?= e(url('/admin/reports/export?' . $queryString . '&format=print')) ?>" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Print</a>
            </div>
        </div>
    </div>

    <!-- Summary KPI Cards -->
    <div class="grid grid-4 gap-3 mb-3">
        <?php foreach ($cards as $k => $c): ?>
            <?php
            $d = $c['delta'] ?? ['percentage' => 0, 'direction' => 'flat'];
            $dClass = $d['direction'] === 'up' ? 'delta-up' : ($d['direction'] === 'down' ? 'delta-down' : 'delta-flat');
            $dIcon = $d['direction'] === 'up' ? 'fa-arrow-up' : ($d['direction'] === 'down' ? 'fa-arrow-down' : 'fa-minus');
            ?>
            <div class="card nh-p-16">
                <div class="nh-d-flex nh-jc-between nh-ai-start">
                    <div>
                        <div class="nh-fs-12 nh-fw-600 nh-c-muted nh-tt-upper nh-ls-05"><?= htmlspecialchars($c['label']) ?></div>
                        <div style="font-size:26px; font-weight:800; color:var(--text-primary); margin:6px 0 2px 0;"><?= number_format($c['total']) ?></div>
                    </div>
                    <div style="width:42px; height:42px; border-radius:10px; background:rgba(108, 99, 255, 0.12); display:flex; align-items:center; justify-content:center; color:var(--primary); font-size:18px;">
                        <i class="<?= htmlspecialchars($c['icon']) ?>"></i>
                    </div>
                </div>
                <div class="nh-d-flex nh-ai-center nh-gap-8">
                    <span class="delta-badge <?= e($dClass) ?>">
                        <i class="fas <?= e($dIcon) ?>"></i> <?= ($d['percentage'] > 0 ? '+' : '') . (float)$d['percentage'] ?>%
                    </span>
                    <span class="nh-fs-11 nh-c-muted">vs prior <?= (int)$daysVal ?>d</span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Interactive Trend Timeline Chart -->
    <div class="card mb-3">
        <div class="card-header nh-d-flex nh-jc-between nh-ai-center">
            <h3><i class="fas fa-chart-area text-primary"></i> Activity Trend (Daily Breakdown - Past <?= (int)$daysVal ?> Days)</h3>
            <div class="nh-d-flex nh-gap-16 nh-fs-12 nh-fw-600">
                <span class="nh-d-iflex nh-ai-center nh-gap-6"><span style="width:10px; height:10px; border-radius:2px; background:var(--primary);"></span> Registrations</span>
                <span class="nh-d-iflex nh-ai-center nh-gap-6"><span style="width:10px; height:10px; border-radius:2px; background:#3B82F6;"></span> Jobs Posted</span>
                <span class="nh-d-iflex nh-ai-center nh-gap-6"><span style="width:10px; height:10px; border-radius:2px; background:var(--accent);"></span> Applications</span>
            </div>
        </div>
        <div class="card-body">
            <?php
            $maxVal = 1;
            foreach ($timeline as $t) {
                $maxVal = max($maxVal, $t['users'], $t['jobs'], $t['applications']);
            }
            ?>
            <div tabindex="0" role="region" aria-label="Daily activity timeline chart" style="display:flex; align-items:flex-end; height:220px; gap:4px; padding:10px 0; border-bottom:1px solid var(--border-color); overflow-x:auto;">
                <?php foreach ($timeline as $t): ?>
                    <div class="chart-bar-wrap" title="<?= e($t['date']) ?>: <?= (int)$t['users'] ?> Users, <?= (int)$t['jobs'] ?> Jobs, <?= (int)$t['applications'] ?> Applications">
                        <div style="display:flex; gap:2px; align-items:flex-end; height:100%; width:100%; justify-content:center;">
                            <div style="width:6px; background:var(--primary); height:<?= max(4, ($t['users'] / $maxVal) * 180) ?>px; border-radius:3px 3px 0 0;"></div>
                            <div style="width:6px; background:#3B82F6; height:<?= max(4, ($t['jobs'] / $maxVal) * 180) ?>px; border-radius:3px 3px 0 0;"></div>
                            <div style="width:6px; background:var(--accent); height:<?= max(4, ($t['applications'] / $maxVal) * 180) ?>px; border-radius:3px 3px 0 0;"></div>
                        </div>
                        <span class="nh-fs-9 nh-c-muted nh-mt-6 nh-ws-nowrap"><?= e($t['label']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

<!-- ========================================================================= -->
<!-- TAB: DETAILED TABULAR REPORTS (USERS, JOBS, RECRUITERS, APPS, ACTIVITY) -->
<!-- ========================================================================= -->
<?php else: ?>

    <!-- Responsive Filter Bar -->
    <div class="card mb-3">
        <div class="card-header">
            <h3><i class="fas fa-filter text-primary"></i> Filter <?= e(ucfirst($tab)) ?> Report</h3>
        </div>
        <div class="card-body">
            <form method="GET" action="<?= url('/admin/reports') ?>" class="filter-form-grid">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">

                <div>
                    <label for="reportDateFrom" class="form-label nh-fs-12 nh-fw-600">Date From</label>
                    <input id="reportDateFrom" type="date" name="date_from" value="<?= htmlspecialchars($periods['date_from'] ?? ($filters['date_from'] ?? '')) ?>" class="form-control form-control-sm">
                </div>

                <div>
                    <label for="reportDateTo" class="form-label nh-fs-12 nh-fw-600">Date To</label>
                    <input id="reportDateTo" type="date" name="date_to" value="<?= htmlspecialchars($periods['date_to'] ?? ($filters['date_to'] ?? '')) ?>" class="form-control form-control-sm">
                </div>

                <?php if ($tab === 'users'): ?>
                    <div>
                        <label class="form-label nh-fs-12 nh-fw-600">User Role</label>
                        <select name="user_role" aria-label="Filter by user role" class="form-control form-control-sm">
                            <option value="all">All Roles</option>
                            <option value="jobseeker" <?= ($filters['user_role'] ?? '') === 'jobseeker' ? 'selected' : '' ?>>Job Seeker</option>
                            <option value="recruiter" <?= ($filters['user_role'] ?? '') === 'recruiter' ? 'selected' : '' ?>>Recruiter</option>
                            <option value="admin" <?= ($filters['user_role'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrator</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label nh-fs-12 nh-fw-600">Status</label>
                        <select name="status" aria-label="Filter by status" class="form-control form-control-sm">
                            <option value="all">All Statuses</option>
                            <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="unverified" <?= ($filters['status'] ?? '') === 'unverified' ? 'selected' : '' ?>>Unverified</option>
                            <option value="suspended" <?= ($filters['status'] ?? '') === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                            <option value="banned" <?= ($filters['status'] ?? '') === 'banned' ? 'selected' : '' ?>>Banned</option>
                        </select>
                    </div>
                <?php elseif ($tab === 'jobs'): ?>
                    <div>
                        <label class="form-label nh-fs-12 nh-fw-600">Category</label>
                        <select name="category_id" aria-label="Filter by category" class="form-control form-control-sm">
                            <option value="all">All Categories</option>
                            <?php foreach (($categories ?? []) as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" <?= ((string)($filters['category_id'] ?? '') === (string)$cat['id']) ? 'selected' : '' ?>><?= htmlspecialchars($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label nh-fs-12 nh-fw-600">Location / City</label>
                        <select name="location" aria-label="Filter by location" class="form-control form-control-sm">
                            <option value="all">All Locations</option>
                            <?php foreach (($citiesList ?? []) as $ct): ?>
                                <option value="<?= htmlspecialchars($ct) ?>" <?= (($filters['location'] ?? '') === $ct) ? 'selected' : '' ?>><?= htmlspecialchars($ct) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label nh-fs-12 nh-fw-600">Recruiter</label>
                        <select name="recruiter_id" aria-label="Filter by recruiter" class="form-control form-control-sm">
                            <option value="all">All Recruiters</option>
                            <?php foreach (($recruitersList ?? []) as $rec): ?>
                                <option value="<?= (int)$rec['id'] ?>" <?= ((string)($filters['recruiter_id'] ?? '') === (string)$rec['id']) ? 'selected' : '' ?>><?= htmlspecialchars($rec['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label nh-fs-12 nh-fw-600">Job Status</label>
                        <select name="status" aria-label="Filter by status" class="form-control form-control-sm">
                            <option value="all">All Statuses</option>
                            <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="expired" <?= ($filters['status'] ?? '') === 'expired' ? 'selected' : '' ?>>Expired</option>
                            <option value="closed" <?= ($filters['status'] ?? '') === 'closed' ? 'selected' : '' ?>>Closed</option>
                            <option value="draft" <?= ($filters['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option>
                        </select>
                    </div>
                <?php elseif ($tab === 'recruiters'): ?>
                    <div>
                        <label class="form-label nh-fs-12 nh-fw-600">Verification Status</label>
                        <select name="status" aria-label="Filter by status" class="form-control form-control-sm">
                            <option value="all">All Statuses</option>
                            <option value="verified" <?= ($filters['status'] ?? '') === 'verified' ? 'selected' : '' ?>>Verified / Approved</option>
                            <option value="pending" <?= ($filters['status'] ?? '') === 'pending' ? 'selected' : '' ?>>Pending Verification</option>
                            <option value="suspended" <?= ($filters['status'] ?? '') === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                        </select>
                    </div>
                <?php elseif ($tab === 'applications'): ?>
                    <div>
                        <label class="form-label nh-fs-12 nh-fw-600">Job Posting</label>
                        <select name="job_id" aria-label="Filter by job" class="form-control form-control-sm">
                            <option value="all">All Jobs</option>
                            <?php foreach (($jobsList ?? []) as $j): ?>
                                <option value="<?= (int)$j['id'] ?>" <?= ((string)($filters['job_id'] ?? '') === (string)$j['id']) ? 'selected' : '' ?>><?= htmlspecialchars($j['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label nh-fs-12 nh-fw-600">Status</label>
                        <select name="status" aria-label="Filter by status" class="form-control form-control-sm">
                            <option value="all">All Statuses</option>
                            <option value="applied" <?= ($filters['status'] ?? '') === 'applied' ? 'selected' : '' ?>>Applied</option>
                            <option value="under_review" <?= ($filters['status'] ?? '') === 'under_review' ? 'selected' : '' ?>>Under Review</option>
                            <option value="shortlisted" <?= ($filters['status'] ?? '') === 'shortlisted' ? 'selected' : '' ?>>Shortlisted</option>
                            <option value="interview" <?= ($filters['status'] ?? '') === 'interview' ? 'selected' : '' ?>>Interview Scheduled</option>
                            <option value="hired" <?= ($filters['status'] ?? '') === 'hired' ? 'selected' : '' ?>>Hired / Joined</option>
                            <option value="rejected" <?= ($filters['status'] ?? '') === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                        </select>
                    </div>
                <?php elseif ($tab === 'activity'): ?>
                    <div>
                        <label class="form-label nh-fs-12 nh-fw-600">Activity Type</label>
                        <select name="activity_type" aria-label="Filter by activity type" class="form-control form-control-sm">
                            <option value="all">All Activity</option>
                            <option value="logins" <?= ($filters['activity_type'] ?? '') === 'logins' ? 'selected' : '' ?>>Logins (Success)</option>
                            <option value="failed_logins" <?= ($filters['activity_type'] ?? '') === 'failed_logins' ? 'selected' : '' ?>>Failed Logins</option>
                            <option value="imports" <?= ($filters['activity_type'] ?? '') === 'imports' ? 'selected' : '' ?>>Data Imports</option>
                            <option value="exports" <?= ($filters['activity_type'] ?? '') === 'exports' ? 'selected' : '' ?>>Data Exports</option>
                            <option value="backups" <?= ($filters['activity_type'] ?? '') === 'backups' ? 'selected' : '' ?>>System Backups</option>
                        </select>
                    </div>
                <?php endif; ?>

                <div>
                    <label for="hubSearchKeyword" class="form-label nh-fs-12 nh-fw-600">Search Keyword</label>
                    <input id="hubSearchKeyword" type="text" name="q" value="<?= htmlspecialchars($filters['q'] ?? '') ?>" placeholder="Search term..." class="form-control form-control-sm">
                </div>

                <div class="nh-d-flex nh-gap-8">
                    <button type="submit" class="btn btn-primary btn-sm nh-flex-1"><i class="fas fa-search"></i> Filter</button>
                    <a href="<?= e(url('/admin/reports?tab=' . $tab)) ?>" class="btn btn-outline btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Summary KPI Metric Cards (Totals Equal Sum of Rows) -->
    <div class="grid grid-4 gap-3 mb-3">
        <?php if ($tab === 'users'): ?>
            <?= component('stat-card', ['title' => 'Total Users in Period', 'value' => number_format($totals['total_users'] ?? 0), 'icon' => 'fas fa-users', 'variant' => 'primary']) ?>
            <?= component('stat-card', ['title' => 'Active Users', 'value' => number_format($totals['active_users'] ?? 0), 'icon' => 'fas fa-user-check', 'variant' => 'accent']) ?>
            <?= component('stat-card', ['title' => 'Inactive / Pending', 'value' => number_format($totals['inactive_users'] ?? 0), 'icon' => 'fas fa-user-clock', 'variant' => 'warning']) ?>
            <?= component('stat-card', ['title' => 'Blocked / Suspended', 'value' => number_format($totals['blocked_users'] ?? 0), 'icon' => 'fas fa-user-slash', 'variant' => 'secondary']) ?>
        <?php elseif ($tab === 'jobs'): ?>
            <?= component('stat-card', ['title' => 'Total Jobs Posted', 'value' => number_format($totals['total_jobs'] ?? 0), 'icon' => 'fas fa-briefcase', 'variant' => 'primary']) ?>
            <?= component('stat-card', ['title' => 'Active Postings', 'value' => number_format($totals['active_jobs'] ?? 0), 'icon' => 'fas fa-check-circle', 'variant' => 'accent']) ?>
            <?= component('stat-card', ['title' => 'Total Views', 'value' => number_format($totals['total_views'] ?? 0), 'icon' => 'fas fa-eye', 'variant' => 'info']) ?>
            <?= component('stat-card', ['title' => 'Total Applications', 'value' => number_format($totals['total_applications'] ?? 0), 'icon' => 'fas fa-file-signature', 'variant' => 'warning']) ?>
        <?php elseif ($tab === 'recruiters'): ?>
            <?= component('stat-card', ['title' => 'Total Recruiters', 'value' => number_format($totals['total_recruiters'] ?? 0), 'icon' => 'fas fa-user-tie', 'variant' => 'primary']) ?>
            <?= component('stat-card', ['title' => 'Verified Employers', 'value' => number_format($totals['verified_recruiters'] ?? 0), 'icon' => 'fas fa-building-circle-check', 'variant' => 'accent']) ?>
            <?= component('stat-card', ['title' => 'Total Jobs Posted', 'value' => number_format($totals['total_jobs_posted'] ?? 0), 'icon' => 'fas fa-briefcase', 'variant' => 'info']) ?>
            <?= component('stat-card', ['title' => 'Applications Received', 'value' => number_format($totals['total_apps_received'] ?? 0), 'icon' => 'fas fa-inbox', 'variant' => 'warning']) ?>
        <?php elseif ($tab === 'applications'): ?>
            <?= component('stat-card', ['title' => 'Total Applications', 'value' => number_format($totals['total_applications'] ?? 0), 'icon' => 'fas fa-file-signature', 'variant' => 'primary']) ?>
            <?= component('stat-card', ['title' => 'Under Review', 'value' => number_format($totals['under_review'] ?? 0), 'icon' => 'fas fa-hourglass-half', 'variant' => 'warning']) ?>
            <?= component('stat-card', ['title' => 'Shortlisted / Interviews', 'value' => number_format(($totals['shortlisted'] ?? 0) + ($totals['interviews'] ?? 0)), 'icon' => 'fas fa-user-check', 'variant' => 'info']) ?>
            <?= component('stat-card', ['title' => 'Hired / Placed', 'value' => number_format($totals['hired'] ?? 0), 'icon' => 'fas fa-handshake', 'variant' => 'accent']) ?>
        <?php elseif ($tab === 'activity'): ?>
            <?= component('stat-card', ['title' => 'Total Events in Period', 'value' => number_format($totals['total_events'] ?? 0), 'icon' => 'fas fa-list', 'variant' => 'primary']) ?>
            <?= component('stat-card', ['title' => 'Successful Logins', 'value' => number_format($totals['logins'] ?? 0), 'icon' => 'fas fa-sign-in-alt', 'variant' => 'accent']) ?>
            <?= component('stat-card', ['title' => 'Failed Login Attempts', 'value' => number_format($totals['failed_logins'] ?? 0), 'icon' => 'fas fa-user-lock', 'variant' => 'secondary']) ?>
            <?= component('stat-card', ['title' => 'Data Imports & Exports', 'value' => number_format(($totals['imports'] ?? 0) + ($totals['exports'] ?? 0)), 'icon' => 'fas fa-exchange-alt', 'variant' => 'info']) ?>
        <?php endif; ?>
    </div>

    <!-- Data Table Card with Export Button Group -->
    <div class="card">
        <div class="card-header nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
            <div>
                <h3 class="nh-m-0"><i class="fas fa-table text-primary"></i> <?= e(ucfirst($tab)) ?> Records (<?= count($rows) ?><?= ($tab === 'activity' && ($totals['total_events'] ?? 0) > count($rows)) ? (' of ' . number_format((int)$totals['total_events']) . ' total') : '' ?>)</h3>
                <?php if (!empty($totals['delta'])): ?>
                    <span class="delta-badge <?= $totals['delta']['direction'] === 'up' ? 'delta-up' : ($totals['delta']['direction'] === 'down' ? 'delta-down' : 'delta-flat') ?>">
                        <i class="fas <?= $totals['delta']['direction'] === 'up' ? 'fa-arrow-up' : ($totals['delta']['direction'] === 'down' ? 'fa-arrow-down' : 'fa-minus') ?>"></i>
                        <?= ($totals['delta']['percentage'] > 0 ? '+' : '') . (float)$totals['delta']['percentage'] ?>% vs previous period
                    </span>
                <?php endif; ?>
            </div>

            <div class="report-export-btn-group nh-d-iflex nh-gap-6 nh-ai-center nh-flex-wrap">
                <span class="nh-fs-12 nh-fw-600 nh-c-muted nh-mr-4"><i class="fas fa-download"></i> Download:</span>
                <a href="<?= e(url('/admin/reports/export?' . $queryString . '&format=csv')) ?>" class="btn btn-outline btn-sm"><i class="fas fa-file-csv"></i> CSV</a>
                <a href="<?= e(url('/admin/reports/export?' . $queryString . '&format=xlsx')) ?>" class="btn btn-outline btn-sm" style="border-color:#047857; color:#047857;"><i class="fas fa-file-excel"></i> Excel</a>
                <a href="<?= e(url('/admin/reports/export?' . $queryString . '&format=pdf')) ?>" class="btn btn-outline btn-sm" style="border-color:#b91c1c; color:#b91c1c;"><i class="fas fa-file-pdf"></i> PDF</a>
                <a href="<?= e(url('/admin/reports/export?' . $queryString . '&format=print')) ?>" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Print / PDF</a>
            </div>
        </div>

        <div class="card-body nh-p-0">
            <?php if (empty($rows)): ?>
                <div class="empty-state" style="padding:48px 20px; text-align:center;">
                    <i class="fas fa-folder-open fa-3x text-muted mb-3" style="opacity:0.4;"></i>
                    <h4 class="nh-c-text nh-mb-6">No Records Found</h4>
                    <p class="text-muted nh-maxw-400" style="margin:0 auto">No <?= htmlspecialchars($tab) ?> matched your active filter criteria. Try adjusting the date range or removing specific filters.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive" tabindex="0">
                    <table class="data-table nh-w-100 nh-b-collapse">
                        <thead>
                            <tr class="nh-bg-sec nh-bb-border">
                                <?php foreach (($report['headers'] ?? []) as $h): ?>
                                    <th scope="col" class="nh-p-12-16 nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper nh-ls-05"><?= htmlspecialchars($h) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr style="border-bottom:1px solid var(--border-color); transition:background 0.15s ease;">
                                    <?php if ($tab === 'users'): ?>
                                        <td class="nh-p-12-16 nh-fw-600">#<?= (int)$r['id'] ?></td>
                                        <td class="nh-p-12-16 nh-fw-600 nh-c-text"><?= htmlspecialchars($r['full_name']) ?></td>
                                        <td class="nh-p-12-16 nh-c-sec"><?= htmlspecialchars($r['email']) ?></td>
                                        <td class="nh-p-12-16 nh-c-muted"><?= htmlspecialchars($r['mobile'] ?: '—') ?></td>
                                        <td class="nh-p-12-16"><span class="badge badge-outline"><?= e(ucfirst($r['role'])) ?></span></td>
                                        <td class="nh-p-12-16">
                                            <span class="badge <?= $r['status'] === 'active' ? 'badge-success' : (in_array($r['status'], ['suspended', 'banned']) ? 'badge-danger' : 'badge-warning') ?>">
                                                <?= e(ucfirst($r['status'])) ?>
                                            </span>
                                        </td>
                                        <td class="nh-p-12-16 nh-fs-12 nh-c-muted"><?= e(formatDateTime((string)$r['created_at'])) ?></td>
                                        <td class="nh-p-12-16 nh-fs-12 nh-c-muted"><?= $r['last_login_at'] ? e(formatDateTime((string)$r['last_login_at'])) : '—' ?></td>

                                    <?php elseif ($tab === 'jobs'): ?>
                                        <td class="nh-p-12-16 nh-fw-600">#<?= (int)$r['id'] ?></td>
                                        <td class="nh-p-12-16 nh-fw-600 nh-c-text"><?= htmlspecialchars($r['title']) ?></td>
                                        <td class="nh-p-12-16"><?= htmlspecialchars($r['company_name']) ?></td>
                                        <td class="nh-p-12-16 nh-c-muted"><?= htmlspecialchars($r['recruiter_name'] ?: 'Direct') ?></td>
                                        <td class="nh-p-12-16"><span class="badge badge-outline"><?= htmlspecialchars($r['category_name']) ?></span></td>
                                        <td class="nh-p-12-16 nh-c-muted"><?= htmlspecialchars($r['city'] ?: ($r['location_text'] ?: 'Flexible')) ?></td>
                                        <td class="nh-p-12-16"><span class="badge <?= $r['status'] === 'active' ? 'badge-success' : 'badge-secondary' ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                                        <td class="nh-p-12-16 nh-fw-600 nh-ta-center"><?= number_format($r['views_count'] ?? 0) ?></td>
                                        <td class="nh-p-12-16 nh-fw-700 nh-ta-center nh-c-primary"><?= number_format($r['applications_count'] ?? 0) ?></td>
                                        <td class="nh-p-12-16 nh-fs-12 nh-c-muted"><?= e(formatDate((string)$r['created_at'])) ?></td>
                                        <td class="nh-p-12-16 nh-fs-12 nh-c-muted"><?= $r['expires_at'] ? e(formatDate((string)$r['expires_at'])) : '—' ?></td>

                                    <?php elseif ($tab === 'recruiters'): ?>
                                        <td class="nh-p-12-16 nh-fw-600">#<?= (int)$r['id'] ?></td>
                                        <td class="nh-p-12-16 nh-fw-600 nh-c-text"><?= htmlspecialchars($r['full_name']) ?></td>
                                        <td class="nh-p-12-16 nh-c-sec"><?= htmlspecialchars($r['email']) ?></td>
                                        <td class="nh-p-12-16 nh-fw-600"><?= htmlspecialchars($r['company_name']) ?></td>
                                        <td class="nh-p-12-16 nh-c-muted"><?= htmlspecialchars($r['industry'] ?: 'General') ?></td>
                                        <td class="nh-p-12-16 nh-c-muted"><?= htmlspecialchars($r['city'] ?: '—') ?></td>
                                        <td class="nh-p-12-16">
                                            <?php $isVer = ((int)$r['recruiter_verified'] === 1 || (int)$r['company_verified'] === 1); ?>
                                            <span class="badge <?= $isVer ? 'badge-success' : 'badge-warning' ?>">
                                                <?= $isVer ? 'Verified' : 'Pending' ?>
                                            </span>
                                        </td>
                                        <td class="nh-p-12-16 nh-fw-700 nh-ta-center"><?= number_format($r['jobs_posted_count'] ?? 0) ?></td>
                                        <td style="padding:12px 16px; font-weight:700; text-align:center; color:#047857;"><?= number_format($r['applications_received_count'] ?? 0) ?></td>
                                        <td class="nh-p-12-16 nh-fs-12 nh-c-muted"><?= e(formatDate((string)$r['created_at'])) ?></td>

                                    <?php elseif ($tab === 'applications'): ?>
                                        <td class="nh-p-12-16 nh-fw-600">#<?= (int)$r['id'] ?></td>
                                        <td class="nh-p-12-16 nh-fw-600 nh-c-text"><?= htmlspecialchars($r['job_title']) ?></td>
                                        <td class="nh-p-12-16"><?= htmlspecialchars($r['company_name']) ?></td>
                                        <td class="nh-p-12-16 nh-fw-600"><?= htmlspecialchars($r['candidate_name']) ?></td>
                                        <td class="nh-p-12-16 nh-c-muted"><?= htmlspecialchars($r['candidate_email']) ?></td>
                                        <td class="nh-p-12-16">
                                            <span class="badge <?= in_array($r['status'], ['hired', 'joined']) ? 'badge-success' : ($r['status'] === 'shortlisted' ? 'badge-info' : ($r['status'] === 'rejected' ? 'badge-danger' : 'badge-warning')) ?>">
                                                <?= e(ucfirst(str_replace('_', ' ', $r['status']))) ?>
                                            </span>
                                        </td>
                                        <td class="nh-p-12-16 nh-ta-center nh-fs-12 nh-fw-600">
                                            <span class="badge badge-outline"><?= (int)$r['candidate_history_count'] ?> applications</span>
                                        </td>
                                        <td class="nh-p-12-16 nh-fs-12 nh-c-muted"><?= e(formatDateTime((string)$r['applied_at'])) ?></td>

                                    <?php elseif ($tab === 'activity'): ?>
                                        <td class="nh-p-12-16 nh-fw-600">#<?= (int)$r['id'] ?></td>
                                        <td class="nh-p-12-16 nh-fs-12 nh-c-muted"><?= e(formatDateTime((string)$r['created_at'])) ?></td>
                                        <td class="nh-p-12-16 nh-fw-600 nh-c-text"><?= htmlspecialchars($r['user_name'] ?: ($r['actor_email'] ?: 'System')) ?></td>
                                        <td class="nh-p-12-16 nh-c-muted nh-fs-12"><?= htmlspecialchars($r['actor_email'] ?: '—') ?></td>
                                        <td class="nh-p-12-16"><span class="badge badge-outline"><?= e(ucfirst($r['actor_role'] ?: 'user')) ?></span></td>
                                        <td class="nh-p-12-16"><code class="nh-fs-11"><?= htmlspecialchars($r['action']) ?></code></td>
                                        <td class="nh-p-12-16"><span class="badge badge-secondary"><?= e(ucfirst($r['category'] ?: 'general')) ?></span></td>
                                        <td class="nh-p-12-16 nh-fs-12 nh-c-sec"><?= htmlspecialchars($r['description'] ?: '—') ?></td>
                                        <td class="nh-p-12-16 nh-ff-mono nh-fs-11 nh-c-muted"><?= htmlspecialchars($r['ip_address'] ?: '—') ?></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php endif; ?>
