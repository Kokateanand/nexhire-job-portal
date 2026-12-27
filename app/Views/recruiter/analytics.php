<div style="padding:30px 0">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:30px">
        <div>
            <h1 style="font-family:var(--font-heading);font-size:1.8rem;margin-bottom:4px"><i class="fas fa-chart-line nh-c-primary"></i> Job Analytics</h1>
            <p class="nh-c-muted nh-fs-14">Performance insights for all your job postings</p>
        </div>
        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
            <div class="report-export-btn-group nh-d-iflex nh-gap-6 nh-ai-center nh-flex-wrap">
                <span class="nh-fs-12 nh-fw-600 nh-c-muted nh-mr-4" style="white-space:nowrap;flex-shrink:0;"><i class="fas fa-download"></i> Export:</span>
                <a href="<?= url('/recruiter/reports/export?type=jobs&format=csv') ?>" class="btn btn-outline btn-sm"><i class="fas fa-file-csv"></i> CSV</a>
                <a href="<?= url('/recruiter/reports/export?type=jobs&format=xlsx') ?>" class="btn btn-outline btn-sm" style="border-color:#047857; color:#047857;"><i class="fas fa-file-excel"></i> Excel</a>
                <a href="<?= url('/recruiter/reports/export?type=jobs&format=pdf') ?>" class="btn btn-outline btn-sm" style="border-color:#b91c1c; color:#b91c1c;"><i class="fas fa-file-pdf"></i> PDF</a>
                <a href="<?= url('/recruiter/reports/export?type=jobs&format=print') ?>" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Print</a>
            </div>
            <a href="<?= url('/recruiter/jobs/create') ?>" class="btn btn-primary"><i class="fas fa-plus"></i> Post New Job</a>
        </div>
    </div>

    <!-- Summary Stats -->
    <div class="grid grid-4 gap-2 mb-4">
        <div class="glass-card text-center nh-p-20">
            <div style="font-size:2.2rem;font-weight:800;color:var(--primary)"><?= number_format($totalViews) ?></div>
            <div class="nh-fs-13 nh-c-muted nh-mt-4"><i class="fas fa-eye"></i> Total Job Views</div>
        </div>
        <div class="glass-card text-center nh-p-20">
            <div style="font-size:2.2rem;font-weight:800;color:var(--badge-success-text, #065F46)"><?= number_format($totalApps) ?></div>
            <div class="nh-fs-13 nh-c-muted nh-mt-4"><i class="fas fa-file-alt"></i> Total Applications</div>
        </div>
        <div class="glass-card text-center nh-p-20">
            <div style="font-size:2.2rem;font-weight:800;color:var(--badge-warning-text, #92400E)"><?= (float)$avgConversion ?>%</div>
            <div class="nh-fs-13 nh-c-muted nh-mt-4"><i class="fas fa-percent"></i> Conversion Rate</div>
        </div>
        <div class="glass-card text-center nh-p-20">
            <div style="font-size:2.2rem;font-weight:800;color:var(--info)"><?= (int)$activeJobs ?></div>
            <div class="nh-fs-13 nh-c-muted nh-mt-4"><i class="fas fa-briefcase"></i> Active Jobs</div>
        </div>
    </div>

    <!-- Per-Job Analytics Table -->
    <div class="glass-card">
        <h3 class="nh-mb-20"><i class="fas fa-table"></i> Performance Per Job</h3>
        <?php if (empty($jobs)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fas fa-chart-bar"></i></div>
            <div class="empty-state-title">No jobs yet</div>
            <p>Post your first job to start seeing analytics.</p>
            <a href="<?= url('/recruiter/jobs/create') ?>" class="btn btn-primary mt-2">Post a Job</a>
        </div>
        <?php else: ?>
        <div class="nh-ovx-auto">
        <table class="nh-w-100 nh-b-collapse nh-fs-14">
            <thead>
                <tr style="border-bottom:2px solid var(--border-color)">
                    <th scope="col" class="nh-ta-left nh-p-10-12 nh-c-muted">Job Title</th>
                    <th scope="col" class="nh-ta-center nh-p-10-12 nh-c-muted">Status</th>
                    <th scope="col" class="nh-ta-center nh-p-10-12 nh-c-muted"><i class="fas fa-eye"></i> Views</th>
                    <th scope="col" class="nh-ta-center nh-p-10-12 nh-c-muted"><i class="fas fa-file-alt"></i> Applied</th>
                    <th scope="col" class="nh-ta-center nh-p-10-12 nh-c-muted"><i class="fas fa-star"></i> Shortlisted</th>
                    <th scope="col" class="nh-ta-center nh-p-10-12 nh-c-muted"><i class="fas fa-calendar"></i> Interviews</th>
                    <th scope="col" class="nh-ta-center nh-p-10-12 nh-c-muted"><i class="fas fa-handshake"></i> Offers</th>
                    <th scope="col" class="nh-ta-center nh-p-10-12 nh-c-muted">Conv. %</th>
                    <th scope="col" class="nh-ta-center nh-p-10-12 nh-c-muted">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($jobs as $job): 
                $conv = $job['views_count'] > 0 ? round(($job['total_apps'] / $job['views_count']) * 100, 1) : 0;
                $convColor = $conv >= 5 ? '#047857' : ($conv >= 2 ? '#b45309' : '#b91c1c');
            ?>
            <tr class="rec-analytics-row" style="border-bottom:1px solid var(--border-color);transition:background 0.2s">
                <td class="nh-p-12">
                    <div class="nh-fw-600 nh-c-text"><?= e($job['title']) ?></div>
                    <div class="nh-fs-12 nh-c-muted">Posted <?= timeAgo($job['created_at']) ?></div>
                    <?php if ($job['is_featured']): ?><span style="font-size:10px;background:var(--warning);color:#000;padding:2px 6px;border-radius:10px;margin-top:3px;display:inline-block">⭐ FEATURED</span><?php endif; ?>
                    <?php if ($job['is_urgent'] ?? false): ?><span style="font-size:10px;background:#b91c1c;color:#fff;padding:2px 6px;border-radius:10px;margin-top:3px;display:inline-block">🔥 URGENT</span><?php endif; ?>
                </td>
                <td class="nh-p-12 nh-ta-center">
                    <span class="badge <?= e(statusBadgeClass($job['status'])) ?>"><?= e(ucfirst($job['status'])) ?></span>
                </td>
                <td class="nh-p-12 nh-ta-center nh-fw-700"><?= number_format($job['views_count']) ?></td>
                <td class="nh-p-12 nh-ta-center nh-fw-700 nh-c-primary"><?= number_format($job['total_apps']) ?></td>
                <td class="nh-p-12 nh-ta-center"><?= (int)$job['shortlisted'] ?></td>
                <td class="nh-p-12 nh-ta-center"><?= (int)$job['interviews'] ?></td>
                <td class="nh-p-12 nh-ta-center"><?= (int)$job['offers'] ?></td>
                <td style="padding:12px;text-align:center;font-weight:700;color:<?= e($convColor) ?>"><?= (float)$conv ?>%</td>
                <td class="nh-p-12 nh-ta-center">
                    <div class="nh-d-flex nh-gap-6 nh-jc-center nh-flex-wrap">
                        <a href="<?= e(url('/recruiter/applicants/' . $job['id'])) ?>" class="btn btn-outline btn-sm"><i class="fas fa-users"></i> Applicants</a>
                        <a href="<?= e(url('/recruiter/applicants/' . $job['id'] . '/export')) ?>" class="btn btn-ghost btn-sm" title="Export CSV"><i class="fas fa-download"></i> CSV</a>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Visual Chart (simple CSS bar chart) -->
    <?php if (!empty($jobs)): ?>
    <div class="glass-card nh-mt-24">
        <h3 class="nh-mb-20"><i class="fas fa-bar-chart"></i> Views vs Applications (Top 10 Jobs)</h3>
        <div class="nh-d-flex nh-flex-col nh-gap-12">
        <?php foreach (array_slice($jobs, 0, 10) as $job): 
            $maxViews = max(array_column($jobs, 'views_count') ?: [1]);
            $viewPct = $maxViews > 0 ? min(100, ($job['views_count'] / $maxViews) * 100) : 0;
            $appPct = $maxViews > 0 ? min(100, ($job['total_apps'] / $maxViews) * 100) : 0;
        ?>
        <div>
            <div class="nh-d-flex nh-jc-between nh-mb-4 nh-fs-13">
                <span style="color:var(--text-primary);font-weight:600;max-width:60%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($job['title']) ?></span>
                <span class="nh-c-muted"><?= (int)$job['views_count'] ?> views · <?= (int)$job['total_apps'] ?> apps</span>
            </div>
            <div style="position:relative;height:8px;border-radius:6px;background:var(--bg-input);overflow:hidden;margin-bottom:2px">
                <div style="position:absolute;left:0;top:0;height:100%;width:<?= (float)$viewPct ?>%;background:var(--primary);border-radius:6px;transition:width 0.5s"></div>
            </div>
            <div style="position:relative;height:6px;border-radius:6px;background:var(--bg-input);overflow:hidden">
                <div style="position:absolute;left:0;top:0;height:100%;width:<?= (float)$appPct ?>%;background:var(--accent);border-radius:6px;transition:width 0.5s"></div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <div class="nh-d-flex nh-gap-20 nh-mt-16 nh-fs-13">
            <div class="nh-d-flex nh-ai-center nh-gap-8"><div style="width:14px;height:14px;border-radius:3px;background:var(--primary)"></div> Views</div>
            <div class="nh-d-flex nh-ai-center nh-gap-8"><div style="width:14px;height:14px;border-radius:3px;background:var(--accent)"></div> Applications</div>
        </div>
    </div>
    <?php endif; ?>
</div>
