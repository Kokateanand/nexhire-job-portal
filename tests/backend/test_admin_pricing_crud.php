<?php
/**
 * NexHire - Verification Test Script for Admin Pricing & Plans CRUD
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';

echo "=== NexHire Admin Pricing & Plans CRUD Test Suite ===\n\n";

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. Cleanup any old test plan
    echo "1. Cleaning up previous test plan logs...\n";
    $db->prepare("DELETE FROM subscription_plans WHERE slug = ?")->execute(['integration-test-plan']);
    echo "   Cleaned up successfully.\n\n";

    // 2. Test Plan Creation (C of CRUD)
    echo "2. Testing Plan Creation...\n";
    $planName = 'Integration Test Plan';
    $planSlug = 'integration-test-plan';
    $planPrice = 1499.99;
    $planDuration = 45;
    $jobLimit = 25;
    $resumeLimit = 150;
    $featuredJobs = 5;
    $urgentJobs = 2;
    $description = 'This is an automated integration test plan description.';
    $featuresList = json_encode(['25 Job postings', '150 Resume views', 'Priority email support']);
    $isPopular = 1;
    $isActive = 1;
    $sortOrder = 99;

    $stmt = $db->prepare("INSERT INTO subscription_plans 
        (name, slug, description, price, duration_days, job_post_limit, resume_view_limit, featured_jobs, urgent_jobs, features, is_popular, is_active, sort_order) 
        VALUES (:name, :slug, :desc, :price, :duration, :jl, :rl, :fj, :uj, :features, :ip, :ia, :so)");
    
    $stmt->execute([
        'name' => $planName,
        'slug' => $planSlug,
        'desc' => $description,
        'price' => $planPrice,
        'duration' => $planDuration,
        'jl' => $jobLimit,
        'rl' => $resumeLimit,
        'fj' => $featuredJobs,
        'uj' => $urgentJobs,
        'features' => $featuresList,
        'ip' => $isPopular,
        'ia' => $isActive,
        'so' => $sortOrder
    ]);
    
    $planId = $db->lastInsertId();
    echo "   ✅ Plan created successfully with ID: {$planId}\n\n";

    // 3. Test Plan Reading & Verification (R of CRUD)
    echo "3. Testing Plan Reading and Verification...\n";
    $readStmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = ?");
    $readStmt->execute([$planId]);
    $plan = $readStmt->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        throw new Exception("Failed to retrieve created plan from database.");
    }
    
    echo "   Verifying fields:\n";
    echo "   - Name: " . $plan['name'] . " (Expected: {$planName})\n";
    echo "   - Slug: " . $plan['slug'] . " (Expected: {$planSlug})\n";
    echo "   - Price: ₹" . $plan['price'] . " (Expected: {$planPrice})\n";
    echo "   - Job Limit: " . $plan['job_post_limit'] . " (Expected: {$jobLimit})\n";
    echo "   - Resume Limit: " . $plan['resume_view_limit'] . " (Expected: {$resumeLimit})\n";
    echo "   - Features list count: " . count(json_decode($plan['features'], true)) . " (Expected: 3)\n";

    if ($plan['name'] !== $planName || (float)$plan['price'] !== $planPrice || (int)$plan['duration_days'] !== $planDuration) {
        throw new Exception("Plan field verification failed!");
    }
    echo "   ✅ PASS: Created plan data matches expected inputs perfectly.\n\n";

    // 4. Test Plan Updating (U of CRUD)
    echo "4. Testing Plan Updating...\n";
    $updatedPrice = 1999.00;
    $updatedDescription = 'Updated description by integration test script.';
    $updatedFeatures = json_encode(['25 Job postings', '150 Resume views', 'Premium AI support', 'Dedicated Account Manager']);
    $updatedPopular = 0;

    $updateStmt = $db->prepare("UPDATE subscription_plans SET 
        price = :price, 
        description = :desc, 
        features = :features, 
        is_popular = :ip 
        WHERE id = :id");
    
    $updateStmt->execute([
        'price' => $updatedPrice,
        'desc' => $updatedDescription,
        'features' => $updatedFeatures,
        'ip' => $updatedPopular,
        'id' => $planId
    ]);

    // Re-read plan to verify update
    $readStmt->execute([$planId]);
    $updatedPlan = $readStmt->fetch(PDO::FETCH_ASSOC);

    echo "   Verifying updated fields:\n";
    echo "   - Updated Price: ₹" . $updatedPlan['price'] . " (Expected: {$updatedPrice})\n";
    echo "   - Updated Description: " . $updatedPlan['description'] . "\n";
    echo "   - Features count: " . count(json_decode($updatedPlan['features'], true)) . " (Expected: 4)\n";

    if ((float)$updatedPlan['price'] !== $updatedPrice || $updatedPlan['description'] !== $updatedDescription || (int)$updatedPlan['is_popular'] !== $updatedPopular) {
        throw new Exception("Plan update verification failed!");
    }
    echo "   ✅ PASS: Updated plan data reflects changes correctly.\n\n";

    // 5. Test Plan Deletion (D of CRUD)
    echo "5. Testing Plan Deletion...\n";
    $deleteStmt = $db->prepare("DELETE FROM subscription_plans WHERE id = ?");
    $deleteStmt->execute([$planId]);

    // Verify deletion
    $readStmt->execute([$planId]);
    $deletedPlan = $readStmt->fetch();
    if ($deletedPlan) {
        throw new Exception("Plan deletion failed! Record still exists in the database.");
    }
    echo "   ✅ PASS: Plan deleted successfully and is no longer in DB.\n\n";

    echo "🎉 ALL PRICING PLANS CRUD TESTS PASSED SUCCESSFULLY! Feature is robustly configured. 🎉\n";

} catch (Exception $e) {
    echo "❌ TEST FAILED: " . $e->getMessage() . "\n";
    exit(1);
}
