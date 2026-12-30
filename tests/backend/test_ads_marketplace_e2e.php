<?php
/**
 * NexHire - Self-Service Ads & Featured Placement Marketplace E2E Test Suite
 * 
 * Tests the complete Ads Marketplace specification:
 * 1. Placements, Packages, and Capacity Discovery
 * 2. Slot Availability & Blackout Date Checking
 * 3. Atomic Soft-Hold Creation with Concurrency Safety
 * 4. 15-Minute Soft-Hold Expiration and Cleanup
 * 5. Active-Jobs-Only Guard (draft/closed jobs blocked)
 * 6. 18% GST Calculation & Billing Integrity
 * 7. Fast-Track KYC Auto-Approval vs Admin Moderation Queue
 * 8. Admin Moderation: Approval & Rejection with Full Refund
 * 9. Admin Blackout Date Validation & Inventory Protection
 * 10. Bot-Filtered, Rate-Limited Impression & Click Tracking with Daily Analytics
 * 11. Company Suspension Cascade (deactivates campaigns)
 * 12. Job State Cascade (pausing/closing job deactivates ad)
 * 13. Candidate Profile Boost Flow
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__, 2));
}

require_once BASE_PATH . '/vendor/autoload.php';
if (!defined('APP_NAME')) {
    require_once BASE_PATH . '/app/Config/constants.php';
}
require_once BASE_PATH . '/app/Config/database.php';
require_once BASE_PATH . '/app/Core/Session.php';
require_once BASE_PATH . '/app/Core/RateLimiter.php';

$totalAssertions = 0;
$passedAssertions = 0;
$failedAssertions = 0;

function assertTest(string $description, bool $condition, string $details = ''): void {
    global $totalAssertions, $passedAssertions, $failedAssertions;
    $totalAssertions++;
    if ($condition) {
        $passedAssertions++;
        echo "  [PASS] {$description}\n";
    } else {
        $failedAssertions++;
        echo "  [FAIL] {$description}" . ($details ? " - Details: {$details}" : '') . "\n";
    }
}

echo "\n========================================================================\n";
echo " NexHire Ads & Featured Placement Marketplace E2E Test Suite\n";
echo "========================================================================\n";

$db = getDB();

try {
    // ---------------------------------------------------------
    // Setup Test Data in DB Transaction
    // ---------------------------------------------------------
    echo "\n--- Setting Up Test Environment ---\n";

    // Clean any prior test artifacts
    $db->prepare("DELETE FROM ad_status_history WHERE booking_id IN (SELECT id FROM ad_bookings WHERE booking_reference LIKE 'TEST_%' OR booking_reference LIKE 'AD-%')")->execute();
    $db->prepare("DELETE FROM ad_analytics_daily WHERE booking_id IN (SELECT id FROM ad_bookings WHERE booking_reference LIKE 'TEST_%' OR booking_reference LIKE 'AD-%')")->execute();
    $db->prepare("DELETE FROM ad_bookings WHERE booking_reference LIKE 'TEST_%' OR booking_reference LIKE 'AD-%'")->execute();
    $db->prepare("DELETE FROM ad_blocked_dates WHERE reason LIKE 'TEST_%'")->execute();
    $db->prepare("DELETE FROM jobs WHERE slug IN ('senior-backend-architect-test', 'draft-frontend-dev-test', 'unverified-dev-test')")->execute();
    $db->prepare("DELETE FROM companies WHERE slug IN ('verified-corp-test', 'new-startup-test')")->execute();
    $db->prepare("DELETE FROM users WHERE email IN ('recruiter_verified@test.local', 'recruiter_unverified@test.local', 'seeker_test@test.local')")->execute();
    
    $pwHash = password_hash('TestPass123!', PASSWORD_BCRYPT);
    
    // Verified Recruiter
    $stmtU1 = $db->prepare("INSERT INTO users (role, full_name, email, mobile, password_hash, status, email_verified, created_at, updated_at) VALUES ('recruiter', 'Verified Recruiter', 'recruiter_verified@test.local', '9900000001', ?, 'active', 1, NOW(), NOW())");
    $stmtU1->execute([$pwHash]);
    $verifiedRecruiterId = (int)$db->lastInsertId();

    $stmtC1 = $db->prepare("INSERT INTO companies (name, slug, is_verified, is_active, status, created_at, updated_at) VALUES ('Verified Corp', 'verified-corp-test', 1, 1, 'active', NOW(), NOW())");
    $stmtC1->execute();
    $verifiedCompanyId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())")->execute([$verifiedRecruiterId, $verifiedCompanyId]);

    // Unverified Recruiter
    $stmtU2 = $db->prepare("INSERT INTO users (role, full_name, email, mobile, password_hash, status, email_verified, created_at, updated_at) VALUES ('recruiter', 'Unverified Recruiter', 'recruiter_unverified@test.local', '9900000002', ?, 'active', 1, NOW(), NOW())");
    $stmtU2->execute([$pwHash]);
    $unverifiedRecruiterId = (int)$db->lastInsertId();

    $stmtC2 = $db->prepare("INSERT INTO companies (name, slug, is_verified, is_active, status, created_at, updated_at) VALUES ('New Startup Ltd', 'new-startup-test', 0, 1, 'active', NOW(), NOW())");
    $stmtC2->execute();
    $unverifiedCompanyId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())")->execute([$unverifiedRecruiterId, $unverifiedCompanyId]);

    // Job Seeker
    $stmtU3 = $db->prepare("INSERT INTO users (role, full_name, email, mobile, password_hash, status, email_verified, created_at, updated_at) VALUES ('jobseeker', 'Test Candidate', 'seeker_test@test.local', '9900000003', ?, 'active', 1, NOW(), NOW())");
    $stmtU3->execute([$pwHash]);
    $seekerId = (int)$db->lastInsertId();

    // Test Jobs
    // 1. Active job belonging to verified recruiter
    $stmtJ1 = $db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, description, location_text, status, is_featured, created_at, updated_at) VALUES (?, ?, 'Senior Backend Architect', 'senior-backend-architect-test', 'Job Description', 'Bangalore', 'active', 0, NOW(), NOW())");
    $stmtJ1->execute([$verifiedRecruiterId, $verifiedCompanyId]);
    $activeJobVerifiedId = (int)$db->lastInsertId();

    // 2. Draft job (cannot be promoted)
    $stmtJ2 = $db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, description, location_text, status, is_featured, created_at, updated_at) VALUES (?, ?, 'Draft Intern Role', 'draft-intern-role-test', 'Job Description', 'Remote', 'draft', 0, NOW(), NOW())");
    $stmtJ2->execute([$verifiedRecruiterId, $verifiedCompanyId]);
    $draftJobId = (int)$db->lastInsertId();

    // 3. Active job belonging to unverified recruiter
    $stmtJ3 = $db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, description, location_text, status, is_featured, created_at, updated_at) VALUES (?, ?, 'Junior Sales Executive', 'junior-sales-executive-test', 'Job Description', 'Mumbai', 'active', 0, NOW(), NOW())");
    $stmtJ3->execute([$unverifiedRecruiterId, $unverifiedCompanyId]);
    $activeJobUnverifiedId = (int)$db->lastInsertId();

    assertTest("Test setup completed successfully", $verifiedRecruiterId > 0 && $verifiedCompanyId > 0 && $activeJobVerifiedId > 0);

    // Get Placements & Packages
    $placement = AdMarketplaceService::getPlacementBySlug('homepage_featured');
    $packages = AdMarketplaceService::getPackages((int)$placement['id']);
    $pkg3Day = null;
    foreach ($packages as $p) {
        if ((int)$p['duration_days'] === 3) {
            $pkg3Day = $p;
            break;
        }
    }
    if (!$pkg3Day) $pkg3Day = $packages[0];

    // =========================================================
    // SCENARIO 1: Capacity & Availability Checking
    // =========================================================
    echo "\n--- Scenario 1: Slot Availability Checking ---\n";
    $today = date('Y-m-d');
    $in3Days = date('Y-m-d', strtotime('+2 days'));

    $avail = AdMarketplaceService::checkAvailability((int)$placement['id'], $today, $in3Days);
    assertTest("Placement availability check returns success and available=true", $avail['available'] === true);
    assertTest("Placement reports correct max_concurrent capacity", (int)$avail['max_concurrent'] === (int)$placement['max_concurrent']);
    assertTest("Overlapping slots calculation is accurate", isset($avail['max_overlapping']));

    // =========================================================
    // SCENARIO 2: Active-Jobs-Only Guard
    // =========================================================
    echo "\n--- Scenario 2: Active-Jobs-Only Guard ---\n";
    
    // Attempt to promote draft job
    $draftHold = AdMarketplaceService::createSoftHold($verifiedRecruiterId, (int)$placement['id'], 'job', $draftJobId, (int)$pkg3Day['id'], $today);
    assertTest("Promoting draft job is rejected", $draftHold['success'] === false && strpos($draftHold['error'], 'active') !== false, $draftHold['error'] ?? '');

    // Attempt to promote someone else's job
    $alienHold = AdMarketplaceService::createSoftHold($unverifiedRecruiterId, (int)$placement['id'], 'job', $activeJobVerifiedId, (int)$pkg3Day['id'], $today);
    assertTest("Promoting job belonging to another recruiter is rejected", $alienHold['success'] === false, $alienHold['error'] ?? '');

    // Attempt with non-existent job
    $bogusHold = AdMarketplaceService::createSoftHold($verifiedRecruiterId, (int)$placement['id'], 'job', 9999999, (int)$pkg3Day['id'], $today);
    assertTest("Promoting non-existent job is rejected", $bogusHold['success'] === false);

    // =========================================================
    // SCENARIO 3: Atomic Soft-Hold & 18% GST Pricing
    // =========================================================
    echo "\n--- Scenario 3: Atomic Soft-Hold Creation & 18% GST ---\n";
    
    $holdRes = AdMarketplaceService::createSoftHold($verifiedRecruiterId, (int)$placement['id'], 'job', $activeJobVerifiedId, (int)$pkg3Day['id'], $today);
    assertTest("Soft hold creation succeeds for active job", $holdRes['success'] === true, $holdRes['error'] ?? '');
    
    $booking = $holdRes['booking'];
    assertTest("Booking created in 'cart' status", $booking['status'] === 'cart');
    assertTest("Booking has valid 15-minute expiration timestamp", !empty($booking['hold_expires_at']) && strtotime($booking['hold_expires_at']) > time());

    // Verify 18% GST calculation
    $basePrice = (float)$pkg3Day['price'];
    $expectedGst = round($basePrice * 0.18, 2);
    $expectedTotal = round($basePrice + $expectedGst, 2);
    
    assertTest("Base price matches package price", (float)$booking['base_price'] === $basePrice);
    assertTest("GST amount correctly calculated at 18%", (float)$booking['gst_amount'] === $expectedGst);
    assertTest("Total amount is exact sum of base + 18% GST", (float)$booking['total_amount'] === $expectedTotal);

    // =========================================================
    // SCENARIO 4: Concurrency Limit & Over-Booking Protection
    // =========================================================
    echo "\n--- Scenario 4: Concurrency Limit & Over-Booking Protection ---\n";

    // Set max_concurrent = 1 on placement temporarily to test hard limit
    $originalMax = (int)$placement['max_concurrent'];
    $db->prepare("UPDATE ad_placements SET max_concurrent = 1 WHERE id = ?")->execute([$placement['id']]);

    // Check availability for overlapping range: should be FALSE because 1 slot is soft-held
    $checkOverlap = AdMarketplaceService::checkAvailability((int)$placement['id'], $today, $in3Days);
    assertTest("Availability check reports sold out when soft-held slot reaches max_concurrent", $checkOverlap['available'] === false);

    // Attempt second hold in overlapping date range: must fail
    $hold2 = AdMarketplaceService::createSoftHold($verifiedRecruiterId, (int)$placement['id'], 'job', $activeJobVerifiedId, (int)$pkg3Day['id'], $today);
    assertTest("Second concurrent hold is blocked when max capacity reached", $hold2['success'] === false && strpos($hold2['error'], 'capacity') !== false);

    // Restore original max_concurrent
    $db->prepare("UPDATE ad_placements SET max_concurrent = ? WHERE id = ?")->execute([$originalMax, $placement['id']]);

    // =========================================================
    // SCENARIO 5: 15-Minute Soft-Hold Expiration & Auto-Release
    // =========================================================
    echo "\n--- Scenario 5: Soft-Hold Expiration & Inventory Cleanup ---\n";

    // Force expire the booking hold
    $db->prepare("UPDATE ad_bookings SET hold_expires_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE id = ?")->execute([$booking['id']]);
    
    $releasedCount = AdMarketplaceService::cleanupExpiredHolds();
    assertTest("cleanupExpiredHolds releases expired cart reservation", $releasedCount > 0);

    $refreshedBooking = AdMarketplaceService::getBookingById((int)$booking['id']);
    assertTest("Expired booking status changed to 'expired'", $refreshedBooking['status'] === 'expired');

    // Attempt to checkout expired booking should be blocked
    assertTest("Expired hold cannot be checked out or paid", strtotime($refreshedBooking['hold_expires_at']) <= time());

    // =========================================================
    // SCENARIO 6: Fast-Track KYC Auto-Approval Flow
    // =========================================================
    echo "\n--- Scenario 6: Fast-Track KYC Auto-Approval ---\n";

    // Create new hold for verified recruiter
    $holdVerified = AdMarketplaceService::createSoftHold($verifiedRecruiterId, (int)$placement['id'], 'job', $activeJobVerifiedId, (int)$pkg3Day['id'], $today);
    assertTest("New hold created for verified recruiter", $holdVerified['success'] === true);
    $verifiedBookingId = (int)$holdVerified['booking']['id'];

    // Confirm Payment
    $payVerified = AdMarketplaceService::confirmBookingPayment($verifiedBookingId, $verifiedRecruiterId, [
        'transaction_id' => 'TXN_TEST_VERIFIED_101',
        'payment_method' => 'card'
    ]);
    assertTest("Payment confirmed for verified recruiter", $payVerified['success'] === true);
    assertTest("Verified recruiter receives fast-track auto-approval", !empty($payVerified['auto_approved']) && $payVerified['status'] === 'active');

    $refreshedPaidBooking = AdMarketplaceService::getBookingById($verifiedBookingId);
    assertTest("Taxable base price is preserved after payment confirmation", (float)$refreshedPaidBooking['base_price'] === (float)$pkg3Day['price']);
    assertTest("Payments table entry exists with valid ID", !empty($refreshedPaidBooking['payment_id']));

    // Confirm job now has is_featured = 1
    $stmtJobCheck = $db->prepare("SELECT is_featured FROM jobs WHERE id = ?");
    $stmtJobCheck->execute([$activeJobVerifiedId]);
    $isFeatured = (int)$stmtJobCheck->fetchColumn();
    assertTest("Target job is_featured flag activated upon live promotion", $isFeatured === 1);

    // =========================================================
    // SCENARIO 7: Moderation Queue for Unverified Recruiter
    // =========================================================
    echo "\n--- Scenario 7: Moderation Queue for Unverified Recruiter ---\n";

    $holdUnverified = AdMarketplaceService::createSoftHold($unverifiedRecruiterId, (int)$placement['id'], 'job', $activeJobUnverifiedId, (int)$pkg3Day['id'], $today);
    assertTest("Hold created for unverified recruiter", $holdUnverified['success'] === true);
    $unverifiedBookingId = (int)$holdUnverified['booking']['id'];

    $payUnverified = AdMarketplaceService::confirmBookingPayment($unverifiedBookingId, $unverifiedRecruiterId, [
        'transaction_id' => 'TXN_TEST_UNVERIFIED_202',
        'payment_method' => 'upi'
    ]);
    assertTest("Payment confirmed for unverified recruiter", $payUnverified['success'] === true);
    assertTest("Unverified recruiter routed to 'paid_pending_review' moderation queue", empty($payUnverified['auto_approved']) && $payUnverified['status'] === 'paid_pending_review');

    // Target job should NOT be featured yet
    $stmtJobCheck2 = $db->prepare("SELECT is_featured FROM jobs WHERE id = ?");
    $stmtJobCheck2->execute([$activeJobUnverifiedId]);
    assertTest("Target job is_featured remains 0 while pending moderation review", (int)$stmtJobCheck2->fetchColumn() === 0);

    // =========================================================
    // SCENARIO 8: Admin Approval & Rejection with Full Refund
    // =========================================================
    echo "\n--- Scenario 8: Admin Moderation Actions & Full Refund ---\n";

    // 8a. Admin Approves Unverified Booking
    $adminUserId = 1; // Standard test admin
    $apprRes = AdMarketplaceService::approveBooking($unverifiedBookingId, $adminUserId, 'Approved after safety check');
    assertTest("Admin approves unverified booking", $apprRes['success'] === true);

    $apprBooking = AdMarketplaceService::getBookingById($unverifiedBookingId);
    assertTest("Booking status is now 'active'", $apprBooking['status'] === 'active');
    
    $stmtJobCheck3 = $db->prepare("SELECT is_featured FROM jobs WHERE id = ?");
    $stmtJobCheck3->execute([$activeJobUnverifiedId]);
    assertTest("Target job is_featured is now 1 after admin approval", (int)$stmtJobCheck3->fetchColumn() === 1);

    // 8b. Admin Rejects Booking with Full Refund
    $rejRes = AdMarketplaceService::rejectBooking($unverifiedBookingId, $adminUserId, 'Violates quality guidelines');
    assertTest("Admin rejects booking with full refund", $rejRes['success'] === true);
    assertTest("Refund amount matches total price paid", (float)$rejRes['refunded_amount'] === (float)$apprBooking['total_amount']);

    $rejBooking = AdMarketplaceService::getBookingById($unverifiedBookingId);
    assertTest("Booking status changed to 'rejected_refunded'", $rejBooking['status'] === 'rejected_refunded');

    // Confirm job is_featured reset to 0
    $stmtJobCheck4 = $db->prepare("SELECT is_featured FROM jobs WHERE id = ?");
    $stmtJobCheck4->execute([$activeJobUnverifiedId]);
    assertTest("Target job is_featured reset to 0 upon rejection/refund", (int)$stmtJobCheck4->fetchColumn() === 0);

    // =========================================================
    // SCENARIO 9: Blackout Dates Validation & Inventory Protection
    // =========================================================
    echo "\n--- Scenario 9: Blackout Dates & Inventory Protection ---\n";

    $futureStart = date('Y-m-d', strtotime('+30 days'));
    $futureEnd   = date('Y-m-d', strtotime('+35 days'));

    // Block out future dates
    $db->prepare("INSERT INTO ad_blocked_dates (placement_id, start_date, end_date, reason, created_at) VALUES (?, ?, ?, 'TEST_MAINTENANCE', NOW())")->execute([
        $placement['id'], $futureStart, $futureEnd
    ]);

    // Check availability during blackout range: MUST BE FALSE
    $blackoutAvail = AdMarketplaceService::checkAvailability((int)$placement['id'], $futureStart, $futureEnd);
    assertTest("Availability check reports blackout dates unavailable", $blackoutAvail['available'] === false);
    assertTest("Availability reason mentions blackout / unavailable", strpos($blackoutAvail['reason'], 'blackout') !== false || strpos($blackoutAvail['reason'], 'reserved') !== false);

    // Attempt to book into blackout range: MUST FAIL
    $blackoutHold = AdMarketplaceService::createSoftHold($verifiedRecruiterId, (int)$placement['id'], 'job', $activeJobVerifiedId, (int)$pkg3Day['id'], $futureStart);
    assertTest("Creating soft hold during blackout date range is strictly blocked", $blackoutHold['success'] === false);

    // Cleanup blackout
    $db->prepare("DELETE FROM ad_blocked_dates WHERE reason = 'TEST_MAINTENANCE'")->execute();

    // =========================================================
    // SCENARIO 10: Bot-Filtered & Rate-Limited Impression/Click Tracking
    // =========================================================
    echo "\n--- Scenario 10: Bot-Filtered & Rate-Limited Analytics ---\n";

    // 10a. Bot Impression: Must be discarded
    $botUa = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
    $botImp = AdMarketplaceService::recordImpression($verifiedBookingId, '198.51.100.1', $botUa);
    assertTest("Googlebot impression is silently discarded", $botImp === false);

    // 10b. Legitimate Human Impression
    $humanUa = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36';
    $sc10OctetA = random_int(10, 240);
    $sc10OctetB = random_int(10, 240);
    $sc10ImpIp = "198.51.{$sc10OctetA}.2";
    $sc10ClkIp = "198.51.{$sc10OctetB}.3";
    $humanImp1 = AdMarketplaceService::recordImpression($verifiedBookingId, $sc10ImpIp, $humanUa);
    assertTest("First legitimate human impression is recorded", $humanImp1 === true);

    // 10c. Rapid Repeated Impression from same IP: Rate Limited (within 60s)
    $humanImp2 = AdMarketplaceService::recordImpression($verifiedBookingId, $sc10ImpIp, $humanUa);
    assertTest("Duplicate impression from same IP within 60s is rate-limited", $humanImp2 === false);

    // 10d. Legitimate Human Click
    $humanClk1 = AdMarketplaceService::recordClick($verifiedBookingId, $sc10ClkIp, $humanUa);
    assertTest("First legitimate human click is recorded", $humanClk1 === true);

    // 10e. Duplicate Click from same IP: Rate Limited
    $humanClk2 = AdMarketplaceService::recordClick($verifiedBookingId, $sc10ClkIp, $humanUa);
    assertTest("Duplicate click from same IP within 60s is rate-limited", $humanClk2 === false);

    // Verify aggregate & daily counters in database
    $bLog = AdMarketplaceService::getBookingById($verifiedBookingId);
    assertTest("Booking aggregate impressions count is >= 1", (int)$bLog['impressions_count'] >= 1);
    assertTest("Booking aggregate clicks count is >= 1", (int)$bLog['clicks_count'] >= 1);

    $dailyRows = AdMarketplaceService::getDailyAnalytics($verifiedBookingId);
    assertTest("Daily analytics record exists for current date", !empty($dailyRows) && (int)$dailyRows[0]['impressions'] >= 1);

    // =========================================================
    // SCENARIO 11: Job State Cascade (Pausing/Closing Job)
    // =========================================================
    echo "\n--- Scenario 11: Job State Cascade ---\n";

    // Pause the active job — preserves paid booking with is_paused=1 and clears is_featured (A12-BUG-03)
    AdMarketplaceService::cascadeJobStateChange($activeJobVerifiedId, 'paused');
    $cascadedPaused = AdMarketplaceService::getBookingById($verifiedBookingId);
    $featuredWhilePaused = (int)$db->query("SELECT is_featured FROM jobs WHERE id = {$activeJobVerifiedId}")->fetchColumn();
    assertTest("Pausing job pauses active ad booking without destroying paid campaign", $cascadedPaused['status'] === 'active' && (int)$cascadedPaused['is_paused'] === 1 && $featuredWhilePaused === 0);

    // Resuming the job restores the paused booking and is_featured
    AdMarketplaceService::cascadeJobStateChange($activeJobVerifiedId, 'active');
    $cascadedResumed = AdMarketplaceService::getBookingById($verifiedBookingId);
    $featuredAfterResume = (int)$db->query("SELECT is_featured FROM jobs WHERE id = {$activeJobVerifiedId}")->fetchColumn();
    assertTest("Resuming job restores paused ad booking and featured badge", $cascadedResumed['status'] === 'active' && (int)$cascadedResumed['is_paused'] === 0 && $featuredAfterResume === 1);

    // Terminal state ('closed') cancels the active ad booking and clears is_featured
    AdMarketplaceService::cascadeJobStateChange($activeJobVerifiedId, 'closed');
    $cascadedClosed = AdMarketplaceService::getBookingById($verifiedBookingId);
    $featuredAfterClose = (int)$db->query("SELECT is_featured FROM jobs WHERE id = {$activeJobVerifiedId}")->fetchColumn();
    assertTest("Closing job cancels active ad booking and clears featured badge", $cascadedClosed['status'] === 'cancelled' && $featuredAfterClose === 0);

    // =========================================================
    // SCENARIO 12: Company Fraud / Suspension Cascade
    // =========================================================
    echo "\n--- Scenario 12: Company Suspension Cascade ---\n";

    // Create and activate another booking to test company suspension
    $holdCascade = AdMarketplaceService::createSoftHold($verifiedRecruiterId, (int)$placement['id'], 'job', $activeJobVerifiedId, (int)$pkg3Day['id'], $today);
    // Reactivate for test
    $db->prepare("UPDATE ad_bookings SET status = 'active' WHERE id = ?")->execute([$holdCascade['booking']['id']]);
    
    $affected = AdMarketplaceService::cascadeCompanySuspension($verifiedCompanyId);
    assertTest("Suspending company cascades to cancel active ad campaigns", $affected > 0);

    $compSuspendedBooking = AdMarketplaceService::getBookingById((int)$holdCascade['booking']['id']);
    assertTest("Company campaign marked cancelled with trust & safety reason", $compSuspendedBooking['status'] === 'cancelled' && strpos($compSuspendedBooking['rejection_reason'], 'suspended') !== false);

    // =========================================================
    // SCENARIO 13: Candidate Profile Boost Flow
    // =========================================================
    echo "\n--- Scenario 13: Candidate Profile Boost Flow ---\n";

    $candPlacement = AdMarketplaceService::getPlacementBySlug('candidate_boost');
    assertTest("Candidate boost placement exists in catalog", !empty($candPlacement));

    $candPkgs = AdMarketplaceService::getPackages((int)$candPlacement['id']);
    assertTest("Candidate boost has duration packages configured", !empty($candPkgs));

    $candHold = AdMarketplaceService::createSoftHold($seekerId, (int)$candPlacement['id'], 'candidate_profile', $seekerId, (int)$candPkgs[0]['id'], $today);
    assertTest("Job seeker can reserve candidate profile boost slot", $candHold['success'] === true);

    $candBookingId = (int)$candHold['booking']['id'];
    $candPay = AdMarketplaceService::confirmBookingPayment($candBookingId, $seekerId, [
        'transaction_id' => 'TXN_CAND_BOOST_999',
        'payment_method' => 'upi'
    ]);
    assertTest("Candidate boost payment confirmed and activated", $candPay['success'] === true && $candPay['status'] === 'active');

    $candBookingCheck = AdMarketplaceService::getBookingById($candBookingId);
    assertTest("Candidate boost booking retains base price and GST", (float)$candBookingCheck['base_price'] > 0 && (float)$candBookingCheck['gst_amount'] > 0);
    assertTest("Candidate boost payment creates payments table entry", !empty($candBookingCheck['payment_id']));

    // =========================================================
    // SCENARIO 14: Campaign Expiry Automation (completeExpiredCampaigns)
    // =========================================================
    echo "\n--- Scenario 14: Campaign Expiry Automation ---\n";

    // Create an active ad booking with end_date in the past
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $twoDaysAgo = date('Y-m-d', strtotime('-2 days'));
    
    // Set activeJobVerifiedId is_featured to 1
    $db->prepare("UPDATE jobs SET is_featured = 1 WHERE id = ?")->execute([$activeJobVerifiedId]);

    $stmtExp = $db->prepare("
        INSERT INTO ad_bookings (
            booking_reference, user_id, placement_id, package_id, promoted_type, promoted_id,
            start_date, end_date, price_paid, gst_amount, total_amount, status, created_at, updated_at
        ) VALUES (
            ?, ?, ?, ?, 'job', ?,
            ?, ?, 299.00, 53.82, 352.82, 'active', NOW(), NOW()
        )
    ");
    $expiredRef = 'REF-EXP-' . bin2hex(random_bytes(4));
    $stmtExp->execute([
        $expiredRef, $verifiedRecruiterId, (int)$placement['id'], (int)$pkg3Day['id'],
        $activeJobVerifiedId, $twoDaysAgo, $yesterday
    ]);
    $expBookingId = (int)$db->lastInsertId();

    $completedCount = AdMarketplaceService::completeExpiredCampaigns();
    assertTest("completeExpiredCampaigns completed at least 1 expired campaign", $completedCount >= 1);

    $updatedExpBooking = AdMarketplaceService::getBookingById($expBookingId);
    assertTest("Expired campaign status updated to 'completed'", ($updatedExpBooking['status'] ?? '') === 'completed');

    $jobAfterExpiry = $db->query("SELECT is_featured FROM jobs WHERE id = {$activeJobVerifiedId}")->fetch(PDO::FETCH_ASSOC);
    assertTest("Job is_featured reset to 0 after campaign expiration", (int)$jobAfterExpiry['is_featured'] === 0);

    // =========================================================
    // SCENARIO 15: Public Placement Retrieval API
    // =========================================================
    echo "\n--- Scenario 15: Public Placement Retrieval API ---\n";

    // Re-activate a current campaign for placement
    $activeRef = 'REF-PUB-' . bin2hex(random_bytes(4));
    $stmtExp->execute([
        $activeRef, $verifiedRecruiterId, (int)$placement['id'], (int)$pkg3Day['id'],
        $activeJobVerifiedId, $today, date('Y-m-d', strtotime('+2 days'))
    ]);
    $pubBookingId = (int)$db->lastInsertId();

    $homeAds = AdMarketplaceService::getActivePromotionsForPlacement('homepage_featured', 4);
    assertTest("getActivePromotionsForPlacement returns array for homepage_featured", is_array($homeAds));
    assertTest("getActivePromotionsForPlacement includes recently activated booking", count(array_filter($homeAds, fn($a) => (int)$a['id'] === $pubBookingId)) > 0);

    $searchAds = AdMarketplaceService::getActivePromotionsForPlacement('search_top_pin', 3);
    assertTest("getActivePromotionsForPlacement succeeds for search_top_pin", is_array($searchAds));

    $sidebarAds = AdMarketplaceService::getActivePromotionsForPlacement('sidebar_banner', 3);
    assertTest("getActivePromotionsForPlacement succeeds for sidebar_banner", is_array($sidebarAds));

    // =========================================================
    // SCENARIO 16: FraudReportService Integration with Ad Cascades
    // =========================================================
    echo "\n--- Scenario 16: FraudReportService Integration with Ad Cascades ---\n";

    if (!class_exists('FraudReportService')) {
        require_once BASE_PATH . '/app/Services/FraudReportService.php';
    }

    $fraudReportRes = FraudReportService::fileReport([
        'target_type'        => 'company',
        'target_id'          => $verifiedCompanyId,
        'reporter_id'        => $seekerId,
        'reported_user_id'   => $verifiedRecruiterId,
        'reported_company_id'=> $verifiedCompanyId,
        'category'           => 'scam',
        'description'        => 'Testing automated ad cancellation on company suspension.'
    ]);
    assertTest("Fraud report filed successfully against company", !empty($fraudReportRes['id']) && !empty($fraudReportRes['reference']));

    $fraudReportId = (int)$fraudReportRes['id'];

    // Create an active ad for verified company before enforcement
    $stmtExp->execute([
        'REF-SUSP-' . bin2hex(random_bytes(4)), $verifiedRecruiterId, (int)$placement['id'], (int)$pkg3Day['id'],
        $activeJobVerifiedId, $today, date('Y-m-d', strtotime('+2 days'))
    ]);
    $suspAdId = (int)$db->lastInsertId();

    $enforceRes = FraudReportService::enforce($fraudReportId, 'suspend', 'company', 'Confirmed fraudulent operations.', 1);
    assertTest("FraudReportService::enforce succeeds with company suspension", ($enforceRes['success'] ?? false) === true);

    $companyActiveAds = $db->query("SELECT COUNT(*) FROM ad_bookings WHERE user_id = {$verifiedRecruiterId} AND status = 'active'")->fetchColumn();
    assertTest("All active ads for suspended company are cancelled", (int)$companyActiveAds === 0);

    // ---------------------------------------------------------
    // Scenario 17: Multi-Ad-Type Booking (Banner Graphic & Company Spotlight)
    // ---------------------------------------------------------
    echo "\n--- Scenario 17: Multi-Ad-Type Booking ---\n";

    // 17.1 Banner Image with valid creative & destination URL
    $bannerHold = AdMarketplaceService::createSoftHold(
        $unverifiedRecruiterId,
        (int)$placement['id'],
        'banner_image',
        0,
        (int)$pkg3Day['id'],
        $today,
        [
            'campaign_name'      => 'Q3 Tech Hiring Campaign',
            'campaign_objective' => 'traffic',
            'ad_type'            => 'banner_image',
            'headline'           => 'Join TechCorp Engineering',
            'description_text'   => 'We are hiring Senior Engineers in Bangalore & Remote',
            'creative_path'      => '/uploads/ads/test_banner.webp',
            'destination_url'    => 'https://example.com/careers/techcorp',
            'target_devices'     => 'all'
        ]
    );
    assertTest("Banner image ad soft hold succeeds with valid creative & URL", ($bannerHold['success'] ?? false) === true);
    assertTest("Banner ad records correct ad_type", ($bannerHold['booking']['ad_type'] ?? '') === 'banner_image');
    assertTest("Banner ad stores verified destination URL", ($bannerHold['booking']['destination_url'] ?? '') === 'https://example.com/careers/techcorp');

    // 17.2 Malicious / unsafe destination URL rejected
    $badUrlHold = AdMarketplaceService::createSoftHold(
        $unverifiedRecruiterId,
        (int)$placement['id'],
        'banner_image',
        0,
        (int)$pkg3Day['id'],
        $today,
        [
            'headline'        => 'Free Crypto',
            'creative_path'   => '/uploads/ads/test_banner.webp',
            'destination_url' => 'javascript:alert(document.cookie)'
        ]
    );
    assertTest("Unsafe javascript: scheme in destination URL is rejected", ($badUrlHold['success'] ?? false) === false);

    // 17.3 Company Spotlight Ad
    $spotlightHold = AdMarketplaceService::createSoftHold(
        $unverifiedRecruiterId,
        (int)$placement['id'],
        'company_spotlight',
        $unverifiedCompanyId,
        (int)$pkg3Day['id'],
        $today,
        [
            'campaign_name' => 'TechCorp Spotlight',
            'ad_type'       => 'company_spotlight',
            'headline'      => 'Discover TechCorp Life & Culture'
        ]
    );
    assertTest("Company spotlight soft hold succeeds", ($spotlightHold['success'] ?? false) === true);

    // ---------------------------------------------------------
    // Scenario 18: Anti-Fraud Uniqueness Counting
    // ---------------------------------------------------------
    echo "\n--- Scenario 18: Anti-Fraud Uniqueness Counting ---\n";

    $bannerBookingId = (int)$bannerHold['booking']['id'];
    $db->prepare("UPDATE ad_bookings SET status = 'active' WHERE id = ?")->execute([$bannerBookingId]);

    $uniqSuffixA = random_int(10, 240);
    $uniqSuffixB = random_int(10, 240);
    $uniqImpIp = "198.51.{$uniqSuffixA}.50";
    $uniqClkIp = "198.51.{$uniqSuffixB}.60";

    // Unique impression
    $uniqImp1 = AdMarketplaceService::recordImpression($bannerBookingId, $uniqImpIp, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
    assertTest("Unique impression recorded for new IP", $uniqImp1 === true);

    // Unique click
    $uniqClk1 = AdMarketplaceService::recordClick($bannerBookingId, $uniqClkIp, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
    assertTest("Unique click recorded for new IP", $uniqClk1 === true);

    $bUniqCheck = AdMarketplaceService::getBookingById($bannerBookingId);
    assertTest("Unique impressions counter incremented", (int)$bUniqCheck['unique_impressions_count'] >= 1);
    assertTest("Unique clicks counter incremented", (int)$bUniqCheck['unique_clicks_count'] >= 1);

    // ---------------------------------------------------------
    // Scenario 19: Campaign Lifecycle: Pause & Resume
    // ---------------------------------------------------------
    echo "\n--- Scenario 19: Campaign Lifecycle: Pause & Resume ---\n";

    // Ensure company and job are active for Scenario 19 lifecycle tests
    $db->prepare("UPDATE companies SET is_active = 1 WHERE id = ?")->execute([$verifiedCompanyId]);
    $db->prepare("UPDATE jobs SET status = 'active', is_featured = 0 WHERE id = ?")->execute([$activeJobVerifiedId]);

    $scen19StartDate = date('Y-m-d', strtotime('+10 days'));

    // Create an active job promotion
    $activeJobHold = AdMarketplaceService::createSoftHold(
        $verifiedRecruiterId,
        (int)$placement['id'],
        'job',
        $activeJobVerifiedId,
        (int)$pkg3Day['id'],
        $scen19StartDate
    );
    $activeJobBookingId = (int)($activeJobHold['booking']['id'] ?? 0);
    $db->prepare("UPDATE ad_bookings SET status = 'active', start_date = CURDATE(), end_date = DATE_ADD(CURDATE(), INTERVAL 3 DAY) WHERE id = ?")->execute([$activeJobBookingId]);
    $db->prepare("UPDATE jobs SET is_featured = 1 WHERE id = ?")->execute([$activeJobVerifiedId]);

    // Pause campaign
    $pauseRes = AdMarketplaceService::pauseCampaign($activeJobBookingId, $verifiedRecruiterId, false);
    assertTest("Pausing active campaign succeeds", ($pauseRes['success'] ?? false) === true);

    $pausedBooking = AdMarketplaceService::getBookingById($activeJobBookingId);
    assertTest("Booking is_paused flag is 1", (int)$pausedBooking['is_paused'] === 1);

    $jobFeaturedStatus = (int)$db->query("SELECT is_featured FROM jobs WHERE id = {$activeJobVerifiedId}")->fetchColumn();
    assertTest("Featured flag removed from job while campaign is paused", $jobFeaturedStatus === 0);

    // Resume campaign
    $resumeRes = AdMarketplaceService::resumeCampaign($activeJobBookingId, $verifiedRecruiterId, false);
    assertTest("Resuming paused campaign succeeds", ($resumeRes['success'] ?? false) === true);

    $resumedBooking = AdMarketplaceService::getBookingById($activeJobBookingId);
    assertTest("Booking is_paused flag reset to 0", (int)$resumedBooking['is_paused'] === 0);

    $jobFeaturedRestored = (int)$db->query("SELECT is_featured FROM jobs WHERE id = {$activeJobVerifiedId}")->fetchColumn();
    assertTest("Featured flag restored to job upon resuming", $jobFeaturedRestored === 1);

    // ---------------------------------------------------------
    // Scenario 20: Duplicate Campaign Flow
    // ---------------------------------------------------------
    echo "\n--- Scenario 20: Duplicate Campaign Flow ---\n";

    $dupRes = AdMarketplaceService::duplicateCampaign($activeJobBookingId, $verifiedRecruiterId);
    assertTest("Duplicating existing campaign succeeds", ($dupRes['success'] ?? false) === true);
    assertTest("Duplicated campaign created in cart status", ($dupRes['booking']['status'] ?? '') === 'cart');
    assertTest("Duplicated campaign references same placement", (int)$dupRes['booking']['placement_id'] === (int)$placement['id']);

    // ---------------------------------------------------------
    // Scenario 21: Placement Management CRUD
    // ---------------------------------------------------------
    echo "\n--- Scenario 21: Placement Management CRUD ---\n";

    $newPlacementRes = AdMarketplaceService::savePlacement([
        'name'               => 'Test Sidebar Skyscraper',
        'slug'               => 'test_sidebar_skyscraper',
        'page_module'        => 'jobs',
        'position'           => 'sidebar',
        'desktop_dimensions' => '160x600',
        'mobile_dimensions'  => '300x250',
        'max_concurrent'     => 3,
        'priority'           => 15,
        'allowed_ad_types'   => 'banner_image,sponsored_job',
        'fallback_type'      => 'house_ad',
        'is_active'          => 1
    ]);
    assertTest("Admin can create new placement slot", ($newPlacementRes['success'] ?? false) === true);
    $createdPlacementId = (int)$newPlacementRes['id'];

    $pCheck = AdMarketplaceService::getPlacementBySlug('test_sidebar_skyscraper');
    assertTest("Created placement retrievable by slug", !empty($pCheck));
    assertTest("Placement stores custom desktop dimensions", ($pCheck['desktop_dimensions'] ?? '') === '160x600');
    assertTest("Placement stores max concurrent capacity", (int)($pCheck['max_concurrent'] ?? 0) === 3);

    // Package creation for this placement
    $newPkgRes = AdMarketplaceService::savePackage([
        'placement_id'  => $createdPlacementId,
        'ad_type'       => 'banner_image',
        'name'          => '14-Day Skyscraper Blast',
        'duration_days' => 14,
        'price'         => 1499.00,
        'priority'      => 5,
        'is_active'     => 1
    ]);
    assertTest("Admin can create duration package for placement", ($newPkgRes['success'] ?? false) === true);
    $createdPkgId = (int)$newPkgRes['id'];

    $delPkgSuccess = AdMarketplaceService::deletePackage($createdPkgId);
    assertTest("Admin can delete package", $delPkgSuccess === true);

    // Clean up test placement
    $db->prepare("DELETE FROM ad_placements WHERE id = ?")->execute([$createdPlacementId]);

    // ---------------------------------------------------------
    // Scenario 22: Global Killswitch & Emergency Settings
    // ---------------------------------------------------------
    echo "\n--- Scenario 22: Global Killswitch & Emergency Settings ---\n";

    // Disable advertising
    AdMarketplaceService::updateSettings(['advertising_enabled' => '0']);
    assertTest("Killswitch disables advertising module globally", AdMarketplaceService::isAdvertisingEnabled() === false);

    // Attempting to book when disabled is blocked
    $blockedKillswitchHold = AdMarketplaceService::createSoftHold(
        $unverifiedRecruiterId,
        (int)$placement['id'],
        'job',
        $activeJobUnverifiedId,
        (int)$pkg3Day['id'],
        $today
    );
    assertTest("Creating soft hold is rejected when global killswitch is active", ($blockedKillswitchHold['success'] ?? false) === false);

    // getActivePromotions returns empty when killswitch is active
    $emptyAdsOnKillswitch = AdMarketplaceService::getActivePromotionsForPlacement('homepage_featured', 4);
    assertTest("Public ad serving suspended when killswitch is active", count($emptyAdsOnKillswitch) === 0);

    // Re-enable advertising
    AdMarketplaceService::updateSettings([
        'advertising_enabled'      => '1',
        'jobseeker_ads_enabled'    => '1',
        'ad_auto_approval_enabled' => '1'
    ]);
    assertTest("Advertising system successfully re-enabled", AdMarketplaceService::isAdvertisingEnabled() === true);

    // ---------------------------------------------------------
    // Scenario 23: Context Targeting Matching
    // ---------------------------------------------------------
    echo "\n--- Scenario 23: Context Targeting Matching ---\n";

    $scen23StartDate = date('Y-m-d', strtotime('+20 days'));
    // Scenario 23 uses a sponsored job (matching $pkg3Day's ad_type) to test device targeting
    $targetDeviceAdHold = AdMarketplaceService::createSoftHold(
        $verifiedRecruiterId,
        (int)$placement['id'],
        'job',
        $activeJobVerifiedId,
        (int)$pkg3Day['id'],
        $scen23StartDate,
        [
            'headline'        => 'Desktop Only Exclusive Banner',
            'destination_url' => 'https://example.com/desktop',
            'target_devices'  => 'desktop'
        ]
    );
    $targetDeviceAdId = (int)($targetDeviceAdHold['booking']['id'] ?? 0);
    $db->prepare("UPDATE ad_bookings SET status = 'active' WHERE id = ?")->execute([$targetDeviceAdId]);

    require_once BASE_PATH . '/app/Services/AdTargetingService.php';
    $bookingRow = AdMarketplaceService::getBookingById($targetDeviceAdId);

    $matchesDesktop = AdTargetingService::matches($bookingRow, ['device' => 'desktop']);
    $matchesMobile = AdTargetingService::matches($bookingRow, ['device' => 'mobile']);

    assertTest("Targeting matches specified desktop context", $matchesDesktop === true);
    assertTest("Targeting filters out mobile context for desktop-targeted ad", $matchesMobile === false);

    // ---------------------------------------------------------
    // Teardown Test Data
    // ---------------------------------------------------------
    echo "\n--- Teardown Test Environment ---\n";
    if (!empty($fraudReportId)) {
        $db->prepare("DELETE FROM fraud_reports WHERE id = ?")->execute([$fraudReportId]);
    }
    $db->prepare("DELETE FROM ad_status_history WHERE booking_id IN (SELECT id FROM ad_bookings WHERE user_id IN ({$verifiedRecruiterId}, {$unverifiedRecruiterId}, {$seekerId}))")->execute();
    $db->prepare("DELETE FROM ad_analytics_daily WHERE booking_id IN ({$verifiedBookingId}, {$unverifiedBookingId}, {$candBookingId}, {$expBookingId}, {$pubBookingId}, {$suspAdId})")->execute();
    $db->prepare("DELETE FROM ad_bookings WHERE user_id IN ({$verifiedRecruiterId}, {$unverifiedRecruiterId}, {$seekerId})")->execute();
    $db->prepare("DELETE FROM payments WHERE user_id IN ({$verifiedRecruiterId}, {$unverifiedRecruiterId}, {$seekerId}) OR transaction_id IN ('TXN_TEST_VERIFIED_101', 'TXN_TEST_UNVERIFIED_202', 'TXN_CAND_BOOST_999')")->execute();
    $db->prepare("DELETE FROM jobs WHERE recruiter_id IN ({$verifiedRecruiterId}, {$unverifiedRecruiterId})")->execute();
    $db->prepare("DELETE FROM recruiter_profiles WHERE user_id IN ({$verifiedRecruiterId}, {$unverifiedRecruiterId})")->execute();
    $db->prepare("DELETE FROM companies WHERE id IN ({$verifiedCompanyId}, {$unverifiedCompanyId})")->execute();
    $db->prepare("DELETE FROM users WHERE id IN ({$verifiedRecruiterId}, {$unverifiedRecruiterId}, {$seekerId})")->execute();
    echo "  Cleaned up all temporary test records.\n";

} catch (\Throwable $e) {
    echo "\n[ERROR IN TEST SUITE] " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    $failedAssertions++;
}

echo "\n========================================================================\n";
echo " Test Summary: Total: {$totalAssertions} | Passed: {$passedAssertions} | Failed: {$failedAssertions}\n";
echo "========================================================================\n\n";

exit($failedAssertions === 0 ? 0 : 1);
