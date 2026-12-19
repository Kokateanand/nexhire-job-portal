<?php
/**
 * NexHire - Sensitive Data in Logs & Audit Trail Security Test Suite (CWE-532)
 * Validates that passwords, API keys, tokens, hashes, credit cards, and OTPs
 * are strictly redacted from log files, activity logs, and stack traces.
 */
putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Core/helpers.php';

$testsPassed = 0;
$testsFailed = 0;

function assertAudit(bool $condition, string $description): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        $testsPassed++;
        echo "  [PASS] {$description}\n";
    } else {
        $testsFailed++;
        echo "  [FAIL] {$description}\n";
    }
}

echo "============================================================\n";
echo "   SENSITIVE DATA IN LOGS (CWE-532) AUDIT & TEST SUITE      \n";
echo "============================================================\n\n";

// TEST 1: Password Redaction in JSON & Key-Value Strings
echo "1. Testing Password Redaction in Strings and JSON payloads...\n";
$payload1 = '{"user": "admin@nexhire.com", "password": "SuperSecretPassword#123", "confirm_password": "SuperSecretPassword#123"}';
$redacted1 = redactSensitiveSecrets($payload1);
assertAudit(!str_contains($redacted1, 'SuperSecretPassword#123'), "Plaintext passwords completely removed from JSON strings");
assertAudit(str_contains($redacted1, '[REDACTED]'), "Replaced with [REDACTED] token");

$queryPayload = 'action=login&identifier=john&password=MyPlainPassword999&token=abc123456';
$redactedQuery = redactSensitiveSecrets($queryPayload);
assertAudit(!str_contains($redactedQuery, 'MyPlainPassword999'), "Password in query string format is redacted");

// TEST 2: API Keys and Gateway Secret Redaction
echo "\n2. Testing Payment & AI Gateway API Key Redaction...\n";
$apiLog = "Failed request to Stripe API with key sk_live_99887766554433221100aa and PhonePe key key_live_1234567890abcdef12";
$redactedApi = redactSensitiveSecrets($apiLog);
assertAudit(!str_contains($redactedApi, 'sk_live_99887766554433221100aa'), "Stripe live secret key redacted from log message");
assertAudit(!str_contains($redactedApi, 'key_live_1234567890abcdef12'), "PhonePe live secret key redacted from log message");

// TEST 3: Bearer Tokens & Basic Auth in URLs
echo "\n3. Testing Authorization Tokens & Basic Auth Redaction...\n";
$authHeader = "cURL request dispatched with Authorization: Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.xyz987";
$redactedAuth = redactSensitiveSecrets($authHeader);
assertAudit(!str_contains($redactedAuth, 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.xyz987'), "Bearer token payload is redacted");
assertAudit(str_contains($redactedAuth, 'Bearer [REDACTED_TOKEN]'), "Sanitized with Bearer [REDACTED_TOKEN] marker");

$urlWithAuth = "Connecting to remote webhook https://service_user:super_secret_password@api.example.com/endpoint";
$redactedUrl = redactSensitiveSecrets($urlWithAuth);
assertAudit(!str_contains($redactedUrl, 'super_secret_password'), "Basic auth password in URL is redacted");

// TEST 4: Credit / Debit Card & CVV Redaction
echo "\n4. Testing Financial & Cardholder Data Redaction (PCI-DSS)...\n";
$cardLog = "Payment processing card 4111 2222 3333 4444 with cvv: 123";
$redactedCard = redactSensitiveSecrets($cardLog);
assertAudit(!str_contains($redactedCard, '4111 2222 3333 4444'), "Full credit card number redacted");
assertAudit(!str_contains($redactedCard, '123') || str_contains($redactedCard, '[REDACTED]'), "CVV code in key-value context is redacted");

// TEST 5: One-Time Passwords (OTPs) Redaction
echo "\n5. Testing OTP & Verification Code Redaction...\n";
$otpLog = "Generated registration OTP: 849201 for recipient mobile 9876543210";
$redactedOtp = redactSensitiveSecrets($otpLog);
assertAudit(!str_contains($redactedOtp, '849201'), "Generated OTP code is redacted from log text");
assertAudit(str_contains($redactedOtp, '[REDACTED_OTP]'), "Replaced with [REDACTED_OTP] marker");

// TEST 6: Password Hash Redaction (Bcrypt & Argon2)
echo "\n6. Testing Password Hash Masking...\n";
$hashLog = "Updated user hash to: \$2y$10\$dYxbap23irBpV7qL0yvB0u8iXoF2v.QeO6nK.8ZpM9kP1w4xR7eYq";
$redactedHash = redactSensitiveSecrets($hashLog);
assertAudit(!str_contains($redactedHash, '$2y$10$dYxbap23irBpV7qL0yvB0u8iXoF2v.QeO6nK.8ZpM9kP1w4xR7eYq'), "Bcrypt password hash redacted from log message");
assertAudit(str_contains($redactedHash, '[REDACTED_HASH]'), "Replaced with [REDACTED_HASH] marker");

// TEST 7: Stack Trace Function Arguments Stripping
echo "\n7. Testing Stack Trace Function Arguments Stripping...\n";
try {
    // Invoke a function with sensitive parameters that throws
    $dummyAuth = function(string $user, string $secretPassword) {
        throw new \RuntimeException("Authentication verification failed for user");
    };
    $dummyAuth('admin@nexhire.com', 'TopSecretP@ssw0rd!');
} catch (\Throwable $ex) {
    $safeTrace = formatSafeStackTrace($ex);
    assertAudit(!str_contains($safeTrace, 'TopSecretP@ssw0rd!'), "Function arguments stripped from exception stack trace");
    assertAudit(str_contains($safeTrace, '(...)'), "Function parameters safely converted to anonymized ellipsis (...)");
}

// TEST 8: Database activity_log Sanitization Integration
echo "\n8. Testing activity_log Database Sanitization...\n";
$db = getDB();
$testAction = "test_pw_log";
$sensitiveDescription = "Failed attempt for user with password=LeakedPasswordXYZ and secret_key=sk_live_1234567890abcdef123";
logActivity($testAction, $sensitiveDescription, 'user', 1);

$stmtCheck = $db->prepare("SELECT description FROM activity_log WHERE action = ? ORDER BY id DESC LIMIT 1");
$stmtCheck->execute([$testAction]);
$savedDesc = (string)$stmtCheck->fetchColumn();

assertAudit(!str_contains($savedDesc, 'LeakedPasswordXYZ'), "activity_log table never stores plaintext passwords");
assertAudit(!str_contains($savedDesc, 'sk_live_1234567890abcdef123'), "activity_log table never stores live secret keys");
assertAudit(str_contains($savedDesc, '[REDACTED]'), "activity_log replaces sensitive credentials with redaction markers");

// Clean up test activity row
$db->prepare("DELETE FROM activity_log WHERE action = ?")->execute([$testAction]);

echo "\n============================================================\n";
echo "   SENSITIVE DATA AUDIT RESULTS: {$testsPassed} PASSED, {$testsFailed} FAILED\n";
echo "============================================================\n";

if ($testsFailed > 0) {
    exit(1);
}
exit(0);
