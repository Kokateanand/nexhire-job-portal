<?= component('dashboard-header', [
    'title'       => 'Hiring Reports & Placement Analytics',
    'icon'        => 'fas fa-user-check',
    'subtitle'    => 'Track hiring activity, pipeline metrics, and company performance across the platform.',
    'breadcrumbs' => [
        ['label' => 'Dashboard', 'url' => url('/admin/dashboard'), 'icon' => 'fas fa-th-large'],
        ['label' => 'Reports', 'url' => url('/admin/reports')],
        ['label' => 'Hiring Statistics']
    ],
    'actions'     => [
        ['label' => 'Financial Reports', 'url' => url('/admin/reports'), 'icon' => 'fas fa-chart-line', 'class' => 'btn btn-outline btn-sm'],
        ['label' => 'Job Postings', 'url' => url('/admin/jobs'), 'icon' => 'fas fa-briefcase', 'class' => 'btn btn-outline btn-sm'],
        ['label' => 'Companies', 'url' => url('/admin/companies'), 'icon' => 'fas fa-building', 'class' => 'btn btn-outline btn-sm']
    ]
]) ?>

<!-- Stats Cards -->
<div class="grid grid-4 gap-3 mb-3">
    <?= component('stat-card', ['title' => 'Total Hires', 'value' => (int)($stats['total_hires'] ?? 0), 'icon' => 'fas fa-handshake', 'variant' => 'primary']) ?>
    <?= component('stat-card', ['title' => 'Joined', 'value' => (int)($stats['total_joined'] ?? 0), 'icon' => 'fas fa-user-tie', 'variant' => 'success']) ?>
    <?= component('stat-card', ['title' => 'Last 30 Days', 'value' => (int)($stats['last_30_days'] ?? 0), 'icon' => 'fas fa-calendar-check', 'variant' => 'info']) ?>
    <?= component('stat-card', ['title' => 'Avg. Offered Salary', 'value' => $stats['formatted_avg_salary'] ?? ($stats['avg_salary'] ? formatCurrency((float)$stats['avg_salary'], 0) : '—'), 'icon' => 'fas fa-money-bill-wave', 'variant' => 'accent']) ?>
</div>

<div class="grid grid-2 gap-3 mb-3">
    <!-- Top Companies -->
    <div class="card">
        <div class="card-header"><h3><i class="fas fa-building"></i> Top Hiring Companies</h3></div>
        <div class="card-body">
            <?php if (empty($topCompanies)): ?>
                <p class="text-muted text-center py-3">No hiring data yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead><tr><th scope="col">Company</th><th scope="col">Hires</th></tr></thead>
                        <tbody>
                        <?php foreach ($topCompanies as $c): ?>
                            <tr>
                                <td><?= htmlspecialchars($c['company_name'] ?? 'Unknown') ?></td>
                                <td><span class="badge badge-primary"><?= (int)$c['hire_count'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Monthly Trend -->
    <div class="card">
        <div class="card-header"><h3><i class="fas fa-chart-line"></i> Monthly Hiring Trend</h3></div>
        <div class="card-body">
            <?php if (empty($monthlyTrend)): ?>
                <p class="text-muted text-center py-3">No hiring data yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead><tr><th scope="col">Month</th><th scope="col">Hires</th></tr></thead>
                        <tbody>
                        <?php foreach ($monthlyTrend as $m): ?>
                            <tr>
                                <td><?= e($m['month_label'] ?? date('M Y', strtotime($m['month'] . '-01'))) ?></td>
                                <td><span class="badge badge-info"><?= (int)$m['count'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="<?= url('/admin/hiring-reports') ?>" class="filters-form grid grid-4 gap-2">
            <div class="form-group">
                <label>Company</label>
                <select name="company_id" aria-label="Filter by company" class="form-control">
                    <option value="">All Companies</option>
                    <?php foreach ($companies as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= ($filters['company_id'] ?? '') == $c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="hiringDateFrom">Hired From</label>
                <input type="date" id="hiringDateFrom" name="date_from" class="form-control" value="<?= htmlspecialchars($filters['date_from'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="hiringDateTo">Hired To</label>
                <input type="date" id="hiringDateTo" name="date_to" class="form-control" value="<?= htmlspecialchars($filters['date_to'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Status</label>
                <select name="status" aria-label="Filter by application status" class="form-control">
                    <option value="">All</option>
                    <option value="hired" <?= ($filters['status'] ?? '') === 'hired' ? 'selected' : '' ?>>Hired</option>
                    <option value="joined" <?= ($filters['status'] ?? '') === 'joined' ? 'selected' : '' ?>>Joined</option>
                    <option value="terminated" <?= ($filters['status'] ?? '') === 'terminated' ? 'selected' : '' ?>>Terminated</option>
                    <option value="resigned" <?= ($filters['status'] ?? '') === 'resigned' ? 'selected' : '' ?>>Resigned</option>
                </select>
            </div>
            <div class="form-group nh-d-flex nh-ai-end nh-gap-8">
                <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button>
                <a href="<?= url('/admin/hiring-reports') ?>" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Hiring Records Table -->
<div class="card">
    <div class="card-header nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
        <h3><i class="fas fa-table"></i> Hiring Records (<?= (int)$total ?>)</h3>
        <div class="report-export-btn-group nh-d-iflex nh-gap-6 nh-ai-center nh-flex-wrap">
            <span class="nh-fs-12 nh-fw-600 nh-c-muted nh-mr-4"><i class="fas fa-download"></i> Export:</span>
            <a href="<?= e(url('/admin/hiring-reports/export?type=hiring&format=csv' . (!empty($filters['company_id']) ? '&company_id=' . $filters['company_id'] : '') . (!empty($filters['status']) ? '&status=' . $filters['status'] : ''))) ?>" class="btn btn-outline btn-sm"><i class="fas fa-file-csv"></i> CSV</a>
            <a href="<?= e(url('/admin/hiring-reports/export?type=hiring&format=xlsx' . (!empty($filters['company_id']) ? '&company_id=' . $filters['company_id'] : '') . (!empty($filters['status']) ? '&status=' . $filters['status'] : ''))) ?>" class="btn btn-outline btn-sm" style="border-color:#047857; color:#047857;"><i class="fas fa-file-excel"></i> Excel</a>
            <a href="<?= e(url('/admin/hiring-reports/export?type=hiring&format=pdf' . (!empty($filters['company_id']) ? '&company_id=' . $filters['company_id'] : '') . (!empty($filters['status']) ? '&status=' . $filters['status'] : ''))) ?>" class="btn btn-outline btn-sm" style="border-color:#b91c1c; color:#b91c1c;"><i class="fas fa-file-pdf"></i> PDF</a>
            <a href="<?= e(url('/admin/hiring-reports/export?type=hiring&format=print' . (!empty($filters['company_id']) ? '&company_id=' . $filters['company_id'] : '') . (!empty($filters['status']) ? '&status=' . $filters['status'] : ''))) ?>" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Print</a>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($records)): ?>
            <div class="empty-state">
                <i class="fas fa-clipboard-check fa-3x text-muted mb-2"></i>
                <p>No hiring records found. Hiring records are created automatically when a recruiter marks an application as "Hired".</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Candidate</th>
                            <th scope="col">Job Title</th>
                            <th scope="col">Company</th>
                            <th scope="col">Applied</th>
                            <th scope="col">Hired</th>
                            <th scope="col">Joined</th>
                            <th scope="col">Salary</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($records as $r): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($r['candidate_name']) ?></strong>
                                <?php if (!empty($r['candidate_email'])): ?><br><small class="text-muted"><a href="mailto:<?= htmlspecialchars($r['candidate_email']) ?>" class="nh-c-inherit nh-td-none"><?= htmlspecialchars($r['candidate_email']) ?></a></small><?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($r['job_title']) ?></td>
                            <td><?= htmlspecialchars($r['company_name'] ?? '—') ?></td>
                            <td><?= e($r['applied_date_label'] ?? ($r['applied_date'] ? formatDate((string)$r['applied_date']) : '—')) ?></td>
                            <td><?= e($r['hired_date_label'] ?? formatDate((string)$r['hired_date'])) ?></td>
                            <td><?= !empty($r['joined_date_label']) ? e($r['joined_date_label']) : ($r['joined_date'] ? e(formatDate((string)$r['joined_date'])) : '<span class="text-muted">Pending</span>') ?></td>
                            <td><?= e($r['offered_salary_label'] ?? ($r['offered_salary'] ? formatCurrency((float)$r['offered_salary'], 0) : '—')) ?></td>
                            <td>
                                <span class="badge <?= e($r['status_badge_class'] ?? 'badge-info') ?>"><?= e(ucfirst($r['status'])) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Modular Pagination -->
            <?= component('pagination', [
                'currentPage' => $page,
                'totalPages'  => $totalPages,
                'baseUrl'     => url('/admin/hiring-reports'),
                'queryParams' => array_filter($filters)
            ]) ?>
        <?php endif; ?>
    </div>
</div>
