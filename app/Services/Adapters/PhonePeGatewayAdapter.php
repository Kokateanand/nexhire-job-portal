<?php
namespace App\Services\Adapters;

use App\Contracts\PaymentGatewayInterface;
use RuntimeException;

/**
 * NexHire - Production PhonePe PG Gateway Adapter
 * Implements PhonePe Pay API v1 checkout order creation, status polling, X-VERIFY checksums, and refunds.
 */
class PhonePeGatewayAdapter implements PaymentGatewayInterface {

    private string $merchantId;
    private string $saltKey;
    private string $saltIndex;
    private string $env;

    public function __construct(?string $merchantId = null, ?string $saltKey = null, ?string $saltIndex = null, ?string $env = null) {
        $envMid  = function_exists('env') ? (string)env('PHONEPE_MERCHANT_ID', '') : '';
        $envSalt = function_exists('env') ? (string)env('PHONEPE_SALT_KEY', '') : '';
        $envIdx  = function_exists('env') ? (string)env('PHONEPE_SALT_INDEX', '1') : '1';
        $envMode = function_exists('env') ? (string)env('PHONEPE_ENV', 'sandbox') : 'sandbox';

        $this->merchantId = $merchantId ?? ((string)(function_exists('getSetting') ? getSetting('phonepe_merchant_id', '') : '') ?: $envMid);
        $this->saltKey    = $saltKey ?? ((string)(function_exists('getSetting') ? getSetting('phonepe_salt_key', '') : '') ?: $envSalt);
        $this->saltIndex  = $saltIndex ?? ((string)(function_exists('getSetting') ? getSetting('phonepe_salt_index', '') : '') ?: ($envIdx ?: '1'));
        $this->env        = strtolower($env ?? ((string)(function_exists('getSetting') ? getSetting('phonepe_env', '') : '') ?: $envMode));
    }

    private function getBaseUrl(): string {
        return in_array($this->env, ['production', 'prod', 'live'], true)
            ? 'https://api.phonepe.com/apis/hermes'
            : 'https://api-preprod.phonepe.com/apis/pg-sandbox';
    }

    public function createOrder(float $amount, string $currency = 'INR', string $receipt = '', array $notes = []): array {
        if (empty($this->merchantId) || empty($this->saltKey)) {
            throw new RuntimeException('PhonePe merchant credentials are not configured on the server.');
        }

        $txnId = $receipt !== '' ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $receipt) : ('TXN_PP_' . strtoupper(bin2hex(random_bytes(6))));
        $txnId = substr($txnId, 0, 35);
        $paise = max(100, (int)round($amount * 100));

        $rawRedirect = (string)($notes['redirect_url'] ?? (function_exists('url') ? url('/recruiter/checkout/phonepe-return') : ''));
        $redirectSep = str_contains($rawRedirect, '?') ? '&' : '?';
        $redirectUrl = $rawRedirect !== '' ? ($rawRedirect . $redirectSep . 'pp_txn=' . rawurlencode($txnId)) : '';
        $callbackUrl = (string)($notes['callback_url'] ?? (function_exists('url') ? url('/webhook/phonepe') : ''));

        $payload = [
            'merchantId'            => $this->merchantId,
            'merchantTransactionId' => $txnId,
            'merchantUserId'        => 'USER_' . (string)($notes['user_id'] ?? '0'),
            'amount'                => $paise,
            'redirectUrl'           => $redirectUrl,
            'redirectMode'          => 'REDIRECT',
            'callbackUrl'           => $callbackUrl,
            'paymentInstrument'     => ['type' => 'PAY_PAGE'],
        ];

        $base64Payload = base64_encode(json_encode($payload, JSON_UNESCAPED_SLASHES));
        $apiPath = '/pg/v1/pay';
        $xVerify = hash('sha256', $base64Payload . $apiPath . $this->saltKey) . '###' . $this->saltIndex;

        $res = $this->request('POST', $this->getBaseUrl() . $apiPath, [
            'Content-Type: application/json',
            'X-VERIFY: ' . $xVerify,
        ], json_encode(['request' => $base64Payload]));

        $redirectPage = $res['data']['instrumentResponse']['redirectInfo']['url'] ?? '';
        if (empty($res['success']) || $redirectPage === '') {
            throw new RuntimeException('PhonePe error: ' . ($res['message'] ?? 'Failed to obtain PhonePe checkout URL.'));
        }

        return [
            'id'           => $txnId,
            'redirect_url' => $redirectPage,
            'amount'       => $paise,
            'currency'     => 'INR',
            'status'       => 'created',
            'raw'          => $res,
        ];
    }

    public function verifySignature(string $orderId, string $paymentId, string $signature, ?string $secret = null): bool {
        $txnId = trim($paymentId ?: $orderId);
        if ($txnId === '' || empty($this->merchantId) || empty($this->saltKey)) {
            return false;
        }

        $payment = $this->fetchPayment($txnId);
        return is_array($payment) && ($payment['code'] ?? '') === 'PAYMENT_SUCCESS' && ($payment['status'] ?? '') === 'captured';
    }

    public function verifyWebhookSignature(string $payload, string $signatureHeader, ?string $webhookSecret = null): bool {
        $secret = $webhookSecret ?: $this->saltKey;
        if (class_exists(\App\Services\WebhookSignatureValidator::class) || file_exists(dirname(__DIR__) . '/WebhookSignatureValidator.php')) {
            require_once dirname(__DIR__) . '/WebhookSignatureValidator.php';
            $res = \App\Services\WebhookSignatureValidator::verifyPhonePe($payload, $signatureHeader, $secret);
            return !empty($res['valid']);
        }
        return false;
    }

    public function fetchPayment(string $paymentId): ?array {
        $txnId = trim($paymentId);
        if ($txnId === '' || empty($this->merchantId) || empty($this->saltKey)) {
            return null;
        }

        try {
            $apiPath = "/pg/v1/status/{$this->merchantId}/" . rawurlencode($txnId);
            $xVerify = hash('sha256', $apiPath . $this->saltKey) . '###' . $this->saltIndex;
            $res = $this->request('GET', $this->getBaseUrl() . $apiPath, [
                'Content-Type: application/json',
                'X-VERIFY: ' . $xVerify,
                'X-MERCHANT-ID: ' . $this->merchantId,
            ]);

            $code = (string)($res['code'] ?? '');
            $isSuccess = ($code === 'PAYMENT_SUCCESS');
            return [
                'id'       => $txnId,
                'status'   => $isSuccess ? 'captured' : strtolower((string)($res['data']['state'] ?? $code ?: 'failed')),
                'amount'   => (int)($res['data']['amount'] ?? 0),
                'currency' => 'INR',
                'code'     => $code,
                'raw'      => $res,
            ];
        } catch (\Throwable $e) {
            error_log('PhonePeGatewayAdapter::fetchPayment error: ' . $e->getMessage());
            return null;
        }
    }

    public function refund(string $paymentId, float $amount, ?string $reason = null): array {
        if ($paymentId === '' || empty($this->merchantId) || empty($this->saltKey)) {
            return ['success' => false, 'status' => 'failed', 'error' => 'PhonePe credentials or transaction ID missing for refund.'];
        }

        $refundTxnId = 'RFD_' . substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', $paymentId), 0, 20) . '_' . strtoupper(bin2hex(random_bytes(3)));
        $payload = [
            'merchantId'            => $this->merchantId,
            'merchantUserId'        => 'REFUND_ADMIN',
            'originalTransactionId' => $paymentId,
            'merchantTransactionId' => $refundTxnId,
            'amount'                => max(100, (int)round($amount * 100)),
            'callbackUrl'           => function_exists('url') ? url('/webhook/phonepe') : '',
        ];

        $base64Payload = base64_encode(json_encode($payload, JSON_UNESCAPED_SLASHES));
        $apiPath = '/pg/v1/refund';
        $xVerify = hash('sha256', $base64Payload . $apiPath . $this->saltKey) . '###' . $this->saltIndex;

        try {
            $res = $this->request('POST', $this->getBaseUrl() . $apiPath, [
                'Content-Type: application/json',
                'X-VERIFY: ' . $xVerify,
            ], json_encode(['request' => $base64Payload]));

            $code = (string)($res['code'] ?? '');
            $ok = !empty($res['success']) && $code !== 'PAYMENT_ERROR';
            return [
                'success'   => $ok,
                'refund_id' => $refundTxnId,
                'status'    => $ok ? 'processed' : 'failed',
                'error'     => $ok ? null : ($res['message'] ?? 'PhonePe refund rejected'),
                'raw'       => $res,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status'  => 'failed',
                'error'   => $e->getMessage(),
            ];
        }
    }

    protected function request(string $method, string $url, array $headers, ?string $body = null): array {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL extension is required for PhonePe gateway requests.');
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string)$body);
        }

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) {
            throw new RuntimeException("PhonePe cURL error: {$err}");
        }

        $decoded = json_decode((string)$response, true);
        if ($httpCode >= 500 || !is_array($decoded)) {
            throw new RuntimeException("PhonePe API returned HTTP {$httpCode}");
        }

        return $decoded;
    }
}
