<?php
$curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
$curCode = function_exists('currencyCode') ? currencyCode() : 'INR';
$billSiteName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', 'Job Portal');
$billSupportEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('contact_email', getSetting('site_email', ''));
$billTagline = getSetting('site_tagline', 'Smart Hiring & Talent Intelligence Platform');
$latestSub = $latestSub ?? null;
$latestSubStatus = strtolower((string)($latestSub['status'] ?? ''));
$latestRefundStatus = strtolower((string)($latestSub['refund_status'] ?? 'none'));
$latestFailedPayment = null;
foreach ($payments as $pRow) {
    if (($pRow['status'] ?? '') === 'failed') {
        $latestFailedPayment = $pRow;
        break;
    }
}
?>
<div class="dashboard-header nh-mb-28">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6 nh-c-text nh-d-flex nh-ai-center nh-gap-10">
            <i class="fas fa-file-invoice-dollar nh-c-primary"></i> Billing & Purchase History
        </h1>
        <p class="nh-c-sec nh-fs-145">Monitor your active subscription limits, usage quota, and access all past payment invoices.</p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <form method="POST" action="<?= e(url('/recruiter/billing/verify-payment')) ?>" class="nh-m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="return_to" value="billing">
            <button type="submit" class="btn btn-outline nh-d-iflex nh-ai-center nh-gap-8 nh-fw-600">
                <i class="fas fa-sync-alt"></i> I paid but my plan is not active
            </button>
        </form>
        <a href="<?= url('/recruiter/plans') ?>" class="btn btn-primary nh-d-iflex nh-ai-center nh-gap-8 nh-fw-700">
            <i class="fas fa-rocket"></i> Upgrade / Change Plan
        </a>
    </div>
</div>

<!-- SECTION 1: ACTIVE MEMBERSHIP & QUOTA TRACKER -->
<div class="glass-card" style="padding:28px; border-radius:20px; border:1px solid var(--border-color); background:var(--bg-card); box-shadow:0 8px 32px rgba(0,0,0,0.06); margin-bottom:32px; position:relative; overflow:hidden">
    <div class="nh-square-180 nh-pe-none" style="position:absolute; top:-40px; right:-40px; background:radial-gradient(circle, rgba(108, 99, 255, 0.15) 0%, transparent 70%);"></div>

    <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-18 nh-mb-24">
        <div>
            <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-8">
                <span style="font-size:12px; font-weight:800; text-transform:uppercase; letter-spacing:1px; color:#4338ca; background:rgba(108,99,255,0.1); padding:3px 10px; border-radius:20px; border:1px solid rgba(108,99,255,0.2)">
                    Current Plan
                </span>
                <?php if (!empty($quota['is_trial'])): ?>
                    <span style="font-size:11px; font-weight:800; text-transform:uppercase; background:rgba(245,158,11,0.12); color:#92400e; padding:2px 8px; border-radius:12px; border:1px solid rgba(245,158,11,0.25)">
                        Trial Mode
                    </span>
                <?php endif; ?>
            </div>
            <h2 style="font-family:var(--font-heading); font-size:1.85rem; font-weight:800; margin:0 0 6px; color:var(--text-primary)">
                <?= e($quota['plan_name']) ?> Plan
            </h2>
            <p class="nh-fs-14 nh-c-sec nh-m-0">
                <?php if ($quota['has_active_sub']): ?>
                    Subscription active and valid until <strong><?= e(function_exists('formatDate') ? formatDate((string)$quota['ends_at']) : date('F j, Y', strtotime($quota['ends_at']))) ?></strong>
                    <?php if (!empty($quota['auto_renew'])): ?>
                        <span class="nh-c-green nh-fw-600 nh-ml-6"><i class="fas fa-sync nh-fs-11"></i> (Auto-Renew Enabled)</span>
                    <?php else: ?>
                        <span class="nh-c-muted nh-ml-6">(Auto-Renew Disabled)</span>
                    <?php endif; ?>
                <?php else: ?>
                    You are currently using the default tier. Upgrade to post more jobs and unlock candidate resumes.
                <?php endif; ?>
            </p>
        </div>

        <div class="nh-d-flex nh-ai-center nh-gap-12">
            <?php
            if (!empty($quota['has_active_sub'])) {
                $subBadgeLabel = 'Status: Active';
                $subBadgeBg = 'rgba(4, 120, 87, 0.12)';
                $subBadgeColor = '#065f46';
                $subBadgeBorder = 'rgba(4, 120, 87, 0.3)';
                $subBadgeIcon = 'fa-check-circle';
            } elseif ($latestRefundStatus === 'requested') {
                $subBadgeLabel = 'Refund Requested';
                $subBadgeBg = 'rgba(245, 158, 11, 0.16)';
                $subBadgeColor = '#92400e';
                $subBadgeBorder = 'rgba(146, 64, 14, 0.3)';
                $subBadgeIcon = 'fa-clock';
            } elseif ($latestSubStatus === 'cancelled') {
                $subBadgeLabel = 'Cancelled (Free Tier)';
                $subBadgeBg = 'rgba(185, 28, 28, 0.12)';
                $subBadgeColor = '#b91c1c';
                $subBadgeBorder = 'rgba(185, 28, 28, 0.3)';
                $subBadgeIcon = 'fa-ban';
            } elseif ($latestSubStatus === 'expired') {
                $subBadgeLabel = 'Expired (Free Tier)';
                $subBadgeBg = 'rgba(245, 158, 11, 0.16)';
                $subBadgeColor = '#92400e';
                $subBadgeBorder = 'rgba(146, 64, 14, 0.3)';
                $subBadgeIcon = 'fa-exclamation-circle';
            } else {
                $subBadgeLabel = 'Free Tier';
                $subBadgeBg = 'rgba(108, 99, 255, 0.12)';
                $subBadgeColor = '#4338ca';
                $subBadgeBorder = 'rgba(67, 56, 202, 0.25)';
                $subBadgeIcon = 'fa-layer-group';
            }
            ?>
            <span class="badge" style="font-size:13px; padding:8px 18px; border-radius:30px; font-weight:700; background:<?= e($subBadgeBg) ?>; color:<?= e($subBadgeColor) ?>; border:1px solid <?= e($subBadgeBorder) ?>; display:inline-flex; align-items:center; gap:6px">
                <i class="fas <?= e($subBadgeIcon) ?>"></i> <?= e($subBadgeLabel) ?>
            </span>
        </div>
    </div>

    <?php if ($latestRefundStatus === 'requested'): ?>
    <div style="margin-bottom:20px; padding:14px 18px; border-radius:12px; background:rgba(245,158,11,0.12); border:1px solid rgba(146,64,14,0.3); color:#92400e; font-size:13px;">
        <strong><i class="fas fa-receipt nh-mr-6"></i> Refund Request Pending Review:</strong>
        Your cancellation &amp; refund request for <strong><?= e((string)($latestSub['plan_name'] ?? 'Subscription')) ?></strong> has been logged for administrator approval.
    </div>
    <?php elseif (empty($quota['has_active_sub']) && ($latestFailedPayment || ($latestSubStatus === 'expired' && !empty($latestSub['auto_renew'])))): ?>
    <div style="margin-bottom:20px; padding:14px 18px; border-radius:12px; background:rgba(185,28,28,0.08); border:1px solid rgba(185,28,28,0.28); color:#b91c1c; font-size:13px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <div>
            <strong><i class="fas fa-exclamation-triangle nh-mr-6"></i> Subscription Expired / Renewal Attention Required:</strong>
            Your previous plan expired or recorded a failed payment attempt. Renew on Pricing Plans to restore full quota.
        </div>
        <a href="<?= e(url('/recruiter/plans')) ?>" class="btn btn-sm btn-outline" style="border-color:#b91c1c; color:#b91c1c; font-weight:700;">Renew Plan</a>
    </div>
    <?php endif; ?>

    <!-- Usage Quota Progress Cards -->
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap:20px; padding-top:20px; border-top:1px solid var(--border-color)">
        
        <!-- Job Postings Quota Card -->
        <?php
            $usedJobs = $quota['used_jobs'];
            $limitJobs = $quota['limit_jobs'];
            $isUnlimitedJobs = $quota['is_jobs_unlimited'];
            $pctJobs = (!$isUnlimitedJobs && $limitJobs > 0) ? min(100, round(($usedJobs / $limitJobs) * 100)) : 0;
            $barColor = $pctJobs >= 100 ? '#ef4444' : ($pctJobs >= 70 ? '#f59e0b' : 'var(--primary)');
        ?>
        <div class="nh-p-18 nh-br-14 nh-bg-sec nh-b-border">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
                <span class="nh-fs-13 nh-fw-700 nh-c-sec nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fas fa-briefcase nh-c-primary"></i> Job Postings Quota
                </span>
                <span class="nh-fs-13 nh-fw-800 nh-c-text">
                    <?php if ($isUnlimitedJobs): ?>
                        <?= (int)$usedJobs ?> / Unlimited
                    <?php else: ?>
                        <?= (int)$usedJobs ?> / <?= (int)$limitJobs ?> (<?= (int)$quota['remaining_jobs'] ?> remaining)
                    <?php endif; ?>
                </span>
            </div>
            
            <?php if (!$isUnlimitedJobs): ?>
                <div style="width:100%; height:8px; border-radius:10px; background:var(--border-color); overflow:hidden; margin-bottom:8px">
                    <div style="width:<?= (int)$pctJobs ?>%; height:100%; background:<?= e($barColor) ?>; border-radius:10px; transition:width 0.4s ease"></div>
                </div>
                <div class="nh-d-flex nh-jc-between nh-fs-115 nh-c-muted">
                    <span><?= (int)$pctJobs ?>% quota consumed</span>
                    <?php if ($quota['remaining_jobs'] <= 0): ?>
                        <span class="nh-c-red nh-fw-700"><i class="fas fa-exclamation-circle"></i> Quota Exhausted</span>
                    <?php else: ?>
                        <span class="nh-c-green nh-fw-600"><?= (int)$quota['remaining_jobs'] ?> slots available</span>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p style="font-size:12px; color:var(--text-muted); margin:4px 0 0">
                    <i class="fas fa-infinity nh-c-accent"></i> You can post unlimited jobs under your enterprise subscription.
                </p>
            <?php endif; ?>
        </div>

        <!-- Resume Views Quota Card -->
        <?php
            $usedResumes = $quota['used_resumes'];
            $limitResumes = $quota['limit_resumes'];
            $isUnlimitedResumes = $quota['is_resumes_unlimited'];
            $pctResumes = (!$isUnlimitedResumes && $limitResumes > 0) ? min(100, round(($usedResumes / $limitResumes) * 100)) : 0;
            $resColor = $pctResumes >= 100 ? '#ef4444' : ($pctResumes >= 70 ? '#f59e0b' : 'var(--accent)');
        ?>
        <div class="nh-p-18 nh-br-14 nh-bg-sec nh-b-border">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
                <span class="nh-fs-13 nh-fw-700 nh-c-sec nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fas fa-id-card-alt nh-c-accent"></i> Resume Views Quota
                </span>
                <span class="nh-fs-13 nh-fw-800 nh-c-text">
                    <?php if ($isUnlimitedResumes): ?>
                        <?= (int)$usedResumes ?> / Unlimited
                    <?php else: ?>
                        <?= (int)$usedResumes ?> / <?= (int)$limitResumes ?> (<?= (int)$quota['remaining_resumes'] ?> remaining)
                    <?php endif; ?>
                </span>
            </div>

            <?php if (!$isUnlimitedResumes): ?>
                <div style="width:100%; height:8px; border-radius:10px; background:var(--border-color); overflow:hidden; margin-bottom:8px">
                    <div style="width:<?= (int)$pctResumes ?>%; height:100%; background:<?= e($resColor) ?>; border-radius:10px; transition:width 0.4s ease"></div>
                </div>
                <div class="nh-d-flex nh-jc-between nh-fs-115 nh-c-muted">
                    <span><?= (int)$pctResumes ?>% quota consumed</span>
                    <span><?= (int)$quota['remaining_resumes'] ?> views available</span>
                </div>
            <?php else: ?>
                <p style="font-size:12px; color:var(--text-muted); margin:4px 0 0">
                    <i class="fas fa-infinity nh-c-accent"></i> Unlimited resume database searches enabled.
                </p>
            <?php endif; ?>
        </div>

    </div>
</div>

<!-- SECTION 2: PAYMENT & PURCHASE INVOICE HISTORY -->
<div class="glass-card nh-p-28 nh-br-20 nh-b-border nh-bg-card">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20 nh-flex-wrap nh-gap-12">
        <div>
            <h3 style="font-family:var(--font-heading); font-size:1.35rem; margin:0 0 4px; color:var(--text-primary); display:flex; align-items:center; gap:8px">
                <i class="fas fa-history nh-c-primary"></i> Purchase & Invoicing History
            </h3>
            <p class="nh-fs-13 nh-c-sec nh-m-0">All billing invoices, transactions, and payment receipts recorded on your account.</p>
        </div>
        <span class="nh-fs-12 nh-fw-700 nh-c-muted nh-bg-sec nh-p-5-12 nh-br-8 nh-b-border">
            <?= count($payments) ?> Transactions Total
        </span>
    </div>

    <div class="nh-ovx-auto">
        <table class="table nh-w-100 nh-b-collapse nh-fs-135">
            <thead>
                <tr class="nh-bb-border nh-ta-left nh-c-sec nh-fw-700">
                    <th scope="col" style="padding:14px 12px">Date</th>
                    <th scope="col" style="padding:14px 12px">Transaction ID / Invoice</th>
                    <th scope="col" style="padding:14px 12px">Plan Description</th>
                    <th scope="col" style="padding:14px 12px">Amount</th>
                    <th scope="col" style="padding:14px 12px">Payment Gateway</th>
                    <th scope="col" style="padding:14px 12px">Status</th>
                    <th scope="col" style="padding:14px 12px; text-align:right">Receipt</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $pay): 
                    $pStatus = $pay['status'] ?? 'pending';
                    $statusColor = in_array($pStatus, ['paid', 'success'], true) ? '#047857' : (in_array($pStatus, ['refunded', 'refund_failed', 'failed'], true) ? '#b91c1c' : '#92400e');
                    $statusBg = in_array($pStatus, ['paid', 'success'], true) ? 'rgba(4,120,87,0.12)' : (in_array($pStatus, ['refunded', 'refund_failed', 'failed'], true) ? 'rgba(185,28,28,0.12)' : 'rgba(146,64,14,0.14)');
                    $payEntityType = strtolower(trim((string)($pay['entity_type'] ?? '')));
                    $isAdPayment = in_array($payEntityType, ['ad_booking', 'ad_promotion', 'candidate_boost'], true);
                    $planTitle = !empty($pay['plan_name'])
                        ? ($pay['plan_name'] . ' Plan')
                        : ($isAdPayment ? 'Ad Promotion' : 'Subscription Plan');
                ?>
                <tr style="border-bottom:1px solid var(--border-color); transition:background 0.2s">
                    <td style="padding:14px 12px; color:var(--text-secondary); white-space:nowrap">
                        <div class="nh-fw-600 nh-c-text"><?= e(formatDate((string)$pay['created_at'])) ?></div>
                        <div class="nh-fs-11 nh-c-muted"><?= e(formatTime((string)$pay['created_at'])) ?></div>
                    </td>
                    <td style="padding:14px 12px; font-family:monospace; font-weight:700; color:var(--text-primary)">
                        <?= e($pay['transaction_id'] ?: ('TXN-' . str_pad($pay['id'], 8, '0', STR_PAD_LEFT))) ?>
                        <?php if (!empty($pay['invoice_number'])): ?>
                            <div class="nh-fs-11 nh-c-primary nh-fw-600"><?= e($pay['invoice_number']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="padding:14px 12px; color:var(--text-primary); font-weight:600">
                        <?= e($planTitle) ?>
                        <?php if (!empty($pay['duration_days'])): ?>
                            <span class="nh-fs-11 nh-c-muted nh-d-block nh-fw-400"><?= (int)$pay['duration_days'] ?> days validity</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding:14px 12px; font-weight:800; color:var(--text-primary); font-size:14.5px">
                        <?= e(formatCurrency((float)$pay['amount'], null, $pay['currency'] ?? null)) ?>
                        <?php if (!empty($pay['discount_amount']) && $pay['discount_amount'] > 0): ?>
                            <span class="nh-d-block nh-fs-105 nh-c-green nh-fw-600">Saved <?= e(formatCurrency((float)$pay['discount_amount'], null, $pay['currency'] ?? null)) ?></span>
                        <?php endif; ?>
                    </td>
                    <td style="padding:14px 12px; color:var(--text-secondary)">
                        <span class="nh-d-iflex nh-ai-center nh-gap-6 nh-fs-12 nh-bg-sec nh-p-4-10 nh-br-6 nh-b-border">
                            <i class="fas fa-credit-card nh-fs-11 nh-c-primary"></i> <?= e($pay['payment_method'] ?: 'Card/UPI') ?>
                        </span>
                    </td>
                    <td style="padding:14px 12px">
                        <span style="background:<?= e($statusBg) ?>; color:<?= e($statusColor) ?>; padding:3px 10px; border-radius:6px; font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; display:inline-flex; align-items:center; gap:5px; border:1px solid <?= e($statusColor) ?>33">
                            <span style="width:6px; height:6px; border-radius:50%; background:<?= e($statusColor) ?>; display:inline-block"></span>
                            <?= e(ucfirst(str_replace('_', ' ', $pStatus))) ?>
                        </span>
                    </td>
                    <td style="padding:14px 12px; text-align:right">
                        <button type="button" class="btn btn-ghost btn-sm nh-d-iflex nh-ai-center nh-gap-6 nh-fw-700 nh-c-primary nh-p-6-12 nh-br-8" data-csp-click="openInvoiceModal" data-csp-arg0="<?= e(json_encode($pay)) ?>" data-csp-arg0-type="json">
                            <i class="fas fa-receipt"></i> Invoice
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>

                <?php if (empty($payments)): ?>
                <tr>
                    <td colspan="7" style="text-align:center; padding:50px 20px; color:var(--text-muted)">
                        <i class="fas fa-receipt" style="font-size:36px; margin-bottom:14px; opacity:0.3; display:block"></i>
                        No purchase invoices recorded yet. When you subscribe or upgrade your plan, invoices will appear here.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- SECTION 3: PRINTABLE GST-STYLE INVOICE MODAL -->
<div id="invoiceModal" role="dialog" aria-modal="true" aria-labelledby="inv-modal-title" data-csp-click="closeInvoiceBackdrop" data-csp-args='["__EVENT__"]' style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.65); backdrop-filter:blur(8px); z-index:10000; align-items:center; justify-content:center; padding:20px">
    <div class="nh-modal-panel nh-mw-650" style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:20px; box-shadow:0 24px 60px rgba(0,0,0,0.4); padding:32px; position:relative">
        
        <button type="button" data-csp-click="closeInvoiceModal" class="nh-modal-close-44" aria-label="Close invoice dialog" style="position:absolute; top:14px; right:14px; background:transparent; border:none; color:var(--text-muted); font-size:22px; cursor:pointer;">&times;</button>

        <div id="printableInvoiceArea">
            <!-- Invoice Header -->
            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:28px; border-bottom:1px solid var(--border-color); padding-bottom:20px; flex-wrap:wrap; gap:16px">
                <div>
                    <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-6">
                        <div class="nh-w-36 nh-h-36 nh-br-10 nh-bg-primary nh-c-white nh-d-flex nh-ai-center nh-jc-center nh-fw-800 nh-fs-18"><?= e(strtoupper(substr($billSiteName, 0, 1))) ?></div>
                        <h2 style="font-family:var(--font-heading); font-size:1.6rem; margin:0; color:var(--text-primary)"><?= e($billSiteName) ?> Portal</h2>
                    </div>
                    <p class="nh-fs-12 nh-c-muted nh-m-0 nh-lh-15">
                        <?= e($billTagline) ?><br>
                        Support: <?= e($billSupportEmail) ?>
                    </p>
                </div>
                <div class="nh-ta-right">
                    <span id="inv-modal-title" class="nh-fs-18 nh-fw-800 nh-c-text nh-tt-upper nh-ls-1">TAX INVOICE</span>
                    <div id="inv-num" class="nh-ff-mono nh-fw-700 nh-c-primary nh-fs-13 nh-mt-4">TXN-00000000</div>
                    <div id="inv-date" class="nh-fs-12 nh-c-muted nh-mt-2">Date: Sep 5, 2026</div>
                </div>
            </div>

            <!-- Billed To & Payment Info -->
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 210px), 1fr)); gap:16px; margin-bottom:24px; font-size:13px">
                <div class="nh-p-14 nh-br-12 nh-bg-sec nh-b-border">
                    <div class="nh-fs-11 nh-fw-700 nh-tt-upper nh-c-muted nh-mb-6">BILLED TO:</div>
                    <div class="nh-fw-700 nh-c-text nh-fs-14"><?= e($company['name'] ?? Session::get('user_name', 'Recruiter Organization')) ?></div>
                    <div class="nh-c-sec nh-mt-2"><a href="mailto:<?= e(Session::get('user_email', 'recruiter@company.com')) ?>" class="nh-c-inherit nh-td-none"><?= e(Session::get('user_email', 'recruiter@company.com')) ?></a></div>
                    <?php if (!empty($company['phone'])): ?>
                        <div class="nh-c-muted nh-fs-12 nh-mt-2"><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $company['phone'])) ?>" class="nh-c-muted nh-td-none"><i class="fas fa-phone-alt nh-fs-11"></i> <?= e($company['phone']) ?></a></div>
                    <?php endif; ?>
                </div>

                <div class="nh-p-14 nh-br-12 nh-bg-sec nh-b-border">
                    <div class="nh-fs-11 nh-fw-700 nh-tt-upper nh-c-muted nh-mb-6">PAYMENT DETAILS:</div>
                    <div class="nh-c-text">Method: <strong id="inv-method">Simulated Gateway</strong></div>
                    <div class="nh-c-text nh-mt-2">Status: <span id="inv-status" class="nh-c-green nh-fw-700">PAID</span></div>
                    <div class="nh-c-muted nh-fs-12 nh-mt-2">Currency: <span id="inv-currency"><?= e($curCode) ?> (<?= e($curSym) ?>)</span></div>
                </div>
            </div>

            <!-- Itemized Table -->
            <div class="table-responsive nh-ovx-auto">
            <table class="nh-w-100 nh-b-collapse nh-mb-24 nh-fs-13">
                <thead>
                    <tr style="border-bottom:2px solid var(--border-color); text-align:left; color:var(--text-muted); font-weight:700">
                        <th scope="col" class="nh-p-10">Description</th>
                        <th scope="col" class="nh-p-10 nh-ta-center">Qty</th>
                        <th scope="col" class="nh-p-10 nh-ta-right">Unit Price</th>
                        <th scope="col" class="nh-p-10 nh-ta-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="nh-bb-border">
                        <td style="padding:12px 10px; color:var(--text-primary); font-weight:600">
                            <span id="inv-plan-title">Professional Plan</span>
                            <div class="nh-fs-115 nh-c-muted nh-fw-400" id="inv-plan-sub">Subscription access & posting allocation</div>
                        </td>
                        <td style="padding:12px 10px; text-align:center; color:var(--text-secondary)">1</td>
                        <td style="padding:12px 10px; text-align:right; color:var(--text-primary); font-weight:600" id="inv-orig-price"><?= e(formatCurrency(2999)) ?></td>
                        <td style="padding:12px 10px; text-align:right; color:var(--text-primary); font-weight:700" id="inv-row-total"><?= e(formatCurrency(2999)) ?></td>
                    </tr>
                </tbody>
            </table>
            </div>

            <!-- Net Calculation -->
            <div class="nh-d-flex nh-jc-end nh-mb-24">
                <div class="nh-maxw-260" style="width:100%; font-size:13px; display:flex; flex-direction:column; gap:8px">
                    <div class="nh-d-flex nh-jc-between nh-c-sec">
                        <span>Subtotal:</span>
                        <span id="inv-subtotal" class="nh-c-text nh-fw-600"><?= e(formatCurrency(2999)) ?></span>
                    </div>
                    <div id="inv-discount-row" style="display:none; justify-content:space-between; color:#047857; font-weight:600">
                        <span>Discount Applied:</span>
                        <span id="inv-discount">-<?= e(formatCurrency(0)) ?></span>
                    </div>
                    <div class="nh-d-flex nh-jc-between nh-c-sec">
                        <span>Taxes (Tax-Inclusive):</span>
                        <span id="inv-tax"><?= e(formatCurrency(0)) ?></span>
                    </div>
                    <hr style="border:none; border-top:1px solid var(--border-color); margin:4px 0">
                    <div class="nh-d-flex nh-jc-between nh-fs-16 nh-fw-800">
                        <span class="nh-c-text">Total Paid:</span>
                        <span id="inv-net" class="nh-c-primary"><?= e(formatCurrency(2999)) ?></span>
                    </div>
                </div>
            </div>

            <!-- Footer Notes -->
            <div style="padding-top:16px; border-top:1px dashed var(--border-color); text-align:center; font-size:11.5px; color:var(--text-muted)">
                This is a computer-generated billing receipt and does not require a physical signature. Thank you for choosing <?= e($billSiteName) ?>!
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-24 nh-pt-16 nh-bt-border">
            <button type="button" class="btn btn-outline btn-sm" data-csp-click="closeInvoiceModal">Close</button>
            <button type="button" class="btn btn-primary btn-sm nh-d-iflex nh-ai-center nh-gap-6 nh-fw-700" data-print="1">
                <i class="fas fa-print"></i> Print / Save PDF
            </button>
        </div>

    </div>
</div>

<script nonce="<?= cspNonce() ?>">
var BILL_CURRENCY_SYMBOL = <?= json_encode(function_exists('currencySymbol') ? currencySymbol() : '₹') ?>;
var BILL_CURRENCY_CODE   = <?= json_encode(function_exists('currencyCode') ? currencyCode() : 'INR') ?>;
var BILL_CURRENCY_LOCALE = <?= json_encode(function_exists('currencyLocale') ? currencyLocale() : 'en-IN') ?>;
var BILL_CURRENCY_POS    = <?= json_encode(function_exists('getSetting') ? trim((string)getSetting('currency_position', 'before')) : 'before') ?>;
var BILL_CURRENCY_DEC    = <?= ((function_exists('getSetting') ? trim((string)getSetting('currency_decimals', '2')) : '2') === '0') ? 0 : 2 ?>;
var BILL_CURRENCY_MAP    = <?= json_encode(function_exists('currencyDefaultsMap') ? currencyDefaultsMap() : []) ?>;

function formatBillMoney(val, sym) {
    const num = Number(val || 0);
    const numStr = Math.abs(num).toLocaleString(BILL_CURRENCY_LOCALE, { minimumFractionDigits: BILL_CURRENCY_DEC, maximumFractionDigits: BILL_CURRENCY_DEC });
    let out = sym + numStr;
    if (BILL_CURRENCY_POS === 'before_space') out = sym + ' ' + numStr;
    else if (BILL_CURRENCY_POS === 'after') out = numStr + sym;
    else if (BILL_CURRENCY_POS === 'after_space') out = numStr + ' ' + sym;
    return (num < 0 ? '-' : '') + out;
}

function openInvoiceModal(pay) {
    const modal = document.getElementById('invoiceModal');
    document.getElementById('inv-num').textContent = pay.invoice_number || pay.transaction_id || ('TXN-' + pay.id);
    
    const rowCode = (pay.currency || BILL_CURRENCY_CODE || 'INR').toUpperCase();
    const rowSym  = (BILL_CURRENCY_MAP[rowCode] && BILL_CURRENCY_MAP[rowCode].symbol) ? BILL_CURRENCY_MAP[rowCode].symbol : BILL_CURRENCY_SYMBOL;

    const d = new Date(pay.created_at);
    document.getElementById('inv-date').textContent = 'Date: ' + d.toLocaleDateString(BILL_CURRENCY_LOCALE || 'en-US', { year: 'numeric', month: 'short', day: 'numeric' });
    
    document.getElementById('inv-method').textContent = pay.payment_method || 'Card/UPI';
    document.getElementById('inv-status').textContent = (pay.status || 'paid').replace(/_/g, ' ').toUpperCase();
    const invCurEl = document.getElementById('inv-currency');
    if (invCurEl) invCurEl.textContent = rowCode + ' (' + rowSym + ')';
    
    const planName = pay.plan_name ? (pay.plan_name + ' Plan') : 'Subscription Plan';
    document.getElementById('inv-plan-title').textContent = planName;
    document.getElementById('inv-plan-sub').textContent = (pay.duration_days ? (pay.duration_days + ' Days Access • ') : '') + 'Posting Quota Allocation';
    
    const amt = parseFloat(pay.amount || 0);
    const disc = parseFloat(pay.discount_amount || 0);
    const orig = amt + disc;
    
    const taxPct = <?= json_encode(class_exists('PaymentService') ? (float)\PaymentService::getTaxPercentage() : (float)(function_exists('getSetting') ? getSetting('tax_percentage', '18.00') : 18.0)) ?>;
    const subtotalVal = taxPct > 0 ? Math.round((amt / (1 + taxPct / 100)) * 100) / 100 : amt;
    const taxVal = Math.round((amt - subtotalVal) * 100) / 100;
    document.getElementById('inv-orig-price').textContent = formatBillMoney(orig, rowSym);
    document.getElementById('inv-row-total').textContent = formatBillMoney(orig, rowSym);
    document.getElementById('inv-subtotal').textContent = formatBillMoney(subtotalVal, rowSym);
    document.getElementById('inv-tax').textContent = formatBillMoney(taxVal, rowSym);
    
    const discRow = document.getElementById('inv-discount-row');
    if (disc > 0) {
        discRow.style.display = 'flex';
        document.getElementById('inv-discount').textContent = '-' + formatBillMoney(disc, rowSym);
    } else {
        discRow.style.display = 'none';
    }
    
    document.getElementById('inv-net').textContent = formatBillMoney(amt, rowSym);
    
    modal.style.display = 'flex';
}

function closeInvoiceModal() {
    document.getElementById('invoiceModal').style.display = 'none';
}
function closeInvoiceBackdrop(e) {
    const m = document.getElementById('invoiceModal');
    if (e && m && e.target === m) closeInvoiceModal();
}

// Close modal on Escape
if (!window.__nhBillingEscBound) {
    window.__nhBillingEscBound = true;
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            var invM = document.getElementById('invoiceModal');
            if (invM && invM.style.display === 'flex') closeInvoiceModal();
        }
    });
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        openInvoiceModal: openInvoiceModal,
        closeInvoiceModal: closeInvoiceModal,
        closeInvoiceBackdrop: closeInvoiceBackdrop
    });
}
</script>
