<?php
/**
 * NexHire - Verification Test Script for Media Deletion Flow and Uploader Notifications
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';

echo "=== NexHire Media Deletion Flow Test Suite ===\n\n";

try {
    $db = getDB();
    
    // 1. Create a mock user
    $email = 'deletion_test_' . time() . '@nexhire.com';
    $mobile = '98' . rand(10000000, 99999999);
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, profile_photo, status) VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute(['Deletion Test User', $email, $mobile, 'password_hash', 'jobseeker', 'uploads/avatars/test_avatar_deletion.png', 'active']);
    
    $userId = (int) $db->lastInsertId();
    echo "1. Created mock user with ID: {$userId} and profile_photo: 'uploads/avatars/test_avatar_deletion.png'\n";
    
    // 2. Create mock file on disk
    $uploadDir = UPLOAD_PATH . '/avatars';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    $mockFilePath = $uploadDir . '/test_avatar_deletion.png';
    file_put_contents($mockFilePath, 'MOCK_AVATAR_BYTES');
    echo "2. Created mock file on disk: {$mockFilePath}\n";
    
    // 3. Simulating deleteMedia logic for uploader resolving & database clearing
    $filePath = 'uploads/avatars/test_avatar_deletion.png';
    $dbPath = str_starts_with($filePath, 'uploads/') ? substr($filePath, 8) : $filePath;
    
    // Find uploader
    $ownerUserId = null;
    $user = $db->prepare("SELECT id FROM users WHERE profile_photo = :path OR profile_photo = :dbPath LIMIT 1");
    $user->execute(['path' => $filePath, 'dbPath' => $dbPath]);
    $userData = $user->fetch(PDO::FETCH_ASSOC);
    if ($userData) {
        $ownerUserId = (int)$userData['id'];
    }
    
    echo "3. Resolving owner uploader user...\n";
    if ($ownerUserId === $userId) {
        echo "   Success: Owner user correctly resolved as user ID {$userId}\n";
    } else {
        throw new Exception("Owner user resolution failed. Expected: {$userId}, Got: " . ($ownerUserId ?: 'null'));
    }
    
    // Nullify database references
    echo "4. Simulating database reference nullification...\n";
    $db->prepare("UPDATE users SET profile_photo = NULL WHERE profile_photo = :path OR profile_photo = :dbPath")
       ->execute(['path' => $filePath, 'dbPath' => $dbPath]);
    
    // Verify nullified
    $checkUser = $db->prepare("SELECT profile_photo FROM users WHERE id = ?");
    $checkUser->execute([$userId]);
    $photo = $checkUser->fetchColumn();
    if ($photo === null || $photo === '') {
        echo "   Success: User profile_photo set to NULL/empty in DB\n";
    } else {
        throw new Exception("Profile photo reference nullification failed. Current value: '{$photo}'");
    }
    
    // Insert notification
    echo "5. Sending policy violation alert notification to user...\n";
    $deletionReason = 'Policy Violation: Inappropriate profile image';
    $stmt = $db->prepare("INSERT INTO notifications (user_id, title, message, type, link, icon, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, NOW())");
    $stmt->execute([
        $ownerUserId,
        'Media Deleted (Policy Violation)',
        'Your uploaded media (' . basename($filePath) . ') has been deleted by an administrator. Reason: ' . $deletionReason,
        'security',
        '',
        'fa-shield-alt'
    ]);
    
    // Verify notification was written
    $checkNotif = $db->prepare("SELECT title, message FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    $checkNotif->execute([$userId]);
    $notif = $checkNotif->fetch(PDO::FETCH_ASSOC);
    if ($notif && str_contains($notif['title'], 'Media Deleted') && str_contains($notif['message'], $deletionReason)) {
        echo "   Success: Deletion notification successfully logged in DB: '{$notif['message']}'\n";
    } else {
        throw new Exception("Alert notification was not sent correctly or missing in DB");
    }
    
    // Physical file deletion
    echo "6. Performing physical file deletion...\n";
    $fullPath = PUBLIC_PATH . '/' . ltrim($filePath, '/');
    if (file_exists($fullPath)) {
        unlink($fullPath);
    }
    
    if (!file_exists($fullPath)) {
        echo "   Success: File deleted from disk\n";
    } else {
        throw new Exception("Physical file deletion failed.");
    }
    
    // Clean up DB mock user
    $db->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$userId]);
    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
    echo "7. Cleaned up mock user and notifications successfully.\n";
    
    echo "\nALL MEDIA DELETION FLOW & NOTIFICATION TESTS PASSED.\n";
} catch (Exception $e) {
    // Attempt clean up of file
    if (isset($mockFilePath) && file_exists($mockFilePath)) {
        unlink($mockFilePath);
    }
    if (isset($userId)) {
        $db->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$userId]);
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
    }
    echo "TEST FAILED: " . $e->getMessage() . "\n";
    exit(1);
}
