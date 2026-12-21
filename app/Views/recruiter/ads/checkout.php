<div class="dashboard-container dashboard-container--narrow">

    <!-- Breadcrumb & Header -->
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-24">
        <div>
            <a href="<?= url('/recruiter/ads') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-d-iflex nh-ai-center nh-gap-6 nh-mb-8">
                <i class="fas fa-arrow-left"></i> Back to Promotions
            </a>
            <h1 style="font-size: 26px; font-weight: 800; color: var(--text-primary); margin: 0;">
                Secure Checkout & Payment
            </h1>
            <p style="color: var(--text-secondary); margin: 4px 0 0 0; font-size: 14px;">
                Reference: <code style="font-weight: 700; color: var(--primary); background: rgba(99,102,241,0.08); padding: 2px 8px; border-radius: 6px;"><?= e($booking['booking_reference']) ?></code>
            </p>
        </div>

        <!-- 15-Minute Soft-Hold Countdown Timer -->
        <div id="holdTimerBadge" style="background: linear-gradient(135deg, rgba(239,68,68,0.1), rgba(245,158,11,0.1)); border: 1px solid rgba(239,68,68,0.25); border-radius: 12px; padding: 10px 18px; display: flex; align-items: center; gap: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
            <i class="fas fa-stopwatch" style="color: #ef4444; font-size: 20px; animation: pulse 1.5s infinite;"></i>
            <div>
                <div class="nh-fs-11 nh-fw-700 nh-tt-upper nh-ls-05 nh-c-red">Hold Expires In</div>
                <div id="countdownDisplay" style="font-size: 20px; font-weight: 800; font-family: monospace; color: #b91c1c;">--:--</div>
            </div>
        </div>
    </div>

    <?php if ($secondsRemaining <= 0): ?>
        <div style="background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.3); border-radius: 16px; padding: 28px; text-align: center; margin-bottom: 24px;">
            <i class="fas fa-clock" style="font-size: 40px; color: #ef4444; margin-bottom: 12px; display: block;"></i>
            <h3 style="font-size: 18px; font-weight: 700; color: #b91c1c; margin-bottom: 8px;">Your 15-Minute Soft Hold Has Expired</h3>
            <p class="nh-maxw-500" style="color: var(--text-secondary); margin: 0 auto 16px auto; font-size: 14px">
                The inventory reservation for this promotion slot has been released back to the marketplace pool. Please configure your promotion dates again.
            </p>
            <a href="<?= e(url('/recruiter/ads/promote?job_id=' . (int)$booking['promoted_id'])) ?>" class="btn btn-primary">
                <i class="fas fa-redo"></i> Select New Dates
            </a>
        </div>
    <?php else: ?>

    
    <div class="ads-checkout-grid">
        
        <!-- Left Column: Booking Details & Payment Options -->
        <div>
            <!-- Order Summary Card -->
            <div class="card" style="border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 24px; margin-bottom: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-bb-border nh-pb-16 nh-mb-16">
                    <h3 class="nh-fs-16 nh-fw-700 nh-m-0 nh-d-flex nh-ai-center nh-gap-8">
                        <i class="fas fa-bullhorn nh-c-primary"></i> Promotion Details
                    </h3>
                    <span class="badge" style="background: rgba(16,185,129,0.12); color: #047857; font-weight: 700; border-radius: 6px; padding: 4px 10px; font-size: 12px;">
                        Reserved
                    </span>
                </div>

                <div class="nh-mb-16">
                    <div class="nh-fs-12 nh-tt-upper nh-c-muted nh-fw-700 nh-mb-4">Promoted Listing</div>
                    <div class="nh-fs-16 nh-fw-700 nh-c-text">
                        <?= e($booking['job_title'] ?? ('Job #' . $booking['promoted_id'])) ?>
                    </div>
                </div>

                <div class="ads-meta-grid">
                    <div>
                        <div class="nh-fs-12 nh-tt-upper nh-c-muted nh-fw-700 nh-mb-4">Placement</div>
                        <div class="nh-fw-600 nh-fs-14 nh-c-primary nh-d-flex nh-ai-center nh-gap-6">
                            <i class="fas fa-layer-group"></i> <?= e($booking['placement_name']) ?>
                        </div>
                    </div>
                    <div>
                        <div class="nh-fs-12 nh-tt-upper nh-c-muted nh-fw-700 nh-mb-4">Package</div>
                        <div class="nh-fw-600 nh-fs-14 nh-c-text">
                            <?= e($booking['package_name']) ?> (<?= (int)$booking['duration_days'] ?> Days)
                        </div>
                    </div>
                </div>

                <div style="background: var(--bg-surface, rgba(0,0,0,0.02)); border: 1px solid var(--border-color); border-radius: 12px; padding: 14px 16px;">
                    <div class="nh-d-flex nh-ai-center nh-jc-between nh-flex-wrap nh-gap-8">
                        <div>
                            <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Campaign Schedule</div>
                            <div class="nh-fs-13 nh-fw-600 nh-c-text nh-mt-2">
                                <?= e(formatDate((string)$booking['start_date'])) ?> &mdash; <?= e(formatDate((string)$booking['end_date'])) ?>
                            </div>
                        </div>
                        <span class="badge" style="background: rgba(99,102,241,0.1); color: var(--primary); font-weight: 700;">
                            <?= (int)$booking['duration_days'] ?> Consecutive Days
                        </span>
                    </div>
                </div>
            </div>

            <!-- Payment Form Card -->
            <div class="card" style="border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
                <h3 style="font-size: 16px; font-weight: 700; margin: 0 0 16px 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-credit-card nh-c-primary"></i> Select Payment Method
                </h3>
                <?php
                $confirmAction = url('/recruiter/ads/checkout/confirm');
                $reloadBaseUrl = url('/recruiter/ads/checkout/' . $booking['booking_reference']);
                $descriptionLabel = 'Ad Promotion — ' . $booking['booking_reference'];
                $payableAmount = (float)($payableAmount ?? $booking['total_amount']);
                $hiddenInputs = [
                    'booking_id'      => (int)$booking['id'],
                    'idempotency_key' => (string)($idempotencyKey ?? ''),
                ];
                $allowDevSandbox = true;
                $cancelReturnUrl = url('/recruiter/ads');
                include VIEWS_PATH . '/shared/checkout_gateway_panel.php';
                ?>
            </div>
        </div>

        <!-- Right Column: GST & Invoice Breakdown -->
        <div>
            <div class="card ads-summary-card" style="border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
                <h3 style="font-size: 16px; font-weight: 700; margin: 0 0 16px 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-file-invoice-dollar nh-c-primary"></i> Tax Invoice Summary
                </h3>

<?php
$taxPctLabel = rtrim(rtrim(number_format(class_exists('PaymentService') ? PaymentService::getTaxPercentage() : (float)getSetting('tax_percentage', '18.00'), 2), '0'), '.');
$curSym = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencySymbol() : (string)getSetting('currency_symbol', '₹');
?>
                <div class="nh-d-flex nh-flex-col nh-gap-12 nh-bb-border nh-pb-16 nh-mb-16">
                    <div class="nh-d-flex nh-jc-between nh-fs-14">
                        <span class="nh-c-sec">Package Base Price</span>
                        <span class="nh-fw-600 nh-c-text"><?= e(formatCurrency((float)$booking['base_price'])) ?></span>
                    </div>
                    <div class="nh-d-flex nh-jc-between nh-fs-14">
                        <span class="nh-c-sec">GST @ <?= e($taxPctLabel) ?>%</span>
                        <span class="nh-fw-600 nh-c-text"><?= e(formatCurrency((float)$booking['gst_amount'])) ?></span>
                    </div>
                    <?php if (!empty($walletCreditsApplied) && $walletCreditsApplied > 0): ?>
                    <div style="display: flex; justify-content: space-between; font-size: 14px; color: #047857;">
                        <span>Wallet Credits Applied</span>
                        <span class="nh-fw-700">-<?= e(formatCurrency((float)$walletCreditsApplied)) ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 20px;">
                    <div>
                        <div class="nh-fs-16 nh-fw-800 nh-c-text">Total Payable</div>
                        <div class="nh-fs-11 nh-c-muted">Inclusive of all applicable taxes</div>
                    </div>
                    <div class="nh-fs-24 nh-fw-800 nh-c-primary">
                        <?= e(formatCurrency((float)($payableAmount ?? $booking['total_amount']))) ?>
                    </div>
                </div>

                <div style="border-top: 1px dashed var(--border-color); padding-top: 16px;">
                    <div class="nh-fs-12 nh-c-sec nh-lh-15 nh-mb-12">
                        <i class="fas fa-check-circle nh-c-green nh-mr-4"></i>
                        <strong>Instant Confirmation:</strong> Verified employers enjoy fast-track auto-activation upon checkout.
                    </div>
                    <div class="nh-fs-12 nh-c-sec nh-lh-15">
                        <i class="fas fa-file-pdf nh-c-primary nh-mr-4"></i>
                        A GST-compliant tax invoice will be instantly generated and downloadable in your Ads portal.
                    </div>
                </div>

                <div class="nh-mt-20 nh-ta-center">
                    <form action="<?= e(url('/recruiter/ads/cancel/' . $booking['id'])) ?>" method="POST" data-confirm="Cancel this promotion hold and release the slot?">
                        <?= csrf_field() ?>
                        <button type="submit" style="background: none; border: none; color: #b91c1c; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: underline;">
                            Cancel Booking &amp; Release Slot
                        </button>
                    </form>
                </div>
            </div>
        </div>

    </div>

    <script nonce="<?= cspNonce() ?>">
    (function() {
        var secondsLeft = <?= (int)$secondsRemaining ?>;
        var displayEl = document.getElementById('countdownDisplay');
        var payButtons = document.querySelectorAll('.js-pay-button, #payButton, #stripe-submit-btn, #razorpay-pay-btn');

        function updateTimer() {
            if (secondsLeft <= 0) {
                if (displayEl) displayEl.textContent = "00:00";
                payButtons.forEach(function(payButton) {
                    if (payButton) {
                        payButton.disabled = true;
                        payButton.innerHTML = "<i class='fas fa-clock'></i> Hold Expired &mdash; Please Refresh";
                        payButton.style.opacity = '0.5';
                        payButton.style.cursor = 'not-allowed';
                    }
                });
                setTimeout(function() {
                    window.location.reload();
                }, 1500);
                return;
            }

            var minutes = Math.floor(secondsLeft / 60);
            var seconds = secondsLeft % 60;
            displayEl.textContent = (minutes < 10 ? "0" : "") + minutes + ":" + (seconds < 10 ? "0" : "") + seconds;
            secondsLeft--;
        }

        updateTimer();
        var timerInterval = setInterval(updateTimer, 1000);
    })();
    </script>

    <?php endif; ?>

</div>
