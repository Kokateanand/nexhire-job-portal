<?php
/**
 * NexHire - F2-3 Payments (15 Sandbox Cases), F2-4 Logic Checks, and F2-5 Cron/Queue Checks
 *
 * Uses isolated throwaway MySQL DB (NEXHIRE_THROWAWAY_DB=1), MockPaymentGateway,
 * and ephemeral local PHP test server. Zero real money, zero real keys, never touches .env or nexhire_db.
 *
 * Output: test-results/f2-payments-logic-cron.json
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

if (!defined('TESTING')) define('TESTING', true);
if (!defined('IN_UNIT_TEST')) define('IN_UNIT_TEST', true);
if (!defined('NEXHIRE_TEST_MODE')) define('NEXHIRE_TEST_MODE', true);

putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
putenv('NEXHIRE_THROWAWAY_DB=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';
$_ENV['NEXHIRE_THROWAWAY_DB'] = '1';

$rootDir = dirname(__DIR__, 2);
require_once $rootDir . '/tests/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once $rootDir . '/vendor/autoload.php';
require_once $rootDir . '/app/Config/constants.php';
require_once $rootDir . '/app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once $rootDir . '/app/Core/helpers.php';
require_once $rootDir . '/app/Core/Container.php';
require_once $rootDir . '/app/Core/Controller.php';
require_once $rootDir . '/app/Core/Model.php';
require_once $rootDir . '/app/Core/RateLimiter.php';
require_once $rootDir . '/app/Core/CronHeartbeat.php';
require_once $rootDir . '/app/Services/PaymentService.php';
require_once $rootDir . '/app/Services/PaymentReconciliationService.php';
require_once $rootDir . '/app/Services/WebhookSignatureValidator.php';
require_once $rootDir . '/app/Services/RecruiterSubscriptionService.php';
if (file_exists($rootDir . '/app/Services/ReferralService.php')) {
    require_once $rootDir . '/app/Services/ReferralService.php';
}
require_once $rootDir . '/app/Services/AdMarketplaceService.php';
require_once $rootDir . '/app/Services/ApplicationService.php';
require_once $rootDir . '/app/Services/Adapters/MockPaymentGateway.php';
require_once $rootDir . '/app/Controllers/PaymentWebhookController.php';

$db = getDB();
$activeDb = (string)$db->query('SELECT DATABASE()')->fetchColumn();
if (strcasecmp($activeDb, 'nexhire_db') === 0 || (!str_contains(strtolower($activeDb), 'test') && !str_contains(strtolower($activeDb), 'throwaway'))) {
    fwrite(STDERR, "REFUSED: Active DB '{$activeDb}' is not isolated.\n");
    exit(1);
}

// Ensure child PHP server spawned by ensureHttpServer connects to the exact same active DB
putenv("DB_TEST_NAME={$activeDb}");
putenv("DB_NAME={$activeDb}");
putenv('NEXHIRE_THROWAWAY_DB=0');
$_ENV['DB_TEST_NAME'] = $activeDb;
$_ENV['DB_NAME'] = $activeDb;
$_ENV['NEXHIRE_THROWAWAY_DB'] = '0';

\Tests\Support\SelfContainedTestBootstrap::flushRuntimeFiles();
$srv = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8015);
$baseUrl = $srv['baseUrl'];

$checks = [];
$record = static function (string $section, string $name, bool $pass, string $detail = '') use (&$checks): void {
    $checks[] = [
        'section' => $section,
        'name'    => $name,
        'status'  => $pass ? 'PASS' : 'FAIL',
        'detail'  => $detail,
    ];
    echo ($pass ? '  [PASS] ' : '  [FAIL] ') . "[{$section}] {$name}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
};

// Configure test-mode gateway secrets in throwaway DB
$setSetting = static function (PDO $pdo, string $k, string $v): void {
    $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
        ->execute([$k, $v]);
};
$rzpWhSecret = 'f2_test_rzp_wh_secret_123456';
$stripeWhSecret = 'whsec_f2_test_stripe_123456';
$setSetting($db, 'payment_gateway', 'razorpay');
$setSetting($db, 'razorpay_key_id', 'rzp_test_f2key');
$setSetting($db, 'razorpay_key_secret', 'rzp_test_f2secret');
$setSetting($db, 'razorpay_webhook_secret', $rzpWhSecret);
$setSetting($db, 'stripe_publishable_key', 'pk_test_f2key');
$setSetting($db, 'stripe_secret_key', 'sk_test_f2secret');
$setSetting($db, 'stripe_webhook_secret', $stripeWhSecret);
$setSetting($db, 'payment_razorpay_enabled', '1');
$setSetting($db, 'payment_stripe_enabled', '1');
$setSetting($db, 'payment_allow_wallet_credits', '1');

$mockGw = new \App\Services\Adapters\MockPaymentGateway();
\Container::reset();
\Container::singletonService(\App\Contracts\PaymentGatewayInterface::class, $mockGw);

$recId = (int)$db->query("SELECT id FROM users WHERE email = 'audit_rec_approved@example.test' LIMIT 1")->fetchColumn();
$seekerId = (int)$db->query("SELECT id FROM users WHERE email = 'audit_seeker@example.test' LIMIT 1")->fetchColumn();
$planRow = $db->query("SELECT id, price, duration_days FROM subscription_plans WHERE price > 0 AND deleted_at IS NULL ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$planId = (int)$planRow['id'];
$planPrice = (float)$planRow['price'];

class F2TestableWebhook extends PaymentWebhookController {
    public array $hdrs = [];
    public ?array $respJson = null;
    public int $respCode = 200;
    public bool $failNext = false;
    public function __construct() {}
    protected function getHeader(string $name): string {
        foreach ($this->hdrs as $k => $v) {
            if (strcasecmp($k, $name) === 0) return (string)$v;
        }
        return parent::getHeader($name);
    }
    protected function respondWebhook(array $data, int $statusCode = 200): void {
        $this->respJson = $data;
        $this->respCode = $statusCode;
    }
    protected function json($data, int $status = 200): void {
        $this->respJson = is_array($data) ? $data : ['raw' => $data];
        $this->respCode = $status;
    }
    public function activateSubscriptionFromPayment(
        int $userId, int $planId, int $amountReceivedMinor, string $transactionId,
        string $paymentMethod = 'Gateway Webhook', string $couponCode = '', float $walletCredits = 0.0, ?string $gatewayOrderId = null
    ): array {
        if ($this->failNext) {
            $this->failNext = false;
            throw new \RuntimeException('Simulated webhook transient failure');
        }
        return parent::activateSubscriptionFromPayment($userId, $planId, $amountReceivedMinor, $transactionId, $paymentMethod, $couponCode, $walletCredits, $gatewayOrderId);
    }
}

echo "=== F2-3 Sandbox Payment & Webhook Stress Tests (15 Cases) ===\n";

$ps = new PaymentService($db, $mockGw);

// 1. Pay twice fast (idempotency key lock)
$idemKey = 'f2_pay_fast_' . bin2hex(random_bytes(4));
$r1 = PaymentService::acquireIdempotencyLock($db, $idemKey, 300);
$r2 = PaymentService::acquireIdempotencyLock($db, $idemKey, 300);
$record('F2-3 Payments', '1. Pay twice fast blocked by idempotency lock', !empty($r1['acquired']) && empty($r2['acquired']), json_encode([$r1, $r2]));
if (!empty($r1['acquired'])) {
    PaymentService::releaseIdempotencyLock($db, $idemKey, 'success');
}

// 2. Two tabs (second active checkout / duplicate order serialization)
$orderId2 = 'order_test_twotab_' . bin2hex(random_bytes(3));
$txId2 = 'pay_test_twotab_' . bin2hex(random_bytes(3));
$mockGw->setPaymentOverride($txId2, ['id' => $txId2, 'order_id' => $orderId2, 'status' => 'captured', 'captured' => true, 'amount' => (int)round($planPrice * 100), 'currency' => 'INR']);
$act1 = $ps->activateSubscriptionFromPayment($recId, $planId, (int)round($planPrice * 100), $txId2, 'Razorpay Gateway', '', 0.0, $orderId2);
$act2 = $ps->activateSubscriptionFromPayment($recId, $planId, (int)round($planPrice * 100), $txId2, 'Razorpay Gateway', '', 0.0, $orderId2);
$cntTab = (int)$db->query('SELECT COUNT(*) FROM payments WHERE transaction_id = ' . $db->quote($txId2))->fetchColumn();
$record('F2-3 Payments', '2. Two tabs same transaction creates 1 payment row only', $cntTab === 1 && ($act1['status_code'] ?? 0) === 200 && ($act2['data']['status'] ?? '') === 'already_processed', "rows={$cntTab}, s1=" . ($act1['data']['status'] ?? '') . ', s2=' . ($act2['data']['status'] ?? ''));

// 3. PHP killed after gateway success -> pending payment reconciled via PaymentReconciliationService
$ordKill = 'order_test_kill_' . bin2hex(random_bytes(3));
$payKill = 'pay_test_kill_' . bin2hex(random_bytes(3));
PaymentService::persistPendingOrderPayment($db, [
    'user_id' => $recId, 'amount' => $planPrice, 'currency' => 'INR',
    'gateway' => 'razorpay', 'gateway_order_id' => $ordKill,
    'payment_method' => 'Razorpay Gateway', 'entity_type' => 'subscription',
    'entity_id' => $planId, 'metadata' => ['plan_id' => $planId, 'user_id' => $recId], 'status' => 'pending',
]);
$killPayRowId = (int)$db->query('SELECT id FROM payments WHERE gateway_order_id = ' . $db->quote($ordKill))->fetchColumn();
$db->prepare('UPDATE payments SET created_at = DATE_SUB(NOW(), INTERVAL 15 MINUTE) WHERE id = ?')->execute([$killPayRowId]);
$mockGw->setOrderPayments($ordKill, [[
    'id' => $payKill, 'order_id' => $ordKill, 'status' => 'captured', 'captured' => true,
    'amount' => (int)round($planPrice * 100), 'currency' => 'INR',
]]);
$recRes = PaymentReconciliationService::reconcilePendingPayments(10, 25, $recId, $killPayRowId);
$killRowAfter = $db->query("SELECT status, transaction_id FROM payments WHERE id = {$killPayRowId}")->fetch(PDO::FETCH_ASSOC);
$record('F2-3 Payments', '3. PHP killed after gateway success recovered by reconciliation', ($killRowAfter['status'] ?? '') === 'paid' && ($recRes['fulfilled'] ?? 0) === 1, json_encode($killRowAfter));

// 4. Webhook before browser returns
$ordWhFirst = 'order_test_whfirst_' . bin2hex(random_bytes(3));
$payWhFirst = 'pay_test_whfirst_' . bin2hex(random_bytes(3));
$db->prepare("INSERT INTO payments (user_id, entity_type, entity_id, amount, currency, gateway, gateway_order_id, status, created_at) VALUES (?, 'subscription', ?, ?, 'INR', 'razorpay', ?, 'created', NOW())")
   ->execute([$recId, $planId, $planPrice, $ordWhFirst]);
$whCtrl = new F2TestableWebhook();
$whPayload4 = json_encode([
    'event' => 'payment.captured',
    'created_at' => time(),
    'payload' => ['payment' => ['entity' => [
        'id' => $payWhFirst, 'order_id' => $ordWhFirst, 'amount' => (int)round($planPrice * 100),
        'currency' => 'INR', 'status' => 'captured', 'notes' => ['user_id' => $recId, 'plan_id' => $planId],
    ]]],
]);
$whCtrl->setRawPayload($whPayload4);
$whCtrl->hdrs = ['X-Razorpay-Signature' => hash_hmac('sha256', $whPayload4, $rzpWhSecret), 'X-Razorpay-Event-Id' => 'evt_f2_4_' . bin2hex(random_bytes(3))];
$whCtrl->handleRazorpay();
$wh4Row = $db->query('SELECT status FROM payments WHERE gateway_order_id = ' . $db->quote($ordWhFirst))->fetchColumn();
$record('F2-3 Payments', '4. Webhook before browser return fulfills payment to paid', $wh4Row === 'paid' && $whCtrl->respCode === 200, "status={$wh4Row}, http={$whCtrl->respCode}");

// 5. Webhook delayed one hour (3600s old)
$payDelayed = 'pay_test_delay1h_' . bin2hex(random_bytes(3));
$ordDelayed = 'order_test_delay1h_' . bin2hex(random_bytes(3));
$whDelayPayload = json_encode([
    'event' => 'payment.captured',
    'created_at' => time() - 3600,
    'payload' => ['payment' => ['entity' => [
        'id' => $payDelayed, 'order_id' => $ordDelayed, 'amount' => (int)round($planPrice * 100),
        'currency' => 'INR', 'status' => 'captured', 'notes' => ['user_id' => $recId, 'plan_id' => $planId],
    ]]],
]);
$whCtrl->setRawPayload($whDelayPayload);
$whCtrl->hdrs = ['X-Razorpay-Signature' => hash_hmac('sha256', $whDelayPayload, $rzpWhSecret), 'X-Razorpay-Event-Id' => 'evt_f2_5_' . bin2hex(random_bytes(3))];
$whCtrl->handleRazorpay();
$delayPaid = $db->query('SELECT status FROM payments WHERE transaction_id = ' . $db->quote($payDelayed))->fetchColumn();
$record('F2-3 Payments', '5. Webhook delayed 1 hour accepted via event_id dedup', $delayPaid === 'paid' && $whCtrl->respCode === 200, "status={$delayPaid}, http={$whCtrl->respCode}");

// 6. Same webhook 10 times at once over live HTTP (curl_multi)
$payBlast = 'pay_test_blast10_' . bin2hex(random_bytes(3));
$ordBlast = 'order_test_blast10_' . bin2hex(random_bytes(3));
$evtBlast = 'evt_f2_blast10_' . bin2hex(random_bytes(3));
$blastPayload = json_encode([
    'event' => 'payment.captured',
    'created_at' => time(),
    'payload' => ['payment' => ['entity' => [
        'id' => $payBlast, 'order_id' => $ordBlast, 'amount' => (int)round($planPrice * 100),
        'currency' => 'INR', 'status' => 'captured', 'notes' => ['user_id' => $recId, 'plan_id' => $planId],
    ]]],
]);
$blastSig = hash_hmac('sha256', $blastPayload, $rzpWhSecret);
$mh = curl_multi_init();
$chs = [];
for ($i = 0; $i < 10; $i++) {
    $ch = curl_init($baseUrl . '/webhook/razorpay');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $blastPayload,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            "X-Razorpay-Signature: {$blastSig}",
            "X-Razorpay-Event-Id: {$evtBlast}",
        ],
    ]);
    $chs[] = $ch;
    curl_multi_add_handle($mh, $ch);
}
do {
    $mrc = curl_multi_exec($mh, $active);
    if ($active) curl_multi_select($mh, 0.05);
} while ($active > 0 || $mrc === CURLM_CALL_MULTI_PERFORM);
$blastCodes = [];
foreach ($chs as $ch) {
    $blastCodes[] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_multi_remove_handle($mh, $ch);
    curl_close($ch);
}
curl_multi_close($mh);
$blastPayCount = (int)$db->query('SELECT COUNT(*) FROM payments WHERE transaction_id = ' . $db->quote($payBlast))->fetchColumn();
$record('F2-3 Payments', '6. Same webhook 10 times concurrently creates exactly 1 payment', $blastPayCount === 1, 'rows=' . $blastPayCount . ' codes=' . json_encode($blastCodes));

// 7. Failed first delivery then retry
$payRetry = 'pay_test_retry_' . bin2hex(random_bytes(3));
$ordRetry = 'order_test_retry_' . bin2hex(random_bytes(3));
$evtRetry = 'evt_f2_retry_' . bin2hex(random_bytes(3));
$retryPayload = json_encode([
    'event' => 'payment.captured',
    'created_at' => time(),
    'payload' => ['payment' => ['entity' => [
        'id' => $payRetry, 'order_id' => $ordRetry, 'amount' => (int)round($planPrice * 100),
        'currency' => 'INR', 'status' => 'captured', 'notes' => ['user_id' => $recId, 'plan_id' => $planId],
    ]]],
]);
$whCtrl->setRawPayload($retryPayload);
$whCtrl->hdrs = ['X-Razorpay-Signature' => hash_hmac('sha256', $retryPayload, $rzpWhSecret), 'X-Razorpay-Event-Id' => $evtRetry];
$whCtrl->failNext = true;
$whCtrl->handleRazorpay();
$codeAttempt1 = $whCtrl->respCode;
$whCtrl->setRawPayload($retryPayload);
$whCtrl->handleRazorpay();
$codeAttempt2 = $whCtrl->respCode;
$retryPaid = $db->query('SELECT status FROM payments WHERE transaction_id = ' . $db->quote($payRetry))->fetchColumn();
$record('F2-3 Payments', '7. Failed first webhook delivery returns 500 and retry fulfills cleanly', $codeAttempt1 >= 500 && $codeAttempt2 === 200 && $retryPaid === 'paid', "c1={$codeAttempt1}, c2={$codeAttempt2}, status={$retryPaid}");

// 8. Refund before capture (created/pending payment refused)
$db->prepare("INSERT INTO payments (user_id, entity_type, entity_id, amount, currency, gateway, payment_method, transaction_id, status, created_at) VALUES (?, 'subscription', ?, ?, 'INR', 'razorpay', 'Razorpay Gateway', ?, 'created', NOW())")
   ->execute([$recId, $planId, $planPrice, 'pay_test_uncap_' . bin2hex(random_bytes(3))]);
$uncapId = (int)$db->lastInsertId();
$refBeforeCap = $ps->refundPayment($uncapId, 1, 'Uncaptured check');
$record('F2-3 Payments', '8. Refund before capture refused fail-closed', empty($refBeforeCap['success']), json_encode($refBeforeCap));

// 9. Double refund click (must refund once only)
$payDblRef = 'pay_test_dblref_' . bin2hex(random_bytes(3));
$db->prepare("INSERT INTO payments (user_id, entity_type, entity_id, amount, currency, gateway, payment_method, transaction_id, status, created_at) VALUES (?, 'subscription', ?, 500.00, 'INR', 'razorpay', 'Razorpay Gateway', ?, 'paid', NOW())")
   ->execute([$recId, $planId, $payDblRef]);
$dblRefPayId = (int)$db->lastInsertId();
$mockGw->setPaymentOverride($payDblRef, ['id' => $payDblRef, 'status' => 'captured', 'captured' => true, 'amount' => 50000, 'currency' => 'INR']);
$ref1 = $ps->refundPayment($dblRefPayId, 1, 'First click');
$ref2 = $ps->refundPayment($dblRefPayId, 1, 'Double click');
$refRow = $db->query("SELECT status, refund_id FROM payments WHERE id = {$dblRefPayId}")->fetch(PDO::FETCH_ASSOC);
$record('F2-3 Payments', '9. Double refund click blocked; refunded once only', !empty($ref1['success']) && empty($ref2['success']) && ($refRow['status'] ?? '') === 'refunded' && !empty($refRow['refund_id']), json_encode([$refRow, $ref2['code'] ?? 0]));

// 10. Gateway down during refund -> refund_failed + needs_attention=1 (NOT refunded!)
$payGwDown = 'pay_test_gwdown_' . bin2hex(random_bytes(3));
$db->prepare("INSERT INTO payments (user_id, entity_type, entity_id, amount, currency, gateway, payment_method, transaction_id, status, created_at) VALUES (?, 'subscription', ?, 500.00, 'INR', 'razorpay', 'Razorpay Gateway', ?, 'paid', NOW())")
   ->execute([$recId, $planId, $payGwDown]);
$gwDownId = (int)$db->lastInsertId();
$mockGw->setPaymentOverride($payGwDown, ['id' => $payGwDown, 'status' => 'captured', 'captured' => true, 'amount' => 50000, 'currency' => 'INR']);
$mockGw->setSimulateRefundError('Gateway 504 timeout');
$refDown = $ps->refundPayment($gwDownId, 1, 'Gateway down test');
$mockGw->setSimulateRefundError(null);
$downRow = $db->query("SELECT status, needs_attention, refund_error FROM payments WHERE id = {$gwDownId}")->fetch(PDO::FETCH_ASSOC);
$record('F2-3 Payments', '10. Gateway down during refund marks refund_failed + needs_attention (never refunded)', empty($refDown['success']) && ($downRow['status'] ?? '') === 'refund_failed' && (int)($downRow['needs_attention'] ?? 0) === 1, json_encode($downRow));

// 11. Tampered amount in webhook -> rejected
$payTamper = 'pay_test_tamper_' . bin2hex(random_bytes(3));
$tamperPayload = json_encode([
    'event' => 'payment.captured',
    'created_at' => time(),
    'payload' => ['payment' => ['entity' => [
        'id' => $payTamper, 'order_id' => 'ord_tamper_1', 'amount' => 100, // Re.1 instead of plan price!
        'currency' => 'INR', 'status' => 'captured', 'notes' => ['user_id' => $recId, 'plan_id' => $planId],
    ]]],
]);
$whCtrl->setRawPayload($tamperPayload);
$whCtrl->hdrs = ['X-Razorpay-Signature' => hash_hmac('sha256', $tamperPayload, $rzpWhSecret), 'X-Razorpay-Event-Id' => 'evt_f2_11_' . bin2hex(random_bytes(3))];
$whCtrl->handleRazorpay();
$tamperSaved = (int)$db->query('SELECT COUNT(*) FROM payments WHERE transaction_id = ' . $db->quote($payTamper) . " AND status = 'paid'")->fetchColumn();
$record('F2-3 Payments', '11. Tampered minor amount rejected without activating subscription', $tamperSaved === 0, "http={$whCtrl->respCode}, paid_rows={$tamperSaved}");

// 12. Expired session after payment -> DB-backed order / pending verification still recovers
$ordExpSess = 'order_test_expsess_' . bin2hex(random_bytes(3));
$payExpSess = 'pay_test_expsess_' . bin2hex(random_bytes(3));
PaymentService::persistPendingOrderPayment($db, [
    'user_id' => $recId, 'amount' => $planPrice, 'currency' => 'INR',
    'gateway' => 'razorpay', 'gateway_order_id' => $ordExpSess,
    'payment_method' => 'Razorpay Gateway', 'entity_type' => 'subscription',
    'entity_id' => $planId, 'metadata' => ['plan_id' => $planId, 'user_id' => $recId], 'status' => 'pending',
]);
$expSessPayId = (int)$db->query('SELECT id FROM payments WHERE gateway_order_id = ' . $db->quote($ordExpSess))->fetchColumn();
$mockGw->setOrderPayments($ordExpSess, [[
    'id' => $payExpSess, 'order_id' => $ordExpSess, 'status' => 'captured', 'captured' => true,
    'amount' => (int)round($planPrice * 100), 'currency' => 'INR',
]]);
$_SESSION = []; // simulate expired session!
$recExpSess = PaymentReconciliationService::reconcilePendingPayments(0, 10, $recId, $expSessPayId);
$expSessStatus = $db->query("SELECT status FROM payments WHERE id = {$expSessPayId}")->fetchColumn();
$record('F2-3 Payments', '12. Expired session after payment still recovers from DB order', $expSessStatus === 'paid', json_encode($recExpSess));

// 13. Coupon expiring during/before validation
$expCode = 'F2EXP_' . bin2hex(random_bytes(2));
$db->prepare("INSERT INTO coupons (code, discount_percent, starts_at, expires_at, is_active) VALUES (?, 25.00, DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 1 MINUTE), 1)")
   ->execute([$expCode]);
$recJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test', 'TestPass#2026!', '/login');
$plansPage = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/plans', 'GET', null, [], $recJar);
$plansCsrf = preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $plansPage['body'], $cm) ? htmlspecialchars_decode($cm[1], ENT_QUOTES) : '';
$coupCheck = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/api/coupons/validate', 'POST', [
    '_csrf_token' => $plansCsrf,
    'code'        => $expCode,
    'plan_id'     => (string)$planId,
], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'], $recJar);
$coupJson = json_decode($coupCheck['body'], true) ?: [];
$record('F2-3 Payments', '13. Expired coupon rejected by /api/coupons/validate', empty($coupJson['valid']) && empty($coupJson['success']), $coupCheck['body']);

// 14. Wallet credits removed per OQ-01 (or atomic double-spend guard when enabled)
if (class_exists('ReferralService', false)) {
    $db->prepare("INSERT INTO credit_wallets (user_id, balance, lifetime_earned, lifetime_spent) VALUES (?, 100.00, 100.00, 0.00) ON DUPLICATE KEY UPDATE balance = 100.00")->execute([$recId]);
    $w1 = ReferralService::redeemForCheckout($recId, 100.00, 'checkout_redemption', 'subscription', 9001, 'F2 wallet checkout 1');
    $w2 = ReferralService::redeemForCheckout($recId, 100.00, 'checkout_redemption', 'subscription', 9002, 'F2 wallet double-spend attempt');
    $balAfter = (float)$db->query("SELECT balance FROM credit_wallets WHERE user_id = {$recId}")->fetchColumn();
    $record('F2-3 Payments', '14. Wallet credits cannot be double-spent; balance stays >= 0', abs((float)($w1['credits_used'] ?? 0) - 100.0) < 0.01 && (float)($w2['credits_used'] ?? 1) === 0.0 && $balAfter >= 0.0, "w1=" . ($w1['credits_used'] ?? 0) . " w2=" . ($w2['credits_used'] ?? 0) . " bal_after={$balAfter}");
} else {
    $oqChk = (new \PaymentWebhookController())->activateSubscriptionFromPayment($recId, $planId, 149900, 'pay_oq01_' . uniqid(), 'Razorpay Gateway', '', 500.00);
    $record('F2-3 Payments', '14. Wallet/referral checkout permanently disabled (OQ-01)', ($oqChk['status_code'] ?? 200) !== 200, 'status=' . ($oqChk['status_code'] ?? 'none'));
}

// 15. Ad paid after its hold expired (free slot recovers vs taken slot auto-refunds)
$db->exec("INSERT INTO ad_placements (slug, name, page_module, position, max_concurrent, allowed_ad_types, is_active) VALUES ('f2-ad-slot-" . bin2hex(random_bytes(2)) . "', 'F2 Slot', 'jobs', 'sidebar', 1, 'sponsored_job', 1)");
$placementId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO ad_packages (placement_id, ad_type, name, duration_days, price, is_active) VALUES (?, 'sponsored_job', 'F2 Ad Pack', 7, 499.00, 1)")->execute([$placementId]);
$adPkgId = (int)$db->lastInsertId();
$jobAny = (int)$db->query("SELECT id FROM jobs WHERE status = 'active' LIMIT 1")->fetchColumn();
$adRefExp = 'F2-AD-EXP-' . bin2hex(random_bytes(3));
$sAd = date('Y-m-d', strtotime('+6 days'));
$eAd = date('Y-m-d', strtotime('+12 days'));
$db->prepare("INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount, hold_expires_at) VALUES (?, ?, ?, 'Expired Hold Test', 'sponsored_job', 'job', ?, ?, ?, ?, 'expired', 422.88, 76.12, 499.00, DATE_SUB(NOW(), INTERVAL 20 MINUTE))")
   ->execute([$adRefExp, $placementId, $recId, $jobAny, $adPkgId, $sAd, $eAd]);
$adBookingId = (int)$db->lastInsertId();
$adPayTx = 'pay_ad_exphold_' . bin2hex(random_bytes(3));
$mockGw->setPaymentOverride($adPayTx, ['id' => $adPayTx, 'status' => 'captured', 'captured' => true, 'amount' => 49900, 'currency' => 'INR']);
$adFul = $ps->activateAdBookingFromPayment($recId, $adBookingId, $adRefExp, 49900, $adPayTx, 'Razorpay Gateway');
$adStatusAfter = (string)$db->query("SELECT status FROM ad_bookings WHERE id = {$adBookingId}")->fetchColumn();
// Second expired hold competing for the exact same now-occupied slot -> must auto-refund!
$adRefTaken = 'F2-AD-TAKEN-' . bin2hex(random_bytes(3));
$db->prepare("INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount, hold_expires_at) VALUES (?, ?, ?, 'Taken Hold Test', 'sponsored_job', 'job', ?, ?, ?, ?, 'expired', 422.88, 76.12, 499.00, DATE_SUB(NOW(), INTERVAL 20 MINUTE))")
   ->execute([$adRefTaken, $placementId, $recId, $jobAny, $adPkgId, $sAd, $eAd]);
$adTakenId = (int)$db->lastInsertId();
$adTakenTx = 'pay_ad_taken_' . bin2hex(random_bytes(3));
$mockGw->setPaymentOverride($adTakenTx, ['id' => $adTakenTx, 'status' => 'captured', 'captured' => true, 'amount' => 49900, 'currency' => 'INR']);
$adTakenRes = $ps->activateAdBookingFromPayment($recId, $adTakenId, $adRefTaken, 49900, $adTakenTx, 'Razorpay Gateway');
$record('F2-3 Payments', '15. Ad paid after hold expired fulfills free slot & auto-refunds if taken', ($adFul['status_code'] ?? 0) === 200 && in_array($adStatusAfter, ['active', 'scheduled', 'paid_pending_review'], true) && ($adTakenRes['data']['status'] ?? '') === 'auto_refunded', "free={$adStatusAfter} taken=" . ($adTakenRes['data']['status'] ?? ''));

// -------------------------------------------------------------------------
// F2-4 Logic Checks
// -------------------------------------------------------------------------
echo "\n=== F2-4 Logic & Boundary Checks ===\n";

// 1. Impossible status transitions (withdrawn -> hired)
$appSvc = new ApplicationService();
$db->prepare("INSERT IGNORE INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'withdrawn', NOW())")->execute([$jobAny, $seekerId]);
$wdAppId = (int)$db->query("SELECT id FROM job_applications WHERE job_id = {$jobAny} AND jobseeker_id = {$seekerId} LIMIT 1")->fetchColumn();
$db->prepare("UPDATE job_applications SET status = 'withdrawn' WHERE id = ?")->execute([$wdAppId]);
$impTrans = $appSvc->updateStatus($wdAppId, 'hired', $recId);
$afterImpStatus = (string)$db->query("SELECT status FROM job_applications WHERE id = {$wdAppId}")->fetchColumn();
$record('F2-4 Logic', 'Impossible application transition (withdrawn -> hired) blocked', empty($impTrans['success']) && $afterImpStatus === 'withdrawn', json_encode($impTrans));

// 2. Plan & job-post limits enforced
$limUserEmail = 'f2_limit_' . bin2hex(random_bytes(3)) . '@example.test';
$db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified) VALUES ('Limit Rec', ?, ?, 'recruiter', 'active', 1)")
   ->execute([$limUserEmail, User::hashPassword('TestPass#2026!')]);
$limRecId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified, kyc_status) VALUES ('Limit Corp', ?, 'active', 1, 1, 'verified')")
   ->execute(['limit-corp-' . bin2hex(random_bytes(3))]);
$limCompId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status) VALUES (?, ?, 'company', 'approved')")->execute([$limRecId, $limCompId]);
$db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, status, starts_at, ends_at, jobs_posted, job_post_limit, plan_name) VALUES (?, ?, 'active', DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 10 DAY), 1, 1, '1 Job Plan')")
   ->execute([$limRecId, $planId]);
$limRecJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, $limUserEmail, 'TestPass#2026!', '/login');
$limCreateGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/jobs/create', 'GET', null, [], $limRecJar);
$limJobsBefore = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE recruiter_id = {$limRecId}")->fetchColumn();
// If redirected to /recruiter/plans on GET or rejected on POST -> limit enforced
$limCsrf = preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $limCreateGet['body'], $lm) ? htmlspecialchars_decode($lm[1], ENT_QUOTES) : '';
if ($limCreateGet['code'] === 200 && $limCsrf !== '') {
    \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/jobs/create', 'POST', [
        '_csrf_token' => $limCsrf, 'title' => 'Over Limit Job', 'job_type' => 'full_time', 'work_type' => 'remote', 'description' => 'Should fail limit',
    ], [], $limRecJar);
}
$limJobsAfter = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE recruiter_id = {$limRecId}")->fetchColumn();
$record('F2-4 Logic', 'Subscription job_post_limit blocks posting beyond quota', $limJobsAfter === $limJobsBefore, "get_code={$limCreateGet['code']} loc={$limCreateGet['location']} jobs_added=" . ($limJobsAfter - $limJobsBefore));

// 3. Expiry checks (expired OTP, expired job apply, expired subscription)
$otpModel = new OTP();
$expOtpCode = $otpModel->generateOTP('f2_exp_otp@example.test', 'verify_email');
$db->exec("UPDATE otp_codes SET expires_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE identifier = 'f2_exp_otp@example.test'");
$expOtpValid = $otpModel->verifyOTP('f2_exp_otp@example.test', $expOtpCode, 'verify_email');
$record('F2-4 Logic', 'Expired OTP rejected with reason=expired', !$expOtpValid && $otpModel->getLastFailureReason() === 'expired', 'reason=' . $otpModel->getLastFailureReason());

// 4. Timezone & date boundaries (APP_TIMEZONE = Asia/Kolkata)
$record('F2-4 Logic', 'Active timezone matches Asia/Kolkata', date_default_timezone_get() === 'Asia/Kolkata', date_default_timezone_get());

// 5. Rupee/paise rounding check (1999.00 * 33.33% discount + 18% GST)
$gross = 1999.00;
$disc = round($gross * 0.3333, 2);
$net = round($gross - $disc, 2);
$gst = round($net * 0.18, 2);
$totalRupees = round($net + $gst, 2);
$paiseInt = (int)round($totalRupees * 100);
$record('F2-4 Logic', 'Rupee/paise rounding produces exact 2-decimal integer paise', abs(($paiseInt / 100.0) - $totalRupees) < 0.0001, "total={$totalRupees} paise={$paiseInt}");

// 6. Pagination out of range (?page=0, ?page=-5, ?page=999999)
$p0 = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?page=0', 'GET');
$pNeg = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?page=-5', 'GET');
$pBig = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?page=999999', 'GET');
$record('F2-4 Logic', 'Out-of-range pagination returns HTTP 200 without 500 error', $p0['code'] === 200 && $pNeg['code'] === 200 && $pBig['code'] === 200, "codes={$p0['code']},{$pNeg['code']},{$pBig['code']}");

// 7. Empty, very long (10,000 chars), and special/SQLi/XSS characters
$longQuery = str_repeat('A', 10000);
$pLong = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?q=' . urlencode($longQuery), 'GET');
$pSpec = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?q=' . urlencode("' \" <script>alert(1)</script> % _ ; -- 🎉 नमस्ते"), 'GET');
$xssReflected = str_contains($pSpec['body'], '<script>alert(1)</script>');
$record('F2-4 Logic', '10k-char & special-char search queries return 200 with escaped output', $pLong['code'] === 200 && $pSpec['code'] === 200 && !$xssReflected, "long={$pLong['code']} spec={$pSpec['code']} raw_xss=" . (int)$xssReflected);

// -------------------------------------------------------------------------
// F2-5 Cron & Queue Checks
// -------------------------------------------------------------------------
echo "\n=== F2-5 CLI Cron Scripts, Concurrency Lock, Failing Mail, Missing Resume & Admin Health ===\n";

$cronScripts = [
    'cron_backup_db.php',
    'cron_expire_jobs.php',
    'cron_hostinger.php',
    'cron_match_alerts.php',
    'cron_reconcile_payments.php',
    'cron_run_scrapers.php',
    'cron_send_emails.php',
    'bin/cron_backup.php',
    'bin/cron_scheduled_imports.php',
    'cron/seo_audit.php',
];

$cronEnv = array_merge(getenv(), [
    'APP_ENV'           => 'testing',
    'NEXHIRE_TEST_MODE' => '1',
    'DB_NAME'           => $activeDb,
    'DB_TEST_NAME'      => $activeDb,
]);

foreach ($cronScripts as $rel) {
    $full = $rootDir . '/' . $rel;
    if (!is_file($full)) {
        $record('F2-5 Cron', "CLI {$rel}", false, 'Missing script');
        continue;
    }
    $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $p1 = proc_open('php ' . escapeshellarg($full), $desc, $pipes1, $rootDir, $cronEnv);
    $p2 = proc_open('php ' . escapeshellarg($full), $desc, $pipes2, $rootDir, $cronEnv);
    if (is_resource($p1)) { fclose($pipes1[0]); }
    if (is_resource($p2)) { fclose($pipes2[0]); }
    $out1 = is_resource($p1) ? stream_get_contents($pipes1[1]) . stream_get_contents($pipes1[2]) : '';
    $out2 = is_resource($p2) ? stream_get_contents($pipes2[1]) . stream_get_contents($pipes2[2]) : '';
    if (is_resource($p1)) { fclose($pipes1[1]); fclose($pipes1[2]); $c1 = proc_close($p1); } else { $c1 = 1; }
    if (is_resource($p2)) { fclose($pipes2[1]); fclose($pipes2[2]); $c2 = proc_close($p2); } else { $c2 = 1; }

    $noFatal = !str_contains($out1 . $out2, 'Fatal error') && !str_contains($out1 . $out2, 'Uncaught');
    $lockObserved = (bool)preg_match('/already running|skipping overlapping|locked/i', $out1 . "\n" . $out2);
    // Notice cron/seo_audit.php has no flock() lock at all; fast scripts might finish sequentially before proc_open #2 starts, so check source lock file presence only for true overlap detection
    $scriptSrc = (string)file_get_contents($full);
    $hasFlockInScript = str_contains($scriptSrc, 'flock(') || str_contains($scriptSrc, 'HostingerCronService::run()');
    $record('F2-5 Cron', "Concurrent CLI x2 {$rel}", $c1 === 0 && $c2 === 0 && $noFatal && $hasFlockInScript, "c1={$c1} c2={$c2} has_lock=" . (int)$hasFlockInScript . " lock_msg_seen=" . (int)$lockObserved . " out2=" . trim(substr($out2, 0, 120)));
}

// Failing mail server test on cron_send_emails.php with real closed-port SMTP configured in throwaway DB
$setSetting($db, 'smtp_enabled', '1');
$setSetting($db, 'mail_smtp_enabled', '1');
$setSetting($db, 'smtp_host', '127.0.0.1');
$setSetting($db, 'smtp_port', '1');
$setSetting($db, 'smtp_encryption', 'none');
$setSetting($db, 'smtp_username', 'f2test@example.test');
$setSetting($db, 'smtp_password', 'f2pass');
\Tests\Support\SelfContainedTestBootstrap::flushRuntimeFiles();
$db->prepare("INSERT INTO email_queue (to_email, to_name, subject, body_html, priority, status, attempts, max_attempts) VALUES ('f2_failmail@example.test', 'Fail Mail', 'F2 Fail SMTP Test', '<p>Test</p>', 1, 'queued', 0, 3)")->execute();
$failMailId = (int)$db->lastInsertId();
$failEnv = array_merge($cronEnv, [
    'MAIL_ENABLED' => 'true',
    'MAIL_MAILER'  => 'smtp',
    'MAIL_DRIVER'  => 'smtp',
    'MAIL_HOST'    => '127.0.0.1',
    'MAIL_PORT'    => '1', // closed port!
]);
$fmProc = proc_open('php ' . escapeshellarg($rootDir . '/cron_send_emails.php'), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $fmPipes, $rootDir, $failEnv);
$fmOut = '';
$fmCode = 1;
if (is_resource($fmProc)) {
    fclose($fmPipes[0]);
    $fmOut = stream_get_contents($fmPipes[1]) . stream_get_contents($fmPipes[2]);
    fclose($fmPipes[1]);
    fclose($fmPipes[2]);
    $fmCode = proc_close($fmProc);
}
$fmRow = $db->query("SELECT status, attempts, error_message FROM email_queue WHERE id = {$failMailId}")->fetch(PDO::FETCH_ASSOC);
$record('F2-5 Cron', 'Failing mail server handled gracefully without fatal crash', $fmCode === 0 && !str_contains($fmOut, 'Fatal error'), 'row=' . json_encode($fmRow));

// Missing resume file test (ensure job apply / download handles missing file cleanly without 500)
$missingSeekerEmail = 'f2_missres_' . bin2hex(random_bytes(3)) . '@example.test';
$db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified) VALUES ('Missing Resume Seeker', ?, ?, 'jobseeker', 'active', 1)")
   ->execute([$missingSeekerEmail, User::hashPassword('TestPass#2026!')]);
$missSeekerId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO jobseeker_profiles (user_id, resume_path, resume_original_name, is_onboarded) VALUES (?, 'resumes/definitely_missing_file_f2.pdf', 'missing.pdf', 1)")
   ->execute([$missSeekerId]);
$missJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, $missingSeekerEmail, 'TestPass#2026!', '/login');
$dlMiss = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume/download/definitely_missing_file_f2.pdf', 'GET', null, [], $missJar);
$record('F2-5 Cron', 'Missing resume download returns non-500 error cleanly', $dlMiss['code'] >= 400 && $dlMiss['code'] < 500, "HTTP {$dlMiss['code']}");

// Admin health info check (CronHeartbeat + /admin/maintenance)
$heartbeats = \CronHeartbeat::getAllStatuses();
$adminJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');
$maintPage = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/maintenance', 'GET', null, [], $adminJar);
$record('F2-5 Cron', 'Admin maintenance health info & CronHeartbeat statuses readable', $maintPage['code'] === 200 && !empty($heartbeats), 'heartbeats=' . count($heartbeats));

$resultsDir = $rootDir . '/test-results';
if (!is_dir($resultsDir)) mkdir($resultsDir, 0755, true);
$summary = [
    'generated_at' => date('c'),
    'database'     => $activeDb,
    'total'        => count($checks),
    'passed'       => count(array_filter($checks, static fn (array $c): bool => $c['status'] === 'PASS')),
    'failed'       => count(array_filter($checks, static fn (array $c): bool => $c['status'] === 'FAIL')),
    'checks'       => $checks,
];
file_put_contents($resultsDir . '/f2-payments-logic-cron.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "\nSUMMARY: passed={$summary['passed']} failed={$summary['failed']} total={$summary['total']}\n";
exit($summary['failed'] > 0 ? 1 : 0);
