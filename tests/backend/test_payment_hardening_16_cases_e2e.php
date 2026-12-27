<?php
/**
 * NexHire - Comprehensive 16 Worst-Case Payment & Financial Hardening Test Suite
 *
 * Covers ALL 16 requested scenarios + schema/cron/capture/repurchase hardening:
 *  1. Pay twice fast (idempotency lock + 5-min expiry recovery)
 *  2. Two tabs (concurrent checkout serialization + carry-over repurchase guard)
 *  3. Gateway success then PHP killed before DB commit (cron & user reconciliation)
 *  4. Webhook before browser return (browser confirm recognizes already paid cleanly)
 *  5. Webhook delayed by 1 hour (Razorpay, PhonePe, Stripe 24h window)
 *  6. Same webhook sent 10 times at once (event_id lock -> 409 in-progress / 200 idempotent)
 *  7. Failed first delivery then retry (5xx retries 'failed' event_id cleanly)
 *  8. Refund before capture (uncaptured / created / pending / authorized rejected fail-closed)
 *  9. Double refund click (FOR UPDATE + refund_pending / refunded blocks 2nd click)
 * 10. Refund with gateway down (status='refund_failed', needs_attention=1, admin alert, sub preserved)
 * 11. Tampered amount and currency (checkout & webhooks reject wrong minor units or foreign currency)
 * 12. Expired session after payment (DB-backed order & PhonePe context recovers after Session wipe)
 * 13. Expired ad hold (late payment fulfills if slot free; auto-refunds & emails buyer+admin if taken)
 * 14. Coupon expiring during payment (checkout rejects; post-capture triggers auto-refund/flag)
 * 15. Wallet credits used twice (FOR UPDATE blocks 2nd deduction, balance never negative)
 * 16. Gateway timeout (fail-closed checkout, refund -> refund_failed, reconciliation flags attention)
 * Plus: Razorpay strict 'captured' vs 'authorized' explicit capture, carry-over extension,
 *       ON DELETE RESTRICT on payments/subscriptions + soft delete on plans/users,
 *       unique invoice_number, and cron_reconcile_payments.php lock/CLI check.
 */

define('IN_UNIT_TEST', true);
define('NEXHIRE_TEST_MODE', true);
define('NEXHIRE_TESTING', true);
define('APP_DEBUG', true);

require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/Container.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Models/Notification.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Services/PaymentService.php';
require_once dirname(__DIR__, 2) . '/app/Services/PaymentReconciliationService.php';
require_once dirname(__DIR__, 2) . '/app/Services/WebhookSignatureValidator.php';
require_once dirname(__DIR__, 2) . '/app/Services/RecruiterSubscriptionService.php';
if (file_exists(dirname(__DIR__, 2) . '/app/Services/ReferralService.php')) {
    require_once dirname(__DIR__, 2) . '/app/Services/ReferralService.php';
}
require_once dirname(__DIR__, 2) . '/app/Services/AdMarketplaceService.php';
require_once dirname(__DIR__, 2) . '/app/Services/Adapters/MockPaymentGateway.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/RecruiterController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/JobSeekerController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminBillingController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/PaymentWebhookController.php';

$passCount = 0;
$failCount = 0;

function assertPh(bool $condition, string $label, string $detail = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        echo "  [\033[32mPASS\033[0m] {$label}\n";
        if ($detail !== '') echo "         ↳ {$detail}\n";
        $passCount++;
    } else {
        echo "  [\033[31mFAIL\033[0m] {$label}\n";
        if ($detail !== '') echo "         ↳ {$detail}\n";
        $failCount++;
    }
}

class PhTestRecruiterController extends RecruiterController {
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public ?string $redirectUrl = null;
    public ?string $viewName = null;
    public ?array $viewData = null;

    public function __construct() {}
    public function view(string $view, array $data = [], string $layout = 'main'): void {
        $this->viewName = $view;
        $this->viewData = $data;
    }
    public function redirect(string $url): void { $this->redirectUrl = $url; }
    public function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }
    protected function validateCsrf(?string $customToken = null): bool { return true; }
    protected function requireRole(string ...$roles): void {}
    protected function requireAuth(): void {}
    public function reset(): void {
        $this->flashType = $this->flashMessage = $this->redirectUrl = $this->viewName = null;
        $this->viewData = null;
        $_POST = $_GET = [];
    }
}

class PhTestJobSeekerController extends JobSeekerController {
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public ?string $redirectUrl = null;
    public function __construct() {}
    public function redirect(string $url): void { $this->redirectUrl = $url; }
    public function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }
    protected function validateCsrf(?string $customToken = null): bool { return true; }
    protected function requireRole(string ...$roles): void {}
    protected function requireAuth(): void {}
}

class PhTestAdminBillingController extends AdminBillingController {
    public ?string $flashType = null;
    public ?string $flashMessage = null;
    public ?string $redirectUrl = null;
    public ?array $viewData = null;

    public function __construct() {}
    public function view(string $view, array $data = [], string $layout = 'main'): void {
        $this->viewData = $data;
    }
    public function redirect(string $url): void { $this->redirectUrl = $url; }
    public function flash(string $type, string $message): void {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }
    protected function validateCsrf(?string $customToken = null): bool { return true; }
    protected function requireRole(string ...$roles): void {}
    public function reset(): void {
        $this->flashType = $this->flashMessage = $this->redirectUrl = null;
        $this->viewData = null;
        $_POST = $_GET = [];
    }
}

class PhTestWebhookController extends PaymentWebhookController {
    private array $hdrs = [];
    public ?array $lastJson = null;
    public int $lastCode = 200;
    public bool $throwOnNextFulfill = false;

    public function __construct() {}
    public function setHeaders(array $h): void { $this->hdrs = $h; }
    protected function getHeader(string $name): string {
        foreach ($this->hdrs as $k => $v) {
            if (strcasecmp($k, $name) === 0) return (string)$v;
        }
        return parent::getHeader($name);
    }
    protected function respondWebhook(array $data, int $statusCode = 200): void {
        $this->lastJson = $data;
        $this->lastCode = $statusCode;
        $this->lastWebhookResponse = $data;
        $this->lastWebhookStatusCode = $statusCode;
    }
    protected function json($data, int $status = 200): void {
        $this->lastJson = is_array($data) ? $data : ['raw' => $data];
        $this->lastCode = $status;
        $this->lastWebhookResponse = $this->lastJson;
        $this->lastWebhookStatusCode = $status;
    }
    public function activateSubscriptionFromPayment(
        int $userId,
        int $planId,
        int $amountReceivedMinor,
        string $transactionId,
        string $paymentMethod = 'Gateway Webhook',
        string $couponCode = '',
        float $walletCredits = 0.0,
        ?string $gatewayOrderId = null
    ): array {
        if ($this->throwOnNextFulfill) {
            $this->throwOnNextFulfill = false;
            throw new \RuntimeException('Simulated webhook fulfilment DB failure');
        }
        return parent::activateSubscriptionFromPayment(
            $userId, $planId, $amountReceivedMinor, $transactionId, $paymentMethod, $couponCode, $walletCredits, $gatewayOrderId
        );
    }
}

$db = getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
PaymentService::clearSchemaCache();

// Mock gateway bound into Container so all services & controllers share it deterministically
$mockGw = new \App\Services\Adapters\MockPaymentGateway();
\Container::reset();
\Container::singletonService(\App\Contracts\PaymentGatewayInterface::class, $mockGw);

// Ensure clean test settings without mutating permanent admin config except resetting afterward
$origSettings = [];
$settingKeys = [
    'payment_gateway', 'razorpay_key_id', 'razorpay_key_secret', 'razorpay_webhook_secret', 'razorpay_payment_capture',
    'stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret',
    'phonepe_merchant_id', 'phonepe_salt_key', 'phonepe_salt_index',
    'currency', 'currency_symbol', 'payment_razorpay_enabled', 'payment_stripe_enabled', 'payment_phonepe_enabled',
    'referral_program_enabled', 'payment_allow_wallet_credits', 'wallet_max_checkout_discount_pct'
];
foreach ($settingKeys as $sk) {
    $st = $db->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ?");
    $st->execute([$sk]);
    $origSettings[$sk] = $st->fetchColumn();
}

$setTempSetting = static function (PDO $db, string $k, string $v): void {
    $db->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
       ->execute([$k, $v]);
};

$testRzpWhSecret = 'ph16_rzp_wh_secret_987654321';
$testStripeWhSecret = 'ph16_stripe_wh_secret_987654321';
$testPhonePeSalt = 'ph16_phonepe_salt_key_987654321';

$setTempSetting($db, 'payment_gateway', 'razorpay');
$setTempSetting($db, 'razorpay_key_id', 'rzp_test_ph16');
$setTempSetting($db, 'razorpay_key_secret', 'ph16_rzp_key_secret_123456');
$setTempSetting($db, 'razorpay_webhook_secret', $testRzpWhSecret);
$setTempSetting($db, 'stripe_publishable_key', 'pk_test_ph16');
$setTempSetting($db, 'stripe_secret_key', 'sk_test_ph16');
$setTempSetting($db, 'stripe_webhook_secret', $testStripeWhSecret);
$setTempSetting($db, 'phonepe_merchant_id', 'MERCHANT_PH16');
$setTempSetting($db, 'phonepe_salt_key', $testPhonePeSalt);
$setTempSetting($db, 'phonepe_salt_index', '1');
$setTempSetting($db, 'currency', 'INR');
$setTempSetting($db, 'currency_symbol', '₹');
$setTempSetting($db, 'payment_razorpay_enabled', '1');
$setTempSetting($db, 'payment_stripe_enabled', '1');
$setTempSetting($db, 'payment_phonepe_enabled', '1');
$setTempSetting($db, 'referral_program_enabled', '1');
$setTempSetting($db, 'payment_allow_wallet_credits', '1');
$setTempSetting($db, 'wallet_max_checkout_discount_pct', '100');
Cache::forget('site_settings_all');
getSetting('', '', true);

$createdUserIds = [];
$createdCompanyIds = [];
$createdPlanIds = [];
$createdJobIds = [];
$createdPlacementIds = [];
$createdPackageIds = [];
$createdBookingIds = [];
$createdCouponCodes = [];
$createdIkKeys = [];
$createdWhEvents = [];
$suiteStartTs = date('Y-m-d H:i:s');

try {
    echo "========================================================================\n";
    echo " NexHire 16 Worst-Case Payment & Financial Hardening E2E Test Suite\n";
    echo "========================================================================\n\n";

    // Create dedicated test users & plan
    $mkUser = static function (string $role, string $tag) use ($db, &$createdUserIds): int {
        $email = "ph16_{$tag}_" . bin2hex(random_bytes(4)) . "@test.local";
        $mobile = '9' . str_pad((string)random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT);
        $db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, mobile) VALUES (?, ?, ?, ?, 'active', 1, ?)")
           ->execute(["PH16 {$tag}", $email, password_hash('TestPass123!', PASSWORD_BCRYPT), $role, $mobile]);
        $id = (int)$db->lastInsertId();
        $createdUserIds[] = $id;
        return $id;
    };

    $recId = $mkUser('recruiter', 'rec1');
    $rec2Id = $mkUser('recruiter', 'rec2');
    $adminId = $mkUser('admin', 'adm1');
    // Ensure a company exists for recId so job creation / ads succeed cleanly
    $db->prepare("INSERT INTO companies (name, slug, is_verified, status, is_active) VALUES ('PH16 Corp', ?, 1, 'active', 1)")
       ->execute(['ph16-corp-' . bin2hex(random_bytes(3))]);
    $compId = (int)$db->lastInsertId();
    $createdCompanyIds[] = $compId;

    $planSlug = 'ph16-pro-' . bin2hex(random_bytes(3));
    $db->prepare("INSERT INTO subscription_plans (name, slug, description, price, duration_days, job_post_limit, resume_view_limit, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1)")
       ->execute(['PH16 Pro Plan', $planSlug, 'Hardening E2E Test Plan', 1999.00, 30, 10, 50]);
    $planId = (int)$db->lastInsertId();
    $createdPlanIds[] = $planId;

    $recCtrl = new PhTestRecruiterController();
    $admCtrl = new PhTestAdminBillingController();
    $whCtrl = new PhTestWebhookController();

    Session::start();
    Session::set('user_id', $recId);
    Session::set('user_role', ROLE_RECRUITER);
    Session::set('role', ROLE_RECRUITER);

    // =========================================================================
    // SCENARIO 1: Pay twice fast + 5-min stale processing recovery
    // =========================================================================
    echo "--- Scenario 1: Pay twice fast + Stale Idempotency Expiry ---\n";
    $ik1 = 'ph16_ik_fast_' . bin2hex(random_bytes(6));
    $createdIkKeys[] = $ik1;
    $db->prepare("INSERT INTO idempotency_keys (idempotency_key, status, created_at) VALUES (?, 'processing', NOW())")
       ->execute([$ik1]);

    Session::set('checkout_plan_id', $planId);
    Session::set('checkout_amount', 1999.00);
    Session::set('checkout_discount', 0.00);
    Session::set('checkout_coupon', null);
    Session::set('checkout_idempotency_key', $ik1);

    $recCtrl->reset();
    $_POST = ['payment_method' => 'razorpay', 'idempotency_key' => $ik1, 'razorpay_payment_id' => 'pay_fast_1', 'razorpay_order_id' => 'ord_fast_1', 'razorpay_signature' => 'sig_fast_1'];
    $recCtrl->confirmPayment();
    assertPh(
        $recCtrl->flashType === 'warning' && str_contains((string)$recCtrl->flashMessage, 'currently being processed'),
        "1a. Second fast click while key is fresh 'processing' (<5m) is blocked cleanly"
    );

    // Backdate idempotency key > 5 minutes (simulating crashed worker from earlier click)
    $db->prepare("UPDATE idempotency_keys SET created_at = DATE_SUB(NOW(), INTERVAL 7 MINUTE) WHERE idempotency_key = ?")
       ->execute([$ik1]);

    $staleOrdId = 'ord_stale_fast_' . uniqid();
    $stalePayId = 'pay_stale_fast_' . uniqid();
    $staleSig = hash_hmac('sha256', $staleOrdId . '|' . $stalePayId, 'mock_test_secret_key_12345');
    $mockGw->setPaymentOverride($stalePayId, [
        'id' => $stalePayId, 'order_id' => $staleOrdId, 'status' => 'captured',
        'captured' => true, 'amount' => 199900, 'currency' => 'INR'
    ]);
    Session::set('checkout_gateway_order_id', $staleOrdId);

    $recCtrl->reset();
    $_POST = [
        'payment_method'      => 'razorpay',
        'idempotency_key'     => $ik1,
        'razorpay_payment_id' => $stalePayId,
        'razorpay_order_id'   => $staleOrdId,
        'razorpay_signature'  => $staleSig,
    ];
    $recCtrl->confirmPayment();

    $ikStatus = $db->query("SELECT status FROM idempotency_keys WHERE idempotency_key = " . $db->quote($ik1))->fetchColumn();
    $stalePayRow = $db->query("SELECT * FROM payments WHERE transaction_id = " . $db->quote($stalePayId))->fetch(PDO::FETCH_ASSOC);
    assertPh(
        $recCtrl->flashType === 'success' && !empty($stalePayRow) && $stalePayRow['status'] === 'paid'
        && !empty($stalePayRow['invoice_number']) && in_array($ikStatus, ['completed', 'success'], true),
        "1b. Stale 'processing' idempotency key (>5m) expired to allow clean retry & issued unique invoice_number"
    );

    // =========================================================================
    // SCENARIO 2: Two tabs + Carry-over Repurchase Guard
    // =========================================================================
    echo "\n--- Scenario 2: Two tabs + Repurchase Carry-Over & Confirmation ---\n";
    // Tab B submits WITHOUT confirmation while active plan still has ~30 days left
    $recCtrl->reset();
    $_POST = ['plan_id' => $planId, 'require_active_confirm' => '1']; // no confirm_repurchase=1
    $recCtrl->subscribePlan();
    assertPh(
        $recCtrl->flashType === 'warning' && str_contains((string)$recCtrl->flashMessage, 'already have an active'),
        "2a. Active plan repurchase without explicit UI confirmation warns & halts checkout"
    );

    // Tab B explicitly confirms extending active plan (30 days left + 30 new days = ~60 days)
    $recCtrl->reset();
    $_POST = ['plan_id' => $planId, 'require_active_confirm' => '1', 'confirm_repurchase' => '1'];
    $recCtrl->subscribePlan();
    $ikTabB = 'ph16_ik_tabB_' . bin2hex(random_bytes(5));
    $createdIkKeys[] = $ikTabB;
    $ordTabB = 'ord_tabB_' . uniqid();
    $payTabB = 'pay_tabB_' . uniqid();
    $sigTabB = hash_hmac('sha256', $ordTabB . '|' . $payTabB, 'mock_test_secret_key_12345');
    $mockGw->setPaymentOverride($payTabB, [
        'id' => $payTabB, 'order_id' => $ordTabB, 'status' => 'captured',
        'captured' => true, 'amount' => 199900, 'currency' => 'INR'
    ]);
    Session::set('checkout_plan_id', $planId);
    Session::set('checkout_amount', 1999.00);
    Session::set('checkout_discount', 0.00);
    Session::set('checkout_coupon', null);
    Session::set('checkout_idempotency_key', $ikTabB);
    Session::set('checkout_gateway_order_id', $ordTabB);

    $recCtrl->reset();
    $_POST = [
        'payment_method'      => 'razorpay',
        'idempotency_key'     => $ikTabB,
        'razorpay_payment_id' => $payTabB,
        'razorpay_order_id'   => $ordTabB,
        'razorpay_signature'  => $sigTabB,
    ];
    $recCtrl->confirmPayment();

    $activeSubAfter = $db->query("SELECT DATEDIFF(ends_at, NOW()) AS days_rem FROM user_subscriptions WHERE user_id = {$recId} AND status = 'active' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertPh(
        $recCtrl->flashType === 'success' && !empty($activeSubAfter) && (int)$activeSubAfter['days_rem'] >= 58,
        "2b. Confirmed second purchase carries remaining ~30 days into new period (" . ($activeSubAfter['days_rem'] ?? 0) . " total days)"
    );

    // Simultaneous replay with same Tab B txn_id via confirmPayment or webhook must NOT create 3rd charge
    $cntPayBefore = (int)$db->query("SELECT COUNT(*) FROM payments WHERE transaction_id = " . $db->quote($payTabB))->fetchColumn();
    $whDupTab = $whCtrl->activateSubscriptionFromPayment($recId, $planId, 199900, $payTabB, 'Razorpay Gateway');
    $cntPayAfter = (int)$db->query("SELECT COUNT(*) FROM payments WHERE transaction_id = " . $db->quote($payTabB))->fetchColumn();
    assertPh(
        $cntPayBefore === 1 && $cntPayAfter === 1 && ($whDupTab['data']['status'] ?? '') === 'already_processed',
        "2c. Tab collision with identical transaction ID returns already_processed with strictly 1 payment row"
    );

    // =========================================================================
    // SCENARIO 3: Gateway success then PHP killed before DB commit
    // =========================================================================
    echo "\n--- Scenario 3: Gateway Success -> PHP Crash Before Commit -> Reconciliation ---\n";
    // Order persisted in pending state, gateway actually captured payment, PHP crashed before fulfill
    $recCrashUser = $mkUser('recruiter', 'crash');
    $crashOrdId = 'ord_crash_' . uniqid();
    $crashTxId = 'pay_crash_cap_' . uniqid();
    PaymentService::persistPendingOrderPayment($db, [
        'user_id'          => $recCrashUser,
        'amount'           => 1999.00,
        'currency'         => 'INR',
        'gateway'          => 'razorpay',
        'gateway_order_id' => $crashOrdId,
        'payment_method'   => 'Razorpay Gateway',
        'entity_type'      => 'subscription',
        'entity_id'        => $planId,
        'metadata'         => ['plan_id' => $planId, 'user_id' => $recCrashUser],
        'status'           => 'pending',
    ]);
    $crashPayRowId = (int)$db->query("SELECT id FROM payments WHERE gateway_order_id = " . $db->quote($crashOrdId))->fetchColumn();
    // Backdate created_at by 15 minutes (> 10 min threshold)
    $db->prepare("UPDATE payments SET created_at = DATE_SUB(NOW(), INTERVAL 15 MINUTE) WHERE id = ?")->execute([$crashPayRowId]);

    // Gateway holds captured payment under this order
    $mockGw->setOrderPayments($crashOrdId, [[
        'id'       => $crashTxId,
        'order_id' => $crashOrdId,
        'status'   => 'captured',
        'captured' => true,
        'amount'   => 199900,
        'currency' => 'INR',
    ]]);

    $reconRes = \PaymentReconciliationService::reconcilePendingPayments(10, 25, $recCrashUser);
    $reconciledPay = $db->query("SELECT * FROM payments WHERE id = {$crashPayRowId}")->fetch(PDO::FETCH_ASSOC);
    $reconciledSub = $db->query("SELECT * FROM user_subscriptions WHERE user_id = {$recCrashUser} AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertPh(
        ($reconRes['fulfilled'] ?? 0) === 1 && $reconciledPay['status'] === 'paid'
        && $reconciledPay['transaction_id'] === $crashTxId && !empty($reconciledSub) && (int)$reconciledSub['plan_id'] === $planId,
        "3. Stale pending order after PHP crash recovered via gateway fetchOrderPayments & plan activated"
    );

    // =========================================================================
    // SCENARIO 4: Webhook before browser return
    // =========================================================================
    echo "\n--- Scenario 4: Webhook Before Browser Return ---\n";
    $recWhFirst = $mkUser('recruiter', 'whfirst');
    $ordWhFirst = 'ord_whfirst_' . uniqid();
    $payWhFirst = 'pay_whfirst_' . uniqid();
    $sigWhFirst = hash_hmac('sha256', $ordWhFirst . '|' . $payWhFirst, 'mock_test_secret_key_12345');
    $mockGw->setPaymentOverride($payWhFirst, [
        'id' => $payWhFirst, 'order_id' => $ordWhFirst, 'status' => 'captured',
        'captured' => true, 'amount' => 199900, 'currency' => 'INR'
    ]);

    // Webhook arrives BEFORE browser submit
    $whPreRes = $whCtrl->activateSubscriptionFromPayment($recWhFirst, $planId, 199900, $payWhFirst, 'Razorpay Gateway', '', 0.0, $ordWhFirst);
    assertPh(($whPreRes['status_code'] ?? 500) === 200, "4a. Webhook arriving first activates subscription cleanly");

    // Browser now returns and submits confirmPayment()
    $ikWhFirst = 'ph16_ik_whfirst_' . bin2hex(random_bytes(5));
    $createdIkKeys[] = $ikWhFirst;
    Session::set('user_id', $recWhFirst);
    Session::set('checkout_plan_id', $planId);
    Session::set('checkout_amount', 1999.00);
    Session::set('checkout_discount', 0.00);
    Session::set('checkout_coupon', null);
    Session::set('checkout_idempotency_key', $ikWhFirst);
    Session::set('checkout_gateway_order_id', $ordWhFirst);

    $recCtrl->reset();
    $_POST = [
        'payment_method'      => 'razorpay',
        'idempotency_key'     => $ikWhFirst,
        'razorpay_payment_id' => $payWhFirst,
        'razorpay_order_id'   => $ordWhFirst,
        'razorpay_signature'  => $sigWhFirst,
    ];
    $recCtrl->confirmPayment();
    $cntWhFirstPays = (int)$db->query("SELECT COUNT(*) FROM payments WHERE user_id = {$recWhFirst}")->fetchColumn();
    $cntWhFirstSubs = (int)$db->query("SELECT COUNT(*) FROM user_subscriptions WHERE user_id = {$recWhFirst}")->fetchColumn();
    assertPh(
        $recCtrl->flashType === 'success' && $cntWhFirstPays === 1 && $cntWhFirstSubs === 1,
        "4b. Browser return after webhook sees paid state cleanly with strictly 1 payment & 1 subscription"
    );
    Session::set('user_id', $recId);

    // =========================================================================
    // SCENARIO 5: Webhook delayed by 1 hour (Razorpay, PhonePe, Stripe)
    // =========================================================================
    echo "\n--- Scenario 5: Webhook Delayed by 1 Hour (3600s) ---\n";
    $oneHourAgo = time() - 3600;
    $rzpDelayedPayload = json_encode([
        'event'      => 'payment.captured',
        'created_at' => $oneHourAgo,
        'payload'    => [
            'payment' => [
                'entity' => [
                    'id'       => 'pay_1h_rzp_' . uniqid(),
                    'order_id' => 'ord_1h_rzp_' . uniqid(),
                    'amount'   => 199900,
                    'currency' => 'INR',
                    'status'   => 'captured',
                    'notes'    => ['user_id' => $recWhFirst, 'plan_id' => $planId],
                ]
            ]
        ]
    ]);
    $rzpDelayedSig = hash_hmac('sha256', $rzpDelayedPayload, $testRzpWhSecret);
    $createdWhEvents[] = hash('sha256', $rzpDelayedPayload);
    $whCtrl->setRawPayload($rzpDelayedPayload);
    $whCtrl->setHeaders(['X-Razorpay-Signature' => $rzpDelayedSig]);
    $whCtrl->handleRazorpay();
    assertPh(
        $whCtrl->lastCode === 200 && ($whCtrl->lastJson['status'] ?? '') === 'paid',
        "5a. Razorpay 1-hour delayed webhook accepted & processed cleanly (dedup by event_id)"
    );

    $stripe1hPayload = json_encode(['id' => 'evt_1h_st_' . uniqid(), 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => 'pi_1h', 'amount_received' => 199900]]]);
    $stripe1hSig = "t={$oneHourAgo},v1=" . hash_hmac('sha256', "{$oneHourAgo}.{$stripe1hPayload}", $testStripeWhSecret);
    $stripe1hVal = \App\Services\WebhookSignatureValidator::verifyStripe($stripe1hPayload, $stripe1hSig, $testStripeWhSecret);
    $pp1hB64 = base64_encode(json_encode(['success' => true, 'code' => 'PAYMENT_SUCCESS']));
    $pp1hChk = hash('sha256', $pp1hB64 . $testPhonePeSalt) . '###1';
    $pp1hVal = \App\Services\WebhookSignatureValidator::verifyPhonePe($pp1hB64, $pp1hChk, $testPhonePeSalt, '1', $oneHourAgo);
    assertPh(
        $stripe1hVal['valid'] === true && $pp1hVal['valid'] === true,
        "5b. Stripe (24h window) & PhonePe (no ts cutoff) both accept 1-hour delayed webhooks"
    );

    // =========================================================================
    // SCENARIO 6: Same webhook sent 10 times at once
    // =========================================================================
    echo "\n--- Scenario 6: Same Webhook Sent 10 Times ---\n";
    $evt10Id = 'evt_burst10_' . bin2hex(random_bytes(5));
    $createdWhEvents[] = $evt10Id;
    $ps = new PaymentService($db, $mockGw);

    // 1st arrival enters 'processing'
    $r1 = $ps->recordWebhookEvent('razorpay', $evt10Id, 'payment.captured', '{"burst":10}');
    $inProgressBlocked = 0;
    for ($i = 2; $i <= 10; $i++) {
        $rn = $ps->recordWebhookEvent('razorpay', $evt10Id, 'payment.captured', '{"burst":10}');
        if ($rn['allowed'] === false && !empty($rn['in_progress'])) {
            $inProgressBlocked++;
        }
    }
    assertPh(
        $r1['allowed'] === true && $inProgressBlocked === 9,
        "6a. Concurrent 9 deliveries during active 'processing' blocked with in_progress (409 conflict)"
    );

    // Complete 1st arrival, verify remaining retries skip as duplicate 'processed'
    $ps->markWebhookEvent('razorpay', $evt10Id, 'processed');
    $postDone = $ps->recordWebhookEvent('razorpay', $evt10Id, 'payment.captured', '{"burst":10}');
    assertPh(
        $postDone['allowed'] === false && !empty($postDone['duplicate']) && empty($postDone['in_progress']),
        "6b. Delivery after 'processed' returns duplicate skip cleanly"
    );

    // =========================================================================
    // SCENARIO 7: Failed first delivery then retry (same event_id recovers!)
    // =========================================================================
    echo "\n--- Scenario 7: Failed First Webhook Delivery Then Retry ---\n";
    $recRetryUser = $mkUser('recruiter', 'whretry');
    $retryEvtId = 'evt_retry_fail_' . bin2hex(random_bytes(5));
    $retryTxId = 'pay_retry_' . uniqid();
    $createdWhEvents[] = $retryEvtId;
    $retryPayload = json_encode([
        'id'      => $retryEvtId,
        'event'   => 'payment.captured',
        'payload' => [
            'payment' => [
                'entity' => [
                    'id'       => $retryTxId,
                    'order_id' => 'ord_retry_' . uniqid(),
                    'amount'   => 199900,
                    'currency' => 'INR',
                    'status'   => 'captured',
                    'notes'    => ['user_id' => $recRetryUser, 'plan_id' => $planId],
                ]
            ]
        ]
    ]);
    $retrySig = hash_hmac('sha256', $retryPayload, $testRzpWhSecret);
    $whCtrl->setRawPayload($retryPayload);
    $whCtrl->setHeaders(['X-Razorpay-Signature' => $retrySig, 'X-Razorpay-Event-Id' => $retryEvtId]);
    $whCtrl->throwOnNextFulfill = true;
    $whCtrl->handleRazorpay();

    $whRowAfterFail = $db->query("SELECT status, attempts FROM webhook_events WHERE event_id = " . $db->quote($retryEvtId))->fetch(PDO::FETCH_ASSOC);
    assertPh(
        $whCtrl->lastCode === 500 && ($whRowAfterFail['status'] ?? '') === 'failed',
        "7a. First failed webhook returns HTTP 500 & stores status='failed' so gateway retries"
    );

    // Retry with EXACT SAME event_id -> must re-process and activate subscription!
    $whCtrl->setRawPayload($retryPayload);
    $whCtrl->setHeaders(['X-Razorpay-Signature' => $retrySig, 'X-Razorpay-Event-Id' => $retryEvtId]);
    $whCtrl->handleRazorpay();
    $whRowAfterRetry = $db->query("SELECT status, attempts FROM webhook_events WHERE event_id = " . $db->quote($retryEvtId))->fetch(PDO::FETCH_ASSOC);
    $retrySub = $db->query("SELECT * FROM user_subscriptions WHERE user_id = {$recRetryUser} AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertPh(
        $whCtrl->lastCode === 200 && ($whRowAfterRetry['status'] ?? '') === 'processed'
        && (int)($whRowAfterRetry['attempts'] ?? 0) >= 2 && !empty($retrySub),
        "7b. Retry with same event_id re-processes cleanly (attempts=" . ($whRowAfterRetry['attempts'] ?? 0) . ") & activates plan"
    );

    // =========================================================================
    // SCENARIO 8: Refund before capture & Razorpay strict captured check
    // =========================================================================
    echo "\n--- Scenario 8: Refund Before Capture & Razorpay Strict Capture ---\n";
    Session::set('user_id', $adminId);
    Session::set('user_role', ROLE_ADMIN);
    // 8a. Attempting refund on 'created' / 'pending' payment fails before gateway refund call
    $db->prepare("INSERT INTO payments (user_id, amount, currency, status, gateway, payment_method, transaction_id) VALUES (?, 1999.00, 'INR', 'pending', 'razorpay', 'Razorpay Gateway', ?)")
       ->execute([$recRetryUser, 'pay_pend_ref_' . uniqid()]);
    $pendPayId = (int)$db->lastInsertId();
    $admCtrl->reset();
    $admCtrl->refundPayment((string)$pendPayId);
    $pendAfter = $db->query("SELECT status FROM payments WHERE id = {$pendPayId}")->fetchColumn();
    assertPh(
        $admCtrl->flashType === 'error' && $pendAfter === 'pending' && empty($mockGw->getRefunds()),
        "8a. Refund attempted before capture ('pending') rejected without calling gateway refund"
    );

    // 8b. Razorpay 'authorized' (uncaptured) rejected on checkout if capture fails; succeeds once captured
    $authOrdId = 'ord_auth_' . uniqid();
    $authTxId = 'pay_auth_only_' . uniqid();
    $mockGw->setPaymentOverride($authTxId, [
        'id' => $authTxId, 'order_id' => $authOrdId, 'status' => 'authorized',
        'captured' => false, 'amount' => 199900, 'currency' => 'INR'
    ]);
    $mockGw->setAutoCaptureEnabled(false); // simulate capture declined
    $authResDeclined = PaymentService::verifyGatewayCheckoutSubmission('razorpay', 1999.00, [
        'razorpay_payment_id' => $authTxId,
        'razorpay_order_id'   => $authOrdId,
        'razorpay_signature'  => hash_hmac('sha256', $authOrdId . '|' . $authTxId, 'mock_test_secret_key_12345'),
    ], '', $recRetryUser);
    assertPh(
        $authResDeclined['verified'] === false && str_contains((string)$authResDeclined['error'], 'captured'),
        "8b. Uncaptured Razorpay 'authorized' payment rejected when explicit capture fails"
    );

    $mockGw->setAutoCaptureEnabled(true); // now explicit capturePayment succeeds
    $authResCaptured = PaymentService::verifyGatewayCheckoutSubmission('razorpay', 1999.00, [
        'razorpay_payment_id' => $authTxId,
        'razorpay_order_id'   => $authOrdId,
        'razorpay_signature'  => hash_hmac('sha256', $authOrdId . '|' . $authTxId, 'mock_test_secret_key_12345'),
    ], '', $recRetryUser);
    assertPh(
        $authResCaptured['verified'] === true,
        "8c. Razorpay 'authorized' explicitly captured by PaymentService before activation"
    );

    // =========================================================================
    // SCENARIO 9: Double refund click ('refund_pending' + 'refunded' FOR UPDATE)
    // =========================================================================
    echo "\n--- Scenario 9: Double Refund Click Protection ---\n";
    $db->prepare("INSERT INTO payments (user_id, amount, currency, status, gateway, payment_method, transaction_id) VALUES (?, 1999.00, 'INR', 'refund_pending', 'razorpay', 'Razorpay Gateway', ?)")
       ->execute([$recRetryUser, 'pay_inflight_' . uniqid()]);
    $inFlightPayId = (int)$db->lastInsertId();
    $admCtrl->reset();
    $admCtrl->refundPayment((string)$inFlightPayId);
    assertPh(
        $admCtrl->flashType === 'error' && str_contains((string)$admCtrl->flashMessage, 'already in progress'),
        "9a. Concurrent refund click while 'refund_pending' blocked cleanly inside FOR UPDATE check"
    );

    // Refund paid retry payment once, then click 2nd time
    $paidRetryRowId = (int)$db->query("SELECT id FROM payments WHERE transaction_id = " . $db->quote($retryTxId))->fetchColumn();
    $mockGw->setPaymentOverride($retryTxId, ['id' => $retryTxId, 'status' => 'captured', 'captured' => true, 'amount' => 199900, 'currency' => 'INR']);
    $admCtrl->reset();
    $admCtrl->refundPayment((string)$paidRetryRowId);
    $afterRef1 = $db->query("SELECT status, refund_id FROM payments WHERE id = {$paidRetryRowId}")->fetch(PDO::FETCH_ASSOC);
    $admCtrl->reset();
    $admCtrl->refundPayment((string)$paidRetryRowId);
    assertPh(
        ($afterRef1['status'] ?? '') === 'refunded' && !empty($afterRef1['refund_id'])
        && $admCtrl->flashType === 'error' && str_contains((string)$admCtrl->flashMessage, 'already been refunded'),
        "9b. First refund stores refund_id & 'refunded'; 2nd click blocked strictly"
    );

    // =========================================================================
    // SCENARIO 10: Refund with gateway down -> 'refund_failed' + admin alert + retry
    // =========================================================================
    echo "\n--- Scenario 10: Refund With Gateway Down ---\n";
    $gwDownTxId = 'pay_gwdown_' . uniqid();
    $db->prepare("INSERT INTO payments (user_id, amount, currency, status, gateway, payment_method, transaction_id) VALUES (?, 1999.00, 'INR', 'paid', 'razorpay', 'Razorpay Gateway', ?)")
       ->execute([$recWhFirst, $gwDownTxId]);
    $gwDownPayId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, payment_id, starts_at, ends_at, status) VALUES (?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY), 'active')")
       ->execute([$recWhFirst, $planId, $gwDownPayId]);
    $gwDownSubId = (int)$db->lastInsertId();
    $db->prepare("UPDATE payments SET subscription_id = ? WHERE id = ?")->execute([$gwDownSubId, $gwDownPayId]);
    $mockGw->setPaymentOverride($gwDownTxId, ['id' => $gwDownTxId, 'status' => 'captured', 'captured' => true, 'amount' => 199900, 'currency' => 'INR']);

    $admCtrl->reset();
    $_POST = ['simulate_gateway_failure' => '1'];
    $admCtrl->refundPayment((string)$gwDownPayId);
    $payDown = $db->query("SELECT status, needs_attention, refund_error FROM payments WHERE id = {$gwDownPayId}")->fetch(PDO::FETCH_ASSOC);
    $subDown = $db->query("SELECT status FROM user_subscriptions WHERE id = {$gwDownSubId}")->fetchColumn();
    $alertCnt = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$adminId} AND title LIKE '%Refund Failed%'")->fetchColumn();
    assertPh(
        ($payDown['status'] ?? '') === 'refund_failed' && (int)($payDown['needs_attention'] ?? 0) === 1
        && !empty($payDown['refund_error']) && $subDown === 'active' && $alertCnt > 0,
        "10a. Gateway down marks 'refund_failed', flags needs_attention=1, keeps subscription active, alerts admin"
    );

    // Retry when gateway recovers -> succeeds!
    $admCtrl->reset();
    $admCtrl->refundPayment((string)$gwDownPayId);
    $payRecovered = $db->query("SELECT status, needs_attention, refund_id FROM payments WHERE id = {$gwDownPayId}")->fetch(PDO::FETCH_ASSOC);
    $subRecovered = $db->query("SELECT status, refund_status FROM user_subscriptions WHERE id = {$gwDownSubId}")->fetch(PDO::FETCH_ASSOC);
    assertPh(
        ($payRecovered['status'] ?? '') === 'refunded' && (int)($payRecovered['needs_attention'] ?? 1) === 0
        && !empty($payRecovered['refund_id']) && ($subRecovered['status'] ?? '') === 'cancelled',
        "10b. Retrying 'refund_failed' once gateway recovers transitions cleanly to 'refunded' & cancels sub"
    );
    Session::set('user_id', $recId);
    Session::set('user_role', ROLE_RECRUITER);

    // =========================================================================
    // SCENARIO 11: Tampered amount & tampered currency
    // =========================================================================
    echo "\n--- Scenario 11: Tampered Amount & Currency ---\n";
    $tampOrd = 'ord_tamp_' . uniqid();
    $tampPayAmt = 'pay_tamp_amt_' . uniqid();
    $mockGw->setPaymentOverride($tampPayAmt, ['id' => $tampPayAmt, 'order_id' => $tampOrd, 'status' => 'captured', 'captured' => true, 'amount' => 100, 'currency' => 'INR']);
    $resAmt = PaymentService::verifyGatewayCheckoutSubmission('razorpay', 1999.00, [
        'razorpay_payment_id' => $tampPayAmt, 'razorpay_order_id' => $tampOrd,
        'razorpay_signature'  => hash_hmac('sha256', $tampOrd . '|' . $tampPayAmt, 'mock_test_secret_key_12345')
    ], '', $recWhFirst);

    $tampPayCur = 'pay_tamp_cur_' . uniqid();
    $mockGw->setPaymentOverride($tampPayCur, ['id' => $tampPayCur, 'order_id' => $tampOrd, 'status' => 'captured', 'captured' => true, 'amount' => 199900, 'currency' => 'USD']);
    $resCur = PaymentService::verifyGatewayCheckoutSubmission('razorpay', 1999.00, [
        'razorpay_payment_id' => $tampPayCur, 'razorpay_order_id' => $tampOrd,
        'razorpay_signature'  => hash_hmac('sha256', $tampOrd . '|' . $tampPayCur, 'mock_test_secret_key_12345')
    ], '', $recWhFirst);

    assertPh(
        $resAmt['verified'] === false && str_contains(strtolower((string)$resAmt['error']), 'amount')
        && $resCur['verified'] === false && str_contains(strtolower((string)$resCur['error']), 'currency'),
        "11. Checkout rejects both minor-unit amount tampering (100 vs 199900) and foreign currency (USD vs INR)"
    );

    // =========================================================================
    // SCENARIO 12: Expired session after payment + "I paid" self-service check
    // =========================================================================
    echo "\n--- Scenario 12: Expired Session Recovery + Self-Service Verify ---\n";
    $recSessUser = $mkUser('recruiter', 'sess');
    $ppTxnId = 'PP_PH16_' . strtoupper(bin2hex(random_bytes(4)));
    PaymentService::persistPendingOrderPayment($db, [
        'user_id'          => $recSessUser,
        'amount'           => 1999.00,
        'currency'         => 'INR',
        'gateway'          => 'phonepe',
        'gateway_order_id' => $ppTxnId,
        'transaction_id'   => $ppTxnId,
        'payment_method'   => 'PhonePe Gateway',
        'entity_type'      => 'subscription',
        'entity_id'        => $planId,
        'metadata'         => ['plan_id' => $planId, 'user_id' => $recSessUser, 'scope' => 'subscription'],
        'status'           => 'pending',
    ]);
    // Clear Session & Cache completely to simulate expired session!
    Session::remove('checkout_plan_id');
    Session::remove('checkout_amount');
    Session::remove('phonepe_txn_id');
    Cache::forget('phonepe_order_' . $ppTxnId);

    $mockGw->setPaymentOverride($ppTxnId, [
        'id' => $ppTxnId, 'status' => 'captured', 'code' => 'PAYMENT_SUCCESS',
        'amount' => 199900, 'currency' => 'INR'
    ]);

    // Simulate user clicking "I paid but my plan is not active"
    Session::set('user_id', $recSessUser);
    $recCtrl->reset();
    $_POST = ['return_to' => 'billing'];
    $recCtrl->verifyPendingPayments();

    $sessSub = $db->query("SELECT * FROM user_subscriptions WHERE user_id = {$recSessUser} AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $sessPay = $db->query("SELECT status FROM payments WHERE transaction_id = " . $db->quote($ppTxnId))->fetchColumn();
    assertPh(
        $recCtrl->flashType === 'success' && $sessPay === 'paid' && !empty($sessSub),
        "12. User 'I paid' verify button recovers expired checkout session via DB metadata & activates plan"
    );
    Session::set('user_id', $recId);

    // =========================================================================
    // SCENARIO 13: Expired Ad Hold (Slot free -> fulfill; Slot taken -> auto refund + emails)
    // =========================================================================
    echo "\n--- Scenario 13: Expired Ad Hold (Free vs Slot Taken Auto-Refund) ---\n";
    // Create isolated ad placement & package
    $plSlug = 'ph16-slot-' . bin2hex(random_bytes(3));
    $db->prepare("INSERT INTO ad_placements (slug, name, page_module, position, max_concurrent, allowed_ad_types, is_active) VALUES (?, 'PH16 Test Slot', 'jobs', 'sidebar', 1, 'sponsored_job', 1)")
       ->execute([$plSlug]);
    $plId = (int)$db->lastInsertId();
    $createdPlacementIds[] = $plId;

    $db->prepare("INSERT INTO ad_packages (placement_id, ad_type, name, duration_days, price, is_active) VALUES (?, 'sponsored_job', 'PH16 7-Day', 7, 1000.00, 1)")
       ->execute([$plId]);
    $pkgId = (int)$db->lastInsertId();
    $createdPackageIds[] = $pkgId;

    $db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, description, location_text, city, job_type, status) VALUES (?, ?, 'PH16 Promoted Job', ?, 'Desc', 'Mumbai, IN', 'Mumbai', 'full_time', 'active')")
       ->execute([$recId, $compId, 'ph16-job-' . bin2hex(random_bytes(3))]);
    $jobId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobId;

    $sDate = date('Y-m-d', strtotime('+5 days'));
    $eDate = date('Y-m-d', strtotime('+11 days'));
    $bookRefA = 'AD_PH16_A_' . bin2hex(random_bytes(3));
    $db->prepare("INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, headline, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount, hold_expires_at, created_at, updated_at) VALUES (?, ?, ?, 'PH16 Camp A', 'sponsored_job', 'Hire Fast', 'job', ?, ?, ?, ?, 'expired', 1000.00, 180.00, 1180.00, DATE_SUB(NOW(), INTERVAL 20 MINUTE), DATE_SUB(NOW(), INTERVAL 35 MINUTE), NOW())")
       ->execute([$bookRefA, $plId, $recId, $jobId, $pkgId, $sDate, $eDate]);
    $bookIdA = (int)$db->lastInsertId();
    $createdBookingIds[] = $bookIdA;

    // 13a. Hold expired cleanly, slot is STILL FREE -> must fulfill!
    $adFreeTx = 'pay_ad_free_' . uniqid();
    $mockGw->setPaymentOverride($adFreeTx, ['id' => $adFreeTx, 'status' => 'captured', 'captured' => true, 'amount' => 118000, 'currency' => 'INR']);
    $resAdFree = $ps->activateAdBookingFromPayment($recId, $bookIdA, $bookRefA, 118000, $adFreeTx, 'Razorpay Gateway');
    $bkA = $db->query("SELECT status FROM ad_bookings WHERE id = {$bookIdA}")->fetchColumn();
    assertPh(
        ($resAdFree['status_code'] ?? 500) === 200 && in_array($bkA, ['active', 'scheduled', 'paid_pending_review'], true),
        "13a. Late payment after expired hold STILL FULFILLS when slot remains free (status={$bkA})"
    );

    // 13b. Another booking hold on same slot expires, and Booking A already occupies slot -> must AUTO-REFUND + email buyer & admin!
    $bookRefB = 'AD_PH16_B_' . bin2hex(random_bytes(3));
    $db->prepare("INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, headline, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount, hold_expires_at, created_at, updated_at) VALUES (?, ?, ?, 'PH16 Camp B', 'sponsored_job', 'Hire Too Late', 'job', ?, ?, ?, ?, 'expired', 1000.00, 180.00, 1180.00, DATE_SUB(NOW(), INTERVAL 20 MINUTE), DATE_SUB(NOW(), INTERVAL 35 MINUTE), NOW())")
       ->execute([$bookRefB, $plId, $rec2Id, $jobId, $pkgId, $sDate, $eDate]);
    $bookIdB = (int)$db->lastInsertId();
    $createdBookingIds[] = $bookIdB;

    $adTakenTx = 'pay_ad_taken_' . uniqid();
    $mockGw->reset();
    $mockGw->setPaymentOverride($adTakenTx, ['id' => $adTakenTx, 'status' => 'captured', 'captured' => true, 'amount' => 118000, 'currency' => 'INR']);
    $resAdTaken = $ps->activateAdBookingFromPayment($rec2Id, $bookIdB, $bookRefB, 118000, $adTakenTx, 'Razorpay Gateway');
    $takenPayRow = $db->query("SELECT status, refund_id, attention_reason FROM payments WHERE transaction_id = " . $db->quote($adTakenTx))->fetch(PDO::FETCH_ASSOC);
    $buyerEmailCnt = (int)$db->query("SELECT COUNT(*) FROM email_queue WHERE subject LIKE '%Automatic Refund%' AND created_at >= " . $db->quote($suiteStartTs))->fetchColumn();
    assertPh(
        ($resAdTaken['data']['status'] ?? '') === 'auto_refunded'
        && ($takenPayRow['status'] ?? '') === 'refunded' && !empty($takenPayRow['refund_id'])
        && !empty($mockGw->getRefunds()) && $buyerEmailCnt > 0,
        "13b. Expired ad hold with slot taken triggers automatic refund + buyer & admin email notifications"
    );

    // =========================================================================
    // SCENARIO 14: Coupon expiring during payment
    // =========================================================================
    echo "\n--- Scenario 14: Coupon Expiring During Payment ---\n";
    $coupCode = 'PH16EXP' . strtoupper(bin2hex(random_bytes(2)));
    $createdCouponCodes[] = $coupCode;
    $db->prepare("INSERT INTO coupons (code, discount_percent, max_uses, used_count, expires_at, is_active) VALUES (?, 50.00, 5, 0, DATE_ADD(NOW(), INTERVAL 1 HOUR), 1)")
       ->execute([$coupCode]);

    // Step 1: Recruiter initiates checkout while coupon is still valid (discount 50% -> ₹999.50)
    Session::set('user_id', $recSessUser);
    $recCtrl->reset();
    $_POST = ['plan_id' => $planId, 'coupon_code' => $coupCode];
    $recCtrl->subscribePlan();

    // Now coupon expires BEFORE payment confirmation!
    $db->prepare("UPDATE coupons SET expires_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE code = ?")->execute([$coupCode]);

    // 14a. Browser checkout confirmation fails closed BEFORE capturing/activating
    $ikCoup = 'ph16_ik_coup_' . bin2hex(random_bytes(5));
    $createdIkKeys[] = $ikCoup;
    Session::set('checkout_idempotency_key', $ikCoup);
    $recCtrl->reset();
    $_POST = [
        'payment_method'      => 'razorpay',
        'idempotency_key'     => $ikCoup,
        'razorpay_payment_id' => 'pay_coup_blocked_' . uniqid(),
        'razorpay_order_id'   => 'ord_coup_blocked',
        'razorpay_signature'  => hash_hmac('sha256', 'ord_coup_blocked|pay_coup_blocked', 'mock_test_secret_key_12345'),
    ];
    $recCtrl->confirmPayment();
    assertPh(
        $recCtrl->flashType === 'error' && str_contains(strtolower((string)$recCtrl->flashMessage), 'coupon'),
        "14a. Coupon expired mid-checkout rejects browser payment confirmation before activation"
    );

    // 14b. Gateway webhook arrives with discounted capture AFTER coupon expired
    // First create pre-quoted pending order before expiry (normal flow): -> auto-refunds cleanly
    $coupOrdId = 'ord_coup_late_' . uniqid();
    $coupLateTx = 'pay_coup_late_' . uniqid();
    $mockGw->reset();
    $mockGw->setPaymentOverride($coupLateTx, ['id' => $coupLateTx, 'order_id' => $coupOrdId, 'status' => 'captured', 'captured' => true, 'amount' => 99950, 'currency' => 'INR']);
    $db->prepare("UPDATE coupons SET expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE code = ?")->execute([$coupCode]);
    PaymentService::persistPendingOrderPayment($db, [
        'user_id'          => $recSessUser,
        'amount'           => 999.50,
        'discount_amount'  => 999.50,
        'currency'         => 'INR',
        'gateway'          => 'razorpay',
        'gateway_order_id' => $coupOrdId,
        'payment_method'   => 'Razorpay Gateway',
        'entity_type'      => 'subscription',
        'entity_id'        => $planId,
        'coupon_code'      => $coupCode,
        'status'           => 'created',
    ]);
    $db->prepare("UPDATE coupons SET expires_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE code = ?")->execute([$coupCode]);
    $resCoupLate = $whCtrl->activateSubscriptionFromPayment($recSessUser, $planId, 99950, $coupLateTx, 'Razorpay Gateway', $coupCode, 0.0, $coupOrdId);
    $coupUsed = (int)$db->query("SELECT used_count FROM coupons WHERE code = " . $db->quote($coupCode))->fetchColumn();
    $coupPayRow = $db->query("SELECT status, needs_attention FROM payments WHERE transaction_id = " . $db->quote($coupLateTx))->fetch(PDO::FETCH_ASSOC);
    assertPh(
        ($resCoupLate['status_code'] ?? 500) === 200
        && ($resCoupLate['data']['status'] ?? '') === 'coupon_expired_refunded'
        && $coupUsed === 0 && ($coupPayRow['status'] ?? '') === 'refunded',
        "14b. Post-capture expired coupon (pre-quoted order) triggers auto-refund & preserves coupon used_count=0"
    );
    Session::set('user_id', $recId);

    // =========================================================================
    // SCENARIO 15: Wallet credits disabled (OQ-01) / double-spend guard
    // =========================================================================
    echo "\n--- Scenario 15: Wallet Credits Double-Spend / OQ-01 Removal Defense ---\n";
    $walletUser = $mkUser('recruiter', 'wallet');
    if (class_exists('ReferralService', false)) {
        ReferralService::adminAdjustWallet($walletUser, 500.00, 'PH16 Wallet Seed', $adminId);
        $balStart = ReferralService::getWalletBalance($walletUser);

        // First deduction (₹500 wallet + ₹1499 gateway = ₹1999)
        $wTx1 = 'pay_w1_' . uniqid();
        $wTx2 = 'pay_w2_' . uniqid();
        $wRes1 = $whCtrl->activateSubscriptionFromPayment($walletUser, $planId, 149900, $wTx1, 'Razorpay Gateway', '', 500.00);
        $balMid = ReferralService::getWalletBalance($walletUser);

        // Second attempt trying to use same ₹500 wallet credits again!
        $wRes2 = $whCtrl->activateSubscriptionFromPayment($walletUser, $planId, 149900, $wTx2, 'Razorpay Gateway', '', 500.00);
        $balEnd = ReferralService::getWalletBalance($walletUser);
        $w2RowCount = (int)$db->query("SELECT COUNT(*) FROM payments WHERE transaction_id = " . $db->quote($wTx2) . " AND status = 'paid'")->fetchColumn();
        assertPh(
            $balStart === 500.00 && ($wRes1['status_code'] ?? 500) === 200 && $balMid === 0.00
            && ($wRes2['status_code'] ?? 200) === 400 && $balEnd === 0.00 && $w2RowCount === 0,
            "15. Concurrent/repeated ₹500 wallet credit use strictly rejected on 2nd attempt; balance locked at ₹0.00"
        );
    } else {
        $wTx1 = 'pay_w1_oq01_' . uniqid();
        $wRes1 = $whCtrl->activateSubscriptionFromPayment($walletUser, $planId, 149900, $wTx1, 'Razorpay Gateway', '', 500.00);
        $w1SubCount = (int)$db->query("SELECT COUNT(*) FROM user_subscriptions WHERE user_id = " . (int)$walletUser . " AND status = 'active'")->fetchColumn();
        assertPh(
            ($wRes1['status_code'] ?? 200) !== 200 && $w1SubCount === 0,
            "15. Wallet credit redemption removed (OQ-01); ₹500 wallet offset request cannot activate ₹1999 plan"
        );
    }

    // =========================================================================
    // SCENARIO 16: Gateway Timeout Resilience
    // =========================================================================
    echo "\n--- Scenario 16: Gateway Timeout Resilience ---\n";
    $mockGw->setSimulateFetchTimeout(true);
    $toOrdId = 'ord_to_' . uniqid();
    $toPayId = 'pay_to_' . uniqid();
    $toVerify = PaymentService::verifyGatewayCheckoutSubmission('razorpay', 1999.00, [
        'razorpay_payment_id' => $toPayId, 'razorpay_order_id' => $toOrdId,
        'razorpay_signature'  => hash_hmac('sha256', $toOrdId . '|' . $toPayId, 'mock_test_secret_key_12345')
    ], '', $walletUser);

    // Pending payment hitting timeout during reconciliation -> flags needs_attention=1
    $db->prepare("INSERT INTO payments (user_id, amount, currency, status, gateway, gateway_order_id, payment_method, transaction_id, entity_type, entity_id, created_at) VALUES (?, 1999.00, 'INR', 'pending', 'razorpay', ?, 'Razorpay Gateway', ?, 'subscription', ?, DATE_SUB(NOW(), INTERVAL 20 MINUTE))")
       ->execute([$walletUser, $toOrdId, $toPayId, $planId]);
    $toRowId = (int)$db->lastInsertId();
    $toRecon = \PaymentReconciliationService::reconcilePendingPayments(10, 10, $walletUser, $toRowId);
    $toRowAfter = $db->query("SELECT status, needs_attention, attention_reason FROM payments WHERE id = {$toRowId}")->fetch(PDO::FETCH_ASSOC);

    $mockGw->setSimulateFetchTimeout(false);
    // Refund timeout check
    $db->prepare("UPDATE payments SET status = 'paid' WHERE id = ?")->execute([$toRowId]);
    $mockGw->setPaymentOverride($toPayId, ['id' => $toPayId, 'status' => 'captured', 'captured' => true, 'amount' => 199900, 'currency' => 'INR']);
    $toRefRes = $ps->refundPayment($toRowId, $adminId, 'Timeout check', ['simulate_gateway_timeout' => true]);
    $toRefAfter = $db->query("SELECT status, needs_attention, refund_error FROM payments WHERE id = {$toRowId}")->fetch(PDO::FETCH_ASSOC);
    assertPh(
        $toVerify['verified'] === false && ($toRecon['flagged'] ?? 0) === 1 && (int)($toRowAfter['needs_attention'] ?? 0) === 1
        && empty($toRefRes['success']) && ($toRefAfter['status'] ?? '') === 'refund_failed',
        "16. Gateway timeout fails closed on verify, flags attention during reconcile, and sets 'refund_failed' on refund"
    );

    // =========================================================================
    // BONUS CHECKS: ON DELETE RESTRICT + Soft Delete Plans + CLI Cron Lock
    // =========================================================================
    echo "\n--- Bonus Checks: ON DELETE RESTRICT, Soft Delete & Cron Lock ---\n";
    $restrictUserBlocked = false;
    try {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$walletUser]);
    } catch (\PDOException $e) {
        if ((int)$e->getCode() === 23000 || str_contains($e->getMessage(), '1451')) {
            $restrictUserBlocked = true;
        }
    }
    $restrictPlanBlocked = false;
    try {
        $db->prepare("DELETE FROM subscription_plans WHERE id = ?")->execute([$planId]);
    } catch (\PDOException $e) {
        if ((int)$e->getCode() === 23000 || str_contains($e->getMessage(), '1451')) {
            $restrictPlanBlocked = true;
        }
    }
    assertPh(
        $restrictUserBlocked && $restrictPlanBlocked,
        "FK Guard: ON DELETE RESTRICT blocks hard deletion of users & plans with financial records"
    );

    // Admin soft delete blocks deleting plans with active users, and soft-deletes archived/inactive-subscriber plans cleanly
    Session::set('user_id', $adminId);
    Session::set('user_role', ROLE_ADMIN);
    $admCtrl->reset();
    $admCtrl->deletePlan((string)$planId);
    $stillPresent = $db->query("SELECT deleted_at FROM subscription_plans WHERE id = {$planId}")->fetchColumn();

    $archSlug = 'ph16-arch-' . bin2hex(random_bytes(3));
    $db->prepare("INSERT INTO subscription_plans (name, slug, description, price, duration_days, job_post_limit, resume_view_limit, is_active, sort_order) VALUES ('PH16 Archivable', ?, 'Test archive', 499.00, 30, 5, 10, 1, 9)")
       ->execute([$archSlug]);
    $archPlanId = (int)$db->lastInsertId();
    $createdPlanIds[] = $archPlanId;
    // Link historical expired subscription so FK history exists while zero active subscribers block archival
    $db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status) VALUES (?, ?, DATE_SUB(NOW(), INTERVAL 40 DAY), DATE_SUB(NOW(), INTERVAL 10 DAY), 'expired')")
       ->execute([$walletUser, $archPlanId]);
    $admCtrl->reset();
    $admCtrl->deletePlan((string)$archPlanId);
    $softDeletedAt = $db->query("SELECT deleted_at FROM subscription_plans WHERE id = {$archPlanId}")->fetchColumn();
    assertPh(
        empty($stillPresent) && !empty($softDeletedAt),
        "Soft Delete: Active-subscriber plan protected, and historical plan soft-deleted (deleted_at set) preserving joins"
    );

    // Verify cron_reconcile_payments.php runs cleanly via CLI
    $cronScript = dirname(__DIR__, 2) . '/cron_reconcile_payments.php';
    $out = [];
    $rc = 0;
    exec('php ' . escapeshellarg($cronScript) . ' --minutes=120 --limit=5', $out, $rc);
    assertPh(
        $rc === 0 && str_contains(implode("\n", $out), 'Checked:'),
        "Reconciliation Cron: cron_reconcile_payments.php executes cleanly under CLI flock (exit=0)"
    );

    // =========================================================================
    // STAGE 3 REGRESSION TESTS: 48h Stripe, 5xx Retry, Direct Refund Guard,
    // Manual Capture Setting, Ad Row Promotion, Candidate Boost Expired Hold & Lock
    // =========================================================================
    echo "\n--- Stage 3 Regression Checks ---\n";

    // S3-A1: Stripe 48h delayed webhook passes handleStripe() (event_id replay protection only)
    $st48hUser = $mkUser('recruiter', 'st48h');
    $st48hEvt = 'evt_st48h_' . bin2hex(random_bytes(5));
    $st48hPi = 'pi_st48h_' . uniqid();
    $createdWhEvents[] = $st48hEvt;
    $st48hPayload = json_encode([
        'id'   => $st48hEvt,
        'type' => 'payment_intent.succeeded',
        'data' => [
            'object' => [
                'id'              => $st48hPi,
                'amount_received' => 199900,
                'currency'        => 'inr',
                'metadata'        => ['user_id' => $st48hUser, 'plan_id' => $planId],
            ],
        ],
    ]);
    $t48h = time() - 172800;
    $st48hSig = "t={$t48h},v1=" . hash_hmac('sha256', "{$t48h}.{$st48hPayload}", $testStripeWhSecret);
    $whCtrl->setRawPayload($st48hPayload);
    $whCtrl->setHeaders(['Stripe-Signature' => $st48hSig]);
    $whCtrl->handleStripe();
    $code48h1 = $whCtrl->lastCode;
    // Replay same event_id -> already_processed
    $whCtrl->setRawPayload($st48hPayload);
    $whCtrl->setHeaders(['Stripe-Signature' => $st48hSig]);
    $whCtrl->handleStripe();
    $code48h2 = $whCtrl->lastCode;
    $dup48h = $whCtrl->lastJson['status'] ?? '';
    assertPh(
        $code48h1 === 200 && $code48h2 === 200 && $dup48h === 'already_processed',
        "S3-A1. Stripe 48h delayed webhook processed via event_id replay protection only & 2nd delivery deduplicated"
    );

    // S3-A2: Out-of-order Stripe refund webhook returns 5xx ('failed') so gateway retries, then succeeds on retry
    $ooEvtId = 'evt_ooo_ref_' . bin2hex(random_bytes(5));
    $ooPiId = 'pi_ooo_ref_' . uniqid();
    $createdWhEvents[] = $ooEvtId;
    $ooPayload = json_encode([
        'id'   => $ooEvtId,
        'type' => 'charge.refunded',
        'data' => ['object' => ['payment_intent' => $ooPiId, 'amount_refunded' => 199900]],
    ]);
    $tNowSt = time();
    $ooSig = "t={$tNowSt},v1=" . hash_hmac('sha256', "{$tNowSt}.{$ooPayload}", $testStripeWhSecret);
    $whCtrl->setRawPayload($ooPayload);
    $whCtrl->setHeaders(['Stripe-Signature' => $ooSig]);
    $whCtrl->handleStripe();
    $ooCode1 = $whCtrl->lastCode;
    $ooStatus1 = $db->query("SELECT status FROM webhook_events WHERE event_id = " . $db->quote($ooEvtId))->fetchColumn();
    // Now commit payment row and replay same event_id
    $db->prepare("INSERT INTO payments (user_id, amount, currency, status, gateway, payment_method, transaction_id) VALUES (?, 1999.00, 'INR', 'paid', 'stripe', 'Stripe Gateway', ?)")
       ->execute([$st48hUser, $ooPiId]);
    $whCtrl->setRawPayload($ooPayload);
    $whCtrl->setHeaders(['Stripe-Signature' => $ooSig]);
    $whCtrl->handleStripe();
    $ooCode2 = $whCtrl->lastCode;
    $ooStatus2 = $db->query("SELECT status FROM webhook_events WHERE event_id = " . $db->quote($ooEvtId))->fetchColumn();
    assertPh(
        $ooCode1 >= 500 && $ooStatus1 === 'failed' && $ooCode2 === 200 && $ooStatus2 === 'processed',
        "S3-A2. Failed out-of-order Stripe refund returns 5xx & retries cleanly when retried with same event_id"
    );

    // S3-C1: Direct PaymentService::refund() fails closed on uncaptured ('authorized') payment without options
    $dirAuthTx = 'pay_dir_auth_' . uniqid();
    $db->prepare("INSERT INTO payments (user_id, amount, currency, status, gateway, payment_method, transaction_id) VALUES (?, 1999.00, 'INR', 'paid', 'razorpay', 'Razorpay Gateway', ?)")
       ->execute([$st48hUser, $dirAuthTx]);
    $dirAuthPid = (int)$db->lastInsertId();
    $mockGw->reset();
    $mockGw->setPaymentOverride($dirAuthTx, ['id' => $dirAuthTx, 'status' => 'authorized', 'captured' => false, 'amount' => 199900, 'currency' => 'INR']);
    $dirRefRes = $ps->refund($dirAuthPid, $adminId, 'Direct pre-capture attempt');
    $dirAuthRowSt = $db->query("SELECT status FROM payments WHERE id = {$dirAuthPid}")->fetchColumn();
    assertPh(
        empty($dirRefRes['success']) && (int)($dirRefRes['code'] ?? 0) === 400
        && $dirAuthRowSt === 'paid' && empty($mockGw->getRefunds()),
        "S3-C1. Direct PaymentService::refund() checks gateway & blocks refund before capture without options"
    );

    // S3-G1: Razorpay order.paid missing payment status or captured=false rejected; manual capture honors razorpay_payment_capture=0
    $unCapEvtId = 'evt_rzp_uncap_' . bin2hex(random_bytes(4));
    $createdWhEvents[] = $unCapEvtId;
    $unCapPayload = json_encode([
        'id'      => $unCapEvtId,
        'event'   => 'order.paid',
        'payload' => [
            'order'   => ['entity' => ['id' => 'ord_uncap_1', 'status' => 'paid', 'amount_paid' => 199900, 'currency' => 'INR']],
            'payment' => ['entity' => ['id' => 'pay_uncap_1', 'order_id' => 'ord_uncap_1', 'captured' => false, 'amount' => 199900, 'currency' => 'INR', 'notes' => ['user_id' => $st48hUser, 'plan_id' => $planId]]],
        ],
    ]);
    $whCtrl->setRawPayload($unCapPayload);
    $whCtrl->setHeaders(['X-Razorpay-Signature' => hash_hmac('sha256', $unCapPayload, $testRzpWhSecret), 'X-Razorpay-Event-Id' => $unCapEvtId]);
    $whCtrl->handleRazorpay();
    $setTempSetting($db, 'razorpay_payment_capture', '0');
    Cache::forget('site_settings_all');
    getSetting('', '', true);
    $mockGw->setAutoCaptureEnabled(true);
    $authOrdMan = 'ord_man_' . uniqid();
    $authPayMan = 'pay_man_' . uniqid();
    $mockGw->setPaymentOverride($authPayMan, ['id' => $authPayMan, 'order_id' => $authOrdMan, 'status' => 'authorized', 'captured' => false, 'amount' => 199900, 'currency' => 'INR']);
    $manRes = PaymentService::verifyGatewayCheckoutSubmission('razorpay', 1999.00, [
        'razorpay_payment_id' => $authPayMan,
        'razorpay_order_id'   => $authOrdMan,
        'razorpay_signature'  => hash_hmac('sha256', $authOrdMan . '|' . $authPayMan, 'mock_test_secret_key_12345'),
    ], '', $st48hUser);
    $setTempSetting($db, 'razorpay_payment_capture', '1');
    Cache::forget('site_settings_all');
    getSetting('', '', true);
    assertPh(
        ($whCtrl->lastJson['status'] ?? '') === 'awaiting_capture'
        && ($manRes['verified'] ?? true) === false,
        "S3-G1. order.paid without captured=true rejected & razorpay_payment_capture=0 does not silently capture authorized payment"
    );

    // S3-D1 & D2: Pre-created 'created' ad row promoted cleanly + Candidate Profile Boost expired hold & Seeker 'I paid' recovery
    $candPlStmt = $db->prepare("SELECT id FROM ad_placements WHERE slug = 'candidate_boost' LIMIT 1");
    $candPlStmt->execute();
    $candPlId = (int)$candPlStmt->fetchColumn();
    if ($candPlId <= 0) {
        $db->prepare("INSERT INTO ad_placements (slug, name, page_module, position, max_concurrent, allowed_ad_types, is_active) VALUES ('candidate_boost', 'PH16 Boost Slot', 'candidates', 'top', 1, 'candidate_profile', 1)")
           ->execute();
        $candPlId = (int)$db->lastInsertId();
        $createdPlacementIds[] = $candPlId;
    } else {
        $db->prepare("UPDATE ad_placements SET max_concurrent = 1 WHERE id = ?")->execute([$candPlId]);
    }
    $candPkgId = (int)$db->query("SELECT id FROM ad_packages WHERE (placement_id = {$candPlId} OR placement_id IS NULL) AND is_active = 1 LIMIT 1")->fetchColumn();
    if ($candPkgId <= 0) {
        $db->prepare("INSERT INTO ad_packages (placement_id, ad_type, name, duration_days, price, is_active) VALUES (?, 'candidate_profile', 'PH16 Boost 3D', 3, 500.00, 1)")
           ->execute([$candPlId]);
        $candPkgId = (int)$db->lastInsertId();
        $createdPackageIds[] = $candPkgId;
    }
    $seeker1 = $mkUser('jobseeker', 'boost1');
    $seeker2 = $mkUser('jobseeker', 'boost2');
    $bDateStart = date('Y-m-d', strtotime('+12 days'));
    $bDateEnd = date('Y-m-d', strtotime('+14 days'));
    $boostRefA = 'BOOST_PH16_A_' . bin2hex(random_bytes(3));
    $db->prepare("INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, headline, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount, hold_expires_at, created_at, updated_at) VALUES (?, ?, ?, 'PH16 Boost A', 'candidate_profile', 'Top Dev', 'candidate_profile', ?, ?, ?, ?, 'expired', 500.00, 90.00, 590.00, DATE_SUB(NOW(), INTERVAL 20 MINUTE), DATE_SUB(NOW(), INTERVAL 35 MINUTE), NOW())")
       ->execute([$boostRefA, $candPlId, $seeker1, $seeker1, $candPkgId, $bDateStart, $bDateEnd]);
    $boostIdA = (int)$db->lastInsertId();
    $createdBookingIds[] = $boostIdA;

    // Pre-create 'created' payment row just as prepareCheckoutContext() does
    $boostOrdA = 'ord_boost_a_' . uniqid();
    PaymentService::persistPendingOrderPayment($db, [
        'user_id'          => $seeker1,
        'gateway'          => 'razorpay',
        'gateway_order_id' => $boostOrdA,
        'amount'           => 590.00,
        'currency'         => 'INR',
        'entity_type'      => 'candidate_boost',
        'entity_id'        => $boostIdA,
        'metadata'         => ['user_id' => $seeker1, 'booking_id' => $boostIdA, 'booking_ref' => $boostRefA, 'type' => 'candidate_boost'],
        'status'           => 'created',
    ]);
    $boostTxA = 'pay_boost_a_' . uniqid();
    $mockGw->setPaymentOverride($boostTxA, ['id' => $boostTxA, 'order_id' => $boostOrdA, 'status' => 'captured', 'captured' => true, 'amount' => 59000, 'currency' => 'INR']);
    $mockGw->setOrderPayments($boostOrdA, [['id' => $boostTxA, 'order_id' => $boostOrdA, 'status' => 'captured', 'captured' => true, 'amount' => 59000, 'currency' => 'INR']]);

    // Seeker clicks "I paid but my boost is not active" after expired hold when slot is still free
    Session::set('user_id', $seeker1);
    Session::set('user_role', ROLE_JOBSEEKER);
    $seekerCtrl = new PhTestJobSeekerController();
    $seekerCtrl->verifyPendingPayments();
    $boostARow = $db->query("SELECT status FROM ad_bookings WHERE id = {$boostIdA}")->fetchColumn();
    $boostPayRows = (int)$db->query("SELECT COUNT(*) FROM payments WHERE user_id = {$seeker1} AND entity_id = {$boostIdA}")->fetchColumn();
    assertPh(
        $seekerCtrl->flashType === 'success'
        && in_array($boostARow, ['active', 'scheduled', 'paid_pending_review'], true)
        && $boostPayRows === 1,
        "S3-D1. Seeker 'I paid' promoted pre-created row cleanly (1 row) & activated expired boost hold while slot free"
    );

    // Second seeker tries expired hold on SAME full slot -> must auto-refund & email buyer + admin
    $boostRefB = 'BOOST_PH16_B_' . bin2hex(random_bytes(3));
    $db->prepare("INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, headline, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount, hold_expires_at, created_at, updated_at) VALUES (?, ?, ?, 'PH16 Boost B', 'candidate_profile', 'Late Boost', 'candidate_profile', ?, ?, ?, ?, 'expired', 500.00, 90.00, 590.00, DATE_SUB(NOW(), INTERVAL 20 MINUTE), DATE_SUB(NOW(), INTERVAL 35 MINUTE), NOW())")
       ->execute([$boostRefB, $candPlId, $seeker2, $seeker2, $candPkgId, $bDateStart, $bDateEnd]);
    $boostIdB = (int)$db->lastInsertId();
    $createdBookingIds[] = $boostIdB;
    $boostTxB = 'pay_boost_b_' . uniqid();
    $mockGw->reset();
    $mockGw->setPaymentOverride($boostTxB, ['id' => $boostTxB, 'status' => 'captured', 'captured' => true, 'amount' => 59000, 'currency' => 'INR']);
    $resBoostTaken = $ps->activateAdBookingFromPayment($seeker2, $boostIdB, $boostRefB, 59000, $boostTxB, 'Razorpay Gateway');
    $boostPayB = $db->query("SELECT status, entity_type FROM payments WHERE transaction_id = " . $db->quote($boostTxB))->fetch(PDO::FETCH_ASSOC);
    assertPh(
        ($resBoostTaken['data']['status'] ?? '') === 'auto_refunded'
        && ($boostPayB['status'] ?? '') === 'refunded'
        && ($boostPayB['entity_type'] ?? '') === 'candidate_boost',
        "S3-D2. Candidate Boost expired hold when slot taken auto-refunds with entity_type=candidate_boost"
    );

    // S3-F1: Shared acquireIdempotencyLock() blocks fresh 'processing' and recovers >5m stale 'processing'
    $adIk = 'ph16_ik_shared_' . bin2hex(random_bytes(5));
    $createdIkKeys[] = $adIk;
    $lk1 = PaymentService::acquireIdempotencyLock($db, $adIk, 300);
    $lk2 = PaymentService::acquireIdempotencyLock($db, $adIk, 300);
    $db->prepare("UPDATE idempotency_keys SET created_at = DATE_SUB(NOW(), INTERVAL 7 MINUTE) WHERE idempotency_key = ?")->execute([$adIk]);
    $lk3 = PaymentService::acquireIdempotencyLock($db, $adIk, 300);
    PaymentService::releaseIdempotencyLock($db, $adIk, 'success');
    $lk4 = PaymentService::acquireIdempotencyLock($db, $adIk, 300);
    assertPh(
        !empty($lk1['acquired']) && empty($lk2['acquired']) && ($lk2['reason'] ?? '') === 'processing'
        && !empty($lk3['acquired']) && empty($lk4['acquired']) && ($lk4['reason'] ?? '') === 'completed',
        "S3-F1. Shared acquireIdempotencyLock() blocks fresh processing, recovers >5m stale lock, & blocks completed"
    );

    Session::set('user_id', $recId);
    Session::set('user_role', ROLE_RECRUITER);

} finally {
    // Restore original settings
    foreach ($origSettings as $sk => $sv) {
        if ($sv === false) {
            $db->prepare("DELETE FROM site_settings WHERE setting_key = ?")->execute([$sk]);
        } else {
            $db->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
               ->execute([$sk, $sv]);
        }
    }
    Cache::forget('site_settings_all');
    getSetting('', '', true);

    // Strict child-first cleanup respecting ON DELETE RESTRICT
    if (!empty($createdBookingIds)) {
        $inB = implode(',', array_map('intval', $createdBookingIds));
        $db->exec("DELETE FROM ad_status_history WHERE booking_id IN ({$inB})");
    }
    if (!empty($createdUserIds)) {
        $inU = implode(',', array_map('intval', $createdUserIds));
        $db->exec("DELETE FROM ad_bookings WHERE user_id IN ({$inU})");
        $db->exec("DELETE FROM user_subscriptions WHERE user_id IN ({$inU})");
        $db->exec("DELETE FROM payments WHERE user_id IN ({$inU})");
        $db->exec("DELETE FROM credit_transactions WHERE user_id IN ({$inU})");
        $db->exec("DELETE FROM credit_wallets WHERE user_id IN ({$inU})");
        $db->exec("DELETE FROM notifications WHERE user_id IN ({$inU})");
    }
    if (!empty($createdJobIds)) {
        $inJ = implode(',', array_map('intval', $createdJobIds));
        $db->exec("DELETE FROM jobs WHERE id IN ({$inJ})");
    }
    if (!empty($createdCompanyIds)) {
        $inC = implode(',', array_map('intval', $createdCompanyIds));
        $db->exec("DELETE FROM companies WHERE id IN ({$inC})");
    }
    if (!empty($createdPackageIds)) {
        $inPk = implode(',', array_map('intval', $createdPackageIds));
        $db->exec("DELETE FROM ad_packages WHERE id IN ({$inPk})");
    }
    if (!empty($createdPlacementIds)) {
        $inPl = implode(',', array_map('intval', $createdPlacementIds));
        $db->exec("DELETE FROM ad_placements WHERE id IN ({$inPl})");
    }
    if (!empty($createdPlanIds)) {
        $inS = implode(',', array_map('intval', $createdPlanIds));
        $db->exec("DELETE FROM subscription_plans WHERE id IN ({$inS})");
    }
    if (!empty($createdUserIds)) {
        $inU = implode(',', array_map('intval', $createdUserIds));
        $db->exec("DELETE FROM users WHERE id IN ({$inU})");
    }
    foreach ($createdCouponCodes as $cc) {
        $db->prepare("DELETE FROM coupons WHERE code = ?")->execute([$cc]);
    }
    foreach ($createdIkKeys as $ik) {
        $db->prepare("DELETE FROM idempotency_keys WHERE idempotency_key = ?")->execute([$ik]);
    }
    foreach ($createdWhEvents as $ev) {
        $db->prepare("DELETE FROM webhook_events WHERE event_id = ?")->execute([$ev]);
    }
    $db->prepare("DELETE FROM email_queue WHERE created_at >= ? AND (subject LIKE '%Auto-Refund%' OR subject LIKE '%Action Required%' OR subject LIKE '%Payment Receipt%' OR subject LIKE '%Refund Failed%')")->execute([$suiteStartTs]);
    \Container::reset();
}

echo "\n========================================================================\n";
echo "Total Assertions: " . ($passCount + $failCount) . " | Passed: {$passCount} | Failed: {$failCount}\n";
echo "========================================================================\n";

exit($failCount > 0 ? 1 : 0);
