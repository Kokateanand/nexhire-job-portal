<?= component('dashboard-header', [
    'title'    => 'Subscriptions & Revenue Reports',
    'icon'     => 'fas fa-file-invoice-dollar',
    'subtitle' => 'Track pricing plan distributions, recruiter billing transactional records, and configure dynamic subscription tiers.',
    'actions'  => [
        [
            'label' => 'Payments Needing Attention' . (!empty($attentionPaymentsCount) ? ' (' . (int)$attentionPaymentsCount . ')' : ''),
            'url'   => url('/admin/payments/attention'),
            'icon'  => 'fas fa-exclamation-triangle',
            'class' => !empty($attentionPaymentsCount) ? 'btn btn-danger btn-sm' : 'btn btn-outline btn-sm'
        ]
    ]
]) ?>

<!-- Tab Navigation Switcher -->
<div style="background:var(--glass-bg); padding:6px; margin-bottom:30px; display:flex; flex-wrap:wrap; width:fit-content; max-width:100%; gap:6px; border-radius:12px; border:1px solid var(--border-color); backdrop-filter:blur(10px); box-shadow:0 8px 32px rgba(0,0,0,0.05)">
    <button type="button" class="community-filter-btn active" id="btn-logs" data-csp-click="switchSubTab" data-csp-arg0="logs" style="padding:10px 20px; border-radius:9px; font-size:13px; font-weight:700; cursor:pointer; background:var(--primary); color:#fff; border:none; transition:all 0.3s ease; display:flex; align-items:center; gap:8px; font-family:var(--font-heading)">
        <i class="fas fa-chart-line"></i> Revenue & Logs
    </button>
    <button type="button" class="community-filter-btn" id="btn-plans" data-csp-click="switchSubTab" data-csp-arg0="plans" style="padding:10px 20px; border-radius:9px; font-size:13px; font-weight:700; cursor:pointer; background:transparent; color:var(--text-secondary); border:none; transition:all 0.3s ease; display:flex; align-items:center; gap:8px; font-family:var(--font-heading)">
        <i class="fas fa-tags"></i> Manage Pricing Plans
    </button>
    <button type="button" class="community-filter-btn" id="btn-coupons" data-csp-click="switchSubTab" data-csp-arg0="coupons" style="padding:10px 20px; border-radius:9px; font-size:13px; font-weight:700; cursor:pointer; background:transparent; color:var(--text-secondary); border:none; transition:all 0.3s ease; display:flex; align-items:center; gap:8px; font-family:var(--font-heading)">
        <i class="fas fa-percent"></i> Discount Coupons
    </button>
    <button type="button" class="community-filter-btn" id="btn-webhooks" data-csp-click="switchSubTab" data-csp-arg0="webhooks" style="padding:10px 20px; border-radius:9px; font-size:13px; font-weight:700; cursor:pointer; background:transparent; color:var(--text-secondary); border:none; transition:all 0.3s ease; display:flex; align-items:center; gap:8px; font-family:var(--font-heading)">
        <i class="fas fa-satellite-dish"></i> Gateway Webhooks Audit
    </button>
</div>

<!-- TAB 1: REVENUE AND LOGS -->
<?php $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹'; $curCode = function_exists('currencyCode') ? currencyCode() : 'INR'; ?>
<div id="tab-content-logs">
    <div class="grid grid-4 gap-3" style="margin-bottom:30px">
        <?= component('stat-card', [
            'title'   => 'Total Revenue',
            'value'   => formatCurrency((float)$totalRevenue, 2),
            'icon'    => 'fas fa-wallet',
            'variant' => 'primary',
            'subtext' => 'All successfully processed billing invoices.',
            'subicon' => 'fas fa-check-circle',
            'glass'   => true
        ]) ?>

        <?= component('stat-card', [
            'title'   => 'Active Premium Recruiters',
            'value'   => $activeCount . ' accounts',
            'icon'    => 'fas fa-user-check',
            'variant' => 'accent',
            'subtext' => 'Currently active paid subscriptions.',
            'glass'   => true
        ]) ?>

        <?= component('stat-card', [
            'title'   => 'Auto-Renewal Rate',
            'value'   => $autoRenewRate . '%',
            'icon'    => 'fas fa-sync',
            'variant' => 'success',
            'subtext' => 'Active subs with auto-renew ON.',
            'glass'   => true
        ]) ?>

        <?= component('stat-card', [
            'title'   => 'Pending Refunds',
            'value'   => $pendingRefundsCount . ' reqs',
            'icon'    => 'fas fa-undo',
            'variant' => 'danger',
            'subtext' => 'Refund requests awaiting review.',
            'glass'   => true
        ]) ?>
    </div>

    <!-- Detailed Analytics Row -->
    <div class="grid grid-2 gap-3" style="margin-bottom:30px">
        <!-- Sales Distribution Card -->
        <div class="glass-card nh-p-24 nh-b-border">
            <h3 style="font-family:var(--font-heading); font-size:16px; margin:0 0 16px; color:var(--text-primary)">
                <i class="fas fa-wallet nh-c-primary nh-mr-8"></i> Plan Sales Revenue Distribution
            </h3>
            <div class="nh-d-flex nh-flex-col nh-gap-16">
                <?php 
                $renderedSales = false;
                foreach ($planRevenue as $pr): 
                    $percentage = $pr['percentage'] ?? ($totalRevenue > 0 ? min(100, round(($pr['total'] / $totalRevenue) * 100)) : 0);
                    $formattedTotal = $pr['formatted_total'] ?? formatCurrency((float)($pr['total'] ?? 0));
                    $renderedSales = true;
                ?>
                    <div>
                        <div class="nh-d-flex nh-jc-between nh-mb-6 nh-fs-13">
                            <span class="nh-c-text nh-fw-600"><?= e($pr['name']) ?></span>
                            <span class="nh-fw-700 nh-c-text"><?= (int)$percentage ?>% <span class="nh-c-muted nh-fw-400">(<?= e($formattedTotal) ?>)</span></span>
                        </div>
                        <div style="width:100%; height:8px; background:var(--border-color); border-radius:4px; overflow:hidden">
                            <div style="width:<?= (float)$percentage ?>%; height:100%; background:linear-gradient(90deg, var(--primary), var(--accent)); border-radius:4px"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$renderedSales): ?>
                    <div style="text-align:center; padding:20px 0; color:var(--text-muted); font-size:13px">
                        <i class="fas fa-info-circle nh-mr-4"></i> No paid plans sold yet.
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tier Purchase Breakdowns Card -->
        <div class="glass-card nh-p-24 nh-b-border">
            <h3 style="font-family:var(--font-heading); font-size:16px; margin:0 0 16px; color:var(--text-primary)">
                <i class="fas fa-chart-pie nh-c-primary nh-mr-8"></i> Subscription Breakdown by Tier
            </h3>
            <div class="grid grid-3 gap-2">
                <?php foreach ($plans as $p): 
                    $active = $planBreakdowns[$p['id']]['active'] ?? 0;
                    $cancelled = $planBreakdowns[$p['id']]['cancelled'] ?? 0;
                    $expired = $planBreakdowns[$p['id']]['expired'] ?? 0;
                    $total = $active + $cancelled + $expired;
                ?>
                    <div class="nh-bg-sec nh-p-12 nh-br-10 nh-b-border">
                        <div style="font-weight:700; font-size:13px; color:var(--text-primary); margin-bottom:8px; border-bottom:1px solid var(--border-color); padding-bottom:4px"><?= e($p['name']) ?></div>
                        <div class="nh-d-flex nh-flex-col nh-gap-4 nh-fs-11">
                            <div class="nh-d-flex nh-jc-between">
                                <span class="nh-c-muted">Active:</span>
                                <span class="nh-fw-700 nh-c-green"><?= (int)$active ?></span>
                            </div>
                            <div class="nh-d-flex nh-jc-between">
                                <span class="nh-c-muted">Cancelled:</span>
                                <span class="nh-fw-700 nh-c-red"><?= (int)$cancelled ?></span>
                            </div>
                            <div class="nh-d-flex nh-jc-between">
                                <span class="nh-c-muted">Expired:</span>
                                <span class="nh-fw-700 nh-c-sec"><?= (int)$expired ?></span>
                            </div>
                            <div style="display:flex; justify-content:space-between; font-weight:700; border-top:1px solid var(--border-color); margin-top:4px; padding-top:4px">
                                <span class="nh-c-text">Total:</span>
                                <span class="nh-c-primary"><?= (int)$total ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="glass-card nh-p-24 nh-b-border">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-20">
            <h3 class="nh-ff-heading nh-fs-18 nh-m-0 nh-c-text">
                <i class="fas fa-list nh-c-primary nh-mr-8"></i> Billing & Subscription Logs
            </h3>
            <div class="report-export-btn-group nh-d-iflex nh-gap-6 nh-ai-center nh-flex-wrap">
                <span class="nh-fs-12 nh-fw-600 nh-c-muted nh-mr-4"><i class="fas fa-download"></i> Export:</span>
                <a href="<?= url('/admin/subscriptions/export?type=subscriptions&format=csv') ?>" class="btn btn-outline btn-sm"><i class="fas fa-file-csv"></i> CSV</a>
                <a href="<?= url('/admin/subscriptions/export?type=subscriptions&format=xlsx') ?>" class="btn btn-outline btn-sm" style="border-color:#047857; color:#047857;"><i class="fas fa-file-excel"></i> Excel</a>
                <a href="<?= url('/admin/subscriptions/export?type=subscriptions&format=pdf') ?>" class="btn btn-outline btn-sm" style="border-color:#b91c1c; color:#b91c1c;"><i class="fas fa-file-pdf"></i> PDF</a>
                <a href="<?= url('/admin/subscriptions/export?type=subscriptions&format=print') ?>" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Print</a>
            </div>
        </div>
        
        <div class="nh-ovx-auto" tabindex="0">
            <table class="table nh-w-100 nh-b-collapse nh-fs-13">
                <thead>
                    <tr class="nh-bb-border nh-ta-left nh-c-sec nh-fw-700">
                        <th scope="col" class="nh-p-14-10">Recruiter</th>
                        <th scope="col" class="nh-p-14-10">Assigned Plan</th>
                        <th scope="col" class="nh-p-14-10">Amount Paid</th>
                        <th scope="col" class="nh-p-14-10">Auto-Renew</th>
                        <th scope="col" class="nh-p-14-10">Valid Period</th>
                        <th scope="col" class="nh-p-14-10">Status</th>
                        <th scope="col" class="nh-p-14-10">Details & Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subs as $sub): 
                        $initials = $sub['user_initials'] ?? getInitials($sub['full_name']);
                        $statusClass = $sub['status_class'] ?? ($sub['status'] === 'active' && strtotime($sub['ends_at']) >= time() ? 'success' : 'expired');
                        $statusText = $sub['display_status'] ?? ($sub['status'] === 'active' && strtotime($sub['ends_at']) >= time() ? 'Active' : (strtotime($sub['ends_at']) < time() ? 'Expired' : ucfirst($sub['status'])));
                    ?>
                    <tr style="border-bottom:1px solid var(--border-color); transition: background-color 0.2s">
                        <td class="nh-p-14-10">
                            <div class="nh-d-flex nh-ai-center nh-gap-10">
                                <div style="width:36px; height:36px; border-radius:50%; background:linear-gradient(135deg, var(--primary), var(--accent)); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:700; font-size:13px">
                                    <?= e($initials) ?>
                                </div>
                                <div>
                                    <div class="nh-fw-700 nh-c-text"><?= e($sub['full_name']) ?></div>
                                    <div class="nh-fs-11 nh-c-muted"><a href="mailto:<?= e($sub['email']) ?>" class="nh-c-inherit nh-td-none"><?= e($sub['email']) ?></a></div>
                                </div>
                            </div>
                        </td>
                        <td class="nh-p-14-10">
                            <div class="nh-d-flex nh-flex-col nh-gap-4">
                                <span class="premium-pill" style="font-size:10px; padding:3px 8px; background:rgba(108,99,255,0.08); color:var(--primary); border:1px solid rgba(108,99,255,0.15); display:inline-block; border-radius:6px; font-weight:700; text-align:center; max-width:fit-content">
                                    <?= e($sub['plan_name']) ?>
                                </span>
                                <?php if (isset($sub['is_trial']) && $sub['is_trial'] == 1): ?>
                                    <span style="font-size:9px; background:rgba(4,120,87,0.12); color:#047857; padding:1px 6px; border:1px solid rgba(4,120,87,0.28); border-radius:4px; font-weight:700; max-width:fit-content">FREE TRIAL</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="nh-p-14-10 nh-c-text nh-fw-700 nh-fs-14">
                            <?php if (!empty($sub['pay_record_id'])): ?>
                                <?= e(formatCurrency((float)($sub['paid_amount'] ?? 0))) ?>
                                <?php if (isset($sub['price']) && abs((float)$sub['price'] - (float)($sub['paid_amount'] ?? 0)) > 0.01): ?>
                                    <div class="nh-fs-11 nh-c-muted" style="font-weight:500;">List: <?= e(formatCurrency((float)$sub['price'])) ?></div>
                                <?php endif; ?>
                            <?php elseif (!empty($sub['is_trial'])): ?>
                                <?= e(formatCurrency(0.00)) ?> <span class="nh-fs-11 nh-c-muted">(Trial)</span>
                            <?php else: ?>
                                <?= e(formatCurrency(0.00)) ?> <span class="nh-fs-11 nh-c-muted">(Assigned)</span>
                            <?php endif; ?>
                        </td>
                        
                        <!-- Auto-Renew column -->
                        <td class="nh-p-14-10">
                            <?php if ($sub['auto_renew']): ?>
                                <span class="nh-c-green nh-fw-700 nh-d-iflex nh-ai-center nh-gap-4">
                                    <i class="fas fa-sync nh-fs-11"></i> Yes
                                </span>
                            <?php else: ?>
                                <span class="nh-c-muted nh-d-iflex nh-ai-center nh-gap-4">
                                    <i class="fas fa-ban nh-fs-11"></i> No
                                </span>
                            <?php endif; ?>
                        </td>

                        <td class="nh-p-14-10 nh-c-sec">
                            <div class="nh-fs-11 nh-c-muted">From: <?= e(formatDate((string)$sub['starts_at'])) ?></div>
                            <div class="nh-fs-11">To: <?= e(formatDate((string)$sub['ends_at'])) ?></div>
                        </td>
                        <td class="nh-p-14-10">
                            <?php if ($statusClass === 'success'): ?>
                                <span style="background:rgba(16,185,129,0.12); color:#047857; padding:3px 8px; border-radius:6px; font-size:11px; font-weight:700; display:inline-flex; align-items:center; gap:5px; border:1px solid rgba(16,185,129,0.2)">
                                    <span style="width:6px; height:6px; border-radius:50%; background:#047857; display:inline-block"></span> Active
                                </span>
                            <?php else: ?>
                                <span style="background:rgba(108,117,125,0.12); color:var(--text-muted); padding:3px 8px; border-radius:6px; font-size:11px; font-weight:700; display:inline-flex; align-items:center; gap:5px; border:1px solid var(--border-color)">
                                    <span style="width:6px; height:6px; border-radius:50%; background:var(--text-muted); display:inline-block"></span> <?= e($statusText) ?>
                                </span>
                            <?php endif; ?>
                        </td>

                        <!-- Details & Actions column -->
                        <td class="nh-p-14-10">
                            <?php if ($sub['cancel_reason']): ?>
                                <div class="nh-maxw-200" style="font-size:11px; color:var(--text-secondary); margin-bottom:4px; word-wrap:break-word">
                                    <strong>Cancel Reason:</strong> <?= e($sub['cancel_reason']) ?>
                                </div>
                            <?php endif; ?>
                            
                            <?php if ($sub['refund_status'] === 'requested'): ?>
                                <div class="nh-mb-6">
                                    <span style="background:rgba(245,158,11,0.12); color:#92400e; padding:2px 6px; border-radius:4px; font-size:10px; font-weight:700; border:1px solid rgba(245,158,11,0.2)">
                                        Refund Requested
                                    </span>
                                </div>
                                <?php if (!empty($sub['pay_record_id'])): ?>
                                    <div class="nh-d-flex nh-gap-6">
                                        <!-- Process Refund Form -->
                                        <form method="POST" action="<?= e(url('/admin/payments/refund/' . $sub['pay_record_id'])) ?>" class="nh-d-inline nh-m-0" data-confirm="Are you sure you want to approve this refund of <?= e(formatCurrency((float)$sub['price'])) ?>? This subscription will be immediately cancelled.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="redirect_to" value="subscriptions">
                                            <button type="submit" class="btn btn-xs btn-primary" style="background:#047857; border-color:#047857; font-size:10px; padding:3px 8px; font-weight:700">
                                                <i class="fas fa-check"></i> Refund
                                            </button>
                                        </form>
                                        
                                        <!-- Reject Refund Form -->
                                        <form method="POST" action="<?= e(url('/admin/subscriptions/reject-refund/' . $sub['id'])) ?>" class="nh-d-inline nh-m-0" data-confirm="Are you sure you want to reject this refund request?">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-xs btn-outline" style="border-color:#b91c1c; color:#b91c1c; font-size:10px; padding:3px 8px; font-weight:700">
                                                <i class="fas fa-times"></i> Reject
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            <?php elseif ($sub['refund_status'] === 'refunded'): ?>
                                <div>
                                    <span style="background:rgba(239,68,68,0.12); color:#b91c1c; padding:2px 6px; border-radius:4px; font-size:10px; font-weight:700; border:1px solid rgba(239,68,68,0.2)">
                                        Refunded
                                    </span>
                                </div>
                            <?php elseif ($sub['refund_status'] === 'rejected'): ?>
                                <div>
                                    <span style="background:rgba(108,117,125,0.12); color:var(--text-muted); padding:2px 6px; border-radius:4px; font-size:10px; font-weight:700; border:1px solid var(--border-color)">
                                        Refund Rejected
                                    </span>
                                </div>
                            <?php endif; ?>

                            <!-- Dynamic Admin Controls -->
                            <div class="nh-d-flex nh-flex-wrap nh-gap-4 nh-mt-6">
                                <?php if ($sub['status'] === 'active'): ?>
                                    <!-- Toggle Auto-Renew -->
                                    <form method="POST" action="<?= e(url('/admin/subscriptions/toggle-autorenew/' . $sub['id'])) ?>" class="nh-d-inline nh-m-0">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-xs btn-outline nh-fs-10 nh-p-2-6 nh-fw-600" title="Toggle Auto-Renewal">
                                            <i class="fas fa-sync"></i> <?= $sub['auto_renew'] ? 'Stop Renewal' : 'Enable Renewal' ?>
                                        </button>
                                    </form>

                                    <!-- Direct Admin Cancel -->
                                    <form method="POST" action="<?= e(url('/admin/subscriptions/cancel/' . $sub['id'])) ?>" class="nh-d-inline nh-m-0" data-confirm="Are you sure you want to cancel subscription #<?= (int)$sub['id'] ?>?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="reason" value="Cancelled by admin dashboard">
                                        <button type="submit" class="btn btn-xs btn-outline" style="border-color:#b91c1c; color:#b91c1c; font-size:10px; padding:2px 6px; font-weight:600" title="Cancel Subscription">
                                            <i class="fas fa-ban"></i> Cancel
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <?php if (!empty($sub['pay_record_id']) && $sub['refund_status'] === 'none' && $sub['price'] > 0): ?>
                                    <!-- Direct Admin Refund -->
                                    <form method="POST" action="<?= e(url('/admin/payments/refund/' . $sub['pay_record_id'])) ?>" class="nh-d-inline nh-m-0" data-confirm="Directly refund <?= e(formatCurrency((float)$sub['price'])) ?> to customer? Subscription will be cancelled.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="redirect_to" value="subscriptions">
                                        <button type="submit" class="btn btn-xs btn-outline" style="border-color:#92400e; color:#92400e; font-size:10px; padding:2px 6px; font-weight:600" title="Direct Refund">
                                            <i class="fas fa-undo"></i> Refund
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($subs)): ?>
                    <tr>
                        <td colspan="7" style="text-align:center; padding:40px; color:var(--text-muted)">
                            <i class="fas fa-file-invoice-dollar" style="font-size:32px; margin-bottom:12px; opacity:0.3; display:block"></i>
                            No subscriptions logged yet.
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Modular Server-Side Pagination with Configurable Page Sizes ($totalPages > 1) -->
        <?php if (isset($totalPages) && $totalPages > 1): ?>
        <?= component('pagination', [
            'currentPage'    => $currentPage ?? 1,
            'totalPages'     => $totalPages ?? 1,
            'totalRecords'   => $totalSubs ?? 0,
            'perPage'        => $perPage ?? 25,
            'perPageOptions' => [10, 25, 50, 100],
            'baseUrl'        => url('/admin/subscriptions'),
            'queryParams'    => ['per_page' => $perPage ?? 25]
        ]) ?>
        <?php else: ?>
        <?= component('pagination', [
            'currentPage'    => $currentPage ?? 1,
            'totalPages'     => $totalPages ?? 1,
            'totalRecords'   => $totalSubs ?? 0,
            'perPage'        => $perPage ?? 25,
            'perPageOptions' => [10, 25, 50, 100],
            'baseUrl'        => url('/admin/subscriptions'),
            'queryParams'    => ['per_page' => $perPage ?? 25]
        ]) ?>
        <?php endif; ?>
    </div>
</div>

<!-- TAB 2: PRICING PLANS CRUD -->
<div id="tab-content-plans" style="display:none">
    <div class="glass-card nh-p-24 nh-b-border">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-24 nh-flex-wrap nh-gap-12">
            <h3 class="nh-ff-heading nh-fs-18 nh-m-0 nh-c-text">
                <i class="fas fa-tags nh-c-primary nh-mr-8"></i> Recruiters Billing Tiers
            </h3>
            <button type="button" class="btn btn-primary btn-sm nh-d-flex nh-ai-center nh-gap-6 nh-ff-heading nh-fw-700" data-csp-click="openAddPlanModal">
                <i class="fas fa-plus"></i> Add New Plan
            </button>
        </div>

        <div class="nh-ovx-auto" tabindex="0">
            <table class="table nh-w-100 nh-b-collapse nh-fs-13">
                <thead>
                    <tr class="nh-bb-border nh-ta-left nh-c-sec nh-fw-700">
                        <th scope="col" class="nh-p-14-10">Sort / Plan Name</th>
                        <th scope="col" class="nh-p-14-10">Price</th>
                        <th scope="col" class="nh-p-14-10">Duration</th>
                        <th scope="col" class="nh-p-14-10">Limits (Posts / Resumes)</th>
                        <th scope="col" class="nh-p-14-10">AI / Highlights</th>
                        <th scope="col" class="nh-p-14-10">Status</th>
                        <th scope="col" class="nh-p-14-10 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($plans as $plan): ?>
                    <tr class="nh-bb-border">
                        <td class="nh-p-14-10">
                            <div class="nh-d-flex nh-ai-center nh-gap-12">
                                <span style="background:var(--border-color); border:1px solid var(--border-color); border-radius:6px; padding:3px 8px; font-size:11px; font-weight:700; color:var(--text-primary)">#<?= (int)$plan['sort_order'] ?></span>
                                <div>
                                    <div class="nh-fw-700 nh-c-text">
                                        <?= e($plan['name']) ?>
                                        <?php if ($plan['is_popular']): ?>
                                            <span style="background:linear-gradient(135deg, #FFB800, #E28A00); color:#000; font-size:9px; font-weight:800; padding:2px 8px; border-radius:6px; margin-left:6px; letter-spacing:0.5px; text-transform:uppercase">Popular</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="nh-fs-11 nh-c-muted nh-mt-2"><?= e(truncate($plan['description'] ?? '', 60)) ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="nh-p-14-10 nh-fw-800 nh-c-primary nh-fs-14"><?= e(formatCurrency((float)$plan['price'])) ?></td>
                        <td class="nh-p-14-10 nh-c-text nh-fw-600"><?= (int)$plan['duration_days'] ?> Days</td>
                        <td class="nh-p-14-10 nh-c-sec">
                            <div class="nh-d-flex nh-ai-center nh-gap-6 nh-mb-4">
                                <i class="fas fa-file-invoice" style="color:var(--primary); font-size:11px; width:14px"></i> 
                                <span>Job Posts: <strong><?= $plan['job_post_limit'] === null ? 'Unlimited' : (int)$plan['job_post_limit'] ?></strong></span>
                            </div>
                            <div class="nh-d-flex nh-ai-center nh-gap-6">
                                <i class="fas fa-eye" style="color:var(--accent); font-size:11px; width:14px"></i> 
                                <span>Resume Views: <strong><?= $plan['resume_view_limit'] === null ? 'Unlimited' : (int)$plan['resume_view_limit'] ?></strong></span>
                            </div>
                        </td>
                        <td class="nh-p-14-10 nh-c-sec">
                            <div class="nh-d-flex nh-ai-center nh-gap-6 nh-mb-4">
                                <i class="fas fa-star" style="color:#FFB800; font-size:11px; width:14px"></i> 
                                <span>Featured Allocation: <strong><?= (int)$plan['featured_jobs'] ?></strong></span>
                            </div>
                            <div class="nh-d-flex nh-ai-center nh-gap-6">
                                <i class="fas fa-fire" style="color:#EF4444; font-size:11px; width:14px"></i> 
                                <span>Urgent: <strong><?= (int)($plan['urgent_jobs'] ?? 0) ?></strong> &bull; Seats: <strong><?= (int)($plan['max_team_seats'] ?? 3) ?></strong></span>
                            </div>
                        </td>
                        <td class="nh-p-14-10">
                            <?php if ($plan['is_active']): ?>
                                <span style="background:rgba(16,185,129,0.12); color:#047857; padding:3px 8px; border-radius:6px; font-size:11px; font-weight:700; display:inline-flex; align-items:center; gap:5px; border:1px solid rgba(16,185,129,0.2)">
                                    <span style="width:6px; height:6px; border-radius:50%; background:#047857; display:inline-block"></span> Active
                                </span>
                            <?php else: ?>
                                <span style="background:rgba(239,68,68,0.12); color:#b91c1c; padding:3px 8px; border-radius:6px; font-size:11px; font-weight:700; display:inline-flex; align-items:center; gap:5px; border:1px solid rgba(239,68,68,0.2)">
                                    <span style="width:6px; height:6px; border-radius:50%; background:#b91c1c; display:inline-block"></span> Inactive
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="nh-p-14-10 nh-ta-right">
                            <div class="nh-d-flex nh-jc-end nh-gap-6 nh-ai-center">
                                <form method="POST" action="<?= e(url('/admin/plans/toggle/' . $plan['id'])) ?>" class="nh-m-0 nh-d-inline">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-ghost btn-sm" style="color:<?= $plan['is_active'] ? '#92400e' : '#047857' ?>" title="<?= $plan['is_active'] ? 'Deactivate Plan' : 'Activate Plan' ?>" aria-label="Toggle Plan Status">
                                        <i class="fas <?= $plan['is_active'] ? 'fa-pause-circle' : 'fa-play-circle' ?>"></i>
                                    </button>
                                </form>
                                <button type="button" class="btn btn-ghost btn-sm" data-csp-click="openEditPlanModal" data-csp-arg0="<?= e(json_encode($plan)) ?>" data-csp-arg0-type="json" title="Edit Plan"><i class="fas fa-edit"></i></button>
                                <form method="POST" action="<?= e(url('/admin/plans/delete/' . $plan['id'])) ?>" data-confirm="Are you sure you want to delete this plan? This action is irreversible." class="nh-m-0">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-ghost btn-sm nh-c-danger" title="Delete Plan" aria-label="Delete Plan"><i class="fas fa-trash-alt"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($plans)): ?>
                    <tr>
                        <td colspan="7" style="text-align:center; padding:40px; color:var(--text-muted)">
                            <i class="fas fa-tags" style="font-size:32px; margin-bottom:12px; opacity:0.3; display:block"></i>
                            No subscription pricing plans defined.
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TAB 3: COUPONS MANAGEMENT -->
<div id="tab-content-coupons" style="display:none">
    <div class="grid grid-3 gap-3 nh-ai-start">
        <!-- Left Side: Add Coupon form -->
        <div class="grid-col-1 glass-card nh-p-24 nh-b-border">
            <h3 class="nh-ff-heading nh-fs-18 nh-mb-20 nh-c-text">
                <i class="fas fa-plus-circle nh-c-primary nh-mr-6"></i> Create Coupon
            </h3>
            
            <form action="<?= url('/admin/coupons/add') ?>" method="POST">
                <?= csrf_field() ?>
                <div class="form-group nh-mb-16">
                    <label for="couponCode" class="form-label nh-fs-12 nh-fw-600 nh-c-text">Coupon Code *</label>
                    <input type="text" id="couponCode" name="code" class="form-control nh-tt-upper nh-fs-13" placeholder="e.g. SUMMER30" required>
                </div>
                <div class="form-group nh-mb-16">
                    <label for="couponDiscountPercent" class="form-label nh-fs-12 nh-fw-600 nh-c-text">Discount Percentage (%) *</label>
                    <input type="number" id="couponDiscountPercent" step="0.1" min="0" max="100" name="discount_percent" class="form-control nh-fs-13" placeholder="e.g. 30.0" required>
                </div>
                <div class="form-group nh-mb-16">
                    <label for="couponMaxUses" class="form-label nh-fs-12 nh-fw-600 nh-c-text">Max Total Uses (Optional)</label>
                    <input type="number" id="couponMaxUses" min="1" name="max_uses" class="form-control nh-fs-13" placeholder="Leave empty for unlimited">
                </div>
                <div class="form-group nh-mb-16">
                    <label for="couponStartsAt" class="form-label nh-fs-12 nh-fw-600 nh-c-text">Start Date (Optional)</label>
                    <input type="date" id="couponStartsAt" name="starts_at" class="form-control nh-fs-13">
                </div>
                <div class="form-group nh-mb-16">
                    <label for="couponMaxUsesPerUser" class="form-label nh-fs-12 nh-fw-600 nh-c-text">Max Uses Per User (Optional)</label>
                    <input type="number" id="couponMaxUsesPerUser" min="1" name="max_uses_per_user" class="form-control nh-fs-13" placeholder="Leave empty for unlimited">
                </div>
                <div class="form-group nh-mb-16">
                    <label for="couponUserId" class="form-label nh-fs-12 nh-fw-600 nh-c-text">Restrict to User ID (Optional)</label>
                    <input type="number" id="couponUserId" min="1" name="user_id" class="form-control nh-fs-13" placeholder="Optional specific user ID">
                </div>
                <div class="form-group nh-mb-20">
                    <label for="couponExpiresAt" class="form-label nh-fs-12 nh-fw-600 nh-c-text">Expiration Date (Optional)</label>
                    <input type="date" id="couponExpiresAt" name="expires_at" class="form-control nh-fs-13">
                </div>
                <button type="submit" class="btn btn-primary btn-block nh-d-flex nh-ai-center nh-jc-center nh-gap-6 nh-ff-heading nh-fw-700">
                    <i class="fas fa-save"></i> Save Coupon Code
                </button>
            </form>
        </div>
        
        <!-- Right Side: Coupons List -->
        <div class="grid-col-2 glass-card" style="padding:24px; border:1px solid var(--border-color); grid-column: span 2">
            <h3 class="nh-ff-heading nh-fs-18 nh-mb-20 nh-c-text">
                <i class="fas fa-percent nh-c-primary nh-mr-8"></i> All Coupon Codes
            </h3>
            <div class="nh-ovx-auto" tabindex="0">
                <table class="table nh-w-100 nh-b-collapse nh-fs-13">
                    <thead>
                        <tr class="nh-bb-border nh-ta-left nh-c-sec nh-fw-700">
                            <th scope="col" class="nh-p-14-10">Code</th>
                            <th scope="col" class="nh-p-14-10">Discount</th>
                            <th scope="col" class="nh-p-14-10">Usage Count</th>
                            <th scope="col" class="nh-p-14-10">Expires On</th>
                            <th scope="col" class="nh-p-14-10">Status</th>
                            <th scope="col" class="nh-p-14-10 nh-ta-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($coupons as $c): 
                            $isExpired = $c['is_expired'] ?? ($c['expires_at'] && strtotime($c['expires_at']) < time());
                            $status = $c['display_status'] ?? ($c['is_active'] && !$isExpired ? 'Active' : ($isExpired ? 'Expired' : 'Inactive'));
                            $formattedExpires = $c['formatted_expires_at'] ?? ($c['expires_at'] ? formatDate((string)$c['expires_at']) : 'Never');
                        ?>
                        <tr class="nh-bb-border">
                            <td class="nh-p-14-10">
                                <span class="premium-pill" style="font-size:11px; padding:3px 10px; background:rgba(0,217,165,0.08); color:#065f46; border:1px solid rgba(0,217,165,0.15); border-radius:6px; font-weight:700; letter-spacing:0.5px">
                                    <?= e($c['code']) ?>
                                </span>
                            </td>
                            <td class="nh-p-14-10 nh-fw-700 nh-c-text nh-fs-14"><?= (float)$c['discount_percent'] ?>% Off</td>
                            <td class="nh-p-14-10 nh-c-sec">
                                <strong class="nh-c-text"><?= (int)$c['used_count'] ?></strong> / <?= $c['max_uses'] === null ? '∞' : (int)$c['max_uses'] ?>
                            </td>
                            <td class="nh-p-14-10 nh-c-sec">
                                <?php if ($isExpired): ?>
                                    <span class="nh-c-danger nh-fw-600"><i class="fas fa-exclamation-triangle nh-mr-4"></i> Expired (<?= e($formattedExpires) ?>)</span>
                                <?php else: ?>
                                    <i class="far fa-calendar-times" style="margin-right:4px; opacity:0.7"></i> <?= e($formattedExpires) ?>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-14-10">
                                <?php if ($status === 'Active'): ?>
                                    <span style="background:rgba(16,185,129,0.12); color:#047857; padding:3px 8px; border-radius:6px; font-size:11px; font-weight:700;">Active</span>
                                <?php elseif ($status === 'Expired'): ?>
                                    <span style="background:rgba(239,68,68,0.12); color:#b91c1c; padding:3px 8px; border-radius:6px; font-size:11px; font-weight:700;">Expired</span>
                                <?php else: ?>
                                    <span style="background:rgba(107,114,128,0.12); color:#475569; padding:3px 8px; border-radius:6px; font-size:11px; font-weight:700;">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-14-10 nh-ta-right">
                                <div class="nh-d-flex nh-jc-end nh-gap-6 nh-ai-center">
                                    <button type="button" class="btn btn-ghost btn-sm" data-csp-click="openEditCouponModal" data-csp-arg0="<?= e(json_encode($c)) ?>" data-csp-arg0-type="json" title="Edit Coupon" aria-label="Edit Coupon"><i class="fas fa-edit"></i></button>
                                    <form method="POST" action="<?= e(url('/admin/coupons/toggle/' . $c['id'])) ?>" class="nh-m-0 nh-d-inline">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm" style="color:<?= $c['is_active'] ? '#92400e' : '#047857' ?>" title="<?= $c['is_active'] ? 'Deactivate Coupon' : 'Activate Coupon' ?>" aria-label="Toggle Coupon Status">
                                            <i class="fas <?= $c['is_active'] ? 'fa-pause-circle' : 'fa-play-circle' ?>"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="<?= e(url('/admin/coupons/delete/' . $c['id'])) ?>" data-confirm="Are you sure you want to delete this coupon code?" class="nh-m-0">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger" title="Delete" aria-label="Delete"><i class="fas fa-trash-alt"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($coupons)): ?>
                        <tr>
                            <td colspan="6" style="text-align:center; padding:40px; color:var(--text-muted)">
                                <i class="fas fa-percent" style="font-size:32px; margin-bottom:12px; opacity:0.3; display:block"></i>
                                No coupon codes created yet.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- TAB 4: WEBHOOK EVENTS AUDIT LOG -->
<div id="tab-content-webhooks" style="display:none">
    <div class="glass-card nh-p-24 nh-b-border">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-24 nh-flex-wrap nh-gap-12">
            <div>
                <h3 class="nh-ff-heading nh-fs-18 nh-m-0 nh-c-text">
                    <i class="fas fa-satellite-dish nh-c-primary nh-mr-8"></i> Gateway Webhooks Delivery Audit Log
                </h3>
                <p style="color:var(--text-secondary); font-size:12px; margin:4px 0 0 0">Real-time audit log of incoming server-to-server webhook deliveries, signatures, and idempotency states from Stripe and Razorpay.</p>
            </div>
            <span style="font-size:11px; background:var(--border-color); color:var(--text-secondary); padding:4px 10px; border-radius:8px; font-weight:700">
                Total Logged: <?= count($webhookEvents ?? []) ?>
            </span>
        </div>

        <div class="nh-ovx-auto" tabindex="0">
            <table class="table nh-w-100 nh-b-collapse nh-fs-13">
                <thead>
                    <tr class="nh-bb-border nh-ta-left nh-c-sec nh-fw-700">
                        <th scope="col" class="nh-p-14-10">Gateway</th>
                        <th scope="col" class="nh-p-14-10">Event ID</th>
                        <th scope="col" class="nh-p-14-10">Event Type</th>
                        <th scope="col" class="nh-p-14-10">Status</th>
                        <th scope="col" class="nh-p-14-10">Details / Errors</th>
                        <th scope="col" class="nh-p-14-10">Logged At</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (($webhookEvents ?? []) as $evt): 
                        $badgeBg = 'rgba(108,117,125,0.12)';
                        $badgeClr = 'var(--text-muted)';
                        if ($evt['status'] === 'processed') {
                            $badgeBg = 'rgba(16,185,129,0.12)';
                            $badgeClr = '#047857';
                        } elseif ($evt['status'] === 'failed') {
                            $badgeBg = 'rgba(239,68,68,0.12)';
                            $badgeClr = '#b91c1c';
                        } elseif ($evt['status'] === 'processing') {
                            $badgeBg = 'rgba(245,158,11,0.12)';
                            $badgeClr = '#92400e';
                        }
                    ?>
                    <tr class="nh-bb-border">
                        <td class="nh-p-14-10">
                            <span style="font-weight:700; text-transform:uppercase; font-size:11px; background:var(--border-color); padding:3px 8px; border-radius:6px; color:var(--text-primary)">
                                <?= e($evt['gateway']) ?>
                            </span>
                        </td>
                        <td class="nh-p-14-10 nh-ff-mono nh-fs-11 nh-c-text">
                            <?= e($evt['event_id']) ?>
                        </td>
                        <td class="nh-p-14-10 nh-fw-600 nh-c-text">
                            <code><?= e($evt['event_type']) ?></code>
                        </td>
                        <td class="nh-p-14-10">
                            <span style="background:<?= e($badgeBg) ?>; color:<?= e($badgeClr) ?>; padding:3px 8px; border-radius:6px; font-size:11px; font-weight:700; text-transform:uppercase">
                                <?= e($evt['status']) ?>
                            </span>
                        </td>
                        <td class="nh-maxw-260" style="padding:14px 10px; font-size:11px; color:var(--text-secondary); word-wrap:break-word">
                            <?= !empty($evt['error_message']) ? '<span style="color:#ef4444">' . e($evt['error_message']) . '</span>' : '<span style="color:var(--text-muted)">OK</span>' ?>
                        </td>
                        <td class="nh-p-14-10 nh-fs-11 nh-c-sec">
                            <?= e(formatDateTime((string)$evt['created_at'])) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($webhookEvents)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding:40px; color:var(--text-muted)">
                            <i class="fas fa-satellite-dish" style="font-size:32px; margin-bottom:12px; opacity:0.3; display:block"></i>
                            No gateway webhook events captured yet.
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ADD/EDIT PLAN MODAL -->
<div id="planModal" class="admin-modal" role="dialog" aria-modal="true" aria-labelledby="planModalTitle" style="display:none">
    <div class="admin-modal-overlay" data-csp-click="closePlanModal" aria-hidden="true"></div>
    <div class="admin-modal-container glass-card nh-maxw-600" >
        <div class="admin-modal-header">
            <h3 id="planModalTitle">Add Pricing Plan</h3>
            <button type="button" class="admin-modal-close nh-modal-close-44" data-csp-click="closePlanModal" aria-label="Close">&times;</button>
        </div>
        <form id="planForm" method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="expected_updated_at" id="field-expected-updated-at" value="">
            <div class="admin-modal-body">
                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="field-name" class="form-label nh-fs-12">Plan Name <span class="nh-c-danger">*</span></label>
                        <input type="text" name="name" id="field-name" class="form-control nh-fs-13" placeholder="e.g. Professional Plan" required>
                    </div>
                    <div class="form-group">
                        <label for="field-price" class="form-label nh-fs-12">Price (<?= e($curSym) ?> <?= e($curCode) ?>) <span class="nh-c-danger">*</span></label>
                        <input type="number" step="0.01" name="price" id="field-price" class="form-control nh-fs-13" placeholder="e.g. 2999.00" required>
                    </div>
                </div>

                <div class="grid grid-2 gap-2 mt-2">
                    <div class="form-group">
                        <label for="field-duration" class="form-label nh-fs-12">Duration (Days) <span class="nh-c-danger">*</span></label>
                        <input type="number" name="duration_days" id="field-duration" class="form-control nh-fs-13" placeholder="30" required>
                    </div>
                    <div class="form-group">
                        <label for="field-sort" class="form-label nh-fs-12">Sort Order</label>
                        <input type="number" name="sort_order" id="field-sort" class="form-control nh-fs-13" placeholder="0">
                    </div>
                </div>

                <div class="grid grid-2 gap-2 mt-2">
                    <div class="form-group">
                        <label for="field-job-limit" class="form-label nh-fs-12">Job Post Limit <span class="nh-fs-10 nh-c-muted">(Leave blank for unlimited)</span></label>
                        <input type="number" name="job_post_limit" id="field-job-limit" class="form-control nh-fs-13" placeholder="e.g. 15">
                    </div>
                    <div class="form-group">
                        <label for="field-resume-limit" class="form-label nh-fs-12">Resume View Limit <span class="nh-fs-10 nh-c-muted">(Leave blank for unlimited)</span></label>
                        <input type="number" name="resume_view_limit" id="field-resume-limit" class="form-control nh-fs-13" placeholder="e.g. 100">
                    </div>
                </div>

                <div class="grid grid-3 gap-2 mt-2">
                    <div class="form-group">
                        <label for="field-featured-limit" class="form-label nh-fs-12">Featured Jobs</label>
                        <input type="number" name="featured_jobs" id="field-featured-limit" class="form-control nh-fs-13" placeholder="0">
                    </div>
                    <div class="form-group">
                        <label for="field-urgent-limit" class="form-label nh-fs-12">Urgent Jobs</label>
                        <input type="number" name="urgent_jobs" id="field-urgent-limit" class="form-control nh-fs-13" placeholder="0">
                    </div>
                    <div class="form-group">
                        <label for="field-team-seats" class="form-label nh-fs-12">Team Seats Quota</label>
                        <input type="number" name="max_team_seats" id="field-team-seats" class="form-control nh-fs-13" placeholder="3" min="1" value="3">
                    </div>
                </div>

                <div class="form-group mt-2">
                    <label for="field-desc" class="form-label nh-fs-12">Plan Description</label>
                    <textarea name="description" id="field-desc" class="form-control nh-fs-13" rows="2" placeholder="Brief summary of the target plan audience..."></textarea>
                </div>

                <div class="form-group mt-2">
                    <label for="field-features" class="form-label nh-fs-12">Plan Features <span class="nh-fs-10 nh-c-muted">(Write one feature per line)</span></label>
                    <textarea name="features_list" id="field-features" class="form-control nh-fs-13" rows="3" placeholder="15 Job Postings&#10;100 Resume views&#10;3 Featured jobs included&#10;Email alerts support"></textarea>
                </div>

                <div class="flex gap-4 mt-3 nh-ai-center">
                    <label class="form-check nh-fs-13 nh-d-iflex nh-ai-center nh-gap-6">
                        <input type="checkbox" name="is_popular" value="1" id="field-popular"> Is Popular Plan (Adds badge)
                    </label>
                    <label class="form-check nh-fs-13 nh-d-iflex nh-ai-center nh-gap-6">
                        <input type="checkbox" name="is_active" value="1" id="field-active" checked> Is Active (Available for purchase)
                    </label>
                </div>
            </div>
            <div class="admin-modal-footer mt-4 nh-d-flex nh-jc-end nh-gap-8 nh-bt-border nh-pt-12">
                <button type="button" class="btn btn-ghost btn-sm" data-csp-click="closePlanModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" id="btn-save">Save Plan</button>
            </div>
        </form>
    </div>
</div>

<!-- EDIT COUPON MODAL -->
<div id="editCouponModal" class="admin-modal" role="dialog" aria-modal="true" aria-labelledby="editCouponModalTitle" style="display:none">
    <div class="admin-modal-overlay" data-csp-click="closeEditCouponModal" aria-hidden="true"></div>
    <div class="admin-modal-container glass-card nh-maxw-500">
        <div class="admin-modal-header">
            <h3 id="editCouponModalTitle"><i class="fas fa-ticket-alt nh-c-primary nh-mr-6"></i> Edit Coupon Code</h3>
            <button type="button" class="admin-modal-close nh-modal-close-44" data-csp-click="closeEditCouponModal" aria-label="Close">&times;</button>
        </div>
        <form id="editCouponForm" method="POST" action="">
            <?= csrf_field() ?>
            <div class="admin-modal-body">
                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="edit-coupon-code" class="form-label nh-fs-12">Coupon Code <span class="nh-c-danger">*</span></label>
                        <input type="text" name="code" id="edit-coupon-code" class="form-control nh-tt-upper nh-fs-13" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-coupon-discount" class="form-label nh-fs-12">Discount (%) <span class="nh-c-danger">*</span></label>
                        <input type="number" step="0.01" min="0.01" max="100" name="discount_percent" id="edit-coupon-discount" class="form-control nh-fs-13" required>
                    </div>
                </div>
                <div class="grid grid-2 gap-2 mt-2">
                    <div class="form-group">
                        <label for="edit-coupon-max-uses" class="form-label nh-fs-12">Max Total Uses</label>
                        <input type="number" min="1" name="max_uses" id="edit-coupon-max-uses" class="form-control nh-fs-13" placeholder="Blank = Unlimited">
                    </div>
                    <div class="form-group">
                        <label for="edit-coupon-max-user" class="form-label nh-fs-12">Max Uses Per User</label>
                        <input type="number" min="1" name="max_uses_per_user" id="edit-coupon-max-user" class="form-control nh-fs-13" value="1">
                    </div>
                </div>
                <div class="grid grid-2 gap-2 mt-2">
                    <div class="form-group">
                        <label for="edit-coupon-expires" class="form-label nh-fs-12">Expiration Date</label>
                        <input type="date" name="expires_at" id="edit-coupon-expires" class="form-control nh-fs-13">
                    </div>
                    <div class="form-group">
                        <label for="edit-coupon-active" class="form-label nh-fs-12">Status</label>
                        <select name="is_active" id="edit-coupon-active" class="form-control nh-fs-13">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="admin-modal-footer mt-4 nh-d-flex nh-jc-end nh-gap-8 nh-bt-border nh-pt-12">
                <button type="button" class="btn btn-ghost btn-sm" data-csp-click="closeEditCouponModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save"></i> Save Coupon</button>
            </div>
        </form>
    </div>
</div>

<link rel="stylesheet" href="<?= asset('css/admin/subscriptions.css') ?>">

<script nonce="<?= cspNonce() ?>">
(function() {
function switchSubTab(tab) {
    const logsTab = document.getElementById('tab-content-logs');
    const plansTab = document.getElementById('tab-content-plans');
    const couponsTab = document.getElementById('tab-content-coupons');
    const webhooksTab = document.getElementById('tab-content-webhooks');
    const btnLogs = document.getElementById('btn-logs');
    const btnPlans = document.getElementById('btn-plans');
    const btnCoupons = document.getElementById('btn-coupons');
    const btnWebhooks = document.getElementById('btn-webhooks');
    
    logsTab.style.display = 'none';
    plansTab.style.display = 'none';
    couponsTab.style.display = 'none';
    if (webhooksTab) webhooksTab.style.display = 'none';
    
    btnLogs.style.background = 'transparent';
    btnLogs.style.color = 'var(--text-secondary)';
    btnLogs.classList.remove('active');
    
    btnPlans.style.background = 'transparent';
    btnPlans.style.color = 'var(--text-secondary)';
    btnPlans.classList.remove('active');
    
    btnCoupons.style.background = 'transparent';
    btnCoupons.style.color = 'var(--text-secondary)';
    btnCoupons.classList.remove('active');

    if (btnWebhooks) {
        btnWebhooks.style.background = 'transparent';
        btnWebhooks.style.color = 'var(--text-secondary)';
        btnWebhooks.classList.remove('active');
    }
    
    if (tab === 'logs') {
        logsTab.style.display = 'block';
        btnLogs.style.background = 'var(--primary)';
        btnLogs.style.color = '#fff';
        btnLogs.classList.add('active');
    } else if (tab === 'plans') {
        plansTab.style.display = 'block';
        btnPlans.style.background = 'var(--primary)';
        btnPlans.style.color = '#fff';
        btnPlans.classList.add('active');
    } else if (tab === 'coupons') {
        couponsTab.style.display = 'block';
        btnCoupons.style.background = 'var(--primary)';
        btnCoupons.style.color = '#fff';
        btnCoupons.classList.add('active');
    } else if (tab === 'webhooks') {
        if (webhooksTab) webhooksTab.style.display = 'block';
        if (btnWebhooks) {
            btnWebhooks.style.background = 'var(--primary)';
            btnWebhooks.style.color = '#fff';
            btnWebhooks.classList.add('active');
        }
    }
}

let _planModalHideTimer = null;
let _couponModalHideTimer = null;

function openAddPlanModal() {
    if (_planModalHideTimer) { clearTimeout(_planModalHideTimer); _planModalHideTimer = null; }
    document.getElementById('planModalTitle').textContent = 'Add Pricing Plan';
    document.getElementById('planForm').action = '<?= url("/admin/plans/add") ?>';
    var expAddEl = document.getElementById('field-expected-updated-at');
    if (expAddEl) expAddEl.value = '';
    
    // Clear values
    document.getElementById('field-name').value = '';
    document.getElementById('field-price').value = '';
    document.getElementById('field-duration').value = '30';
    document.getElementById('field-sort').value = '0';
    document.getElementById('field-job-limit').value = '';
    document.getElementById('field-resume-limit').value = '';
    document.getElementById('field-featured-limit').value = '0';
    document.getElementById('field-urgent-limit').value = '0';
    document.getElementById('field-team-seats').value = '3';
    document.getElementById('field-desc').value = '';
    document.getElementById('field-features').value = '';
    document.getElementById('field-popular').checked = false;
    document.getElementById('field-active').checked = true;
    
    const modal = document.getElementById('planModal');
    modal.style.display = 'flex';
    setTimeout(() => modal.classList.add('show'), 10);
}

function openEditPlanModal(plan) {
    if (_planModalHideTimer) { clearTimeout(_planModalHideTimer); _planModalHideTimer = null; }
    document.getElementById('planModalTitle').textContent = 'Edit Pricing Plan';
    document.getElementById('planForm').action = '<?= url("/admin/plans/edit/") ?>' + plan.id;
    var expEditEl = document.getElementById('field-expected-updated-at');
    if (expEditEl) expEditEl.value = plan.updated_at || '';
    
    document.getElementById('field-name').value = plan.name || '';
    document.getElementById('field-price').value = plan.price || '0';
    document.getElementById('field-duration').value = plan.duration_days || '30';
    document.getElementById('field-sort').value = plan.sort_order || '0';
    document.getElementById('field-job-limit').value = plan.job_post_limit === null ? '' : plan.job_post_limit;
    document.getElementById('field-resume-limit').value = plan.resume_view_limit === null ? '' : plan.resume_view_limit;
    document.getElementById('field-featured-limit').value = plan.featured_jobs || '0';
    document.getElementById('field-urgent-limit').value = plan.urgent_jobs || '0';
    document.getElementById('field-team-seats').value = plan.max_team_seats || '3';
    document.getElementById('field-desc').value = plan.description || '';
    
    // Decode features JSON array to line separated features
    let featuresRaw = '';
    try {
        let arr = JSON.parse(plan.features || '[]');
        if (Array.isArray(arr)) {
            featuresRaw = arr.join('\n');
        }
    } catch(e) {
        if (window.NEXHIRE_DEBUG || window.debugMode) { console.warn("Failed to parse plan features JSON:", e); }
    }
    document.getElementById('field-features').value = featuresRaw;
    
    document.getElementById('field-popular').checked = plan.is_popular == 1;
    document.getElementById('field-active').checked = plan.is_active == 1;
    
    const modal = document.getElementById('planModal');
    modal.style.display = 'flex';
    setTimeout(() => modal.classList.add('show'), 10);
}

function closePlanModal() {
    const modal = document.getElementById('planModal');
    if (!modal) return;
    if (_planModalHideTimer) { clearTimeout(_planModalHideTimer); _planModalHideTimer = null; }
    modal.classList.remove('show');
    _planModalHideTimer = setTimeout(() => { modal.style.display = 'none'; _planModalHideTimer = null; }, 300);
}

function openEditCouponModal(coupon) {
    if (_couponModalHideTimer) { clearTimeout(_couponModalHideTimer); _couponModalHideTimer = null; }
    document.getElementById('editCouponForm').action = '<?= url("/admin/coupons/edit/") ?>' + coupon.id;
    document.getElementById('edit-coupon-code').value = coupon.code || '';
    document.getElementById('edit-coupon-discount').value = coupon.discount_percent || '';
    document.getElementById('edit-coupon-max-uses').value = coupon.max_uses === null ? '' : coupon.max_uses;
    document.getElementById('edit-coupon-max-user').value = coupon.max_uses_per_user || '1';
    document.getElementById('edit-coupon-expires').value = coupon.expires_at ? String(coupon.expires_at).slice(0, 10) : '';
    const activeSel = document.getElementById('edit-coupon-active');
    if (activeSel) {
        activeSel.value = Number(coupon.is_active) === 1 ? '1' : '0';
        activeSel.dispatchEvent(new Event('change'));
    }

    const modal = document.getElementById('editCouponModal');
    modal.style.display = 'flex';
    setTimeout(() => modal.classList.add('show'), 10);
}

function closeEditCouponModal() {
    const modal = document.getElementById('editCouponModal');
    if (!modal) return;
    if (_couponModalHideTimer) { clearTimeout(_couponModalHideTimer); _couponModalHideTimer = null; }
    modal.classList.remove('show');
    _couponModalHideTimer = setTimeout(() => { modal.style.display = 'none'; _couponModalHideTimer = null; }, 300);
}

const onEscSubModal = function(e) {
    if (e.key === 'Escape') {
        closePlanModal();
        closeEditCouponModal();
    }
};
if (typeof window.registerTabListener === 'function') {
    window.registerTabListener(document, 'keydown', onEscSubModal);
} else {
    document.addEventListener('keydown', onEscSubModal);
}

if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        switchSubTab: switchSubTab,
        openAddPlanModal: openAddPlanModal,
        openEditPlanModal: openEditPlanModal,
        closePlanModal: closePlanModal,
        openEditCouponModal: openEditCouponModal,
        closeEditCouponModal: closeEditCouponModal
    });
}
})();
</script>
