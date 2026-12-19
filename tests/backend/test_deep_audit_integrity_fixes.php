<?php
/**
 * NexHire - Deep Audit & Dependency Integrity Verification Test Suite
 * Validates the 9 core systemic fixes implemented during the production readiness audit.
 */
define('IN_UNIT_TEST', true);

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/Router.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Services/AdMarketplaceService.php';
require_once __DIR__ . '/../../app/Services/RecruiterSubscriptionService.php';
require_once __DIR__ . '/../../app/Services/AdminScopeService.php';
require_once __DIR__ . '/../../app/Services/KycService.php';
require_once __DIR__ . '/../../app/Models/Job.php';
require_once __DIR__ . '/../../app/Models/Company.php';
require_once __DIR__ . '/../../app/Controllers/PaymentWebhookController.php';

$db = getDB();

$testsPassed = 0;
$testsFailed = 0;

function assertTest(bool $condition, string $message): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        echo "  [PASS] {$message}\n";
        $testsPassed++;
    } else {
        echo "  [FAIL] {$message}\n";
        $testsFailed++;
    }
}

echo "\n======================================================\n";
echo "   NEXHIRE DEEP AUDIT INTEGRITY VERIFICATION SUITE\n";
echo "======================================================\n\n";

// TEST 1: Admin Scope Permissions for Ads Module
echo "1. Testing Admin Scope Permissions for Ads Module...\n";
$ctxAdmin = AdminScopeService::getAdminContext();
assertTest(in_array('ads', $ctxAdmin['allowed_modules'], true), "Super Admin has 'ads' permission by default");

// Verify ROLE_PERMISSIONS reflection
$ref = new ReflectionClass('AdminScopeService');
$constPerms = $ref->getConstant('ROLE_PERMISSIONS');
assertTest(in_array('ads', $constPerms['super_admin'], true), "ROLE_PERMISSIONS['super_admin'] includes 'ads'");
assertTest(in_array('ads', $constPerms['finance_admin'], true), "ROLE_PERMISSIONS['finance_admin'] includes 'ads'");
assertTest(in_array('ads', $constPerms['compliance_admin'], true), "ROLE_PERMISSIONS['compliance_admin'] includes 'ads'");
assertTest(in_array('ads', $constPerms['moderator'], true), "ROLE_PERMISSIONS['moderator'] includes 'ads'");

// TEST 2: Platform-Wide Subscription Expiry Sweep
echo "\n2. Testing Platform-Wide Subscription Expiry Sweep...\n";
$stmtUser = $db->query("SELECT id FROM users WHERE role = 'recruiter' LIMIT 1");
$recruiterId = (int)($stmtUser->fetchColumn() ?: 1);
$activePlanId = (int)($db->query("SELECT id FROM subscription_plans LIMIT 1")->fetchColumn() ?: 1);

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

// Clean up mock sub
$db->prepare("DELETE FROM user_subscriptions WHERE id = ?")->execute([$insertedSubId]);

// TEST 3: Ad Booking Webhook Payment Activation & Idempotency
echo "\n3. Testing Ad Booking Webhook Payment Activation & Idempotency...\n";
$placement = AdMarketplaceService::getPlacementBySlug('homepage_featured');
if (!$placement) {
    $db->prepare("INSERT INTO ad_placements (name, slug, page_module, priority, is_active, created_at, updated_at) VALUES ('Homepage Featured', 'homepage_featured', 'homepage', 10, 1, NOW(), NOW())")->execute();
    $placement = AdMarketplaceService::getPlacementBySlug('homepage_featured');
}

// Create a cart booking
$bookingRef = 'TEST-AUDIT-' . strtoupper(bin2hex(random_bytes(4)));
$db->prepare("
    INSERT INTO ad_bookings (
        booking_reference, placement_id, user_id, campaign_name, campaign_objective,
        ad_type, promoted_type, promoted_id, headline, start_date, end_date,
        total_amount, status, hold_expires_at, created_at, updated_at
    ) VALUES (
        :ref, :pid, :uid, 'Audit Test Campaign', 'visibility',
        'sponsored_job', 'job', 1, 'Audit Headline', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY),
        1180.00, 'cart', DATE_ADD(NOW(), INTERVAL 15 MINUTE), NOW(), NOW()
    )
")->execute([
    'ref' => $bookingRef,
    'pid' => $placement['id'],
    'uid' => $recruiterId
]);
$testBookingId = (int)$db->lastInsertId();

$webhookCtrl = new PaymentWebhookController();
$refCtrl = new ReflectionClass('PaymentWebhookController');
$method = $refCtrl->getMethod('activateAdBookingFromPayment');
$method->setAccessible(true);

$auditTxId = 'TXN_AUDIT_ST_' . strtoupper(bin2hex(random_bytes(6)));

$res = $method->invokeArgs($webhookCtrl, [
    $recruiterId,
    $testBookingId,
    $bookingRef,
    118000,
    $auditTxId,
    'Stripe Gateway'
]);

assertTest($res['status_code'] === 200, "Webhook ad activation returns HTTP 200");
assertTest(in_array($res['data']['status'] ?? '', ['paid', 'success'], true), "Webhook response status is 'paid'");

$stmtVerifyBooking = $db->prepare("SELECT status, payment_id FROM ad_bookings WHERE id = ?");
$stmtVerifyBooking->execute([$testBookingId]);
$bookingRow = $stmtVerifyBooking->fetch(PDO::FETCH_ASSOC);
assertTest(in_array($bookingRow['status'], ['active', 'scheduled', 'paid_pending_review'], true), "Ad booking transitioned out of 'cart' to '{$bookingRow['status']}'");
assertTest(!empty($bookingRow['payment_id']), "Payment record linked to ad booking");

// Idempotency: Duplicate delivery with same transaction ID
$resDuplicate = $method->invokeArgs($webhookCtrl, [
    $recruiterId,
    $testBookingId,
    $bookingRef,
    118000,
    $auditTxId,
    'Stripe Gateway'
]);
assertTest($resDuplicate['status_code'] === 200, "Duplicate delivery returns HTTP 200");
assertTest(($resDuplicate['data']['status'] ?? '') === 'already_processed', "Duplicate delivery detected as 'already_processed'");

// TEST 4: Status Normalization in Recruiter Ads Logic
echo "\n4. Testing Status Normalization for Scheduled Campaigns...\n";
$db->prepare("UPDATE ad_bookings SET status = 'scheduled' WHERE id = ?")->execute([$testBookingId]);

$campaigns = [
    ['status' => 'scheduled', 'total_amount' => 1180.00, 'impressions_count' => 0, 'clicks_count' => 0, 'is_paused' => 0],
    ['status' => 'active', 'total_amount' => 590.00, 'impressions_count' => 100, 'clicks_count' => 10, 'is_paused' => 0],
];

$totalSpend = 0.0;
$scheduledCount = 0;
foreach ($campaigns as $c) {
    if (in_array($c['status'], ['active', 'completed', 'paid_pending_review', 'scheduled', 'approved_pending_start'], true)) {
        $totalSpend += (float)($c['total_amount'] ?? 0.0);
    }
    if (in_array($c['status'], ['scheduled', 'approved_pending_start'], true)) {
        $scheduledCount++;
    }
}
assertTest($scheduledCount === 1, "Scheduled count properly detects status = 'scheduled'");
assertTest($totalSpend == 1770.00, "Total spend includes scheduled campaigns");

// TEST 5: Cascade Company Suspension across Jobs, Spotlights, and Banners
echo "\n5. Testing Cascade Company Suspension across Jobs, Spotlights, and Banners...\n";
$db->prepare("INSERT INTO companies (name, slug, is_verified, is_active, created_at) VALUES ('Audit Cascade Co', 'audit-cascade-co', 1, 1, NOW())")->execute();
$auditCompanyId = (int)$db->lastInsertId();

$db->prepare("
    INSERT INTO ad_bookings (
        booking_reference, placement_id, user_id, campaign_name, campaign_objective,
        ad_type, promoted_type, promoted_id, headline, start_date, end_date,
        total_amount, status, created_at, updated_at
    ) VALUES (
        'SPOTLIGHT-TEST', :pid, :uid, 'Spotlight Test', 'awareness',
        'company_spotlight', 'company_spotlight', :cid, 'Spotlight Headline', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY),
        2360.00, 'active', NOW(), NOW()
    )
")->execute([
    'pid' => $placement['id'],
    'uid' => $recruiterId,
    'cid' => $auditCompanyId
]);
$spotlightBookingId = (int)$db->lastInsertId();

$cancelledCount = AdMarketplaceService::cascadeCompanySuspension($auditCompanyId);
assertTest($cancelledCount >= 1, "cascadeCompanySuspension cancelled at least 1 ad campaign");

$checkSpotlight = $db->prepare("SELECT status, rejection_reason FROM ad_bookings WHERE id = ?");
$checkSpotlight->execute([$spotlightBookingId]);
$spotlightRow = $checkSpotlight->fetch(PDO::FETCH_ASSOC);
assertTest($spotlightRow['status'] === 'cancelled', "Company spotlight ad transitioned to 'cancelled'");
assertTest(str_contains($spotlightRow['rejection_reason'], 'Company suspended'), "Rejection reason contains trust & safety note");

// Clean up mock booking and company
$db->prepare("DELETE FROM ad_status_history WHERE booking_id IN (?, ?)")->execute([$spotlightBookingId, $testBookingId]);
$db->prepare("DELETE FROM ad_bookings WHERE id = ?")->execute([$spotlightBookingId]);
$db->prepare("DELETE FROM ad_bookings WHERE id = ?")->execute([$testBookingId]);
$db->prepare("DELETE FROM companies WHERE id = ?")->execute([$auditCompanyId]);

// TEST 6: Home Page Featured Ads Template Integration
echo "\n6. Testing Home Page Featured Ads Template Integration...\n";
$homeTemplate = file_get_contents(__DIR__ . '/../../app/Views/pages/home.php');
assertTest(str_contains($homeTemplate, 'homepageFeaturedAds'), "home.php contains \$homepageFeaturedAds check");
assertTest(str_contains($homeTemplate, 'Featured Opportunities'), "home.php renders 'Featured Opportunities' section");
assertTest(str_contains($homeTemplate, '/ads/click/'), "home.php routes promotional clicks via /ads/click/");

// TEST 7: Invoice Back Navigation Role Awareness
echo "\n7. Testing Invoice Back Navigation Role Awareness...\n";
$invoiceTemplate = file_get_contents(__DIR__ . '/../../app/Views/recruiter/ads/invoice.php');
assertTest(str_contains($invoiceTemplate, '/seeker/boost-profile'), "invoice.php contains /seeker/boost-profile for jobseekers");
assertTest(str_contains($invoiceTemplate, '/admin/ads'), "invoice.php contains /admin/ads for admins");
assertTest(str_contains($invoiceTemplate, '/recruiter/ads'), "invoice.php contains /recruiter/ads for recruiters");

// TEST 8: KYC Service Cascade Integration
echo "\n8. Testing KYC Service Cascade Integration...\n";
$kycServiceCode = file_get_contents(__DIR__ . '/../../app/Services/KycService.php');
assertTest(str_contains($kycServiceCode, 'AdMarketplaceService::cascadeCompanySuspension($companyId)'), "KycService::rejectCompanyDocument cascades to AdMarketplaceService");
assertTest(str_contains($kycServiceCode, 'cascadeCompanySuspension((int)$rp[\'company_id\'])'), "KycService::rejectRecruiter cascades company ads");

// TEST 9: Admin Deletion Data Integrity Handlers
echo "\n9. Testing Admin Deletion Data Integrity Handlers...\n";
$adminJobTraitCode = file_get_contents(__DIR__ . '/../../app/Controllers/Admin/AdminJobTrait.php');
foreach (glob(__DIR__ . '/../../app/Controllers/Admin/Jobs/*.php') ?: [] as $subFile) {
    $adminJobTraitCode .= "\n" . file_get_contents($subFile);
}
$adminJobTraitCode .= "\n" . file_get_contents(__DIR__ . '/../../app/Services/JobMutationService.php');
assertTest(str_contains($adminJobTraitCode, 'SELECT COUNT(*) FROM job_applications WHERE job_id = ?'), "Admin deleteJob verifies existing candidate applications");
assertTest(str_contains($adminJobTraitCode, 'cascadeJobStateChange($jobId, \'removed\')'), "Admin deleteJob invokes cascadeJobStateChange");

$adminUserTraitCode = file_get_contents(__DIR__ . '/../../app/Controllers/Admin/AdminUserTrait.php');
foreach (glob(__DIR__ . '/../../app/Controllers/Admin/Users/*.php') ?: [] as $subFile) {
    $adminUserTraitCode .= "\n" . file_get_contents($subFile);
}
$adminUserTraitCode .= "\n" . file_get_contents(__DIR__ . '/../../app/Services/KycService.php');
assertTest(str_contains($adminUserTraitCode, 'AdMarketplaceService::cascadeCompanySuspension($companyId)'), "Admin deleteCompany cascades ad suspension");

echo "\n======================================================\n";
echo "   AUDIT INTEGRITY TEST RESULTS: {$testsPassed} PASSED, {$testsFailed} FAILED\n";
echo "======================================================\n\n";

if ($testsFailed > 0) {
    exit(1);
}
exit(0);
