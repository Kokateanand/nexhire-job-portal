<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-mb-24 nh-flex-wrap nh-gap-16">
    <div>
        <h1 class="dashboard-title nh-ads-page-title">
            Ads &amp; Promotions Management Hub
        </h1>
        <p class="dashboard-subtitle nh-m-0 nh-c-sec nh-fs-14">
            Moderate recruiter campaigns, oversee calendar slot inventory, manage pricing packages, and control house banners.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <a href="<?= url('/admin/ads/export') ?>" class="btn btn-outline nh-d-iflex nh-ai-center nh-gap-6">
            <i class="fas fa-file-csv"></i> Export CSV Report
        </a>
        <button type="button" class="btn btn-outline nh-d-iflex nh-ai-center nh-gap-6" data-csp-click="openPackageModal">
            <i class="fas fa-box"></i> Add Duration Package
        </button>
        <button type="button" class="btn btn-primary nh-d-iflex nh-ai-center nh-gap-6" data-csp-click="openAddModal">
            <i class="fas fa-plus"></i> Add House Banner
        </button>
    </div>
</div>

<!-- System Controls & Emergency Kill-Switch Bar -->
<div class="card nh-ads-status-strip">
    <form action="<?= url('/admin/ads/settings') ?>" method="POST" class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16 nh-m-0">
        <?= csrf_field() ?>
        <div class="nh-d-flex nh-ai-center nh-gap-24 nh-flex-wrap">
            <div class="nh-d-flex nh-ai-center nh-gap-8">
                <span class="nh-ads-strip-label">Global Advertising Module:</span>
                <label class="nh-m-0 nh-cur-pointer nh-d-iflex nh-ai-center nh-gap-6">
                    <input type="checkbox" name="advertising_enabled" value="1" <?= (!empty($adSettings['advertising_enabled']) && $adSettings['advertising_enabled'] === '1') ? 'checked' : '' ?> data-auto-submit="1">
                    <span class="nh-ads-strip-state <?= (!empty($adSettings['advertising_enabled']) && $adSettings['advertising_enabled'] === '1') ? 'nh-ads-strip-state--on' : 'nh-ads-strip-state--off' ?>">
                        <?= (!empty($adSettings['advertising_enabled']) && $adSettings['advertising_enabled'] === '1') ? 'ENABLED &amp; ACTIVE' : 'EMERGENCY DISABLED' ?>
                    </span>
                </label>
            </div>

            <div class="nh-d-flex nh-ai-center nh-gap-8">
                <span class="nh-fs-13 nh-fw-600 nh-c-muted">Candidate Boosts:</span>
                <label class="nh-m-0 nh-cur-pointer nh-d-iflex nh-ai-center nh-gap-6">
                    <input type="checkbox" name="jobseeker_ads_enabled" value="1" <?= (!empty($adSettings['jobseeker_ads_enabled']) && $adSettings['jobseeker_ads_enabled'] === '1') ? 'checked' : '' ?> data-auto-submit="1">
                    <span class="nh-ads-strip-val">
                        <?= (!empty($adSettings['jobseeker_ads_enabled']) && $adSettings['jobseeker_ads_enabled'] === '1') ? 'Enabled' : 'Disabled' ?>
                    </span>
                </label>
            </div>

            <div class="nh-d-flex nh-ai-center nh-gap-8">
                <span class="nh-fs-13 nh-fw-600 nh-c-muted">Verified Fast-Track KYC Approval:</span>
                <label class="nh-m-0 nh-cur-pointer nh-d-iflex nh-ai-center nh-gap-6">
                    <input type="checkbox" name="ad_auto_approval_enabled" value="1" <?= (!empty($adSettings['ad_auto_approval_enabled']) && $adSettings['ad_auto_approval_enabled'] === '1') ? 'checked' : '' ?> data-auto-submit="1">
                    <span class="nh-ads-strip-val">
                        <?= (!empty($adSettings['ad_auto_approval_enabled']) && $adSettings['ad_auto_approval_enabled'] === '1') ? 'Auto-Approve Verified' : 'Manual Moderation for All' ?>
                    </span>
                </label>
            </div>
        </div>

        <button type="submit" class="btn btn-outline btn-sm nh-fs-12 nh-p-6-14">
            <i class="fas fa-save"></i> Save Settings
        </button>
    </form>
</div>

<?php
$curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
$curCode = function_exists('currencyCode') ? currencyCode() : 'INR';
?>
<!-- KPI Cards Banner -->
<div class="nh-grid-fit-220 nh-gap-16 nh-mb-28">
    <div class="card nh-ads-stat-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
            <span class="nh-fs-12 nh-fw-700 nh-tt-upper nh-c-muted">Total Ad Revenue</span>
            <div class="nh-ads-stat-icon nh-ads-stat-icon--green">
                <i class="fas fa-wallet"></i>
            </div>
        </div>
        <div class="nh-fs-24 nh-fw-800 nh-c-text"><?= e(formatCurrency((float)($totalRevenue ?? 0))) ?></div>
        <div class="nh-fs-11 nh-c-muted nh-mt-4">Collected via paid self-service ads</div>
    </div>

    <div class="card nh-ads-stat-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
            <span class="nh-fs-12 nh-fw-700 nh-tt-upper nh-c-muted">Pending Moderation</span>
            <div class="nh-ads-stat-icon nh-ads-stat-icon--amber">
                <i class="fas fa-clock"></i>
            </div>
        </div>
        <div class="nh-fs-24 nh-fw-800 nh-c-amber"><?= count($pendingBookings ?? []) ?></div>
        <div class="nh-fs-11 nh-c-muted nh-mt-4">Awaiting manual admin review</div>
    </div>

    <div class="card nh-ads-stat-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
            <span class="nh-fs-12 nh-fw-700 nh-tt-upper nh-c-muted">Live Campaigns</span>
            <div class="nh-ads-stat-icon nh-ads-stat-icon--primary">
                <i class="fas fa-bullhorn"></i>
            </div>
        </div>
        <div class="nh-fs-24 nh-fw-800 nh-c-primary"><?= count($activeBookings ?? []) ?></div>
        <div class="nh-fs-11 nh-c-muted nh-mt-4">Currently running on public site</div>
    </div>

    <div class="card nh-ads-stat-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
            <span class="nh-fs-12 nh-fw-700 nh-tt-upper nh-c-muted">House Banners</span>
            <div class="nh-ads-stat-icon nh-ads-stat-icon--blue">
                <i class="fas fa-image"></i>
            </div>
        </div>
        <div class="nh-fs-24 nh-fw-800 nh-c-text"><?= count($houseAds ?? $ads ?? []) ?></div>
        <div class="nh-fs-11 nh-c-muted nh-mt-4">Static/AdSense banner widgets</div>
    </div>
</div>

<!-- Tabs Navigation -->
<div class="nh-ads-tabs-bar">
    <button type="button" class="tab-btn nh-ads-tab-btn active" data-csp-click="showTab" data-csp-arg0="tab-moderation" data-csp-arg1-type="this">
        <i class="fas fa-tasks"></i> Moderation Queue
        <?php if (!empty($pendingBookings)): ?>
            <span class="badge nh-ads-tab-count"><?= count($pendingBookings) ?></span>
        <?php endif; ?>
    </button>
    <button type="button" class="tab-btn nh-ads-tab-btn" data-csp-click="showTab" data-csp-arg0="tab-active" data-csp-arg1-type="this">
        <i class="fas fa-play-circle"></i> Active Campaigns (<?= count($activeBookings ?? []) ?>)
    </button>
    <button type="button" class="tab-btn nh-ads-tab-btn" data-csp-click="showTab" data-csp-arg0="tab-scheduled" data-csp-arg1-type="this">
        <i class="fas fa-calendar-check"></i> Scheduled (<?= count($scheduledBookings ?? []) ?>)
    </button>
    <button type="button" class="tab-btn nh-ads-tab-btn" data-csp-click="showTab" data-csp-arg0="tab-house" data-csp-arg1-type="this">
        <i class="fas fa-ad"></i> House Ads &amp; Banners (<?= count($houseAds ?? $ads ?? []) ?>)
    </button>
    <button type="button" class="tab-btn nh-ads-tab-btn" data-csp-click="showTab" data-csp-arg0="tab-inventory" data-csp-arg1-type="this">
        <i class="fas fa-calendar-alt"></i> Inventory &amp; Blackouts
    </button>
    <button type="button" class="tab-btn nh-ads-tab-btn" data-csp-click="showTab" data-csp-arg0="tab-packages" data-csp-arg1-type="this">
        <i class="fas fa-tags"></i> Packages &amp; Pricing
    </button>
    <button type="button" class="tab-btn nh-ads-tab-btn" data-csp-click="showTab" data-csp-arg0="tab-history" data-csp-arg1-type="this">
        <i class="fas fa-receipt"></i> History &amp; Refunds
    </button>
</div>

<!-- ========================================== -->
<!-- TAB 1: MODERATION QUEUE                    -->
<!-- ========================================== -->
<div id="tab-moderation" class="tab-pane">
    <div class="card nh-ads-pane-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16">
            <div>
                <h3 class="nh-fs-16 nh-fw-700 nh-m-0">Campaigns Awaiting Review</h3>
                <p class="nh-ads-pane-sub">Review listings submitted by unverified or new recruiters before allowing public placement.</p>
            </div>
        </div>

        <?php if (empty($pendingBookings)): ?>
            <div class="nh-ads-empty-pane">
                <i class="fas fa-check-circle nh-fs-36 nh-c-green nh-mb-12 nh-d-block"></i>
                <h4 class="nh-fs-16 nh-fw-700 nh-mb-4">No Pending Reviews</h4>
                <p class="nh-fs-13 nh-m-0">All paid campaign booking requests are reviewed and up to date.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                    <thead>
                        <tr class="nh-ads-thead-row">
                            <th scope="col" class="nh-p-12">Reference</th>
                            <th scope="col" class="nh-p-12">Promoted Item</th>
                            <th scope="col" class="nh-p-12">Company / Recruiter</th>
                            <th scope="col" class="nh-p-12">Placement</th>
                            <th scope="col" class="nh-p-12">Dates &amp; Paid</th>
                            <th scope="col" class="nh-p-12 nh-ta-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingBookings as $b): ?>
                            <tr class="nh-bb-border nh-fs-14">
                                <td class="nh-p-12">
                                    <code class="nh-fw-700 nh-c-primary"><?= e($b['booking_reference']) ?></code>
                                </td>
                                <td class="nh-p-12">
                                    <strong><?= e($b['job_title'] ?? ('Item #' . $b['promoted_id'])) ?></strong>
                                    <?php if (!empty($b['job_slug'])): ?>
                                        <div class="nh-fs-12 nh-mt-2">
                                            <a href="<?= e(url('/jobs/' . e($b['job_slug']))) ?>" target="_blank" class="nh-c-primary nh-td-none">
                                                <i class="fas fa-external-link-alt"></i> Preview Job
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="nh-p-12">
                                    <div><?= e($b['company_name'] ?? 'Individual Recruiter') ?></div>
                                    <div class="nh-fs-12 nh-c-muted"><a href="mailto:<?= e($b['user_email']) ?>" class="nh-c-inherit nh-td-none"><?= e($b['user_email']) ?></a></div>
                                </td>
                                <td class="nh-p-12">
                                    <span class="badge nh-ads-slot-badge">
                                        <?= e($b['placement_name']) ?>
                                    </span>
                                </td>
                                <td class="nh-p-12">
                                    <div class="nh-fw-600"><?= e(formatDate((string)$b['start_date'])) ?> &mdash; <?= e(formatDate((string)$b['end_date'])) ?></div>
                                    <div class="nh-fs-12 nh-c-green nh-fw-700"><?= e(formatCurrency((float)$b['total_amount'])) ?> Paid</div>
                                </td>
                                <td class="nh-p-12 nh-ta-right">
                                    <div class="nh-d-iflex nh-gap-8 nh-flex-wrap">
                                        <button type="button" class="btn btn-outline btn-sm" data-csp-click="openAdminPreviewModal" data-csp-arg0="<?= (int)$b['id'] ?>" data-csp-arg0-type="number">
                                            <i class="fas fa-eye"></i> Preview
                                        </button>
                                        <button type="button" class="btn btn-ghost btn-sm" data-csp-click="openHistoryModal" data-csp-arg0="<?= (int)$b['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($b['booking_reference']) ?>" title="Audit Trail">
                                            <i class="fas fa-history"></i>
                                        </button>
                                        <form action="<?= e(url('/admin/ads/approve/' . $b['id'])) ?>" method="POST" data-confirm="Approve and activate this campaign immediately?">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-primary btn-sm nh-ads-btn-approve">
                                                <i class="fas fa-check"></i> Approve
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-outline btn-sm nh-ads-btn-reject-outline" data-csp-click="openRejectModal" data-csp-arg0="<?= (int)$b['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($b['booking_reference']) ?>" data-csp-arg2="<?= (float)$b['total_amount'] ?>" data-csp-arg2-type="number">
                                            <i class="fas fa-times"></i> Reject &amp; Refund
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================== -->
<!-- TAB 2: ACTIVE MARKETPLACE CAMPAIGNS        -->
<!-- ========================================== -->
<div id="tab-active" class="tab-pane nh-d-none">
    <div class="card nh-ads-pane-card">
        <h3 class="nh-ads-pane-h3">Currently Running Campaigns</h3>

        <?php if (empty($activeBookings)): ?>
            <div class="nh-ads-empty-pane">
                <i class="fas fa-bullhorn nh-ads-empty-icon"></i>
                <h4 class="nh-fs-16 nh-fw-700 nh-mb-4">No Active Campaigns</h4>
                <p class="nh-fs-13 nh-m-0">There are no active self-service campaigns running today.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                    <thead>
                        <tr class="nh-ads-thead-row">
                            <th scope="col" class="nh-p-12">Reference</th>
                            <th scope="col" class="nh-p-12">Promoted Item</th>
                            <th scope="col" class="nh-p-12">Placement</th>
                            <th scope="col" class="nh-p-12">Active Schedule</th>
                            <th scope="col" class="nh-p-12">Impressions</th>
                            <th scope="col" class="nh-p-12">Clicks</th>
                            <th scope="col" class="nh-p-12">CTR</th>
                            <th scope="col" class="nh-p-12 nh-ta-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activeBookings as $b): ?>
                            <?php
                                $imp = (int)$b['impressions_count'];
                                $clk = (int)$b['clicks_count'];
                                $ctr = $imp > 0 ? round(($clk / $imp) * 100, 2) : 0;
                            ?>
                            <tr class="nh-bb-border nh-fs-14">
                                <td class="nh-p-12">
                                    <code class="nh-fw-700 nh-c-primary"><?= e($b['booking_reference']) ?></code>
                                </td>
                                <td class="nh-p-12">
                                    <strong><?= e($b['job_title'] ?? ('Item #' . $b['promoted_id'])) ?></strong>
                                    <div class="nh-fs-12 nh-c-muted"><?= e($b['company_name'] ?? $b['user_name']) ?></div>
                                </td>
                                <td class="nh-p-12">
                                    <span class="badge nh-ads-slot-badge">
                                        <?= e($b['placement_name']) ?>
                                    </span>
                                </td>
                                <td class="nh-p-12">
                                    <div><?= e(formatDate((string)$b['start_date'])) ?> &mdash; <?= e(formatDate((string)$b['end_date'])) ?></div>
                                    <span class="badge nh-ads-status-active">Active</span>
                                </td>
                                <td class="nh-p-12 nh-fw-700"><?= number_format($imp) ?></td>
                                <td class="nh-p-12 nh-fw-700 nh-c-green"><?= number_format($clk) ?></td>
                                <td class="nh-ads-ctr-cell"><?= (float)$ctr ?>%</td>
                                <td class="nh-p-12 nh-ta-right">
                                    <div class="nh-d-iflex nh-gap-6 nh-ai-center">
                                        <button type="button" class="btn btn-ghost btn-sm" data-csp-click="openAdminPreviewModal" data-csp-arg0="<?= (int)$b['id'] ?>" data-csp-arg0-type="number" title="Preview Ad">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button type="button" class="btn btn-ghost btn-sm" data-csp-click="openHistoryModal" data-csp-arg0="<?= (int)$b['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($b['booking_reference']) ?>" title="Audit Trail">
                                            <i class="fas fa-history"></i>
                                        </button>
                                        <form action="<?= e(url('/admin/ads/suspend/' . $b['id'])) ?>" method="POST" data-confirm="Suspend this active campaign for policy review?" class="nh-d-inline nh-m-0">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost btn-sm nh-c-amber" title="Suspend Campaign">
                                                <i class="fas fa-pause-circle"></i> Suspend
                                            </button>
                                        </form>
                                        <form action="<?= e(url('/admin/ads/cancel/' . $b['id'])) ?>" method="POST" data-confirm="Terminate this active campaign and release its slot inventory?" class="nh-d-inline nh-m-0">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost btn-sm nh-c-red" title="Terminate Campaign">
                                                <i class="fas fa-ban"></i> Terminate
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================== -->
<!-- TAB 2B: SCHEDULED CAMPAIGNS                -->
<!-- ========================================== -->
<div id="tab-scheduled" class="tab-pane nh-d-none">
    <div class="card nh-ads-pane-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16">
            <div>
                <h3 class="nh-fs-16 nh-fw-700 nh-m-0">Scheduled Future Campaigns</h3>
                <p class="nh-ads-pane-sub">These campaigns have been paid and approved, and will automatically go live when their start date arrives.</p>
            </div>
        </div>

        <?php if (empty($scheduledBookings)): ?>
            <div class="nh-ads-empty-pane">
                <i class="fas fa-calendar-check nh-ads-empty-icon"></i>
                <h4 class="nh-fs-16 nh-fw-700 nh-mb-4">No Scheduled Campaigns</h4>
                <p class="nh-fs-13 nh-m-0">No future campaigns are currently waiting to launch.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                    <thead>
                        <tr class="nh-ads-thead-row">
                            <th scope="col" class="nh-p-12">Reference</th>
                            <th scope="col" class="nh-p-12">Promoted Item</th>
                            <th scope="col" class="nh-p-12">Placement</th>
                            <th scope="col" class="nh-p-12">Scheduled Window</th>
                            <th scope="col" class="nh-p-12">Amount Paid</th>
                            <th scope="col" class="nh-p-12 nh-ta-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($scheduledBookings as $b): ?>
                            <tr class="nh-bb-border nh-fs-14">
                                <td class="nh-p-12">
                                    <code class="nh-fw-700 nh-c-primary"><?= e($b['booking_reference']) ?></code>
                                </td>
                                <td class="nh-p-12">
                                    <strong><?= e($b['job_title'] ?? ('Item #' . $b['promoted_id'])) ?></strong>
                                    <div class="nh-fs-12 nh-c-muted"><?= e($b['company_name'] ?? $b['user_name']) ?></div>
                                </td>
                                <td class="nh-p-12">
                                    <span class="badge nh-ads-slot-badge">
                                        <?= e($b['placement_name']) ?>
                                    </span>
                                </td>
                                <td class="nh-p-12">
                                    <div><?= e(formatDate((string)$b['start_date'])) ?> &mdash; <?= e(formatDate((string)$b['end_date'])) ?></div>
                                    <span class="badge nh-ads-status-scheduled">Scheduled</span>
                                </td>
                                <td class="nh-p-12 nh-fw-700 nh-c-green">
                                    <?= e(formatCurrency((float)$b['total_amount'])) ?>
                                </td>
                                <td class="nh-p-12 nh-ta-right">
                                    <div class="nh-d-iflex nh-gap-6 nh-ai-center">
                                        <button type="button" class="btn btn-outline btn-sm" data-csp-click="openAdminPreviewModal" data-csp-arg0="<?= (int)$b['id'] ?>" data-csp-arg0-type="number">
                                            <i class="fas fa-eye"></i> Preview
                                        </button>
                                        <button type="button" class="btn btn-ghost btn-sm" data-csp-click="openHistoryModal" data-csp-arg0="<?= (int)$b['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($b['booking_reference']) ?>" title="Audit Trail">
                                            <i class="fas fa-history"></i>
                                        </button>
                                        <form action="<?= e(url('/admin/ads/cancel/' . $b['id'])) ?>" method="POST" data-confirm="Cancel this scheduled campaign and release its slot inventory?" class="nh-d-inline nh-m-0">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost btn-sm nh-c-red" title="Cancel Campaign">
                                                <i class="fas fa-ban"></i> Cancel
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================== -->
<!-- TAB 3: HOUSE ADS & CUSTOM BANNERS          -->
<!-- ========================================== -->
<div id="tab-house" class="tab-pane nh-d-none">
    <div class="card nh-ads-pane-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-12">
            <h3 class="nh-fs-16 nh-fw-700 nh-m-0">Platform House Ads &amp; Custom Scripts</h3>
            <button type="button" class="btn btn-primary btn-sm" data-csp-click="openAddModal">
                <i class="fas fa-plus"></i> Add Advertisement
            </button>
        </div>

        <div class="table-responsive">
            <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr class="nh-ads-thead-row">
                        <th scope="col" class="nh-p-12">Title</th>
                        <th scope="col" class="nh-p-12">Placement</th>
                        <th scope="col" class="nh-p-12">Type</th>
                        <th scope="col" class="nh-p-12">Preview</th>
                        <th scope="col" class="nh-p-12">Clicks</th>
                        <th scope="col" class="nh-p-12">Status</th>
                        <th scope="col" class="nh-p-12 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $houseList = $houseAds ?? $ads ?? []; ?>
                    <?php if (empty($houseList)): ?>
                        <tr>
                            <td colspan="7" class="nh-ads-empty-pane--compact">
                                No house banner advertisements configured yet.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($houseList as $ad): ?>
                            <tr class="nh-bb-border nh-fs-14">
                                <td class="nh-p-12"><strong><?= e($ad['title']) ?></strong></td>
                                <td class="nh-p-12">
                                    <span class="badge nh-ads-house-cat">
                                        <?= e($ad['placement']) ?>
                                    </span>
                                </td>
                                <td class="nh-p-12">
                                    <span class="badge nh-ads-house-type <?= ($ad['ad_type'] ?? 'image') === 'image' ? 'nh-ads-house-type--image' : 'nh-ads-house-type--code' ?>">
                                        <?= e($ad['ad_type'] ?: 'image') ?>
                                    </span>
                                </td>
                                <td class="nh-p-12">
                                    <?php if (($ad['ad_type'] ?? 'image') === 'image'): ?>
                                        <?php if (!empty($ad['image_path'])): ?>
                                            <a href="<?= e(asset('uploads/' . $ad['image_path'])) ?>" target="_blank" class="nh-d-iflex nh-ai-center nh-gap-6 nh-c-primary nh-td-none">
                                                <i class="fas fa-image"></i> View Banner
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">No Image</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <code class="nh-ads-code-chip">
                                            <?= htmlspecialchars(substr($ad['ad_code'] ?? '', 0, 35)) ?>...
                                        </code>
                                    <?php endif; ?>
                                </td>
                                <td class="nh-p-12"><strong><?= (int)($ad['clicks_count'] ?? 0) ?></strong></td>
                                <td class="nh-p-12">
                                    <form action="<?= e(url('/admin/ads/toggle/' . $ad['id'])) ?>" method="POST" class="nh-d-inline">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="badge badge-<?= $ad['is_active'] ? 'success' : 'danger' ?> nh-b-none nh-cur-pointer">
                                            <?= $ad['is_active'] ? 'Active' : 'Paused' ?>
                                        </button>
                                    </form>
                                </td>
                                <td class="nh-p-12 nh-ta-right">
                                    <button type="button" class="btn btn-ghost btn-sm nh-c-primary" data-csp-click="openEditModal" data-csp-arg0="<?= e(json_encode($ad)) ?>" data-csp-arg0-type="json"><i class="fas fa-edit"></i> Edit</button>
                                    <form action="<?= e(url('/admin/ads/delete/' . $ad['id'])) ?>" method="POST" class="nh-d-inline" data-confirm="Delete this advertisement permanently?">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger"><i class="fas fa-trash-alt"></i> Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- TAB 4: INVENTORY & BLACKOUT DATES          -->
<!-- ========================================== -->
<div id="tab-inventory" class="tab-pane nh-d-none">
    <div class="nh-ads-inv-grid">
        
        <!-- Placements Capacity Table -->
        <div class="card nh-ads-pane-card">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-12">
                <div>
                    <h3 class="nh-fs-16 nh-fw-700 nh-m-0">Placement Slot Capacity</h3>
                    <p class="nh-ads-pane-sub--sm">Manage advertising placements, dimensions, and capacity.</p>
                </div>
                <button type="button" class="btn btn-primary btn-sm" data-csp-click="openPlacementModal">
                    <i class="fas fa-plus"></i> New Placement Slot
                </button>
            </div>
            
            <div class="table-responsive">
            <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr class="nh-ads-thead-row">
                        <th scope="col" class="nh-p-10">Placement</th>
                        <th scope="col" class="nh-p-10">Dimensions</th>
                        <th scope="col" class="nh-p-10">Capacity</th>
                        <th scope="col" class="nh-p-10 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($placements as $p): ?>
                        <tr class="nh-bb-border nh-fs-14">
                            <td class="nh-p-12">
                                <strong><?= e($p['name']) ?></strong>
                                <div class="nh-fs-11 nh-c-muted"><code><?= e($p['slug']) ?></code> &bull; <?= e($p['position'] ?? 'middle') ?></div>
                            </td>
                            <td class="nh-p-12">
                                <div class="nh-fs-12 nh-fw-600 nh-c-primary">
                                    <?= e($p['desktop_dimensions'] ?? '728x90') ?>
                                </div>
                                <div class="nh-fs-10 nh-c-muted">
                                    Mob: <?= e($p['mobile_dimensions'] ?? '320x50') ?>
                                </div>
                            </td>
                            <td class="nh-p-12">
                                <form action="<?= e(url('/admin/ads/placements/update/' . $p['id'])) ?>" method="POST" class="nh-d-flex nh-ai-center nh-gap-8">
                                    <?= csrf_field() ?>
                                    <input type="number" name="max_concurrent" value="<?= (int)$p['max_concurrent'] ?>" min="1" max="50" class="form-control nh-ads-max-input" aria-label="Max Concurrent Slots for <?= e($p['name']) ?>" title="Max Concurrent Slots">
                                    <label class="nh-fs-11 nh-d-flex nh-ai-center nh-gap-4 nh-m-0 nh-cur-pointer nh-touch-check-wrap">
                                        <input type="checkbox" name="is_active" value="1" <?= $p['is_active'] ? 'checked' : '' ?>> Active
                                    </label>
                                    <button type="submit" class="btn btn-outline btn-sm nh-ads-btn-mini">Save</button>
                                </form>
                            </td>
                            <td class="nh-p-12 nh-ta-right">
                                <button type="button" class="btn btn-ghost btn-sm" data-csp-click="editPlacement" data-csp-arg0="<?= e(json_encode($p)) ?>" data-csp-arg0-type="json">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <!-- Blackout Dates Management -->
        <div>
            <!-- Add Blackout Form -->
            <div class="card nh-ads-pane-card nh-ads-pane-card--mb">
                <h3 class="nh-ads-pane-h3">
                    <i class="fas fa-lock nh-c-red"></i> Block Out Dates
                </h3>
                <form action="<?= url('/admin/ads/block-dates') ?>" method="POST">
                    <?= csrf_field() ?>
                    <div class="form-group mb-3">
                        <label for="blackoutPlacementSelect" class="form-label nh-fs-13 nh-fw-600">Placement</label>
                        <select id="blackoutPlacementSelect" name="placement_id" class="form-control" required>
                            <?php foreach ($placements as $p): ?>
                                <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (<?= e($p['slug']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="nh-ads-grid-2">
                        <div>
                            <label for="blackoutStartDate" class="form-label nh-fs-12 nh-fw-600">Start Date</label>
                            <input id="blackoutStartDate" type="date" name="start_date" min="<?= date('Y-m-d') ?>" class="form-control" required>
                        </div>
                        <div>
                            <label for="blackoutEndDate" class="form-label nh-fs-12 nh-fw-600">End Date</label>
                            <input id="blackoutEndDate" type="date" name="end_date" min="<?= date('Y-m-d') ?>" class="form-control" required>
                        </div>
                    </div>
                    <div class="form-group mb-3">
                        <label for="blackoutReasonInput" class="form-label nh-fs-12 nh-fw-600">Reason (Internal note)</label>
                        <input id="blackoutReasonInput" type="text" name="reason" class="form-control" placeholder="e.g. Platform site overhaul / Exclusive sponsor" required>
                    </div>
                    <button type="submit" class="btn btn-outline nh-ads-btn-danger-full">
                        <i class="fas fa-ban"></i> Apply Blackout
                    </button>
                </form>
            </div>

            <!-- Existing Blackout List -->
            <div class="card nh-ads-pane-card">
                <h4 class="nh-ads-pane-h4">Active Blackouts</h4>
                <?php if (empty($blockedDates)): ?>
                    <div class="nh-fs-13 nh-c-muted">No calendar blackouts currently configured.</div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-10">
                        <?php foreach ($blockedDates as $bd): ?>
                            <div class="nh-ads-blackout-row">
                                <div>
                                    <div class="nh-fw-700"><?= e($bd['placement_name']) ?></div>
                                    <div class="nh-fs-12 nh-c-muted"><?= e(formatDate((string)$bd['start_date'])) ?> &mdash; <?= e(formatDate((string)$bd['end_date'])) ?></div>
                                    <div class="nh-fs-11 nh-c-red"><?= e($bd['reason']) ?></div>
                                </div>
                                <form action="<?= e(url('/admin/ads/unblock-dates/' . $bd['id'])) ?>" method="POST" data-confirm="Remove this blackout window?">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-ghost btn-sm nh-c-red" aria-label="Remove blackout window" title="Remove blackout window"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<!-- ========================================== -->
<!-- TAB 5: PACKAGES & PRICING                  -->
<!-- ========================================== -->
<div id="tab-packages" class="tab-pane nh-d-none">
    <div class="card nh-ads-pane-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20">
            <div>
                <h3 class="nh-fs-16 nh-fw-700 nh-m-0">Marketplace Duration Packages</h3>
                <p class="nh-ads-pane-sub">Control self-service promotion duration tiers, base <?= e($curCode) ?> prices, and placement assignments.</p>
            </div>
            <button type="button" class="btn btn-primary btn-sm" data-csp-click="openPackageModal">
                <i class="fas fa-plus"></i> New Package
            </button>
        </div>

        <div class="table-responsive">
            <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr class="nh-ads-thead-row">
                        <th scope="col" class="nh-p-12">Package Name</th>
                        <th scope="col" class="nh-p-12">Placement</th>
                        <th scope="col" class="nh-p-12">Duration</th>
                        <th scope="col" class="nh-p-12">Delivery Cap</th>
<?php
$adminTaxPct = class_exists('PaymentService') ? PaymentService::getTaxPercentage() : (float)(function_exists('getSetting') ? getSetting('tax_percentage', '18.00') : 18.0);
$adminTaxLabel = rtrim(rtrim(number_format($adminTaxPct, 2), '0'), '.');
?>
                        <th scope="col" class="nh-p-12">Base Price (excl. GST)</th>
                        <th scope="col" class="nh-p-12">Total (+<?= e($adminTaxLabel) ?>% GST)</th>
                        <th scope="col" class="nh-p-12">Status</th>
                        <th scope="col" class="nh-p-12 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($packages as $pkg): ?>
                        <?php
                            $base = (float)$pkg['price'];
                            $gst = round($base * ($adminTaxPct / 100), 2);
                            $total = $base + $gst;
                        ?>
                        <tr class="nh-bb-border nh-fs-14">
                            <td class="nh-p-12"><strong><?= e($pkg['name']) ?></strong></td>
                            <td class="nh-p-12">
                                <span class="badge nh-ads-slot-badge nh-ads-slot-badge--pkg">
                                    <?= e($pkg['placement_name'] ?? 'All Placements') ?>
                                </span>
                            </td>
                            <td class="nh-p-12 nh-fw-700"><?= (int)$pkg['duration_days'] ?> Consecutive Days</td>
                            <td class="nh-p-12">
                                <?= !empty($pkg['included_impressions']) && (int)$pkg['included_impressions'] > 0 ? (number_format((int)$pkg['included_impressions']) . ' Views') : '<span class="nh-ads-muted-sm">Unlimited</span>' ?>
                            </td>
                            <td class="nh-p-12 nh-fw-600"><?= e(formatCurrency($base)) ?></td>
                            <td class="nh-p-12 nh-fw-700 nh-c-green"><?= e(formatCurrency($total)) ?></td>
                            <td class="nh-p-12">
                                <span class="badge <?= $pkg['is_active'] ? 'nh-ads-pkg-badge--on' : 'nh-ads-pkg-badge--off' ?>">
                                    <?= $pkg['is_active'] ? 'Active' : 'Disabled' ?>
                                </span>
                            </td>
                            <td class="nh-p-12 nh-ta-right">
                                <div class="nh-d-iflex nh-gap-6 nh-ai-center">
                                    <button type="button" class="btn btn-ghost btn-sm" data-csp-click="editPackage" data-csp-arg0="<?= e(json_encode($pkg)) ?>" data-csp-arg0-type="json">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <form action="<?= e(url('/admin/ads/packages/delete/' . $pkg['id'])) ?>" method="POST" data-confirm="Delete this duration package?" class="nh-m-0">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger" title="Delete Package">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- TAB 6: HISTORY & REFUNDS                   -->
<!-- ========================================== -->
<div id="tab-history" class="tab-pane nh-d-none">
    <div class="card nh-ads-pane-card">
        <h3 class="nh-ads-pane-h3">Archived Bookings &amp; Refund Ledger</h3>

        <?php if (empty($historyBookings)): ?>
            <div class="nh-ads-empty-pane--compact">
                No historical bookings recorded yet.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                    <thead>
                        <tr class="nh-ads-thead-row">
                            <th scope="col" class="nh-p-12">Reference</th>
                            <th scope="col" class="nh-p-12">Promoted Item</th>
                            <th scope="col" class="nh-p-12">Placement</th>
                            <th scope="col" class="nh-p-12">Schedule</th>
                            <th scope="col" class="nh-p-12">Amount</th>
                            <th scope="col" class="nh-p-12">Final Status</th>
                            <th scope="col" class="nh-p-12 nh-ta-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historyBookings as $h): ?>
                            <tr class="nh-bb-border nh-fs-14">
                                <td class="nh-p-12"><code><?= e($h['booking_reference']) ?></code></td>
                                <td class="nh-p-12">
                                    <strong><?= e($h['job_title'] ?? ('Item #' . $h['promoted_id'])) ?></strong>
                                    <div class="nh-fs-12 nh-c-muted"><?= e($h['company_name'] ?? $h['user_name']) ?></div>
                                </td>
                                <td class="nh-p-12"><?= e($h['placement_name']) ?></td>
                                <td class="nh-p-12 nh-fs-13"><?= e(formatDate((string)$h['start_date'])) ?> &mdash; <?= e(formatDate((string)$h['end_date'])) ?></td>
                                <td class="nh-p-12 nh-fw-700"><?= e(formatCurrency((float)$h['total_amount'])) ?></td>
                                <td class="nh-p-12">
                                    <?php if ($h['status'] === 'completed'): ?>
                                        <span class="badge nh-ads-status-completed">Completed</span>
                                    <?php elseif ($h['status'] === 'rejected_refunded'): ?>
                                        <span class="badge nh-ads-status-rejected">Rejected &amp; Refunded</span>
                                    <?php else: ?>
                                        <span class="badge nh-ads-status-neutral"><?= e(ucfirst($h['status'])) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="nh-p-12 nh-ta-right">
                                    <button type="button" class="btn btn-ghost btn-sm" data-csp-click="openHistoryModal" data-csp-arg0="<?= (int)$h['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($h['booking_reference']) ?>" title="View Audit Trail">
                                        <i class="fas fa-history"></i> Audit Trail
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================== -->
<!-- MODAL: REJECT WITH REFUND                  -->
<!-- ========================================== -->
<div id="rejectModal" class="modal-wrapper nh-ads-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="rejectModalTitle" data-backdrop-hide="rejectModal">
    <div class="modal-content glass-card nh-modal-panel nh-mw-500 nh-ads-modal-card">
        <button type="button" class="modal-close-btn nh-ads-modal-close nh-modal-close-44" data-csp-click="closeRejectModal" aria-label="Close dialog" title="Close (Esc)">
            <i class="fas fa-times"></i>
        </button>
        <h3 id="rejectModalTitle" class="nh-ads-modal-title-danger">
            <i class="fas fa-exclamation-triangle"></i> Reject Promotion Booking
        </h3>
        <p class="nh-ads-modal-desc">
            Rejecting this booking will immediately issue a 100% full refund of <strong id="rejectRefundText"><?= e(formatCurrency(0)) ?></strong> to the employer and release the reserved slot inventory.
        </p>

        <form id="rejectForm" action="" method="POST">
            <?= csrf_field() ?>
            <div class="form-group mb-3">
                <label class="form-label nh-fs-13 nh-fw-700">Rejection Reason (Visible to Advertiser)</label>
                <textarea name="rejection_reason" class="form-control" rows="2" required placeholder="Explain why this listing violates advertising guidelines (e.g. misleading job title, suspicious company details)..."></textarea>
            </div>

            <div class="form-group mb-3">
                <label class="form-label nh-fs-13 nh-fw-700">Internal Staff Notes (Private / Not visible to Advertiser)</label>
                <textarea name="admin_notes" class="form-control" rows="2" placeholder="Private notes for compliance and audit trail (e.g. KYC documentation expired, flagged in fraud radar)..."></textarea>
            </div>

            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-20">
                <button type="button" class="btn btn-ghost" data-csp-click="closeRejectModal">Cancel</button>
                <button type="submit" class="btn btn-primary nh-ads-btn-danger-solid">
                    Confirm Rejection &amp; Refund
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================== -->
<!-- ========================================== -->
<!-- MODAL: ADD / EDIT PACKAGE                  -->
<!-- ========================================== -->
<div id="packageModal" class="modal-wrapper nh-ads-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="pkgModalTitle" data-backdrop-hide="packageModal">
    <div class="modal-content glass-card nh-modal-panel nh-mw-540 nh-ads-modal-card">
        <button type="button" class="modal-close-btn nh-ads-modal-close nh-modal-close-44" data-csp-click="closePackageModal" aria-label="Close dialog" title="Close (Esc)">
            <i class="fas fa-times"></i>
        </button>
        <h3 id="pkgModalTitle" class="nh-ads-modal-title">Add Duration Package</h3>

        <form action="<?= url('/admin/ads/packages/save') ?>" method="POST" id="packageForm">
            <?= csrf_field() ?>
            <input type="hidden" name="package_id" id="pkg_id" value="0">

            <div class="form-group mb-3">
                <label class="form-label nh-fs-13 nh-fw-600">Package Name</label>
                <input type="text" name="name" id="pkg_name" class="form-control" placeholder="e.g. 7-Day Growth Boost" required>
            </div>

            <div class="grid grid-2 gap-2 mb-3">
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Allowed Ad Format</label>
                    <select name="ad_type" id="pkg_ad_type" class="form-control">
                        <option value="sponsored_job">Sponsored Job</option>
                        <option value="banner_image">Banner Graphic</option>
                        <option value="company_spotlight">Company Spotlight</option>
                        <option value="candidate_profile">Candidate Boost</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Priority Weight</label>
                    <input type="number" name="priority" id="pkg_priority" class="form-control" value="0" min="0" max="100">
                </div>
            </div>

            <div class="nh-ads-grid-2 nh-ads-grid-2--lg">
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Duration (Days)</label>
                    <input type="number" name="duration_days" id="pkg_days" class="form-control" min="1" max="90" value="7" required>
                </div>
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Base Price (<?= e($curSym) ?> excl. GST)</label>
                    <input type="number" step="0.01" name="price" id="pkg_price" class="form-control" min="0" value="999.00" required>
                </div>
            </div>

            <div class="nh-ads-grid-2 nh-ads-grid-2--lg">
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Included Impressions (0 = Unlimited)</label>
                    <input type="number" name="included_impressions" id="pkg_impressions" class="form-control" min="0" value="0" placeholder="0 = Unlimited">
                </div>
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Included Clicks (0 = Unlimited)</label>
                    <input type="number" name="included_clicks" id="pkg_clicks" class="form-control" min="0" value="0" placeholder="0 = Unlimited">
                </div>
            </div>

            <div class="form-group mb-3">
                <label class="form-label nh-fs-13 nh-fw-600">Placement Slot</label>
                <select name="placement_id" id="pkg_placement" class="form-control">
                    <option value="">All Placements</option>
                    <?php foreach ($placements as $p): ?>
                        <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (<?= e($p['slug']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-3">
                <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer nh-fs-13 nh-fw-600">
                    <input type="checkbox" name="is_active" id="pkg_active" value="1" checked> Active in Self-Service Catalog
                </label>
            </div>

            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-20">
                <button type="button" class="btn btn-ghost" data-csp-click="closePackageModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Package</button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================== -->
<!-- MODAL: ADD / EDIT PLACEMENT SLOT           -->
<!-- ========================================== -->
<div id="placementModal" class="modal-wrapper nh-ads-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="placementModalTitle" data-backdrop-hide="placementModal">
    <div class="modal-content glass-card nh-modal-panel nh-mw-580 nh-ads-modal-card">
        <button type="button" class="modal-close-btn nh-ads-modal-close nh-modal-close-44" data-csp-click="closePlacementModal" aria-label="Close dialog" title="Close (Esc)">
            <i class="fas fa-times"></i>
        </button>
        <h3 id="placementModalTitle" class="nh-ads-modal-title">Add Placement Slot</h3>

        <form action="<?= url('/admin/ads/placements/save') ?>" method="POST" id="placementForm">
            <?= csrf_field() ?>
            <input type="hidden" name="placement_id" id="placement_id_input" value="0">

            <div class="grid grid-2 gap-2 mb-3">
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Placement Name</label>
                    <input type="text" name="name" id="pl_name" class="form-control" placeholder="e.g. Homepage Hero Banner" required>
                </div>
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Slug</label>
                    <input type="text" name="slug" id="pl_slug" class="form-control" placeholder="e.g. home_hero_banner">
                </div>
            </div>

            <div class="grid grid-2 gap-2 mb-3">
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Desktop Dimensions</label>
                    <input type="text" name="desktop_dimensions" id="pl_desktop" class="form-control" value="728x90" placeholder="e.g. 728x90">
                </div>
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Mobile Dimensions</label>
                    <input type="text" name="mobile_dimensions" id="pl_mobile" class="form-control" value="320x50" placeholder="e.g. 320x50">
                </div>
            </div>

            <div class="grid grid-2 gap-2 mb-3">
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Max Concurrent Slots</label>
                    <input type="number" name="max_concurrent" id="pl_max_concurrent" class="form-control" value="4" min="1" max="50">
                </div>
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Priority Order</label>
                    <input type="number" name="priority" id="pl_priority" class="form-control" value="10" min="0">
                </div>
            </div>

            <div class="form-group mb-3">
                <label class="form-label nh-fs-13 nh-fw-600">Allowed Ad Types</label>
                <input type="text" name="allowed_ad_types" id="pl_allowed_types" class="form-control" value="sponsored_job,banner_image" placeholder="sponsored_job,banner_image,company_spotlight">
            </div>

            <div class="grid grid-2 gap-2 mb-3">
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Page Module</label>
                    <select name="page_module" id="pl_page_module" class="form-control">
                        <option value="homepage">Homepage</option>
                        <option value="jobs">Job Search / Listings</option>
                        <option value="company">Company Pages</option>
                        <option value="general">General / All Pages</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label nh-fs-13 nh-fw-600">Fallback Behavior</label>
                    <select name="fallback_type" id="pl_fallback_type" class="form-control">
                        <option value="house_ad">Show House / Admin Banner</option>
                        <option value="none">Collapse Empty Slot</option>
                    </select>
                </div>
            </div>

            <div class="form-group mb-3">
                <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer nh-fs-13 nh-fw-600">
                    <input type="checkbox" name="is_active" id="pl_is_active" value="1" checked> Active in Placement Catalog
                </label>
            </div>

            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-20">
                <button type="button" class="btn btn-ghost" data-csp-click="closePlacementModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Placement</button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================== -->
<!-- MODAL: SANDBOXED AD PREVIEW                -->
<!-- ========================================== -->
<div id="adminPreviewModal" class="modal-wrapper nh-ads-modal-backdrop nh-ads-modal-backdrop--preview" role="dialog" aria-modal="true" aria-labelledby="adminPreviewModalTitle" data-backdrop-hide="adminPreviewModal">
    <div class="modal-content glass-card nh-modal-panel nh-mw-850 nh-ads-modal-card">
        <div class="nh-ads-modal-head">
            <div>
                <h3 id="adminPreviewModalTitle" class="nh-ads-modal-head-h3">
                    <i class="fas fa-eye nh-c-primary nh-mr-6"></i> Sandboxed Campaign Preview
                </h3>
                <span id="previewRefText" class="nh-fs-12 nh-c-muted">
                    Loading booking details...
                </span>
            </div>
            <div class="nh-d-flex nh-gap-10 nh-ai-center">
                <div class="nh-ads-device-toggle">
                    <button type="button" id="btnAdminDesk" data-csp-click="setAdminPreviewMode" data-csp-arg0="desktop" class="nh-p-5-12 nh-fs-12 nh-fw-700 nh-b-none nh-br-6 nh-bg-primary nh-c-white nh-cur-pointer">
                        <i class="fas fa-desktop"></i> Desktop
                    </button>
                    <button type="button" id="btnAdminMob" data-csp-click="setAdminPreviewMode" data-csp-arg0="mobile" class="nh-p-5-12 nh-fs-12 nh-fw-600 nh-b-none nh-br-6 nh-bg-none nh-c-muted nh-cur-pointer">
                        <i class="fas fa-mobile-alt"></i> Mobile
                    </button>
                </div>
                <button type="button" data-csp-click="closeAdminPreviewModal" class="nh-b-none nh-bg-none nh-fs-20 nh-c-muted nh-cur-pointer nh-modal-close-44" aria-label="Close dialog">&times;</button>
            </div>
        </div>

        <div id="adminPreviewBox" class="nh-ads-preview-box">
            <div id="adminPreviewFrame" class="nh-mw-728 nh-ta-center nh-ads-preview-frame">
                <div id="adminPreviewCreative"></div>
                <div id="adminPreviewTitle" class="nh-ads-preview-title"></div>
                <div id="adminPreviewDesc" class="nh-fs-13 nh-c-muted nh-mb-10"></div>
                <div id="adminPreviewLink" class="nh-fs-12 nh-c-primary nh-fw-600"></div>
            </div>
        </div>

        <div id="adminPreviewActions" class="nh-d-flex nh-jc-end nh-gap-10 nh-bt-border nh-pt-16 nh-mt-16">
            <button type="button" class="btn btn-ghost" data-csp-click="closeAdminPreviewModal">Close Preview</button>
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- MODAL: CAMPAIGN STATUS AUDIT HISTORY       -->
<!-- ========================================== -->
<div id="historyModal" class="modal-wrapper nh-ads-modal-backdrop nh-ads-modal-backdrop--history" role="dialog" aria-modal="true" aria-labelledby="historyModalTitle" data-backdrop-hide="historyModal">
    <div class="modal-content glass-card nh-modal-panel nh-mw-650 nh-ads-modal-card">
        <div class="nh-ads-modal-head">
            <div>
                <h3 id="historyModalTitle" class="nh-ads-modal-head-h3">
                    <i class="fas fa-history nh-c-primary nh-mr-6"></i> Campaign Audit History
                </h3>
                <span id="historyRefText" class="nh-fs-12 nh-c-muted">
                    Loading audit trail...
                </span>
            </div>
            <button type="button" data-csp-click="closeHistoryModal" class="nh-b-none nh-bg-none nh-fs-20 nh-c-muted nh-cur-pointer nh-modal-close-44" aria-label="Close dialog">&times;</button>
        </div>

        <div id="historyContent" class="nh-ads-history-body">
            <div class="nh-ads-history-loading">
                <i class="fas fa-spinner fa-spin nh-fs-24"></i>
                <p class="nh-mt-8">Fetching status transition logs...</p>
            </div>
        </div>

        <div class="nh-d-flex nh-jc-end nh-bt-border nh-pt-16 nh-mt-16">
            <button type="button" class="btn btn-ghost" data-csp-click="closeHistoryModal">Close</button>
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- MODAL: ADD HOUSE AD                        -->
<!-- ========================================== -->
<div id="addAdModal" class="modal-wrapper nh-ads-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="addAdModalTitle" data-backdrop-hide="addAdModal">
    <div class="modal-content glass-card nh-modal-panel nh-mw-550 nh-ads-modal-card">
        <button type="button" class="modal-close-btn nh-ads-modal-close nh-modal-close-44" data-csp-click="closeAddModal" aria-label="Close dialog" title="Close (Esc)">
            <i class="fas fa-times"></i>
        </button>
        <h3 id="addAdModalTitle" class="nh-ads-modal-title--alt">Add New Advertisement</h3>
        
        <form action="<?= url('/admin/ads/add') ?>" method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            
            <div class="form-group mb-3">
                <label class="form-label">Ad Title / Reference Name</label>
                <input type="text" name="title" class="form-control" placeholder="e.g. Side Banner Job Promotion" required>
            </div>
            
            <div class="grid grid-2 gap-2 mb-3">
                <div class="form-group">
                    <label class="form-label">Placement Position</label>
                    <select name="placement" class="form-control">
                        <option value="sidebar">Sidebar (Job search left column)</option>
                        <option value="banner">Leaderboard Banner (Main view)</option>
                        <option value="homepage">Homepage Grid Widget</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Advertisement Type</label>
                    <select name="ad_type" id="add_ad_type" class="form-control" data-csp-change="toggleFormFields" data-csp-arg0="add">
                        <option value="image">Image Banner Upload</option>
                        <option value="code">Custom Script / AdSense Code</option>
                    </select>
                </div>
            </div>
            
            <div id="add_image_fields">
                <div class="form-group mb-3">
                    <label class="form-label">Upload Banner Image</label>
                    <input type="file" name="image_file" class="form-control" accept="image/*">
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Target Link URL</label>
                    <input type="url" name="link_url" class="form-control" placeholder="e.g. https://sponsor-domain.com/landing">
                </div>
            </div>
            
            <div id="add_code_fields" class="nh-d-none">
                <div class="form-group mb-3">
                    <label class="form-label">Custom HTML/JS Script Code</label>
                    <textarea name="ad_code" class="form-control" rows="5" placeholder="Paste Google AdSense code, iframe widget, or custom html code block here..."></textarea>
                </div>
            </div>
            
            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-20">
                <button type="button" class="btn btn-ghost" data-csp-click="closeAddModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Advertisement</button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================== -->
<!-- MODAL: EDIT HOUSE AD                       -->
<!-- ========================================== -->
<div id="editAdModal" class="modal-wrapper nh-ads-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="editAdModalTitle" data-backdrop-hide="editAdModal">
    <div class="modal-content glass-card nh-modal-panel nh-mw-550 nh-ads-modal-card">
        <button type="button" class="modal-close-btn nh-ads-modal-close nh-modal-close-44" data-csp-click="closeEditModal" aria-label="Close dialog" title="Close (Esc)">
            <i class="fas fa-times"></i>
        </button>
        <h3 id="editAdModalTitle" class="nh-ads-modal-title--alt">Edit Advertisement</h3>
        
        <form id="editForm" action="" method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            
            <div class="form-group mb-3">
                <label class="form-label">Ad Title / Reference Name</label>
                <input type="text" name="title" id="edit_title" class="form-control" required>
            </div>
            
            <div class="grid grid-2 gap-2 mb-3">
                <div class="form-group">
                    <label class="form-label">Placement Position</label>
                    <select name="placement" id="edit_placement" class="form-control">
                        <option value="sidebar">Sidebar (Job search left column)</option>
                        <option value="banner">Leaderboard Banner (Main view)</option>
                        <option value="homepage">Homepage Grid Widget</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Advertisement Type</label>
                    <select name="ad_type" id="edit_ad_type" class="form-control" data-csp-change="toggleFormFields" data-csp-arg0="edit">
                        <option value="image">Image Banner Upload</option>
                        <option value="code">Custom Script / AdSense Code</option>
                    </select>
                </div>
            </div>
            
            <div id="edit_image_fields">
                <div class="form-group mb-3">
                    <label class="form-label">Upload New Banner Image <small class="text-muted">(Leave empty to keep current)</small></label>
                    <input type="file" name="image_file" class="form-control" accept="image/*">
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Target Link URL</label>
                    <input type="url" name="link_url" id="edit_link_url" class="form-control">
                </div>
            </div>
            
            <div id="edit_code_fields" class="nh-d-none">
                <div class="form-group mb-3">
                    <label class="form-label">Custom HTML/JS Script Code</label>
                    <textarea name="ad_code" id="edit_ad_code" class="form-control" rows="5"></textarea>
                </div>
            </div>
            
            <div class="form-group mb-3">
                <label class="form-label">Status</label>
                <select name="is_active" id="edit_is_active" class="form-control">
                    <option value="1">Active</option>
                    <option value="0">Paused</option>
                </select>
            </div>
            
            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-20">
                <button type="button" class="btn btn-ghost" data-csp-click="closeEditModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
function showTab(tabId, btn) {
    document.querySelectorAll('.tab-pane').forEach(function(pane) {
        pane.classList.add('nh-d-none');
        pane.style.display = 'none';
    });
    document.querySelectorAll('.tab-btn').forEach(function(b) {
        b.style.color = 'var(--text-muted)';
        b.style.borderBottomColor = 'transparent';
        b.classList.remove('active');
    });

    const activePane = document.getElementById(tabId);
    if (activePane) {
        activePane.classList.remove('nh-d-none');
        activePane.style.display = 'block';
    }

    btn.style.color = 'var(--primary)';
    btn.style.borderBottomColor = 'var(--primary)';
    btn.classList.add('active');
}

const ADS_CUR_SYM = <?= json_encode($curSym ?? '₹') ?>;
const ADS_CUR_POS = <?= json_encode(function_exists('getSetting') ? trim((string)getSetting('currency_position', 'before')) : 'before') ?>;
const ADS_CUR_DEC = <?= ((function_exists('getSetting') ? trim((string)getSetting('currency_decimals', '2')) : '2') === '0') ? 0 : 2 ?>;
function formatAdsCurrency(amount) {
    const numStr = Number(amount || 0).toFixed(ADS_CUR_DEC);
    if (ADS_CUR_POS === 'before_space') return ADS_CUR_SYM + ' ' + numStr;
    if (ADS_CUR_POS === 'after') return numStr + ADS_CUR_SYM;
    if (ADS_CUR_POS === 'after_space') return numStr + ' ' + ADS_CUR_SYM;
    return ADS_CUR_SYM + numStr;
}
function openRejectModal(bookingId, ref, amount) {
    document.getElementById('rejectRefundText').textContent = formatAdsCurrency(amount);
    document.getElementById('rejectForm').action = "<?= url('/admin/ads/reject') ?>/" + bookingId;
    document.getElementById('rejectModal').style.display = 'flex';
}

function closeRejectModal() {
    document.getElementById('rejectModal').style.display = 'none';
}

function openPackageModal() {
    document.getElementById('pkgModalTitle').textContent = 'Add Duration Package';
    document.getElementById('pkg_id').value = '0';
    document.getElementById('pkg_name').value = '';
    document.getElementById('pkg_days').value = '7';
    document.getElementById('pkg_price').value = '999.00';
    document.getElementById('pkg_placement').value = '';
    document.getElementById('pkg_ad_type').value = 'sponsored_job';
    document.getElementById('pkg_priority').value = '0';
    document.getElementById('pkg_impressions').value = '0';
    document.getElementById('pkg_clicks').value = '0';
    document.getElementById('pkg_active').checked = true;
    document.getElementById('packageModal').style.display = 'flex';
}

function editPackage(pkg) {
    document.getElementById('pkgModalTitle').textContent = 'Edit Duration Package';
    document.getElementById('pkg_id').value = pkg.id;
    document.getElementById('pkg_name').value = pkg.name;
    document.getElementById('pkg_days').value = pkg.duration_days;
    document.getElementById('pkg_price').value = pkg.price;
    document.getElementById('pkg_placement').value = pkg.placement_id || '';
    document.getElementById('pkg_ad_type').value = pkg.ad_type || 'sponsored_job';
    document.getElementById('pkg_priority').value = pkg.priority || '0';
    document.getElementById('pkg_impressions').value = pkg.included_impressions || '0';
    document.getElementById('pkg_clicks').value = pkg.included_clicks || '0';
    document.getElementById('pkg_active').checked = Number(pkg.is_active) === 1;
    document.getElementById('packageModal').style.display = 'flex';
}

function closePackageModal() {
    document.getElementById('packageModal').style.display = 'none';
}

async function openHistoryModal(bookingId, ref) {
    const modal = document.getElementById('historyModal');
    if (!modal) return;
    modal.style.display = 'flex';
    document.getElementById('historyRefText').textContent = 'Booking Ref: ' + ref;
    const content = document.getElementById('historyContent');
    content.innerHTML = '<div class="nh-ads-history-loading"><i class="fas fa-spinner fa-spin nh-ads-history-spinner"></i><p class="nh-ads-history-loading-txt">Fetching status transition logs...</p></div>';

    try {
        const res = await fetch('<?= url("/api/admin/ads/history") ?>/' + bookingId, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data.success && data.history) {
            if (data.history.length === 0) {
                content.innerHTML = '<div class="nh-ads-history-msg">No history recorded yet.</div>';
                return;
            }
            const container = document.createElement('div');
            container.className = 'nh-ads-timeline';
            const curLocale = (typeof window.APP_CURRENCY_LOCALE === 'string' && window.APP_CURRENCY_LOCALE) ? window.APP_CURRENCY_LOCALE : 'en-IN';
            data.history.forEach(item => {
                const date = new Date(item.created_at).toLocaleString(curLocale, { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
                const actor = item.actor_type ? (item.actor_type.toUpperCase() + (item.actor_name ? ' (' + item.actor_name + ')' : '')) : 'SYSTEM';
                const row = document.createElement('div');
                row.className = 'nh-ads-tl-item';
                const dot = document.createElement('div');
                dot.className = 'nh-ads-tl-dot';
                const head = document.createElement('div');
                head.className = 'nh-ads-tl-head';
                const badge = document.createElement('span');
                badge.className = 'badge nh-ads-tl-badge';
                badge.textContent = (item.from_status ? item.from_status + ' → ' : '') + (item.to_status || '');
                const dt = document.createElement('span');
                dt.className = 'nh-ads-tl-date';
                dt.textContent = date;
                head.appendChild(badge);
                head.appendChild(dt);
                const note = document.createElement('div');
                note.className = 'nh-ads-tl-note';
                note.textContent = item.reason || 'Status changed';
                const act = document.createElement('div');
                act.className = 'nh-ads-tl-actor';
                act.appendChild(document.createTextNode('Triggered by: '));
                const actName = document.createElement('span');
                actName.className = 'nh-ads-tl-actor-name';
                actName.textContent = actor;
                act.appendChild(actName);
                row.appendChild(dot);
                row.appendChild(head);
                row.appendChild(note);
                row.appendChild(act);
                container.appendChild(row);
            });
            content.textContent = '';
            content.appendChild(container);
        } else {
            content.textContent = '';
            const errDiv = document.createElement('div');
            errDiv.className = 'nh-ads-history-err';
            errDiv.textContent = data.message || 'Failed to load history.';
            content.appendChild(errDiv);
        }
    } catch (err) {
        console.error('Failed to load history', err);
        content.innerHTML = '<div class="nh-ads-history-err">Network error loading history.</div>';
    }
}

function closeHistoryModal() {
    const modal = document.getElementById('historyModal');
    if (modal) modal.style.display = 'none';
}

function openPlacementModal() {
    document.getElementById('placementModalTitle').textContent = 'Add Placement Slot';
    document.getElementById('placement_id_input').value = '0';
    document.getElementById('pl_name').value = '';
    document.getElementById('pl_slug').value = '';
    document.getElementById('pl_desktop').value = '728x90';
    document.getElementById('pl_mobile').value = '320x50';
    document.getElementById('pl_max_concurrent').value = '4';
    document.getElementById('pl_priority').value = '10';
    document.getElementById('pl_allowed_types').value = 'sponsored_job,banner_image';
    document.getElementById('pl_page_module').value = 'homepage';
    document.getElementById('pl_fallback_type').value = 'house_ad';
    document.getElementById('pl_is_active').checked = true;
    document.getElementById('placementModal').style.display = 'flex';
}

function editPlacement(p) {
    document.getElementById('placementModalTitle').textContent = 'Edit Placement Slot';
    document.getElementById('placement_id_input').value = p.id;
    document.getElementById('pl_name').value = p.name;
    document.getElementById('pl_slug').value = p.slug;
    document.getElementById('pl_desktop').value = p.desktop_dimensions || '728x90';
    document.getElementById('pl_mobile').value = p.mobile_dimensions || '320x50';
    document.getElementById('pl_max_concurrent').value = p.max_concurrent;
    document.getElementById('pl_priority').value = p.priority || '10';
    document.getElementById('pl_allowed_types').value = p.allowed_ad_types || 'sponsored_job,banner_image';
    document.getElementById('pl_page_module').value = p.page_module || 'homepage';
    document.getElementById('pl_fallback_type').value = p.fallback_type || 'house_ad';
    document.getElementById('pl_is_active').checked = Number(p.is_active) === 1;
    document.getElementById('placementModal').style.display = 'flex';
}

function closePlacementModal() {
    document.getElementById('placementModal').style.display = 'none';
}

async function openAdminPreviewModal(bookingId) {
    const modal = document.getElementById('adminPreviewModal');
    modal.style.display = 'flex';
    document.getElementById('previewRefText').textContent = 'Fetching campaign details...';

    try {
        const res = await fetch('<?= url("/api/admin/ads/preview") ?>/' + bookingId, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data.success && data.booking) {
            const b = data.booking;
            document.getElementById('previewRefText').textContent = 'Ref: ' + b.booking_reference + ' (' + (b.placement_name || 'Placement') + ')';
            
            const creativeDiv = document.getElementById('adminPreviewCreative');
            creativeDiv.textContent = '';
            const safeImgSrc = (typeof b.creative_path === 'string' && (/^https?:\/\//i.test(b.creative_path) || b.creative_path.startsWith('/')) && !b.creative_path.startsWith('//')) ? b.creative_path : '';
            if (safeImgSrc) {
                const img = document.createElement('img');
                img.src = safeImgSrc;
                img.alt = 'Ad Creative';
                img.width = 728;
                img.height = 90;
                img.loading = 'lazy';
                img.decoding = 'async';
                img.className = 'nh-ads-preview-img';
                creativeDiv.appendChild(img);
            }

            document.getElementById('adminPreviewTitle').textContent = b.headline || b.job_title || 'Untitled Campaign';
            document.getElementById('adminPreviewDesc').textContent = b.description_text || (b.company_name ? ('Offered by ' + b.company_name) : '');
            
            const rawTarget = b.destination_url || (b.job_slug ? ('<?= url("/jobs") ?>/' + encodeURIComponent(b.job_slug)) : '#');
            const safeTarget = (typeof rawTarget === 'string' && (/^https?:\/\//i.test(rawTarget) || rawTarget.startsWith('/')) && !rawTarget.startsWith('//') && !/["'<>\s]/.test(rawTarget)) ? rawTarget : '#';
            const linkDiv = document.getElementById('adminPreviewLink');
            linkDiv.textContent = '';
            const icon = document.createElement('i');
            icon.className = 'fas fa-external-link-alt';
            linkDiv.appendChild(icon);
            linkDiv.appendChild(document.createTextNode(' Destination: '));
            const a = document.createElement('a');
            a.href = safeTarget;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            a.className = 'nh-ads-preview-link';
            a.textContent = safeTarget;
            linkDiv.appendChild(a);
        }
    } catch(err) {
        console.error('Failed to load preview', err);
        document.getElementById('previewRefText').textContent = 'Error loading campaign preview.';
    }
}

function closeAdminPreviewModal() {
    document.getElementById('adminPreviewModal').style.display = 'none';
}

function setAdminPreviewMode(mode) {
    const frame = document.getElementById('adminPreviewFrame');
    const btnDesk = document.getElementById('btnAdminDesk');
    const btnMob = document.getElementById('btnAdminMob');

    if (mode === 'mobile') {
        frame.style.maxWidth = '375px';
        btnMob.style.background = 'var(--primary)';
        btnMob.style.color = '#fff';
        btnDesk.style.background = 'transparent';
        btnDesk.style.color = 'var(--text-muted)';
    } else {
        frame.style.maxWidth = '728px';
        btnDesk.style.background = 'var(--primary)';
        btnDesk.style.color = '#fff';
        btnMob.style.background = 'transparent';
        btnMob.style.color = 'var(--text-muted)';
    }
}

function toggleFormFields(prefix) {
    const typeSelect = document.getElementById(prefix + '_ad_type');
    const imageFields = document.getElementById(prefix + '_image_fields');
    const codeFields = document.getElementById(prefix + '_code_fields');
    
    if (typeSelect && typeSelect.value === 'code') {
        if (imageFields) imageFields.style.display = 'none';
        if (codeFields) codeFields.style.display = 'block';
    } else {
        if (imageFields) imageFields.style.display = 'block';
        if (codeFields) codeFields.style.display = 'none';
    }
}

function openAddModal() {
    const modal = document.getElementById('addAdModal');
    if (modal) modal.style.display = 'flex';
}

function closeAddModal() {
    const modal = document.getElementById('addAdModal');
    if (modal) modal.style.display = 'none';
}

function openEditModal(ad) {
    document.getElementById('edit_title').value = ad.title;
    document.getElementById('edit_placement').value = ad.placement;
    document.getElementById('edit_ad_type').value = ad.ad_type || 'image';
    document.getElementById('edit_link_url').value = ad.link_url || '';
    document.getElementById('edit_ad_code').value = ad.ad_code || '';
    document.getElementById('edit_is_active').value = ad.is_active;
    
    toggleFormFields('edit');
    
    const form = document.getElementById('editForm');
    form.action = "<?= url('/admin/ads/edit') ?>/" + ad.id;
    
    const modal = document.getElementById('editAdModal');
    if (modal) modal.style.display = 'flex';
}

function closeEditModal() {
    const modal = document.getElementById('editAdModal');
    if (modal) modal.style.display = 'none';
}

    var bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };
    var lastPendingAds = null;
    var adTimer = null;

    function isAnyAdModalOpen() {
        return ['addAdModal', 'editAdModal', 'rejectModal'].some(function(id) {
            var el = document.getElementById(id);
            if (!el) return false;
            var st = window.getComputedStyle(el);
            return st && st.display !== 'none';
        });
    }

    function refreshAdTables() {
        if (isAnyAdModalOpen()) return;
        fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' })
            .then(function(r) { return r.ok ? r.text() : ''; })
            .then(function(html) {
                if (!html || isAnyAdModalOpen()) return;
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextBodies = doc.querySelectorAll('.tab-pane table tbody');
                var curBodies = document.querySelectorAll('.tab-pane table tbody');
                if (nextBodies.length === curBodies.length) {
                    for (var i = 0; i < curBodies.length; i++) {
                        curBodies[i].innerHTML = nextBodies[i].innerHTML;
                    }
                }
            })
            .catch(function() {});
    }

    bindTab(window, 'nexhire:metrics_updated', function(e) {
        var m = e.detail;
        if (!m || m.pending_ads === undefined) return;
        var nextPending = parseInt(m.pending_ads, 10);
        if (lastPendingAds !== null && nextPending !== lastPendingAds) {
            clearTimeout(adTimer);
            adTimer = setTimeout(refreshAdTables, 400);
        }
        lastPendingAds = nextPending;
    });
    bindTab(document, 'tab:unload', function() { clearTimeout(adTimer); });
    bindTab(document, 'keydown', function(ev) {
        if (ev.key === 'Escape') {
            closeRejectModal();
            closePackageModal();
            closeHistoryModal();
            closePlacementModal();
            closeAdminPreviewModal();
            closeAddModal();
            closeEditModal();
        }
    });

if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        showTab: showTab,
        openRejectModal: openRejectModal,
        closeRejectModal: closeRejectModal,
        openPackageModal: openPackageModal,
        editPackage: editPackage,
        closePackageModal: closePackageModal,
        openHistoryModal: openHistoryModal,
        closeHistoryModal: closeHistoryModal,
        openPlacementModal: openPlacementModal,
        editPlacement: editPlacement,
        closePlacementModal: closePlacementModal,
        openAdminPreviewModal: openAdminPreviewModal,
        closeAdminPreviewModal: closeAdminPreviewModal,
        setAdminPreviewMode: setAdminPreviewMode,
        toggleFormFields: toggleFormFields,
        openAddModal: openAddModal,
        closeAddModal: closeAddModal,
        openEditModal: openEditModal,
        closeEditModal: closeEditModal
    });
}
})();
</script>
