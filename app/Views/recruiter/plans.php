<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12" style="margin-bottom:30px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">Pricing Plans</h1>
        <p class="nh-c-sec">Choose a plan that matches your organization hiring scale.</p>
    </div>
    <form method="POST" action="<?= e(url('/recruiter/billing/verify-payment')) ?>" class="nh-m-0">
        <?= csrf_field() ?>
        <input type="hidden" name="return_to" value="plans">
        <button type="submit" class="btn btn-outline btn-sm">
            <i class="fas fa-sync-alt"></i> I paid but my plan is not active
        </button>
    </form>
</div>

<?php if ($activeSub): 
    $purchaseAgeDays = (time() - strtotime($activeSub['starts_at'] ?? 'now')) / 86400;
    $isRefundEligible = ($purchaseAgeDays <= 14) && 
                        (($activeSub['jobs_posted'] ?? 0) <= 2) && 
                        (($activeSub['resumes_viewed'] ?? 0) <= 5) && 
                        (($activeSub['price'] ?? 0) > 0) &&
                        (($activeSub['is_trial'] ?? 0) == 0);
?>
<div class="glass-card" style="padding: 22px 26px; border-left: 4px solid #059669; margin-bottom: 32px; background: rgba(0, 217, 165, 0.05); border-radius: 16px; border-top: 1px solid var(--border-color); border-right: 1px solid var(--border-color); border-bottom: 1px solid var(--border-color);">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16">
        <div>
            <h4 style="color: var(--text-primary); margin: 0 0 6px; font-size: 1.15rem; font-family: var(--font-heading); display: flex; align-items: center; gap: 8px;">
                Active Plan: <span class="nh-c-emerald nh-fw-800"><?= e($activeSub['name'] ?? ($quota['plan_name'] ?? 'Active')) ?> Plan</span>
            </h4>
            <p style="font-size: 13.5px; color: var(--text-secondary); margin: 0 0 10px;">
                Your subscription is active and valid until <strong><?= e(formatDate((string)$activeSub['ends_at'])) ?></strong>.
                <?php if (!$activeSub['auto_renew']): ?>
                    <span class="nh-c-warning nh-fw-600">(Will expire, auto-renew is disabled)</span>
                <?php endif; ?>
            </p>
            <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
                <!-- Auto-renew button -->
                <form action="<?= url('/recruiter/plans/toggle-autorenew') ?>" method="POST" class="nh-m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm <?= $activeSub['auto_renew'] ? 'btn-outline' : 'btn-primary' ?> nh-fs-12 nh-p-6-14 nh-fw-700 nh-br-20">
                        <i class="fas <?= $activeSub['auto_renew'] ? 'fa-toggle-on' : 'fa-toggle-off' ?> nh-mr-4"></i>
                        Auto-Renew: <?= $activeSub['auto_renew'] ? 'Enabled' : 'Disabled' ?>
                    </button>
                </form>
                
                <!-- Cancel button -->
                <button type="button" class="btn btn-sm btn-outline" data-csp-click="openCancelModal" data-csp-arg0="<?= $isRefundEligible ? 'true' : 'false' ?>" data-csp-arg0-type="bool" style="font-size: 12px; padding: 6px 14px; border-color: #b91c1c; color: #b91c1c; font-weight: 700; border-radius: 20px;">
                    <i class="fas fa-times-circle nh-mr-4"></i> Cancel Subscription
                </button>
            </div>
        </div>
        <div>
            <span class="badge" style="font-size: 12.5px; padding: 7px 16px; background: rgba(4,120,87,0.12); border-radius: 30px; color: #065f46; font-weight: 700; border: 1px solid rgba(4, 120, 87, 0.3); display: inline-flex; align-items: center; gap: 6px;">
                <i class="fas fa-check-circle"></i> Status: <?= $activeSub['status'] === 'active' ? 'Active' : e(ucfirst($activeSub['status'])) ?>
            </span>
        </div>
    </div>
</div>
<?php else: ?>
<div class="glass-card" style="padding: 22px 26px; border-left: 4px solid var(--warning); margin-bottom: 32px; background: rgba(226, 138, 0, 0.05); border-radius: 16px; border-top: 1px solid var(--border-color); border-right: 1px solid var(--border-color); border-bottom: 1px solid var(--border-color);">
    <h4 style="color: var(--text-primary); margin: 0 0 4px; font-size: 1.15rem; font-family: var(--font-heading)">No Active Subscription</h4>
    <p class="nh-fs-135 nh-c-sec nh-m-0">You are currently on the <strong>Free Starter tier</strong>. Upgrade or start a 14-day Free Trial to unlock higher job quotas and candidate resume database search.</p>
</div>
<?php endif; ?>

<!-- Responsive Pricing Cards Grid -->
<div class="pricing-cards-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: 24px; align-items: stretch; margin-bottom: 40px;">
    <?php foreach ($plans as $plan): 
        $isCurrent = $activeSub && $activeSub['plan_id'] == $plan['id'];
        $popular = !empty($plan['is_popular']);
    ?>
        <div class="pricing-plan-card <?= $popular ? 'popular' : '' ?> <?= $isCurrent ? 'current' : '' ?>" style="display: flex !important; flex-direction: column !important; justify-content: space-between !important; height: 100% !important; border-radius: 20px; padding: 32px 26px; position: relative; background: var(--bg-card); border: <?= $popular ? '2px solid var(--primary)' : ($isCurrent ? '2px solid #047857' : '1px solid var(--border-color)') ?>; box-shadow: <?= $popular ? '0 12px 36px rgba(108, 99, 255, 0.18)' : '0 4px 20px rgba(0, 0, 0, 0.04)' ?>; transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);">
            
            <?php if ($popular): ?>
                <div style="position: absolute; top: -14px; left: 50%; transform: translateX(-50%); font-size: 11px; text-transform: uppercase; font-weight: 800; background: linear-gradient(135deg, var(--primary), #8B5CF6); color: #ffffff; padding: 5px 16px; border-radius: 30px; letter-spacing: 1px; box-shadow: 0 4px 12px rgba(108, 99, 255, 0.35); white-space: nowrap; z-index: 2;">
                    <i class="fas fa-crown nh-mr-4 nh-fs-10"></i> Most Popular
                </div>
            <?php elseif ($isCurrent): ?>
                <div style="position: absolute; top: -14px; left: 50%; transform: translateX(-50%); font-size: 11px; text-transform: uppercase; font-weight: 800; background: #047857; color: #ffffff; padding: 5px 16px; border-radius: 30px; letter-spacing: 1px; box-shadow: 0 4px 12px rgba(4, 120, 87, 0.35); white-space: nowrap; z-index: 2;">
                    <i class="fas fa-check-circle nh-mr-4 nh-fs-10"></i> Current Active
                </div>
            <?php endif; ?>

            <!-- Card Top Details -->
            <div class="nh-w-100">
                <!-- Plan Header -->
                <div class="nh-mb-16">
                    <h3 style="font-family: var(--font-heading); font-size: 1.45rem; font-weight: 700; color: var(--text-primary); margin: 0 0 6px;">
                        <?= e($plan['name']) ?>
                    </h3>
                    <p style="color: var(--text-secondary); font-size: 13.5px; margin: 0; min-height: 38px; line-height: 1.45;">
                        <?= e($plan['description']) ?>
                    </p>
                </div>

                <?php $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹'; ?>
                <!-- Price Block -->
                <div style="margin: 20px 0; padding: 14px 18px; border-radius: 14px; background: rgba(108, 99, 255, 0.04); border: 1px solid rgba(108, 99, 255, 0.1); display: flex; align-items: baseline; justify-content: flex-start; flex-wrap: wrap; gap: 6px;">
                    <span style="font-family: var(--font-heading); font-size: 2.2rem; font-weight: 800; color: var(--text-primary); line-height: 1;">
                        <?= e(formatCurrency((float)($plan['price'] ?? 0), 0)) ?>
                    </span>
                    <span class="nh-c-muted nh-fs-135 nh-fw-500">
                        / <?= (int)$plan['duration_days'] ?> days
                    </span>
                </div>

                <hr style="border: none; border-top: 1px solid var(--border-color); margin: 20px 0;">

                <!-- Features List -->
                <ul style="list-style: none; padding: 0; margin: 0 0 28px; display: flex; flex-direction: column; gap: 12px; font-size: 13.5px; color: var(--text-primary);">
                    <li class="nh-d-flex nh-ai-center nh-gap-10">
                        <div style="width: 22px; height: 22px; border-radius: 50%; background: rgba(0, 217, 165, 0.12); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 11px; flex-shrink: 0;">
                            <i class="fas fa-check"></i>
                        </div>
                        <span><strong><?= $plan['job_post_limit'] === null ? 'Unlimited' : (int)$plan['job_post_limit'] ?></strong> Job Postings</span>
                    </li>
                    <li class="nh-d-flex nh-ai-center nh-gap-10">
                        <div style="width: 22px; height: 22px; border-radius: 50%; background: rgba(0, 217, 165, 0.12); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 11px; flex-shrink: 0;">
                            <i class="fas fa-check"></i>
                        </div>
                        <span><strong><?= $plan['resume_view_limit'] === null ? 'Unlimited' : (int)$plan['resume_view_limit'] ?></strong> Resume Views</span>
                    </li>
                    <?php if (!empty($plan['featured_jobs'])): ?>
                    <li class="nh-d-flex nh-ai-center nh-gap-10">
                        <div style="width: 22px; height: 22px; border-radius: 50%; background: rgba(0, 217, 165, 0.12); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 11px; flex-shrink: 0;">
                            <i class="fas fa-check"></i>
                        </div>
                        <span>Featured Job Credits: <strong><?= (int)$plan['featured_jobs'] ?></strong></span>
                    </li>
                    <?php endif; ?>
                    <?php if (!empty($plan['urgent_jobs'])): ?>
                    <li class="nh-d-flex nh-ai-center nh-gap-10">
                        <div style="width: 22px; height: 22px; border-radius: 50%; background: rgba(0, 217, 165, 0.12); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 11px; flex-shrink: 0;">
                            <i class="fas fa-check"></i>
                        </div>
                        <span>Urgent Job Tags: <strong><?= (int)$plan['urgent_jobs'] ?></strong></span>
                    </li>
                    <?php endif; ?>
                    <?php 
                        $customFeatures = [];
                        if (!empty($plan['features'])) {
                            $decoded = json_decode($plan['features'], true);
                            if (is_array($decoded) && !empty($decoded)) {
                                // Deduplicate features already rendered from structured columns (BUG-A17-12)
                                $seenLower = [
                                    strtolower(($plan['job_post_limit'] === null ? 'unlimited' : (int)$plan['job_post_limit']) . ' job postings'),
                                    strtolower(($plan['resume_view_limit'] === null ? 'unlimited' : (int)$plan['resume_view_limit']) . ' resume views'),
                                ];
                                if (!empty($plan['featured_jobs'])) {
                                    $seenLower[] = strtolower('featured job credits: ' . (int)$plan['featured_jobs']);
                                }
                                if (!empty($plan['urgent_jobs'])) {
                                    $seenLower[] = strtolower('urgent job tags: ' . (int)$plan['urgent_jobs']);
                                }
                                foreach ($decoded as $df) {
                                    $dfTrim = trim((string)$df);
                                    $dfLow = strtolower($dfTrim);
                                    if ($dfTrim === '' || in_array($dfLow, $seenLower, true)) {
                                        continue;
                                    }
                                    $seenLower[] = $dfLow;
                                    $customFeatures[] = $dfTrim;
                                }
                            }
                        }
                    ?>
                    <?php if (!empty($customFeatures)): ?>
                        <?php foreach ($customFeatures as $feat): ?>
                            <li class="nh-d-flex nh-ai-center nh-gap-10">
                                <div style="width: 22px; height: 22px; border-radius: 50%; background: rgba(0, 217, 165, 0.12); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 11px; flex-shrink: 0;">
                                    <i class="fas fa-check"></i>
                                </div>
                                <span><?= e($feat) ?></span>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li class="nh-d-flex nh-ai-center nh-gap-10">
                            <div style="width: 22px; height: 22px; border-radius: 50%; background: rgba(0, 217, 165, 0.12); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 11px; flex-shrink: 0;">
                                <i class="fas fa-check"></i>
                            </div>
                            <span>Dedicated Recruiter Priority Support</span>
                        </li>
                        <li class="nh-d-flex nh-ai-center nh-gap-10">
                            <div style="width: 22px; height: 22px; border-radius: 50%; background: rgba(0, 217, 165, 0.12); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 11px; flex-shrink: 0;">
                                <i class="fas fa-check"></i>
                            </div>
                            <span>Instant Candidate Matching Alerts</span>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- Action Button (Pinned to Card Bottom) -->
            <div style="margin-top: auto; padding-top: 10px; width: 100%;">
                <?php if ($isCurrent): ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-8 nh-w-100">
                        <div class="btn btn-secondary btn-block" style="width: 100%; padding: 10px 13px; font-weight: 700; border-radius: 12px; display: flex; align-items: center; justify-content: center; gap: 8px; opacity: 0.9; background: var(--bg-secondary); color: var(--text-primary); border: 1px solid var(--border-color);">
                            <i class="fas fa-check-circle nh-c-emerald"></i> Current Active Plan
                        </div>
                        <?php if ($plan['price'] > 0): ?>
                            <button type="button" class="btn btn-outline btn-block" data-csp-click="openCheckoutModal" data-csp-arg0="<?= (int)$plan['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($plan['name']) ?>" data-csp-arg2="<?= (float)$plan['price'] ?>" data-csp-arg2-type="number" style="width: 100%; padding: 10px 13px; font-weight: 700; font-size: 13px; border-radius: 12px; display: flex; align-items: center; justify-content: center; gap: 8px;">
                                <i class="fas fa-calendar-plus"></i> Extend / Repurchase (Carries Remaining Days)
                            </button>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-10 nh-w-100">
                        <?php if ($plan['price'] > 0): ?>
                            <button type="button" class="btn <?= $popular ? 'btn-primary' : 'btn-outline' ?> btn-block" data-csp-click="openCheckoutModal" data-csp-arg0="<?= (int)$plan['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($plan['name']) ?>" data-csp-arg2="<?= (float)$plan['price'] ?>" data-csp-arg2-type="number" style="width: 100%; padding: 13px; font-weight: 700; font-size: 14.5px; border-radius: 12px; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: <?= $popular ? '0 4px 20px rgba(108, 99, 255, 0.35)' : 'none' ?>;">
                                <i class="fas fa-shopping-cart"></i> Buy <?= e($plan['name']) ?>
                            </button>
                            
                            <?php if (!$hasUsedTrial && empty($activeSub)): ?>
                                <form action="<?= url('/recruiter/plans/trial') ?>" method="POST" data-confirm="Would you like to start a 14-day Free Trial of the <?= e($plan['name']) ?> plan?" class="nh-m-0 nh-w-100">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="plan_id" value="<?= (int)$plan['id'] ?>">
                                    <button type="submit" class="btn btn-ghost btn-block" style="width: 100%; font-size: 12.5px; font-weight: 600; color: #047857; padding: 6px 0; display: flex; align-items: center; justify-content: center; gap: 6px;">
                                        <i class="fas fa-gift"></i> Start 14-Day Free Trial
                                    </button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php
                            $freeConfirmAttr = '';
                            if (!empty($activeSub) && empty($activeSub['is_trial']) && !empty($remainingDays)) {
                                $freeConfirmMsg = 'You currently have an active ' . ($activeSub['name'] ?? 'paid') . ' plan with ' . (int)$remainingDays . ' day(s) remaining. Remaining days will carry forward, but plan limits will switch to ' . $plan['name'] . '. Continue?';
                                $freeConfirmAttr = ' data-confirm="' . e($freeConfirmMsg) . '"';
                            }
                            ?>
                            <form action="<?= url('/recruiter/plans/subscribe') ?>" method="POST"<?= $freeConfirmAttr ?> class="nh-m-0 nh-w-100">
                                <?= csrf_field() ?>
                                <input type="hidden" name="plan_id" value="<?= (int)$plan['id'] ?>">
                                <?php if (!empty($activeSub) && empty($activeSub['is_trial']) && !empty($remainingDays)): ?>
                                    <input type="hidden" name="require_active_confirm" value="1">
                                    <input type="hidden" name="confirm_repurchase" value="1">
                                <?php endif; ?>
                                <button type="submit" class="btn btn-outline btn-block" style="width: 100%; padding: 13px; font-weight: 700; font-size: 14.5px; border-radius: 12px; display: flex; align-items: center; justify-content: center; gap: 8px;">
                                    <i class="fas fa-user-plus"></i> Select Free Plan
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- CHECKOUT MODAL -->
<div id="checkoutModal" class="checkout-modal" role="dialog" aria-modal="true" aria-labelledby="checkoutModalHeading" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; z-index:2010; align-items:center; justify-content:center">
    <div class="checkout-modal-overlay" data-csp-click="closeCheckoutModal" style="position:absolute; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.65); backdrop-filter:blur(4px)"></div>
    <div class="checkout-modal-container glass-card nh-modal-panel nh-mw-480" style="position:relative; padding:30px; border:1px solid rgba(108,99,255,0.25); background:linear-gradient(135deg, var(--bg-card), var(--bg-secondary)); border-radius:24px; box-shadow:0 24px 80px rgba(0,0,0,0.4)">
        
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20">
            <h3 id="checkoutModalHeading" class="nh-ff-heading nh-fs-18 nh-m-0"><i class="fas fa-shopping-bag nh-c-primary nh-mr-8"></i> Plan Checkout</h3>
            <button type="button" data-csp-click="closeCheckoutModal" class="nh-modal-close-44" style="background:none; border:none; color:var(--text-muted); font-size:24px; cursor:pointer; outline:none;" aria-label="Close">&times;</button>
        </div>
        
        <div class="nh-mb-20 nh-p-16 nh-br-12 nh-bg-sec nh-b-border">
            <div class="nh-fs-12 nh-tt-upper nh-ls-1 nh-c-sec">Selected Plan</div>
            <div id="checkout-plan-name" class="nh-fs-18 nh-fw-700 nh-c-text nh-mt-4">-</div>
            <div class="nh-d-flex nh-jc-between nh-mt-14 nh-fs-14">
                <span class="nh-c-sec">Original Price:</span>
                <span id="checkout-original-price" class="nh-fw-700 nh-c-text"><?= e(formatCurrency(0)) ?></span>
            </div>
            <div id="checkout-discount-row" style="display:none; justify-content:space-between; margin-top:8px; font-size:14px; color:#047857; font-weight:600">
                <span>Discount Applied:</span>
                <span id="checkout-discount-val">-<?= e(formatCurrency(0)) ?></span>
            </div>
            <hr style="border:none; border-top:1px solid var(--border-color); margin:12px 0">
            <div class="nh-d-flex nh-jc-between nh-fs-16 nh-fw-700">
                <span class="nh-c-text">Total Due:</span>
                <span id="checkout-total-price" style="color:#047857"><?= e(formatCurrency(0)) ?></span>
            </div>
        </div>
        
        <!-- Promo code entry -->
        <div class="form-group nh-mb-24">
            <label for="checkout-coupon-input" class="form-label nh-fs-12 nh-fw-600">Promo / Coupon Code</label>
            <div class="nh-d-flex nh-gap-8 nh-mt-6">
                <input type="text" id="checkout-coupon-input" class="form-control nh-tt-upper nh-flex-1" placeholder="e.g. LAUNCH50">
                <button type="button" class="btn btn-outline" data-csp-click="applyCoupon" style="padding:0 16px"><i class="fas fa-tag"></i> Apply</button>
            </div>
            <div id="checkout-coupon-status" style="font-size:12px; margin-top:6px; display:none"></div>
        </div>
        
        <form action="<?= url('/recruiter/plans/subscribe') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="plan_id" id="checkout-plan-id">
            <input type="hidden" name="coupon_code" id="checkout-coupon-hidden">
            <?php if (!empty($activeSub) && empty($activeSub['is_trial']) && !empty($remainingDays)): ?>
                <input type="hidden" name="require_active_confirm" value="1">
                <div class="nh-p-12 nh-br-10 nh-mb-16" style="background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.3); font-size:12.5px; color:var(--text-primary)">
                    <div class="nh-fw-700 nh-mb-4"><i class="fas fa-exclamation-triangle nh-c-warning nh-mr-4"></i> You Already Have an Active Plan</div>
                    <p class="nh-m-0 nh-mb-8 nh-c-sec">
                        Your current <strong><?= e($activeSub['name'] ?? ($quota['plan_name'] ?? 'paid')) ?></strong> plan still has <strong><?= (int)$remainingDays ?> day(s)</strong> left. Extending now will add your remaining <?= (int)$remainingDays ?> day(s) onto this new plan period.
                    </p>
                    <label for="confirm-repurchase-checkbox" class="nh-d-flex nh-ai-center nh-gap-8 nh-fw-600" style="cursor:pointer">
                        <input type="checkbox" id="confirm-repurchase-checkbox" name="confirm_repurchase" value="1" required>
                        <span>I understand and want to extend/change my active plan</span>
                    </label>
                </div>
            <?php endif; ?>
            
            <button type="submit" class="btn btn-primary btn-block nh-p-12 nh-br-12 nh-fw-600">
                <i class="fas fa-lock"></i> Proceed to Secure Checkout
            </button>
        </form>
    </div>
</div>


<script nonce="<?= cspNonce() ?>">
var PLAN_CURRENCY_SYMBOL = <?= json_encode(function_exists('currencySymbol') ? currencySymbol() : '₹') ?>;
var PLAN_CURRENCY_LOCALE = <?= json_encode(function_exists('currencyLocale') ? currencyLocale() : 'en-IN') ?>;
var PLAN_CURRENCY_POS    = <?= json_encode(function_exists('getSetting') ? trim((string)getSetting('currency_position', 'before')) : 'before') ?>;
var PLAN_CURRENCY_DEC    = <?= ((function_exists('getSetting') ? trim((string)getSetting('currency_decimals', '2')) : '2') === '0') ? 0 : 2 ?>;
var currentPlanPrice = 0;

function formatPlanCurrency(val) {
    const num = Number(val || 0);
    const numStr = Math.abs(num).toLocaleString(PLAN_CURRENCY_LOCALE || 'en-IN', {
        minimumFractionDigits: PLAN_CURRENCY_DEC,
        maximumFractionDigits: PLAN_CURRENCY_DEC
    });
    let out = PLAN_CURRENCY_SYMBOL + numStr;
    if (PLAN_CURRENCY_POS === 'before_space') out = PLAN_CURRENCY_SYMBOL + ' ' + numStr;
    else if (PLAN_CURRENCY_POS === 'after') out = numStr + PLAN_CURRENCY_SYMBOL;
    else if (PLAN_CURRENCY_POS === 'after_space') out = numStr + ' ' + PLAN_CURRENCY_SYMBOL;
    return (num < 0 ? '-' : '') + out;
}

function openCheckoutModal(planId, planName, planPrice) {
    document.getElementById('checkout-plan-id').value = planId;
    document.getElementById('checkout-plan-name').textContent = planName;
    document.getElementById('checkout-original-price').textContent = formatPlanCurrency(planPrice);
    document.getElementById('checkout-total-price').textContent = formatPlanCurrency(planPrice);
    
    currentPlanPrice = planPrice;
    
    // Clear coupons inputs
    document.getElementById('checkout-coupon-input').value = '';
    document.getElementById('checkout-coupon-hidden').value = '';
    document.getElementById('checkout-discount-row').style.display = 'none';
    document.getElementById('checkout-coupon-status').style.display = 'none';
    const repCb = document.getElementById('confirm-repurchase-checkbox');
    if (repCb) repCb.checked = false;
    
    document.getElementById('checkoutModal').classList.add('active');
}

function closeCheckoutModal() {
    document.getElementById('checkoutModal').classList.remove('active');
}

function applyCoupon() {
    const code = document.getElementById('checkout-coupon-input').value.trim().toUpperCase();
    const planId = document.getElementById('checkout-plan-id').value;
    const statusEl = document.getElementById('checkout-coupon-status');
    
    if (!code) {
        statusEl.textContent = 'Please enter a coupon code.';
        statusEl.style.color = '#b91c1c';
        statusEl.style.display = 'block';
        return;
    }
    
    statusEl.textContent = 'Verifying coupon...';
    statusEl.style.color = 'var(--text-secondary)';
    statusEl.style.display = 'block';
    const liveCsrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '<?= csrf_token() ?>';
    
    // Call AJAX endpoint
    fetch('<?= url("/api/v1/coupons/validate") ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-CSRF-TOKEN': liveCsrf
        },
        body: 'code=' + encodeURIComponent(code) + '&plan_id=' + encodeURIComponent(planId)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            statusEl.textContent = 'Coupon applied successfully! ' + data.discount_percent + '% discount.';
            statusEl.style.color = '#047857';
            
            // Calculate final price
            const discount = (currentPlanPrice * parseFloat(data.discount_percent)) / 100;
            const finalPrice = Math.max(0.00, currentPlanPrice - discount);
            
            document.getElementById('checkout-discount-row').style.display = 'flex';
            document.getElementById('checkout-discount-val').textContent = '-' + formatPlanCurrency(discount);
            document.getElementById('checkout-total-price').textContent = formatPlanCurrency(finalPrice);
            
            // Set hidden field
            document.getElementById('checkout-coupon-hidden').value = data.code;
        } else {
            statusEl.textContent = data.error || 'Failed to apply coupon.';
            statusEl.style.color = '#b91c1c';
            
            // Reset totals
            document.getElementById('checkout-discount-row').style.display = 'none';
            document.getElementById('checkout-total-price').textContent = formatPlanCurrency(currentPlanPrice);
            document.getElementById('checkout-coupon-hidden').value = '';
        }
    })
    .catch(error => {
        statusEl.textContent = 'Failed to communicate with coupon system. Please try again.';
        statusEl.style.color = '#b91c1c';
    });
}

function openCancelModal(isRefundEligible) {
    const modal = document.getElementById('cancelModal');
    modal.style.display = 'flex';
    
    const refundBlock = document.getElementById('refund_options_block');
    const noRefundNotice = document.getElementById('no_refund_notice');
    const eligibleRadios = refundBlock ? refundBlock.querySelectorAll('input[name="request_refund"]') : [];
    const noRefundHidden = noRefundNotice ? noRefundNotice.querySelectorAll('input[name="request_refund"]') : [];
    
    if (isRefundEligible) {
        refundBlock.style.display = 'block';
        noRefundNotice.style.display = 'none';
        eligibleRadios.forEach(function (el) { el.disabled = false; });
        noRefundHidden.forEach(function (el) { el.disabled = true; });
    } else {
        refundBlock.style.display = 'none';
        noRefundNotice.style.display = 'block';
        eligibleRadios.forEach(function (el) { el.disabled = true; });
        noRefundHidden.forEach(function (el) { el.disabled = false; });
    }
}

function closeCancelModal() {
    document.getElementById('cancelModal').style.display = 'none';
}

if (!window.__nhPlansEscBound) {
    window.__nhPlansEscBound = true;
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            var co = document.getElementById('checkoutModal');
            if (co && co.classList.contains('active')) closeCheckoutModal();
            var ca = document.getElementById('cancelModal');
            if (ca && ca.style.display === 'flex') closeCancelModal();
        }
    });
}

function toggleCancelOtherField() {
    const reasonSelect = document.getElementById('cancel_reason');
    const otherField = document.getElementById('cancel_other_field');
    
    if (reasonSelect.value === 'Other') {
        otherField.style.display = 'block';
    } else {
        otherField.style.display = 'none';
    }
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        openCheckoutModal: openCheckoutModal,
        closeCheckoutModal: closeCheckoutModal,
        applyCoupon: applyCoupon,
        openCancelModal: openCancelModal,
        closeCancelModal: closeCancelModal,
        toggleCancelOtherField: toggleCancelOtherField
    });
}
</script>

<!-- CANCELLATION SURVEY & REFUND POLICY MODAL -->
<div id="cancelModal" class="checkout-modal" role="dialog" aria-modal="true" aria-labelledby="cancelModalHeading" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; z-index:2010; align-items:center; justify-content:center">
    <div class="checkout-modal-overlay" data-csp-click="closeCancelModal" style="position:absolute; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.65); backdrop-filter:blur(4px)"></div>
    <div class="checkout-modal-container glass-card nh-modal-panel nh-mw-480" style="position:relative; padding:30px; border:1px solid rgba(220,53,69,0.25); background:linear-gradient(135deg, var(--bg-card), var(--bg-secondary)); border-radius:24px; box-shadow:0 24px 80px rgba(0,0,0,0.4)">
        
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20">
            <h3 id="cancelModalHeading" class="nh-ff-heading nh-fs-18 nh-m-0 nh-c-red"><i class="fas fa-times-circle nh-c-red nh-mr-8"></i> Cancel Subscription</h3>
            <button type="button" data-csp-click="closeCancelModal" class="nh-modal-close-44" style="background:none; border:none; color:var(--text-muted); font-size:24px; cursor:pointer; outline:none;" aria-label="Close">&times;</button>
        </div>
        
        <form action="<?= url('/recruiter/plans/cancel') ?>" method="POST" id="cancel-form">
            <?= csrf_field() ?>
            
            <!-- Survey Question -->
            <div class="nh-mb-20">
                <label class="nh-d-block nh-fs-13 nh-fw-700 nh-c-sec nh-mb-8">Why are you canceling your subscription?</label>
                <select name="cancel_reason" id="cancel_reason" data-csp-change="toggleCancelOtherField" required style="width:100%; padding:12px; border-radius:10px; border:1px solid var(--border-color); background:var(--bg-input); color:var(--text-primary); outline:none">
                    <option value="" disabled selected>Select a reason...</option>
                    <option value="Found another job portal">Found another job portal</option>
                    <option value="Missing features">Missing features</option>
                    <option value="Pricing is too high">Pricing is too high</option>
                    <option value="Accidental purchase">Accidental purchase</option>
                    <option value="No longer need hiring tools">No longer need hiring tools</option>
                    <option value="Other">Other (Please specify)</option>
                </select>
            </div>
            
            <div id="cancel_other_field" style="margin-bottom:20px; display:none">
                <label class="nh-d-block nh-fs-12 nh-c-sec nh-mb-6">Please specify:</label>
                <input type="text" name="other_reason" style="width:100%; padding:12px; border-radius:10px; border:1px solid var(--border-color); background:var(--bg-input); color:var(--text-primary); outline:none" placeholder="Enter reason details...">
            </div>
            
            <!-- Refund Options Block -->
            <div id="refund_options_block" style="margin-bottom:25px; padding:16px; border-radius:12px; background:rgba(0, 217, 165, 0.05); border:1px solid rgba(0, 217, 165, 0.15)">
                <div class="nh-fs-13 nh-fw-700 nh-mb-8 nh-d-flex nh-ai-center nh-gap-6" style="color:#047857">
                    <i class="fas fa-gift"></i> Good News: You are eligible for a refund!
                </div>
                <p class="nh-fs-12 nh-c-sec nh-mb-12">Your purchase meets the refund eligibility rules (within 14 days and low portal usage).</p>
                
                <div class="nh-d-flex nh-flex-col nh-gap-10">
                    <label class="nh-d-flex nh-ai-start nh-gap-8 nh-fs-12 nh-c-text nh-cur-pointer">
                        <input type="radio" name="request_refund" value="0" checked class="nh-mt-2">
                        <div>
                            <strong>Standard Cancellation</strong>
                            <div class="nh-fs-11 nh-c-muted">Keep premium access until the end of your billing cycle. No refund.</div>
                        </div>
                    </label>
                    <label class="nh-d-flex nh-ai-start nh-gap-8 nh-fs-12 nh-c-text nh-cur-pointer">
                        <input type="radio" name="request_refund" value="1" class="nh-mt-2">
                        <div>
                            <strong>Immediate Cancel & Refund Request</strong>
                            <div class="nh-fs-11 nh-c-muted">Cancel subscription immediately and log request for a full refund.</div>
                        </div>
                    </label>
                </div>
            </div>
            
            <div id="no_refund_notice" style="margin-bottom:25px; padding:16px; border-radius:12px; background:rgba(226, 138, 0, 0.05); border:1px solid rgba(226, 138, 0, 0.15); display:none">
                <div class="nh-fs-13 nh-fw-700 nh-c-warning nh-mb-4 nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fas fa-info-circle"></i> Cancellation Terms
                </div>
                <p class="nh-fs-12 nh-c-sec nh-m-0">Standard Cancellation applies. Your subscription will remain active until the end of the billing period and will not be auto-renewed.</p>
                <input type="hidden" name="request_refund" value="0">
            </div>
            
            <div class="nh-d-flex nh-gap-12">
                <button type="button" class="btn btn-outline flex-1" data-csp-click="closeCancelModal">Keep Plan</button>
                <button type="submit" class="btn btn-primary flex-1" style="background:var(--danger); border-color:var(--danger); color:#fff">Confirm Cancel</button>
            </div>
        </form>
    </div>
</div>
