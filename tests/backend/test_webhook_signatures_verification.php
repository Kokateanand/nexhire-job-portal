<?php
/**
 * NexHire - Comprehensive Webhook Signatures & Anti-Tamper Verification Suite
 * 
 * Mandate: Payment and other webhooks check the signature before they change anything.
 * Verifies:
 * - Stripe Webhook HMAC-SHA256 signature verification & anti-replay
 * - Razorpay Webhook HMAC-SHA256 signature verification & timestamp tolerance
 * - PhonePe Webhook SHA-256 with Salt Key & Salt Index checksum verification
 * - ATS Inbound Webhook HMAC-SHA256 signature & application state mutation defense
 * - GitHub Inbound Webhook X-Hub-Signature-256 deployment verification
 * - Email Delivery / Bounce Inbound Webhook HMAC-SHA256 verification
 * - Zero State Mutations: Proves that invalid/forged webhooks make ZERO database modifications
 * - Live HTTP Web Server Endpoint Verification across all gateway and service routes
 */

define('IN_UNIT_TEST', true);
putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';

require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Services/WebhookSignatureValidator.php';
require_once dirname(__DIR__, 2) . '/app/Services/PaymentService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/PaymentWebhookController.php';

use App\Services\WebhookSignatureValidator;

$passCount = 0;
$failCount = 0;

function assertWh(bool $condition, string $message, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [\033[32mPASS\033[0m] {$message}\n";
        if ($details) echo "         \033[36m↳ {$details}\033[0m\n";
    } else {
        $failCount++;
        echo "  [\033[31mFAIL\033[0m] {$message}\n";
        if ($details) echo "         \033[33m↳ {$details}\033[0m\n";
    }
}

class TestableWebhookController extends PaymentWebhookController {
    public ?array $mockedHeaders = [];

    public function setHeader(string $name, string $value): void {
        $this->mockedHeaders[strtolower($name)] = $value;
        $norm = strtoupper(str_replace('-', '_', $name));
        $_SERVER['HTTP_' . $norm] = $value;
    }

    protected function getHeader(string $name): string {
        $key = strtolower($name);
        if (isset($this->mockedHeaders[$key])) {
            return $this->mockedHeaders[$key];
        }
        return parent::getHeader($name);
    }

    public function resetWhTest(): void {
        $this->rawPayloadOverride = null;
        $this->lastWebhookResponse = null;
        $this->lastWebhookStatusCode = 200;
        $this->mockedHeaders = [];
    }

    protected function respondWebhook(array $data, int $statusCode = 200): void {
        $this->lastWebhookResponse = $data;
        $this->lastWebhookStatusCode = $statusCode;
    }
}

echo "============================================================\n";
echo " NEXHIRE TEST SUITE: Webhook Signatures & Anti-Tamper Verification\n";
echo " Mandate: Payment & other webhooks check signature before changing anything\n";
echo "============================================================\n";

try {
    $db = getDB();
} catch (\Throwable $e) {
    $testDb = new PDO('sqlite::memory:');
    $testDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $testDb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $testDb->sqliteCreateFunction('NOW', fn() => date('Y-m-d H:i:s'));
    $testDb->sqliteCreateFunction('CURDATE', fn() => date('Y-m-d'));
    $testDb->exec("CREATE TABLE IF NOT EXISTS site_settings (id INTEGER PRIMARY KEY, setting_key TEXT UNIQUE, setting_value TEXT, created_at TEXT, updated_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS webhook_events (id INTEGER PRIMARY KEY, event_id TEXT, gateway TEXT, event_type TEXT, payload TEXT, status TEXT, error_message TEXT, created_at TEXT, processed_at TEXT, UNIQUE(gateway, event_id))");
    $testDb->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, email TEXT, password TEXT, password_hash TEXT, role TEXT, full_name TEXT, status TEXT, mobile TEXT, email_verified INTEGER, created_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS subscription_plans (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, description TEXT, price REAL, duration_days INTEGER, job_post_limit INTEGER, resume_view_limit INTEGER, is_active INTEGER, sort_order INTEGER)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS user_subscriptions (id INTEGER PRIMARY KEY, user_id INTEGER, plan_id INTEGER, status TEXT, starts_at TEXT, ends_at TEXT, started_at TEXT, expires_at TEXT, jobs_posted INTEGER, resumes_viewed INTEGER, auto_renew INTEGER, payment_id INTEGER, is_trial INTEGER DEFAULT 0, created_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS payments (id INTEGER PRIMARY KEY, user_id INTEGER, amount REAL, currency TEXT, payment_method TEXT, transaction_id TEXT UNIQUE, status TEXT, coupon_code TEXT, discount_amount REAL, subscription_id INTEGER, created_at TEXT, updated_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS idempotency_keys (id INTEGER PRIMARY KEY, idempotency_key TEXT UNIQUE, status TEXT, response_json TEXT, created_at TEXT, updated_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS coupons (id INTEGER PRIMARY KEY, code TEXT UNIQUE, type TEXT, value REAL, min_spend REAL, max_discount REAL, usage_limit INTEGER, times_used INTEGER, is_active INTEGER, expires_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS ad_bookings (id INTEGER PRIMARY KEY, booking_reference TEXT, placement_id INTEGER, user_id INTEGER, campaign_name TEXT, ad_type TEXT, status TEXT, total_amount REAL, start_date TEXT, end_date TEXT, created_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS companies (id INTEGER PRIMARY KEY, name TEXT, slug TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS jobs (id INTEGER PRIMARY KEY, recruiter_id INTEGER, company_id INTEGER, title TEXT, slug TEXT, description TEXT, location_text TEXT, job_type TEXT, status TEXT, created_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS job_applications (id INTEGER PRIMARY KEY, job_id INTEGER, jobseeker_id INTEGER, status TEXT, applied_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS activity_log (id INTEGER PRIMARY KEY, user_id INTEGER, actor_email TEXT, actor_role TEXT, action TEXT, category TEXT, description TEXT, old_values TEXT, new_values TEXT, entity_type TEXT, entity_id INTEGER, ip_address TEXT, user_agent TEXT, created_at TEXT)");
    $db = getDB(false, $testDb);
}
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Setup test secrets in site_settings
$testStripeSecret = 'whsec_test_stripe_valid_key_987654321';
$testRazorpaySecret = 'whsec_test_razorpay_valid_key_123456789';
$testPhonePeSalt = 'phonepe_test_salt_key_987654321';
$testPhonePeIndex = '1';
$testAtsSecret = 'ats_webhook_secret_key_abcdef123456';
$testGithubSecret = 'github_webhook_secret_key_123456789';
$testEmailSecret = 'email_webhook_secret_key_987654321';

$isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
$setSettingSql = $isSqlite
    ? "INSERT OR REPLACE INTO site_settings (setting_key, setting_value) VALUES (?, ?)"
    : "INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)";
$setStmt = $db->prepare($setSettingSql);

$setStmt->execute(['stripe_webhook_secret', $testStripeSecret]);
$setStmt->execute(['razorpay_webhook_secret', $testRazorpaySecret]);
$setStmt->execute(['phonepe_salt_key', $testPhonePeSalt]);
$setStmt->execute(['phonepe_salt_index', $testPhonePeIndex]);
$setStmt->execute(['ats_webhook_secret', $testAtsSecret]);
$setStmt->execute(['github_webhook_secret', $testGithubSecret]);
$setStmt->execute(['email_webhook_secret', $testEmailSecret]);

// Clear settings cache so getSetting() reflects newly inserted test webhook secrets immediately
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
Cache::forget('site_settings_all');
getSetting('', '', true);

// ------------------------------------------------------------------------
// [1/5] WebhookSignatureValidator Service Cryptographic Unit Tests
// ------------------------------------------------------------------------
echo "\n[1/5] WebhookSignatureValidator Service Cryptographic Tests...\n";

// 1.1 Insecure placeholder secrets detection
assertWh(WebhookSignatureValidator::isWeakOrPlaceholderSecret(''), "Rejects empty secret");
assertWh(WebhookSignatureValidator::isWeakOrPlaceholderSecret('12345'), "Rejects short secret (< 8 chars)");
assertWh(WebhookSignatureValidator::isWeakOrPlaceholderSecret('your_webhook_secret'), "Rejects 'your_webhook_secret' placeholder");
assertWh(WebhookSignatureValidator::isWeakOrPlaceholderSecret('whsec_placeholder'), "Rejects placeholder string");
assertWh(!WebhookSignatureValidator::isWeakOrPlaceholderSecret($testStripeSecret), "Accepts strong cryptographically random secret");

// 1.2 Stripe signature validator
$stripePayload = json_encode(['id' => 'evt_test_1', 'type' => 'payment_intent.succeeded']);
$tsNow = time();
$validStripeSig = "t={$tsNow},v1=" . hash_hmac('sha256', "{$tsNow}.{$stripePayload}", $testStripeSecret);

$resStripeValid = WebhookSignatureValidator::verifyStripe($stripePayload, $validStripeSig, $testStripeSecret);
assertWh($resStripeValid['valid'] === true && $resStripeValid['code'] === 200, "Stripe: Valid signature passes verification");

$forgedStripeSig = "t={$tsNow},v1=" . hash_hmac('sha256', "{$tsNow}.{$stripePayload}", 'FORGED_SECRET_KEY_123');
$resStripeForged = WebhookSignatureValidator::verifyStripe($stripePayload, $forgedStripeSig, $testStripeSecret);
assertWh($resStripeForged['valid'] === false && $resStripeForged['code'] === 401, "Stripe: Forged signature rejected with HTTP 401");

$tamperedStripePayload = $stripePayload . ' ';
$resStripeTampered = WebhookSignatureValidator::verifyStripe($tamperedStripePayload, $validStripeSig, $testStripeSecret);
assertWh($resStripeTampered['valid'] === false && $resStripeTampered['code'] === 401, "Stripe: Tampered payload rejected with HTTP 401");

$delayedStripeSig = "t=" . ($tsNow - 3600) . ",v1=" . hash_hmac('sha256', ($tsNow - 3600) . ".{$stripePayload}", $testStripeSecret);
$resStripeDelayed = WebhookSignatureValidator::verifyStripe($stripePayload, $delayedStripeSig, $testStripeSecret);
assertWh($resStripeDelayed['valid'] === true && $resStripeDelayed['code'] === 200, "Stripe: Delayed webhook (1h = 3600s) accepted within 24h signature window");

$expiredStripeSig = "t=" . ($tsNow - 90000) . ",v1=" . hash_hmac('sha256', ($tsNow - 90000) . ".{$stripePayload}", $testStripeSecret);
$resStripeExpired = WebhookSignatureValidator::verifyStripe($stripePayload, $expiredStripeSig, $testStripeSecret);
assertWh($resStripeExpired['valid'] === false && $resStripeExpired['code'] === 400, "Stripe: Expired timestamp (>86400s) rejected with HTTP 400 anti-replay");

$resStripeWeakSec = WebhookSignatureValidator::verifyStripe($stripePayload, $validStripeSig, 'short');
assertWh($resStripeWeakSec['valid'] === false && $resStripeWeakSec['code'] === 500, "Stripe: Weak secret fails closed with HTTP 500");

// 1.3 Razorpay signature validator
$rzpPayload = json_encode(['event' => 'payment.captured', 'created_at' => $tsNow]);
$validRzpSig = hash_hmac('sha256', $rzpPayload, $testRazorpaySecret);
$resRzpValid = WebhookSignatureValidator::verifyRazorpay($rzpPayload, $validRzpSig, $testRazorpaySecret, $tsNow);
assertWh($resRzpValid['valid'] === true && $resRzpValid['code'] === 200, "Razorpay: Valid HMAC signature passes verification");

$resRzpForged = WebhookSignatureValidator::verifyRazorpay($rzpPayload, 'forged_rzp_sig_12345', $testRazorpaySecret, $tsNow);
assertWh($resRzpForged['valid'] === false && $resRzpForged['code'] === 401, "Razorpay: Forged signature rejected with HTTP 401");

$resRzpDelayed = WebhookSignatureValidator::verifyRazorpay($rzpPayload, $validRzpSig, $testRazorpaySecret, $tsNow - 3600);
assertWh($resRzpDelayed['valid'] === true && $resRzpDelayed['code'] === 200, "Razorpay: Delayed webhook (1h) accepted (replay protection by event_id)");

// 1.4 PhonePe checksum validator
$ppInner = json_encode(['success' => true, 'code' => 'PAYMENT_SUCCESS']);
$ppBase64 = base64_encode($ppInner);
$validPpChecksum = hash('sha256', $ppBase64 . $testPhonePeSalt) . '###1';
$resPpValid = WebhookSignatureValidator::verifyPhonePe($ppBase64, $validPpChecksum, $testPhonePeSalt, '1', $tsNow);
assertWh($resPpValid['valid'] === true && $resPpValid['code'] === 200, "PhonePe: Valid checksum and salt index passes");

$resPpForged = WebhookSignatureValidator::verifyPhonePe($ppBase64, 'forged_checksum###1', $testPhonePeSalt, '1', $tsNow);
assertWh($resPpForged['valid'] === false && $resPpForged['code'] === 401, "PhonePe: Forged checksum rejected with HTTP 401");

$resPpBadIndex = WebhookSignatureValidator::verifyPhonePe($ppBase64, $validPpChecksum, $testPhonePeSalt, '2', $tsNow);
assertWh($resPpBadIndex['valid'] === false && $resPpBadIndex['code'] === 401, "PhonePe: Salt index mismatch rejected with HTTP 401");

// 1.5 ATS Webhook validator
$atsPayload = json_encode(['application_id' => 10, 'status' => 'shortlisted']);
$validAtsSig = hash_hmac('sha256', "{$tsNow}.{$atsPayload}", $testAtsSecret);
$resAtsValid = WebhookSignatureValidator::verifyTimestampedHmac($atsPayload, $validAtsSig, $testAtsSecret, $tsNow);
assertWh($resAtsValid['valid'] === true && $resAtsValid['code'] === 200, "ATS: Valid timestamped HMAC signature passes");

$resAtsForged = WebhookSignatureValidator::verifyTimestampedHmac($atsPayload, 'forged_sig', $testAtsSecret, $tsNow);
assertWh($resAtsForged['valid'] === false && $resAtsForged['code'] === 401, "ATS: Forged signature rejected with HTTP 401");

// 1.6 GitHub Webhook validator
$ghPayload = json_encode(['ref' => 'refs/heads/main', 'repository' => ['name' => 'nexhire']]);
$validGhSig = 'sha256=' . hash_hmac('sha256', $ghPayload, $testGithubSecret);
$resGhValid = WebhookSignatureValidator::verifyGithub($ghPayload, $validGhSig, $testGithubSecret);
assertWh($resGhValid['valid'] === true && $resGhValid['code'] === 200, "GitHub: Valid X-Hub-Signature-256 passes");

$resGhForged = WebhookSignatureValidator::verifyGithub($ghPayload, 'sha256=forged_hash_123', $testGithubSecret);
assertWh($resGhForged['valid'] === false && $resGhForged['code'] === 401, "GitHub: Forged X-Hub-Signature rejected with HTTP 401");

$resGhMalformed = WebhookSignatureValidator::verifyGithub($ghPayload, 'not_sha256_hash', $testGithubSecret);
assertWh($resGhMalformed['valid'] === false && $resGhMalformed['code'] === 400, "GitHub: Malformed header rejected with HTTP 400");


// ------------------------------------------------------------------------
// [2/5] Payment Webhook Controller Pre-Verification Mutation Defense
// ------------------------------------------------------------------------
echo "\n[2/5] Payment Webhooks Pre-Verification Mutation Defense...\n";

// Seed test user and subscription plan for database mutation check
$uStmt = $db->prepare("SELECT id FROM users WHERE email = 'wh_audit_test@example.com' LIMIT 1");
$uStmt->execute();
$testUserId = (int)$uStmt->fetchColumn();
if (!$testUserId) {
    $randMobile = '9' . rand(100000000, 999999999);
    $testPwHash = password_hash('WebhookTest!123', PASSWORD_BCRYPT);
    $db->prepare("
        INSERT INTO users (email, password_hash, role, full_name, status, mobile, email_verified, created_at)
        VALUES ('wh_audit_test@example.com', ?, 'recruiter', 'Test Webhook Recruiter', 'active', ?, 1, NOW())
    ")->execute([$testPwHash, $randMobile]);
    $testUserId = (int)$db->lastInsertId();
}

$pStmt = $db->prepare("SELECT id FROM subscription_plans WHERE slug = 'wh-audit-plan' LIMIT 1");
$pStmt->execute();
$testPlanId = (int)$pStmt->fetchColumn();
if (!$testPlanId) {
    $db->prepare("
        INSERT INTO subscription_plans (name, slug, price, duration_days, job_post_limit, resume_view_limit, is_active, sort_order)
        VALUES ('WH Audit Plan', 'wh-audit-plan', 1999.00, 30, 5, 25, 1, 1)
    ")->execute();
    $testPlanId = (int)$db->lastInsertId();
}

$ctrl = new TestableWebhookController();

// 2.1 Stripe: Forged signature makes ZERO changes
$countPayBefore = (int)$db->query("SELECT COUNT(*) FROM payments WHERE user_id = {$testUserId}")->fetchColumn();
$countSubBefore = (int)$db->query("SELECT COUNT(*) FROM user_subscriptions WHERE user_id = {$testUserId}")->fetchColumn();

$stripeTxnForged = 'pi_forged_' . uniqid();
$stripePayloadForged = json_encode([
    'id' => 'evt_forged_' . uniqid(),
    'type' => 'payment_intent.succeeded',
    'data' => [
        'object' => [
            'id' => $stripeTxnForged,
            'amount_received' => 199900,
            'currency' => 'inr',
            'metadata' => ['user_id' => $testUserId, 'plan_id' => $testPlanId]
        ]
    ]
]);

$ctrl->resetWhTest();
$ctrl->setRawPayload($stripePayloadForged);
$ctrl->setHeader('Stripe-Signature', "t={$tsNow},v1=forged_stripe_sig_12345");
$ctrl->handleStripe();

$countPayAfter = (int)$db->query("SELECT COUNT(*) FROM payments WHERE user_id = {$testUserId}")->fetchColumn();
$countSubAfter = (int)$db->query("SELECT COUNT(*) FROM user_subscriptions WHERE user_id = {$testUserId}")->fetchColumn();

assertWh($ctrl->lastWebhookStatusCode === 401, "Stripe: Forged signature responds HTTP 401 Unauthorized");
assertWh($countPayBefore === $countPayAfter, "Stripe: ZERO payment records created on forged signature");
assertWh($countSubBefore === $countSubAfter, "Stripe: ZERO subscriptions activated on forged signature");

// 2.2 Stripe: Valid signature activates subscription
$stripeTxnValid = 'pi_valid_' . uniqid();
$stripePayloadValid = json_encode([
    'id' => 'evt_valid_' . uniqid(),
    'type' => 'payment_intent.succeeded',
    'data' => [
        'object' => [
            'id' => $stripeTxnValid,
            'amount_received' => 199900,
            'currency' => 'inr',
            'metadata' => ['user_id' => $testUserId, 'plan_id' => $testPlanId]
        ]
    ]
]);
$validSig = hash_hmac('sha256', "{$tsNow}.{$stripePayloadValid}", $testStripeSecret);

$ctrl->resetWhTest();
$ctrl->setRawPayload($stripePayloadValid);
$ctrl->setHeader('Stripe-Signature', "t={$tsNow},v1={$validSig}");
$ctrl->handleStripe();

$chkPayment = $db->query("SELECT * FROM payments WHERE transaction_id = '{$stripeTxnValid}'")->fetch(PDO::FETCH_ASSOC);
$dbg = "Code: " . $ctrl->lastWebhookStatusCode . ", Resp: " . json_encode($ctrl->lastWebhookResponse);
assertWh($ctrl->lastWebhookStatusCode === 200, "Stripe: Valid signature responds HTTP 200 Success", $dbg);
assertWh(!empty($chkPayment) && (float)$chkPayment['amount'] === 1999.00, "Stripe: Payment record created only after signature validated");

// 2.3 Razorpay: Forged signature makes ZERO changes
$countPayBeforeRzp = (int)$db->query("SELECT COUNT(*) FROM payments WHERE user_id = {$testUserId}")->fetchColumn();
$rzpTxnForged = 'pay_forged_' . uniqid();
$rzpPayloadForged = json_encode([
    'event' => 'payment.captured',
    'created_at' => $tsNow,
    'payload' => [
        'payment' => [
            'entity' => [
                'id' => $rzpTxnForged,
                'amount' => 199900,
                'currency' => 'INR',
                'notes' => ['user_id' => $testUserId, 'plan_id' => $testPlanId]
            ]
        ]
    ]
]);

$ctrl->resetWhTest();
$ctrl->setRawPayload($rzpPayloadForged);
$ctrl->setHeader('X-Razorpay-Signature', 'forged_rzp_sig_12345');
$ctrl->handleRazorpay();

$countPayAfterRzp = (int)$db->query("SELECT COUNT(*) FROM payments WHERE user_id = {$testUserId}")->fetchColumn();
assertWh($ctrl->lastWebhookStatusCode === 401, "Razorpay: Forged signature responds HTTP 401 Unauthorized");
assertWh($countPayBeforeRzp === $countPayAfterRzp, "Razorpay: ZERO payment records created on forged signature");

// 2.4 PhonePe: Forged checksum makes ZERO changes
$ctrl->resetWhTest();
$ctrl->setRawPayload('{"response":"' . base64_encode(json_encode(['success' => true, 'code' => 'PAYMENT_SUCCESS'])) . '"}');
$ctrl->setHeader('X-VERIFY', 'forged_checksum###1');
$ctrl->handlePhonePe();
assertWh($ctrl->lastWebhookStatusCode === 401, "PhonePe: Forged checksum responds HTTP 401 Unauthorized");


// ------------------------------------------------------------------------
// [3/5] Inbound ATS, GitHub & Email Webhook Mutation Defense
// ------------------------------------------------------------------------
echo "\n[3/5] Third-Party Webhooks (ATS, GitHub, Email) Mutation Defense...\n";

// Seed test application for ATS webhook verification
$companyId = (int)$db->query("SELECT id FROM companies LIMIT 1")->fetchColumn() ?: 1;
$jobSlug = 'wh-test-job-' . uniqid();
$db->prepare("
    INSERT INTO jobs (company_id, recruiter_id, title, slug, description, location_text, job_type, status, created_at)
    VALUES ({$companyId}, {$testUserId}, 'Software Engineer', '{$jobSlug}', 'Dev role', 'Remote', 'full_time', 'active', NOW())
")->execute();
$testJobId = (int)$db->lastInsertId();

$db->prepare("
    INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at)
    VALUES ({$testJobId}, {$testUserId}, 'applied', NOW())
")->execute();
$testAppId = (int)$db->lastInsertId();

// 3.1 ATS Webhook: Missing signature rejected
$ctrl->resetWhTest();
$ctrl->setRawPayload(json_encode(['application_id' => $testAppId, 'status' => 'shortlisted']));
$ctrl->handleAts();
assertWh($ctrl->lastWebhookStatusCode === 400, "ATS: Missing signature header responds HTTP 400");
$appStatus = $db->query("SELECT status FROM job_applications WHERE id = {$testAppId}")->fetchColumn();
assertWh($appStatus === 'applied', "ATS: Status remains 'applied' when signature header missing");

// 3.2 ATS Webhook: Forged signature rejected with HTTP 401
$ctrl->resetWhTest();
$ctrl->setRawPayload(json_encode(['application_id' => $testAppId, 'status' => 'shortlisted']));
$ctrl->setHeader('X-ATS-Signature-256', 'forged_ats_signature_hex');
$ctrl->setHeader('X-ATS-Timestamp', (string)$tsNow);
$ctrl->handleAts();
assertWh($ctrl->lastWebhookStatusCode === 401, "ATS: Forged signature responds HTTP 401 Unauthorized");
$appStatus = $db->query("SELECT status FROM job_applications WHERE id = {$testAppId}")->fetchColumn();
assertWh($appStatus === 'applied', "ATS: Status remains 'applied' on forged signature (ZERO DB MUTATION)");

// 3.3 ATS Webhook: Expired timestamp rejected with HTTP 400
$ctrl->resetWhTest();
$atsPayload = json_encode(['application_id' => $testAppId, 'status' => 'shortlisted']);
$expiredTs = $tsNow - 400;
$expiredSig = hash_hmac('sha256', "{$expiredTs}.{$atsPayload}", $testAtsSecret);
$ctrl->setRawPayload($atsPayload);
$ctrl->setHeader('X-ATS-Signature-256', $expiredSig);
$ctrl->setHeader('X-ATS-Timestamp', (string)$expiredTs);
$ctrl->handleAts();
assertWh($ctrl->lastWebhookStatusCode === 400, "ATS: Expired timestamp (>300s) rejected with HTTP 400 anti-replay");

// 3.4 ATS Webhook: Valid signature updates application status
$ctrl->resetWhTest();
$validAtsSig = hash_hmac('sha256', "{$tsNow}.{$atsPayload}", $testAtsSecret);
$ctrl->setRawPayload($atsPayload);
$ctrl->setHeader('X-ATS-Signature-256', $validAtsSig);
$ctrl->setHeader('X-ATS-Timestamp', (string)$tsNow);
$ctrl->handleAts();
assertWh($ctrl->lastWebhookStatusCode === 200, "ATS: Valid signature responds HTTP 200 Success");
$appStatusAfter = $db->query("SELECT status FROM job_applications WHERE id = {$testAppId}")->fetchColumn();
assertWh($appStatusAfter === 'shortlisted', "ATS: Application status updated to 'shortlisted' ONLY after signature verified");

// 3.5 GitHub Webhook: Forged signature rejected
$ctrl->resetWhTest();
$ctrl->setRawPayload(json_encode(['zen' => 'Approachable is better than simple.']));
$ctrl->setHeader('X-Hub-Signature-256', 'sha256=forged_github_sig_123');
$ctrl->handleGithub();
assertWh($ctrl->lastWebhookStatusCode === 401, "GitHub: Forged signature responds HTTP 401 Unauthorized");

// 3.6 GitHub Webhook: Valid ping responds pong
$ghPingPayload = json_encode(['zen' => 'Keep it logically awesome.']);
$validGhPingSig = 'sha256=' . hash_hmac('sha256', $ghPingPayload, $testGithubSecret);
$ctrl->resetWhTest();
$ctrl->setRawPayload($ghPingPayload);
$ctrl->setHeader('X-Hub-Signature-256', $validGhPingSig);
$ctrl->setHeader('X-GitHub-Event', 'ping');
$ctrl->setHeader('X-GitHub-Delivery', 'gh_ping_' . uniqid());
$ctrl->handleGithub();
$details = "Code: {$ctrl->lastWebhookStatusCode}, Resp: " . json_encode($ctrl->lastWebhookResponse);
assertWh($ctrl->lastWebhookStatusCode === 200 && ($ctrl->lastWebhookResponse['message'] ?? '') === 'pong', "GitHub: Valid signature responds HTTP 200 'pong'", $details);

// 3.7 Email Webhook: Forged signature rejected
$ctrl->resetWhTest();
$ctrl->setRawPayload(json_encode(['event' => 'bounce', 'email' => 'bounced@example.com']));
$ctrl->setHeader('X-Email-Signature-256', 'forged_email_signature');
$ctrl->setHeader('X-Webhook-Timestamp', (string)$tsNow);
$ctrl->handleEmail();
assertWh($ctrl->lastWebhookStatusCode === 401, "Email: Forged signature responds HTTP 401 Unauthorized");

// 3.8 Email Webhook: Valid signature accepted
$emailPayload = json_encode(['event' => 'bounce', 'email' => 'bounced@example.com']);
$validEmailSig = hash_hmac('sha256', "{$tsNow}.{$emailPayload}", $testEmailSecret);
$ctrl->resetWhTest();
$ctrl->setRawPayload($emailPayload);
$ctrl->setHeader('X-Email-Signature-256', $validEmailSig);
$ctrl->setHeader('X-Webhook-Timestamp', (string)$tsNow);
$ctrl->handleEmail();
assertWh($ctrl->lastWebhookStatusCode === 200, "Email: Valid signature responds HTTP 200 Success");


// ------------------------------------------------------------------------
// [4/5] Live HTTP Server Webhook Endpoint Tests (http://127.0.0.1:8000)
// ------------------------------------------------------------------------
echo "\n[4/5] Live HTTP Server Webhook Endpoint Tests (http://127.0.0.1:8000)...\n";

$baseUrl = class_exists('\\Tests\\Support\\SelfContainedTestBootstrap')
    ? \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000)['baseUrl']
    : 'http://127.0.0.1:8000';
$baseHost = (string)(parse_url($baseUrl, PHP_URL_HOST) ?: '127.0.0.1');
$basePort = (int)(parse_url($baseUrl, PHP_URL_PORT) ?: 8000);
$liveSock = @fsockopen($baseHost, $basePort, $errno, $errstr, 0.5);
if (!$liveSock) {
    echo " [INFO] Local HTTP server not running on port 8000; skipping live network tests (direct controller tests in [2/5] & [3/5] provide complete invariant coverage).\n";
} else {
    fclose($liveSock);

function postWebhook(string $url, array $headers = [], string $body = ''): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_HEADER, true);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $rawHeaders = substr($response, 0, $headerSize);
    $rawBody = substr($response, $headerSize);
    curl_close($ch);
    return ['code' => $httpCode, 'headers' => $rawHeaders, 'body' => $rawBody];
}

// 4.1 Live Stripe endpoint guards
$respStripeNoSig = postWebhook("{$baseUrl}/webhook/stripe");
assertWh($respStripeNoSig['code'] === 400, "Live /webhook/stripe without signature returns HTTP 400");

$respStripeForged = postWebhook("{$baseUrl}/webhook/stripe", [
    'Content-Type: application/json',
    "Stripe-Signature: t={$tsNow},v1=forged_stripe_12345"
], json_encode(['type' => 'payment_intent.succeeded']));
assertWh($respStripeForged['code'] === 401, "Live /webhook/stripe with forged signature returns HTTP 401");

// 4.2 Live Razorpay endpoint guards
$respRzpNoSig = postWebhook("{$baseUrl}/webhook/razorpay");
assertWh($respRzpNoSig['code'] === 400, "Live /webhook/razorpay without signature returns HTTP 400");

$respRzpForged = postWebhook("{$baseUrl}/webhook/razorpay", [
    'Content-Type: application/json',
    'X-Razorpay-Signature: forged_rzp_sig_12345'
], json_encode(['event' => 'payment.captured', 'created_at' => $tsNow]));
assertWh($respRzpForged['code'] === 401, "Live /webhook/razorpay with forged signature returns HTTP 401");

// 4.3 Live PhonePe endpoint guards
$respPpNoSig = postWebhook("{$baseUrl}/webhook/phonepe");
assertWh($respPpNoSig['code'] === 400, "Live /webhook/phonepe without signature returns HTTP 400");

$respPpForged = postWebhook("{$baseUrl}/webhook/phonepe", [
    'Content-Type: application/json',
    'X-VERIFY: forged_checksum###1'
], json_encode(['response' => base64_encode(json_encode(['success' => true]))]));
assertWh($respPpForged['code'] === 401, "Live /webhook/phonepe with forged signature returns HTTP 401");

// 4.4 Live ATS endpoint guards
$respAtsNoSig = postWebhook("{$baseUrl}/webhook/ats");
assertWh($respAtsNoSig['code'] === 400, "Live /webhook/ats without signature returns HTTP 400");

$respAtsForged = postWebhook("{$baseUrl}/webhook/ats", [
    'Content-Type: application/json',
    'X-ATS-Signature-256: forged_sig_123',
    "X-ATS-Timestamp: {$tsNow}"
], json_encode(['application_id' => 1, 'status' => 'shortlisted']));
assertWh($respAtsForged['code'] === 401, "Live /webhook/ats with forged signature returns HTTP 401");

// 4.5 Live GitHub endpoint guards
$respGhNoSig = postWebhook("{$baseUrl}/webhook/github");
assertWh($respGhNoSig['code'] === 400, "Live /webhook/github without signature returns HTTP 400");

$respGhForged = postWebhook("{$baseUrl}/webhook/github", [
    'Content-Type: application/json',
    'X-Hub-Signature-256: sha256=forged_gh_sig_123'
], json_encode(['zen' => 'test']));
assertWh($respGhForged['code'] === 401, "Live /webhook/github with forged signature returns HTTP 401");

// 4.6 Live Email endpoint guards
$respEmailNoSig = postWebhook("{$baseUrl}/webhook/email");
assertWh($respEmailNoSig['code'] === 400, "Live /webhook/email without signature returns HTTP 400");

$respEmailForged = postWebhook("{$baseUrl}/webhook/email", [
    'Content-Type: application/json',
    'X-Email-Signature-256: forged_email_sig_123',
    "X-Webhook-Timestamp: {$tsNow}"
], json_encode(['event' => 'bounce']));
assertWh($respEmailForged['code'] === 401, "Live /webhook/email with forged signature returns HTTP 401");

// 4.7 API v1 aliases live routes
$respApiV1Stripe = postWebhook("{$baseUrl}/api/v1/webhook/stripe", [
    'Content-Type: application/json',
    "Stripe-Signature: t={$tsNow},v1=forged"
], json_encode(['type' => 'test']));
assertWh($respApiV1Stripe['code'] === 401, "Live /api/v1/webhook/stripe route is guarded with HTTP 401");

$respApiV1Ats = postWebhook("{$baseUrl}/api/v1/webhook/ats", [
    'Content-Type: application/json',
    "X-ATS-Signature-256: forged",
    "X-ATS-Timestamp: {$tsNow}"
], json_encode(['application_id' => 1]));
assertWh($respApiV1Ats['code'] === 401, "Live /api/v1/webhook/ats route is guarded with HTTP 401");
}


// ------------------------------------------------------------------------
// [5/5] Anti-Replay Timing & Deduplication State Validation
// ------------------------------------------------------------------------
echo "\n[5/5] Anti-Replay Timing & Deduplication Validation...\n";

// 5.1 Deduplication check in webhook_events
$dedupEvtId = 'wh_dedup_test_' . uniqid();
$firstRec = $ctrl->recordWebhookEvent('stripe', $dedupEvtId, 'payment_intent.succeeded', '{}');
$secondRec = $ctrl->recordWebhookEvent('stripe', $dedupEvtId, 'payment_intent.succeeded', '{}');
assertWh($firstRec['allowed'] === true, "First event delivery allowed into webhook_events");
assertWh($secondRec['allowed'] === false && $secondRec['duplicate'] === true, "Second event delivery with same ID detected as duplicate");

// 5.2 Constant-time comparison check (Timing attack defense)
$s1 = str_repeat('a', 64);
$s2 = str_repeat('a', 63) . 'b';
$s3 = str_repeat('a', 64);
assertWh(hash_equals($s1, $s3) === true, "hash_equals matches identical strings accurately");
assertWh(hash_equals($s1, $s2) === false, "hash_equals rejects differing strings accurately");

// Clean test artifacts from database
$db->exec("DELETE FROM payments WHERE transaction_id LIKE 'pi_valid_%'");
$db->exec("DELETE FROM user_subscriptions WHERE user_id = {$testUserId}");
$db->exec("DELETE FROM job_applications WHERE id = {$testAppId}");
$db->exec("DELETE FROM jobs WHERE id = {$testJobId}");
$db->exec("DELETE FROM webhook_events WHERE event_id LIKE 'wh_%' OR event_id LIKE 'gh_%' OR event_id LIKE 'ats_%' OR event_id LIKE 'email_%'");
$db->exec("DELETE FROM recruiter_profiles WHERE user_id = {$testUserId}");
$db->exec("DELETE FROM users WHERE id = {$testUserId}");
$db->exec("DELETE FROM subscription_plans WHERE id = {$testPlanId}");

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: " . ($passCount + $failCount) . " | Passed: {$passCount} | Failed: {$failCount}\n";
echo "============================================================\n";

exit($failCount > 0 ? 1 : 0);
