<?php
namespace Tests\Unit;

require_once dirname(__DIR__) . '/TestCase.php';

use Tests\TestCase;
use App\Contracts\MailerInterface;
use App\Contracts\PaymentGatewayInterface;
use App\Contracts\AIServiceInterface;
use App\Services\Adapters\ArrayMailer;
use App\Services\Adapters\MockPaymentGateway;
use App\Services\Adapters\MockAIService;
use App\Core\Container;

class ServiceMockAdaptersTest extends TestCase {

    public function testArrayMailerCollectsSentEmails(): void {
        $mailer = new ArrayMailer();
        $this->assertEquals(0, count($mailer->getSent()));

        $result = $mailer->send('applicant@example.com', 'Application Received', '<p>Thank you</p>');
        $this->assertTrue($result);
        $this->assertEquals(1, count($mailer->getSent()));
        $this->assertTrue($mailer->hasSentTo('applicant@example.com'));
        $this->assertTrue($mailer->hasSentTo('applicant@example.com', 'Application'));
        $this->assertTrue(!$mailer->hasSentTo('other@example.com'));

        // Test Queue
        $mailer->queue('queued@example.com', 'Queued Notice', '<p>Later</p>');
        $this->assertEquals(1, count($mailer->getQueued()));
        $processed = $mailer->processQueue();
        $this->assertEquals(1, $processed);
        $this->assertEquals(2, count($mailer->getSent()));
        $this->assertEquals(0, count($mailer->getQueued()));

        $mailer->reset();
        $this->assertEquals(0, count($mailer->getSent()));
    }

    public function testMockPaymentGatewayGeneratesDeterministicOrdersAndVerifiesSignatures(): void {
        $gateway = new MockPaymentGateway();
        $order = $gateway->createOrder(1999.00, 'INR', 'rcpt_test_01');

        $this->assertTrue(!empty($order['id']));
        $this->assertTrue(str_starts_with($order['id'], 'order_mock_'));
        $this->assertEquals(199900, $order['amount']);
        $this->assertEquals('INR', $order['currency']);

        // Verify Signature
        $orderId = $order['id'];
        $paymentId = 'pay_mock_123456';
        $validSig = hash_hmac('sha256', $orderId . '|' . $paymentId, 'mock_test_secret_key_12345');
        
        $this->assertTrue($gateway->verifySignature($orderId, $paymentId, $validSig));
        $this->assertTrue($gateway->verifySignature($orderId, $paymentId, 'mock_valid_signature'));
        $this->assertTrue(!$gateway->verifySignature($orderId, $paymentId, 'invalid_signature_xyz'));

        // Webhook signature
        $payload = '{"event":"payment.captured"}';
        $validWebhookSig = hash_hmac('sha256', $payload, 'mock_webhook_secret_key_12345');
        $this->assertTrue($gateway->verifyWebhookSignature($payload, $validWebhookSig));
        $this->assertTrue($gateway->verifyWebhookSignature($payload, 'mock_valid_webhook_signature'));
        $this->assertTrue(!$gateway->verifyWebhookSignature($payload, 'bad_webhook_sig'));

        // Fetch & Refund
        $payment = $gateway->fetchPayment($paymentId);
        $this->assertEquals('captured', $payment['status']);

        $refund = $gateway->refund($paymentId, 1999.00, 'Customer request');
        $this->assertTrue($refund['success']);
        $this->assertTrue(!empty($refund['refund_id']));
    }

    public function testMockAIServiceProvidesDeterministicFixturesOffline(): void {
        $ai = new MockAIService();

        // Chat
        $reply = $ai->chat('How do I apply for jobs?');
        $this->assertTrue(str_contains(strtolower($reply), 'job'));

        // Resume Parsing
        $parsed = $ai->parseResume('dummy_path/resume.pdf');
        $this->assertEquals('Jane Candidate', $parsed['full_name']);
        $this->assertEquals('jane.candidate@example.com', $parsed['email']);
        $this->assertTrue(in_array('PHP', $parsed['skills']));
        $this->assertEquals(4.5, $parsed['experience_years']);

        // Extraction
        $extracted = $ai->extractJobData('Scraped HTML content...');
        $this->assertEquals('Senior Software Engineer', $extracted['title']);
        $this->assertEquals('Acme Technologies', $extracted['company_name']);
    }

    public function testContainerResolvesTestingMockAdapters(): void {
        Container::reset();
        Container::bootstrapTesting();

        $mailer = Container::make(MailerInterface::class);
        $gateway = Container::make(PaymentGatewayInterface::class);
        $ai = Container::make(AIServiceInterface::class);

        $this->assertTrue($mailer instanceof ArrayMailer);
        $this->assertTrue($gateway instanceof MockPaymentGateway);
        $this->assertTrue($ai instanceof MockAIService);

        // Singleton check
        $mailer2 = Container::make(MailerInterface::class);
        $this->assertTrue($mailer === $mailer2);
    }
}

ServiceMockAdaptersTest::runSuite();
