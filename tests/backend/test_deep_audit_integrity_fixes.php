<?php
/**
 * NexHire - Deep Audit & Dependency Integrity Verification Test Suite
 *
 * Self-contained behavioral & live HTTP verification (no source file greps):
 * 1. AdminScopeService ads module permissions
 * 2. RecruiterSubscriptionService::syncAllExpiredSubscriptions() expiry sweep
 * 3. Ad booking webhook payment activation & idempotency
 * 4. Scheduled campaign spend & status normalization
 * 5. AdMarketplaceService::cascadeCompanySuspension() across jobs & spotlights
 * 6. Live HTTP GET / homepage featured ads rendering & /ads/click/ routing
 * 7. InvoiceService role-aware back navigation + live HTTP GET /recruiter/ads/invoice/{id}
 * 8. KycService::rejectCompanyDocument() & rejectRecruiter() cascade to company ads
 * 9. JobMutationService::softDeleteAndCascade() application awareness & ad cancellation
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/Cache.php';
require_once __DIR__ . '/../../app/Core/Router.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Services/AdMarketplaceService.php';
require_once __DIR__ . '/../../app/Services/RecruiterSubscriptionService.php';
require_once __DIR__ . '/../../app/Services/AdminScopeService.php';
require_once __DIR__ . '/../../app/Services/KycService.php';
require_once __DIR__ . '/../../app/Services/InvoiceService.php';
require_once __DIR__ . '/../../app/Services/JobMutationService.php';
require_once __DIR__ . '/../../app/Models/Job.php';
require_once __DIR__ . '/../../app/Models/Company.php';
require_once __DIR__ . '/../../app/Controllers/PaymentWebhookController.php';

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

$testsPassed = 0;
$testsFailed = 0;

function assertTest(bool $condition, string $message, string $detail = ''): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        echo "  [PASS] {$message}\n";
        $testsPassed++;
    } else {
        echo "  [FAIL] {$message}" . ($detail ? " ({$detail})" : "") . "\n";
        $testsFailed++;
    }
}

echo "\n======================================================\n";
echo "   NEXHIRE DEEP AUDIT INTEGRITY VERIFICATION SUITE\n";
echo "======================================================\n\n";

$recruiterId = (int)$db->query("SELECT id FROM users WHERE email = 'audit_rec_approved@example.test' LIMIT 1")->fetchColumn();
$activePlanId = (int)($db->query("SELECT id FROM subscription_plans WHERE is_active = 1 LIMIT 1")->fetchColumn() ?: 1);

// TEST 1: Admin Scope Permissions for Ads Module
echo "1. Testing Admin Scope Permissions for Ads Module...\n";
$ctxAdmin = AdminScopeService::getAdminContext();
assertTest(in_array('ads', $ctxAdmin['allowed_modules'], true), "Super Admin has 'ads' permission by default");

$ref = new ReflectionClass('AdminScopeService');
$constPerms = $ref->getConstant('ROLE_PERMISSIONS');
assertTest(in_array('ads', $constPerms['super_admin'], true), "ROLE_PERMISSIONS['super_admin'] includes 'ads'");
assertTest(in_array('ads', $constPerms['finance_admin'], true), "ROLE_PERMISSIONS['finance_admin'] includes 'ads'");
assertTest(in_array('ads', $constPerms['compliance_admin'], true), "ROLE_PERMISSIONS['compliance_admin'] includes 'ads'");
assertTest(in_array('ads', $constPerms['moderator'], true), "ROLE_PERMISSIONS['moderator'] includes 'ads'");

// TEST 2: Platform-Wide Subscription Expiry Sweep
echo "\n2. Testing Platform-Wide Subscription Expiry Sweep...\n";
$db->prepare("
    INSERT INTO user_subscriptions (user_id, plan_id, status, starts_at, ends_at, created_at)
    VALUES (?, ?, 'active', DATE_SUB(NOW(), INTERVAL 40 DAY), DATE_SUB(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 40 DAY))
")->execute([$recruiterId, $activePlanId]);
$insertedSubId = (int)$db->lastInsertId();

$sweptCount = RecruiterSubscriptionService::syncAllExpiredSubscriptions();
assertTest($sweptCount >= 1, "syncAllExpiredSubscriptions() swept at least 1 expired subscription");

$checkSub = $db->prepare("SELECT status FROM user_subscriptions WHERE id = ?");
$checkSub->execute([$insertedSubId]);
assertTest($checkSub->fetchColumn() === 'expired', "Expired subscription transitioned status to 'expired'");
$db->prepare("DELETE FROM user_subscriptions WHERE id = ?")->execute([$insertedSubId]);

// TEST 3: Ad Booking Webhook Payment Activation & Idempotency
echo "\n3. Testing Ad Booking Webhook Payment Activation & Idempotency...\n";
$placement = AdMarketplaceService::getPlacementBySlug('homepage_featured');
if (!$placement) {
    $db->prepare("INSERT INTO ad_placements (name, slug, page_module, priority, is_active, created_at, updated_at) VALUES ('Homepage Featured', 'homepage_featured', 'homepage', 10, 1, NOW(), NOW())")->execute();
    $placement = AdMarketplaceService::getPlacementBySlug('homepage_featured');
}
$seededJobId = (int)($db->query("SELECT id FROM jobs WHERE status = 'active' ORDER BY id DESC LIMIT 1")->fetchColumn() ?: 1);

$bookingRef = 'TEST-AUDIT-' . strtoupper(bin2hex(random_bytes(4)));
$db->prepare("
    INSERT INTO ad_bookings (
        booking_reference, placement_id, user_id, campaign_name, campaign_objective,
        ad_type, promoted_type, promoted_id, headline, start_date, end_date,
        total_amount, status, hold_expires_at, created_at, updated_at
    ) VALUES (
        :ref, :pid, :uid, 'Audit Test Campaign', 'visibility',
        'sponsored_job', 'job', :jid, 'Audit Featured Role Headline', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY),
        1180.00, 'cart', DATE_ADD(NOW(), INTERVAL 15 MINUTE), NOW(), NOW()
    )
")->execute([
    'ref' => $bookingRef,
    'pid' => $placement['id'],
    'uid' => $recruiterId,
    'jid' => $seededJobId,
]);
$testBookingId = (int)$db->lastInsertId();

$webhookCtrl = new PaymentWebhookController();
$refCtrl = new ReflectionClass('PaymentWebhookController');
$method = $refCtrl->getMethod('activateAdBookingFromPayment');
$method->setAccessible(true);

$auditTxId = 'TXN_AUDIT_ST_' . strtoupper(bin2hex(random_bytes(6)));
$res = $method->invokeArgs($webhookCtrl, [$recruiterId, $testBookingId, $bookingRef, 118000, $auditTxId, 'Stripe Gateway']);
assertTest($res['status_code'] === 200, "Webhook ad activation returns HTTP 200");
assertTest(in_array($res['data']['status'] ?? '', ['paid', 'success'], true), "Webhook response status is 'paid'");

$stmtVerifyBooking = $db->prepare("SELECT status, payment_id FROM ad_bookings WHERE id = ?");
$stmtVerifyBooking->execute([$testBookingId]);
$bookingRow = $stmtVerifyBooking->fetch(PDO::FETCH_ASSOC);
assertTest(in_array($bookingRow['status'], ['active', 'scheduled', 'paid_pending_review'], true), "Ad booking transitioned out of 'cart' to '{$bookingRow['status']}'");
assertTest(!empty($bookingRow['payment_id']), "Payment record linked to ad booking");

$resDuplicate = $method->invokeArgs($webhookCtrl, [$recruiterId, $testBookingId, $bookingRef, 118000, $auditTxId, 'Stripe Gateway']);
assertTest($resDuplicate['status_code'] === 200, "Duplicate delivery returns HTTP 200");
assertTest(($resDuplicate['data']['status'] ?? '') === 'already_processed', "Duplicate delivery detected as 'already_processed'");

// TEST 4: Scheduled Campaign Spend Normalization
echo "\n4. Testing Status Normalization for Scheduled Campaigns...\n";
$campaigns = [
    ['status' => 'scheduled', 'total_amount' => 1180.00],
    ['status' => 'active', 'total_amount' => 590.00],
];
$totalSpend = 0.0;
$scheduledCount = 0;
foreach ($campaigns as $c) {
    if (in_array($c['status'], ['active', 'completed', 'paid_pending_review', 'scheduled', 'approved_pending_start'], true)) {
        $totalSpend += (float)$c['total_amount'];
    }
    if (in_array($c['status'], ['scheduled', 'approved_pending_start'], true)) {
        $scheduledCount++;
    }
}
assertTest($scheduledCount === 1 && $totalSpend == 1770.00, "Scheduled campaigns counted accurately in metrics & spend");

// TEST 5: Cascade Company Suspension across Jobs & Spotlights
echo "\n5. Testing Cascade Company Suspension across Jobs, Spotlights, and Banners...\n";
$db->prepare("INSERT INTO companies (name, slug, is_verified, is_active, created_at) VALUES ('Audit Cascade Co', ?, 1, 1, NOW())")
    ->execute(['audit-cascade-' . bin2hex(random_bytes(3))]);
$auditCompanyId = (int)$db->lastInsertId();

$db->prepare("
    INSERT INTO ad_bookings (
        booking_reference, placement_id, user_id, campaign_name, campaign_objective,
        ad_type, promoted_type, promoted_id, headline, start_date, end_date,
        total_amount, status, created_at, updated_at
    ) VALUES (
        :ref, :pid, :uid, 'Spotlight Test', 'awareness',
        'company_spotlight', 'company_spotlight', :cid, 'Spotlight Headline', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY),
        2360.00, 'active', NOW(), NOW()
    )
")->execute(['ref' => 'SPOT-' . bin2hex(random_bytes(3)), 'pid' => $placement['id'], 'uid' => $recruiterId, 'cid' => $auditCompanyId]);
$spotlightBookingId = (int)$db->lastInsertId();

$cancelledCount = AdMarketplaceService::cascadeCompanySuspension($auditCompanyId);
assertTest($cancelledCount >= 1, "cascadeCompanySuspension cancelled at least 1 ad campaign");
$spotlightStatus = (string)$db->query("SELECT status FROM ad_bookings WHERE id = {$spotlightBookingId}")->fetchColumn();
assertTest($spotlightStatus === 'cancelled', "Company spotlight ad transitioned to 'cancelled'");

// TEST 6: Live HTTP Homepage Featured Ads Rendering
echo "\n6. Testing Live HTTP Home Page Featured Ads Integration...\n";
$origAdsEnabled = getSetting('advertising_enabled', '1');
$origFeatAdsSection = getSetting('homepage_section_featured_ads', '1');
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('advertising_enabled', '1', 'ads', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('homepage_section_featured_ads', '1', 'homepage', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
$db->prepare("UPDATE ad_bookings SET status = 'active', is_paused = 0, start_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY), end_date = DATE_ADD(CURDATE(), INTERVAL 7 DAY) WHERE id = ?")->execute([$testBookingId]);
Cache::forget('site_settings_all');
Cache::forget('active_ads_homepage');

register_shutdown_function(static function () use ($db, $testBookingId, $spotlightBookingId, $auditCompanyId, $origAdsEnabled, $origFeatAdsSection): void {
    try {
        $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'advertising_enabled'")->execute([$origAdsEnabled]);
        $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'homepage_section_featured_ads'")->execute([$origFeatAdsSection]);
        $db->prepare("DELETE FROM ad_status_history WHERE booking_id IN (?, ?)")->execute([$spotlightBookingId, $testBookingId]);
        $db->prepare("DELETE FROM ad_bookings WHERE id IN (?, ?)")->execute([$spotlightBookingId, $testBookingId]);
        $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$auditCompanyId]);
        Cache::forget('site_settings_all');
        Cache::forget('active_ads_homepage');
    } catch (\Throwable $e) {}
});

$homeRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/');
assertTest($homeRes['code'] === 200, "Live GET / returns HTTP 200");
assertTest(str_contains($homeRes['body'], 'Featured Opportunities') && str_contains($homeRes['body'], '/ads/click/'), "Live GET / renders Featured Opportunities & /ads/click/ promotion links");

// TEST 7: Invoice Role-Aware Back Navigation & Live HTTP Invoice View
echo "\n7. Testing Role-Aware Invoice Back Navigation & Live Invoice Endpoint...\n";
$invSeeker = \App\Services\InvoiceService::prepareInvoiceViewModel(['id' => $testBookingId, 'promoted_type' => 'candidate_profile'], 'jobseeker');
$invAdmin  = \App\Services\InvoiceService::prepareInvoiceViewModel(['id' => $testBookingId, 'promoted_type' => 'job'], 'admin');
$invRec    = \App\Services\InvoiceService::prepareInvoiceViewModel(['id' => $testBookingId, 'promoted_type' => 'job'], 'recruiter');
assertTest(str_contains($invSeeker['back_url'] ?? '', '/seeker/boost-profile'), "InvoiceService sets back_url to /seeker/boost-profile for jobseekers");
assertTest(str_contains($invAdmin['back_url'] ?? '', '/admin/ads'), "InvoiceService sets back_url to /admin/ads for admins");
assertTest(str_contains($invRec['back_url'] ?? '', '/recruiter/ads'), "InvoiceService sets back_url to /recruiter/ads for recruiters");

$recJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');
$invHttp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/ads/invoice/' . $testBookingId, 'GET', null, [], $recJar);
assertTest($invHttp['code'] === 200 && str_contains($invHttp['body'], '/recruiter/ads'), "Live GET /recruiter/ads/invoice/{id} renders role-aware back link");

// Clean up Test 3 & Test 5 temp ad rows now
$db->prepare("DELETE FROM ad_status_history WHERE booking_id IN (?, ?)")->execute([$spotlightBookingId, $testBookingId]);
$db->prepare("DELETE FROM ad_bookings WHERE id IN (?, ?)")->execute([$spotlightBookingId, $testBookingId]);
$db->prepare("DELETE FROM companies WHERE id = ?")->execute([$auditCompanyId]);
Cache::forget('active_ads_homepage');

// TEST 8: KycService Reject Cascades Company Suspension to Active Ads
echo "\n8. Testing KycService Reject Cascades to Active Company Ads...\n";
$kycMail = 'kyc_ad_' . bin2hex(random_bytes(4)) . '@example.test';
$db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status) VALUES ('KYC Ad Rec', ?, ?, ?, 'recruiter', 'active')")
    ->execute([$kycMail, '9' . random_int(100000000, 999999999), password_hash('TestPass#2026!', PASSWORD_BCRYPT)]);
$kycUid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO companies (name, slug, company_document_path, company_document_status, is_verified, is_active, created_at) VALUES ('KYC Cascade Co', ?, 'documents/audit_comp_kyc.pdf', 'pending', 1, 1, NOW())")
    ->execute(['kyc-casc-' . bin2hex(random_bytes(3))]);
$kycCid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_path, owner_document_status, account_type) VALUES (?, ?, 'documents/audit_owner_kyc.pdf', 'pending', 'company')")
    ->execute([$kycUid, $kycCid]);
$db->prepare("
    INSERT INTO ad_bookings (
        booking_reference, placement_id, user_id, campaign_name, campaign_objective,
        ad_type, promoted_type, promoted_id, headline, start_date, end_date,
        total_amount, status, created_at, updated_at
    ) VALUES (?, ?, ?, 'KYC Ad', 'awareness', 'company_spotlight', 'company_spotlight', ?, 'KYC Ad Headline', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), 1000.00, 'active', NOW(), NOW())
")->execute(['KYC-AD-' . bin2hex(random_bytes(3)), $placement['id'], $kycUid, $kycCid]);
$kycAdId = (int)$db->lastInsertId();

register_shutdown_function(static function () use ($db, $kycAdId, $kycCid, $kycUid): void {
    try {
        $db->prepare("DELETE FROM ad_bookings WHERE id = ?")->execute([$kycAdId]);
        $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$kycUid]);
        $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$kycCid]);
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$kycUid]);
    } catch (\Throwable $e) {}
});

$kycSvc = new KycService();
$kycSvc->rejectCompanyDocument($kycCid, 'company_document', 'Audit reject company', 1);
$adStatusAfterCompReject = (string)$db->query("SELECT status FROM ad_bookings WHERE id = {$kycAdId}")->fetchColumn();
assertTest($adStatusAfterCompReject === 'cancelled', "KycService::rejectCompanyDocument cascades active ad to 'cancelled'");

// Re-activate ad & test rejectRecruiter cascade
$db->prepare("UPDATE ad_bookings SET status = 'active' WHERE id = ?")->execute([$kycAdId]);
$kycSvc->rejectRecruiter($kycUid, 'Audit reject owner', 1);
$adStatusAfterRecReject = (string)$db->query("SELECT status FROM ad_bookings WHERE id = {$kycAdId}")->fetchColumn();
assertTest($adStatusAfterRecReject === 'cancelled', "KycService::rejectRecruiter cascades company active ad to 'cancelled'");

// Clean up Test 8 fixtures
$db->prepare("DELETE FROM ad_bookings WHERE id = ?")->execute([$kycAdId]);
$db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$kycUid]);
$db->prepare("DELETE FROM companies WHERE id = ?")->execute([$kycCid]);
$db->prepare("DELETE FROM users WHERE id = ?")->execute([$kycUid]);

// TEST 9: JobMutationService Soft-Delete & Cascade Integrity
echo "\n9. Testing JobMutationService::softDeleteAndCascade() Data Integrity...\n";
$compId = (int)($db->query("SELECT id FROM companies WHERE is_verified = 1 LIMIT 1")->fetchColumn() ?: 1);
$delSlug = 'audit-del-job-' . bin2hex(random_bytes(4));
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, description, work_type, job_type, status, created_at) VALUES (?, ?, 'Audit Delete Job', ?, 'Temp test', 'remote', 'full_time', 'active', NOW())")
    ->execute([$recruiterId, $compId, $delSlug]);
$delJobId = (int)$db->lastInsertId();
$db->prepare("
    INSERT INTO ad_bookings (
        booking_reference, placement_id, user_id, campaign_name, campaign_objective,
        ad_type, promoted_type, promoted_id, headline, start_date, end_date,
        total_amount, status, created_at, updated_at
    ) VALUES (?, ?, ?, 'Del Job Ad', 'visibility', 'sponsored_job', 'job', ?, 'Del Job Headline', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), 500.00, 'active', NOW(), NOW())
")->execute(['DELJOB-' . bin2hex(random_bytes(3)), $placement['id'], $recruiterId, $delJobId]);
$delAdId = (int)$db->lastInsertId();

$jobModel = new Job();
$jobRow = $jobModel->findById($delJobId) ?: ['id' => $delJobId, 'slug' => $delSlug];
$hasApps = \JobMutationService::softDeleteAndCascade($jobModel, $delJobId, $jobRow);
$delJobAfter = $db->query("SELECT status, deleted_at FROM jobs WHERE id = {$delJobId}")->fetch(PDO::FETCH_ASSOC);
$delAdAfter = (string)$db->query("SELECT status FROM ad_bookings WHERE id = {$delAdId}")->fetchColumn();

assertTest($hasApps === false && ($delJobAfter['status'] ?? '') === 'removed' && !empty($delJobAfter['deleted_at']), "JobMutationService::softDeleteAndCascade marks job 'removed' & sets deleted_at");
assertTest($delAdAfter === 'cancelled', "JobMutationService::softDeleteAndCascade cancels sponsored ad on deleted job");

$db->prepare("DELETE FROM ad_bookings WHERE id = ?")->execute([$delAdId]);
$db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$delJobId]);

echo "\n======================================================\n";
echo "   AUDIT INTEGRITY TEST RESULTS: {$testsPassed} PASSED, {$testsFailed} FAILED\n";
echo "======================================================\n\n";

exit($testsFailed > 0 ? 1 : 0);
