<?php
namespace App\Services\Adapters;

use App\Contracts\PaymentGatewayInterface;

/**
 * NexHire - Mock Payment Gateway Adapter (Testing)
 * Provides deterministic offline order generation, verification, and refunds without third-party network calls.
 */
class MockPaymentGateway implements PaymentGatewayInterface {

    private array $orders = [];
    private array $payments = [];
    private array $orderPayments = [];
    private array $refunds = [];
    private bool $autoCaptureOnRequest = true;
    private bool $simulateFetchTimeout = false;
    private ?string $simulateRefundError = null;
    private string $defaultSecret = 'mock_test_secret_key_12345';
    private string $defaultWebhookSecret = 'mock_webhook_secret_key_12345';

    public function setPaymentOverride(string $paymentId, array $data): void {
        $this->payments[$paymentId] = $data;
    }

    public function setOrderPayments(string $orderId, array $items): void {
        $this->orderPayments[$orderId] = $items;
    }

    public function setAutoCaptureEnabled(bool $enabled): void {
        $this->autoCaptureOnRequest = $enabled;
    }

    public function setSimulateRefundError(?string $error): void {
        $this->simulateRefundError = $error;
    }

    public function setSimulateFetchTimeout(bool $timeout): void {
        $this->simulateFetchTimeout = $timeout;
    }

    public function createOrder(float $amount, ?string $currency = null, string $receipt = '', array $notes = []): array {
        $resolvedCur = strtoupper(trim((string)($currency ?: (class_exists('PaymentService') ? \PaymentService::getConfiguredCurrencyCode() : 'INR'))));
        $orderId = 'order_mock_' . bin2hex(random_bytes(8));
        $order = [
            'id'       => $orderId,
            'amount'   => (int)round($amount * 100),
            'currency' => $resolvedCur,
            'receipt'  => $receipt,
            'notes'    => $notes,
            'status'   => 'created',
            'created_at' => time(),
        ];
        $this->orders[$orderId] = $order;
        return $order;
    }

    public function verifySignature(string $orderId, string $paymentId, string $signature, ?string $secret = null): bool {
        if ($signature === 'mock_valid_signature') {
            if ((defined('TESTING') && TESTING === true) || (defined('IN_UNIT_TEST') && IN_UNIT_TEST === true) || (function_exists('env') && env('APP_ENV') === 'testing')) {
                return true;
            }
            return false;
        }

        $keySecret = $secret ?: $this->defaultSecret;
        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $keySecret);
        return hash_equals($expected, $signature);
    }

    public function verifyWebhookSignature(string $payload, string $signatureHeader, ?string $webhookSecret = null): bool {
        if ($signatureHeader === 'mock_valid_webhook_signature') {
            if ((defined('TESTING') && TESTING === true) || (defined('IN_UNIT_TEST') && IN_UNIT_TEST === true) || (function_exists('env') && env('APP_ENV') === 'testing')) {
                return true;
            }
            return false;
        }

        $secret = $webhookSecret ?: $this->defaultWebhookSecret;
        $expected = hash_hmac('sha256', $payload, $secret);
        return hash_equals($expected, $signatureHeader);
    }

    public function fetchPayment(string $paymentId): ?array {
        if ($this->simulateFetchTimeout) {
            throw new \RuntimeException('cURL error 28: Gateway API timeout during payment lookup');
        }
        if (isset($this->payments[$paymentId])) {
            return $this->payments[$paymentId];
        }
        $lastOrder = !empty($this->orders) ? end($this->orders) : null;
        $defaultCur = class_exists('PaymentService') ? \PaymentService::getConfiguredCurrencyCode() : 'INR';
        $appFallback = defined('APP_NAME') ? (string)APP_NAME : 'Portal';
        $siteName = function_exists('getSetting') ? (trim((string)getSetting('site_name', $appFallback)) ?: 'Portal') : 'Portal';
        return [
            'id'              => $paymentId,
            'status'          => 'captured',
            'amount'          => is_array($lastOrder) ? (int)($lastOrder['amount'] ?? 99900) : 99900,
            'amount_received' => is_array($lastOrder) ? (int)($lastOrder['amount'] ?? 99900) : 99900,
            'currency'        => is_array($lastOrder) ? (string)($lastOrder['currency'] ?? $defaultCur) : $defaultCur,
            'code'            => 'PAYMENT_SUCCESS',
            'method'          => 'card',
            'description'     => $siteName . ' Subscription Plan',
            'captured'        => true,
            'created_at'      => time(),
        ];
    }

    public function capturePayment(string $paymentId, float $amount, string $currency = 'INR'): ?array {
        if (!$this->autoCaptureOnRequest) {
            return ['id' => $paymentId, 'status' => 'authorized', 'captured' => false, 'error' => 'Capture declined in mock mode'];
        }
        $existing = $this->payments[$paymentId] ?? [];
        $captured = array_merge($existing, [
            'id'       => $paymentId,
            'status'   => 'captured',
            'captured' => true,
            'amount'   => (int)round($amount * 100),
            'currency' => strtoupper($currency),
        ]);
        $this->payments[$paymentId] = $captured;
        return $captured;
    }

    public function fetchOrderPayments(string $orderId): array {
        if ($this->simulateFetchTimeout) {
            throw new \RuntimeException('cURL error 28: Gateway API timeout during order lookup');
        }
        return $this->orderPayments[$orderId] ?? [];
    }

    public function refund(string $paymentId, float $amount, ?string $reason = null): array {
        if ($this->simulateRefundError !== null) {
            return ['success' => false, 'status' => 'failed', 'error' => $this->simulateRefundError];
        }
        $refundId = 'rfnd_mock_' . bin2hex(random_bytes(6));
        $refund = [
            'id'         => $refundId,
            'payment_id' => $paymentId,
            'amount'     => (int)round($amount * 100),
            'status'     => 'processed',
            'reason'     => $reason,
        ];
        $this->refunds[$refundId] = $refund;
        return [
            'success' => true,
            'refund_id' => $refundId,
            'status' => 'processed',
        ];
    }

    public function getOrders(): array {
        return $this->orders;
    }

    public function getRefunds(): array {
        return $this->refunds;
    }

    public function reset(): void {
        $this->orders = [];
        $this->payments = [];
        $this->orderPayments = [];
        $this->refunds = [];
        $this->autoCaptureOnRequest = true;
        $this->simulateFetchTimeout = false;
        $this->simulateRefundError = null;
    }
}
