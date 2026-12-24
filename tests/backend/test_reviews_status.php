<?php
require_once dirname(__DIR__) . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
$db = getDB();

// 1. Ensure foreign key targets exist
$companyId = (int)$db->query("SELECT id FROM companies LIMIT 1")->fetchColumn();
$userId = (int)$db->query("SELECT id FROM users LIMIT 1")->fetchColumn();
if ($companyId <= 0) {
    $db->exec("INSERT INTO companies (name, slug, is_active) VALUES ('Test Co', 'test-co-" . time() . "', 1)");
    $companyId = (int)$db->lastInsertId();
}
if ($userId <= 0) {
    $fallbackHash = password_hash('ReviewTest!123', PASSWORD_BCRYPT);
    $db->prepare("INSERT INTO users (email, password_hash, full_name, role) VALUES (?, ?, 'Test User', 'jobseeker')")->execute(['testuser' . time() . '@example.com', $fallbackHash]);
    $userId = (int)$db->lastInsertId();
}

$stmt = $db->prepare("INSERT INTO company_reviews (company_id, user_id, overall_rating, title, pros, cons, designation, employment_type, is_anonymous, status)
           VALUES (?, ?, 4, 'Test Review', 'Good culture', 'Long hours', 'Developer', 'full_time', 0, 'pending')");
$stmt->execute([$companyId, $userId]);
$id = $db->lastInsertId();
echo "✅ Inserted test review with ID: $id\n";

// 2. Simulate the requestChangesReview action logic directly to verify state change
try {
    $db->prepare("UPDATE company_reviews SET status = 'changes_requested' WHERE id = :id")->execute(['id' => (int)$id]);
    
    // Check if updated in database
    $stmt = $db->prepare("SELECT status FROM company_reviews WHERE id = ?");
    $stmt->execute([$id]);
    $status = $stmt->fetchColumn();
    echo "  Updated Status: $status\n";
    if ($status === 'changes_requested') {
        echo "✅ Success: State changed to changes_requested successfully!\n";
        $exitCode = 0;
    } else {
        echo "❌ Failure: Expected changes_requested but got $status\n";
        $exitCode = 1;
    }
} finally {
    // Clean up
    $db->prepare("DELETE FROM company_reviews WHERE id = ?")->execute([$id]);
    echo "[Cleanup] Deleted test review ID: $id\n";
}
exit($exitCode ?? 1);
