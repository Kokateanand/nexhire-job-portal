<?php
/**
 * NexHire - Image Optimization Integration Test
 * Verifies visually lossless image compression, WebP conversion, and bulk optimizer database tracking.
 */

define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminController.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
Session::start();
Session::set('user_role', ROLE_ADMIN);
Session::set('user_id', 1);

echo "=== Running Image Optimization & Bulk Optimizer Integration Tests ===\n";

// Exception class to catch AJAX JSON outputs
class OptAjaxResponseException extends Exception {
    public $responseData;
    public function __construct($data) {
        $this->responseData = $data;
        parent::__construct("Ajax JSON response triggered");
    }
}

// Subclass controller to intercept json outputs
class MockOptAdminController extends AdminController {
    protected function json(array $data, int $statusCode = 200): void {
        throw new OptAjaxResponseException($data);
    }
    protected function isAjax(): bool { return true; }
    protected function requireRole(string ...$roles): void {}
    protected function validateCsrf(): bool { return true; }
}

$db = getDB();
$adminId = (int)($db->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() ?: 1);
Session::set('user_id', $adminId);

// 1. Clean up database entries from previous runs to ensure fresh state
$db->exec("DELETE FROM optimized_images");

// Create temporary directory for testing if not exists
$testUploadDir = UPLOAD_PATH . '/test_opt';
if (!is_dir($testUploadDir)) {
    mkdir($testUploadDir, 0755, true);
}

// 2. Test GD Image WebP Upload Conversion
echo "1. Testing image upload conversion to WebP...\n";

// Generate a dummy JPG file
$dummyJpgPath = $testUploadDir . '/dummy_original.jpg';
$im = imagecreatetruecolor(2000, 1000); // Exceeds 1920px max dimension
$white = imagecolorallocate($im, 255, 255, 255);
imagefill($im, 0, 0, $white);
imagejpeg($im, $dummyJpgPath, 90);
imagedestroy($im);

assert(file_exists($dummyJpgPath), "Dummy original JPG file should exist");

$mockFileArray = [
    'name' => 'dummy_original.jpg',
    'type' => 'image/jpeg',
    'tmp_name' => $dummyJpgPath,
    'error' => UPLOAD_ERR_OK,
    'size' => filesize($dummyJpgPath)
];

// Temporarily enable optimizer settings
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_type) VALUES ('image_optimize_enabled', '1', 'text') ON DUPLICATE KEY UPDATE setting_value='1'");

$uploadResult = uploadFile($mockFileArray, 'test_opt', ['image/jpeg'], 5 * 1024 * 1024);

assert($uploadResult['success'] === true, "Upload should succeed: " . ($uploadResult['error'] ?? ''));
assert(str_ends_with($uploadResult['path'], '.webp'), "Uploaded file should have webp extension");

$finalPath = UPLOAD_PATH . '/' . $uploadResult['path'];
assert(file_exists($finalPath), "Converted WebP file should exist on disk");

// Inspect dimensions to verify aspect-ratio-locked scaling down below 1920px
$sizeInfo = getimagesize($finalPath);
assert($sizeInfo[0] <= 1920, "Width should be scaled down to 1920px or less");
assert($sizeInfo[1] <= 1920, "Height should be scaled down to 1920px or less");
// Ratio was 2000/1000 = 2. So if width became 1920, height should be 960
assert($sizeInfo[0] === 1920, "Width should be exactly 1920px");
assert($sizeInfo[1] === 960, "Height should be scaled proportionally to 960px");

echo "✅ Pass: GD Image WebP Upload Conversion & Aspect-Ratio Scaling\n";

// 3. Test db logging of optimized images on upload
$stmt = $db->prepare("SELECT COUNT(*) FROM optimized_images WHERE file_path = ? OR file_path = ?");
$stmt->execute([$uploadResult['path'], 'uploads/' . $uploadResult['path']]);
$dbLogged = (int)$stmt->fetchColumn();
assert($dbLogged >= 1, "Optimized image path should be logged in optimized_images table");

echo "✅ Pass: Database Logging on upload\n";

// Clean up uploaded WebP file
if (file_exists($finalPath)) {
    unlink($finalPath);
}
if (file_exists($dummyJpgPath)) {
    unlink($dummyJpgPath);
}

// 4. Test Bulk Optimizer (AJAX Controller action)
echo "2. Testing bulk optimizer endpoint...\n";

// Create an unoptimized PNG inside 0_test directory (sorted first before avatars)
$blogsDir = UPLOAD_PATH . '/0_test';
if (!is_dir($blogsDir)) {
    mkdir($blogsDir, 0755, true);
}
$unoptimizedPng = $blogsDir . '/old_unoptimized.png';
$imPng = imagecreatetruecolor(50, 50);
$red = imagecolorallocate($imPng, 255, 0, 0);
imagefill($imPng, 0, 0, $red);
imagepng($imPng, $unoptimizedPng, 0); // No compression (compression level 0)
imagedestroy($imPng);

$originalSize = filesize($unoptimizedPng);

// Run the bulk optimizer
$mockAdmin = new MockOptAdminController();
try {
    $_POST['csrf_token'] = 'mock_token';
    $mockAdmin->optimizeMedia();
    echo "❌ Fail: optimizeMedia did not output AJAX response\n";
    exit(1);
} catch (OptAjaxResponseException $e) {
    assert($e->responseData['success'] === true, "Bulk optimization response success should be true");
    assert($e->responseData['batch_size'] >= 1, "Should process at least 1 image");
    
    // Check if original PNG file size was reduced by png compression or WebP conversion
    clearstatcache();
    $webpCheck = preg_replace('/\.png$/i', '.webp', $unoptimizedPng);
    $newSize = file_exists($unoptimizedPng) ? filesize($unoptimizedPng) : (file_exists($webpCheck) ? filesize($webpCheck) : 0);
    assert($newSize <= $originalSize, "Compressed PNG/WebP file size should be equal or smaller");
    
    // Check if logged in DB
    $relPath = '0_test/old_unoptimized.png';
    $webpPath = '0_test/old_unoptimized.webp';
    $stmtOpt = $db->prepare("SELECT COUNT(*) FROM optimized_images WHERE file_path = ? OR file_path = ? OR file_path = ? OR file_path = ?");
    $stmtOpt->execute([$relPath, 'uploads/' . $relPath, $webpPath, 'uploads/' . $webpPath]);
    $isOptLogged = (bool)$stmtOpt->fetchColumn();
    assert($isOptLogged === true, "Optimized file should be logged in database");
    
    echo "✅ Pass: Bulk in-place image optimization batch process\n";
}

// Clean up PNG / WebP
if (file_exists($unoptimizedPng)) {
    unlink($unoptimizedPng);
}
$unoptimizedWebp = preg_replace('/\.png$/i', '.webp', $unoptimizedPng);
if (file_exists($unoptimizedWebp)) {
    unlink($unoptimizedWebp);
}
if (is_dir($blogsDir)) {
    @rmdir($blogsDir);
}

// 5. Test Bulk Deletion (AJAX Controller action)
echo "3. Testing bulk deletion endpoint...\n";

// Create two mock files in test_opt folder
if (!is_dir($testUploadDir)) {
    mkdir($testUploadDir, 0755, true);
}
$mockFile1 = $testUploadDir . '/bulk_del_1.png';
$mockFile2 = $testUploadDir . '/bulk_del_2.jpg';
file_put_contents($mockFile1, 'mock_content');
file_put_contents($mockFile2, 'mock_content');

assert(file_exists($mockFile1), "Mock file 1 should exist");
assert(file_exists($mockFile2), "Mock file 2 should exist");

// Run bulk deletion
try {
    $_POST['file_paths'] = json_encode([
        'uploads/test_opt/bulk_del_1.png',
        'uploads/test_opt/bulk_del_2.jpg'
    ]);
    $mockAdmin->deleteMediaBulk();
    echo "❌ Fail: deleteMediaBulk did not output AJAX response\n";
    exit(1);
} catch (OptAjaxResponseException $e) {
    assert($e->responseData['success'] === true, "Bulk deletion response success should be true");
    
    // Check files are deleted from disk
    clearstatcache();
    assert(!file_exists($mockFile1), "Mock file 1 should be deleted from disk");
    assert(!file_exists($mockFile2), "Mock file 2 should be deleted from disk");
    
    // Verify audit log entry exists in moderation_logs
    $stmtAudit = $db->prepare("SELECT COUNT(*) FROM moderation_logs WHERE reason = 'Bulk Cleanup (No notification sent)'");
    $stmtAudit->execute();
    $auditCount = (int)$stmtAudit->fetchColumn();
    assert($auditCount >= 2, "Should record audit logs for bulk deletions");
    
    echo "✅ Pass: Bulk media deletion without uploader notification\n";
}

// Clean up moderation_logs bulk entries
$db->exec("DELETE FROM moderation_logs WHERE reason = 'Bulk Cleanup (No notification sent)'");

if (is_dir($testUploadDir)) {
    foreach (glob($testUploadDir . '/*') as $f) {
        if (is_file($f)) @unlink($f);
    }
    @rmdir($testUploadDir);
}

// Clean up DB table
$db->exec("DELETE FROM optimized_images");

echo "=== All image optimization test cases completed successfully ===\n";
