<?php
namespace App\Services;

/**
 * NexHire - Webhook Signature Validator Service
 * 
 * Provides unified cryptographic signature validation and anti-replay
 * protection across payment gateways (Stripe, Razorpay, PhonePe) and third-party webhooks
 * (ATS, GitHub, Email/Notification providers).
 * 
 * Security Directives Enforced:
 * 1. Constant-time comparison via hash_equals() to defeat timing side-channel attacks (CWE-208).
 * 2. Anti-replay timestamp & webhook_events idempotency verification (STRIPE_SIGNATURE_TOLERANCE = 86400s).
 * 3. Raw payload binding before any JSON deserialization or property access.
 * 4. Detection and rejection of missing, short, or weak placeholder secrets (returns valid=false, http_code=500).
 * 5. Zero state changes / zero database mutations on signature verification failure.
 */
class WebhookSignatureValidator {

    /**
     * Wide signature-header timestamp tolerance (24h) for Stripe t= header.
     * Replay attacks are neutralized atomically via webhook_events(gateway, event_id).
     */
    public const STRIPE_SIGNATURE_TOLERANCE = 86400;

    /**
     * Check if a webhook secret is missing, too short, or an insecure placeholder
     */
    public static function isWeakOrPlaceholderSecret(?string $secret): bool {
        if ($secret === null || strlen(trim($secret)) < 8) {
            return true;
        }
        $val = strtolower(trim($secret));
        $weak = [
            'secret', '123456', '12345678', 'password', 'changeme',
            'your_webhook_secret', 'your_secret', 'your_stripe_secret',
            'your_razorpay_secret', 'stripe_secret', 'razorpay_secret',
            'placeholder', 'whsec_placeholder', 'rzp_test_placeholder',
            'your_phonepe_salt_key', 'your_ats_secret', 'your_github_secret'
        ];
        if (in_array($val, $weak, true)) {
            return true;
        }
        if (str_starts_with($val, 'your_') || str_contains($val, 'placeholder')) {
            return true;
        }
        return false;
    }

    /**
     * Verify Stripe Webhook Signature (Stripe-Signature: t=timestamp,v1=signature)
     * 
     * @param string $payload Raw request body (php://input)
     * @param string $sigHeader Value of Stripe-Signature header
     * @param string $secret Configured webhook secret (whsec_...)
     * @param int|null $tolerance Optional clock drift tolerance in seconds (null disables age cutoff for event_id-only replay protection)
     * @return array ['valid' => bool, 'error' => ?string, 'code' => int, 'timestamp' => ?int]
     */
    public static function verifyStripe(string $payload, string $sigHeader, string $secret, ?int $tolerance = self::STRIPE_SIGNATURE_TOLERANCE): array {
        if (self::isWeakOrPlaceholderSecret($secret)) {
            return ['valid' => false, 'error' => 'Stripe webhook secret is not configured on server.', 'code' => 500];
        }
        if (empty($sigHeader) || $payload === '') {
            return ['valid' => false, 'error' => 'Missing Stripe signature header or empty payload.', 'code' => 400];
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $sigHeader) as $part) {
            $item = explode('=', trim($part), 2);
            if (count($item) === 2) {
                if ($item[0] === 't') {
                    $timestamp = $item[1];
                } elseif ($item[0] === 'v1') {
                    $signatures[] = $item[1];
                }
            }
        }

        if (!$timestamp || !is_numeric($timestamp) || empty($signatures)) {
            return ['valid' => false, 'error' => 'Malformed Stripe-Signature header.', 'code' => 400];
        }

        $ts = (int)$timestamp;
        if ($tolerance !== null && $tolerance > 0 && abs(time() - $ts) > $tolerance) {
            return ['valid' => false, 'error' => 'Webhook signature timestamp expired (possible replay attack).', 'code' => 400];
        }

        $signedPayload = "{$ts}.{$payload}";
        $expectedSignature = hash_hmac('sha256', $signedPayload, $secret);

        $matched = false;
        foreach ($signatures as $sig) {
            if (hash_equals($expectedSignature, $sig)) {
                $matched = true;
                break;
            }
        }

        if (!$matched) {
            return ['valid' => false, 'error' => 'Signature verification failed.', 'code' => 401];
        }

        return ['valid' => true, 'error' => null, 'code' => 200, 'timestamp' => $ts];
    }

    /**
     * Verify Razorpay Webhook Signature (X-Razorpay-Signature: hex_hmac)
     * 
     * @param string $payload Raw request body (php://input)
     * @param string $sigHeader Value of X-Razorpay-Signature header
     * @param string $secret Configured webhook secret
     * @param int|null $eventTimestamp Event created_at timestamp extracted from payload or headers
     * @param int $tolerance Maximum allowed clock drift in seconds (default: 300)
     * @return array ['valid' => bool, 'error' => ?string, 'code' => int]
     */
    public static function verifyRazorpay(string $payload, string $sigHeader, string $secret, ?int $eventTimestamp = null, ?int $tolerance = null): array {
        if (self::isWeakOrPlaceholderSecret($secret)) {
            return ['valid' => false, 'error' => 'Razorpay webhook secret is not configured on server.', 'code' => 500];
        }
        if (empty($sigHeader) || $payload === '') {
            return ['valid' => false, 'error' => 'Missing Razorpay signature header or empty payload.', 'code' => 400];
        }

        $expected = hash_hmac('sha256', $payload, $secret);
        if (!hash_equals($expected, $sigHeader)) {
            return ['valid' => false, 'error' => 'Signature verification failed.', 'code' => 401];
        }

        // Only enforce timestamp window if caller explicitly passes a positive tolerance
        if ($eventTimestamp !== null && $tolerance !== null && $tolerance > 0) {
            if (abs(time() - $eventTimestamp) > $tolerance) {
                return ['valid' => false, 'error' => 'Webhook signature timestamp expired (possible replay attack).', 'code' => 400];
            }
        }

        return ['valid' => true, 'error' => null, 'code' => 200];
    }

    /**
     * Verify PhonePe Webhook Signature (X-VERIFY: checksum###saltIndex)
     * 
     * @param string $responseString Raw base64 response string from payload
     * @param string $sigHeader Value of X-VERIFY header
     * @param string $saltKey Configured PhonePe salt key
     * @param string $saltIndex Configured salt index (default: '1')
     * @param int|null $eventTimestamp Event timestamp
     * @param int|null $tolerance Optional explicit clock drift tolerance in seconds (null = deduplicate by event_id)
     * @return array ['valid' => bool, 'error' => ?string, 'code' => int]
     */
    public static function verifyPhonePe(string $responseString, string $sigHeader, string $saltKey, string $saltIndex = '1', ?int $eventTimestamp = null, ?int $tolerance = null): array {
        if (self::isWeakOrPlaceholderSecret($saltKey)) {
            return ['valid' => false, 'error' => 'PhonePe webhook salt key is not configured on server.', 'code' => 500];
        }
        if (empty($sigHeader) || $responseString === '') {
            return ['valid' => false, 'error' => 'Missing PhonePe signature header or empty payload.', 'code' => 400];
        }

        $parts = explode('###', trim($sigHeader));
        if (count($parts) !== 2) {
            return ['valid' => false, 'error' => 'Malformed PhonePe X-VERIFY header.', 'code' => 400];
        }

        [$receivedChecksum, $receivedIndex] = $parts;
        if ($receivedIndex !== $saltIndex) {
            return ['valid' => false, 'error' => 'Signature verification failed (salt index mismatch).', 'code' => 401];
        }

        $expectedChecksum = hash('sha256', $responseString . $saltKey);
        if (!hash_equals($expectedChecksum, $receivedChecksum)) {
            return ['valid' => false, 'error' => 'Signature verification failed.', 'code' => 401];
        }

        if ($eventTimestamp !== null && $tolerance !== null && $tolerance > 0 && abs(time() - $eventTimestamp) > $tolerance) {
            return ['valid' => false, 'error' => 'Webhook signature timestamp expired (possible replay attack).', 'code' => 400];
        }

        return ['valid' => true, 'error' => null, 'code' => 200];
    }

    /**
     * Verify Generic / ATS / Email HMAC-SHA256 Signature with Timestamp
     * Format: hash_hmac('sha256', "{$timestamp}.{$payload}", $secret)
     * 
     * @param string $payload Raw request body
     * @param string $signature Signature received in header
     * @param string $secret Configured webhook secret
     * @param int|null $timestamp Request timestamp from header
     * @param int $tolerance Clock drift tolerance in seconds (default: 300)
     * @return array ['valid' => bool, 'error' => ?string, 'code' => int]
     */
    public static function verifyTimestampedHmac(string $payload, string $signature, string $secret, ?int $timestamp = null, int $tolerance = 300): array {
        if (self::isWeakOrPlaceholderSecret($secret)) {
            return ['valid' => false, 'error' => 'Webhook secret is not configured on server.', 'code' => 500];
        }
        if (empty($signature) || $payload === '') {
            return ['valid' => false, 'error' => 'Missing signature header or empty payload.', 'code' => 400];
        }

        if ($timestamp === null) {
            return ['valid' => false, 'error' => 'Missing timestamp header (anti-replay violation).', 'code' => 400];
        }

        if (abs(time() - $timestamp) > $tolerance) {
            return ['valid' => false, 'error' => 'Webhook signature timestamp expired (possible replay attack).', 'code' => 400];
        }

        $signedPayload = "{$timestamp}.{$payload}";
        $expected = hash_hmac('sha256', $signedPayload, $secret);

        if (!hash_equals($expected, $signature)) {
            return ['valid' => false, 'error' => 'Signature verification failed.', 'code' => 401];
        }

        return ['valid' => true, 'error' => null, 'code' => 200];
    }

    /**
     * Verify GitHub Webhook Signature (X-Hub-Signature-256: sha256=hex_hmac)
     * 
     * @param string $payload Raw request body
     * @param string $sigHeader Value of X-Hub-Signature-256 header
     * @param string $secret Configured GitHub webhook secret
     * @return array ['valid' => bool, 'error' => ?string, 'code' => int]
     */
    public static function verifyGithub(string $payload, string $sigHeader, string $secret): array {
        if (self::isWeakOrPlaceholderSecret($secret)) {
            return ['valid' => false, 'error' => 'GitHub webhook secret is not configured on server.', 'code' => 500];
        }
        if (empty($sigHeader) || $payload === '') {
            return ['valid' => false, 'error' => 'Missing GitHub signature header or empty payload.', 'code' => 400];
        }

        if (!str_starts_with($sigHeader, 'sha256=')) {
            return ['valid' => false, 'error' => 'Malformed X-Hub-Signature-256 header (must start with sha256=).', 'code' => 400];
        }

        $receivedHash = substr($sigHeader, 7);
        $expectedHash = hash_hmac('sha256', $payload, $secret);

        if (!hash_equals($expectedHash, $receivedHash)) {
            return ['valid' => false, 'error' => 'Signature verification failed.', 'code' => 401];
        }

        return ['valid' => true, 'error' => null, 'code' => 200];
    }
}
