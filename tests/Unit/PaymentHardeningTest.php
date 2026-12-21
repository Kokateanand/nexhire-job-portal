<?php
namespace Tests\Unit;

require_once dirname(__DIR__) . '/TestCase.php';

use Tests\TestCase;
use App\Core\Container;
use App\Contracts\PaymentGatewayInterface;
use App\Services\Adapters\MockPaymentGateway;
use App\Services\WebhookSignatureValidator;
use PaymentService;

class PaymentHardeningTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        PaymentService::clearSchemaCache();
        Container::reset();
        Container::bootstrapTesting();
    }

    public function testWebhookReplayToleranceAllowsDelayedRazorpayAndPhonePeAndStripeWithin24h(): void {
        $ts1h = time() - 3600;
        $rzpSecret = 'test_rzp_secret_strong_12345';
        $payload = json_encode(['event' => 'payment.captured', 'created_at' => $ts1h]);
        $sig = hash_hmac('sha256', $payload, $rzpSecret);

        $rzpRes = WebhookSignatureValidator::verifyRazorpay($payload, $sig, $rzpSecret, $ts1h);
        $this->assertTrue($rzpRes['valid']);
        $this->assertEquals(200, $rzpRes['code']);

        $ppSalt = 'test_pp_salt_strong_12345';
        $b64 = base64_encode(json_encode(['success' => true, 'code' => 'PAYMENT_SUCCESS']));
        $ppRes = WebhookSignatureValidator::verifyPhonePe($b64, hash('sha256', $b64 . $ppSalt) . '###1', $ppSalt, '1', $ts1h);
        $this->assertTrue($ppRes['valid']);

        $stripeSecret = 'whsec_test_strong_secret_12345';
        $stripeSig1h = "t={$ts1h},v1=" . hash_hmac('sha256', "{$ts1h}.{$payload}", $stripeSecret);
        $stripeOk = WebhookSignatureValidator::verifyStripe($payload, $stripeSig1h, $stripeSecret);
        $this->assertTrue($stripeOk['valid']);

        $ts25h = time() - 90000;
        $stripeSigOld = "t={$ts25h},v1=" . hash_hmac('sha256', "{$ts25h}.{$payload}", $stripeSecret);
        $stripeTooOld = WebhookSignatureValidator::verifyStripe($payload, $stripeSigOld, $stripeSecret);
        $this->assertFalse($stripeTooOld['valid']);
        $this->assertEquals(400, $stripeTooOld['code']);

        // Event-id-only replay mode (tolerance = null) accepts 48h delayed webhook signatures cleanly
        $ts48h = time() - 172800;
        $stripeSig48h = "t={$ts48h},v1=" . hash_hmac('sha256', "{$ts48h}.{$payload}", $stripeSecret);
        $stripeEventIdOnly = WebhookSignatureValidator::verifyStripe($payload, $stripeSig48h, $stripeSecret, null);
        $this->assertTrue($stripeEventIdOnly['valid']);
        $this->assertEquals(200, $stripeEventIdOnly['code']);
    }

    public function testRazorpayIntegrationCaptureSettingFlagControlsAutoCapture(): void {
        $adapterAuto = new \App\Services\Adapters\RazorpayGatewayAdapter('rzp_k', 'rzp_s', 'rzp_w', true);
        $adapterManual = new \App\Services\Adapters\RazorpayGatewayAdapter('rzp_k', 'rzp_s', 'rzp_w', false);
        $this->assertTrue($adapterAuto->isAutoCaptureEnabled());
        $this->assertFalse($adapterManual->isAutoCaptureEnabled());
    }

    public function testRazorpayAuthorizedRequiresCaptureBeforeVerificationPasses(): void {
        $mockGw = new MockPaymentGateway();
        Container::singletonService(PaymentGatewayInterface::class, $mockGw);

        $orderId = 'ord_unit_' . uniqid();
        $payId = 'pay_unit_' . uniqid();
        $sig = hash_hmac('sha256', $orderId . '|' . $payId, 'mock_test_secret_key_12345');

        $mockGw->setPaymentOverride($payId, [
            'id' => $payId, 'order_id' => $orderId, 'status' => 'authorized',
            'captured' => false, 'amount' => 99900, 'currency' => 'INR'
        ]);
        $mockGw->setAutoCaptureEnabled(false);

        $svc = new PaymentService(null, $mockGw);
        $declined = PaymentService::verifyGatewayCheckoutSubmission('razorpay', 999.00, [
            'razorpay_payment_id' => $payId,
            'razorpay_order_id'   => $orderId,
            'razorpay_signature'  => $sig,
        ], '', 1);
        $this->assertFalse($declined['verified']);

        $mockGw->setAutoCaptureEnabled(true);
        $captured = PaymentService::verifyGatewayCheckoutSubmission('razorpay', 999.00, [
            'razorpay_payment_id' => $payId,
            'razorpay_order_id'   => $orderId,
            'razorpay_signature'  => $sig,
        ], '', 1);
        $this->assertTrue($captured['verified']);
    }

    public function testPaymentStatusNormalizationMapsLegacySuccessToPaid(): void {
        $this->assertSame('paid', PaymentService::normalizeStatus('success'));
        $this->assertSame('paid', PaymentService::normalizeStatus('captured'));
        $this->assertSame('refund_failed', PaymentService::normalizeStatus('refund_failed'));
        $this->assertSame('refund_pending', PaymentService::normalizeStatus('refund_pending'));
        $this->assertTrue(PaymentService::isPaidStatus('paid'));
        $this->assertTrue(PaymentService::isPaidStatus('success'));
        $this->assertFalse(PaymentService::isPaidStatus('refund_failed'));
        $this->assertFalse(PaymentService::isPaidStatus('pending'));
    }
}
