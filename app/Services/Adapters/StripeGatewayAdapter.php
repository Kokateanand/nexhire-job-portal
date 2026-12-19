<?php
namespace App\Services\Adapters;

use App\Contracts\PaymentGatewayInterface;
use RuntimeException;

/**
 * NexHire - Production Stripe Gateway Adapter
 * Implements PaymentIntents order creation, server verification, webhooks, and refunds via cURL.
 */
class StripeGatewayAdapter implements PaymentGatewayInterface {

    private string $publishableKey;
    private string $secretKey;
    private string $webhookSecret;

    public function __construct(?string $publishableKey = null, ?string $secretKey = null, ?string $webhookSecret = null) {
        $envPub = function_exists('env') ? (string)env('STRIPE_PUBLISHABLE_KEY', '') : '';
        $envSec = function_exists('env') ? (string)env('STRIPE_SECRET_KEY', '') : '';
        $envWh  = function_exists('env') ? (string)env('STRIPE_WEBHOOK_SECRET', '') : '';

        $this->publishableKey = $publishableKey ?? (string)(function_exists('getSetting') ? getSetting('stripe_publishable_key', '') : '') ?: $envPub;
        $this->secretKey      = $secretKey ?? (string)(function_exists('getSetting') ? getSetting('stripe_secret_key', '') : '') ?: $envSec;
        $this->webhookSecret  = $webhookSecret ?? (string)(function_exists('getSetting') ? getSetting('stripe_webhook_secret', '') : '') ?: $envWh;
    }

    public function getPublishableKey(): string {
        return $this->publishableKey;
    }

    public function createOrder(float $amount, ?string $currency = null, string $receipt = '', array $notes = []): array {
        if (empty($this->secretKey)) {
            throw new RuntimeException('Stripe secret key is not configured on the server.');
        }

        $fallbackCur = class_exists('PaymentService') ? \PaymentService::getConfiguredCurrencyCode() : 'INR';
        $curLower = strtolower(trim((string)($currency ?: $fallbackCur)));
        $zeroDecimals = ['bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'];
        $multiplier = in_array($curLower, $zeroDecimals, true) ? 1 : 100;
        $minMinor = ($multiplier === 1) ? 50 : 50;

        $params = [
            'amount'   => max($minMinor, (int)round($amount * $multiplier)),
            'currency' => $curLower,
            'automatic_payment_methods[enabled]' => 'true',
        ];
        if ($receipt !== '') {
            $params['metadata[receipt]'] = $receipt;
        }
        foreach ($notes as $k => $v) {
            $cleanKey = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)$k);
            if ($cleanKey !== '') {
                $params["metadata[{$cleanKey}]"] = (string)$v;
            }
        }

        $res = $this->request('POST', 'https://api.stripe.com/v1/payment_intents', $params);
        if (empty($res['id']) || empty($res['client_secret'])) {
            throw new RuntimeException('Stripe failed to initialize PaymentIntent.');
        }

        return [
            'id'            => (string)$res['id'],
            'client_secret' => (string)$res['client_secret'],
            'amount'        => (int)($res['amount'] ?? round($amount * 100)),
            'currency'      => strtoupper((string)($res['currency'] ?? $currency)),
            'status'        => (string)($res['status'] ?? 'requires_payment_method'),
            'raw'           => $res,
        ];
    }

    public function verifySignature(string $orderId, string $paymentId, string $signature, ?string $secret = null): bool {
        $intentId = trim($paymentId ?: $orderId);
        if ($intentId === '' || empty($this->secretKey)) {
            return false;
        }

        try {
            $intent = $this->fetchPayment($intentId);
            if (!$intent || ($intent['status'] ?? '') !== 'succeeded') {
                return false;
            }
            if ($signature !== '' && isset($intent['client_secret']) && !hash_equals((string)$intent['client_secret'], $signature)) {
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            error_log('StripeGatewayAdapter::verifySignature error: ' . $e->getMessage());
            return false;
        }
    }

    public function verifyWebhookSignature(string $payload, string $signatureHeader, ?string $webhookSecret = null): bool {
        $secret = $webhookSecret ?: $this->webhookSecret;
        if (class_exists(\App\Services\WebhookSignatureValidator::class) || file_exists(dirname(__DIR__) . '/WebhookSignatureValidator.php')) {
            require_once dirname(__DIR__) . '/WebhookSignatureValidator.php';
            $res = \App\Services\WebhookSignatureValidator::verifyStripe($payload, $signatureHeader, $secret);
            return !empty($res['valid']);
        }
        return false;
    }

    public function fetchPayment(string $paymentId): ?array {
        if ($paymentId === '' || empty($this->secretKey)) {
            return null;
        }
        try {
            return $this->request('GET', 'https://api.stripe.com/v1/payment_intents/' . rawurlencode($paymentId));
        } catch (\Throwable $e) {
            error_log('StripeGatewayAdapter::fetchPayment error: ' . $e->getMessage());
            return null;
        }
    }

    public function refund(string $paymentId, float $amount, ?string $reason = null): array {
        if ($paymentId === '' || empty($this->secretKey)) {
            return ['success' => false, 'status' => 'failed', 'error' => 'Stripe credentials or PaymentIntent ID missing for refund.'];
        }

        $curLower = strtolower(class_exists('PaymentService') ? \PaymentService::getConfiguredCurrencyCode() : 'INR');
        $zeroDecimals = ['bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'];
        $multiplier = in_array($curLower, $zeroDecimals, true) ? 1 : 100;

        $params = [
            'payment_intent' => $paymentId,
            'amount'         => max(1, (int)round($amount * $multiplier)),
        ];
        if (!empty($reason) && in_array($reason, ['duplicate', 'fraudulent', 'requested_by_customer'], true)) {
            $params['reason'] = $reason;
        } elseif (!empty($reason)) {
            $params['metadata[reason]'] = mb_substr($reason, 0, 250);
        }

        try {
            $res = $this->request('POST', 'https://api.stripe.com/v1/refunds', $params);
            $rStatus = strtolower((string)($res['status'] ?? 'succeeded'));
            if (!empty($res['id']) && $rStatus !== 'failed' && $rStatus !== 'canceled') {
                return [
                    'success'   => true,
                    'refund_id' => (string)$res['id'],
                    'status'    => $rStatus,
                    'raw'       => $res,
                ];
            }
            return [
                'success' => false,
                'status'  => $rStatus,
                'error'   => $res['failure_reason'] ?? 'Stripe did not confirm refund.',
                'raw'     => $res,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status'  => 'failed',
                'error'   => $e->getMessage(),
            ];
        }
    }

    private function request(string $method, string $url, array $params = []): array {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL extension is required for Stripe gateway requests.');
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, $this->secretKey . ':');
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) {
            throw new RuntimeException("Stripe cURL error: {$err}");
        }

        $decoded = json_decode((string)$response, true);
        if ($httpCode >= 400 || !is_array($decoded)) {
            $msg = $decoded['error']['message'] ?? ("HTTP {$httpCode}");
            throw new RuntimeException("Stripe API error: {$msg}");
        }

        return $decoded;
    }
}
