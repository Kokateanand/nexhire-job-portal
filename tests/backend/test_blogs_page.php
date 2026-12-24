<?php
require_once dirname(__DIR__) . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
$db = getDB();

$srv = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$blogsBaseUrl = rtrim($srv['baseUrl'], '/');

function updateSettings($columns, $rows) {
    global $db;
    $stmt = $db->prepare("
        INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type)
        VALUES (?, ?, 'general', 'text')
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");
    $stmt->execute(['blog_columns', (string)$columns]);
    $stmt->execute(['blog_rows', (string)$rows]);
    Cache::forget('site_settings_all');
    echo "\n[Test Config] Updated settings: blog_columns = $columns, blog_rows = $rows\n";
}

function inspectPage($url, int $expectedCols, int $minCards, bool $expectNext = false, bool $expectPrev = false) {
    $ctx = stream_context_create(['http' => ['timeout' => 5]]);
    $html = @file_get_contents($url, false, $ctx);
    if ($html === false || empty($html)) {
        echo "  [FAIL] Failed to fetch {$url}\n";
        return false;
    }
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    // Inspect card matches
    $nodes = $xpath->query("//div[contains(@class, 'news-blog-card-item')]");
    echo "  Card matches: " . $nodes->length . "\n";
    foreach ($nodes as $i => $node) {
        $titles = $xpath->query(".//h3", $node);
        if ($titles->length > 0) {
            echo "    Card " . ($i + 1) . ": " . trim($titles->item(0)->textContent) . "\n";
        }
    }

    // Check if previous/next links exist
    $prev = $xpath->query("//a[contains(., 'Previous')]");
    $next = $xpath->query("//a[contains(., 'Next')]");
    echo "  Prev button: " . ($prev->length > 0 ? "Present" : "Absent") . "\n";
    echo "  Next button: " . ($next->length > 0 ? "Present" : "Absent") . "\n";

    // Inspect columns class on refactored blogs grid and CSS rule in pages-blogs.css
    $actualCols = null;
    $gridNodes = $xpath->query("//div[contains(@class, 'news-blog-grid')]");
    if ($gridNodes->length > 0) {
        $gridCls = (string)$gridNodes->item(0)->attributes->getNamedItem('class')?->nodeValue;
        if (preg_match('/news-blog-grid--cols-(\d+)/', $gridCls, $matches)) {
            $actualCols = (int)$matches[1];
            echo "  CSS Grid Modifier Class cols: {$actualCols}\n";
        }
    }
    if ($actualCols === null && preg_match('/\.news-blog-grid\s*\{\s*display:\s*grid;\s*grid-template-columns:\s*repeat\(([^,]+),/i', $html, $matches)) {
        $actualCols = (int)trim($matches[1]);
        echo "  CSS Grid Template Columns repeat: {$actualCols}\n";
    } elseif ($actualCols === null) {
        echo "  CSS Grid Template Columns: Not found in styles or class\n";
    }

    $pageOk = ($actualCols === $expectedCols) && ($nodes->length >= $minCards);
    if ($expectNext && $next->length === 0) $pageOk = false;
    if ($expectPrev && $prev->length === 0) $pageOk = false;
    if (!$pageOk) {
        echo "  [FAIL] Assertion mismatch on {$url}\n";
    }
    return $pageOk;
}

// Seed 3 temporary published blogs so pagination + columns test reliably
$authorId = (int)$db->query("SELECT id FROM users WHERE status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
$catId = $db->query("SELECT id FROM blog_categories ORDER BY id ASC LIMIT 1")->fetchColumn();
$catId = $catId ? (int)$catId : null;
$seededIds = [];
for ($b = 1; $b <= 3; $b++) {
    $slug = 'e2e-blog-grid-test-' . $b . '-' . uniqid();
    $stBlog = $db->prepare("INSERT INTO blogs (title, slug, content, excerpt, author_id, category_id, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 'published', NOW(), NOW())");
    $stBlog->execute(["Grid Test Article #{$b}", $slug, "<p>Test content {$b}</p>", "Excerpt {$b}", $authorId, $catId]);
    $seededIds[] = (int)$db->lastInsertId();
}

$ok = true;
try {
    // 1. Test 2 columns by 1 row (Total 2 per page -> page 1 has 2 + Next, page 2 has >=1 + Prev)
    updateSettings(2, 1);
    $ok = inspectPage($blogsBaseUrl . '/blogs?page=1', 2, 2, true, false) && $ok;
    $ok = inspectPage($blogsBaseUrl . '/blogs?page=2', 2, 1, false, true) && $ok;

    // 2. Test 3 columns by 3 rows (Total 9 per page)
    updateSettings(3, 3);
    $ok = inspectPage($blogsBaseUrl . '/blogs?page=1', 3, 3, false, false) && $ok;

} finally {
    if (!empty($seededIds)) {
        $in = implode(',', array_map('intval', $seededIds));
        $db->exec("DELETE FROM blogs WHERE id IN ({$in})");
    }
    updateSettings(3, 3);
    echo "[Cleanup] Removed temporary blog posts and restored default settings.\n";
}
exit($ok ? 0 : 1);
