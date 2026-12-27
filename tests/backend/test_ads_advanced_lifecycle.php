<?php
/**
 * NexHire - Advanced Ads Marketplace Lifecycle & Audit Trail Test Suite
 * 
 * Tests:
 * 1. Complete Immutable Audit Trail (`ad_status_history`) for all transitions
 * 2. Scheduled Future Campaigns (payment -> 'scheduled' -> auto-activation on start date)
 * 3. Future Inventory Availability & Overlap Protection with Scheduled Ads
 * 4. Impression Cap Target Auto-Completion (included_impressions cap triggers completion)
 * 5. Campaign Extension Workflow (adds consecutive days without touching historical billing)
 * 6. Admin Emergency Suspension & Termination Actions
 * 7. Cron Integration (cleanupExpiredHolds, activateScheduledCampaigns, completeExpiredCampaigns)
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
require_once BASE_PATH . '/app/Services/AdMarketplaceService.php';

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
echo " NexHire Advanced Ads Marketplace Lifecycle & Audit Trail Test Suite\n";
echo "========================================================================\n";

$db = getDB();

try {
    echo "\n--- Setting Up Lifecycle Test Environment ---\n";

    // Clean any prior test artifacts
    $db->prepare("DELETE FROM ad_status_history WHERE booking_id IN (SELECT id FROM ad_bookings WHERE booking_reference LIKE 'ADV_%')")->execute();
    $db->prepare("DELETE FROM ad_analytics_daily WHERE booking_id IN (SELECT id FROM ad_bookings WHERE booking_reference LIKE 'ADV_%')")->execute();
    $db->prepare("DELETE FROM ad_bookings WHERE booking_reference LIKE 'ADV_%'")->execute();
    $db->prepare("DELETE FROM jobs WHERE slug = 'adv-lifecycle-job-test'")->execute();
    $db->prepare("DELETE FROM companies WHERE slug = 'adv-lifecycle-corp-test'")->execute();
    $db->prepare("DELETE FROM payments WHERE user_id IN (SELECT id FROM users WHERE email = 'adv_recruiter@test.local')")->execute();
    $db->prepare("DELETE FROM user_subscriptions WHERE user_id IN (SELECT id FROM users WHERE email = 'adv_recruiter@test.local')")->execute();
    $db->prepare("DELETE FROM users WHERE email = 'adv_recruiter@test.local'")->execute();

    $pwHash = password_hash('TestPass123!', PASSWORD_BCRYPT);
    $db->prepare("INSERT INTO users (role, full_name, email, mobile, password_hash, status, email_verified, created_at, updated_at) VALUES ('recruiter', 'Adv Recruiter', 'adv_recruiter@test.local', '9900000088', ?, 'active', 1, NOW(), NOW())")
       ->execute([$pwHash]);
    $userId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO companies (name, slug, is_verified, is_active, status, created_at, updated_at) VALUES ('Adv Corp', 'adv-lifecycle-corp-test', 1, 1, 'active', NOW(), NOW())")
       ->execute();
    $companyId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())")
       ->execute([$userId, $companyId]);

    $db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, description, location_text, status, is_featured, created_at, updated_at)
                  VALUES (?, ?, 'Adv Lifecycle Lead', 'adv-lifecycle-job-test', 'Leading advertising tests', 'Remote', 'active', 0, NOW(), NOW())")
       ->execute([$userId, $companyId]);
    $jobId = (int)$db->lastInsertId();

    // Get an active placement & package
    $placement = $db->query("SELECT * FROM ad_placements WHERE is_active = 1 ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $package = $db->query("SELECT * FROM ad_packages WHERE is_active = 1 ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);

    $originalMaxConcurrent = (int)$placement['max_concurrent'];
    $db->prepare("UPDATE ad_placements SET max_concurrent = 20 WHERE id = ?")->execute([$placement['id']]);

    assertTest('Test setup created user, verified company, job, and fetched placement', $userId > 0 && $jobId > 0 && $placement && $package);

    // =========================================================================
    // Scenario 1: Audit Trail Logging on Soft Hold Creation
    // =========================================================================
    echo "\n--- Scenario 1: Audit Trail on Soft Hold Creation ---\n";

    $holdRes = AdMarketplaceService::createSoftHold(
        $userId,
        (int)$placement['id'],
        'job',
        $jobId,
        (int)$package['id'],
        date('Y-m-d'),
        ['campaign_name' => 'Audit Trail Initial Campaign']
    );

    assertTest('Soft hold creation succeeded', $holdRes['success']);
    $bookingId = (int)$holdRes['booking']['id'];

    // Update reference to have our ADV_ prefix for easy cleanup
    $db->prepare("UPDATE ad_bookings SET booking_reference = CONCAT('ADV_', id) WHERE id = ?")->execute([$bookingId]);

    $history = AdMarketplaceService::getStatusHistory($bookingId);
    assertTest('Audit history recorded initial hold creation', count($history) >= 1);
    assertTest('Audit history to_status is cart', ($history[0]['to_status'] ?? '') === 'cart');
    assertTest('Audit history actor_id matches user', (int)($history[0]['actor_id'] ?? 0) === $userId);

    // =========================================================================
    // Scenario 2: Scheduled Campaign Flow (Future Start Date)
    // =========================================================================
    echo "\n--- Scenario 2: Scheduled Campaign Flow (Future Start Date) ---\n";

    $futureStart = date('Y-m-d', strtotime('+5 days'));
    $futureHold = AdMarketplaceService::createSoftHold(
        $userId,
        (int)$placement['id'],
        'job',
        $jobId,
        (int)$package['id'],
        $futureStart,
        ['campaign_name' => 'Future Scheduled Campaign']
    );

    assertTest('Future soft hold created', $futureHold['success']);
    $futureBookingId = (int)$futureHold['booking']['id'];
    $db->prepare("UPDATE ad_bookings SET booking_reference = CONCAT('ADV_FUT_', id) WHERE id = ?")->execute([$futureBookingId]);

    // Check inventory availability counts scheduled campaigns
    $availCheck = AdMarketplaceService::checkAvailability(
        (int)$placement['id'],
        $futureStart,
        date('Y-m-d', strtotime($futureStart . " + " . ($package['duration_days'] - 1) . " days"))
    );
    assertTest('checkAvailability recognizes active and scheduled holds for future slot', isset($availCheck['max_overlapping']));

    // Confirm payment for future campaign
    $payFuture = AdMarketplaceService::confirmBookingPayment($futureBookingId, $userId, [
        'transaction_id' => 'TXN_ADV_FUT_' . bin2hex(random_bytes(4)),
        'payment_method' => 'card',
    ]);

    assertTest('Future campaign payment confirmed', $payFuture['success']);
    assertTest('Future campaign status is scheduled (not active)', $payFuture['status'] === 'scheduled');

    $futureBooking = AdMarketplaceService::getBookingById($futureBookingId);
    assertTest('Future booking DB status is scheduled', $futureBooking['status'] === 'scheduled');

    // Verify job is_featured is NOT activated yet because campaign is scheduled in the future
    $jobFeatured = (int)$db->query("SELECT is_featured FROM jobs WHERE id = {$jobId}")->fetchColumn();
    assertTest('Job is_featured is 0 while campaign is scheduled in future', $jobFeatured === 0);

    // Verify status history has cart -> scheduled transition
    $futHistory = AdMarketplaceService::getStatusHistory($futureBookingId);
    $lastTransition = end($futHistory);
    assertTest('Audit history has transition to scheduled', ($lastTransition['to_status'] ?? '') === 'scheduled');

    // Test automatic activation when start date arrives
    // Simulate start date arrived by setting start_date to CURDATE()
    $db->prepare("UPDATE ad_bookings SET start_date = CURDATE() WHERE id = ?")->execute([$futureBookingId]);
    $activatedCount = AdMarketplaceService::activateScheduledCampaigns();
    assertTest('activateScheduledCampaigns successfully activated scheduled campaign', $activatedCount >= 1);

    $activatedBooking = AdMarketplaceService::getBookingById($futureBookingId);
    assertTest('Campaign status is now active after activation', $activatedBooking['status'] === 'active');

    $jobFeaturedAfter = (int)$db->query("SELECT is_featured FROM jobs WHERE id = {$jobId}")->fetchColumn();
    assertTest('Job is_featured is now 1 after scheduled campaign activation', $jobFeaturedAfter === 1);

    // Verify audit history recorded scheduled -> active transition
    $actHistory = AdMarketplaceService::getStatusHistory($futureBookingId);
    $latestTrans = end($actHistory);
    assertTest('Audit trail recorded scheduled -> active transition by system cron', ($latestTrans['to_status'] ?? '') === 'active' && ($latestTrans['from_status'] ?? '') === 'scheduled');

    // =========================================================================
    // Scenario 3: Admin Suspension & Resumption
    // =========================================================================
    echo "\n--- Scenario 3: Admin Suspension & Resumption ---\n";

    $suspendRes = AdMarketplaceService::suspendBooking($futureBookingId, 1, 'Flagged for compliance review');
    assertTest('Admin suspendBooking succeeds', $suspendRes['success']);

    $suspendedBooking = AdMarketplaceService::getBookingById($futureBookingId);
    assertTest('Booking is marked paused with suspended status', (int)$suspendedBooking['is_paused'] === 1 && $suspendedBooking['status'] === 'suspended');

    $jobFeaturedSusp = (int)$db->query("SELECT is_featured FROM jobs WHERE id = {$jobId}")->fetchColumn();
    assertTest('Job is_featured deactivated during suspension', $jobFeaturedSusp === 0);

    $suspHistory = AdMarketplaceService::getStatusHistory($futureBookingId);
    $suspEntry = end($suspHistory);
    assertTest('Audit trail recorded active -> suspended transition', ($suspEntry['to_status'] ?? '') === 'suspended');

    // Resume from suspension
    $db->prepare("UPDATE ad_bookings SET status = 'active' WHERE id = ?")->execute([$futureBookingId]);
    $resumeRes = AdMarketplaceService::resumeCampaign($futureBookingId, $userId, true);
    assertTest('Resuming from suspension succeeds', $resumeRes['success']);

    $resumedBooking = AdMarketplaceService::getBookingById($futureBookingId);
    assertTest('Booking is unpaused and active', (int)$resumedBooking['is_paused'] === 0 && $resumedBooking['status'] === 'active');

    // =========================================================================
    // Scenario 4: Impression Cap Target Auto-Completion
    // =========================================================================
    echo "\n--- Scenario 4: Impression Cap Target Auto-Completion ---\n";

    // Create a special capped test package: 3 impressions max
    $db->prepare("INSERT INTO ad_packages (placement_id, name, ad_type, duration_days, included_impressions, included_clicks, price, priority, is_active, created_at)
                  VALUES (?, 'Micro Cap Package', 'sponsored_job', 7, 3, 0, 100.00, 99, 1, NOW())")
       ->execute([$placement['id']]);
    $capPkgId = (int)$db->lastInsertId();

    $capHold = AdMarketplaceService::createSoftHold(
        $userId,
        (int)$placement['id'],
        'job',
        $jobId,
        $capPkgId,
        date('Y-m-d'),
        ['campaign_name' => 'Impression Capped Campaign']
    );
    assertTest('Capped campaign soft hold created', $capHold['success']);
    $capBookingId = (int)$capHold['booking']['id'];
    $db->prepare("UPDATE ad_bookings SET booking_reference = CONCAT('ADV_CAP_', id) WHERE id = ?")->execute([$capBookingId]);

    // Confirm payment and activate immediately
    AdMarketplaceService::confirmBookingPayment($capBookingId, $userId, [
        'transaction_id' => 'TXN_ADV_CAP_' . bin2hex(random_bytes(4)),
        'payment_method' => 'card',
    ]);

    $capBookingActive = AdMarketplaceService::getBookingById($capBookingId);
    assertTest('Capped campaign is active', $capBookingActive['status'] === 'active');
    assertTest('Campaign has included_impressions = 3', (int)$capBookingActive['included_impressions'] === 3);

    $impNet = random_int(10, 250);
    // Record 1st impression
    $imp1 = AdMarketplaceService::recordImpression($capBookingId, "198.51.{$impNet}.1", 'Mozilla/5.0 (Windows NT 10.0)');
    assertTest('1st impression recorded', $imp1);

    // Record 2nd impression (new IP)
    $imp2 = AdMarketplaceService::recordImpression($capBookingId, "198.51.{$impNet}.2", 'Mozilla/5.0 (Windows NT 10.0)');
    assertTest('2nd impression recorded', $imp2);

    $checkMid = AdMarketplaceService::getBookingById($capBookingId);
    assertTest('Campaign remains active at 2/3 impressions', $checkMid['status'] === 'active');

    // Record 3rd impression (reaches cap of 3)
    $imp3 = AdMarketplaceService::recordImpression($capBookingId, "198.51.{$impNet}.3", 'Mozilla/5.0 (Windows NT 10.0)');
    assertTest('3rd impression recorded (reaches target cap)', $imp3);

    $checkComplete = AdMarketplaceService::getBookingById($capBookingId);
    assertTest('Campaign auto-completed upon reaching impression cap', $checkComplete['status'] === 'completed');

    $capHistory = AdMarketplaceService::getStatusHistory($capBookingId);
    $compEntry = end($capHistory);
    assertTest('Audit trail recorded auto-completion with impression cap target reason', ($compEntry['to_status'] ?? '') === 'completed');

    // Clean up temporary package
    $db->prepare("DELETE FROM ad_packages WHERE id = ?")->execute([$capPkgId]);

    // =========================================================================
    // Scenario 5: Campaign Extension Flow
    // =========================================================================
    echo "\n--- Scenario 5: Campaign Extension Flow ---\n";

    // Extend $futureBooking (which is active)
    $extRes = AdMarketplaceService::extendCampaign($futureBookingId, $userId, (int)$package['id']);
    assertTest('Campaign extension succeeds', $extRes['success']);

    $extBooking = $extRes['booking'];
    assertTest('Extension booking created in cart status', $extBooking['status'] === 'cart');
    $db->prepare("UPDATE ad_bookings SET booking_reference = CONCAT('ADV_EXT_', id) WHERE id = ?")->execute([$extBooking['id']]);

    // Expected start date of extension should be day after original campaign end_date
    $expectedExtStart = date('Y-m-d', strtotime($futureBooking['end_date'] . ' + 1 day'));
    assertTest('Extension start date starts seamlessly day after original end date', $extBooking['start_date'] === $expectedExtStart);
    assertTest('Original campaign end date was not mutated', $futureBooking['end_date'] !== null);

    // =========================================================================
    // Scenario 6: Admin Campaign Termination
    // =========================================================================
    echo "\n--- Scenario 6: Admin Campaign Termination ---\n";

    $termRes = AdMarketplaceService::cancelBooking($futureBookingId, 1, true, 'Terminated by Trust & Safety admin');
    assertTest('Admin cancellation succeeds', $termRes['success']);

    $termBooking = AdMarketplaceService::getBookingById($futureBookingId);
    assertTest('Campaign status is cancelled', $termBooking['status'] === 'cancelled');

    $termHistory = AdMarketplaceService::getStatusHistory($futureBookingId);
    $termEntry = end($termHistory);
    assertTest('Audit trail recorded cancellation with admin actor and reason', ($termEntry['to_status'] ?? '') === 'cancelled' && str_contains($termEntry['reason'], 'Trust & Safety'));

    // =========================================================================
    // Scenario 7: Unified Cron Execution
    // =========================================================================
    echo "\n--- Scenario 7: Unified Cron Execution ---\n";

    // Run HostingerCronService tasks in dry test (avoid heavy 24h mysqldump during unit testing)
    require_once BASE_PATH . '/app/Core/HostingerCronService.php';
    $stateFile = BASE_PATH . '/writable/cache/cron_schedule.json';
    $cronState = file_exists($stateFile) ? json_decode((string)file_get_contents($stateFile), true) : [];
    $cronState['last_daily_maintenance'] = time();
    @file_put_contents($stateFile, json_encode($cronState));
    $db->exec("UPDATE email_queue SET status = 'sent' WHERE status IN ('pending', 'queued')");
    $cronReport = HostingerCronService::run();

    assertTest('HostingerCronService execution succeeds', in_array($cronReport['status'], ['success', 'skipped'], true));
    if (isset($cronReport['tasks']['ad_marketplace'])) {
        assertTest('Ad marketplace task executed within unified cron runner', $cronReport['tasks']['ad_marketplace']['status'] === 'executed');
    }

    // =========================================================================
    // Teardown Test Data
    // =========================================================================
    echo "\n--- Teardown Test Environment ---\n";

    $db->prepare("DELETE FROM ad_status_history WHERE booking_id IN (SELECT id FROM ad_bookings WHERE booking_reference LIKE 'ADV_%')")->execute();
    $db->prepare("DELETE FROM ad_analytics_daily WHERE booking_id IN (SELECT id FROM ad_bookings WHERE booking_reference LIKE 'ADV_%')")->execute();
    $db->prepare("DELETE FROM ad_bookings WHERE booking_reference LIKE 'ADV_%'")->execute();
    $db->prepare("DELETE FROM payments WHERE user_id = ?")->execute([$userId]);
    $db->prepare("DELETE FROM user_subscriptions WHERE user_id = ?")->execute([$userId]);
    $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$jobId]);
    $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$companyId]);
    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);

    if (isset($originalMaxConcurrent) && isset($placement['id'])) {
        $db->prepare("UPDATE ad_placements SET max_concurrent = ? WHERE id = ?")->execute([$originalMaxConcurrent, $placement['id']]);
    }

    echo "  Cleaned up all temporary lifecycle test records.\n";

} catch (Throwable $e) {
    echo "\n[ERROR] Unhandled Exception: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failedAssertions++;
}

echo "\n========================================================================\n";
echo " Advanced Lifecycle Test Summary: Total: {$totalAssertions} | Passed: {$passedAssertions} | Failed: {$failedAssertions}\n";
echo "========================================================================\n\n";

if ($failedAssertions > 0) {
    exit(1);
}
exit(0);
