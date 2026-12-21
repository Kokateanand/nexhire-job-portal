<div class="dashboard-container nh-maxw-800" style="margin: 0 auto; padding: 24px 16px">

    <!-- Breadcrumb & Header -->
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-24">
        <div>
            <a href="<?= url('/seeker/boost-profile') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-d-iflex nh-ai-center nh-gap-6 nh-mb-8">
                <i class="fas fa-arrow-left"></i> Back to Boost Options
            </a>
            <h1 class="nh-fs-24 nh-fw-800 nh-c-text nh-m-0">
                Confirm Profile Boost &amp; Checkout
            </h1>
            <p style="color: var(--text-secondary); margin: 4px 0 0 0; font-size: 14px;">
                Reference: <code class="nh-fw-700 nh-c-primary"><?= e($booking['booking_reference']) ?></code>
            </p>
        </div>

        <!-- 15-Min Timer -->
        <div style="background: linear-gradient(135deg, rgba(239,68,68,0.1), rgba(245,158,11,0.1)); border: 1px solid rgba(239,68,68,0.25); border-radius: 12px; padding: 10px 16px; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-stopwatch nh-c-red nh-fs-18"></i>
            <div>
                <div class="nh-fs-10 nh-fw-700 nh-tt-upper nh-c-red">Hold Expires In</div>
                <div id="countdownDisplay" style="font-size: 18px; font-weight: 800; font-family: monospace; color: #b91c1c;">--:--</div>
            </div>
        </div>
    </div>

    
    <div class="boost-checkout-grid">
        <!-- Left: Payment details -->
        <div class="card nh-br-16 nh-b-border nh-bg-card nh-p-24">
            <h3 style="font-size: 16px; font-weight: 700; margin: 0 0 16px 0;">Payment Method</h3>
            <?php
            $confirmAction = url('/seeker/boost-profile/confirm');
            $reloadBaseUrl = url('/seeker/boost-profile/checkout/' . $booking['booking_reference']);
            $descriptionLabel = 'Profile Boost — ' . $booking['booking_reference'];
            $payableAmount = (float)($payableAmount ?? $booking['total_amount']);
            $hiddenInputs = [
                'booking_id'      => (int)$booking['id'],
                'idempotency_key' => (string)($idempotencyKey ?? ''),
            ];
            $allowDevSandbox = true;
            $cancelReturnUrl = url('/seeker/boost-profile');
            include VIEWS_PATH . '/shared/checkout_gateway_panel.php';
            ?>
        </div>

        <!-- Right: Summary -->
        <div class="card nh-br-16 nh-b-border nh-bg-card nh-p-24">
            <h3 style="font-size: 16px; font-weight: 700; margin: 0 0 16px 0;">Boost Summary</h3>

            <div style="border-bottom: 1px solid var(--border-color); padding-bottom: 14px; margin-bottom: 14px;">
                <div class="nh-fs-12 nh-tt-upper nh-c-muted nh-fw-700">Package</div>
                <div class="nh-fw-700 nh-fs-15 nh-c-text nh-mt-2">
                    <?= e($booking['package_name']) ?> (<?= (int)$booking['duration_days'] ?> Days)
                </div>
                <div class="nh-fs-12 nh-c-sec nh-mt-4">
                    <?= e(function_exists('formatDate') ? formatDate((string)$booking['start_date']) : date('d M Y', strtotime($booking['start_date']))) ?> &mdash; <?= e(function_exists('formatDate') ? formatDate((string)$booking['end_date']) : date('d M Y', strtotime($booking['end_date']))) ?>
                </div>
            </div>

<?php
$taxPctLabel = rtrim(rtrim(number_format(class_exists('PaymentService') ? PaymentService::getTaxPercentage() : (float)getSetting('tax_percentage', '18.00'), 2), '0'), '.');
$curSym = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencySymbol() : (string)getSetting('currency_symbol', '₹');
?>
            <div style="display: flex; flex-direction: column; gap: 8px; border-bottom: 1px solid var(--border-color); padding-bottom: 14px; margin-bottom: 14px; font-size: 13px;">
                <div class="nh-d-flex nh-jc-between">
                    <span class="nh-c-muted">Package Price:</span>
                    <span><?= e(formatCurrency((float)$booking['base_price'])) ?></span>
                </div>
                <div class="nh-d-flex nh-jc-between">
                    <span class="nh-c-muted">GST (<?= e($taxPctLabel) ?>%):</span>
                    <span><?= e(formatCurrency((float)$booking['gst_amount'])) ?></span>
                </div>
                <?php if (!empty($walletCreditsApplied) && $walletCreditsApplied > 0): ?>
                <div class="nh-d-flex nh-jc-between nh-c-green">
                    <span>Wallet Credits Applied:</span>
                    <span class="nh-fw-700">-<?= e(formatCurrency((float)$walletCreditsApplied)) ?></span>
                </div>
                <?php endif; ?>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: baseline;">
                <span class="nh-fs-15 nh-fw-800">Total Payable:</span>
                <span class="nh-fs-22 nh-fw-800 nh-c-primary"><?= e(formatCurrency((float)($payableAmount ?? $booking['total_amount']))) ?></span>
            </div>
        </div>
    </div>

    <script nonce="<?= cspNonce() ?>">
    (function() {
        var secondsLeft = <?= (int)$secondsRemaining ?>;
        var displayEl = document.getElementById('countdownDisplay');
        var payBtns = document.querySelectorAll('.js-pay-button, #payButton, #stripe-submit-btn, #razorpay-pay-btn');

        function tick() {
            if (secondsLeft <= 0) {
                if (displayEl) displayEl.textContent = "00:00";
                payBtns.forEach(function(b) { if (b) b.disabled = true; });
                setTimeout(function() { window.location.href = "<?= url('/seeker/boost-profile') ?>"; }, 1000);
                return;
            }
            var m = Math.floor(secondsLeft / 60);
            var s = secondsLeft % 60;
            displayEl.textContent = (m < 10 ? "0" : "") + m + ":" + (s < 10 ? "0" : "") + s;
            secondsLeft--;
        }
        tick();
        setInterval(tick, 1000);
    })();
    </script>

</div>
