<nav aria-label="breadcrumb" class="nh-mb-16">
    <ol class="nh-d-flex nh-gap-8 nh-ai-center nh-list-none nh-p-0 nh-m-0 nh-fs-13 nh-c-muted">
        <li><a href="<?= url('/recruiter/dashboard') ?>" class="nh-c-sec nh-td-none"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><i class="fas fa-chevron-right" style="font-size:10px; opacity:0.6;"></i></li>
        <li class="nh-c-primary nh-fw-600">Promote &amp; Ads</li>
    </ol>
</nav>

<div class="dashboard-header nh-mb-24">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16">
        <div>
            <h1 class="page-title" style="margin:0; font-size:24px; font-weight:700; color:var(--text-main);">
                <i class="fas fa-bullhorn nh-c-primary nh-mr-8"></i> Promote & Ads Marketplace
            </h1>
            <p class="text-muted" style="margin:4px 0 0 0; font-size:14px;">
                Feature your active jobs in high-visibility homepage strips, search top pins, and sidebar banners to reach 10x more qualified talent.
            </p>
        </div>
        <div class="nh-d-flex nh-gap-12 nh-ai-center nh-flex-wrap">
            <form method="POST" action="<?= e(url('/recruiter/billing/verify-payment')) ?>" class="nh-m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="ads">
                <button type="submit" class="btn btn-outline-secondary nh-d-iflex nh-ai-center nh-gap-8 nh-fw-600">
                    <i class="fas fa-sync-alt"></i> I paid but my campaign is not active
                </button>
            </form>
            <a href="<?= url('/recruiter/ads/export') ?>" class="btn btn-outline-secondary nh-d-iflex nh-ai-center nh-gap-8 nh-fw-600">
                <i class="fas fa-file-csv"></i> Export CSV
            </a>
            <a href="<?= url('/recruiter/ads/promote') ?>" class="btn btn-primary" style="display:inline-flex; align-items:center; gap:8px; font-weight:600; box-shadow:0 4px 12px rgba(var(--primary-rgb, 99, 102, 241), 0.25);">
                <i class="fas fa-rocket"></i> Promote a Job
            </a>
        </div>
    </div>
</div>

<!-- Metrics Cards -->
<div class="metrics-grid" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap:16px; margin-bottom:24px;">
    <div class="card metric-card nh-p-18 nh-br-12 nh-bg-card nh-b-border nh-d-flex nh-ai-center nh-gap-14">
        <div style="width:46px; height:46px; border-radius:12px; background:rgba(4, 120, 87, 0.1); color:#047857; display:flex; align-items:center; justify-content:center; font-size:20px;">
            <i class="fas fa-wallet"></i>
        </div>
        <div>
            <div class="nh-fs-12 nh-c-muted nh-fw-500">Total Ad Spend</div>
            <div style="font-size:22px; font-weight:700; color:var(--text-main);"><?= e(formatCurrency((float)($totalSpend ?? 0), 2)) ?></div>
            <div class="nh-fs-11 nh-c-muted"><?= (int)($draftCount ?? 0) ?> draft<?= ($draftCount ?? 0) === 1 ? '' : 's' ?></div>
        </div>
    </div>

    <div class="card metric-card nh-p-18 nh-br-12 nh-bg-card nh-b-border nh-d-flex nh-ai-center nh-gap-14">
        <div style="width:46px; height:46px; border-radius:12px; background:rgba(59, 130, 246, 0.1); color:#3b82f6; display:flex; align-items:center; justify-content:center; font-size:20px;">
            <i class="fas fa-satellite-dish"></i>
        </div>
        <div>
            <div class="nh-fs-12 nh-c-muted nh-fw-500">Active Campaigns</div>
            <div style="font-size:22px; font-weight:700; color:var(--text-main);"><?= number_format($activeCount) ?></div>
            <div class="nh-fs-11 nh-c-muted"><?= (int)($pausedCount ?? 0) ?> paused &bull; <?= (int)($pendingCount ?? 0) ?> in review</div>
        </div>
    </div>

    <div class="card metric-card nh-p-18 nh-br-12 nh-bg-card nh-b-border nh-d-flex nh-ai-center nh-gap-14">
        <div style="width:46px; height:46px; border-radius:12px; background:rgba(99, 102, 241, 0.1); color:var(--primary); display:flex; align-items:center; justify-content:center; font-size:20px;">
            <i class="fas fa-eye"></i>
        </div>
        <div>
            <div class="nh-fs-12 nh-c-muted nh-fw-500">Total Impressions</div>
            <div style="font-size:22px; font-weight:700; color:var(--text-main);"><?= number_format($totalImpressions) ?></div>
            <div class="nh-fs-11 nh-c-green"><i class="fas fa-user-check"></i> <?= number_format($totalUniqueImpressions ?? 0) ?> unique reach</div>
        </div>
    </div>

    <div class="card metric-card nh-p-18 nh-br-12 nh-bg-card nh-b-border nh-d-flex nh-ai-center nh-gap-14">
        <div style="width:46px; height:46px; border-radius:12px; background:rgba(180, 83, 9, 0.1); color:#b45309; display:flex; align-items:center; justify-content:center; font-size:20px;">
            <i class="fas fa-mouse-pointer"></i>
        </div>
        <div>
            <div class="nh-fs-12 nh-c-muted nh-fw-500">Total Clicks</div>
            <div style="font-size:22px; font-weight:700; color:var(--text-main);"><?= number_format($totalClicks) ?></div>
            <div class="nh-fs-11" style="color:#b45309;"><i class="fas fa-fingerprint"></i> <?= number_format($totalUniqueClicks ?? 0) ?> unique clicks</div>
        </div>
    </div>

    <div class="card metric-card nh-p-18 nh-br-12 nh-bg-card nh-b-border nh-d-flex nh-ai-center nh-gap-14">
        <div style="width:46px; height:46px; border-radius:12px; background:rgba(139, 92, 246, 0.1); color:#8b5cf6; display:flex; align-items:center; justify-content:center; font-size:20px;">
            <i class="fas fa-chart-line"></i>
        </div>
        <div>
            <div class="nh-fs-12 nh-c-muted nh-fw-500">Average CTR</div>
            <div style="font-size:22px; font-weight:700; color:var(--text-main);"><?= number_format($avgCtr, 2) ?>%</div>
            <div class="nh-fs-11 nh-c-muted"><?= (int)($completedCount ?? 0) ?> completed</div>
        </div>
    </div>
</div>

<!-- Campaigns Table Card -->
<div class="card nh-br-12 nh-bg-card nh-b-border nh-ov-hidden">
    <div class="nh-p-16-20 nh-bb-border nh-d-flex nh-jc-between nh-ai-center">
        <h2 style="margin:0; font-size:16px; font-weight:600; color:var(--text-main);">
            <i class="fas fa-layer-group nh-c-primary nh-mr-6"></i> Your Promotion Campaigns
        </h2>
        <span class="badge badge-light nh-p-4-10 nh-br-20 nh-fs-12 nh-bg-sec nh-c-muted">
            <?= count($campaigns) ?> Total
        </span>
    </div>

    <?php if (empty($campaigns)): ?>
        <div style="padding:48px 24px; text-align:center;">
            <div style="width:64px; height:64px; border-radius:50%; background:rgba(var(--primary-rgb, 99, 102, 241), 0.1); color:var(--primary); display:flex; align-items:center; justify-content:center; font-size:28px; margin:0 auto 16px;">
                <i class="fas fa-bullhorn"></i>
            </div>
            <h3 style="margin:0 0 8px 0; font-size:18px; font-weight:600; color:var(--text-main);">No Promoted Jobs Yet</h3>
            <p class="nh-maxw-440" style="margin:0 0 20px 0; font-size:14px; color:var(--text-muted); margin-left:auto; margin-right:auto">
                Give your job postings maximum visibility! Promote your jobs to the homepage featured strip or pin them to the top of candidate searches.
            </p>
            <a href="<?= url('/recruiter/ads/promote') ?>" class="btn btn-primary nh-fw-600">
                <i class="fas fa-rocket"></i> Launch Your First Promotion
            </a>
        </div>
    <?php else: ?>
        <!-- Filters & Status Tabs -->
        <div style="padding: 12px 20px; background: var(--bg-surface, rgba(0,0,0,0.02)); border-bottom: 1px solid var(--border-color); display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
            <button type="button" class="btn btn-sm camp-filter-btn active" data-csp-click="filterCampaigns" data-csp-arg0="all" data-csp-arg1-type="this" style="font-size: 13px; font-weight: 600; border-radius: 20px; padding: 4px 14px; background: var(--primary); color: #ffffff; border: 1px solid var(--primary); cursor: pointer;">
                All (<?= count($campaigns) ?>)
            </button>
            <button type="button" class="btn btn-sm camp-filter-btn" data-csp-click="filterCampaigns" data-csp-arg0="active" data-csp-arg1-type="this" style="font-size: 13px; font-weight: 600; border-radius: 20px; padding: 4px 14px; background: transparent; color: var(--text-secondary); border: 1px solid var(--border-color); cursor: pointer;">
                Active Running (<?= count(array_filter($campaigns, fn($c) => $c['status'] === 'active')) ?>)
            </button>
            <button type="button" class="btn btn-sm camp-filter-btn" data-csp-click="filterCampaigns" data-csp-arg0="pending" data-csp-arg1-type="this" style="font-size: 13px; font-weight: 600; border-radius: 20px; padding: 4px 14px; background: transparent; color: var(--text-secondary); border: 1px solid var(--border-color); cursor: pointer;">
                In Review &amp; Scheduled (<?= count(array_filter($campaigns, fn($c) => in_array($c['status'], ['paid_pending_review', 'scheduled', 'approved_pending_start']))) ?>)
            </button>
            <button type="button" class="btn btn-sm camp-filter-btn" data-csp-click="filterCampaigns" data-csp-arg0="history" data-csp-arg1-type="this" style="font-size: 13px; font-weight: 600; border-radius: 20px; padding: 4px 14px; background: transparent; color: var(--text-secondary); border: 1px solid var(--border-color); cursor: pointer;">
                History &amp; Expired (<?= count(array_filter($campaigns, fn($c) => in_array($c['status'], ['completed', 'expired', 'cancelled', 'rejected_refunded']))) ?>)
            </button>
        </div>

        <div class="table-responsive nh-ovx-auto">
            <table class="table nh-w-100 nh-m-0 nh-b-collapse">
                <thead>
                    <tr class="nh-bg-sec nh-bb-border nh-ta-left nh-fs-12 nh-c-muted nh-tt-upper nh-ls-05">
                        <th scope="col" class="nh-p-12-16">Campaign Reference</th>
                        <th scope="col" class="nh-p-12-16">Promoted Listing</th>
                        <th scope="col" class="nh-p-12-16">Placement</th>
                        <th scope="col" class="nh-p-12-16">Schedule & Status</th>
                        <th scope="col" class="nh-p-12-16 nh-ta-center">Impressions</th>
                        <th scope="col" class="nh-p-12-16 nh-ta-center">Clicks (CTR)</th>
                        <th scope="col" class="nh-p-12-16 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($campaigns as $c): ?>
                        <?php 
                            $status = $c['status'];
                            $isPaused = !empty($c['is_paused']);
                            $badgeClass = match($status) {
                                'active'                                 => $isPaused ? 'badge-secondary' : 'badge-success',
                                'paid_pending_review'                    => 'badge-warning',
                                'scheduled', 'approved_pending_start'   => 'badge-info',
                                'cart'                                   => 'badge-info',
                                'completed'                              => 'badge-primary',
                                'rejected_refunded'                      => 'badge-danger',
                                'cancelled'                              => 'badge-danger',
                                default                                  => 'badge-secondary'
                            };
                            $statusLabel = match($status) {
                                'active'                                 => $isPaused ? 'Paused' : 'Active & Running',
                                'paid_pending_review'                    => 'Under Review',
                                'scheduled', 'approved_pending_start'   => 'Scheduled',
                                'cart'                                   => 'Hold Pending',
                                'completed'                              => 'Completed',
                                'rejected_refunded'                      => 'Rejected & Refunded',
                                'cancelled'                              => 'Cancelled',
                                default                                  => ucfirst($status)
                            };
                            $ctr = (int)$c['impressions_count'] > 0 
                                ? round(((int)$c['clicks_count'] / (int)$c['impressions_count']) * 100, 2) 
                                : 0.00;
                        ?>
                        <tr class="campaign-row" data-status="<?= e($c['status']) ?>" style="border-bottom:1px solid var(--border-color); font-size:14px; vertical-align:middle;">
                            <td class="nh-p-14-16">
                                <div class="nh-fw-600 nh-ff-mono nh-c-primary nh-fs-13">
                                    <?= e($c['booking_reference']) ?>
                                </div>
                                <div class="nh-fs-11 nh-c-muted">
                                    Created <?= e(formatDate((string)$c['created_at'])) ?>
                                </div>
                            </td>
                            <td class="nh-p-14-16">
                                <div style="font-weight:600; color:var(--text-main);">
                                    <?php if (!empty($c['job_slug'])): ?>
                                        <a href="<?= e(url('/jobs/' . $c['job_slug'])) ?>" target="_blank" class="nh-c-inherit nh-td-none">
                                            <?= e($c['headline'] ?: ($c['job_title'] ?? 'Listing #' . $c['promoted_id'])) ?> <i class="fas fa-external-link-alt nh-fs-10 nh-c-muted"></i>
                                        </a>
                                    <?php else: ?>
                                        <?= e($c['headline'] ?: ($c['job_title'] ?? 'Campaign #' . $c['id'])) ?>
                                    <?php endif; ?>
                                </div>
                                <div class="nh-fs-12 nh-c-muted">
                                    <?= e($c['package_name'] ?? ($c['duration_days'] . ' Days')) ?> &bull; <span class="nh-tt-upper nh-fs-10 nh-fw-700 nh-c-primary"><?= e($c['ad_type'] ?? 'sponsored_job') ?></span>
                                </div>
                                <?php if ($status === 'rejected_refunded'): ?>
                                    <div class="nh-fs-12 nh-fw-600 nh-mt-4" style="color:#b91c1c;">
                                        <i class="fas fa-undo-alt nh-mr-4"></i>Full refund issued<?= !empty($c['rejection_reason']) ? (' &bull; Reason: ' . e($c['rejection_reason'])) : '' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-14-16">
                                <span class="badge" style="background:rgba(99, 102, 241, 0.1); color:var(--primary); border:1px solid rgba(99, 102, 241, 0.2); border-radius:6px; padding:4px 8px; font-size:12px;">
                                    <?= e($c['placement_name']) ?>
                                </span>
                            </td>
                            <td class="nh-p-14-16">
                                <div class="nh-d-flex nh-ai-center nh-gap-6 nh-mb-4">
                                    <span class="badge <?= e($badgeClass) ?>" style="padding:3px 8px; border-radius:4px; font-size:11px; font-weight:600;">
                                        <?= e($statusLabel) ?>
                                    </span>
                                </div>
                                <div class="nh-fs-12 nh-c-muted">
                                    <?= e(formatDate((string)$c['start_date'])) ?> – <?= e(formatDate((string)$c['end_date'])) ?>
                                </div>
                            </td>
                            <td style="padding:14px 16px; text-align:center; font-weight:600; color:var(--text-main);">
                                <?= number_format((int)$c['impressions_count']) ?>
                            </td>
                            <td class="nh-p-14-16 nh-ta-center">
                                <div style="font-weight:600; color:var(--text-main);"><?= number_format((int)$c['clicks_count']) ?></div>
                                <div class="nh-fs-11 nh-c-muted"><?= number_format($ctr, 2) ?>% CTR</div>
                            </td>
                            <td class="nh-p-14-16 nh-ta-right">
                                <div class="nh-d-iflex nh-gap-6 nh-ai-center">
                                    <?php if ($status === 'cart'): ?>
                                        <a href="<?= e(url('/recruiter/ads/checkout/' . $c['booking_reference'])) ?>" class="btn btn-warning btn-sm nh-fs-12 nh-fw-600">
                                            <i class="fas fa-credit-card"></i> Pay Now
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= e(url('/recruiter/ads/analytics/' . $c['id'])) ?>" class="btn btn-outline-primary btn-sm nh-fs-12" title="View Analytics">
                                            <i class="fas fa-chart-bar"></i> Analytics
                                        </a>

                                        <?php if ($status === 'active'): ?>
                                            <?php if ($isPaused): ?>
                                                <form action="<?= e(url('/recruiter/ads/resume/' . $c['id'])) ?>" method="POST" class="nh-m-0">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="btn btn-outline-success btn-sm" style="font-size:11px; padding:3px 8px;" title="Resume Campaign">
                                                        <i class="fas fa-play"></i>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form action="<?= e(url('/recruiter/ads/pause/' . $c['id'])) ?>" method="POST" class="nh-m-0">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="btn btn-outline-secondary btn-sm" style="font-size:11px; padding:3px 8px;" title="Pause Campaign">
                                                        <i class="fas fa-pause"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <form action="<?= e(url('/recruiter/ads/duplicate/' . $c['id'])) ?>" method="POST" class="nh-m-0">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-outline-secondary btn-sm" style="font-size:11px; padding:3px 8px;" title="Duplicate Campaign">
                                                <i class="fas fa-copy"></i>
                                            </button>
                                        </form>

                                        <a href="<?= e(url('/recruiter/ads/invoice/' . $c['id'])) ?>" class="btn btn-outline-secondary btn-sm nh-fs-12" title="Tax Invoice">
                                            <i class="fas fa-file-invoice"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script nonce="<?= cspNonce() ?>">
function filterCampaigns(type, btn) {
    document.querySelectorAll('.camp-filter-btn').forEach(b => {
        b.style.background = 'transparent';
        b.style.color = 'var(--text-secondary)';
        b.style.borderColor = 'var(--border-color)';
    });
    btn.style.background = 'var(--primary)';
    btn.style.color = '#ffffff';
    btn.style.borderColor = 'var(--primary)';

    document.querySelectorAll('.campaign-row').forEach(row => {
        const st = row.getAttribute('data-status');
        if (type === 'all') {
            row.style.display = '';
        } else if (type === 'active') {
            row.style.display = (st === 'active') ? '' : 'none';
        } else if (type === 'pending') {
            row.style.display = (st === 'paid_pending_review' || st === 'scheduled' || st === 'approved_pending_start') ? '' : 'none';
        } else if (type === 'history') {
            row.style.display = (['completed', 'expired', 'cancelled', 'rejected_refunded'].includes(st)) ? '' : 'none';
        }
    });
}
if (window.NexHireActions) {
    window.NexHireActions.register({ filterCampaigns: filterCampaigns });
}
</script>
