<?php
/**
 * NexHire - Test Blog Post Controller Submission
 */
if (!function_exists('__')) {
    function __(string $key, array $replace = []): string {
        return $key;
    }
}

require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminController.php';

// Setup fake session for an actual active Admin user
$db = getDB();
$adminRow = $db->query("SELECT id, COALESCE(session_version, 1) AS sv FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$adminRow) {
    fwrite(STDERR, "[FAIL] No active admin user found in database.\n");
    exit(1);
}
$catId = (int)($db->query("SELECT id FROM blog_categories ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);

Session::start();
$_SESSION['logged_in'] = true;
$_SESSION['user_id'] = (int)$adminRow['id'];
$_SESSION['user_role'] = 'admin';
$_SESSION['role'] = 'admin';
$_SESSION['user_status'] = 'active';
$_SESSION['session_version'] = (int)$adminRow['sv'];

$_SERVER['REQUEST_URI'] = '/admin/cms/blogs/add';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['_csrf_token'] = csrf_token();
$_POST['title'] = 'Test Post Headline';
$_POST['content'] = '<p>This is test content containing <strong>HTML</strong> tags and other elements.</p>';
$_POST['excerpt'] = 'This is a test excerpt.';
$_POST['tags'] = 'test,blog,post';
$_POST['status'] = 'published';
$_POST['category_id'] = $catId;

class TestAdminBlogController extends AdminController {
    public ?string $redirectUrl = null;
    protected function redirect(string $url): void {
        $this->redirectUrl = $url;
    }
}

// Register emergency shutdown cleanup to guarantee no test records leak
register_shutdown_function(function() {
    try {
        $db = getDB();
        $db->exec("DELETE FROM blogs WHERE title = 'Test Post Headline'");
    } catch (\Throwable $e) {}
});

// Instantiate controller and call addBlog
$admin = new TestAdminBlogController();
try {
    $admin->addBlog();
    echo "addBlog() finished execution.\n";
} catch (Exception $e) {
    echo "Exception during addBlog(): " . $e->getMessage() . "\n";
}

// Fetch latest post to verify it was inserted correctly
$db = getDB();
$stmt = $db->query("SELECT * FROM blogs ORDER BY id DESC LIMIT 1");
$post = $stmt->fetch();

echo "Latest Post in DB:\n";
print_r($post);

// Clean up test post to avoid polluting database and UI news feeds
$insertedOk = ($post && !empty($post['id']) && $post['title'] === 'Test Post Headline');
if ($insertedOk) {
    $db->prepare("DELETE FROM blogs WHERE id = ?")->execute([$post['id']]);
    echo "[Cleanup] Test blog post ID {$post['id']} successfully removed.\n";
    exit(0);
}
echo "[FAIL] Test blog post was not inserted.\n";
exit(1);

