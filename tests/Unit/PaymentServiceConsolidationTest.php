<?php
namespace Tests\Unit;

require_once dirname(__DIR__) . '/TestCase.php';

use Tests\TestCase;
use App\Core\Container;
use App\Contracts\PaymentGatewayInterface;
use App\Services\Adapters\MockPaymentGateway;
use PaymentService;
use SubscriptionService;

class PaymentServiceConsolidationTest extends TestCase {

    public function testPaymentServiceDelegatesOrderCreationToMockGateway(): void {
        Container::reset();
        Container::bootstrapTesting();

        $service = new PaymentService();
        $order = $service->createOrder(499.00, 'INR', 'rcpt_plan_pro', ['plan_id' => 3]);

        $this->assertTrue(!empty($order['id']));
        $this->assertTrue(str_starts_with($order['id'], 'order_mock_'));
        $this->assertEquals(49900, $order['amount']);
    }

    public function testPaymentServiceVerifiesValidAndInvalidSignatures(): void {
        Container::reset();
        Container::bootstrapTesting();

        $service = new PaymentService();
        $orderId = 'order_mock_998877';
        $paymentId = 'pay_mock_112233';
        $validSig = hash_hmac('sha256', $orderId . '|' . $paymentId, 'mock_test_secret_key_12345');

        $this->assertTrue($service->verifySignature($orderId, $paymentId, $validSig));
        $this->assertTrue($service->verifySignature($orderId, $paymentId, 'mock_valid_signature'));
        $this->assertTrue(!$service->verifySignature($orderId, $paymentId, 'forged_fake_sig'));
    }

    public function testPaymentServiceVerifiesWebhookSignatures(): void {
        Container::reset();
        Container::bootstrapTesting();

        $service = new PaymentService();
        $payload = '{"event":"payment.authorized"}';
        $validWebhookSig = hash_hmac('sha256', $payload, 'mock_webhook_secret_key_12345');

        $this->assertTrue($service->verifyWebhookSignature($payload, $validWebhookSig));
        $this->assertTrue($service->verifyWebhookSignature($payload, 'mock_valid_webhook_signature'));
        $this->assertTrue(!$service->verifyWebhookSignature($payload, 'tampered_signature'));
    }

    public function testSubscriptionServiceCouponDiscountValidation(): void {
        $subService = new SubscriptionService();
        
        // Blank coupon
        $res = $subService->calculateCouponDiscount('', 1000.00);
        $this->assertTrue(!$res['valid']);
        $this->assertEquals('Coupon code is required.', $res['error']);

        // Malformed coupon
        $res = $subService->calculateCouponDiscount('A!@#$', 1000.00);
        $this->assertTrue(!$res['valid']);
        $this->assertEquals('Malformed coupon code format.', $res['error']);
    }
}

PaymentServiceConsolidationTest::runSuite();
