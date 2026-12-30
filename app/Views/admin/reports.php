<?= component('dashboard-header', [
    'title'       => 'Platform Financial Reports & Analytics',
    'icon'        => 'fas fa-chart-line',
    'subtitle'    => 'Monitor financial performance, user growth, revenue margins, and transactional activity.',
    'breadcrumbs' => [
        ['label' => 'Dashboard', 'url' => url('/admin/dashboard'), 'icon' => 'fas fa-th-large'],
        ['label' => 'Financial Reports & Analytics']
    ],
    'actions'     => [
        [
            'label' => 'Attention Queue' . (!empty($attentionPaymentsCount) ? ' (' . (int)$attentionPaymentsCount . ')' : ''),
            'url'   => url('/admin/payments/attention'),
            'icon'  => 'fas fa-exclamation-triangle',
            'class' => !empty($attentionPaymentsCount) ? 'btn btn-danger btn-sm' : 'btn btn-outline btn-sm'
        ],
        ['label' => 'Hiring Statistics', 'url' => url('/admin/hiring-reports'), 'icon' => 'fas fa-user-check', 'class' => 'btn btn-outline btn-sm'],
        ['label' => 'Sales Revenue', 'url' => url('/admin/subscriptions'), 'icon' => 'fas fa-file-invoice-dollar', 'class' => 'btn btn-outline btn-sm'],
        ['label' => 'Dashboard', 'url' => url('/admin/dashboard'), 'icon' => 'fas fa-th-large', 'class' => 'btn btn-outline btn-sm']
    ]
]) ?>

<!-- Row 1: General Stats -->
<div class="grid grid-3 gap-3 mb-3">
    <?= component('stat-card', ['title' => 'Total Registered Users', 'value' => number_format($totalUsers ?? 0), 'icon' => 'fas fa-users', 'variant' => 'primary']) ?>
    <?= component('stat-card', ['title' => 'Active Job Postings', 'value' => number_format($activeJobs ?? 0), 'icon' => 'fas fa-briefcase', 'variant' => 'info']) ?>
    <?= component('stat-card', ['title' => 'Total Job Applications', 'value' => number_format($totalApplications ?? 0), 'icon' => 'fas fa-paper-plane', 'variant' => 'accent']) ?>
</div>

<?php $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹'; ?>
<!-- Row 2: Financial Stats -->
<div class="grid grid-3 gap-3 mb-3">
    <?= component('stat-card', ['title' => 'Gross Revenue', 'value' => formatCurrency((float)$grossRevenue, 2), 'icon' => 'fas fa-wallet', 'variant' => 'primary', 'style' => 'background: linear-gradient(135deg, rgba(16, 185, 129, 0.05), rgba(16, 185, 129, 0.02)); border: 1px solid rgba(16, 185, 129, 0.15);']) ?>
    <?= component('stat-card', ['title' => 'Total Refunds', 'value' => formatCurrency((float)$totalRefunds, 2), 'icon' => 'fas fa-undo', 'variant' => 'warning', 'style' => 'background: linear-gradient(135deg, rgba(239, 68, 68, 0.05), rgba(239, 68, 68, 0.02)); border: 1px solid rgba(239, 68, 68, 0.15);']) ?>
    <?= component('stat-card', ['title' => 'Net Profit (Profit Margin)', 'value' => formatCurrency((float)$netProfit, 2), 'icon' => 'fas fa-hand-holding-usd', 'variant' => 'accent', 'style' => 'background: linear-gradient(135deg, rgba(0, 217, 165, 0.05), rgba(0, 217, 165, 0.02)); border: 1px solid rgba(0, 217, 165, 0.15);']) ?>
</div>

<!-- Row 3: Growth Charts Section -->
<div class="grid grid-2 gap-3 mb-3">
    <!-- Growth bar chart (Custom CSS/HTML) -->
    <div class="dashboard-card">
        <div class="dashboard-card-header">
            <h3 class="dashboard-card-title">Registration Growth (Last 12 Months)</h3>
        </div>
        
        <?php 
            $chart = $growthChart ?? \App\Services\AdminReportService::prepareGrowthChartData($monthlyData ?? []);
        ?>
        <?php if (empty($chart['columns'])): ?>
            <?= component('empty-state', [
                'icon'  => 'fas fa-chart-line',
                'title' => 'No historical growth data',
                'style' => 'padding:40px 20px;'
            ]) ?>
        <?php else: ?>
            <div class="chart-container" style="display:flex; justify-content:space-between; align-items:flex-end; height:240px; padding:20px 10px; border-bottom:2px solid var(--border-color); margin-bottom:20px; gap:8px">
                <?php foreach ($chart['columns'] as $col): ?>
                    <div class="chart-col nh-flex-1 nh-d-flex nh-flex-col nh-ai-center nh-h-100 nh-jc-end">
                        <div class="chart-bar-stacked" style="width:24px; display:flex; flex-direction:column; height:<?= (float)$col['total_pct'] ?>%; justify-content:flex-end; border-radius:4px; overflow:hidden" title="<?= e($col['tooltip']) ?>">
                            <div style="height:<?= (float)$col['recruiter_pct'] ?>%; background:var(--accent)"></div>
                            <div style="height:<?= (float)$col['seeker_pct'] ?>%; background:var(--primary)"></div>
                        </div>
                        <span style="font-size:10px; color:var(--text-muted); margin-top:8px; transform:rotate(-30deg)"><?= e($col['month_label']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <div class="nh-d-flex nh-gap-20 nh-jc-center nh-fs-12">
                <div class="nh-d-flex nh-ai-center nh-gap-6">
                    <span style="width:12px; height:12px; background:var(--primary); border-radius:2px"></span>
                    <span>Job Seeker</span>
                </div>
                <div class="nh-d-flex nh-ai-center nh-gap-6">
                    <span style="width:12px; height:12px; background:var(--accent); border-radius:2px"></span>
                    <span>Recruiter</span>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Top Performing Categories -->
    <div class="dashboard-card">
        <div class="dashboard-card-header">
            <h3 class="dashboard-card-title">Top Categories by Active Jobs</h3>
        </div>
        <?php
        $topCategories = $topCategories ?? [];
        if (empty($topCategories)):
        ?>
            <?= component('empty-state', [
                'icon'  => 'fas fa-tags',
                'title' => 'No categories mapping',
                'style' => 'padding:40px 20px;'
            ]) ?>
        <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:16px; padding:10px 0">
                <?php $maxCatJobs = max(1, ...array_map(static fn($r) => (int)($r['jobs_count'] ?? 0), $topCategories)); ?>
                <?php foreach ($topCategories as $tc): ?>
                    <div>
                        <div class="nh-d-flex nh-jc-between nh-fs-13 nh-fw-600 nh-mb-6">
                            <span><?= e($tc['name']) ?></span>
                            <span class="nh-c-primary-l"><?= (int)$tc['jobs_count'] ?> active jobs</span>
                        </div>
                        <div style="width:100%; height:8px; background:var(--bg-secondary); border-radius:4px; overflow:hidden">
                            <div style="width:<?= round(((int)$tc['jobs_count'] / $maxCatJobs) * 100, 1) ?>%; height:100%; background:var(--primary); border-radius:4px"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Row 3.5: Job Alerts & Subscription Analytics -->
<div class="grid grid-2 gap-3 mb-3">
    <!-- Stat card lists / breakdown -->
    <div class="dashboard-card" style="background: linear-gradient(135deg, rgba(108, 99, 255, 0.05), rgba(108, 99, 255, 0.01)); border: 1.5px solid rgba(108, 99, 255, 0.15)">
        <div class="dashboard-card-header">
            <h3 class="dashboard-card-title"><i class="fas fa-bell nh-c-primary nh-mr-8"></i> Job Alert Subscriptions</h3>
        </div>
        
        <div style="display:flex; flex-direction:column; gap:16px; margin-top:15px">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-p-12 nh-bg-sec nh-br-12 nh-b-border">
                <div class="nh-d-flex nh-ai-center nh-gap-12">
                    <div style="width:40px; height:40px; border-radius:10px; background:rgba(108, 99, 255, 0.15); display:flex; align-items:center; justify-content:center; color:var(--primary-light)">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                    <div>
                        <div class="nh-fs-14 nh-fw-600 nh-c-text">Alert Emails Sent</div>
                        <div class="nh-fs-11 nh-c-muted">Total matching alert emails processed</div>
                    </div>
                </div>
                <div class="nh-fs-20 nh-fw-800 nh-c-text"><?= number_format($alertsSentCount) ?></div>
            </div>

            <div class="nh-d-flex nh-jc-between nh-ai-center nh-p-12 nh-bg-sec nh-br-12 nh-b-border">
                <div class="nh-d-flex nh-ai-center nh-gap-12">
                <div style="width:40px; height:40px; border-radius:10px; background:rgba(0, 217, 165, 0.15); display:flex; align-items:center; justify-content:center; color:#047857">
                    <i class="fas fa-user-check"></i>
                </div>
                <div>
                    <div class="nh-fs-14 nh-fw-600 nh-c-text">Active Subscribers</div>
                    <div class="nh-fs-11 nh-c-muted">Users with active alert preferences</div>
                </div>
            </div>
            <div style="font-size:20px; font-weight:800; color:#047857"><?= number_format($activeAlertsCount) ?></div>
        </div>

        <div class="nh-d-flex nh-jc-between nh-ai-center nh-p-12 nh-bg-sec nh-br-12 nh-b-border">
            <div class="nh-d-flex nh-ai-center nh-gap-12">
                <div style="width:40px; height:40px; border-radius:10px; background:rgba(239, 68, 68, 0.15); display:flex; align-items:center; justify-content:center; color:#b91c1c">
                    <i class="fas fa-user-minus"></i>
                </div>
                <div>
                    <div class="nh-fs-14 nh-fw-600 nh-c-text">Unsubscribed Users</div>
                    <div class="nh-fs-11 nh-c-muted">Alert configurations deactivated</div>
                </div>
            </div>
            <div style="font-size:20px; font-weight:800; color:#b91c1c"><?= number_format($unsubscribedAlertsCount) ?></div>
            </div>
        </div>
    </div>
    
    <!-- Category-wise Subscriber Count breakdown -->
    <div class="dashboard-card">
        <div class="dashboard-card-header">
            <h3 class="dashboard-card-title"><i class="fas fa-chart-pie nh-c-primary nh-mr-8"></i> Subscriptions by Interest Category</h3>
        </div>
        
        <?php 
            $cats = !empty($categorySubscribers) && isset($categorySubscribers[0]['percentage'])
                ? $categorySubscribers 
                : \App\Services\AdminReportService::prepareCategorySubscribers($categorySubscribers ?? []);
        ?>
        <?php if (empty($cats)): ?>
            <div class="empty-state" style="padding:40px 20px">
                <div class="empty-state-icon"><i class="fas fa-envelope-open-text"></i></div>
                <div class="empty-state-title">No category preferences registered yet</div>
            </div>
        <?php else: ?>
            <div tabindex="0" style="display:flex; flex-direction:column; gap:16px; padding:10px 0; max-height:200px; overflow-y:auto">
                <?php foreach ($cats as $cs): ?>
                    <div>
                        <div class="nh-d-flex nh-jc-between nh-fs-13 nh-fw-600 nh-mb-6">
                            <span><?= e($cs['category_name']) ?></span>
                            <span class="nh-c-text"><?= (int)$cs['cnt'] ?> users (<?= (float)$cs['percentage'] ?>%)</span>
                        </div>
                        <div style="width:100%; height:8px; background:var(--bg-secondary); border-radius:4px; overflow:hidden">
                            <div style="width:<?= (float)$cs['percentage'] ?>%; height:100%; background:linear-gradient(to right, var(--primary), var(--accent)); border-radius:4px"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Row 4: Transaction History & Refunds -->
<div class="dashboard-card mb-3">
    <div class="dashboard-card-header nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
        <h3 class="dashboard-card-title"><i class="fas fa-history nh-c-primary nh-mr-8"></i> Transaction & Payment Logs</h3>
        <div class="report-export-btn-group nh-d-iflex nh-gap-6 nh-ai-center nh-flex-wrap">
            <span class="nh-fs-12 nh-fw-600 nh-c-muted nh-mr-4"><i class="fas fa-download"></i> Export:</span>
            <a href="<?= url('/admin/reports/export?type=financial&format=csv') ?>" class="btn btn-outline btn-sm" title="Export as CSV"><i class="fas fa-file-csv"></i> CSV</a>
            <a href="<?= url('/admin/reports/export?type=financial&format=xlsx') ?>" class="btn btn-outline btn-sm" style="border-color:#047857; color:#047857;" title="Export as Excel"><i class="fas fa-file-excel"></i> Excel</a>
            <a href="<?= url('/admin/reports/export?type=financial&format=pdf') ?>" class="btn btn-outline btn-sm" style="border-color:#b91c1c; color:#b91c1c;" title="Export as PDF"><i class="fas fa-file-pdf"></i> PDF</a>
            <a href="<?= url('/admin/reports/export?type=financial&format=print') ?>" target="_blank" class="btn btn-secondary btn-sm" title="Print-ready view"><i class="fas fa-print"></i> Print</a>
        </div>
    </div>
    
    <?php if (empty($transactions)): ?>
        <div class="empty-state" style="padding:40px 20px">
            <div class="empty-state-icon"><i class="fas fa-credit-card"></i></div>
            <div class="empty-state-title">No transaction records found</div>
            <p class="empty-state-text">Payments made by recruiters will appear here.</p>
        </div>
    <?php else: ?>
        <div class="nh-ovx-auto" tabindex="0">
            <table class="table nh-w-100 nh-b-collapse nh-ta-left nh-fs-13" style="width:100%; table-layout:fixed;">
                <thead>
                    <tr class="nh-bb-border nh-c-muted">
                        <th scope="col" class="nh-p-10-8 nh-fs-12 nh-fw-700" style="width:16%;">Transaction ID</th>
                        <th scope="col" class="nh-p-10-8 nh-fs-12 nh-fw-700" style="width:20%;">Customer</th>
                        <th scope="col" class="nh-p-10-8 nh-fs-12 nh-fw-700" style="width:10%;">Amount</th>
                        <th scope="col" class="nh-p-10-8 nh-fs-12 nh-fw-700" style="width:11%;">Discount Details</th>
                        <th scope="col" class="nh-p-10-8 nh-fs-12 nh-fw-700" style="width:9%;">Method</th>
                        <th scope="col" class="nh-p-10-8 nh-fs-12 nh-fw-700" style="width:11%;">Status</th>
                        <th scope="col" class="nh-p-10-8 nh-fs-12 nh-fw-700" style="width:12%;">Date</th>
                        <th scope="col" class="nh-p-10-8 nh-fs-12 nh-fw-700 nh-ta-right" style="width:11%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $txn): ?>
                        <?php $txnSym = function_exists('currencySymbolFor') ? currencySymbolFor($txn['currency'] ?? null) : $curSym; ?>
                        <tr class="nh-bb-border">
                            <td class="nh-p-10-8 nh-ff-mono nh-fs-12 nh-fw-600 nh-c-text" style="overflow-wrap:anywhere; word-break:break-word;">
                                <?= e($txn['transaction_id']) ?>
                                <?php if (!empty($txn['invoice_number'])): ?>
                                    <div class="nh-fs-11 nh-c-primary nh-fw-500"><?= e($txn['invoice_number']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-10-8" style="overflow-wrap:anywhere; word-break:break-word;">
                                <?php if ($txn['full_name']): ?>
                                    <div class="nh-fw-600 nh-c-text"><?= e($txn['full_name']) ?></div>
                                    <div class="nh-fs-12 nh-c-muted"><a href="mailto:<?= e($txn['email']) ?>" class="nh-c-inherit nh-td-none" style="overflow-wrap:anywhere; word-break:break-word;"><?= e($txn['email']) ?></a></div>
                                <?php else: ?>
                                    <span class="nh-c-muted">Unknown User</span>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-10-8 nh-fw-700 nh-c-text" style="overflow-wrap:anywhere; word-break:break-word;">
                                <?= e(formatCurrency((float)$txn['amount'], null, $txn['currency'] ?? null)) ?>
                            </td>
                            <td class="nh-p-10-8" style="overflow-wrap:anywhere; word-break:break-word;">
                                <?php if (!empty($txn['coupon_code'])): ?>
                                    <span class="badge" style="background:rgba(108, 99, 255, 0.1); border:1px solid rgba(108, 99, 255, 0.2); color:var(--primary-light); text-transform:uppercase; max-width:100%; white-space:normal;">
                                        <?= e($txn['coupon_code']) ?>
                                    </span>
                                    <div class="nh-fs-11 nh-c-muted nh-mt-2">Saved <?= e(formatCurrency((float)$txn['discount_amount'], null, $txn['currency'] ?? null)) ?></div>
                                <?php else: ?>
                                    <span class="nh-c-muted">None</span>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-10-8 nh-fs-12" style="overflow-wrap:anywhere; word-break:break-word;">
                                <?= e($txn['payment_method']) ?>
                            </td>
                            <td class="nh-p-10-8" style="overflow-wrap:anywhere; word-break:break-word;">
                                <?php $txnSt = (string)($txn['status'] ?? 'pending'); ?>
                                <span class="badge <?= match($txnSt) {
                                    'paid', 'success' => 'success',
                                    'refund_failed', 'refunded', 'failed' => 'error',
                                    'refund_pending', 'pending', 'created' => 'warning',
                                    default => 'secondary'
                                } ?>" style="max-width:100%; white-space:normal;">
                                    <?= e(ucfirst(str_replace('_', ' ', $txnSt))) ?>
                                </span>
                                <?php if ($txnSt === 'refunded'): ?>
                                    <div class="nh-fs-11 nh-c-danger nh-mt-2">Refunded <?= e(formatCurrency((float)$txn['refunded_amount'], null, $txn['currency'] ?? null)) ?></div>
                                <?php elseif ($txnSt === 'refund_failed' && !empty($txn['refund_error'])): ?>
                                    <div class="nh-fs-11 nh-c-danger nh-mt-2"><?= e($txn['refund_error']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-10-8 nh-fs-12 nh-c-sec" style="white-space:normal; line-height:1.35;">
                                <?= e(formatDateTime((string)$txn['created_at'])) ?>
                            </td>
                            <td class="nh-p-10-8 nh-ta-right">
                                <?php if (in_array($txnSt, ['paid', 'success', 'refund_failed'], true) && $txn['amount'] > 0): ?>
                                    <form method="POST" action="<?= e(url('/admin/payments/refund/' . $txn['id'])) ?>" class="nh-d-iblock nh-m-0" data-confirm="Are you sure you want to refund this transaction of <?= e(formatCurrency((float)$txn['amount'], null, $txn['currency'] ?? null)) ?>? This will immediately expire their active subscription.">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-danger btn-sm nh-p-6-12 nh-fs-12" style="padding:6px 8px; white-space:normal;">
                                            <i class="fas fa-undo"></i> <?= $txnSt === 'refund_failed' ? 'Retry Refund' : 'Refund' ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary btn-sm" disabled style="padding:6px 8px; font-size:12px; opacity:0.5; white-space:normal;">
                                        No Actions
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
