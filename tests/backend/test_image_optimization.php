<?php
declare(strict_types=1);

/**
 * NexHire - Image Optimization & Bulk Media Cleanup Verification Suite
 * Runs strictly inside an isolated sandbox PUBLIC_PATH/UPLOAD_PATH so tracked
 * repository images (hero_*.webp, og-share.webp) are never mutated.
 */

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

$repoRoot = dirname(__DIR__, 2);
$uid = bin2hex(random_bytes(4));
$sandboxRoot = sys_get_temp_dir() . '/nh_imgopt_' . $uid;
@mkdir($sandboxRoot . '/public/uploads/test_opt', 0755, true);
@mkdir($sandboxRoot . '/public/uploads/0_test', 0755, true);
@mkdir($sandboxRoot . '/public/images', 0755, true);
@mkdir($sandboxRoot . '/writable/logs', 0755, true);

define('ROOT_PATH', $sandboxRoot);
define('APP_PATH', $repoRoot . '/app');
define('PUBLIC_PATH', $sandboxRoot . '/public');
define('VIEWS_PATH', $repoRoot . '/app/Views');
define('UPLOAD_PATH', $sandboxRoot . '/public/uploads');

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once $repoRoot . '/vendor/autoload.php';

require_once $repoRoot . '/app/Config/constants.php';
require_once $repoRoot . '/app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

require_once $repoRoot . '/app/Core/helpers.php';
require_once $repoRoot . '/app/Core/Session.php';
require_once $repoRoot . '/app/Core/Controller.php';
require_once $repoRoot . '/app/Controllers/AdminController.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
Session::start();

$pass = 0;
$fail = 0;

function assertImgOpt(bool $cond, string $msg): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$msg}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$msg}\n";
    }
}

class OptAjaxResponseException extends Exception {
    public array $responseData;
    public function __construct(array $data) {
        $this->responseData = $data;
        parent::__construct('Ajax JSON response triggered');
    }
}

class MockOptAdminController extends AdminController {
    protected function json(array $data, int $statusCode = 200): void {
        throw new OptAjaxResponseException($data);
    }
    protected function isAjax(): bool { return true; }
    protected function requireRole(string ...$roles): void {}
    protected function validateCsrf(): bool { return true; }
}

echo "=== Running Isolated Image Optimization & Bulk Optimizer Tests ===\n\n";

$db = getDB();
$adminId = (int)($db->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() ?: 1);
Session::set('user_role', ROLE_ADMIN);
Session::set('user_id', $adminId);
Session::set('admin_tier', 'super_admin');

$heroHashBefore = is_file($repoRoot . '/public/images/hero_premium.webp')
    ? hash_file('sha256', $repoRoot . '/public/images/hero_premium.webp')
    : '';

try {
    $db->exec("DELETE FROM optimized_images");

    // 1. GD Image WebP Upload Conversion & Aspect-Ratio Scaling (inside sandbox)
    $dummyJpgPath = UPLOAD_PATH . '/test_opt/dummy_original.jpg';
    $im = imagecreatetruecolor(2000, 1000);
    $white = imagecolorallocate($im, 255, 255, 255);
    imagefill($im, 0, 0, $white);
    imagejpeg($im, $dummyJpgPath, 90);
    imagedestroy($im);

    $db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_type) VALUES ('image_optimize_enabled', '1', 'text') ON DUPLICATE KEY UPDATE setting_value='1'");

    $uploadResult = uploadFile([
        'name' => 'dummy_original.jpg',
        'type' => 'image/jpeg',
        'tmp_name' => $dummyJpgPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($dummyJpgPath),
    ], 'test_opt', ['image/jpeg'], 5 * 1024 * 1024);

    assertImgOpt(!empty($uploadResult['success']), "Upload to sandbox succeeded");
    assertImgOpt(str_ends_with((string)($uploadResult['path'] ?? ''), '.webp'), "Uploaded JPG automatically converted to WebP");

    $finalPath = UPLOAD_PATH . '/' . ($uploadResult['path'] ?? '');
    $sizeInfo = is_file($finalPath) ? getimagesize($finalPath) : false;
    assertImgOpt(is_array($sizeInfo) && $sizeInfo[0] === 1920 && $sizeInfo[1] === 960, "Resized oversized 2000x1000 image to 1920x960 preserving aspect ratio");

    $stmt = $db->prepare("SELECT COUNT(*) FROM optimized_images WHERE file_path = ? OR file_path = ?");
    $stmt->execute([$uploadResult['path'] ?? '', 'uploads/' . ($uploadResult['path'] ?? '')]);
    assertImgOpt((int)$stmt->fetchColumn() >= 1, "Optimized upload path recorded in optimized_images table");

    // 2. Bulk Optimizer AJAX Endpoint inside sandbox
    $unoptimizedPng = UPLOAD_PATH . '/0_test/old_unoptimized.png';
    $imPng = imagecreatetruecolor(50, 50);
    $red = imagecolorallocate($imPng, 255, 0, 0);
    imagefill($imPng, 0, 0, $red);
    imagepng($imPng, $unoptimizedPng, 0);
    imagedestroy($imPng);
    $originalSize = filesize($unoptimizedPng);

    $mockAdmin = new MockOptAdminController();
    $optDone = false;
    try {
        $_POST['csrf_token'] = 'mock_token';
        $mockAdmin->optimizeMedia();
    } catch (OptAjaxResponseException $e) {
        $optDone = !empty($e->responseData['success']) && (int)($e->responseData['batch_size'] ?? 0) >= 1;
        clearstatcache();
        $webpCheck = preg_replace('/\.png$/i', '.webp', $unoptimizedPng);
        $newSize = file_exists($unoptimizedPng) ? filesize($unoptimizedPng) : (file_exists($webpCheck) ? filesize($webpCheck) : 0);
        assertImgOpt($newSize > 0 && $newSize <= $originalSize, "Bulk optimizer compressed/converted sandbox image cleanly ({$originalSize} -> {$newSize} bytes)");
    }
    assertImgOpt($optDone, "AdminController::optimizeMedia() completed sandbox batch");

    // 3. Bulk Deletion AJAX Endpoint inside sandbox
    $mockFile1 = UPLOAD_PATH . '/test_opt/bulk_del_1.png';
    $mockFile2 = UPLOAD_PATH . '/test_opt/bulk_del_2.jpg';
    file_put_contents($mockFile1, 'mock_content');
    file_put_contents($mockFile2, 'mock_content');

    $delDone = false;
    try {
        $_POST['file_paths'] = json_encode(['uploads/test_opt/bulk_del_1.png', 'uploads/test_opt/bulk_del_2.jpg']);
        $mockAdmin->deleteMediaBulk();
    } catch (OptAjaxResponseException $e) {
        $delDone = !empty($e->responseData['success']);
    }
    clearstatcache();
    assertImgOpt($delDone && !file_exists($mockFile1) && !file_exists($mockFile2), "AdminController::deleteMediaBulk() deleted sandbox assets cleanly");

    if ($heroHashBefore !== '') {
        $heroHashAfter = hash_file('sha256', $repoRoot . '/public/images/hero_premium.webp');
        assertImgOpt($heroHashBefore === $heroHashAfter, "Tracked repo asset public/images/hero_premium.webp remained untouched");
    }
} finally {
    $db->exec("DELETE FROM moderation_logs WHERE reason = 'Bulk Cleanup (No notification sent)'");
    $db->exec("DELETE FROM optimized_images");
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandboxRoot, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($sandboxRoot);
}

echo "\n========================================================\n";
echo " Image Optimization Summary: Passed={$pass}, Failed={$fail}\n";
echo "========================================================\n";
exit($fail > 0 ? 1 : 0);
