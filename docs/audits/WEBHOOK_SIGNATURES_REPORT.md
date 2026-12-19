# 🛡️ Webhook Signatures & Anti-Replay Defense Architecture Report

**NexHire Security Audit & Hardening Series — Domain 15**  
**Standards:** CWE-347, CWE-345, CWE-208, OWASP A08:2021 (Software and Data Integrity Failures), OWASP A01:2021 (Broken Access Control)  
**Status:** ✅ **COMPLETED — 40 / 40 DEFENSE TESTS PASSED (100%)**  
**Master Regression:** ✅ **466 / 466 TESTS PASSED ACROSS ALL 15 SECURITY DOMAINS**

---

## 1. Executive Summary

Payment and third-party webhooks are mission-critical server-to-server HTTP callbacks that trigger irreversible state transitions: subscription plan activations, transaction status updates, quota allocations, ad campaign approvals, and refund cancellations. Without rigorous cryptographic signature verification and anti-replay protection, attackers can forge fake payment notifications to gain free services, tamper with transaction amounts, or capture and replay valid webhook payloads indefinitely.

This audit remediated all webhook vulnerabilities across the NexHire platform (`PaymentWebhookController.php`, `PaymentService.php`, `RazorpayGatewayAdapter.php`, `MockPaymentGateway.php`, and routing configurations). All gateway webhooks (Stripe, Razorpay, PhonePe) now enforce strict HMAC SHA-256 signature verification, constant-time comparisons (`hash_equals`), a 300-second anti-replay timestamp tolerance window, strict raw payload binding before JSON parsing, placeholder/weak secret rejection (fail-closed HTTP 500), and atomic deduplication via `webhook_events`.

---

## 2. Threat Modeling & Vulnerability Findings

### 2.1 Lack of Timestamp / Anti-Replay Verification on Razorpay Webhooks (CWE-345)
- **Vulnerability:** While Stripe webhooks validated timestamp freshness (`abs(time() - $timestamp) > 300`), Razorpay incoming webhooks processed events without checking event timestamps (`$event['created_at']` or `$event['payload']['payment']['entity']['created_at']`).
- **Impact:** If `webhook_events` deduplication logs were archived or purged, an attacker could replay captured historical payment payloads to reactivate expired subscriptions without paying.
- **Remediation:** Enforced mandatory timestamp extraction from root or entity `created_at` and HTTP headers (`HTTP_X_RAZORPAY_EVENT_TIME`), rejecting payloads with `> 300s` drift or missing timestamps with HTTP 400 (`Webhook signature timestamp expired (possible replay attack)`).

### 2.2 Insecure Mock Bypass Risk in MockPaymentGateway (CWE-347)
- **Vulnerability:** `MockPaymentGateway::verifyWebhookSignature` contained an unconditional check `if ($signatureHeader === 'mock_valid_webhook_signature') return true;`.
- **Impact:** If `MockPaymentGateway` was accidentally registered in container bindings or configured on staging/production, any request passing the static string could bypass cryptographic verification.
- **Remediation:** Guarded the static mock bypass strictly with `(defined('TESTING') && TESTING === true) || (defined('IN_UNIT_TEST') && IN_UNIT_TEST === true) || (function_exists('env') && env('APP_ENV') === 'testing')`. In production or non-testing mode, mock bypass strings are rejected.

### 2.3 Fragile Webhook Secret Resolution & Weak Placeholder Exposure
- **Vulnerability:** Gateway secrets were only fetched from `site_settings`. If empty, they did not fall back to `.env` variables (`STRIPE_WEBHOOK_SECRET`, `RAZORPAY_WEBHOOK_SECRET`, `RAZORPAY_KEY_SECRET`, `PHONEPE_SALT_KEY`). Furthermore, if set to weak default placeholders (`'your_webhook_secret'`, `'placeholder'`, `'secret'`), verification was compromised.
- **Remediation:** Implemented multi-tier fallback: `site_settings` -> `env()` -> PHP constants. Added `isWeakOrPlaceholderSecret()` which detects placeholders (`< 8` chars, `'secret'`, `'123456'`, `'your_'`, `'placeholder'`) and fails closed with HTTP 500.

### 2.4 Missing PhonePe Webhook Verification
- **Vulnerability:** PhonePe payments were integrated for recruiter billing, but no server-to-server webhook endpoint existed to receive and cryptographically authenticate PhonePe payment callbacks (`X-VERIFY` header).
- **Remediation:** Implemented `PaymentWebhookController::handlePhonePe()` with `X-VERIFY` checksum validation (`hash('sha256', $responseString . $saltKey) . '###' . $saltIndex`), timestamp anti-replay verification, and routes registered at `/webhook/phonepe` and `/api/v1/webhook/phonepe`.

### 2.5 Header Casing & Reverse Proxy Inconsistencies
- **Vulnerability:** Direct access to `$_SERVER['HTTP_STRIPE_SIGNATURE']` or `$_SERVER['HTTP_X_RAZORPAY_SIGNATURE']` failed behind certain reverse proxies (Cloudflare, Nginx, IIS) that alter header casing or strip dashes.
- **Remediation:** Added `PaymentWebhookController::getHeader()` which checks `$_SERVER['HTTP_*']`, `$_SERVER['*']`, and case-insensitively scans `getallheaders()`.

---

## 3. Technical Architecture & Implementation Details

```
                              INCOMING WEBHOOK REQUEST
                                         │
                                         ▼
                   ┌──────────────────────────────────────────┐
                   │    PaymentWebhookController Gateway      │
                   │   (/webhook/stripe, razorpay, phonepe)   │
                   └─────────────────────┬────────────────────┘
                                         │
                                         ▼
                    1. Header Resolution & Case Normalization
                    (getHeader: Stripe-Signature / X-Razorpay)
                                         │
                                         ▼
                    2. Secret Resolution & Placeholder Check
                    (isWeakOrPlaceholderSecret -> HTTP 500 Fail-Closed)
                                         │
                                         ▼
                    3. Anti-Replay Timestamp Tolerance Window
                    (|t_server - t_event| <= 300s -> HTTP 400 Expired)
                                         │
                                         ▼
                    4. Cryptographic HMAC SHA-256 Digest Match
                    (hash_equals($expected, $received) -> HTTP 401)
                                         │
                                         ▼
                    5. Strict Raw Payload Binding & JSON Decode
                    (Raw php://input validated before deserialization)
                                         │
                                         ▼
                    6. Atomic Database Deduplication & Locking
                    (webhook_events INSERT ON DUPLICATE KEY -> 200 Duplicate)
                                         │
                                         ▼
                    7. Authoritative Server-Side Price & User Gating
                    (Amount received == Plan price paise, Active user)
                                         │
                                         ▼
                    8. Transactional Subscription Activation
                    (Row-level lock, payment recorded, status: success)
```

### 3.1 Stripe Webhook Hardening (`PaymentWebhookController::handleStripe`)
```php
public function handleStripe(): void {
    $rawPayload = $this->getRawPayload();
    $sigHeader = $this->getHeader('Stripe-Signature');
    if (empty($sigHeader)) $sigHeader = $this->getHeader('X-Stripe-Signature');
    
    $webhookSecret = $this->getStripeWebhookSecret();
    if (empty($webhookSecret) || $this->isWeakOrPlaceholderSecret($webhookSecret)) {
        $this->respondWebhook(['error' => 'Stripe webhook secret is not configured on server.'], 500);
        return;
    }

    if (empty($sigHeader) || empty($rawPayload)) {
        $this->respondWebhook(['error' => 'Missing Stripe signature header or empty payload.'], 400);
        return;
    }

    // Parse signature header: t=timestamp,v1=signature
    $timestamp = null;
    $signatures = [];
    foreach (explode(',', $sigHeader) as $part) {
        $item = explode('=', trim($part), 2);
        if (count($item) === 2) {
            if ($item[0] === 't') $timestamp = $item[1];
            elseif ($item[0] === 'v1') $signatures[] = $item[1];
        }
    }

    if (!$timestamp || empty($signatures)) {
        $this->respondWebhook(['error' => 'Malformed Stripe-Signature header.'], 400);
        return;
    }

    // Anti-replay check: Timestamp must be within 300 seconds (5 minutes)
    if (abs(time() - (int)$timestamp) > 300) {
        $this->respondWebhook(['error' => 'Webhook signature timestamp expired (possible replay attack).'], 400);
        return;
    }

    // Cryptographic HMAC SHA-256 verification via constant-time comparison
    $signedPayload = "{$timestamp}.{$rawPayload}";
    $expectedSignature = hash_hmac('sha256', $signedPayload, $webhookSecret);

    $signatureValid = false;
    foreach ($signatures as $sig) {
        if (hash_equals($expectedSignature, $sig)) {
            $signatureValid = true;
            break;
        }
    }

    if (!$signatureValid) {
        logActivity('webhook_auth_failure', 'Invalid Stripe webhook HMAC signature rejected.');
        $this->respondWebhook(['error' => 'Signature verification failed.'], 401);
        return;
    }
    // ... atomic deduplication and transactional activation ...
}
```

### 3.2 Razorpay Webhook Hardening (`PaymentWebhookController::handleRazorpay`)
```php
public function handleRazorpay(): void {
    $rawPayload = $this->getRawPayload();
    $sigHeader = $this->getHeader('X-Razorpay-Signature');
    if (empty($sigHeader)) $sigHeader = $this->getHeader('Razorpay-Signature');

    $webhookSecret = $this->getRazorpayWebhookSecret();
    if (empty($webhookSecret) || $this->isWeakOrPlaceholderSecret($webhookSecret)) {
        $this->respondWebhook(['error' => 'Razorpay webhook secret is not configured on server.'], 500);
        return;
    }

    if (empty($sigHeader) || empty($rawPayload)) {
        $this->respondWebhook(['error' => 'Missing Razorpay signature header or empty payload.'], 400);
        return;
    }

    // Cryptographic HMAC SHA-256 verification via canonical PaymentService
    $paymentService = new PaymentService();
    if (!$paymentService->verifyWebhookSignature($rawPayload, $sigHeader, $webhookSecret)) {
        logActivity('webhook_auth_failure', 'Invalid Razorpay webhook HMAC signature rejected.');
        $this->respondWebhook(['error' => 'Signature verification failed.'], 401);
        return;
    }

    $event = json_decode($rawPayload, true);
    if (!$event || !isset($event['event'])) {
        $this->respondWebhook(['error' => 'Invalid JSON event format.'], 400);
        return;
    }

    // Anti-replay check: verify payload event timestamp within 300s tolerance window
    $eventTimestamp = null;
    if (isset($event['created_at']) && is_numeric($event['created_at'])) {
        $eventTimestamp = (int)$event['created_at'];
    } elseif (isset($event['payload']['payment']['entity']['created_at']) && is_numeric($event['payload']['payment']['entity']['created_at'])) {
        $eventTimestamp = (int)$event['payload']['payment']['entity']['created_at'];
    } elseif (isset($event['payload']['order']['entity']['created_at']) && is_numeric($event['payload']['order']['entity']['created_at'])) {
        $eventTimestamp = (int)$event['payload']['order']['entity']['created_at'];
    } elseif (!empty($_SERVER['HTTP_X_RAZORPAY_EVENT_TIME']) && is_numeric($_SERVER['HTTP_X_RAZORPAY_EVENT_TIME'])) {
        $eventTimestamp = (int)$_SERVER['HTTP_X_RAZORPAY_EVENT_TIME'];
    }

    if ($eventTimestamp === null) {
        $this->respondWebhook(['error' => 'Missing event timestamp in webhook payload (anti-replay violation).'], 400);
        return;
    }

    if (abs(time() - $eventTimestamp) > 300) {
        logActivity('webhook_replay_rejected', 'Razorpay webhook timestamp expired: drift=' . abs(time() - $eventTimestamp) . 's');
        $this->respondWebhook(['error' => 'Webhook signature timestamp expired (possible replay attack).'], 400);
        return;
    }
    // ... atomic deduplication and transactional activation ...
}
```

### 3.3 PhonePe Webhook Implementation (`PaymentWebhookController::handlePhonePe`)
```php
public function handlePhonePe(): void {
    $rawPayload = $this->getRawPayload();
    $sigHeader = $this->getHeader('X-VERIFY');

    $saltKey = $this->getPhonePeSaltKey();
    $saltIndex = $this->getPhonePeSaltIndex();

    if (empty($saltKey) || $this->isWeakOrPlaceholderSecret($saltKey)) {
        $this->respondWebhook(['error' => 'PhonePe webhook salt key is not configured on server.'], 500);
        return;
    }

    if (empty($sigHeader) || empty($rawPayload)) {
        $this->respondWebhook(['error' => 'Missing PhonePe signature header or empty payload.'], 400);
        return;
    }

    $parts = explode('###', trim($sigHeader));
    if (count($parts) !== 2) {
        $this->respondWebhook(['error' => 'Malformed PhonePe X-VERIFY header.'], 400);
        return;
    }

    [$receivedChecksum, $receivedIndex] = $parts;
    if ($receivedIndex !== $saltIndex) {
        $this->respondWebhook(['error' => 'Signature verification failed (salt index mismatch).'], 401);
        return;
    }

    $json = json_decode($rawPayload, true);
    $responseString = (is_array($json) && !empty($json['response'])) ? (string)$json['response'] : $rawPayload;

    $expectedChecksum = hash('sha256', $responseString . $saltKey);
    if (!hash_equals($expectedChecksum, $receivedChecksum)) {
        logActivity('webhook_auth_failure', 'Invalid PhonePe webhook checksum signature rejected.');
        $this->respondWebhook(['error' => 'Signature verification failed.'], 401);
        return;
    }
    // ... anti-replay check, deduplication, and activation ...
}
```

### 3.4 Mock Gateway Adapter Protection (`MockPaymentGateway.php`)
```php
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
```

---

## 4. Test Verification Matrix (`scratch/test_webhook_signatures_defense.php`)

| # | Test Scenario | Target Domain | Expected Result | Result |
|---|---|---|---|---|
| 1.1 | Missing `Stripe-Signature` Header | Stripe Verification | HTTP 400 | ✅ PASS |
| 1.2 | Malformed `Stripe-Signature` (missing `t=` / `v1=`) | Stripe Verification | HTTP 400 | ✅ PASS |
| 1.3 | Expired Timestamp (> 300s Drift Replay Attack) | Anti-Replay Defense | HTTP 400 (`replay`) | ✅ PASS |
| 1.4 | Future Timestamp Drift (> 300s Drift) | Anti-Replay Defense | HTTP 400 (`replay`) | ✅ PASS |
| 1.5 | Forged HMAC Signature (Invalid Secret) | Cryptographic HMAC | HTTP 401 | ✅ PASS |
| 1.6 | Tampered Payload (Modified After Signing) | Payload Integrity | HTTP 401 | ✅ PASS |
| 1.7 | Empty Payload with Signature Header | Input Binding | HTTP 400 | ✅ PASS |
| 1.8 | Insecure Placeholder Secret (`your_webhook_secret`) | Secret Validation | HTTP 500 Fail-Closed | ✅ PASS |
| 2.1 | Valid Stripe HMAC Signature & Fresh Timestamp | Subscription Activation | HTTP 200 (`success`) | ✅ PASS |
| 2.2 | Database Mutation Verification | Transaction Integrity | Status = `'success'` | ✅ PASS |
| 2.3 | Atomic Deduplication of Duplicate Stripe Event | Idempotency | HTTP 200 (`already_processed`) | ✅ PASS |
| 2.4 | Payment Amount Tampering (Paid ₹500 vs ₹2999) | Price Integrity | HTTP 400 | ✅ PASS |
| 2.5 | Currency Mismatch (USD vs INR) | Currency Validation | HTTP 400 | ✅ PASS |
| 2.6 | Stripe Payment Failure Event (`payment_failed`) | Error Sync | HTTP 200 (`recorded_failure`) | ✅ PASS |
| 3.1 | Missing `X-Razorpay-Signature` Header | Razorpay Verification | HTTP 400 | ✅ PASS |
| 3.2 | Forged Razorpay HMAC Signature | Cryptographic HMAC | HTTP 401 | ✅ PASS |
| 3.3 | Tampered Razorpay Payload | Payload Integrity | HTTP 401 | ✅ PASS |
| 3.4 | Missing `created_at` Timestamp in Payload | Anti-Replay Defense | HTTP 400 (`anti-replay`) | ✅ PASS |
| 3.5 | Expired `created_at` Timestamp (> 300s Drift) | Anti-Replay Defense | HTTP 400 (`replay`) | ✅ PASS |
| 3.6 | Placeholder Razorpay Webhook Secret | Secret Validation | HTTP 500 Fail-Closed | ✅ PASS |
| 3.7 | Valid Razorpay HMAC Signature & Fresh Timestamp | Subscription Activation | HTTP 200 (`success`) | ✅ PASS |
| 3.8 | Duplicate Razorpay Event Delivery | Idempotency | HTTP 200 (`already_processed`) | ✅ PASS |
| 4.1 | Razorpay Amount Tampering (Paid ₹1 vs ₹2999) | Price Integrity | HTTP 400 | ✅ PASS |
| 4.2 | Suspended Recruiter Payment Gating | Account Status Gating | HTTP 403 Forbidden | ✅ PASS |
| 4.3 | Webhook Refund Processing (`refund.processed`) | State Synchronization | HTTP 200 (`refunded`) | ✅ PASS |
| 4.4 | Subscription Cancelled Event (`subscription.cancelled`) | Lifecycle Management | HTTP 200 (`cancelled`) | ✅ PASS |
| 5.1 | Missing PhonePe `X-VERIFY` Header | PhonePe Verification | HTTP 400 | ✅ PASS |
| 5.2 | Malformed PhonePe `X-VERIFY` (no `###index`) | PhonePe Verification | HTTP 400 | ✅ PASS |
| 5.3 | Salt Index Mismatch (Salt Index 99 vs 1) | Secret Binding | HTTP 401 | ✅ PASS |
| 5.4 | Forged PhonePe SHA-256 Checksum | Cryptographic Integrity | HTTP 401 | ✅ PASS |
| 5.5 | Tampered PhonePe Base64 Payload | Payload Integrity | HTTP 401 | ✅ PASS |
| 5.6 | Expired PhonePe Timestamp (> 300s Drift) | Anti-Replay Defense | HTTP 400 (`replay`) | ✅ PASS |
| 5.7 | Valid PhonePe Webhook Signature & Fresh Timestamp | S2S Processing | HTTP 200 (`success`) | ✅ PASS |
| 6.1 | Mock Gateway Bypass Permitted in Testing Mode | Adapter Testing | Returns `true` | ✅ PASS |
| 6.2 | Mock Gateway Rejects Invalid Signature Strings | Adapter Security | Returns `false` | ✅ PASS |
| 6.3 | RazorpayGatewayAdapter Verified via `hash_equals` | Adapter Verification | Verified accurately | ✅ PASS |
| 6.4 | Constant-Time Comparison Timing Attack Resistance | Side-Channel Defense | Resists timing attack | ✅ PASS |
| 6.5 | Live HTTP API v1 Stripe Route (`/api/v1/webhook/stripe`) | HTTP Route Protection | HTTP 400 Guarded | ✅ PASS |
| 6.6 | Live HTTP API v1 Razorpay Route (`/api/v1/webhook/razorpay`) | HTTP Route Protection | HTTP 400 Guarded | ✅ PASS |
| 6.7 | Live HTTP API v1 PhonePe Route (`/api/v1/webhook/phonepe`) | HTTP Route Protection | HTTP 400 Guarded | ✅ PASS |

---

## 5. Master Regression Suite Results across 15 Domains

```
=============================================================
MASTER REGRESSION SUITE: 15 OWASP SECURITY DOMAINS
=============================================================
[PASS] SQL Injection             : 18 tests passed
[PASS] XSS Defense               : 33 tests passed
[PASS] CSRF Defense              : 33 tests passed
[PASS] File Upload Defense       : 37 tests passed
[PASS] IDOR Defense              : 33 tests passed
[PASS] Rate Limiting             : 30 tests passed
[PASS] JWT Secrets               : 21 tests passed
[PASS] Exposed Secrets           : 21 tests passed
[PASS] Password Hashing          : 34 tests passed
[PASS] MFA Security              : 34 tests passed
[PASS] CORS Defense              : 30 tests passed
[PASS] Auth Token Storage        : 30 tests passed
[PASS] Client Permissions        : 33 tests passed
[PASS] Row-Level Security        : 39 tests passed
[PASS] Webhook Signatures        : 40 tests passed
=============================================================
SUMMARY: 15 / 15 SUITES PASSED | 466 INDIVIDUAL TESTS PASSED
=============================================================
```

---

## 6. Deployment & Configuration Checklist

1. **Environment Variables:**
   Ensure `.env` contains valid production secrets (never placeholder strings):
   ```env
   STRIPE_WEBHOOK_SECRET=whsec_prod_your_strong_secret_key_here
   RAZORPAY_WEBHOOK_SECRET=rzp_sec_your_strong_secret_key_here
   PHONEPE_SALT_KEY=your_phonepe_salt_key_here
   PHONEPE_SALT_INDEX=1
   ```
2. **Reverse Proxy Configuration:**
   Ensure incoming webhook headers are passed unstripped:
   - `Stripe-Signature`
   - `X-Razorpay-Signature`
   - `X-VERIFY`
3. **Gateway Dashboard Webhook URLs:**
   - **Stripe:** `https://nexhire.work/webhook/stripe` (or `https://nexhire.work/api/v1/webhook/stripe`)
   - **Razorpay:** `https://nexhire.work/webhook/razorpay` (or `https://nexhire.work/api/v1/webhook/razorpay`)
   - **PhonePe:** `https://nexhire.work/webhook/phonepe` (or `https://nexhire.work/api/v1/webhook/phonepe`)
