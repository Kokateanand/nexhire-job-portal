<?php
/**
 * NexHire - Recruiter Performance & Analytics Reports
 * Scoped strictly to the logged-in recruiter's jobs, candidates, and activity.
 */

$tab = $activeTab ?? 'summary';
$report = $reportData ?? [];
$filters = $filters ?? [];
$periods = $report['periods'] ?? [];
$totals = $report['totals'] ?? [];
$rows = $report['rows'] ?? [];

$queryArray = array_merge($_GET, ['type' => $tab]);
$queryString = http_build_query($queryArray);
?>

<?= component('dashboard-header', [
    'title'       => 'Employer Performance Reports',
    'icon'        => 'fas fa-chart-line',
    'subtitle'    => 'Real-time hiring pipeline metrics, job performance, candidate volumes, and account audit logs.',
    'breadcrumbs' => [
        ['label' => 'Dashboard', 'url' => url('/recruiter/dashboard'), 'icon' => 'fas fa-th-large'],
        ['label' => 'Reports & Analytics']
    ],
    'actions'     => [
        ['label' => 'Create Job Listing', 'url' => url('/recruiter/jobs/create'), 'icon' => 'fas fa-plus-circle', 'class' => 'btn btn-primary btn-sm'],
        ['label' => 'Manage Jobs', 'url' => url('/recruiter/jobs'), 'icon' => 'fas fa-briefcase', 'class' => 'btn btn-outline btn-sm'],
        ['label' => 'Candidates', 'url' => url('/recruiter/applicants/1'), 'icon' => 'fas fa-users', 'class' => 'btn btn-outline btn-sm']
    ]
]) ?>

<link rel="stylesheet" href="<?= asset('css/recruiter-reports.css') ?>">

<!-- Recruiter Report Tabs -->
<div class="recruiter-reports-tabs">
    <a href="<?= url('/recruiter/reports?tab=summary') ?>" class="recruiter-tab-link <?= $tab === 'summary' ? 'active' : '' ?>">
        <i class="fas fa-chart-pie"></i> Executive Summary
    </a>
    <a href="<?= url('/recruiter/reports?tab=jobs') ?>" class="recruiter-tab-link <?= $tab === 'jobs' ? 'active' : '' ?>">
        <i class="fas fa-briefcase"></i> My Jobs Performance
    </a>
    <a href="<?= url('/recruiter/reports?tab=applications') ?>" class="recruiter-tab-link <?= $tab === 'applications' ? 'active' : '' ?>">
        <i class="fas fa-file-signature"></i> Candidate Applications
    </a>
    <a href="<?= url('/recruiter/reports?tab=activity') ?>" class="recruiter-tab-link <?= $tab === 'activity' ? 'active' : '' ?>">
        <i class="fas fa-history"></i> My Activity Log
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
        <div class="card-body rec-rpt-preset-bar">
            <div class="rec-rpt-preset-label">
                <i class="fas fa-calendar-alt text-primary"></i> Performance Timeline:
            </div>
            <div class="rec-rpt-preset-links">
                <a href="<?= url('/recruiter/reports?tab=summary&days=7') ?>" class="btn <?= $daysVal === 7 ? 'btn-primary' : 'btn-outline' ?> btn-sm">Last 7 Days</a>
                <a href="<?= url('/recruiter/reports?tab=summary&days=30') ?>" class="btn <?= $daysVal === 30 ? 'btn-primary' : 'btn-outline' ?> btn-sm">Last 30 Days</a>
                <a href="<?= url('/recruiter/reports?tab=summary&days=90') ?>" class="btn <?= $daysVal === 90 ? 'btn-primary' : 'btn-outline' ?> btn-sm">Last 90 Days</a>
            </div>
            <div class="report-export-btn-group rec-rpt-export-group">
                <a href="<?= e(url('/recruiter/reports/export?' . $queryString . '&format=csv')) ?>" class="btn btn-outline btn-sm"><i class="fas fa-file-csv"></i> CSV</a>
                <a href="<?= e(url('/recruiter/reports/export?' . $queryString . '&format=xlsx')) ?>" class="btn btn-outline btn-sm rec-rpt-btn-excel"><i class="fas fa-file-excel"></i> Excel</a>
                <a href="<?= e(url('/recruiter/reports/export?' . $queryString . '&format=pdf')) ?>" class="btn btn-outline btn-sm rec-rpt-btn-pdf"><i class="fas fa-file-pdf"></i> PDF</a>
                <a href="<?= e(url('/recruiter/reports/export?' . $queryString . '&format=print')) ?>" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Print</a>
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
            <div class="card rec-rpt-kpi-card">
                <div class="rec-rpt-kpi-top">
                    <div>
                        <div class="rec-rpt-kpi-label"><?= htmlspecialchars($c['label']) ?></div>
                        <div class="rec-rpt-kpi-value"><?= number_format($c['total']) ?></div>
                    </div>
                    <div class="rec-rpt-kpi-icon">
                        <i class="<?= htmlspecialchars($c['icon']) ?>"></i>
                    </div>
                </div>
                <div class="rec-rpt-kpi-foot">
                    <span class="delta-badge <?= e($dClass) ?>">
                        <i class="fas <?= e($dIcon) ?>"></i> <?= ($d['percentage'] > 0 ? '+' : '') . (float)$d['percentage'] ?>%
                    </span>
                    <span class="rec-rpt-kpi-prior">vs prior <?= (int)$daysVal ?>d</span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Trend Timeline -->
    <div class="card mb-3">
        <div class="card-header rec-rpt-card-head">
            <h3><i class="fas fa-chart-line text-accent"></i> Candidate Interest & Posting Activity</h3>
            <div class="rec-rpt-legend">
                <span class="rec-rpt-legend-item"><span class="rec-rpt-legend-swatch rec-rpt-legend-swatch--jobs"></span> Jobs Posted</span>
                <span class="rec-rpt-legend-item"><span class="rec-rpt-legend-swatch rec-rpt-legend-swatch--apps"></span> Applications Received</span>
            </div>
        </div>
        <div class="card-body">
            <?php
            $maxVal = 1;
            foreach ($timeline as $t) {
                $maxVal = max($maxVal, $t['jobs'], $t['applications']);
            }
            ?>
            <div class="rec-rpt-chart-track">
                <?php foreach ($timeline as $t): ?>
                    <?php
                    $jobsPct = (int)max(2, min(100, round(($t['jobs'] / $maxVal) * 100)));
                    $appsPct = (int)max(2, min(100, round(($t['applications'] / $maxVal) * 100)));
                    ?>
                    <div class="chart-bar-wrap" title="<?= e($t['date']) ?>: <?= (int)$t['jobs'] ?> Jobs, <?= (int)$t['applications'] ?> Applications">
                        <div class="chart-bar-group">
                            <div class="chart-bar chart-bar--jobs chart-bar-h-<?= (int)$jobsPct ?>"></div>
                            <div class="chart-bar chart-bar--apps chart-bar-h-<?= (int)$appsPct ?>"></div>
                        </div>
                        <span class="rec-rpt-chart-label"><?= e($t['label']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

<!-- ========================================================================= -->
<!-- TAB: DETAILED TABULAR REPORTS (JOBS, APPLICATIONS, ACTIVITY) -->
<!-- ========================================================================= -->
<?php else: ?>

    <!-- Filter Bar -->
    <div class="card mb-3">
        <div class="card-header">
            <h3><i class="fas fa-filter text-accent"></i> Filter Report</h3>
        </div>
        <div class="card-body">
            <form method="GET" action="<?= url('/recruiter/reports') ?>" class="filter-form-grid">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">

                <div>
                    <label for="recReportDateFrom" class="form-label rec-rpt-filter-label">Date From</label>
                    <input id="recReportDateFrom" type="date" name="date_from" value="<?= htmlspecialchars($periods['date_from'] ?? ($filters['date_from'] ?? '')) ?>" class="form-control form-control-sm">
                </div>

                <div>
                    <label for="recReportDateTo" class="form-label rec-rpt-filter-label">Date To</label>
                    <input id="recReportDateTo" type="date" name="date_to" value="<?= htmlspecialchars($periods['date_to'] ?? ($filters['date_to'] ?? '')) ?>" class="form-control form-control-sm">
                </div>

                <?php if ($tab === 'jobs'): ?>
                    <div>
                        <label for="recReportCategory" class="form-label rec-rpt-filter-label">Category</label>
                        <select id="recReportCategory" name="category_id" class="form-control form-control-sm">
                            <option value="all">All Categories</option>
                            <?php foreach (($categories ?? []) as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" <?= ((string)($filters['category_id'] ?? '') === (string)$cat['id']) ? 'selected' : '' ?>><?= htmlspecialchars($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="recReportLocation" class="form-label rec-rpt-filter-label">Location</label>
                        <select id="recReportLocation" name="location" class="form-control form-control-sm">
                            <option value="all">All Locations</option>
                            <?php foreach (($citiesList ?? []) as $ct): ?>
                                <option value="<?= htmlspecialchars($ct) ?>" <?= (($filters['location'] ?? '') === $ct) ? 'selected' : '' ?>><?= htmlspecialchars($ct) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="recReportJobStatus" class="form-label rec-rpt-filter-label">Status</label>
                        <select id="recReportJobStatus" name="status" class="form-control form-control-sm">
                            <option value="all">All Statuses</option>
                            <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="expired" <?= ($filters['status'] ?? '') === 'expired' ? 'selected' : '' ?>>Expired</option>
                            <option value="closed" <?= ($filters['status'] ?? '') === 'closed' ? 'selected' : '' ?>>Closed</option>
                            <option value="draft" <?= ($filters['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option>
                        </select>
                    </div>
                <?php elseif ($tab === 'applications'): ?>
                    <div>
                        <label for="recReportJobId" class="form-label rec-rpt-filter-label">My Job Posting</label>
                        <select id="recReportJobId" name="job_id" class="form-control form-control-sm">
                            <option value="all">All My Jobs</option>
                            <?php foreach (($myJobs ?? []) as $j): ?>
                                <option value="<?= (int)$j['id'] ?>" <?= ((string)($filters['job_id'] ?? '') === (string)$j['id']) ? 'selected' : '' ?>><?= htmlspecialchars($j['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="recReportAppStatus" class="form-label rec-rpt-filter-label">Application Status</label>
                        <select id="recReportAppStatus" name="status" class="form-control form-control-sm">
                            <option value="all">All Statuses</option>
                            <option value="applied" <?= ($filters['status'] ?? '') === 'applied' ? 'selected' : '' ?>>Applied</option>
                            <option value="under_review" <?= ($filters['status'] ?? '') === 'under_review' ? 'selected' : '' ?>>Under Review</option>
                            <option value="shortlisted" <?= ($filters['status'] ?? '') === 'shortlisted' ? 'selected' : '' ?>>Shortlisted</option>
                            <option value="interview" <?= ($filters['status'] ?? '') === 'interview' ? 'selected' : '' ?>>Interview</option>
                            <option value="hired" <?= ($filters['status'] ?? '') === 'hired' ? 'selected' : '' ?>>Hired / Placed</option>
                            <option value="rejected" <?= ($filters['status'] ?? '') === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                        </select>
                    </div>
                <?php endif; ?>

                <div>
                    <label for="recReportQuery" class="form-label rec-rpt-filter-label">Search</label>
                    <input id="recReportQuery" type="text" name="q" value="<?= htmlspecialchars($filters['q'] ?? '') ?>" placeholder="Search keyword..." class="form-control form-control-sm">
                </div>

                <div class="rec-rpt-filter-actions">
                    <button type="submit" class="btn btn-primary btn-sm rec-rpt-filter-submit"><i class="fas fa-search"></i> Apply</button>
                    <a href="<?= e(url('/recruiter/reports?tab=' . $tab)) ?>" class="btn btn-outline btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Summary KPI Metric Cards (Totals Equal Sum of Rows) -->
    <div class="grid grid-4 gap-3 mb-3">
        <?php if ($tab === 'jobs'): ?>
            <?= component('stat-card', ['title' => 'Total Jobs in Period', 'value' => number_format($totals['total_jobs'] ?? 0), 'icon' => 'fas fa-briefcase', 'variant' => 'primary']) ?>
            <?= component('stat-card', ['title' => 'Active Postings', 'value' => number_format($totals['active_jobs'] ?? 0), 'icon' => 'fas fa-check-circle', 'variant' => 'accent']) ?>
            <?= component('stat-card', ['title' => 'Total Listing Views', 'value' => number_format($totals['total_views'] ?? 0), 'icon' => 'fas fa-eye', 'variant' => 'info']) ?>
            <?= component('stat-card', ['title' => 'Applications Received', 'value' => number_format($totals['total_applications'] ?? 0), 'icon' => 'fas fa-inbox', 'variant' => 'warning']) ?>
        <?php elseif ($tab === 'applications'): ?>
            <?= component('stat-card', ['title' => 'Total Applications', 'value' => number_format($totals['total_applications'] ?? 0), 'icon' => 'fas fa-file-signature', 'variant' => 'primary']) ?>
            <?= component('stat-card', ['title' => 'Under Review', 'value' => number_format($totals['under_review'] ?? 0), 'icon' => 'fas fa-hourglass-half', 'variant' => 'warning']) ?>
            <?= component('stat-card', ['title' => 'Shortlisted / Interviews', 'value' => number_format(($totals['shortlisted'] ?? 0) + ($totals['interviews'] ?? 0)), 'icon' => 'fas fa-user-check', 'variant' => 'info']) ?>
            <?= component('stat-card', ['title' => 'Hired Candidates', 'value' => number_format($totals['hired'] ?? 0), 'icon' => 'fas fa-award', 'variant' => 'accent']) ?>
        <?php elseif ($tab === 'activity'): ?>
            <?= component('stat-card', ['title' => 'Total Activity Logs', 'value' => number_format($totals['total_events'] ?? 0), 'icon' => 'fas fa-history', 'variant' => 'primary']) ?>
            <?= component('stat-card', ['title' => 'Successful Logins', 'value' => number_format($totals['logins'] ?? 0), 'icon' => 'fas fa-sign-in-alt', 'variant' => 'accent']) ?>
            <?= component('stat-card', ['title' => 'Failed Logins', 'value' => number_format($totals['failed_logins'] ?? 0), 'icon' => 'fas fa-user-lock', 'variant' => 'secondary']) ?>
            <?= component('stat-card', ['title' => 'Exports Performed', 'value' => number_format($totals['exports'] ?? 0), 'icon' => 'fas fa-download', 'variant' => 'info']) ?>
        <?php endif; ?>
    </div>

    <!-- Data Table Card -->
    <div class="card">
        <div class="card-header rec-rpt-table-head">
            <div>
                <h3 class="nh-m-0"><i class="fas fa-table text-primary"></i> <?= e(ucfirst($tab)) ?> Records (<?= count($rows) ?><?= ($tab === 'activity' && ($totals['total_events'] ?? 0) > count($rows)) ? (' of ' . number_format((int)$totals['total_events']) . ' total') : '' ?>)</h3>
                <?php if (!empty($totals['delta'])): ?>
                    <span class="delta-badge <?= $totals['delta']['direction'] === 'up' ? 'delta-up' : ($totals['delta']['direction'] === 'down' ? 'delta-down' : 'delta-flat') ?>">
                        <i class="fas <?= $totals['delta']['direction'] === 'up' ? 'fa-arrow-up' : ($totals['delta']['direction'] === 'down' ? 'fa-arrow-down' : 'fa-minus') ?>"></i>
                        <?= ($totals['delta']['percentage'] > 0 ? '+' : '') . (float)$totals['delta']['percentage'] ?>% vs previous period
                    </span>
                <?php endif; ?>
            </div>

            <div class="report-export-btn-group rec-rpt-table-exports">
                <span class="rec-rpt-download-label"><i class="fas fa-download"></i> Download:</span>
                <a href="<?= e(url('/recruiter/reports/export?' . $queryString . '&format=csv')) ?>" class="btn btn-outline btn-sm"><i class="fas fa-file-csv"></i> CSV</a>
                <a href="<?= e(url('/recruiter/reports/export?' . $queryString . '&format=xlsx')) ?>" class="btn btn-outline btn-sm rec-rpt-btn-excel"><i class="fas fa-file-excel"></i> Excel</a>
                <a href="<?= e(url('/recruiter/reports/export?' . $queryString . '&format=pdf')) ?>" class="btn btn-outline btn-sm rec-rpt-btn-pdf"><i class="fas fa-file-pdf"></i> PDF</a>
                <a href="<?= e(url('/recruiter/reports/export?' . $queryString . '&format=print')) ?>" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Print / PDF</a>
            </div>
        </div>

        <div class="card-body rec-rpt-table-body">
            <?php if (empty($rows)): ?>
                <div class="empty-state rec-rpt-empty">
                    <i class="fas fa-folder-open fa-3x text-muted mb-3 rec-rpt-empty-icon"></i>
                    <h4 class="rec-rpt-empty-title">No Records Found</h4>
                    <p class="text-muted nh-maxw-400 rec-rpt-empty-desc">No records matched your active filter criteria for this period.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table rec-rpt-table">
                        <thead>
                            <tr class="rec-rpt-thead-row">
                                <?php foreach (($report['headers'] ?? []) as $h): ?>
                                    <th scope="col" class="rec-rpt-th"><?= htmlspecialchars($h) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr class="rec-rpt-tr">
                                    <?php if ($tab === 'jobs'): ?>
                                        <td class="rec-rpt-td rec-rpt-td--id">#<?= (int)$r['id'] ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--title"><?= htmlspecialchars($r['title']) ?></td>
                                        <td class="rec-rpt-td"><?= htmlspecialchars($r['company_name']) ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--muted"><?= htmlspecialchars($r['recruiter_name'] ?: 'Me') ?></td>
                                        <td class="rec-rpt-td"><span class="badge badge-outline"><?= htmlspecialchars($r['category_name']) ?></span></td>
                                        <td class="rec-rpt-td rec-rpt-td--muted"><?= htmlspecialchars($r['city'] ?: ($r['location_text'] ?: 'Flexible')) ?></td>
                                        <td class="rec-rpt-td"><span class="badge <?= $r['status'] === 'active' ? 'badge-success' : 'badge-secondary' ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                                        <td class="rec-rpt-td rec-rpt-td--center"><?= number_format($r['views_count'] ?? 0) ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--apps"><?= number_format($r['applications_count'] ?? 0) ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--date"><?= e(formatDate((string)$r['created_at'])) ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--date"><?= $r['expires_at'] ? e(formatDate((string)$r['expires_at'])) : '—' ?></td>

                                    <?php elseif ($tab === 'applications'): ?>
                                        <td class="rec-rpt-td rec-rpt-td--id">#<?= (int)$r['id'] ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--title"><?= htmlspecialchars($r['job_title']) ?></td>
                                        <td class="rec-rpt-td"><?= htmlspecialchars($r['company_name']) ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--id"><?= htmlspecialchars($r['candidate_name']) ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--muted"><?= htmlspecialchars($r['candidate_email']) ?></td>
                                        <td class="rec-rpt-td">
                                            <span class="badge <?= in_array($r['status'], ['hired', 'joined']) ? 'badge-success' : ($r['status'] === 'shortlisted' ? 'badge-info' : ($r['status'] === 'rejected' ? 'badge-danger' : 'badge-warning')) ?>">
                                                <?= e(ucfirst(str_replace('_', ' ', $r['status']))) ?>
                                            </span>
                                        </td>
                                        <td class="rec-rpt-td rec-rpt-td--history">
                                            <span class="badge badge-outline"><?= (int)$r['candidate_history_count'] ?> applications</span>
                                        </td>
                                        <td class="rec-rpt-td rec-rpt-td--date"><?= e(formatDateTime((string)$r['applied_at'])) ?></td>

                                    <?php elseif ($tab === 'activity'): ?>
                                        <td class="rec-rpt-td rec-rpt-td--id">#<?= (int)$r['id'] ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--date"><?= e(formatDateTime((string)$r['created_at'])) ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--title"><?= htmlspecialchars($r['user_name'] ?: 'Me') ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--date"><?= htmlspecialchars($r['actor_email'] ?: '—') ?></td>
                                        <td class="rec-rpt-td"><span class="badge badge-outline"><?= e(ucfirst($r['actor_role'] ?: 'recruiter')) ?></span></td>
                                        <td class="rec-rpt-td"><code class="rec-rpt-code"><?= htmlspecialchars($r['action']) ?></code></td>
                                        <td class="rec-rpt-td"><span class="badge badge-secondary"><?= e(ucfirst($r['category'] ?: 'general')) ?></span></td>
                                        <td class="rec-rpt-td rec-rpt-td--desc"><?= htmlspecialchars($r['description'] ?: '—') ?></td>
                                        <td class="rec-rpt-td rec-rpt-td--ip"><?= htmlspecialchars($r['ip_address'] ?: '—') ?></td>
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
