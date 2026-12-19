<?php
/**
 * NexHire - Payment Webhooks Controller
 * 
 * Handles cryptographically authenticated, idempotent server-to-server webhook events
 * from Stripe and Razorpay payment gateways with anti-replay protection, webhook_events
 * deduplication, and transactional subscription lifecycle management.
 */

require_once __DIR__ . '/../Core/Controller.php';

class PaymentWebhookController extends Controller {

    /**
     * Record and deduplicate incoming webhook event atomically (delegated to PaymentService)
     */
    public function recordWebhookEvent(string $gateway, string $eventId, string $eventType, string $rawPayload): array {
        return (new PaymentService())->recordWebhookEvent($gateway, $eventId, $eventType, $rawPayload);
    }

    /**
     * Update webhook event processing status (delegated to PaymentService)
     */
    public function markWebhookEvent(string $gateway, string $eventId, string $status, ?string $errorMessage = null): void {
        (new PaymentService())->markWebhookEvent($gateway, $eventId, $status, $errorMessage);
    }

    protected ?string $rawPayloadOverride = null;
    public ?array $lastWebhookResponse = null;
    public int $lastWebhookStatusCode = 200;

    public function setRawPayload(?string $raw): void {
        $this->rawPayloadOverride = $raw;
    }

    protected function getRawPayload(): string {
        if ($this->rawPayloadOverride !== null) {
            return $this->rawPayloadOverride;
        }
        return (string)file_get_contents('php://input');
    }

    /**
     * Retrieve HTTP request header in a server-agnostic, case-insensitive way
     */
    protected function getHeader(string $name): string {
        $normalized = strtoupper(str_replace('-', '_', $name));
        if (!empty($_SERVER['HTTP_' . $normalized])) {
            return trim((string)$_SERVER['HTTP_' . $normalized]);
        }
        if (!empty($_SERVER[$normalized])) {
            return trim((string)$_SERVER[$normalized]);
        }
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            foreach ($headers as $k => $v) {
                if (strcasecmp($k, $name) === 0) {
                    return trim((string)$v);
                }
            }
        }
        return '';
    }

    /**
     * Check if a webhook secret is missing, too short, or an insecure placeholder
     */
    public function isWeakOrPlaceholderSecret(?string $secret): bool {
        if (!class_exists('\\App\\Services\\WebhookSignatureValidator', false)) {
            $valPath = dirname(__DIR__) . '/Services/WebhookSignatureValidator.php';
            if (file_exists($valPath)) {
                require_once $valPath;
            }
        }
        if (class_exists('\\App\\Services\\WebhookSignatureValidator')) {
            return \App\Services\WebhookSignatureValidator::isWeakOrPlaceholderSecret($secret);
        }

        if ($secret === null || strlen(trim($secret)) < 8) {
            return true;
        }
        $val = strtolower(trim($secret));
        $weak = [
            'secret', '123456', '12345678', 'password', 'changeme',
            'your_webhook_secret', 'your_secret', 'your_stripe_secret',
            'your_razorpay_secret', 'stripe_secret', 'razorpay_secret',
            'placeholder', 'whsec_placeholder', 'rzp_test_placeholder'
        ];
        if (in_array($val, $weak, true)) {
            return true;
        }
        if (str_starts_with($val, 'your_') || str_contains($val, 'placeholder')) {
            return true;
        }
        return false;
    }

    /**
     * Resolve Stripe Webhook Secret with robust fallback chain
     */
    protected function getStripeWebhookSecret(): string {
        $secret = (string)getSetting('stripe_webhook_secret', '');
        if (empty($secret) && function_exists('env')) {
            $secret = (string)env('STRIPE_WEBHOOK_SECRET', '');
        }
        if (empty($secret) && defined('STRIPE_WEBHOOK_SECRET')) {
            $secret = (string)STRIPE_WEBHOOK_SECRET;
        }
        return trim($secret);
    }

    /**
     * Resolve Razorpay Webhook Secret with robust fallback chain
     */
    protected function getRazorpayWebhookSecret(): string {
        $secret = (string)getSetting('razorpay_webhook_secret', '');
        if (empty($secret)) {
            $secret = (string)getSetting('razorpay_key_secret', '');
        }
        if (empty($secret) && function_exists('env')) {
            $secret = (string)env('RAZORPAY_WEBHOOK_SECRET', (string)env('RAZORPAY_KEY_SECRET', ''));
        }
        if (empty($secret) && defined('RAZORPAY_WEBHOOK_SECRET')) {
            $secret = (string)RAZORPAY_WEBHOOK_SECRET;
        } elseif (empty($secret) && defined('RAZORPAY_KEY_SECRET')) {
            $secret = (string)RAZORPAY_KEY_SECRET;
        }
        return trim($secret);
    }

    /**
     * Resolve PhonePe Salt Key with fallback
     */
    protected function getPhonePeSaltKey(): string {
        $key = (string)getSetting('phonepe_salt_key', '');
        if (empty($key) && function_exists('env')) {
            $key = (string)env('PHONEPE_SALT_KEY', '');
        }
        return trim($key);
    }

    /**
     * Resolve PhonePe Salt Index with fallback
     */
    protected function getPhonePeSaltIndex(): string {
        $index = (string)getSetting('phonepe_salt_index', '1');
        if (empty($index) && function_exists('env')) {
            $index = (string)env('PHONEPE_SALT_INDEX', '1');
        }
        return trim($index) ?: '1';
    }

    /**
     * Resolve ATS (Applicant Tracking System) Webhook Secret
     */
    protected function getAtsWebhookSecret(): string {
        $secret = (string)getSetting('ats_webhook_secret', '');
        if (empty($secret) && function_exists('env')) {
            $secret = (string)env('ATS_WEBHOOK_SECRET', '');
        }
        return trim($secret);
    }

    /**
     * Resolve GitHub Webhook Secret
     */
    protected function getGithubWebhookSecret(): string {
        $secret = (string)getSetting('github_webhook_secret', '');
        if (empty($secret) && function_exists('env')) {
            $secret = (string)env('GITHUB_WEBHOOK_SECRET', '');
        }
        return trim($secret);
    }

    /**
     * Resolve Email Delivery / Bounce Webhook Secret
     */
    protected function getEmailWebhookSecret(): string {
        $secret = (string)getSetting('email_webhook_secret', '');
        if (empty($secret) && function_exists('env')) {
            $secret = (string)env('EMAIL_WEBHOOK_SECRET', '');
        }
        return trim($secret);
    }

    /**
     * Handle Stripe Webhooks (POST /webhook/stripe)
     */
    public function handleStripe(): void {
        $ip = class_exists('RateLimiter') ? RateLimiter::getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        if (class_exists('RateLimiter') && !RateLimiter::check('webhook_stripe_' . $ip, 60, 60)) {
            $this->respondWebhook(['error' => 'Too many webhook requests from this source.'], 429);
            return;
        }

        $rawPayload = $this->getRawPayload();
        $sigHeader = $this->getHeader('Stripe-Signature');
        if (empty($sigHeader)) {
            $sigHeader = $this->getHeader('X-Stripe-Signature');
        }
        
        $webhookSecret = $this->getStripeWebhookSecret();
        if (empty($webhookSecret) || $this->isWeakOrPlaceholderSecret($webhookSecret)) {
            $this->respondWebhook(['error' => 'Stripe webhook secret is not configured on server.'], 500);
            return;
        }

        if (empty($sigHeader) || empty($rawPayload)) {
            $this->respondWebhook(['error' => 'Missing Stripe signature header or empty payload.'], 400);
            return;
        }

        // Parse signature header: t=timestamp,v1=signature
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $sigHeader) as $part) {
            $item = explode('=', trim($part), 2);
            if (count($item) === 2) {
                if ($item[0] === 't') {
                    $timestamp = $item[1];
                } elseif ($item[0] === 'v1') {
                    $signatures[] = $item[1];
                }
            }
        }

        if (!$timestamp || !is_numeric($timestamp) || empty($signatures)) {
            $this->respondWebhook(['error' => 'Malformed Stripe-Signature header.'], 400);
            return;
        }

        // Wide signature-header timestamp tolerance (Stripe defines t=); replay protection is atomic by event_id
        $stripeTolerance = class_exists('App\\Services\\WebhookSignatureValidator')
            ? \App\Services\WebhookSignatureValidator::STRIPE_SIGNATURE_TOLERANCE
            : 86400;
        if (abs(time() - (int)$timestamp) > $stripeTolerance) {
            $this->respondWebhook(['error' => 'Webhook signature timestamp expired (possible replay attack).'], 400);
            return;
        }

        // Cryptographic HMAC SHA-256 verification
        $signedPayload = "{$timestamp}.{$rawPayload}";
        $expectedSignature = hash_hmac('sha256', $signedPayload, $webhookSecret);

        $signatureValid = false;
        foreach ($signatures as $sig) {
            if (hash_equals($expectedSignature, $sig)) {
                $signatureValid = true;
                break;
            }
        }

        if (!$signatureValid) {
            logActivity('webhook_auth_failure', 'Invalid Stripe webhook HMAC signature rejected.');
            $this->respondWebhook(['error' => 'Signature verification failed.'], 401);
            return;
        }

        $event = json_decode($rawPayload, true);
        if (!$event || !isset($event['type'])) {
            $this->respondWebhook(['error' => 'Invalid JSON event format.'], 400);
            return;
        }

        $eventId = $event['id'] ?? ('stripe_evt_' . hash('sha256', $rawPayload));
        $eventType = $event['type'];

        // Atomic deduplication check (processed -> skip; failed/stale-processing -> retry; active processing -> 409)
        $dedup = $this->recordWebhookEvent('stripe', $eventId, $eventType, $rawPayload);
        if (!$dedup['allowed']) {
            if (!empty($dedup['in_progress'])) {
                $this->respondWebhook([
                    'status'   => 'in_progress',
                    'message'  => 'Webhook event is currently being processed by another worker.',
                    'event_id' => $eventId,
                ], 409);
                return;
            }
            $this->respondWebhook([
                'status'   => 'already_processed',
                'message'  => 'Duplicate webhook event delivery ignored.',
                'event_id' => $eventId,
            ], 200);
            return;
        }

        try {
            // 1. Payment Success: payment_intent.succeeded
            if ($eventType === 'payment_intent.succeeded') {
                $paymentIntent = $event['data']['object'] ?? [];
                $transactionId = $paymentIntent['id'] ?? null;
                $amountReceived = (int)($paymentIntent['amount_received'] ?? ($paymentIntent['amount'] ?? 0)); // in cents/paise
                $currency = strtolower($paymentIntent['currency'] ?? '');
                $metadata = $paymentIntent['metadata'] ?? [];
                $userId = (int)($metadata['user_id'] ?? 0);
                $planId = (int)($metadata['plan_id'] ?? 0);
                $couponCode = trim($metadata['coupon_code'] ?? '');

                // Ad Marketplace / Profile Boost payment webhook check
                $bookingRef = trim((string)($metadata['booking_ref'] ?? ''));
                $bookingId = (int)($metadata['booking_id'] ?? 0);
                $paymentType = trim((string)($metadata['type'] ?? ($metadata['payment_type'] ?? '')));
                $walletCredits = (float)($metadata['wallet_credits'] ?? 0.0);

                $expectedCurrency = strtolower(class_exists('PaymentService') ? PaymentService::getConfiguredCurrencyCode() : 'INR');
                if ($bookingId > 0 || !empty($bookingRef) || in_array($paymentType, ['ad_promotion', 'candidate_boost', 'ad_booking'], true)) {
                    if ($currency !== $expectedCurrency) {
                        logActivity('webhook_currency_mismatch', "Stripe webhook currency mismatch for ad: expected {$expectedCurrency}, got {$currency}");
                        $this->markWebhookEvent('stripe', $eventId, 'failed', 'Unsupported currency: ' . $currency);
                        $this->respondWebhook(['error' => 'Unsupported currency.'], 400);
                        return;
                    }

                    $result = $this->activateAdBookingFromPayment(
                        $userId,
                        $bookingId,
                        $bookingRef,
                        $amountReceived,
                        (string)$transactionId,
                        'Stripe Gateway',
                        $walletCredits
                    );
                    $status = ($result['status_code'] === 200) ? 'processed' : 'failed';
                    $this->markWebhookEvent('stripe', $eventId, $status, $result['data']['error'] ?? null);
                    $this->respondWebhook($result['data'], $result['status_code']);
                    return;
                }

                if (!$transactionId || !$userId || !$planId) {
                    $this->markWebhookEvent('stripe', $eventId, 'ignored', 'Incomplete metadata');
                    $this->respondWebhook(['status' => 'ignored', 'message' => 'Incomplete metadata in payment_intent.'], 200);
                    return;
                }

                if ($currency !== $expectedCurrency) {
                    logActivity('webhook_currency_mismatch', "Stripe webhook currency mismatch: expected {$expectedCurrency}, got {$currency}");
                    $this->markWebhookEvent('stripe', $eventId, 'failed', 'Unsupported currency: ' . $currency);
                    $this->respondWebhook(['error' => 'Unsupported currency.'], 400);
                    return;
                }

                $result = $this->activateSubscriptionFromPayment(
                    $userId,
                    $planId,
                    $amountReceived,
                    $transactionId,
                    'Stripe Gateway',
                    $couponCode,
                    $walletCredits,
                    $transactionId
                );

                $status = ($result['status_code'] === 200) ? 'processed' : 'failed';
                $this->markWebhookEvent('stripe', $eventId, $status, $result['data']['error'] ?? null);
                $this->respondWebhook($result['data'], $result['status_code']);
                return;
            }

            // 2. Payment Failure: payment_intent.payment_failed
            if ($eventType === 'payment_intent.payment_failed') {
                $paymentIntent = $event['data']['object'] ?? [];
                $transactionId = $paymentIntent['id'] ?? null;
                $metadata = $paymentIntent['metadata'] ?? [];
                $userId = (int)($metadata['user_id'] ?? 0);
                $errorMsg = $paymentIntent['last_payment_error']['message'] ?? 'Payment failed at Stripe gateway.';

                $result = $this->processPaymentFailureFromWebhook($userId, $transactionId, 'Stripe Gateway', $errorMsg);
                $this->markWebhookEvent('stripe', $eventId, ($result['status_code'] < 400 ? 'processed' : 'failed'), $result['data']['error'] ?? null);
                $this->respondWebhook($result['data'], $result['status_code']);
                return;
            }

            // 3. Refund: charge.refunded / payment_intent.refunded
            if (in_array($eventType, ['charge.refunded', 'payment_intent.refunded'], true)) {
                $charge = $event['data']['object'] ?? [];
                $transactionId = $charge['payment_intent'] ?? ($charge['id'] ?? null);
                $amountRefunded = (float)(($charge['amount_refunded'] ?? 0) / 100);

                $result = $this->processRefundFromWebhook($transactionId, $amountRefunded, 'Stripe Gateway');
                $this->markWebhookEvent('stripe', $eventId, ($result['status_code'] === 200 ? 'processed' : 'failed'), $result['data']['error'] ?? null);
                $this->respondWebhook($result['data'], $result['status_code']);
                return;
            }

            // 4. Subscription Cancelled: customer.subscription.deleted
            if ($eventType === 'customer.subscription.deleted') {
                $subObject = $event['data']['object'] ?? [];
                $subId = $subObject['id'] ?? '';
                $result = $this->processSubscriptionCancellationFromWebhook($subId, 'Stripe Gateway');
                $this->markWebhookEvent('stripe', $eventId, 'processed');
                $this->respondWebhook($result['data'], $result['status_code']);
                return;
            }

            // Acknowledge unhandled event types cleanly
            $this->markWebhookEvent('stripe', $eventId, 'ignored', 'Unhandled event type: ' . $eventType);
            $this->respondWebhook(['status' => 'acknowledged', 'event' => $eventType], 200);
        } catch (\Throwable $e) {
            $this->markWebhookEvent('stripe', $eventId, 'failed', $e->getMessage());
            $this->respondWebhook(['error' => 'Webhook fulfillment error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Handle Razorpay Webhooks (POST /webhook/razorpay)
     */
    public function handleRazorpay(): void {
        $ip = class_exists('RateLimiter') ? RateLimiter::getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        if (class_exists('RateLimiter') && !RateLimiter::check('webhook_razorpay_' . $ip, 60, 60)) {
            $this->respondWebhook(['error' => 'Too many webhook requests from this source.'], 429);
            return;
        }

        $rawPayload = $this->getRawPayload();
        $sigHeader = $this->getHeader('X-Razorpay-Signature');
        if (empty($sigHeader)) {
            $sigHeader = $this->getHeader('Razorpay-Signature');
        }

        $webhookSecret = $this->getRazorpayWebhookSecret();
        if (empty($webhookSecret) || $this->isWeakOrPlaceholderSecret($webhookSecret)) {
            $this->respondWebhook(['error' => 'Razorpay webhook secret is not configured on server.'], 500);
            return;
        }

        if (empty($sigHeader) || empty($rawPayload)) {
            $this->respondWebhook(['error' => 'Missing Razorpay signature header or empty payload.'], 400);
            return;
        }

        // Cryptographic HMAC SHA-256 verification via Razorpay adapter
        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        $paymentService = PaymentService::forGateway('razorpay');
        if (!$paymentService->verifyWebhookSignature($rawPayload, $sigHeader, $webhookSecret)) {
            logActivity('webhook_auth_failure', 'Invalid Razorpay webhook HMAC signature rejected.');
            $this->respondWebhook(['error' => 'Signature verification failed.'], 401);
            return;
        }

        $event = json_decode($rawPayload, true);
        if (!$event || !isset($event['event'])) {
            $this->respondWebhook(['error' => 'Invalid JSON event format.'], 400);
            return;
        }

        // Replay protection is enforced atomically via webhook_events(gateway, event_id),
        // NOT by rejecting delayed webhook deliveries past 300s.
        $eventType = $event['event'];
        $headerEventId = $this->getHeader('X-Razorpay-Event-Id');
        $eventId = $headerEventId !== '' ? $headerEventId : ($event['id'] ?? ('rzp_evt_' . hash('sha256', $rawPayload)));

        // Atomic deduplication check
        $dedup = $this->recordWebhookEvent('razorpay', $eventId, $eventType, $rawPayload);
        if (!$dedup['allowed']) {
            if (!empty($dedup['in_progress'])) {
                $this->respondWebhook([
                    'status'   => 'in_progress',
                    'message'  => 'Webhook event is currently being processed by another worker.',
                    'event_id' => $eventId,
                ], 409);
                return;
            }
            $this->respondWebhook([
                'status'   => 'already_processed',
                'message'  => 'Duplicate webhook event delivery ignored.',
                'event_id' => $eventId,
            ], 200);
            return;
        }

        try {
            // Do NOT activate on 'payment.authorized' — require explicit capture first
            if ($eventType === 'payment.authorized') {
                $paymentEntity = $event['payload']['payment']['entity'] ?? [];
                $ordId = trim((string)($paymentEntity['order_id'] ?? ''));
                if ($ordId !== '') {
                    (new PaymentService())->markOrderAuthorizedPending('razorpay', $ordId);
                }
                $this->markWebhookEvent('razorpay', $eventId, 'processed', 'Payment authorized only; waiting for capture before activation.');
                $this->respondWebhook(['status' => 'awaiting_capture', 'message' => 'Authorized payment requires capture before activation.'], 200);
                return;
            }

            // 1. Payment Success: payment.captured or order.paid
            if (in_array($eventType, ['payment.captured', 'order.paid'], true)) {
                $paymentEntity = $event['payload']['payment']['entity'] ?? [];
                $orderEntity = $event['payload']['order']['entity'] ?? [];
                $payStatus = strtolower((string)($paymentEntity['status'] ?? 'captured'));
                if ($payStatus === 'authorized') {
                    $this->markWebhookEvent('razorpay', $eventId, 'ignored', 'Order/payment status still authorized, not captured.');
                    $this->respondWebhook(['status' => 'awaiting_capture', 'message' => 'Payment not captured yet.'], 200);
                    return;
                }

                $transactionId = $paymentEntity['id'] ?? null;
                $gatewayOrderId = trim((string)($paymentEntity['order_id'] ?? ($orderEntity['id'] ?? '')));
                $amountReceived = (int)($paymentEntity['amount'] ?? ($orderEntity['amount_paid'] ?? 0)); // in paise
                $currency = strtolower((string)($paymentEntity['currency'] ?? ($orderEntity['currency'] ?? '')));
                $notes = array_merge(
                    is_array($orderEntity['notes'] ?? null) ? $orderEntity['notes'] : [],
                    is_array($paymentEntity['notes'] ?? null) ? $paymentEntity['notes'] : []
                );
                $userId = (int)($notes['user_id'] ?? 0);
                $planId = (int)($notes['plan_id'] ?? 0);
                $couponCode = trim((string)($notes['coupon_code'] ?? ''));
                $walletCredits = (float)($notes['wallet_credits'] ?? 0.0);

                // Ad Marketplace / Profile Boost payment webhook check
                $bookingRef = trim((string)($notes['booking_ref'] ?? ''));
                $bookingId = (int)($notes['booking_id'] ?? 0);
                $paymentType = trim((string)($notes['type'] ?? ($notes['payment_type'] ?? '')));

                $expectedCurrency = strtolower(class_exists('PaymentService') ? PaymentService::getConfiguredCurrencyCode() : 'INR');
                if ($bookingId > 0 || !empty($bookingRef) || in_array($paymentType, ['ad_promotion', 'candidate_boost', 'ad_booking'], true)) {
                    if ($currency !== $expectedCurrency) {
                        logActivity('webhook_currency_mismatch', "Razorpay webhook currency mismatch for ad: expected {$expectedCurrency}, got {$currency}");
                        $this->markWebhookEvent('razorpay', $eventId, 'failed', 'Unsupported currency: ' . $currency);
                        $this->respondWebhook(['error' => 'Unsupported currency.'], 400);
                        return;
                    }

                    $result = $this->activateAdBookingFromPayment(
                        $userId,
                        $bookingId,
                        $bookingRef,
                        $amountReceived,
                        (string)$transactionId,
                        'Razorpay Gateway',
                        $walletCredits
                    );
                    $status = ($result['status_code'] === 200) ? 'processed' : 'failed';
                    $this->markWebhookEvent('razorpay', $eventId, $status, $result['data']['error'] ?? null);
                    $this->respondWebhook($result['data'], $result['status_code']);
                    return;
                }

                if (!$transactionId || !$userId || !$planId) {
                    $this->markWebhookEvent('razorpay', $eventId, 'ignored', 'Incomplete notes metadata');
                    $this->respondWebhook(['status' => 'ignored', 'message' => 'Incomplete notes metadata in Razorpay payment.'], 200);
                    return;
                }

                if ($currency !== $expectedCurrency) {
                    logActivity('webhook_currency_mismatch', "Razorpay webhook currency mismatch: expected {$expectedCurrency}, got {$currency}");
                    $this->markWebhookEvent('razorpay', $eventId, 'failed', 'Unsupported currency: ' . $currency);
                    $this->respondWebhook(['error' => 'Unsupported currency.'], 400);
                    return;
                }

                $result = $this->activateSubscriptionFromPayment(
                    $userId,
                    $planId,
                    $amountReceived,
                    (string)$transactionId,
                    'Razorpay Gateway',
                    $couponCode,
                    $walletCredits,
                    $gatewayOrderId !== '' ? $gatewayOrderId : null
                );

                $status = ($result['status_code'] === 200) ? 'processed' : 'failed';
                $this->markWebhookEvent('razorpay', $eventId, $status, $result['data']['error'] ?? null);
                $this->respondWebhook($result['data'], $result['status_code']);
                return;
            }

            // 2. Payment Failure: payment.failed
            if ($eventType === 'payment.failed') {
                $paymentEntity = $event['payload']['payment']['entity'] ?? [];
                $transactionId = $paymentEntity['id'] ?? null;
                $notes = $paymentEntity['notes'] ?? [];
                $userId = (int)($notes['user_id'] ?? 0);
                $errorDesc = $paymentEntity['error_description'] ?? 'Payment failed at Razorpay.';

                $result = $this->processPaymentFailureFromWebhook($userId, $transactionId, 'Razorpay Gateway', $errorDesc);
                $this->markWebhookEvent('razorpay', $eventId, ($result['status_code'] < 400 ? 'processed' : 'failed'), $result['data']['error'] ?? null);
                $this->respondWebhook($result['data'], $result['status_code']);
                return;
            }

            // 3. Refund: refund.processed / payment.refunded
            if (in_array($eventType, ['refund.processed', 'payment.refunded'], true)) {
                $refundEntity = $event['payload']['refund']['entity'] ?? [];
                $paymentEntity = $event['payload']['payment']['entity'] ?? [];
                $transactionId = $refundEntity['payment_id'] ?? ($paymentEntity['id'] ?? null);
                $amountRefunded = (float)(($refundEntity['amount'] ?? ($paymentEntity['amount_refunded'] ?? 0)) / 100);

                $result = $this->processRefundFromWebhook($transactionId, $amountRefunded, 'Razorpay Gateway');
                $this->markWebhookEvent('razorpay', $eventId, ($result['status_code'] === 200 ? 'processed' : 'failed'), $result['data']['error'] ?? null);
                $this->respondWebhook($result['data'], $result['status_code']);
                return;
            }

            // 4. Subscription Cancelled: subscription.cancelled
            if ($eventType === 'subscription.cancelled') {
                $subEntity = $event['payload']['subscription']['entity'] ?? [];
                $subId = $subEntity['id'] ?? '';
                $result = $this->processSubscriptionCancellationFromWebhook($subId, 'Razorpay Gateway');
                $this->markWebhookEvent('razorpay', $eventId, 'processed');
                $this->respondWebhook($result['data'], $result['status_code']);
                return;
            }

            // Acknowledge other event types cleanly
            $this->markWebhookEvent('razorpay', $eventId, 'ignored', 'Unhandled event: ' . $eventType);
            $this->respondWebhook(['status' => 'acknowledged', 'event' => $eventType], 200);
        } catch (\Throwable $e) {
            $this->markWebhookEvent('razorpay', $eventId, 'failed', $e->getMessage());
            $this->respondWebhook(['error' => 'Webhook fulfillment error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Handle PhonePe Webhooks (POST /webhook/phonepe)
     */
    public function handlePhonePe(): void {
        $ip = class_exists('RateLimiter') ? RateLimiter::getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        if (class_exists('RateLimiter') && !RateLimiter::check('webhook_phonepe_' . $ip, 60, 60)) {
            $this->respondWebhook(['error' => 'Too many webhook requests from this source.'], 429);
            return;
        }

        $rawPayload = $this->getRawPayload();
        $sigHeader = $this->getHeader('X-VERIFY');

        $saltKey = $this->getPhonePeSaltKey();
        $saltIndex = $this->getPhonePeSaltIndex();

        if (empty($saltKey) || $this->isWeakOrPlaceholderSecret($saltKey)) {
            $this->respondWebhook(['error' => 'PhonePe webhook salt key is not configured on server.'], 500);
            return;
        }

        if (empty($sigHeader) || empty($rawPayload)) {
            $this->respondWebhook(['error' => 'Missing PhonePe signature header or empty payload.'], 400);
            return;
        }

        $parts = explode('###', trim($sigHeader));
        if (count($parts) !== 2) {
            $this->respondWebhook(['error' => 'Malformed PhonePe X-VERIFY header.'], 400);
            return;
        }

        [$receivedChecksum, $receivedIndex] = $parts;
        if ($receivedIndex !== $saltIndex) {
            logActivity('webhook_auth_failure', "PhonePe salt index mismatch: expected {$saltIndex}, got {$receivedIndex}");
            $this->respondWebhook(['error' => 'Signature verification failed (salt index mismatch).'], 401);
            return;
        }

        // PhonePe sends { "response": "<base64_payload>" } or raw base64 string
        $json = json_decode($rawPayload, true);
        $responseString = (is_array($json) && !empty($json['response'])) ? (string)$json['response'] : $rawPayload;

        // Cryptographic SHA-256 verification: sha256(responseString + saltKey)
        $expectedChecksum = hash('sha256', $responseString . $saltKey);
        if (!hash_equals($expectedChecksum, $receivedChecksum)) {
            logActivity('webhook_auth_failure', 'Invalid PhonePe webhook checksum signature rejected.');
            $this->respondWebhook(['error' => 'Signature verification failed.'], 401);
            return;
        }

        // Decode inner payload
        $decoded = (is_array($json) && !empty($json['response']))
            ? json_decode(base64_decode($responseString), true)
            : ($json ?: json_decode($rawPayload, true));

        if (!$decoded || !is_array($decoded)) {
            $this->respondWebhook(['error' => 'Invalid JSON event format.'], 400);
            return;
        }

        $success = !empty($decoded['success']) && (($decoded['code'] ?? '') === 'PAYMENT_SUCCESS');
        $data = $decoded['data'] ?? [];
        $merchantTransactionId = $data['merchantTransactionId'] ?? ($data['transactionId'] ?? ('pp_evt_' . hash('sha256', $rawPayload)));
        $eventId = 'pp_' . $merchantTransactionId;
        $eventType = $decoded['code'] ?? ($success ? 'PAYMENT_SUCCESS' : 'PAYMENT_ERROR');

        // Replay protection is enforced atomically via webhook_events(gateway, event_id),
        // not by rejecting delayed PhonePe callbacks after 300s.
        $dedup = $this->recordWebhookEvent('phonepe', $eventId, $eventType, $rawPayload);
        if (!$dedup['allowed']) {
            if (!empty($dedup['in_progress'])) {
                $this->respondWebhook([
                    'status'   => 'in_progress',
                    'message'  => 'Webhook event is currently being processed by another worker.',
                    'event_id' => $eventId,
                ], 409);
                return;
            }
            $this->respondWebhook([
                'status'   => 'already_processed',
                'message'  => 'Duplicate webhook event delivery ignored.',
                'event_id' => $eventId,
            ], 200);
            return;
        }

        try {
            if ($success) {
                $amountPaise = (int)($data['amount'] ?? 0);
                $gatewayTxnId = (string)($data['transactionId'] ?? $merchantTransactionId);
                $expectedCurrency = strtolower(class_exists('PaymentService') ? PaymentService::getConfiguredCurrencyCode() : 'INR');
                if ($expectedCurrency !== 'inr') {
                    $this->markWebhookEvent('phonepe', $eventId, 'failed', 'PhonePe currency mismatch');
                    $this->respondWebhook(['error' => 'Unsupported currency for PhonePe.'], 400);
                    return;
                }

                require_once dirname(__DIR__) . '/Services/PaymentService.php';
                $cachedCtx = PaymentService::getPendingPhonePeContext((string)$merchantTransactionId);

                $metadata = $data['merchantOrderId'] ?? ($data['param1'] ?? []);
                if (is_string($metadata)) {
                    $metadata = json_decode($metadata, true) ?: [];
                }
                if (!is_array($metadata)) {
                    $metadata = [];
                }
                if ($cachedCtx) {
                    $metadata = array_merge($cachedCtx, $metadata);
                }

                $userId = (int)($metadata['user_id'] ?? 0);
                $planId = (int)($metadata['plan_id'] ?? 0);
                $bookingId = (int)($metadata['booking_id'] ?? 0);
                $bookingRef = trim((string)($metadata['booking_ref'] ?? ''));
                $couponCode = trim((string)($metadata['coupon'] ?? ($metadata['coupon_code'] ?? '')));
                $walletCredits = (float)($metadata['wallet_credits'] ?? 0.0);

                if ($bookingId > 0 || $bookingRef !== '') {
                    $result = $this->activateAdBookingFromPayment(
                        $userId,
                        $bookingId,
                        $bookingRef,
                        $amountPaise,
                        $gatewayTxnId,
                        'PhonePe Gateway',
                        $walletCredits
                    );
                    $status = ($result['status_code'] === 200) ? 'processed' : 'failed';
                    $this->markWebhookEvent('phonepe', $eventId, $status, $result['data']['error'] ?? null);
                    $this->respondWebhook($result['data'], $result['status_code']);
                    return;
                }

                if ($userId > 0 && $planId > 0) {
                    $result = $this->activateSubscriptionFromPayment(
                        $userId,
                        $planId,
                        $amountPaise,
                        $gatewayTxnId,
                        'PhonePe Gateway',
                        $couponCode,
                        $walletCredits,
                        (string)$merchantTransactionId
                    );
                    $status = ($result['status_code'] === 200) ? 'processed' : 'failed';
                    $this->markWebhookEvent('phonepe', $eventId, $status, $result['data']['error'] ?? null);
                    $this->respondWebhook($result['data'], $result['status_code']);
                    return;
                }

                $this->markWebhookEvent('phonepe', $eventId, 'processed');
                $this->respondWebhook(['status' => 'success', 'message' => 'PhonePe payment verified.'], 200);
                return;
            }

            // Failed payment
            $failRes = $this->processPaymentFailureFromWebhook(0, (string)$merchantTransactionId, 'PhonePe Gateway', (string)($decoded['message'] ?? 'Payment failed'));
            $this->markWebhookEvent('phonepe', $eventId, 'processed', $decoded['message'] ?? 'Payment failed');
            $this->respondWebhook($failRes['data'], $failRes['status_code']);
        } catch (\Throwable $e) {
            $this->markWebhookEvent('phonepe', $eventId, 'failed', $e->getMessage());
            $this->respondWebhook(['error' => 'PhonePe webhook fulfillment error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Common Idempotent, Transactional Subscription Activator (delegated to PaymentService)
     */
    public function activateSubscriptionFromPayment(
        int $userId,
        int $planId,
        int $amountReceivedInPaise,
        string $transactionId,
        string $gatewayMethod,
        string $couponCode = '',
        float $walletCreditsRequested = 0.0,
        ?string $gatewayOrderId = null
    ): array {
        return (new PaymentService())->activateSubscriptionFromPayment(
            $userId,
            $planId,
            $amountReceivedInPaise,
            $transactionId,
            $gatewayMethod,
            $couponCode,
            $walletCreditsRequested,
            $gatewayOrderId
        );
    }

    /**
     * Handle payment failure event from webhook (delegated to PaymentService)
     */
    public function processPaymentFailureFromWebhook(int $userId, ?string $transactionId, string $gatewayMethod, string $reason = ''): array {
        return (new PaymentService())->processPaymentFailureFromWebhook($userId, $transactionId, $gatewayMethod, $reason);
    }

    /**
     * Handle refund event from webhook (delegated to PaymentService)
     */
    public function processRefundFromWebhook(?string $transactionId, float $refundAmount, string $gatewayMethod): array {
        return (new PaymentService())->processRefundFromWebhook($transactionId, $refundAmount, $gatewayMethod);
    }

    /**
     * Handle subscription cancellation event from webhook (delegated to PaymentService)
     */
    public function processSubscriptionCancellationFromWebhook(string $identifier, string $gatewayMethod): array {
        return (new PaymentService())->processSubscriptionCancellationFromWebhook($identifier, $gatewayMethod);
    }

    /**
     * Activate Ad Booking / Profile Boost from Webhook (delegated to PaymentService)
     */
    protected function activateAdBookingFromPayment(
        int $userId,
        int $bookingId,
        string $bookingRef,
        int $amountReceived,
        string $transactionId,
        string $gateway,
        float $walletCreditsRequested = 0.0
    ): array {
        return (new PaymentService())->activateAdBookingFromPayment(
            $userId,
            $bookingId,
            $bookingRef,
            $amountReceived,
            $transactionId,
            $gateway,
            $walletCreditsRequested
        );
    }

    /**
     * Handle Inbound ATS (Applicant Tracking System) Webhooks (POST /webhook/ats)
     * Cryptographically verifies HMAC-SHA256 signature BEFORE modifying application state.
     */
    public function handleAts(): void {
        $rawPayload = $this->getRawPayload();
        $sigHeader = $this->getHeader('X-ATS-Signature-256');
        if (empty($sigHeader)) {
            $sigHeader = $this->getHeader('X-NexHire-Signature-256');
        }
        if (empty($sigHeader)) {
            $sigHeader = $this->getHeader('X-Signature-256');
        }

        $timestamp = $this->getHeader('X-ATS-Timestamp');
        if (empty($timestamp)) {
            $timestamp = $this->getHeader('X-NexHire-Timestamp');
        }

        $secret = $this->getAtsWebhookSecret();
        if (empty($secret) || $this->isWeakOrPlaceholderSecret($secret)) {
            $this->respondWebhook(['error' => 'ATS webhook secret is not configured on server.'], 500);
            return;
        }

        if (empty($sigHeader) || empty($rawPayload)) {
            $this->respondWebhook(['error' => 'Missing ATS signature header or empty payload.'], 400);
            return;
        }

        if (empty($timestamp) || !is_numeric($timestamp)) {
            $this->respondWebhook(['error' => 'Missing or invalid timestamp header (anti-replay violation).'], 400);
            return;
        }

        if (abs(time() - (int)$timestamp) > 300) {
            logActivity('webhook_replay_rejected', 'ATS webhook timestamp expired: drift=' . abs(time() - (int)$timestamp) . 's');
            $this->respondWebhook(['error' => 'Webhook signature timestamp expired (possible replay attack).'], 400);
            return;
        }

        // Cryptographic HMAC SHA-256 verification (constant-time)
        $signedPayload = "{$timestamp}.{$rawPayload}";
        $expectedSignature = hash_hmac('sha256', $signedPayload, $secret);

        if (!hash_equals($expectedSignature, $sigHeader)) {
            logActivity('webhook_auth_failure', 'Invalid ATS webhook HMAC signature rejected.');
            $this->respondWebhook(['error' => 'Signature verification failed.'], 401);
            return;
        }

        // ONLY AFTER SIGNATURE IS VERIFIED: deserialize and mutate application status
        $event = json_decode($rawPayload, true);
        if (!$event || !is_array($event)) {
            $this->respondWebhook(['error' => 'Invalid JSON event format.'], 400);
            return;
        }

        $eventId = $event['event_id'] ?? ('ats_evt_' . hash('sha256', $rawPayload));
        $eventType = $event['event'] ?? ($event['type'] ?? 'application.status_update');

        $dedup = $this->recordWebhookEvent('ats', $eventId, $eventType, $rawPayload);
        if (!$dedup['allowed']) {
            $this->respondWebhook([
                'status' => 'already_processed',
                'message' => 'Duplicate webhook event delivery ignored.',
                'event_id' => $eventId
            ], 200);
            return;
        }

        $appId = (int)($event['application_id'] ?? 0);
        $newStatus = trim((string)($event['status'] ?? ''));

        $allowedStatuses = ['applied', 'submitted', 'under_review', 'shortlisted', 'interview', 'interview_scheduled', 'rejected', 'selected', 'offered', 'hired', 'withdrawn'];
        if ($appId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
            $this->markWebhookEvent('ats', $eventId, 'failed', 'Invalid application ID or target status');
            $this->respondWebhook(['error' => 'Invalid application ID or target status.'], 400);
            return;
        }

        $appModel = new Application();
        $app = $appModel->findById($appId);

        if (!$app) {
            $this->markWebhookEvent('ats', $eventId, 'failed', 'Application not found');
            $this->respondWebhook(['error' => 'Application ID ' . $appId . ' does not exist.'], 404);
            return;
        }

        $appModel->update($appId, ['status' => $newStatus]);

        logActivity('webhook_ats_status_update', "Updated application #{$appId} status to '{$newStatus}' via authenticated ATS webhook");
        $this->markWebhookEvent('ats', $eventId, 'processed');

        $this->respondWebhook([
            'status' => 'success',
            'message' => 'Application status updated.',
            'application_id' => $appId,
            'new_status' => $newStatus
        ], 200);
    }

    /**
     * Handle Inbound GitHub Webhooks (POST /webhook/github)
     * Cryptographically verifies X-Hub-Signature-256 before processing deployment / repo events.
     */
    public function handleGithub(): void {
        $rawPayload = $this->getRawPayload();
        $sigHeader = $this->getHeader('X-Hub-Signature-256');

        $secret = $this->getGithubWebhookSecret();
        if (empty($secret) || $this->isWeakOrPlaceholderSecret($secret)) {
            $this->respondWebhook(['error' => 'GitHub webhook secret is not configured on server.'], 500);
            return;
        }

        if (empty($sigHeader) || empty($rawPayload)) {
            $this->respondWebhook(['error' => 'Missing GitHub signature header or empty payload.'], 400);
            return;
        }

        if (!str_starts_with($sigHeader, 'sha256=')) {
            $this->respondWebhook(['error' => 'Malformed X-Hub-Signature-256 header (must start with sha256=).'], 400);
            return;
        }

        $receivedHash = substr($sigHeader, 7);
        $expectedHash = hash_hmac('sha256', $rawPayload, $secret);

        if (!hash_equals($expectedHash, $receivedHash)) {
            logActivity('webhook_auth_failure', 'Invalid GitHub webhook HMAC signature rejected.');
            $this->respondWebhook(['error' => 'Signature verification failed.'], 401);
            return;
        }

        // ONLY AFTER SIGNATURE IS VERIFIED
        $githubEvent = $this->getHeader('X-GitHub-Event') ?: 'push';
        if ($githubEvent === 'ping') {
            $this->respondWebhook(['status' => 'success', 'message' => 'pong'], 200);
            return;
        }

        $eventId = $this->getHeader('X-GitHub-Delivery') ?: ('gh_evt_' . hash('sha256', $rawPayload));

        $dedup = $this->recordWebhookEvent('github', $eventId, $githubEvent, $rawPayload);
        if (!$dedup['allowed']) {
            $this->respondWebhook([
                'status' => 'already_processed',
                'message' => 'Duplicate webhook event delivery ignored.',
                'event_id' => $eventId
            ], 200);
            return;
        }

        logActivity('webhook_github_event', "Received authenticated GitHub event: {$githubEvent} ({$eventId})");
        $this->markWebhookEvent('github', $eventId, 'processed');

        $this->respondWebhook([
            'status' => 'success',
            'event' => $githubEvent,
            'message' => 'GitHub webhook signature verified and event recorded.'
        ], 200);
    }

    /**
     * Handle Inbound Email Delivery / Bounce Webhooks (POST /webhook/email)
     * Cryptographically verifies HMAC signature BEFORE updating delivery/bounce status.
     */
    public function handleEmail(): void {
        $rawPayload = $this->getRawPayload();
        $sigHeader = $this->getHeader('X-Email-Signature-256');
        if (empty($sigHeader)) {
            $sigHeader = $this->getHeader('X-Webhook-Signature');
        }

        $timestamp = $this->getHeader('X-Webhook-Timestamp');
        if (empty($timestamp)) {
            $timestamp = $this->getHeader('X-Email-Timestamp');
        }

        $secret = $this->getEmailWebhookSecret();
        if (empty($secret) || $this->isWeakOrPlaceholderSecret($secret)) {
            $this->respondWebhook(['error' => 'Email webhook secret is not configured on server.'], 500);
            return;
        }

        if (empty($sigHeader) || empty($rawPayload)) {
            $this->respondWebhook(['error' => 'Missing email signature header or empty payload.'], 400);
            return;
        }

        if (empty($timestamp) || !is_numeric($timestamp)) {
            $this->respondWebhook(['error' => 'Missing or invalid timestamp header (anti-replay violation).'], 400);
            return;
        }

        if (abs(time() - (int)$timestamp) > 300) {
            logActivity('webhook_replay_rejected', 'Email webhook timestamp expired: drift=' . abs(time() - (int)$timestamp) . 's');
            $this->respondWebhook(['error' => 'Webhook signature timestamp expired (possible replay attack).'], 400);
            return;
        }

        $signedPayload = "{$timestamp}.{$rawPayload}";
        $expectedSignature = hash_hmac('sha256', $signedPayload, $secret);

        if (!hash_equals($expectedSignature, $sigHeader)) {
            logActivity('webhook_auth_failure', 'Invalid email webhook HMAC signature rejected.');
            $this->respondWebhook(['error' => 'Signature verification failed.'], 401);
            return;
        }

        // ONLY AFTER SIGNATURE IS VERIFIED
        $event = json_decode($rawPayload, true);
        if (!$event || !is_array($event)) {
            $this->respondWebhook(['error' => 'Invalid JSON event format.'], 400);
            return;
        }

        $eventId = $event['event_id'] ?? ('email_evt_' . hash('sha256', $rawPayload));
        $eventType = $event['event'] ?? ($event['type'] ?? 'delivery');

        $dedup = $this->recordWebhookEvent('email', $eventId, $eventType, $rawPayload);
        if (!$dedup['allowed']) {
            $this->respondWebhook([
                'status' => 'already_processed',
                'message' => 'Duplicate webhook event delivery ignored.',
                'event_id' => $eventId
            ], 200);
            return;
        }

        logActivity('webhook_email_event', "Recorded authenticated email event: {$eventType} ({$eventId})");
        $this->markWebhookEvent('email', $eventId, 'processed');

        $this->respondWebhook([
            'status' => 'success',
            'message' => 'Email webhook signature verified and event recorded.'
        ], 200);
    }

    /**
     * Send Webhook JSON response and exit cleanly (unless running in unit test)
     */
    protected function respondWebhook(array $data, int $statusCode = 200): void {
        $this->lastWebhookResponse = $data;
        $this->lastWebhookStatusCode = $statusCode;
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($data);
        if (!defined('IN_UNIT_TEST')) {
            exit;
        }
    }
}

// Global class alias for unified naming
if (!class_exists('WebhookController', false)) {
    class_alias('PaymentWebhookController', 'WebhookController');
}
