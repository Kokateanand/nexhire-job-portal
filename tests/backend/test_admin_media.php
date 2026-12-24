<?php
declare(strict_types=1);

/**
 * NexHire - Verification Test Suite for Admin Media Library
 * Exercises AdminController::media() inside an isolated sandbox UPLOAD_PATH
 * and verifies authenticated HTTP GET /admin/media rendering.
 */

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

$repoRoot = dirname(__DIR__, 2);
$uid = bin2hex(random_bytes(4));
$sandboxRoot = sys_get_temp_dir() . '/nh_media_sandbox_' . $uid;
@mkdir($sandboxRoot . '/public/uploads/blogs', 0755, true);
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
require_once $repoRoot . '/app/Core/Model.php';
require_once $repoRoot . '/app/Core/Controller.php';
require_once $repoRoot . '/app/Services/AdminScopeService.php';
require_once $repoRoot . '/app/Controllers/AdminController.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$pass = 0;
$fail = 0;

function assertMedia(bool $cond, string $msg): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$msg}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$msg}\n";
    }
}

class TestAdminMediaController extends AdminController {
    public string $renderedView = '';
    public array $renderedData = [];

    protected function requireRole(string ...$roles): void {}

    protected function view(string $viewPath, array $data = [], string $layout = 'main'): void {
        $this->renderedView = $viewPath;
        $this->renderedData = $data;
    }
}

echo "=== NexHire Admin Media Library E2E Test Suite ===\n\n";

try {
    $db = getDB();
    $adminRow = $db->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $adminId = (int)($adminRow['id'] ?? 1);
    $_SESSION['user_id'] = $adminId;
    $_SESSION['user_role'] = ROLE_ADMIN;
    $_SESSION['admin_tier'] = 'super_admin';
    $_SESSION['logged_in'] = true;

    // Seed isolated PNG file inside sandbox uploads/blogs/
    $mockPng = UPLOAD_PATH . '/blogs/mock_test_image_' . $uid . '.png';
    $im = imagecreatetruecolor(16, 16);
    imagepng($im, $mockPng);
    imagedestroy($im);
    file_put_contents(UPLOAD_PATH . '/.htaccess', "Options -Indexes -ExecCGI\nphp_flag engine off\n");

    $ctrl = new TestAdminMediaController();
    $ctrl->media();

    $files = $ctrl->renderedData['files'] ?? [];
    $paths = array_column($files, 'name');
    assertMedia($ctrl->renderedView === 'admin.media', "AdminController::media() targets admin.media view");
    assertMedia(in_array(basename($mockPng), $paths, true), "AdminController::media() indexes sandbox PNG asset while skipping .htaccess");
    assertMedia(!in_array('.htaccess', $paths, true), "AdminController::media() hides dotfile .htaccess guards from media gallery");

    // Live HTTP verification of /admin/media
    $srv = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
    $baseUrl = $srv['baseUrl'];
    $guestRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/media');
    assertMedia($guestRes['code'] === 302 || $guestRes['code'] === 401 || $guestRes['code'] === 403, "Unauthenticated GET /admin/media fails closed (HTTP {$guestRes['code']})");

    $adminJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');
    $httpRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/media', 'GET', null, [], $adminJar);
    if (file_exists($adminJar)) {
        @unlink($adminJar);
    }
    assertMedia(
        $httpRes['code'] === 200 && str_contains($httpRes['body'], 'Media') && !str_contains($httpRes['body'], 'Fatal error'),
        "Authenticated Super-Admin GET /admin/media returns HTTP 200 without fatal errors"
    );
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandboxRoot, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($sandboxRoot);
}

echo "\n========================================================\n";
echo " Admin Media Summary: Passed={$pass}, Failed={$fail}\n";
echo "========================================================\n";
exit($fail > 0 ? 1 : 0);
