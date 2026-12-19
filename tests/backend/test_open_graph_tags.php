<?php
/**
 * NexHire - Open Graph & Social Sharing Protocol Behavioral Test Suite
 *
 * Verifies rendered Open Graph (ogp.me) and Twitter Card metadata over live HTTP
 * across public, blog article, auth, and authenticated dashboard pages, plus
 * SeoService::computeHeadTags() metadata resolution.
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/SeoService.php';

$passed = 0;
$failed = 0;
$testNum = 0;

function assertOgTest(bool $condition, string $description, string $detail = ''): void {
    global $passed, $failed, $testNum;
    $testNum++;
    if ($condition) {
        $passed++;
        echo "  [PASS] #{$testNum} - {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] #{$testNum} - {$description} " . ($detail ? "({$detail})" : "") . "\n";
    }
}

echo "====================================================================\n";
echo " NexHire Open Graph & Social Sharing Metadata Behavioral Test Suite\n";
echo "====================================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

// Seed a temporary published blog post to verify live article:* Open Graph tags
$adminId = (int)($db->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() ?: 1);
$blogCatId = (int)($db->query("SELECT id FROM blog_categories LIMIT 1")->fetchColumn() ?: 1);
$blogSlug = 'og-test-career-guide-' . bin2hex(random_bytes(4));
$db->prepare("INSERT INTO blogs (author_id, category_id, title, slug, excerpt, content, tags, status, created_at, updated_at) VALUES (?, ?, 'OG Test Career Guide', ?, 'Helpful social preview guide.', '<p>Detailed guide content.</p>', 'careers,interviews', 'published', NOW(), NOW())")
    ->execute([$adminId, $blogCatId, $blogSlug]);
$tmpBlogId = (int)$db->lastInsertId();
register_shutdown_function(static function () use ($db, $tmpBlogId): void {
    if ($tmpBlogId > 0) {
        try { $db->prepare("DELETE FROM blogs WHERE id = ?")->execute([$tmpBlogId]); } catch (\Throwable $e) {}
    }
});

// -------------------------------------------------------------
// 1. Live HTTP Open Graph & Twitter Cards on Homepage (main.php)
// -------------------------------------------------------------
echo "1. Testing Live Rendered Open Graph & Twitter Tags on /...\n";
$homeRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/');
assertOgTest($homeRes['code'] === 200, "GET / returns HTTP 200", "HTTP {$homeRes['code']}");
$homeHtml = $homeRes['body'];

foreach (['og:site_name', 'og:type', 'og:locale', 'og:url', 'og:title', 'og:description', 'og:image', 'og:image:secure_url', 'og:image:type', 'og:image:alt'] as $prop) {
    assertOgTest((bool)preg_match('/<meta\s+property="' . preg_quote($prop, '/') . '"\s+content="[^"]+"/i', $homeHtml), "Live / emits {$prop}");
}
assertOgTest(str_contains($homeHtml, '<meta property="og:image:width" content="1200">'), "Live / specifies 1200px og:image:width");
assertOgTest(str_contains($homeHtml, '<meta property="og:image:height" content="630">'), "Live / specifies 630px og:image:height");
assertOgTest(str_contains($homeHtml, '<meta name="twitter:card" content="summary_large_image">'), "Live / enforces summary_large_image Twitter card");
foreach (['twitter:url', 'twitter:title', 'twitter:description', 'twitter:image', 'twitter:image:alt'] as $twName) {
    assertOgTest((bool)preg_match('/<meta\s+name="' . preg_quote($twName, '/') . '"\s+content="[^"]+"/i', $homeHtml), "Live / emits {$twName}");
}

// -------------------------------------------------------------
// 2. Live HTTP Article Extensions on /blogs/{slug}
// -------------------------------------------------------------
echo "\n2. Testing Live Article Extensions on /blogs/{$blogSlug}...\n";
$blogRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/blogs/' . $blogSlug);
assertOgTest($blogRes['code'] === 200, "GET /blogs/{$blogSlug} returns HTTP 200", "HTTP {$blogRes['code']}");
$blogHtml = $blogRes['body'];
assertOgTest(str_contains($blogHtml, '<meta property="og:type" content="article">'), "Blog detail emits og:type=article");
foreach (['article:published_time', 'article:modified_time', 'article:author', 'article:section', 'article:tag'] as $artProp) {
    assertOgTest((bool)preg_match('/<meta\s+property="' . preg_quote($artProp, '/') . '"\s+content="[^"]+"/i', $blogHtml), "Live blog detail emits {$artProp}");
}

// -------------------------------------------------------------
// 3. Live HTTP Open Graph Tags on Auth (/login) & Dashboard (/seeker/dashboard)
// -------------------------------------------------------------
echo "\n3. Testing Live Auth & Dashboard Open Graph Tags...\n";
$loginRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login');
assertOgTest($loginRes['code'] === 200, "GET /login returns HTTP 200", "HTTP {$loginRes['code']}");
$loginHtml = $loginRes['body'];
foreach (['og:site_name', 'og:title', 'og:description', 'og:image'] as $prop) {
    assertOgTest((bool)preg_match('/<meta\s+property="' . preg_quote($prop, '/') . '"\s+content="[^"]+"/i', $loginHtml), "Live /login emits {$prop}");
}
assertOgTest(str_contains($loginHtml, '<meta property="og:type" content="website">'), "Live /login emits og:type=website");
assertOgTest(str_contains($loginHtml, '<meta property="og:image:width" content="1200">'), "Live /login specifies 1200px og:image:width");
assertOgTest(str_contains($loginHtml, '<meta name="twitter:card" content="summary_large_image">'), "Live /login specifies summary_large_image Twitter card");

$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$dashRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/dashboard', 'GET', null, [], $seekerJar);
assertOgTest($dashRes['code'] === 200, "GET /seeker/dashboard returns HTTP 200", "HTTP {$dashRes['code']}");
$dashHtml = $dashRes['body'];
foreach (['og:site_name', 'og:title', 'og:description', 'og:image'] as $prop) {
    assertOgTest((bool)preg_match('/<meta\s+property="' . preg_quote($prop, '/') . '"\s+content="[^"]+"/i', $dashHtml), "Live /seeker/dashboard emits {$prop}");
}
assertOgTest(str_contains($dashHtml, '<meta property="og:type" content="website">'), "Live /seeker/dashboard emits og:type=website");

// -------------------------------------------------------------
// 4. Testing SeoService Open Graph Overrides
// -------------------------------------------------------------
echo "\n4. Testing SeoService Open Graph Overrides...\n";
$mockSeoMeta = [
    'seo_title' => 'Standard SEO Title',
    'meta_description' => 'Standard Description',
    'og_title' => 'Custom Social Share Title',
    'og_description' => 'Custom Social Share Description',
    'og_image' => 'https://example.com/social-preview.png',
];

$headTags = \App\Services\SeoService::computeHeadTags($mockSeoMeta, 'Default Title', 'Default Desc');
assertOgTest($headTags['og_title'] === 'Custom Social Share Title', "SeoService extracts custom og_title override");
assertOgTest($headTags['og_description'] === 'Custom Social Share Description', "SeoService extracts custom og_description override");
assertOgTest($headTags['share_image'] === 'https://example.com/social-preview.png', "SeoService extracts custom og_image URL");

$fallbackSeoMeta = [
    'seo_title' => 'Only Title Present',
    'meta_description' => 'Only Description Present',
];
$fallbackTags = \App\Services\SeoService::computeHeadTags($fallbackSeoMeta, 'Default Title', 'Default Desc');
assertOgTest($fallbackTags['og_title'] === 'Only Title Present', "SeoService falls back to seo_title when og_title is empty");
assertOgTest($fallbackTags['og_description'] === 'Only Description Present', "SeoService falls back to meta_description when og_description is empty");

echo "\n====================================================================\n";
echo " Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    echo "VERDICT: FAIL - {$failed} Open Graph check(s) failed.\n";
    exit(1);
} else {
    echo "VERDICT: PASS - 100% of Open Graph & Twitter Card tags verified.\n";
    exit(0);
}
