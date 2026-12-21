<?php
/**
 * NexHire - Payment Service
 * Encapsulates order generation, signature verification, transactions,
 * idempotent webhook processing, and refunds via PaymentGatewayInterface.
 */

use App\Contracts\PaymentGatewayInterface;

require_once __DIR__ . '/Payment/PaymentGatewayCheckoutTrait.php';
require_once __DIR__ . '/Payment/PaymentRefundTrait.php';

class PaymentService {

    use PaymentGatewayCheckoutTrait;
    use PaymentRefundTrait;

    public const PAID_STATUSES = ['paid', 'success', 'completed', 'captured', 'succeeded'];

    protected ?PDO $db = null;
    protected ?PaymentGatewayInterface $gateway = null;
    protected bool $injectedGateway = false;
    private static array $tableColumnsCache = [];

    public function __construct(?PDO $db = null, ?PaymentGatewayInterface $gateway = null) {
        $this->db = $db;
        $this->gateway = $gateway;
        $this->injectedGateway = ($gateway !== null);
    }

    public static function clearSchemaCache(): void {
        self::$tableColumnsCache = [];
    }

    public static function isPaidStatus(?string $status): bool {
        return in_array(strtolower(trim((string)$status)), self::PAID_STATUSES, true);
    }

    public static function normalizeStatus(string $rawStatus): string {
        return match (strtolower(trim($rawStatus))) {
            'created'                                       => 'created',
            'paid', 'success', 'completed', 'captured', 'succeeded' => 'paid',
            'refund_pending'                                => 'refund_pending',
            'refund_failed'                                 => 'refund_failed',
            'refunded'                                      => 'refunded',
            'failed'                                        => 'failed',
            default                                         => 'pending',
        };
    }

    public static function tableHasColumn(PDO $db, string $table, string $column): bool {
        $driver = (string)$db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $dbKey = '';
        if ($driver !== 'sqlite') {
            try {
                $dbKey = (string)$db->query("SELECT DATABASE()")->fetchColumn();
            } catch (\Throwable $e) {
                $dbKey = 'mysql';
            }
        }
        $cacheKey = $driver . '|' . $dbKey . '|' . $table;
        if (!isset(self::$tableColumnsCache[$cacheKey])) {
            $cols = [];
            try {
                if ($driver === 'sqlite') {
                    $rows = $db->query("PRAGMA table_info(`{$table}`)")->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as $r) {
                        if (!empty($r['name'])) {
                            $cols[strtolower((string)$r['name'])] = true;
                        }
                    }
                } else {
                    $rows = $db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as $r) {
                        if (!empty($r['Field'])) {
                            $cols[strtolower((string)$r['Field'])] = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                $cols = [];
            }
            self::$tableColumnsCache[$cacheKey] = $cols;
        }
        return !empty(self::$tableColumnsCache[$cacheKey][strtolower($column)]);
    }

    public static function generateUniqueInvoiceNumber(PDO $db): string {
        $hasInvCol = self::tableHasColumn($db, 'payments', 'invoice_number');
        for ($i = 0; $i < 5; $i++) {
            $candidate = 'INV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            if (!$hasInvCol) {
                return $candidate;
            }
            $chk = $db->prepare("SELECT 1 FROM payments WHERE invoice_number = ? LIMIT 1");
            $chk->execute([$candidate]);
            if (!$chk->fetchColumn()) {
                return $candidate;
            }
        }
        return 'INV-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(5)));
    }

    public static function notifyAdminsPaymentAlert(string $title, string $message, string $link = '/admin/payments/attention', ?string $emailBody = null): void {
        try {
            if (class_exists('Notification')) {
                (new \Notification())->sendToAdmins($title, $message, 'billing_alert', $link, 'fa-exclamation-triangle');
            }
        } catch (\Throwable $e) {
            error_log('PaymentService::notifyAdminsPaymentAlert in-app failed: ' . $e->getMessage());
        }

        if ($emailBody !== null && $emailBody !== '' && class_exists('Mailer')) {
            try {
                $adminEmails = [];
                $db = getDB();
                $rows = $db->query("SELECT email, full_name FROM users WHERE role = 'admin' AND status = 'active' LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    if (!empty($r['email']) && filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
                        $adminEmails[] = $r;
                    }
                }
                if (empty($adminEmails) && function_exists('getSetting')) {
                    $fallback = trim((string)getSetting('admin_email', getSetting('contact_email', '')));
                    if ($fallback !== '' && filter_var($fallback, FILTER_VALIDATE_EMAIL)) {
                        $adminEmails[] = ['email' => $fallback, 'full_name' => 'Administrator'];
                    }
                }
                foreach ($adminEmails as $adm) {
                    \Mailer::queue((string)$adm['email'], (string)($adm['full_name'] ?? 'Admin'), '[Billing Alert] ' . $title, $emailBody, 1);
                }
            } catch (\Throwable $e) {
                error_log('PaymentService::notifyAdminsPaymentAlert email failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Persist a 'created' or 'pending' order record in payments for reconciliation & expired-session recovery.
     */
    public static function persistPendingOrderPayment(PDO $db, array $data): int {
        $userId = (int)($data['user_id'] ?? 0);
        if ($userId <= 0) {
            return 0;
        }
        $gateway = strtolower(trim((string)($data['gateway'] ?? 'razorpay')));
        $orderId = trim((string)($data['gateway_order_id'] ?? ''));
        $txId = isset($data['transaction_id']) && trim((string)$data['transaction_id']) !== '' ? trim((string)$data['transaction_id']) : null;
        $amount = max(0.0, round((float)($data['amount'] ?? 0.0), 2));
        $discount = max(0.0, round((float)($data['discount_amount'] ?? 0.0), 2));
        $currency = strtoupper(trim((string)($data['currency'] ?? self::getConfiguredCurrencyCode())));
        $couponCode = isset($data['coupon_code']) && trim((string)$data['coupon_code']) !== '' ? strtoupper(trim((string)$data['coupon_code'])) : null;
        $entityType = trim((string)($data['entity_type'] ?? 'subscription'));
        $entityId = isset($data['entity_id']) ? (int)$data['entity_id'] : null;
        $metaJson = isset($data['metadata']) ? json_encode($data['metadata'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
        $status = self::normalizeStatus((string)($data['status'] ?? 'created'));
        if (!in_array($status, ['created', 'pending'], true)) {
            $status = 'created';
        }

        if (!self::tableHasColumn($db, 'payments', 'gateway_order_id')) {
            return 0;
        }

        if ($orderId !== '') {
            $chk = $db->prepare("SELECT id, status FROM payments WHERE gateway = ? AND gateway_order_id = ? LIMIT 1");
            $chk->execute([$gateway, $orderId]);
            $existing = $chk->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                return (int)$existing['id'];
            }
        }

        $invNo = self::generateUniqueInvoiceNumber($db);
        $stmt = $db->prepare("
            INSERT INTO payments (
                user_id, entity_type, entity_id, amount, discount_amount,
                currency, payment_method, gateway, gateway_order_id, transaction_id,
                invoice_number, metadata_json, status, coupon_code, created_at, updated_at
            ) VALUES (
                :uid, :etype, :eid, :amt, :disc,
                :curr, :pmethod, :gw, :goid, :tx,
                :inv, :meta, :st, :coupon, NOW(), NOW()
            )
        ");
        try {
            $stmt->execute([
                'uid'     => $userId,
                'etype'   => $entityType ?: null,
                'eid'     => ($entityId && $entityId > 0) ? $entityId : null,
                'amt'     => $amount,
                'disc'    => $discount,
                'curr'    => $currency,
                'pmethod' => ucfirst($gateway) . ' Gateway',
                'gw'      => $gateway,
                'goid'    => $orderId !== '' ? $orderId : null,
                'tx'      => $txId,
                'inv'     => $invNo,
                'meta'    => $metaJson,
                'st'      => $status,
                'coupon'  => $couponCode,
            ]);
            return (int)$db->lastInsertId();
        } catch (\Throwable $e) {
            error_log('PaymentService::persistPendingOrderPayment error: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Get or lazy-load the database connection
     */
    protected function getDb(): PDO {
        if ($this->db === null) {
            $this->db = getDB();
        }
        return $this->db;
    }

    /**
     * Resolve active or explicit gateway adapter respecting Container test overrides
     */
    public function getGateway(?string $gatewayOverride = null): PaymentGatewayInterface {
        if ($gatewayOverride !== null) {
            $env = (function_exists('env') ? env('APP_ENV') : getenv('APP_ENV')) ?: (defined('APP_ENV') ? APP_ENV : 'production');
            if ($env === 'testing' || defined('NEXHIRE_TEST_MODE')) {
                if (class_exists('Container')) {
                    return Container::make(PaymentGatewayInterface::class);
                }
            }
            if (class_exists('Container')) {
                return Container::resolvePaymentGatewayAdapter($gatewayOverride);
            }
            return match (strtolower(trim($gatewayOverride))) {
                'stripe'  => new \App\Services\Adapters\StripeGatewayAdapter(),
                'phonepe' => new \App\Services\Adapters\PhonePeGatewayAdapter(),
                default   => new \App\Services\Adapters\RazorpayGatewayAdapter(),
            };
        }

        if ($this->gateway === null) {
            if (class_exists('Container')) {
                $this->gateway = Container::make(PaymentGatewayInterface::class);
            } else {
                $gw = function_exists('getSetting') ? strtolower((string)getSetting('payment_gateway', 'razorpay')) : 'razorpay';
                $this->gateway = match ($gw) {
                    'stripe'  => new \App\Services\Adapters\StripeGatewayAdapter(),
                    'phonepe' => new \App\Services\Adapters\PhonePeGatewayAdapter(),
                    default   => new \App\Services\Adapters\RazorpayGatewayAdapter(),
                };
            }
        }
        return $this->gateway;
    }

    /**
     * Factory for explicit gateway (stripe / razorpay / phonepe)
     */
    public static function forGateway(string $gateway, ?PDO $db = null): self {
        $svc = new self($db);
        $svc->gateway = $svc->getGateway($gateway);
        return $svc;
    }

    /**
     * Check if a payment gateway is enabled and has credentials configured
     */
    public static function isGatewayEnabled(string $gateway): bool {
        $gw = strtolower(trim($gateway));
        if (!in_array($gw, ['razorpay', 'stripe', 'phonepe'], true)) {
            return false;
        }
        $flag = function_exists('getSetting') ? getSetting("payment_{$gw}_enabled", '1') : '1';
        if ($gw === 'phonepe' && self::getConfiguredCurrencyCode() !== 'INR') {
            return false;
        }
        return $flag === '1' || $flag === 'true';
    }

    /**
     * Check whether the Razorpay integration is configured for automatic payment capture.
     */
    public static function isRazorpayAutoCaptureEnabled(): bool {
        $flag = function_exists('getSetting') ? trim((string)getSetting('razorpay_payment_capture', '1')) : '1';
        return !in_array(strtolower($flag), ['0', 'false', 'off', 'manual'], true);
    }

    public static function hasGatewayCredentials(string $gateway): bool {
        $gw = strtolower(trim($gateway));
        $getVal = static function (string $settingKey, string $envKey): string {
            $v = function_exists('getSetting') ? trim((string)getSetting($settingKey, '')) : '';
            if ($v === '' && function_exists('env')) {
                $v = trim((string)env($envKey, ''));
            }
            return $v;
        };
        return match ($gw) {
            'razorpay' => $getVal('razorpay_key_id', 'RAZORPAY_KEY_ID') !== '' && $getVal('razorpay_key_secret', 'RAZORPAY_KEY_SECRET') !== '',
            'stripe'   => $getVal('stripe_publishable_key', 'STRIPE_PUBLISHABLE_KEY') !== '' && $getVal('stripe_secret_key', 'STRIPE_SECRET_KEY') !== '',
            'phonepe'  => $getVal('phonepe_merchant_id', 'PHONEPE_MERCHANT_ID') !== '' && $getVal('phonepe_salt_key', 'PHONEPE_SALT_KEY') !== '',
            default    => false,
        };
    }

    /**
     * Return all checkout gateways enabled by Admin and ready for use
     */
    public static function getAvailableGateways(): array {
        $activeDefault = function_exists('getSetting') ? strtolower((string)getSetting('payment_gateway', 'razorpay')) : 'razorpay';
        $all = ['razorpay', 'stripe', 'phonepe'];
        $available = [];
        foreach ($all as $gw) {
            if (self::isGatewayEnabled($gw) && self::hasGatewayCredentials($gw)) {
                $available[] = $gw;
            }
        }
        if (in_array($activeDefault, $available, true)) {
            $available = array_values(array_unique(array_merge([$activeDefault], $available)));
        }
        return $available;
    }

    /**
     * Resolve configured checkout currency code, display symbol, and tax percentage from Admin Settings.
     */
    public static function getConfiguredCurrencyCode(): string {
        if (function_exists('currencyCode')) {
            return currencyCode();
        }
        $defaultCode = defined('DEFAULT_CURRENCY_CODE') ? DEFAULT_CURRENCY_CODE : 'INR';
        $code = function_exists('getSetting') ? strtoupper(trim((string)getSetting('currency', $defaultCode))) : $defaultCode;
        return preg_match('/^[A-Z]{3}$/', $code) ? $code : $defaultCode;
    }

    public static function getConfiguredCurrencySymbol(): string {
        if (function_exists('currencySymbol')) {
            return currencySymbol();
        }
        $defaultSym = defined('DEFAULT_CURRENCY_SYMBOL') ? DEFAULT_CURRENCY_SYMBOL : '₹';
        $sym = function_exists('getSetting') ? trim((string)getSetting('currency_symbol', $defaultSym)) : $defaultSym;
        return $sym !== '' ? $sym : $defaultSym;
    }

    public static function getTaxPercentage(): float {
        $pct = function_exists('getSetting') ? (float)getSetting('tax_percentage', '18.00') : 18.0;
        return max(0.0, min(100.0, round($pct, 2)));
    }

    /**
     * Create an order via the gateway
     */
    public function createOrder(float $amount, ?string $currency = null, string $receipt = '', array $notes = []): array {
        if ($amount <= 0.0) {
            throw new \InvalidArgumentException('Payment order amount must be greater than zero.');
        }
        $resolvedCurrency = $currency ?: self::getConfiguredCurrencyCode();
        return $this->getGateway()->createOrder($amount, $resolvedCurrency, $receipt, $notes);
    }

    /**
     * Verify Payment Checkout Signature
     */
    public function verifySignature(string $orderId, string $paymentId, string $signature, ?string $secret = null): bool {
        return $this->getGateway()->verifySignature($orderId, $paymentId, $signature, $secret);
    }

    /**
     * Verify Webhook Signature
     */
    public function verifyWebhookSignature(string $payload, string $signatureHeader, ?string $webhookSecret = null): bool {
        return $this->getGateway()->verifyWebhookSignature($payload, $signatureHeader, $webhookSecret);
    }

    /**
     * Fetch payment details from gateway
     */
    public function fetchPayment(string $paymentId): ?array {
        return $this->getGateway()->fetchPayment($paymentId);
    }

    /**
     * Static helper for backward compatibility
     */
    public static function verifyRazorpaySignature(string $orderId, string $paymentId, string $signature, ?string $secret = null): bool {
        $service = new self();
        return $service->verifySignature($orderId, $paymentId, $signature, $secret);
    }

    // Checkout preparation & verification methods moved to Payment/PaymentGatewayCheckoutTrait.php

    /**
     * Record a completed payment transaction in `payments`
     */
    public function recordTransaction(array $data): int {
        $db = $this->getDb();
        $txId = $data['transaction_id']
            ?? $data['razorpay_payment_id']
            ?? $data['razorpay_order_id']
            ?? ('TXN_' . strtoupper(bin2hex(random_bytes(6))));

        $rawStatus = strtolower((string)($data['status'] ?? 'paid'));
        $status = self::normalizeStatus($rawStatus);

        $gatewayMeta = [];
        foreach (['razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature', 'stripe_intent_id', 'phonepe_txn_id', 'gateway_response'] as $k) {
            if (!empty($data[$k])) {
                $gatewayMeta[$k] = $data[$k];
            }
        }

        $txAmount = (float)($data['final_amount'] ?? $data['amount'] ?? 0.0);
        $txDiscount = (float)($data['discount_amount'] ?? 0.0);
        if ($txAmount < 0.0 || $txDiscount < 0.0) {
            throw new \InvalidArgumentException('Transaction amount and discount cannot be negative.');
        }

        $cols = ['user_id', 'subscription_id', 'amount', 'discount_amount', 'currency', 'payment_method', 'transaction_id', 'gateway_response', 'status', 'coupon_code', 'created_at', 'updated_at'];
        $vals = [':user_id', ':subscription_id', ':amount', ':discount_amount', ':currency', ':payment_method', ':transaction_id', ':gateway_response', ':status', ':coupon_code', 'NOW()', 'NOW()'];
        $params = [
            'user_id'          => (int)$data['user_id'],
            'subscription_id'  => $data['subscription_id'] ?? null,
            'amount'           => $txAmount,
            'discount_amount'  => $txDiscount,
            'currency'         => strtoupper((string)($data['currency'] ?? self::getConfiguredCurrencyCode())),
            'payment_method'   => (string)($data['payment_method'] ?? 'razorpay'),
            'transaction_id'   => $txId,
            'gateway_response' => !empty($gatewayMeta) ? json_encode($gatewayMeta) : null,
            'status'           => $status,
            'coupon_code'      => $data['coupon_code'] ?? null,
        ];
        if (self::tableHasColumn($db, 'payments', 'invoice_number')) {
            $cols[] = 'invoice_number';
            $vals[] = ':invoice_number';
            $params['invoice_number'] = (string)($data['invoice_number'] ?? self::generateUniqueInvoiceNumber($db));
        }
        if (self::tableHasColumn($db, 'payments', 'gateway')) {
            $cols[] = 'gateway';
            $vals[] = ':gateway';
            $params['gateway'] = (string)($data['gateway'] ?? strtolower(strtok((string)$params['payment_method'], ' +')));
        }
        if (!empty($data['gateway_order_id']) && self::tableHasColumn($db, 'payments', 'gateway_order_id')) {
            $cols[] = 'gateway_order_id';
            $vals[] = ':gateway_order_id';
            $params['gateway_order_id'] = (string)$data['gateway_order_id'];
        }
        if (!empty($data['entity_type']) && self::tableHasColumn($db, 'payments', 'entity_type')) {
            $cols[] = 'entity_type';
            $vals[] = ':entity_type';
            $params['entity_type'] = (string)$data['entity_type'];
        }
        if (!empty($data['entity_id']) && self::tableHasColumn($db, 'payments', 'entity_id')) {
            $cols[] = 'entity_id';
            $vals[] = ':entity_id';
            $params['entity_id'] = (int)$data['entity_id'];
        }

        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        if ($isSqlite) {
            $vals = array_map(static fn ($v) => $v === 'NOW()' ? "datetime('now')" : $v, $vals);
        }

        $stmt = $db->prepare('INSERT INTO payments (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ')');
        $stmt->execute($params);

        return (int)$db->lastInsertId();
    }

    /**
     * Promote an existing pre-created ('created'/'pending') ad/boost order row or insert a new one.
     * Prevents orphaned 'created' rows when checkout completes or auto-refunds after hold expiry.
     *
     * @param array<string, mixed> $data
     */
    public function promoteOrRecordBookingPayment(array $data): int {
        $db = $this->getDb();
        $userId = (int)($data['user_id'] ?? 0);
        $entityId = (int)($data['entity_id'] ?? 0);
        $txId = trim((string)($data['transaction_id'] ?? ''));
        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $forUpdate = $isSqlite ? '' : ' FOR UPDATE';
        $nowExpr = $isSqlite ? "datetime('now')" : 'NOW()';

        if ($userId > 0 && $entityId > 0 && self::tableHasColumn($db, 'payments', 'entity_id') && self::tableHasColumn($db, 'payments', 'entity_type')) {
            $find = $db->prepare("
                SELECT id FROM payments
                WHERE user_id = :uid
                  AND entity_id = :eid
                  AND entity_type IN ('ad_promotion', 'candidate_boost', 'ad_booking')
                  AND status IN ('created', 'pending')
                ORDER BY id DESC
                LIMIT 1{$forUpdate}
            ");
            $find->execute(['uid' => $userId, 'eid' => $entityId]);
            $pendingId = (int)($find->fetchColumn() ?: 0);
            if ($pendingId > 0) {
                $status = self::normalizeStatus(strtolower((string)($data['status'] ?? 'paid')));
                $amount = max(0.0, round((float)($data['final_amount'] ?? $data['amount'] ?? 0.0), 2));
                $discount = max(0.0, round((float)($data['discount_amount'] ?? 0.0), 2));
                $currency = strtoupper((string)($data['currency'] ?? self::getConfiguredCurrencyCode()));
                $method = (string)($data['payment_method'] ?? 'razorpay');
                $gwSlug = (string)($data['gateway'] ?? strtolower(strtok($method, ' +') ?: 'razorpay'));
                $entityType = (string)($data['entity_type'] ?? 'ad_booking');

                $updCols = [
                    'amount = :amt',
                    'discount_amount = :disc',
                    'currency = :curr',
                    'payment_method = :method',
                    'status = :st',
                    'entity_type = :etype',
                    "updated_at = {$nowExpr}",
                ];
                $params = [
                    'amt'    => $amount,
                    'disc'   => $discount,
                    'curr'   => $currency,
                    'method' => $method,
                    'st'     => $status,
                    'etype'  => $entityType,
                    'id'     => $pendingId,
                ];
                if ($txId !== '') {
                    $updCols[] = 'transaction_id = :tx';
                    $params['tx'] = $txId;
                }
                if (self::tableHasColumn($db, 'payments', 'gateway')) {
                    $updCols[] = 'gateway = :gw';
                    $params['gw'] = $gwSlug;
                }
                if (self::tableHasColumn($db, 'payments', 'reconciled_at')) {
                    $updCols[] = "reconciled_at = {$nowExpr}";
                }
                if (self::tableHasColumn($db, 'payments', 'needs_attention')) {
                    $updCols[] = 'needs_attention = 0';
                }
                $db->prepare('UPDATE payments SET ' . implode(', ', $updCols) . ' WHERE id = :id')->execute($params);
                return $pendingId;
            }
        }

        return $this->recordTransaction($data);
    }

    // Refund methods moved to Payment/PaymentRefundTrait.php

    /**
     * Get transaction by transaction/order ID
     */
    public function getByOrderId(string $orderId): ?array {
        $db = $this->getDb();
        $stmt = $db->prepare("SELECT * FROM payments WHERE transaction_id = :oid LIMIT 1");
        $stmt->execute(['oid' => $orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Record and deduplicate an incoming webhook event atomically.
     * - 'processed' or 'ignored' => skipped (already processed).
     * - 'failed' => allowed to retry immediately!
     * - 'processing' => allowed to retry if stale (> $staleSeconds), else rejected as in-progress.
     */
    public function recordWebhookEvent(string $gateway, string $eventId, string $eventType, string $rawPayload, int $staleSeconds = 120): array {
        if ($eventId === '') {
            return ['allowed' => true, 'duplicate' => false, 'retry' => false];
        }

        $db = $this->getDb();
        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $forUpdate = $isSqlite ? '' : ' FOR UPDATE';
        $hasAttempts = self::tableHasColumn($db, 'webhook_events', 'attempts');
        $hasUpdatedAt = self::tableHasColumn($db, 'webhook_events', 'updated_at');

        $startedTx = false;
        try {
            if (!$db->inTransaction()) {
                $db->beginTransaction();
                $startedTx = true;
            }

            $chkSql = "SELECT id, status, created_at" . ($hasUpdatedAt ? ", updated_at" : "") . " FROM webhook_events WHERE gateway = :gw AND event_id = :eid LIMIT 1{$forUpdate}";
            $chk = $db->prepare($chkSql);
            $chk->execute(['gw' => $gateway, 'eid' => $eventId]);
            $existing = $chk->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                $ins = $db->prepare("
                    INSERT INTO webhook_events (event_id, gateway, event_type, payload, status)
                    VALUES (:eid, :gw, :etype, :payload, 'processing')
                ");
                $ins->execute([
                    'eid'     => $eventId,
                    'gw'      => $gateway,
                    'etype'   => $eventType,
                    'payload' => $rawPayload,
                ]);
                if ($startedTx && nhInTransaction($db)) {
                    $db->commit();
                }
                return ['allowed' => true, 'duplicate' => false, 'retry' => false];
            }

            $status = strtolower((string)($existing['status'] ?? 'processed'));
            if ($status === 'failed') {
                $updParts = ["status = 'processing'", "error_message = NULL", "payload = :payload", "processed_at = NULL"];
                if ($hasAttempts) $updParts[] = "attempts = attempts + 1";
                if ($hasUpdatedAt) $updParts[] = "updated_at = " . ($isSqlite ? "datetime('now')" : "NOW()");
                $db->prepare('UPDATE webhook_events SET ' . implode(', ', $updParts) . ' WHERE id = :id')
                   ->execute(['payload' => $rawPayload, 'id' => $existing['id']]);
                if ($startedTx && nhInTransaction($db)) {
                    $db->commit();
                }
                return ['allowed' => true, 'duplicate' => false, 'retry' => true, 'previous_status' => 'failed'];
            }

            if ($status === 'processing') {
                $refTime = (string)($existing['updated_at'] ?? $existing['created_at'] ?? '');
                $ageSec = ($refTime !== '' && strtotime($refTime) !== false) ? (time() - strtotime($refTime)) : 0;
                if ($ageSec >= $staleSeconds) {
                    $updParts = ["status = 'processing'", "error_message = NULL", "payload = :payload", "processed_at = NULL"];
                    if ($hasAttempts) $updParts[] = "attempts = attempts + 1";
                    if ($hasUpdatedAt) $updParts[] = "updated_at = " . ($isSqlite ? "datetime('now')" : "NOW()");
                    $db->prepare('UPDATE webhook_events SET ' . implode(', ', $updParts) . ' WHERE id = :id')
                       ->execute(['payload' => $rawPayload, 'id' => $existing['id']]);
                    if ($startedTx && nhInTransaction($db)) {
                        $db->commit();
                    }
                    return ['allowed' => true, 'duplicate' => false, 'retry' => true, 'previous_status' => 'stale_processing'];
                }
                if ($startedTx && nhInTransaction($db)) {
                    $db->commit();
                }
                return ['allowed' => false, 'duplicate' => true, 'status' => 'processing', 'in_progress' => true];
            }

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }
            return [
                'allowed'   => false,
                'duplicate' => true,
                'status'    => $status,
            ];
        } catch (PDOException $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            if (str_contains($e->getMessage(), 'Duplicate entry') || str_contains($e->getMessage(), 'UNIQUE') || (int)$e->getCode() === 23000) {
                $chk = $db->prepare("SELECT status FROM webhook_events WHERE gateway = :gw AND event_id = :eid LIMIT 1");
                $chk->execute(['gw' => $gateway, 'eid' => $eventId]);
                $existing = $chk->fetch(PDO::FETCH_ASSOC);
                $status = $existing ? (string)$existing['status'] : 'processed';
                return [
                    'allowed'     => false,
                    'duplicate'   => true,
                    'status'      => $status,
                    'in_progress' => ($status === 'processing'),
                ];
            }
            error_log("Webhook event recording error: " . $e->getMessage());
            return ['allowed' => false, 'duplicate' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Update webhook event processing status.
     */
    public function markWebhookEvent(string $gateway, string $eventId, string $status, ?string $errorMessage = null): void {
        if ($eventId === '') {
            return;
        }
        try {
            $db = $this->getDb();
            $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
            $nowExpr = $isSqlite ? "datetime('now')" : 'NOW()';
            $hasUpdatedAt = self::tableHasColumn($db, 'webhook_events', 'updated_at');
            $extraUpd = $hasUpdatedAt ? ", updated_at = {$nowExpr}" : '';
            $db->prepare("
                UPDATE webhook_events
                SET status = :st, error_message = :err, processed_at = {$nowExpr}{$extraUpd}
                WHERE gateway = :gw AND event_id = :eid
            ")->execute([
                'st'  => $status,
                'err' => $errorMessage,
                'gw'  => $gateway,
                'eid' => $eventId,
            ]);
        } catch (\Throwable $e) {
            error_log("Failed to update webhook event status: " . $e->getMessage());
        }
    }

    /**
     * Activate user subscription preserving remaining paid days when renewing/upgrading an active plan.
     */
    public static function activateSubscriptionPeriodInTx(PDO $db, int $userId, array $plan, int $paymentId, bool $isTrial = false): array {
        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $forUpdate = $isSqlite ? '' : ' FOR UPDATE';
        $durationDays = max(1, (int)($plan['duration_days'] ?? 30));
        $nowTs = time();
        $baseEndTs = $nowTs;
        $extendedFromPrevious = false;
        $carryOverDays = 0;

        $activeStmt = $db->prepare("
            SELECT id, plan_id, ends_at, is_trial
            FROM user_subscriptions
            WHERE user_id = :uid AND status = 'active'
            ORDER BY ends_at DESC
            LIMIT 1{$forUpdate}
        ");
        $activeStmt->execute(['uid' => $userId]);
        $activeSub = $activeStmt->fetch(PDO::FETCH_ASSOC);

        if ($activeSub) {
            $prevEndTs = !empty($activeSub['ends_at']) ? strtotime((string)$activeSub['ends_at']) : 0;
            if (!$isTrial && (int)($activeSub['is_trial'] ?? 0) === 0 && $prevEndTs > $nowTs) {
                $baseEndTs = $prevEndTs;
                $extendedFromPrevious = true;
                $carryOverDays = (int)ceil(($prevEndTs - $nowTs) / 86400);
            }
            $db->prepare("UPDATE user_subscriptions SET status = 'expired' WHERE user_id = :uid AND status = 'active'")
               ->execute(['uid' => $userId]);
        }

        $startsAt = date('Y-m-d H:i:s', $nowTs);
        $endsAt = date('Y-m-d H:i:s', $baseEndTs + ($durationDays * 86400));

        $hasPlanSnapshot = self::tableHasColumn($db, 'user_subscriptions', 'plan_name');
        if ($hasPlanSnapshot) {
            $subStmt = $db->prepare("
                INSERT INTO user_subscriptions (
                    user_id, plan_id, starts_at, ends_at, status, payment_id, is_trial,
                    plan_name, plan_price, job_post_limit, resume_view_limit
                ) VALUES (
                    :uid, :pid, :starts_at, :ends_at, 'active', :pay_id, :is_trial,
                    :plan_name, :plan_price, :job_limit, :resume_limit
                )
            ");
            $subStmt->execute([
                'uid'          => $userId,
                'pid'          => (int)$plan['id'],
                'starts_at'    => $startsAt,
                'ends_at'      => $endsAt,
                'pay_id'       => $paymentId ?: null,
                'is_trial'     => $isTrial ? 1 : 0,
                'plan_name'    => $plan['name'] ?? null,
                'plan_price'   => (float)($plan['price'] ?? 0),
                'job_limit'    => $plan['job_post_limit'] ?? null,
                'resume_limit' => $plan['resume_view_limit'] ?? null,
            ]);
        } else {
            $subStmt = $db->prepare("
                INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, payment_id, is_trial)
                VALUES (:uid, :pid, :starts_at, :ends_at, 'active', :pay_id, :is_trial)
            ");
            $subStmt->execute([
                'uid'       => $userId,
                'pid'       => (int)$plan['id'],
                'starts_at' => $startsAt,
                'ends_at'   => $endsAt,
                'pay_id'    => $paymentId ?: null,
                'is_trial'  => $isTrial ? 1 : 0,
            ]);
        }
        $subscriptionId = (int)$db->lastInsertId();

        return [
            'subscription_id'       => $subscriptionId,
            'starts_at'             => $startsAt,
            'ends_at'               => $endsAt,
            'extended_from_active'  => $extendedFromPrevious,
            'carry_over_days'       => $carryOverDays,
        ];
    }

    /**
     * Activate user subscription atomically after payment verification.
     * Supports promoting existing 'created'/'pending' rows, unique invoice_number,
     * carry-over repurchase extension, locked coupon & wallet checks, and 'paid' state.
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
        $transactionId = trim($transactionId);
        if ($transactionId === '') {
            return [
                'status_code' => 400,
                'data'        => ['error' => 'Missing transaction ID.'],
            ];
        }

        $db = $this->getDb();
        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $forUpdate = $isSqlite ? '' : ' FOR UPDATE';
        $nowExpr = $isSqlite ? "datetime('now')" : 'NOW()';

        $uStmt = $db->prepare("SELECT id, email, full_name, status FROM users WHERE id = :uid LIMIT 1");
        $uStmt->execute(['uid' => $userId]);
        $user = $uStmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return [
                'status_code' => 400,
                'data'        => ['error' => 'Referenced user does not exist.'],
            ];
        }

        if ($user['status'] === 'suspended' || $user['status'] === 'deleted') {
            logActivity('webhook_suspended_user_payment', "Blocked payment activation for {$user['status']} user #{$userId} (Txn: {$transactionId})");
            return [
                'status_code' => 403,
                'data'        => ['error' => "User account is {$user['status']}. Payment cannot activate subscription."],
            ];
        }

        $pStmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = :id AND is_active = 1" . (self::tableHasColumn($db, 'subscription_plans', 'deleted_at') ? " AND deleted_at IS NULL" : "") . " LIMIT 1");
        $pStmt->execute(['id' => $planId]);
        $plan = $pStmt->fetch(PDO::FETCH_ASSOC);

        if (!$plan) {
            return [
                'status_code' => 400,
                'data'        => ['error' => 'Referenced subscription plan is invalid or inactive.'],
            ];
        }

        $basePrice = (float)$plan['price'];
        $cleanCoupon = strtoupper(trim($couponCode));
        $validatedDiscount = 0.00;
        $validatedCouponCode = null;
        $couponExpiredOrExhausted = false;
        $couponErr = '';

        if ($cleanCoupon !== '') {
            $recSubSvc = __DIR__ . '/RecruiterSubscriptionService.php';
            if (file_exists($recSubSvc)) {
                require_once $recSubSvc;
            }
            if (class_exists('RecruiterSubscriptionService')) {
                $cRes = \RecruiterSubscriptionService::calculateCouponDiscount($cleanCoupon, $basePrice, $userId);
                if (!empty($cRes['valid'])) {
                    $validatedDiscount = (float)$cRes['discount_amount'];
                    $validatedCouponCode = $cRes['code'] ?? $cleanCoupon;
                } else {
                    $couponExpiredOrExhausted = true;
                    $couponErr = (string)($cRes['error'] ?? 'Coupon invalid or expired.');
                }
            }
        }

        $netAmountAfterCoupon = max(0.00, round($basePrice - $validatedDiscount, 2));
        $walletCreditApplicable = 0.0;
        if ($walletCreditsRequested > 0.0 && $netAmountAfterCoupon > 0.0) {
            $refSvc = __DIR__ . '/ReferralService.php';
            if (file_exists($refSvc)) {
                require_once $refSvc;
                if (class_exists('ReferralService') && \ReferralService::isWalletCheckoutEnabled()) {
                    $wPrev = \ReferralService::previewCheckoutRedemption($userId, $netAmountAfterCoupon);
                    $walletCreditApplicable = min(round($walletCreditsRequested, 2), (float)($wPrev['max_usable'] ?? 0.0));
                }
            }
        }
        $expectedFinalAmount = max(0.00, round($netAmountAfterCoupon - $walletCreditApplicable, 2));
        $expectedPaise = (int)round($expectedFinalAmount * 100);

        // Check if a pre-created pending order row existed at quoted coupon price before expiry
        $pendingOrderRow = null;
        $hasGoidCol = self::tableHasColumn($db, 'payments', 'gateway_order_id');
        if ($gatewayOrderId !== null && $gatewayOrderId !== '' && $hasGoidCol) {
            $poStmt = $db->prepare("SELECT * FROM payments WHERE gateway_order_id = :goid AND user_id = :uid AND status IN ('created', 'pending') ORDER BY id DESC LIMIT 1");
            $poStmt->execute(['goid' => $gatewayOrderId, 'uid' => $userId]);
            $pendingOrderRow = $poStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$pendingOrderRow) {
            $poStmt2 = $db->prepare("SELECT * FROM payments WHERE transaction_id = :tx AND status IN ('created', 'pending') LIMIT 1");
            $poStmt2->execute(['tx' => $transactionId]);
            $pendingOrderRow = $poStmt2->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if ($couponExpiredOrExhausted && $pendingOrderRow && (int)round((float)$pendingOrderRow['amount'] * 100) === $amountReceivedInPaise) {
            // Gateway captured discounted quote while coupon expired/exhausted mid-payment -> record payment & auto-refund!
            $receivedRupees = round($amountReceivedInPaise / 100, 2);
            $gwSlug = strtolower(strtok($gatewayMethod, ' +') ?: 'razorpay');
            $db->prepare("
                UPDATE payments
                SET status = 'paid',
                    transaction_id = :tx,
                    amount = :amt,
                    needs_attention = 1,
                    attention_reason = :reason,
                    updated_at = {$nowExpr}
                WHERE id = :id AND status IN ('created', 'pending')
            ")->execute([
                'tx'     => $transactionId,
                'amt'    => $receivedRupees,
                'reason' => mb_substr('Coupon expired during payment: ' . $couponErr, 0, 500),
                'id'     => $pendingOrderRow['id'],
            ]);
            $refResult = $this->refundPayment((int)$pendingOrderRow['id'], 0, 'Automatic refund: Promo coupon became unavailable during payment (' . $couponErr . ')');
            return [
                'status_code' => 200,
                'data'        => [
                    'status'         => !empty($refResult['success']) ? 'coupon_expired_refunded' : 'refund_failed_needs_attention',
                    'message'        => 'Coupon expired during payment; payment was ' . (!empty($refResult['success']) ? 'automatically refunded.' : 'flagged for manual refund.'),
                    'transaction_id' => $transactionId,
                    'refunded'       => !empty($refResult['success']),
                ],
            ];
        }

        if ($amountReceivedInPaise !== $expectedPaise) {
            logActivity(
                'webhook_amount_tamper',
                "Security Alert: Webhook payment amount mismatch for txn {$transactionId}. Expected {$expectedPaise} paise, received {$amountReceivedInPaise} paise."
            );
            return [
                'status_code' => 400,
                'data'        => [
                    'error'    => 'Payment amount verification failed: received amount does not match plan price.',
                    'expected' => $expectedPaise,
                    'received' => $amountReceivedInPaise,
                ],
            ];
        }

        $startedTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }
        try {
            $txLock = $db->prepare("SELECT id, status FROM payments WHERE transaction_id = :tx{$forUpdate}");
            $txLock->execute(['tx' => $transactionId]);
            $lockedTx = $txLock->fetch(PDO::FETCH_ASSOC);
            if ($lockedTx) {
                $lockedStatus = strtolower((string)($lockedTx['status'] ?? ''));
                if ($lockedStatus === 'refunded' || $lockedStatus === 'refund_pending') {
                    if ($startedTx && nhInTransaction($db)) {
                        $db->rollBack();
                    }
                    return [
                        'status_code' => 400,
                        'data'        => ['error' => 'Transaction has already been refunded.'],
                    ];
                }
                if (self::isPaidStatus($lockedStatus)) {
                    if ($startedTx && nhInTransaction($db)) {
                        $db->rollBack();
                    }
                    return [
                        'status_code' => 200,
                        'data'        => [
                            'status'         => 'already_processed',
                            'transaction_id' => $transactionId,
                        ],
                    ];
                }
            }

            // Also lock pre-created pending order row by gateway_order_id if transaction_id was null on order create
            $targetPendingId = null;
            if ($lockedTx && in_array(strtolower((string)$lockedTx['status']), ['created', 'pending', 'failed'], true)) {
                $targetPendingId = (int)$lockedTx['id'];
            } elseif ($gatewayOrderId !== null && $gatewayOrderId !== '' && $hasGoidCol) {
                $goLock = $db->prepare("SELECT id, status FROM payments WHERE gateway_order_id = :goid AND user_id = :uid AND status IN ('created', 'pending') ORDER BY id DESC LIMIT 1{$forUpdate}");
                $goLock->execute(['goid' => $gatewayOrderId, 'uid' => $userId]);
                $goRow = $goLock->fetch(PDO::FETCH_ASSOC);
                if ($goRow) {
                    $targetPendingId = (int)$goRow['id'];
                }
            }

            // Lock & redeem coupon atomically inside TX (prevents coupon race & expiry during payment)
            if (!empty($validatedCouponCode)) {
                $cLock = $db->prepare("SELECT * FROM coupons WHERE code = :code LIMIT 1{$forUpdate}");
                $cLock->execute(['code' => $validatedCouponCode]);
                $lockedCoupon = $cLock->fetch(PDO::FETCH_ASSOC);
                $couponInvalidNow = !$lockedCoupon
                    || !(int)($lockedCoupon['is_active'] ?? 0)
                    || (!empty($lockedCoupon['expires_at']) && strtotime((string)$lockedCoupon['expires_at']) <= time())
                    || ($lockedCoupon['max_uses'] !== null && (int)$lockedCoupon['used_count'] >= (int)$lockedCoupon['max_uses']);
                if ($couponInvalidNow) {
                    if ($startedTx && nhInTransaction($db)) {
                        $db->rollBack();
                    }
                    return [
                        'status_code' => 409,
                        'data'        => ['error' => 'Coupon expired or reached usage limit before activation completed.'],
                    ];
                }
                $db->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = :id AND (max_uses IS NULL OR used_count < max_uses)")
                   ->execute(['id' => $lockedCoupon['id']]);
            }

            if ($walletCreditApplicable > 0.0 && class_exists('ReferralService')) {
                $redeem = \ReferralService::redeemForCheckout(
                    $userId,
                    $netAmountAfterCoupon,
                    'checkout_redemption',
                    'subscription_plan',
                    $planId,
                    'Applied wallet credits via ' . $gatewayMethod . ' webhook'
                );
                if (round((float)($redeem['credits_used'] ?? 0.0), 2) + 0.01 < $walletCreditApplicable) {
                    if ($startedTx && nhInTransaction($db)) {
                        $db->rollBack();
                    }
                    return [
                        'status_code' => 400,
                        'data'        => ['error' => 'Insufficient wallet credits at webhook fulfillment time.'],
                    ];
                }
            }

            $currencyCode = self::getConfiguredCurrencyCode();
            $hasInvoiceCol = self::tableHasColumn($db, 'payments', 'invoice_number');
            $hasGatewayCol = self::tableHasColumn($db, 'payments', 'gateway');
            $hasReconciledCol = self::tableHasColumn($db, 'payments', 'reconciled_at');
            $gwSlug = strtolower(strtok($gatewayMethod, ' +') ?: 'razorpay');
            $invoiceNo = self::generateUniqueInvoiceNumber($db);

            if ($targetPendingId !== null && $targetPendingId > 0) {
                $updParts = [
                    "amount = :amt",
                    "currency = :curr",
                    "status = 'paid'",
                    "payment_method = :method",
                    "transaction_id = :tx",
                    "coupon_code = :coupon",
                    "discount_amount = :discount",
                    "updated_at = {$nowExpr}",
                ];
                $updParams = [
                    'amt'      => $expectedFinalAmount,
                    'curr'     => $currencyCode,
                    'method'   => $gatewayMethod,
                    'tx'       => $transactionId,
                    'coupon'   => $validatedCouponCode,
                    'discount' => round($validatedDiscount + $walletCreditApplicable, 2),
                    'id'       => $targetPendingId,
                ];
                if ($hasReconciledCol) $updParts[] = "reconciled_at = {$nowExpr}";
                if (self::tableHasColumn($db, 'payments', 'needs_attention')) $updParts[] = "needs_attention = 0";
                $db->prepare('UPDATE payments SET ' . implode(', ', $updParts) . ' WHERE id = :id')->execute($updParams);
                $paymentId = $targetPendingId;
            } else {
                $cols = ['user_id', 'amount', 'currency', 'status', 'payment_method', 'transaction_id', 'coupon_code', 'discount_amount', 'created_at', 'updated_at'];
                $vals = [':uid', ':amt', ':curr', "'paid'", ':method', ':tx', ':coupon', ':discount', $nowExpr, $nowExpr];
                $insParams = [
                    'uid'      => $userId,
                    'amt'      => $expectedFinalAmount,
                    'curr'     => $currencyCode,
                    'method'   => $gatewayMethod,
                    'tx'       => $transactionId,
                    'coupon'   => $validatedCouponCode,
                    'discount' => round($validatedDiscount + $walletCreditApplicable, 2),
                ];
                if ($hasInvoiceCol) {
                    $cols[] = 'invoice_number';
                    $vals[] = ':inv';
                    $insParams['inv'] = $invoiceNo;
                }
                if ($hasGatewayCol) {
                    $cols[] = 'gateway';
                    $vals[] = ':gw';
                    $insParams['gw'] = $gwSlug;
                }
                if ($gatewayOrderId !== null && $gatewayOrderId !== '' && $hasGoidCol) {
                    $cols[] = 'gateway_order_id';
                    $vals[] = ':goid';
                    $insParams['goid'] = $gatewayOrderId;
                }
                if (self::tableHasColumn($db, 'payments', 'entity_type')) {
                    $cols[] = 'entity_type';
                    $vals[] = "'subscription'";
                }
                if (self::tableHasColumn($db, 'payments', 'entity_id')) {
                    $cols[] = 'entity_id';
                    $vals[] = ':eid';
                    $insParams['eid'] = $planId;
                }
                $payStmt = $db->prepare('INSERT INTO payments (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ')');
                $payStmt->execute($insParams);
                $paymentId = (int)$db->lastInsertId();
            }

            // Activate subscription carrying forward remaining active paid days!
            $subAct = self::activateSubscriptionPeriodInTx($db, $userId, $plan, $paymentId, false);
            $subscriptionId = (int)$subAct['subscription_id'];

            $db->prepare("UPDATE payments SET subscription_id = :sid WHERE id = :pid")
               ->execute(['sid' => $subscriptionId, 'pid' => $paymentId]);

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }
            logActivity('webhook_payment_success', "Activated plan #{$planId} for user #{$userId} via {$gatewayMethod} ({$transactionId})");

            return [
                'status_code' => 200,
                'data'        => [
                    'status'               => 'paid',
                    'message'              => 'Subscription successfully activated.',
                    'payment_id'           => $paymentId,
                    'subscription_id'      => $subscriptionId,
                    'transaction_id'       => $transactionId,
                    'invoice_number'       => $invoiceNo,
                    'extended_from_active' => $subAct['extended_from_active'],
                    'carry_over_days'      => $subAct['carry_over_days'],
                ],
            ];
        } catch (PDOException $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            if (str_contains($e->getMessage(), 'Duplicate entry') || str_contains($e->getMessage(), 'UNIQUE') || (int)$e->getCode() === 23000) {
                return [
                    'status_code' => 200,
                    'data'        => [
                        'status'         => 'already_processed',
                        'transaction_id' => $transactionId,
                    ],
                ];
            }
            return [
                'status_code' => 500,
                'data'        => ['error' => 'Database error during subscription activation: ' . $e->getMessage()],
            ];
        } catch (Exception $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            return [
                'status_code' => 500,
                'data'        => ['error' => 'Activation exception: ' . $e->getMessage()],
            ];
        }
    }

    // Webhook failure/refund/cancellation handlers moved to Payment/PaymentRefundTrait.php

    /**
     * Activate ad booking / boost from verified webhook payment.
     */
    public function activateAdBookingFromPayment(
        int $userId,
        int $bookingId,
        string $bookingRef,
        int $amountReceived,
        string $transactionId,
        string $gateway,
        float $walletCreditsRequested = 0.0
    ): array {
        if (!class_exists('AdMarketplaceService')) {
            require_once __DIR__ . '/AdMarketplaceService.php';
        }

        $db = $this->getDb();
        if ($bookingId <= 0 && $bookingRef !== '') {
            $stmt = $db->prepare("SELECT id, user_id FROM ad_bookings WHERE booking_reference = ? LIMIT 1");
            $stmt->execute([$bookingRef]);
            $row = $stmt->fetch();
            if ($row) {
                $bookingId = (int)$row['id'];
                if ($userId <= 0) {
                    $userId = (int)$row['user_id'];
                }
            }
        }

        if ($bookingId <= 0) {
            return [
                'status_code' => 404,
                'data'        => ['error' => 'Ad booking not found for reference ' . $bookingRef],
            ];
        }

        $booking = \AdMarketplaceService::getBookingById($bookingId);
        if (!$booking) {
            return [
                'status_code' => 404,
                'data'        => ['error' => 'Booking ID ' . $bookingId . ' does not exist.'],
            ];
        }

        if ($transactionId !== '') {
            $stmtCheckTx = $db->prepare("SELECT id, status FROM payments WHERE transaction_id = ? LIMIT 1");
            $stmtCheckTx->execute([$transactionId]);
            $txFound = $stmtCheckTx->fetch(PDO::FETCH_ASSOC);
            if ($txFound && (self::isPaidStatus($txFound['status']) || in_array($txFound['status'], ['refunded', 'refund_pending'], true))) {
                return [
                    'status_code' => 200,
                    'data'        => [
                        'status'     => 'already_processed',
                        'message'    => 'Transaction ' . $transactionId . ' already processed.',
                        'booking_id' => $bookingId,
                    ],
                ];
            }
        }

        if ($userId <= 0) {
            $userId = (int)$booking['user_id'];
        }

        $totalBooking = (float)($booking['total_amount'] ?? 0.0);
        $walletUsable = 0.0;
        if ($walletCreditsRequested > 0.0 && $totalBooking > 0.0) {
            $refSvc = __DIR__ . '/ReferralService.php';
            if (file_exists($refSvc)) {
                require_once $refSvc;
                if (class_exists('ReferralService') && \ReferralService::isWalletCheckoutEnabled()) {
                    $wPrev = \ReferralService::previewCheckoutRedemption($userId, $totalBooking);
                    $walletUsable = min(round($walletCreditsRequested, 2), (float)($wPrev['max_usable'] ?? 0.0));
                }
            }
        }
        $expectedNetPaise = (int)round(max(0.0, $totalBooking - $walletUsable) * 100);
        if ($amountReceived > 0 && $amountReceived !== $expectedNetPaise) {
            logActivity('webhook_amount_tamper', "Ad webhook amount mismatch for booking #{$bookingId}: expected {$expectedNetPaise}, got {$amountReceived}");
            return [
                'status_code' => 400,
                'data'        => [
                    'error'    => 'Ad payment amount verification failed.',
                    'expected' => $expectedNetPaise,
                    'received' => $amountReceived,
                ],
            ];
        }

        // If already paid & active/scheduled/reviewing (normal completion), acknowledge idempotently
        if (in_array($booking['status'], ['active', 'scheduled', 'paid_pending_review', 'completed'], true)) {
            return [
                'status_code' => 200,
                'data'        => [
                    'status'     => 'already_processed',
                    'message'    => 'Ad booking already fulfilled: status is ' . $booking['status'],
                    'booking_id' => $bookingId,
                ],
            ];
        }

        // Check if hold has expired (status 'expired'/'cancelled' OR 'cart' with hold_expires_at <= NOW()):
        $holdExpired = in_array($booking['status'], ['expired', 'cancelled'], true)
            || ($booking['status'] === 'cart' && !empty($booking['hold_expires_at']) && strtotime((string)$booking['hold_expires_at']) <= time());

        if ($holdExpired) {
            $slotCheck = \AdMarketplaceService::checkAvailability(
                (int)$booking['placement_id'],
                (string)$booking['start_date'],
                (string)$booking['end_date'],
                $bookingId
            );
            if (!empty($slotCheck['available'])) {
                // Slot is still free! Recover and fulfill transparently.
                $res = \AdMarketplaceService::confirmBookingPayment($bookingId, $userId, [
                    'transaction_id'             => $transactionId,
                    'payment_method'             => $gateway,
                    'wallet_credits_used'        => $walletUsable,
                    'allow_expired_if_slot_free' => true,
                ]);
                if (!empty($res['success'])) {
                    return [
                        'status_code' => 200,
                        'data'        => [
                            'status'         => 'paid',
                            'message'        => 'Ad booking recovered after hold expiry because slot was still available.',
                            'booking_id'     => $bookingId,
                            'booking_status' => $res['status'] ?? 'active',
                        ],
                    ];
                }
                if (empty($res['slot_taken'])) {
                    return [
                        'status_code' => 500,
                        'data'        => ['error' => $res['error'] ?? 'Failed to confirm recovered ad booking.'],
                    ];
                }
            }

            // Slot is already TAKEN -> record/promote payment cleanly, issue automatic refund, email buyer AND alert admin!
            $paidRupees = $amountReceived > 0 ? round($amountReceived / 100, 2) : max(0.0, round($totalBooking - $walletUsable, 2));
            $gwSlug = strtolower(strtok($gateway, ' +') ?: 'razorpay');
            $entityType = (($booking['promoted_type'] ?? '') === 'candidate_profile') ? 'candidate_boost' : 'ad_booking';
            $paymentId = $this->promoteOrRecordBookingPayment([
                'user_id'          => $userId,
                'amount'           => $paidRupees,
                'discount_amount'  => $walletUsable,
                'currency'         => self::getConfiguredCurrencyCode(),
                'payment_method'   => $gateway,
                'gateway'          => $gwSlug,
                'transaction_id'   => $transactionId,
                'entity_type'      => $entityType,
                'entity_id'        => $bookingId,
                'status'           => 'paid',
            ]);
            if (self::tableHasColumn($db, 'payments', 'needs_attention')) {
                $db->prepare("UPDATE payments SET needs_attention = 1, attention_reason = ? WHERE id = ?")
                   ->execute(['Ad payment arrived after 15-min hold expired and slot was already taken', $paymentId]);
            }
            $db->prepare("UPDATE ad_bookings SET status = 'expired', payment_id = COALESCE(payment_id, ?), admin_notes = ? WHERE id = ?")
               ->execute([$paymentId, 'Late payment received after hold expiry; slot occupied — triggering automatic refund', $bookingId]);

            $refundRes = $this->refundPayment($paymentId, 0, 'Automatic refund: Ad placement slot was booked by another advertiser after your 15-minute hold expired.');
            $refundOk = !empty($refundRes['success']);

            // Email buyer AND admin cleanly
            $uRowStmt = $db->prepare("SELECT email, full_name FROM users WHERE id = ? LIMIT 1");
            $uRowStmt->execute([$userId]);
            $buyer = $uRowStmt->fetch(PDO::FETCH_ASSOC);
            if ($buyer && !empty($buyer['email']) && class_exists('Mailer')) {
                $curSym = self::getConfiguredCurrencySymbol();
                $paidLabel = function_exists('formatCurrency') ? formatCurrency($paidRupees) : ($curSym . number_format($paidRupees, 2));
                $buyerSubject = $refundOk
                    ? 'Automatic Refund Issued — Ad Slot Expired'
                    : 'Ad Payment Action Required — Slot Expired';
                $buyerMsg = $refundOk
                    ? '<p>Hi ' . htmlspecialchars((string)$buyer['full_name'], ENT_QUOTES, 'UTF-8') . ',</p><p>Your payment of <strong>' . htmlspecialchars($paidLabel, ENT_QUOTES, 'UTF-8') . '</strong> for booking <strong>' . htmlspecialchars((string)$booking['booking_reference'], ENT_QUOTES, 'UTF-8') . '</strong> arrived after the 15-minute reservation hold ended and another campaign had already booked that slot.</p><p>We have automatically issued a full refund (Txn: <code>' . htmlspecialchars($transactionId, ENT_QUOTES, 'UTF-8') . '</code>).</p>'
                    : '<p>Hi ' . htmlspecialchars((string)$buyer['full_name'], ENT_QUOTES, 'UTF-8') . ',</p><p>Your payment for booking <strong>' . htmlspecialchars((string)$booking['booking_reference'], ENT_QUOTES, 'UTF-8') . '</strong> arrived after the 15-minute hold expired and the slot is no longer available. Automatic refund failed and our billing team has been alerted for immediate manual refund.</p>';
                try {
                    \Mailer::queue((string)$buyer['email'], (string)$buyer['full_name'], $buyerSubject, $buyerMsg, 1);
                } catch (\Throwable $mEx) {
                    error_log('activateAdBookingFromPayment buyer email error: ' . $mEx->getMessage());
                }
            }

            $adminEmailHtml = '<p>Ad booking <strong>' . htmlspecialchars((string)$booking['booking_reference'], ENT_QUOTES, 'UTF-8') . '</strong> received payment <code>' . htmlspecialchars($transactionId, ENT_QUOTES, 'UTF-8') . '</code> after hold expiry while slot was taken.</p>'
                . '<p><strong>Auto-Refund Status:</strong> ' . ($refundOk ? 'SUCCEEDED' : 'FAILED — Manual attention required') . '</p>';
            self::notifyAdminsPaymentAlert(
                $refundOk ? 'Late Expired Ad Hold Auto-Refunded' : 'URGENT: Expired Ad Hold Auto-Refund Failed',
                "Booking {$booking['booking_reference']} paid late ({$transactionId}) after slot taken. Auto-refund " . ($refundOk ? 'succeeded.' : 'FAILED: ' . ($refundRes['error'] ?? '')),
                '/admin/payments/attention',
                $adminEmailHtml
            );

            return [
                'status_code' => 200,
                'data'        => [
                    'status'     => $refundOk ? 'auto_refunded' : 'refund_failed_needs_attention',
                    'message'    => $refundOk
                        ? 'Hold expired and slot was taken; automatic refund issued and buyer/admin notified.'
                        : 'Hold expired and slot was taken; automatic refund failed and admin was alerted.',
                    'booking_id' => $bookingId,
                    'payment_id' => $paymentId,
                    'refunded'   => $refundOk,
                ],
            ];
        }

        $res = \AdMarketplaceService::confirmBookingPayment($bookingId, $userId, [
            'transaction_id'             => $transactionId,
            'payment_method'             => $gateway,
            'wallet_credits_used'        => $walletUsable,
            'allow_expired_if_slot_free' => true,
        ]);

        if (empty($res['success'])) {
            return [
                'status_code' => 500,
                'data'        => ['error' => $res['error'] ?? 'Failed to confirm ad payment.'],
            ];
        }

        return [
            'status_code' => 200,
            'data'        => [
                'status'         => 'paid',
                'message'        => 'Ad booking activated via webhook.',
                'booking_id'     => $bookingId,
                'booking_status' => $res['status'] ?? 'active',
            ],
        ];
    }

    /**
     * Acquire an atomic idempotency lock in `idempotency_keys`.
     * Stale 'processing' rows older than $staleSeconds (default 300s / 5m) count as failed and are retried.
     *
     * @return array{acquired: bool, reason?: string}
     */
    public static function acquireIdempotencyLock(PDO $db, string $key, int $staleSeconds = 300): array {
        $cleanKey = trim($key);
        if ($cleanKey === '') {
            return ['acquired' => true];
        }

        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $nowExpr = $isSqlite ? "datetime('now')" : 'NOW()';

        $stmt = $db->prepare("SELECT status, created_at, updated_at FROM idempotency_keys WHERE idempotency_key = :key LIMIT 1");
        $stmt->execute(['key' => $cleanKey]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $status = strtolower((string)($existing['status'] ?? ''));
            if ($status === 'processing') {
                $refTs = strtotime((string)($existing['created_at'] ?: ($existing['updated_at'] ?: 'now')));
                if ($refTs !== false && (time() - $refTs) > $staleSeconds) {
                    $db->prepare("UPDATE idempotency_keys SET status = 'failed', updated_at = {$nowExpr} WHERE idempotency_key = :key AND status = 'processing'")
                       ->execute(['key' => $cleanKey]);
                    $db->prepare("DELETE FROM idempotency_keys WHERE idempotency_key = :key AND status = 'failed'")
                       ->execute(['key' => $cleanKey]);
                } else {
                    return ['acquired' => false, 'reason' => 'processing'];
                }
            } elseif (in_array($status, ['success', 'paid'], true)) {
                return ['acquired' => false, 'reason' => 'completed'];
            } elseif ($status === 'failed') {
                $db->prepare("DELETE FROM idempotency_keys WHERE idempotency_key = :key")
                   ->execute(['key' => $cleanKey]);
            }
        }

        try {
            $db->prepare("INSERT INTO idempotency_keys (idempotency_key, status) VALUES (:key, 'processing')")
               ->execute(['key' => $cleanKey]);
            return ['acquired' => true];
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry') || str_contains($e->getMessage(), 'UNIQUE') || (int)$e->getCode() === 23000) {
                return ['acquired' => false, 'reason' => 'processing'];
            }
            throw $e;
        }
    }

    /**
     * Transition or remove an idempotency key (`failed`, `success`, or `delete`).
     */
    public static function releaseIdempotencyLock(PDO $db, ?string $key, string $status): void {
        $cleanKey = trim((string)$key);
        if ($cleanKey === '') {
            return;
        }
        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $nowExpr = $isSqlite ? "datetime('now')" : 'NOW()';

        if ($status === 'delete') {
            $db->prepare("DELETE FROM idempotency_keys WHERE idempotency_key = :key")
               ->execute(['key' => $cleanKey]);
            return;
        }
        $dbStatus = ($status === 'success' || $status === 'paid') ? 'success' : 'failed';
        $db->prepare("UPDATE idempotency_keys SET status = :st, updated_at = {$nowExpr} WHERE idempotency_key = :key")
           ->execute(['st' => $dbStatus, 'key' => $cleanKey]);
    }

    /**
     * Mark a 'created' order as 'pending' upon receiving an authorization event awaiting capture.
     */
    public function markOrderAuthorizedPending(string $gateway, string $gatewayOrderId): int {
        $gw = strtolower(trim($gateway));
        $ordId = trim($gatewayOrderId);
        if ($gw === '' || $ordId === '') {
            return 0;
        }
        $db = $this->getDb();
        $nowSql = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') ? "datetime('now')" : 'NOW()';
        $stmt = $db->prepare("UPDATE payments SET status = 'pending', updated_at = {$nowSql} WHERE gateway = ? AND gateway_order_id = ? AND status = 'created'");
        $stmt->execute([$gw, $ordId]);
        return $stmt->rowCount();
    }
}
