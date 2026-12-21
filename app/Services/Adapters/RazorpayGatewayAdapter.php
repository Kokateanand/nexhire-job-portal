<?php
namespace App\Services\Adapters;

use App\Contracts\PaymentGatewayInterface;
use RuntimeException;

/**
 * NexHire - Production Razorpay Gateway Adapter
 * Interacts with Razorpay REST APIs using safe cURL requests and HMAC verification.
 */
class RazorpayGatewayAdapter implements PaymentGatewayInterface {

    private string $keyId;
    private string $keySecret;
    private string $webhookSecret;
    private bool $paymentCapture;

    public function __construct(?string $keyId = null, ?string $keySecret = null, ?string $webhookSecret = null, ?bool $paymentCapture = null) {
        $envKeyId = function_exists('env') ? (string)env('RAZORPAY_KEY_ID', '') : '';
        $envKeySecret = function_exists('env') ? (string)env('RAZORPAY_KEY_SECRET', '') : '';
        $envWebhookSecret = function_exists('env') ? (string)env('RAZORPAY_WEBHOOK_SECRET', '') : '';

        $this->keyId = $keyId ?? (string)getSetting('razorpay_key_id', defined('RAZORPAY_KEY_ID') ? RAZORPAY_KEY_ID : $envKeyId);
        $this->keySecret = $keySecret ?? (string)getSetting('razorpay_key_secret', defined('RAZORPAY_KEY_SECRET') ? RAZORPAY_KEY_SECRET : $envKeySecret);
        $this->webhookSecret = $webhookSecret ?? (string)getSetting('razorpay_webhook_secret', defined('RAZORPAY_WEBHOOK_SECRET') ? RAZORPAY_WEBHOOK_SECRET : ($envWebhookSecret ?: $this->keySecret));
        $captureSetting = function_exists('getSetting') ? trim((string)getSetting('razorpay_payment_capture', '1')) : '1';
        $this->paymentCapture = $paymentCapture ?? !in_array(strtolower($captureSetting), ['0', 'false', 'off', 'manual'], true);
    }

    public function isAutoCaptureEnabled(): bool {
        return $this->paymentCapture;
    }

    public function createOrder(float $amount, string $currency = 'INR', string $receipt = '', array $notes = []): array {
        if (empty($this->keyId) || empty($this->keySecret)) {
            throw new RuntimeException("Razorpay API credentials are not configured on the server.");
        }

        $url = 'https://api.razorpay.com/v1/orders';
        $payload = [
            'amount'          => (int)round($amount * 100),
            'currency'        => strtoupper($currency),
            'receipt'         => $receipt ?: 'rcpt_' . time(),
            'notes'           => $notes,
            'payment_capture' => $this->paymentCapture ? 1 : 0,
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_USERPWD, $this->keyId . ':' . $this->keySecret);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err || $httpCode >= 400) {
            throw new RuntimeException("Failed to create Razorpay order: {$err} (HTTP {$httpCode})");
        }

        $data = json_decode((string)$response, true);
        return $data ?: ['id' => '', 'status' => 'failed'];
    }

    public function verifySignature(string $orderId, string $paymentId, string $signature, ?string $secret = null): bool {
        $keySecret = $secret ?: $this->keySecret;
        if (empty($keySecret) || empty($orderId) || empty($paymentId) || empty($signature)) {
            return false;
        }

        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $keySecret);
        return hash_equals($expected, $signature);
    }

    public function verifyWebhookSignature(string $payload, string $signatureHeader, ?string $webhookSecret = null): bool {
        $secret = $webhookSecret ?: $this->webhookSecret;
        if (empty($secret) || empty($payload) || empty($signatureHeader)) {
            return false;
        }

        $expected = hash_hmac('sha256', $payload, $secret);
        return hash_equals($expected, $signatureHeader);
    }

    public function fetchPayment(string $paymentId): ?array {
        if (empty($this->keyId) || empty($this->keySecret)) {
            return null;
        }

        $url = 'https://api.razorpay.com/v1/payments/' . urlencode($paymentId);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_USERPWD, $this->keyId . ':' . $this->keySecret);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            return json_decode($response, true);
        }

        return null;
    }

    public function capturePayment(string $paymentId, float $amount, string $currency = 'INR'): ?array {
        if (empty($this->keyId) || empty($this->keySecret) || trim($paymentId) === '' || $amount <= 0) {
            return null;
        }

        $url = 'https://api.razorpay.com/v1/payments/' . urlencode($paymentId) . '/capture';
        $payload = [
            'amount'   => (int)round($amount * 100),
            'currency' => strtoupper(trim($currency ?: 'INR')),
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_USERPWD, $this->keyId . ':' . $this->keySecret);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) {
            error_log('RazorpayGatewayAdapter::capturePayment cURL error: ' . $err);
            return null;
        }
        $data = json_decode((string)$response, true);
        if ($httpCode >= 200 && $httpCode < 300 && is_array($data)) {
            return $data;
        }
        error_log('RazorpayGatewayAdapter::capturePayment HTTP ' . $httpCode . ': ' . ($data['error']['description'] ?? 'Capture failed'));
        return is_array($data) ? $data : null;
    }

    public function fetchOrderPayments(string $orderId): array {
        if (empty($this->keyId) || empty($this->keySecret) || trim($orderId) === '') {
            return [];
        }

        $url = 'https://api.razorpay.com/v1/orders/' . urlencode($orderId) . '/payments';
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_USERPWD, $this->keyId . ':' . $this->keySecret);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if (!$err && $httpCode === 200 && $response) {
            $data = json_decode($response, true);
            return is_array($data['items'] ?? null) ? $data['items'] : [];
        }

        return [];
    }

    public function refund(string $paymentId, float $amount, ?string $reason = null): array {
        if (empty($this->keyId) || empty($this->keySecret)) {
            return ['success' => false, 'status' => 'failed', 'error' => 'Razorpay API credentials missing.'];
        }

        $url = 'https://api.razorpay.com/v1/payments/' . urlencode($paymentId) . '/refund';
        $payload = [
            'amount' => (int)round($amount * 100),
            'notes'  => ['reason' => $reason ?: 'Standard refund'],
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_USERPWD, $this->keyId . ':' . $this->keySecret);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'status' => 'failed', 'error' => 'Gateway network error: ' . $curlErr];
        }

        $data = json_decode((string)$response, true);
        $rStatus = strtolower((string)($data['status'] ?? 'processed'));
        if (in_array($httpCode, [200, 201], true) && !empty($data['id']) && $rStatus !== 'failed') {
            return ['success' => true, 'refund_id' => $data['id'], 'status' => $rStatus, 'raw' => $data];
        }

        return [
            'success' => false,
            'status'  => 'failed',
            'error'   => $data['error']['description'] ?? "Razorpay refund failed (HTTP {$httpCode})",
            'raw'     => $data,
        ];
    }
}
