<?php
/**
 * Shared Unified Multi-Gateway & Referral Wallet Checkout Panel
 * Expected variables:
 *   $confirmAction (string URL), $reloadBaseUrl (string URL), $descriptionLabel (string),
 *   $payableAmount (float), $gateway (string), $availableGateways (array),
 *   $isMockMode (bool), $stripePublishableKey (?string), $stripeClientSecret (?string),
 *   $razorpayKeyId (?string), $razorpayOrderId (?string),
 *   $walletPreview (array), $applyWallet (bool), $walletCreditsApplied (float),
 *   $user (array), $hiddenInputs (array, optional), $allowDevSandbox (bool, optional),
 *   $cancelReturnUrl (string, optional)
 */
$hiddenInputs = $hiddenInputs ?? [];
$allowDevSandbox = $allowDevSandbox ?? false;
$availableGateways = $availableGateways ?? [];
$walletPreview = $walletPreview ?? ['enabled' => false, 'wallet_balance' => 0, 'max_usable' => 0];
$applyWallet = !empty($applyWallet);
$walletCreditsApplied = (float)($walletCreditsApplied ?? 0.0);
$payableAmount = (float)($payableAmount ?? 0.0);
$cancelReturnUrl = $cancelReturnUrl ?? url('/dashboard');
$curSym = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencySymbol() : (function_exists('getSetting') ? (string)getSetting('currency_symbol', '₹') : '₹');
$curCode = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencyCode() : (function_exists('getSetting') ? (string)getSetting('currency', 'INR') : 'INR');
$sep = str_contains($reloadBaseUrl, '?') ? '&' : '?';

$renderPostCheckoutForm = static function (string $paymentMethod, string $buttonHtml, string $bodyHtml = '', string $formId = '', string $applyWalletOverride = '') use ($confirmAction, $applyWallet, $hiddenInputs): void {
    $walletVal = $applyWalletOverride !== '' ? $applyWalletOverride : ($applyWallet ? '1' : '0');
    ?>
    <form action="<?= e($confirmAction) ?>" method="POST"<?= $formId !== '' ? ' id="' . e($formId) . '"' : '' ?>>
        <?= csrf_field() ?>
        <?php if ($paymentMethod !== ''): ?>
            <input type="hidden" name="payment_method" value="<?= e($paymentMethod) ?>">
        <?php endif; ?>
        <input type="hidden" name="apply_wallet" value="<?= e($walletVal) ?>">
        <?php foreach ($hiddenInputs as $hk => $hv): ?>
            <input type="hidden" name="<?= e((string)$hk) ?>" value="<?= e((string)$hv) ?>">
        <?php endforeach; ?>
        <?= $bodyHtml ?>
        <?php $btnSuffix = $paymentMethod !== '' ? '-' . preg_replace('/[^a-z0-9_-]/i', '', $paymentMethod) : '-default'; ?>
        <button type="submit" id="payButton<?= e($btnSuffix) ?>" class="btn btn-primary btn-block btn-lg nh-w-100 js-pay-button">
            <?= $buttonHtml ?>
        </button>
    </form>
    <?php
};
?>

<?php
$payableLabel = function_exists('formatCurrency') ? formatCurrency($payableAmount) : (e($curSym) . number_format($payableAmount, 2));
?>
<?php if (!empty($walletPreview['enabled']) && (float)($walletPreview['wallet_balance'] ?? 0) > 0): ?>
<div class="nh-checkout-wallet-banner">
    <div>
        <div class="nh-checkout-wallet-title">
            <i class="fas fa-wallet"></i> Referral Credit Wallet (Available: <?= e(formatCurrency((float)$walletPreview['wallet_balance'])) ?>)
        </div>
        <div class="nh-fs-12 nh-c-sec nh-mt-2">
            <?php if ($applyWallet && $walletCreditsApplied > 0): ?>
                Applied <strong>-<?= e(formatCurrency($walletCreditsApplied)) ?></strong> credits to this order.
            <?php else: ?>
                You can redeem up to <strong><?= e(formatCurrency((float)($walletPreview['max_usable'] ?? 0))) ?></strong> credits on this checkout.
            <?php endif; ?>
        </div>
    </div>
    <?php
    $nextWalletState = $applyWallet ? '0' : '1';
    $toggleHref = $reloadBaseUrl . $sep . 'gateway=' . urlencode((string)$gateway) . '&apply_wallet=' . $nextWalletState;
    ?>
    <a href="<?= e($toggleHref) ?>" class="btn btn-sm <?= $applyWallet ? 'btn-outline' : 'btn-primary' ?> nh-br-8 nh-fw-700">
        <?= $applyWallet ? '<i class="fas fa-times"></i> Remove Credits' : '<i class="fas fa-check"></i> Apply Wallet Credits' ?>
    </a>
</div>
<?php endif; ?>

<?php if ($payableAmount <= 0.0 && $walletCreditsApplied > 0): ?>
    <?php
    $walletBody = '<div class="nh-checkout-wallet-box">'
        . '<i class="fas fa-gift nh-checkout-wallet-gift"></i>'
        . '<div class="nh-fw-700 nh-c-text nh-fs-15">100% Covered by Referral Credits!</div>'
        . '<div class="nh-fs-125 nh-c-sec nh-mt-4">' . e(formatCurrency($walletCreditsApplied)) . ' will be deducted from your credit balance.</div>'
        . '</div>';
    $renderPostCheckoutForm('wallet', '<i class="fas fa-check-circle"></i> Complete Order Using Wallet Credits', $walletBody, '', '1');
    ?>
<?php else: ?>

    <?php if (count($availableGateways) > 1): ?>
    <div class="nh-d-flex nh-gap-8 nh-flex-wrap nh-mb-18">
        <?php
        $gwLabels = [
            'razorpay' => ['name' => 'Razorpay (UPI/Cards)', 'icon' => 'fa-shield-alt'],
            'stripe'   => ['name' => 'Stripe Cards', 'icon' => 'fa-credit-card'],
            'phonepe'  => ['name' => 'PhonePe UPI', 'icon' => 'fa-mobile-alt'],
        ];
        foreach ($availableGateways as $gwItem):
            $meta = $gwLabels[$gwItem] ?? ['name' => ucfirst($gwItem), 'icon' => 'fa-credit-card'];
            $isActiveGw = ($gwItem === $gateway);
            $switchHref = $reloadBaseUrl . $sep . 'gateway=' . urlencode($gwItem) . '&apply_wallet=' . ($applyWallet ? '1' : '0');
        ?>
        <a href="<?= e($switchHref) ?>" class="btn btn-sm <?= $isActiveGw ? 'btn-primary' : 'btn-outline' ?> nh-br-10 nh-fw-700">
            <i class="fas <?= e($meta['icon']) ?>"></i> <?= e($meta['name']) ?>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($gateway === 'stripe' && !$isMockMode): ?>
        <form id="stripe-payment-form" action="<?= e($confirmAction) ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="payment_method" value="stripe">
            <input type="hidden" name="apply_wallet" value="<?= $applyWallet ? '1' : '0' ?>">
            <input type="hidden" name="payment_intent_id" id="stripe-payment-intent-id">
            <?php foreach ($hiddenInputs as $hk => $hv): ?>
                <input type="hidden" name="<?= e((string)$hk) ?>" value="<?= e((string)$hv) ?>">
            <?php endforeach; ?>

            <div class="form-group nh-mb-20">
                <label class="form-label nh-mb-8">Card Details (Stripe)</label>
                <div id="stripe-card-element" class="nh-p-14 nh-br-10 nh-bg-input nh-b-border"></div>
                <div id="stripe-card-errors" role="alert" class="nh-c-danger nh-fs-12 nh-mt-8"></div>
            </div>

            <button type="submit" id="stripe-submit-btn" class="btn btn-primary btn-block btn-lg nh-w-100">
                <i class="fas fa-lock"></i> Pay <?= e($payableLabel) ?> via Stripe
            </button>
        </form>

        <script nonce="<?= cspNonce() ?>" src="https://js.stripe.com/v3/" defer></script>
        <script nonce="<?= cspNonce() ?>">
        function initNexhireStripeCheckout() {
            if (typeof Stripe === 'undefined') { setTimeout(initNexhireStripeCheckout, 150); return; }
            const stripe = Stripe(<?= safeJson((string)$stripePublishableKey) ?>);
            const elements = stripe.elements();
            const card = elements.create('card', {
                style: {
                    base: { fontFamily: 'Inter, sans-serif', fontSize: '15px', color: getComputedStyle(document.body).color || '#1e293b' },
                    invalid: { color: '#ef4444' }
                }
            });
            card.mount('#stripe-card-element');
            const form = document.getElementById('stripe-payment-form');
            const btn = document.getElementById('stripe-submit-btn');
            const err = document.getElementById('stripe-card-errors');
            if (!form || !btn) return;
            const initialBtnHtml = btn.innerHTML;
            form.addEventListener('submit', async function(e) {
                e.preventDefault();
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
                err.textContent = '';
                const clientSecret = <?= safeJson((string)($stripeClientSecret ?? '')) ?>;
                if (!clientSecret) {
                    err.textContent = 'Unable to initialize Stripe PaymentIntent.';
                    btn.disabled = false;
                    btn.innerHTML = initialBtnHtml;
                    return;
                }
                const { paymentIntent, error } = await stripe.confirmCardPayment(clientSecret, {
                    payment_method: {
                        card: card,
                        billing_details: {
                            name: <?= safeJson($user['full_name'] ?? 'Customer') ?>,
                            email: <?= safeJson($user['email'] ?? '') ?>
                        }
                    }
                });
                if (error) {
                    err.textContent = error.message;
                    btn.disabled = false;
                    btn.innerHTML = initialBtnHtml;
                } else if (paymentIntent && paymentIntent.status === 'succeeded') {
                    document.getElementById('stripe-payment-intent-id').value = paymentIntent.id;
                    form.submit();
                } else {
                    err.textContent = 'Payment could not be confirmed. Please retry.';
                    btn.disabled = false;
                    btn.innerHTML = initialBtnHtml;
                }
            });
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initNexhireStripeCheckout);
        else initNexhireStripeCheckout();
        </script>

    <?php elseif ($gateway === 'razorpay' && !$isMockMode): ?>
        <div class="nh-checkout-center-pad">
            <p class="nh-c-sec nh-fs-14 nh-mb-20">Click below to complete <?= e($payableLabel) ?> via Razorpay (UPI, Cards, Netbanking).</p>
            <button type="button" id="razorpay-pay-btn" class="btn btn-primary btn-block btn-lg nh-w-100">
                <i class="fas fa-shield-alt"></i> Pay <?= e($payableLabel) ?> via Razorpay
            </button>
        </div>
        <form id="razorpay-confirm-form" class="nh-d-none" action="<?= e($confirmAction) ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="payment_method" value="razorpay">
            <input type="hidden" name="apply_wallet" value="<?= $applyWallet ? '1' : '0' ?>">
            <input type="hidden" name="razorpay_payment_id" id="rzp-payment-id">
            <input type="hidden" name="razorpay_order_id" id="rzp-order-id">
            <input type="hidden" name="razorpay_signature" id="rzp-signature">
            <?php foreach ($hiddenInputs as $hk => $hv): ?>
                <input type="hidden" name="<?= e((string)$hk) ?>" value="<?= e((string)$hv) ?>">
            <?php endforeach; ?>
        </form>
        <script nonce="<?= cspNonce() ?>" src="https://checkout.razorpay.com/v1/checkout.js" defer></script>
        <script nonce="<?= cspNonce() ?>">
        document.getElementById('razorpay-pay-btn')?.addEventListener('click', function(e) {
            e.preventDefault();
            if (typeof Razorpay === 'undefined') { alert('Razorpay script is still loading. Please retry.'); return; }
            const rzp = new Razorpay({
                key: <?= safeJson((string)$razorpayKeyId) ?>,
                amount: <?= (int)round($payableAmount * 100) ?>,
                currency: <?= safeJson($curCode) ?>,
                name: <?= safeJson(getSetting('site_name', APP_NAME)) ?>,
                description: <?= safeJson($descriptionLabel) ?>,
                order_id: <?= safeJson((string)($razorpayOrderId ?? '')) ?>,
                handler: function(response) {
                    document.getElementById('rzp-payment-id').value = response.razorpay_payment_id;
                    document.getElementById('rzp-order-id').value = response.razorpay_order_id;
                    document.getElementById('rzp-signature').value = response.razorpay_signature;
                    document.getElementById('razorpay-confirm-form').submit();
                },
                prefill: { name: <?= safeJson($user['full_name'] ?? 'Customer') ?>, email: <?= safeJson($user['email'] ?? '') ?> },
                theme: { color: <?= safeJson(getSetting('theme_primary_color', '#6C63FF')) ?> }
            });
            rzp.open();
        });
        </script>

    <?php elseif ($gateway === 'phonepe' && !$isMockMode): ?>
        <div class="nh-checkout-center-pad">
            <p class="nh-c-sec nh-fs-14 nh-mb-20">You will be redirected to PhonePe PG (UPI, QR, Cards, Wallets) for <?= e($payableLabel) ?>.</p>
            <?php $renderPostCheckoutForm('phonepe', '<i class="fas fa-external-link-alt"></i> Pay ' . e($payableLabel) . ' via PhonePe'); ?>
        </div>

    <?php elseif ($allowDevSandbox && (!defined('APP_ENV') || APP_ENV !== 'production')): ?>
        <?php
        $sandboxBody = '<div class="nh-d-grid nh-gap-10 nh-mb-16">'
            . '<label class="nh-checkout-sandbox-label">'
            . '<span class="nh-d-flex nh-ai-center nh-gap-10"><input type="radio" name="payment_method" value="card" checked> <strong>Sandbox Card / UPI Test Mode</strong></span>'
            . '<i class="fas fa-credit-card nh-c-primary"></i>'
            . '</label></div>'
            . '<div class="nh-checkout-sandbox-warn">'
            . '<i class="fas fa-info-circle"></i> Configure Razorpay, Stripe, or PhonePe keys in Admin &rarr; Site Customizer &rarr; Payments &amp; Billing for live charges.'
            . '</div>';
        $renderPostCheckoutForm('', '<i class="fas fa-lock"></i> Pay ' . e($payableLabel) . ' (Dev Sandbox)', $sandboxBody, 'checkoutForm');
        ?>

    <?php else: ?>
        <div class="alert alert-danger nh-checkout-offline-alert">
            <i class="fas fa-exclamation-triangle nh-checkout-offline-icon"></i>
            <h4 class="nh-fs-16 nh-fw-700 nh-c-text nh-mb-6">Payment Gateway Offline</h4>
            <p class="nh-c-sec nh-fs-13 nh-mb-12">No enabled payment gateway has active API credentials configured by the administrator.</p>
            <a href="<?= e($cancelReturnUrl ?? url('/dashboard')) ?>" class="btn btn-secondary btn-sm nh-shrink-0"><i class="fas fa-arrow-left"></i> Go Back</a>
        </div>
    <?php endif; ?>

<?php endif; ?>
