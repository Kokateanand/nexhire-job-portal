<?php
/**
 * NexHire - Payment Gateway Checkout & Verification Trait
 * Handles frontend checkout payload preparation, PhonePe order context recovery,
 * server-side gateway submission verification, and soft-hold wallet/ad checkout orchestration.
 */

trait PaymentGatewayCheckoutTrait {

    /**
     * Prepare frontend checkout payload (Razorpay order, Stripe PaymentIntent, or PhonePe Pay URL).
     * Returns ['gateway', 'available_gateways', 'razorpay_key_id', 'razorpay_order_id', 'stripe_publishable_key', 'stripe_client_secret', 'phonepe_ready', 'is_mock_mode'].
     *
     * @param array<string, mixed> $notes
     * @return array<string, mixed>
     */
    public static function prepareCheckoutContext(
        string $requestedGateway,
        float $payableAmount,
        string $receipt,
        array $notes = [],
        ?string $redirectUrl = null,
        ?string $callbackUrl = null
    ): array {
        $available = self::getAvailableGateways();
        $defaultGw = function_exists('getSetting') ? strtolower(trim((string)getSetting('payment_gateway', 'razorpay'))) : 'razorpay';
        $gw = strtolower(trim($requestedGateway ?: $defaultGw));

        if (!in_array($gw, ['razorpay', 'stripe', 'phonepe', 'simulated'], true)) {
            $gw = $defaultGw ?: 'razorpay';
        }
        if ($gw !== 'simulated' && !in_array($gw, $available, true) && !empty($available)) {
            if (!self::isGatewayEnabled($gw) || !self::hasGatewayCredentials($gw)) {
                $gw = $available[0];
            }
        } elseif ($gw === 'phonepe' && self::getConfiguredCurrencyCode() !== 'INR' && empty($available)) {
            $gw = 'simulated';
        }

        $getVal = static function (string $sKey, string $eKey): string {
            $v = function_exists('getSetting') ? trim((string)getSetting($sKey, '')) : '';
            if ($v === '' && function_exists('env')) {
                $v = trim((string)env($eKey, ''));
            }
            return $v;
        };

        $razorpayKeyId = $getVal('razorpay_key_id', 'RAZORPAY_KEY_ID');
        $stripePubKey  = $getVal('stripe_publishable_key', 'STRIPE_PUBLISHABLE_KEY');
        $razorpayOrderId = null;
        $stripeClientSecret = null;
        $phonepeReady = false;
        $isMockMode = false;

        if ($payableAmount <= 0.0) {
            return [
                'gateway'                => $gw,
                'available_gateways'     => $available,
                'razorpay_key_id'        => $razorpayKeyId,
                'razorpay_order_id'      => null,
                'stripe_publishable_key' => $stripePubKey,
                'stripe_client_secret'   => null,
                'phonepe_ready'          => false,
                'is_mock_mode'           => false,
            ];
        }

        $currencyCode = self::getConfiguredCurrencyCode();
        $persistUserId = (int)($notes['user_id'] ?? 0);
        $persistEntityType = !empty($notes['booking_id']) || !empty($notes['booking_ref'])
            ? (string)($notes['type'] ?? 'ad_promotion')
            : 'subscription';
        $persistEntityId = (int)($notes['booking_id'] ?? ($notes['plan_id'] ?? 0));
        if ($gw === 'stripe') {
            if (!self::isGatewayEnabled('stripe') || !self::hasGatewayCredentials('stripe')) {
                $isMockMode = true;
            } else {
                try {
                    $order = self::forGateway('stripe')->createOrder($payableAmount, $currencyCode, $receipt, $notes);
                    $stripeClientSecret = $order['client_secret'] ?? null;
                    if (empty($stripeClientSecret)) {
                        $isMockMode = true;
                    } elseif ($persistUserId > 0 && !empty($order['id'])) {
                        self::persistPendingOrderPayment(getDB(), [
                            'user_id'          => $persistUserId,
                            'gateway'          => 'stripe',
                            'gateway_order_id' => (string)$order['id'],
                            'transaction_id'   => (string)$order['id'],
                            'amount'           => $payableAmount,
                            'discount_amount'  => (float)($notes['discount_amount'] ?? 0.0),
                            'currency'         => $currencyCode,
                            'entity_type'      => $persistEntityType,
                            'entity_id'        => $persistEntityId,
                            'coupon_code'      => (string)($notes['coupon_code'] ?? ''),
                            'metadata'         => $notes,
                            'status'           => 'created',
                        ]);
                    }
                } catch (\Throwable $e) {
                    error_log('PaymentService::prepareCheckoutContext stripe error: ' . $e->getMessage());
                    $isMockMode = true;
                }
            }
        } elseif ($gw === 'razorpay') {
            if (!self::isGatewayEnabled('razorpay') || !self::hasGatewayCredentials('razorpay')) {
                $isMockMode = true;
            } else {
                try {
                    $order = self::forGateway('razorpay')->createOrder($payableAmount, $currencyCode, $receipt, $notes);
                    $razorpayOrderId = $order['id'] ?? null;
                    $isMockOrder = !empty($razorpayOrderId)
                        && str_starts_with((string)$razorpayOrderId, 'order_mock_')
                        && defined('APP_ENV') && APP_ENV === 'testing';
                    if (empty($razorpayOrderId) || $isMockOrder) {
                        $isMockMode = true;
                        $razorpayOrderId = null;
                    } elseif ($persistUserId > 0) {
                        self::persistPendingOrderPayment(getDB(), [
                            'user_id'          => $persistUserId,
                            'gateway'          => 'razorpay',
                            'gateway_order_id' => (string)$razorpayOrderId,
                            'amount'           => $payableAmount,
                            'discount_amount'  => (float)($notes['discount_amount'] ?? 0.0),
                            'currency'         => $currencyCode,
                            'entity_type'      => $persistEntityType,
                            'entity_id'        => $persistEntityId,
                            'coupon_code'      => (string)($notes['coupon_code'] ?? ''),
                            'metadata'         => $notes,
                            'status'           => 'created',
                        ]);
                    }
                } catch (\Throwable $e) {
                    error_log('PaymentService::prepareCheckoutContext razorpay error: ' . $e->getMessage());
                    $isMockMode = true;
                }
            }
        } elseif ($gw === 'phonepe') {
            if (!self::isGatewayEnabled('phonepe') || !self::hasGatewayCredentials('phonepe')) {
                $isMockMode = true;
            } else {
                $phonepeReady = true;
            }
        } else {
            $isMockMode = true;
        }

        return [
            'gateway'                => $gw,
            'available_gateways'     => $available,
            'razorpay_key_id'        => $razorpayKeyId,
            'razorpay_order_id'      => $razorpayOrderId,
            'stripe_publishable_key' => $stripePubKey,
            'stripe_client_secret'   => $stripeClientSecret,
            'phonepe_ready'          => $phonepeReady,
            'is_mock_mode'           => $isMockMode,
        ];
    }

    /**
     * Retrieve persisted PhonePe checkout context from DB (primary) or Cache (secondary fallback)
     * so webhooks / return callbacks still work even after 1h cache/session expiration.
     *
     * @return array<string, mixed>|null
     */
    public static function getPendingPhonePeContext(string $txnId): ?array {
        $clean = trim($txnId);
        if ($clean === '') {
            return null;
        }
        try {
            $db = getDB();
            if (self::tableHasColumn($db, 'payments', 'metadata_json')) {
                $stmt = $db->prepare("
                    SELECT user_id, entity_type, entity_id, amount, currency, coupon_code, metadata_json
                    FROM payments
                    WHERE (gateway = 'phonepe' AND (gateway_order_id = ? OR transaction_id = ?))
                       OR transaction_id = ?
                    ORDER BY id DESC
                    LIMIT 1
                ");
                $stmt->execute([$clean, $clean, $clean]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && !empty($row['metadata_json'])) {
                    $meta = json_decode((string)$row['metadata_json'], true);
                    if (is_array($meta)) {
                        $meta['user_id'] = (int)($meta['user_id'] ?? $row['user_id']);
                        $meta['gateway_payable'] = (float)($meta['gateway_payable'] ?? $row['amount']);
                        return $meta;
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('PaymentService::getPendingPhonePeContext DB lookup warning: ' . $e->getMessage());
        }
        if (class_exists('Cache')) {
            $ctx = Cache::get('phonepe_order_' . $clean);
            return is_array($ctx) ? $ctx : null;
        }
        return null;
    }

    /**
     * Initiate redirect or verify completed checkout confirmation for Razorpay / Stripe / PhonePe.
     * Returns ['verified' => bool, 'redirect_url' => ?string, 'transaction_id' => ?string, 'gateway_status' => ?string, 'error' => ?string].
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $phonePeContext
     * @return array<string, mixed>
     */
    public static function verifyGatewayCheckoutSubmission(
        string $gateway,
        float $expectedAmount,
        array $input,
        string $redirectBackUrl,
        int $userId,
        array $phonePeContext = []
    ): array {
        $gw = strtolower(trim($gateway));
        if (!self::isGatewayEnabled($gw) || !self::hasGatewayCredentials($gw)) {
            return ['verified' => false, 'error' => 'Security Alert: Payment gateway credentials missing or disabled by admin.'];
        }

        $adapter = self::forGateway($gw)->getGateway();
        $expectedPaise = (int)round($expectedAmount * 100);
        $expectedCurrencyLower = strtolower(self::getConfiguredCurrencyCode());

        if ($gw === 'stripe') {
            $intentId = trim((string)($input['payment_intent_id'] ?? ''));
            if ($intentId === '') {
                return ['verified' => false, 'error' => 'Stripe payment verification failed: Missing PaymentIntent ID.'];
            }
            try {
                $intent = $adapter->fetchPayment($intentId);
            } catch (\Throwable $e) {
                return ['verified' => false, 'error' => 'Stripe gateway communication timed out or failed: ' . $e->getMessage()];
            }
            if (!is_array($intent)) {
                return ['verified' => false, 'error' => 'Stripe gateway communication failed or PaymentIntent not found.'];
            }
            $actualCurrency = strtolower((string)($intent['currency'] ?? ''));
            $actualMinor = (int)($intent['amount_received'] ?? ($intent['amount'] ?? 0));
            if ($actualCurrency !== $expectedCurrencyLower) {
                logActivity('payment_currency_mismatch', "Stripe verify currency mismatch for user #{$userId}: expected {$expectedCurrencyLower}, got {$actualCurrency}");
                return ['verified' => false, 'error' => 'Stripe currency verification failed.'];
            }
            if ($actualMinor !== $expectedPaise) {
                logActivity('payment_amount_mismatch', "Stripe verify mismatch for user #{$userId}: expected {$expectedPaise}, got {$actualMinor}");
                return ['verified' => false, 'error' => 'Stripe payment amount verification failed.'];
            }
            if (($intent['status'] ?? '') === 'succeeded') {
                return ['verified' => true, 'transaction_id' => $intentId, 'gateway_status' => 'succeeded'];
            }
            return ['verified' => false, 'gateway_status' => (string)($intent['status'] ?? 'unknown'), 'error' => 'Stripe payment has not succeeded yet (status: ' . ($intent['status'] ?? 'unknown') . ').'];
        }

        if ($gw === 'razorpay') {
            $payId = trim((string)($input['razorpay_payment_id'] ?? ''));
            $ordId = trim((string)($input['razorpay_order_id'] ?? ''));
            $sig   = trim((string)($input['razorpay_signature'] ?? ''));
            if ($payId === '' || $ordId === '' || $sig === '' || !$adapter->verifySignature($ordId, $payId, $sig)) {
                return ['verified' => false, 'error' => 'Razorpay cryptographic signature verification failed.'];
            }
            try {
                $rzpData = $adapter->fetchPayment($payId);
            } catch (\Throwable $e) {
                return ['verified' => false, 'error' => 'Razorpay gateway communication timed out or failed: ' . $e->getMessage()];
            }
            if (!is_array($rzpData)) {
                return ['verified' => false, 'error' => 'Unable to reach Razorpay server to verify payment status.'];
            }
            $actualCurrency = strtolower((string)($rzpData['currency'] ?? ''));
            $actualPaise = (int)($rzpData['amount'] ?? 0);
            if ($actualCurrency !== $expectedCurrencyLower) {
                logActivity('rzp_currency_mismatch', "Razorpay currency mismatch for user #{$userId}: expected {$expectedCurrencyLower}, got {$actualCurrency}");
                return ['verified' => false, 'error' => 'Razorpay currency mismatch rejected.'];
            }
            if ($actualPaise !== $expectedPaise) {
                logActivity('rzp_amount_mismatch', "Razorpay amount mismatch for user #{$userId}: expected {$expectedPaise}, got {$actualPaise}");
                return ['verified' => false, 'error' => 'Razorpay server-to-server payment amount mismatch.'];
            }

            $rzpStatus = strtolower((string)($rzpData['status'] ?? ''));
            $rzpCapturedFlag = !isset($rzpData['captured']) || filter_var($rzpData['captured'], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) !== false;
            // Strictly accept ONLY 'captured'. If 'authorized' and integration auto-capture is enabled, attempt capture first.
            if ($rzpStatus === 'authorized' && self::isRazorpayAutoCaptureEnabled() && method_exists($adapter, 'capturePayment')) {
                try {
                    $capturedResp = $adapter->capturePayment($payId, $expectedAmount, strtoupper($expectedCurrencyLower));
                    if (is_array($capturedResp) && strtolower((string)($capturedResp['status'] ?? '')) === 'captured') {
                        $rzpStatus = 'captured';
                        $rzpCapturedFlag = !isset($capturedResp['captured']) || filter_var($capturedResp['captured'], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) !== false;
                    }
                } catch (\Throwable $e) {
                    return ['verified' => false, 'gateway_status' => 'authorized', 'error' => 'Razorpay payment capture failed or timed out: ' . $e->getMessage()];
                }
            }
            if ($rzpStatus !== 'captured' || !$rzpCapturedFlag) {
                logActivity('rzp_uncaptured_rejected', "Rejected non-captured Razorpay payment {$payId} with status '{$rzpStatus}' for user #{$userId}");
                return [
                    'verified'       => false,
                    'gateway_status' => $rzpStatus ?: ($rzpCapturedFlag ? 'unknown' : 'uncaptured'),
                    'error'          => 'Razorpay payment has not been captured yet (status: ' . ($rzpStatus ?: 'unknown') . '). Please wait for capture confirmation.',
                ];
            }

            return ['verified' => true, 'transaction_id' => $payId, 'gateway_status' => 'captured'];
        }

        if ($gw === 'phonepe') {
            $callbackCode = trim((string)($input['code'] ?? ''));
            $txnId = trim((string)($input['pp_txn'] ?? ($input['transactionId'] ?? ($input['merchantTransactionId'] ?? (class_exists('Session') ? (string)Session::get('phonepe_txn_id', '') : '')))));

            if ($callbackCode === '' && empty($input['transactionId']) && empty($input['pp_txn'])) {
                $newTxnId = 'TXN_PP_' . strtoupper(bin2hex(random_bytes(6)));
                $fullMeta = array_merge([
                    'user_id' => $userId,
                    'amount'  => $expectedAmount,
                ], $phonePeContext);
                if (class_exists('Session')) {
                    Session::set('phonepe_txn_id', $newTxnId);
                }
                if (class_exists('Cache')) {
                    Cache::set('phonepe_order_' . $newTxnId, $fullMeta, 86400);
                }
                self::persistPendingOrderPayment(getDB(), [
                    'user_id'          => $userId,
                    'gateway'          => 'phonepe',
                    'gateway_order_id' => $newTxnId,
                    'transaction_id'   => $newTxnId,
                    'amount'           => $expectedAmount,
                    'discount_amount'  => (float)($fullMeta['discount'] ?? 0.0),
                    'currency'         => self::getConfiguredCurrencyCode(),
                    'entity_type'      => (string)($fullMeta['scope'] ?? 'subscription'),
                    'entity_id'        => (int)($fullMeta['booking_id'] ?? ($fullMeta['plan_id'] ?? 0)),
                    'coupon_code'      => (string)($fullMeta['coupon'] ?? ''),
                    'metadata'         => $fullMeta,
                    'status'           => 'pending',
                ]);
                try {
                    $ppCurrency = self::getConfiguredCurrencyCode();
                    if ($ppCurrency !== 'INR') {
                        return ['verified' => false, 'error' => 'PhonePe PG supports INR transactions only.'];
                    }
                    $order = $adapter->createOrder($expectedAmount, $ppCurrency, $newTxnId, [
                        'user_id'      => $userId,
                        'redirect_url' => $redirectBackUrl,
                        'callback_url' => function_exists('url') ? url('/webhook/phonepe') : '',
                    ]);
                    if (!empty($order['redirect_url'])) {
                        return ['verified' => false, 'redirect_url' => $order['redirect_url'], 'transaction_id' => $newTxnId];
                    }
                } catch (\Throwable $e) {
                    return ['verified' => false, 'error' => 'PhonePe initialization failed: ' . $e->getMessage()];
                }
                return ['verified' => false, 'error' => 'Unable to redirect to PhonePe gateway.'];
            }

            if ($txnId !== '') {
                try {
                    $statusData = $adapter->fetchPayment($txnId);
                } catch (\Throwable $e) {
                    return ['verified' => false, 'error' => 'PhonePe gateway communication timed out or failed: ' . $e->getMessage()];
                }
                $ppCurr = strtolower((string)($statusData['currency'] ?? 'inr'));
                if (is_array($statusData)
                    && ($statusData['code'] ?? '') === 'PAYMENT_SUCCESS'
                    && strtolower((string)($statusData['status'] ?? '')) === 'captured'
                    && (int)($statusData['amount'] ?? 0) === $expectedPaise
                    && $ppCurr === $expectedCurrencyLower
                ) {
                    return ['verified' => true, 'transaction_id' => $txnId, 'gateway_status' => 'captured'];
                }
            }
            return ['verified' => false, 'error' => 'PhonePe transaction verification failed or payment declined.'];
        }

        return ['verified' => false, 'error' => 'Unsupported payment gateway.'];
    }

    /**
     * Validate active soft hold, compute wallet redemption, and prepare multi-gateway checkout view payload
     * shared across Job Seeker boost checkouts and Recruiter ad promotion checkouts.
     *
     * @param array<string, mixed> $booking
     * @return array{expired: bool, view_data?: array<string, mixed>}
     */
    public static function prepareHoldBookingCheckout(
        int $userId,
        array $booking,
        string $checkoutType,
        string $requestedGateway,
        bool $applyWallet
    ): array {
        if (!empty($booking['hold_expires_at']) && strtotime((string)$booking['hold_expires_at']) <= time()) {
            if (class_exists('AdMarketplaceService') || is_file(dirname(__DIR__) . '/AdMarketplaceService.php')) {
                require_once dirname(__DIR__) . '/AdMarketplaceService.php';
                \AdMarketplaceService::cleanupExpiredHolds();
            }
            return ['expired' => true];
        }

        $secondsRemaining = !empty($booking['hold_expires_at'])
            ? max(0, strtotime((string)$booking['hold_expires_at']) - time())
            : 0;

        // Referral wallet checkout disabled (referral program removed)
        $totalAmt = (float)($booking['total_amount'] ?? 0.0);
        $walletPreview = ['enabled' => false, 'wallet_balance' => 0.0, 'max_usable' => 0.0];
        $walletCreditsApplied = 0.0;
        $payableAmount = round($totalAmt, 2);

        $sessKey = $checkoutType === 'candidate_boost' ? 'boost_checkout_idempotency_key' : 'ad_checkout_idempotency_key';
        $idempotencyKey = class_exists('Session') ? (string)\Session::get($sessKey, '') : '';
        if ($idempotencyKey === '') {
            $idempotencyKey = bin2hex(random_bytes(16));
            if (class_exists('Session')) {
                \Session::set($sessKey, $idempotencyKey);
            }
        }

        $checkoutCtx = self::prepareCheckoutContext(
            $requestedGateway ?: (function_exists('getSetting') ? (string)getSetting('payment_gateway', 'razorpay') : 'razorpay'),
            $payableAmount,
            (string)$booking['booking_reference'],
            [
                'user_id'         => $userId,
                'booking_id'      => (int)$booking['id'],
                'booking_ref'     => (string)$booking['booking_reference'],
                'type'            => $checkoutType,
                'wallet_credits'  => (string)$walletCreditsApplied,
                'idempotency_key' => $idempotencyKey,
            ]
        );

        return [
            'expired'   => false,
            'view_data' => [
                'secondsRemaining'     => $secondsRemaining,
                'payableAmount'        => $payableAmount,
                'walletPreview'        => $walletPreview,
                'applyWallet'          => $applyWallet,
                'walletCreditsApplied' => $walletCreditsApplied,
                'idempotencyKey'       => $idempotencyKey,
                'gateway'              => $checkoutCtx['gateway'],
                'availableGateways'    => $checkoutCtx['available_gateways'],
                'isMockMode'           => $checkoutCtx['is_mock_mode'],
                'stripePublishableKey' => $checkoutCtx['stripe_publishable_key'],
                'stripeClientSecret'   => $checkoutCtx['stripe_client_secret'],
                'razorpayKeyId'        => $checkoutCtx['razorpay_key_id'],
                'razorpayOrderId'      => $checkoutCtx['razorpay_order_id'],
            ],
        ];
    }
}
