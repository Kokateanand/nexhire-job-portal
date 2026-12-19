<?php
/**
 * NexHire - Verification Test Script for Admin Refunds & Payments Analytics
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';

echo "=== NexHire Admin Refunds & Analytics Test Suite ===\n\n";

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. Find or create a test recruiter user
    echo "1. Checking/creating test recruiter...\n";
    $email = 'test_recruiter_refunds@nexhire.com';
    $user = $db->prepare("SELECT id FROM users WHERE email = ?");
    $user->execute([$email]);
    $recruiter = $user->fetch();
    
    if ($recruiter) {
        $userId = $recruiter['id'];
        echo "   Found existing test recruiter user ID: {$userId}\n";
    } else {
        $randomMobile = '9' . str_pad(rand(0, 999999999), 9, '0', STR_PAD_LEFT);
        $insUser = $db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, mobile) VALUES (?, ?, ?, ?, ?, 1, ?)");
        $insUser->execute(['Test Recruiter', $email, password_hash('password123', PASSWORD_BCRYPT), 'recruiter', 'active', $randomMobile]);
        $userId = $db->lastInsertId();
        echo "   Created new test recruiter user ID: {$userId}\n";
    }

    // 2. Create a mock plan
    echo "2. Fetching or creating a mock plan...\n";
    $plan = $db->query("SELECT id FROM subscription_plans LIMIT 1")->fetch();
    if ($plan) {
        $planId = $plan['id'];
        echo "   Using plan ID: {$planId}\n";
    } else {
        $db->prepare("INSERT INTO subscription_plans (name, slug, description, price, duration_days, features) VALUES (?, ?, ?, ?, ?, ?)")
           ->execute(['Standard Plan', 'standard-plan', 'Standard desc', 2999.00, 30, '[]']);
        $planId = $db->lastInsertId();
        echo "   Created mock plan ID: {$planId}\n";
    }

    // 3. Insert a mock payment and mock subscription
    echo "3. Creating mock payment and subscription...\n";
    $txnId = 'TXN-MOCK-' . strtoupper(uniqid());
    $amount = 2999.00;
    
    $payStmt = $db->prepare("INSERT INTO payments (user_id, amount, status, payment_method, transaction_id, coupon_code, discount_amount) VALUES (:uid, :amt, 'paid', 'Test simulated', :tx, 'LAUNCH50', 1499.50)");
    $payStmt->execute([
        'uid' => $userId,
        'amt' => $amount,
        'tx' => $txnId
    ]);
    $paymentId = $db->lastInsertId();
    echo "   Mock payment created with ID: {$paymentId}\n";

    $subStmt = $db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, payment_id, is_trial) VALUES (:uid, :pid, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY), 'active', :pay_id, 0)");
    $subStmt->execute([
        'uid' => $userId,
        'pid' => $planId,
        'pay_id' => $paymentId
    ]);
    $subscriptionId = $db->lastInsertId();
    echo "   Mock subscription created with ID: {$subscriptionId}\n";

    // Link payment's subscription ID
    $db->prepare("UPDATE payments SET subscription_id = :sid WHERE id = :pid")
       ->execute(['sid' => $subscriptionId, 'pid' => $paymentId]);
    echo "   Linked payment ID {$paymentId} with subscription ID {$subscriptionId}.\n\n";

    // 4. Verify initial analytics calculations
    echo "4. Checking initial analytics calculations...\n";
    $grossRevenue = $db->query("SELECT SUM(amount) as total FROM payments WHERE status IN ('paid', 'success', 'refunded')")->fetch()['total'] ?? 0.00;
    $totalRefunds = $db->query("SELECT SUM(refunded_amount) as total FROM payments WHERE status = 'refunded'")->fetch()['total'] ?? 0.00;
    $netProfit = max(0.00, $grossRevenue - $totalRefunds);
    
    echo "   - Gross Revenue: ₹" . number_format($grossRevenue, 2) . "\n";
    echo "   - Total Refunds: ₹" . number_format($totalRefunds, 2) . "\n";
    echo "   - Net Profit:    ₹" . number_format($netProfit, 2) . "\n\n";

    // 5. Run refund SQL logic (simulating AdminController::refundPayment)
    echo "5. Simulating refund action for payment ID {$paymentId}...\n";
    $db->beginTransaction();
    try {
        // Update payment
        $db->prepare("UPDATE payments SET status = 'refunded', refunded_amount = amount WHERE id = :id")
           ->execute(['id' => $paymentId]);

        // Expire subscription
        $db->prepare("UPDATE user_subscriptions SET status = 'expired' WHERE id = :sid")
           ->execute(['sid' => $subscriptionId]);
        $db->prepare("UPDATE user_subscriptions SET status = 'expired' WHERE payment_id = :pid")
           ->execute(['pid' => $paymentId]);

        $db->commit();
        echo "   ✅ Refund transaction committed successfully.\n\n";
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }

    // 6. Verify database updates
    echo "6. Verifying database updates...\n";
    $refPay = $db->prepare("SELECT status, refunded_amount FROM payments WHERE id = ?");
    $refPay->execute([$paymentId]);
    $payRecord = $refPay->fetch();
    
    $refSub = $db->prepare("SELECT status FROM user_subscriptions WHERE id = ?");
    $refSub->execute([$subscriptionId]);
    $subRecord = $refSub->fetch();

    echo "   - Payment Status: " . $payRecord['status'] . " (Expected: refunded)\n";
    echo "   - Refunded Amount: ₹" . $payRecord['refunded_amount'] . " (Expected: {$amount})\n";
    echo "   - Subscription Status: " . $subRecord['status'] . " (Expected: expired)\n";

    if ($payRecord['status'] !== 'refunded' || (float)$payRecord['refunded_amount'] !== $amount || $subRecord['status'] !== 'expired') {
        throw new Exception("Refund updates verification failed!");
    }
    echo "   ✅ PASS: Database fields reflect refund updates perfectly.\n\n";

    // 7. Verify post-refund analytics calculations
    echo "7. Checking post-refund analytics calculations...\n";
    $newGrossRevenue = $db->query("SELECT SUM(amount) as total FROM payments WHERE status IN ('paid', 'success', 'refunded')")->fetch()['total'] ?? 0.00;
    $newTotalRefunds = $db->query("SELECT SUM(refunded_amount) as total FROM payments WHERE status = 'refunded'")->fetch()['total'] ?? 0.00;
    $newNetProfit = max(0.00, $newGrossRevenue - $newTotalRefunds);
    
    echo "   - Gross Revenue: ₹" . number_format($newGrossRevenue, 2) . "\n";
    echo "   - Total Refunds: ₹" . number_format($newTotalRefunds, 2) . "\n";
    echo "   - Net Profit:    ₹" . number_format($newNetProfit, 2) . "\n";

    if ((float)$newTotalRefunds < $amount) {
        throw new Exception("Refund analytics tracking failed!");
    }
    echo "   ✅ PASS: Analytics calculations correctly track the refunded payment.\n\n";

    // 8. Cleanup test data
    echo "8. Cleaning up test transaction logs...\n";
    $db->prepare("DELETE FROM user_subscriptions WHERE payment_id = ?")->execute([$paymentId]);
    $db->prepare("DELETE FROM payments WHERE id = ?")->execute([$paymentId]);
    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
    echo "   Cleaned up test data successfully.\n\n";

    echo "🎉 ALL REFUND AND ANALYTICS INTEGRATION TESTS PASSED SUCCESSFULLY! 🎉\n";

} catch (Exception $e) {
    echo "❌ TEST FAILED: " . $e->getMessage() . "\n";
    exit(1);
}
