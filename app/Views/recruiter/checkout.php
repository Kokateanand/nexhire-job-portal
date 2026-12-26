<div class="dashboard-header" style="margin-bottom:30px">
    <div>
        <h1 style="font-family:var(--font-heading); font-size:2.2rem; margin-bottom:6px; background:linear-gradient(to right, var(--text-primary), var(--primary)); -webkit-background-clip:text; -webkit-text-fill-color:transparent;">Secure Checkout</h1>
        <p class="nh-c-sec">Complete your payment securely using your preferred gateway.</p>
    </div>
</div>

<?php if (!empty($activePaidSub) && !empty($carryOverDays)): ?>
<div class="glass-card nh-p-16 nh-mb-24" style="border-left:4px solid #f59e0b; background:rgba(245,158,11,0.08)">
    <div class="nh-fw-700 nh-fs-14 nh-c-text nh-mb-4">
        <i class="fas fa-info-circle nh-c-warning nh-mr-6"></i> Active Plan Extension Notice
    </div>
    <p class="nh-m-0 nh-fs-13 nh-c-sec">
        You currently have an active <strong><?= e($activePaidSub['plan_name'] ?? 'paid') ?></strong> subscription with <strong><?= (int)$carryOverDays ?> day(s)</strong> remaining (valid until <?= e(formatDate((string)$activePaidSub['ends_at'])) ?>). Completing this checkout will carry forward those <?= (int)$carryOverDays ?> day(s) and add them to the new plan duration.
    </p>
</div>
<?php endif; ?>

<div class="grid grid-2 gap-4 items-start">
    <!-- LEFT: Order Summary -->
    <div class="glass-card" style="padding:30px; border:1px solid var(--border-color); position:sticky; top:20px">
        <h3 class="nh-ff-heading nh-fs-18 nh-mb-20 nh-c-text nh-bb-border nh-pb-12">
            <i class="fas fa-receipt nh-c-primary nh-mr-8"></i> Order Summary
        </h3>
        
        <div class="nh-p-16 nh-br-12 nh-bg-sec nh-b-border nh-mb-20">
            <div class="nh-fs-11 nh-tt-upper nh-ls-1 nh-c-sec">Selected Plan</div>
            <div class="nh-fs-22 nh-fw-800 nh-c-text nh-mt-6"><?= e($plan['name']) ?> Plan</div>
            <div class="nh-fs-13 nh-c-sec nh-mt-4"><?= (int)$plan['duration_days'] ?> Days Subscription Access</div>
            <?php $curSym = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencySymbol() : (string)getSetting('currency_symbol', '₹'); ?>
            
            <div class="nh-mt-20 nh-d-flex nh-flex-col nh-gap-10 nh-fs-14">
                <div class="nh-d-flex nh-jc-between">
                    <span class="nh-c-sec">Original Price:</span>
                    <span class="nh-fw-600 nh-c-text"><?= e(formatCurrency((float)$plan['price'])) ?></span>
                </div>
                <?php if ($discount > 0): ?>
                <div class="nh-d-flex nh-jc-between nh-c-accent">
                    <span>Discount Applied (<?= e($coupon) ?>):</span>
                    <span>-<?= e(formatCurrency((float)$discount)) ?></span>
                </div>
                <?php endif; ?>
                <hr style="border:none; border-top:1px solid var(--border-color); margin:8px 0">
                <div class="nh-d-flex nh-jc-between nh-fs-18 nh-fw-800">
                    <span class="nh-c-text">Total Due:</span>
                    <span class="nh-c-accent"><?= e(formatCurrency((float)($payableAmount ?? $amount))) ?></span>
                </div>
            </div>
        </div>

        <div class="nh-fs-13 nh-c-sec nh-lh-16">
            <h4 class="nh-c-text nh-fs-14 nh-mb-8">Plan Privileges:</h4>
            <ul class="nh-list-none nh-p-0 nh-m-0 nh-d-flex nh-flex-col nh-gap-6">
                <li><i class="fas fa-check nh-c-accent nh-mr-8"></i> <?= $plan['job_post_limit'] === null ? 'Unlimited' : (int)$plan['job_post_limit'] ?> Job Postings</li>
                <li><i class="fas fa-check nh-c-accent nh-mr-8"></i> <?= $plan['resume_view_limit'] === null ? 'Unlimited' : (int)$plan['resume_view_limit'] ?> Resume Database Access</li>
                <li><i class="fas fa-check nh-c-accent nh-mr-8"></i> Featured Job Credits: <?= (int)$plan['featured_jobs'] ?></li>
                <li><i class="fas fa-check nh-c-accent nh-mr-8"></i> Team Seats Included: <?= (int)($plan['max_team_seats'] ?? 3) ?></li>
            </ul>
        </div>
    </div>

    <!-- RIGHT: Gateway Payment Option -->
    <div class="glass-card" style="padding:30px; border:1.5px solid rgba(108,99,255,0.15); background:linear-gradient(135deg, var(--bg-card), var(--bg-secondary))">
        <h3 class="nh-ff-heading nh-fs-18 nh-mb-20 nh-c-text nh-bb-border nh-pb-12">
            <i class="fas fa-credit-card nh-c-primary nh-mr-8"></i> Payment Method
        </h3>

        <?php
        $confirmAction = url('/recruiter/checkout/confirm');
        $reloadBaseUrl = url('/recruiter/checkout');
        $descriptionLabel = ($plan['name'] ?? 'Subscription') . ' Plan Subscription';
        $payableAmount = (float)($payableAmount ?? $amount);
        $hiddenInputs = ['idempotency_key' => $idempotencyKey];
        $allowDevSandbox = false;
        $cancelReturnUrl = url('/recruiter/plans');
        include VIEWS_PATH . '/shared/checkout_gateway_panel.php';
        ?>

        <div class="nh-mt-24 nh-ta-center nh-fs-12 nh-c-muted">
            <i class="fas fa-lock nh-mr-4"></i> SSL Secure 256-bit encrypted connection.
        </div>
        <div class="nh-mt-16 nh-ta-center">
            <form method="POST" action="<?= url('/recruiter/checkout/cancel') ?>" class="nh-d-inline" data-confirm="Cancel this checkout session and return to pricing plans?" data-confirm-type="warning" data-confirm-title="Cancel Checkout" data-confirm-text="Cancel Checkout">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost btn-sm nh-c-muted">
                    <i class="fas fa-times"></i> Cancel Checkout &amp; Return to Plans
                </button>
            </form>
        </div>
    </div>
</div>
