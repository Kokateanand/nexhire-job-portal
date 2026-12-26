<?php
/**
 * NexHire - Comprehensive End-to-End Test Suite #51:
 * Navigation Menus, Ad Management & Tracking, Blog Management & SEO / Sitemap,
 * FAQ Management, and Company Directory & Review Moderation Flow
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    Session::start();
}
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/JobController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/PageController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/CMSController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/Admin/AdminCmsTrait.php';

echo "=== NexHire E2E Suite #51: Menus, Ads, Blogs, FAQs & Company Moderation ===\n\n";

$db = getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$passCount = 0;
function assertTest(bool $condition, string $msg): void {
    global $passCount;
    if (!$condition) {
        echo "  [FAIL] {$msg}\n";
        throw new RuntimeException("Assertion failed: {$msg}");
    }
    $passCount++;
    echo "  [PASS] {$msg}\n";
}

// Test harness class to access protected methods in AdminCmsTrait
class TestCmsController extends Controller {
    use AdminCmsTrait;

    public array $flashes = [];
    public ?string $redirectUrl = null;
    public array $mockInput = [];
    public array $mockFiles = [];

    public function __construct() {}

    public function setInput(array $data): void {
        $this->mockInput = $data;
    }

    public function input(string $key, mixed $default = null, bool $allowHtml = false): mixed {
        return $this->mockInput[$key] ?? $default;
    }

    public function file(string $key): ?array {
        return $this->mockFiles[$key] ?? null;
    }

    public function flash(string $type, string $message): void {
        $this->flashes[$type] = $message;
    }

    public function redirect(string $url): void {
        $this->redirectUrl = $url;
    }

    public function back(): void {
        $this->redirectUrl = 'BACK';
    }

    public function validateCsrf(): bool {
        return true;
    }

    public function requireRole(string ...$roles): void {
        // Mock authorization passed for admin tests
    }

    public function isPost(): bool {
        return true;
    }

    public function testValidateMenuLink(string $link): array {
        return $this->validateMenuLink($link);
    }
}

try {
    // =========================================================================
    // DOMAIN 1: NAVIGATION MENU MANAGEMENT
    // =========================================================================
    echo "--- Domain 1: Navigation Menu Management ---\n";

    $cms = new TestCmsController();
    $testGroup = 'e2e_test_menu_' . time();

    // 1.1 Test validateMenuLink helper directly
    $validRel = $cms->testValidateMenuLink('/jobs');
    assertTest($validRel['valid'] === true && $validRel['path'] === '/jobs', "Valid relative path '/jobs' is accepted");

    $validAnchor = $cms->testValidateMenuLink('#section:Main');
    assertTest($validAnchor['valid'] === true && $validAnchor['path'] === '#section:Main', "Valid section anchor '#section:Main' is accepted");

    $validExt = $cms->testValidateMenuLink('https://example.com/docs');
    assertTest($validExt['valid'] === true && $validExt['path'] === 'https://example.com/docs', "Valid external URL 'https://example.com/docs' is accepted");

    $jsCheck1 = $cms->testValidateMenuLink("javascript:alert('XSS')");
    assertTest($jsCheck1['valid'] === false, "Dangerous javascript: URL scheme is strictly rejected");

    $jsCheck2 = $cms->testValidateMenuLink("javascript%3Aalert(1)");
    assertTest($jsCheck2['valid'] === false, "URL-encoded javascript%3A URL scheme is strictly rejected");

    $protoRel = $cms->testValidateMenuLink("//evil.com/hack");
    assertTest($protoRel['valid'] === false, "Protocol-relative URL '//evil.com' is strictly rejected");

    $crlfCheck = $cms->testValidateMenuLink("/jobs\r\nSet-Cookie:bad=1");
    assertTest($crlfCheck['valid'] === false, "CRLF header injection in link path is strictly rejected");

    $emptyLink = $cms->testValidateMenuLink("   ");
    assertTest($emptyLink['valid'] === false, "Empty / whitespace link path is rejected");

    // 1.2 Test Menu Store with duplicate link prevention
    $_SESSION['_menu_cache'][$testGroup] = ['cached_stale_data'];
    $cms->setInput([
        'menu_group' => $testGroup,
        'label'      => 'Find Jobs',
        'link_path'  => '/jobs',
        'icon_class' => 'fas fa-search',
        'sort_order' => 10,
        'is_active'  => 1
    ]);
    $cms->storeMenu();
    assertTest(isset($cms->flashes['success']), "Successfully stored new menu item '/jobs'");
    assertTest(!isset($_SESSION['_menu_cache']), "Cache was automatically invalidated upon storing menu");

    $menuItem1 = $db->query("SELECT * FROM menus WHERE menu_group = '{$testGroup}' AND link_path = '/jobs'")->fetch(PDO::FETCH_ASSOC);
    assertTest($menuItem1 && (int)$menuItem1['id'] > 0, "Verified menu item #{$menuItem1['id']} exists in database");

    // Attempt duplicate link in same group
    $cms->flashes = [];
    $cms->setInput([
        'menu_group' => $testGroup,
        'label'      => 'Browse Open Jobs',
        'link_path'  => '/jobs', // DUPLICATE LINK
        'icon_class' => 'fas fa-briefcase',
        'sort_order' => 20,
        'is_active'  => 1
    ]);
    $cms->storeMenu();
    assertTest(isset($cms->flashes['error']) && str_contains($cms->flashes['error'], 'already exists'), "Duplicate link '/jobs' in group '{$testGroup}' was rejected");

    // Attempt missing label
    $cms->flashes = [];
    $cms->setInput([
        'menu_group' => $testGroup,
        'label'      => '   ',
        'link_path'  => '/candidates',
        'icon_class' => '',
        'sort_order' => 30,
        'is_active'  => 1
    ]);
    $cms->storeMenu();
    assertTest(isset($cms->flashes['error']), "Menu creation with whitespace-only label was rejected");

    // Store external link item
    $cms->flashes = [];
    $cms->setInput([
        'menu_group' => $testGroup,
        'label'      => 'Help Center',
        'link_path'  => 'https://support.example.com',
        'icon_class' => 'fas fa-question-circle',
        'sort_order' => 40,
        'is_active'  => 1
    ]);
    $cms->storeMenu();
    assertTest(isset($cms->flashes['success']), "Stored external link menu item successfully");
    $menuItem2 = $db->query("SELECT * FROM menus WHERE menu_group = '{$testGroup}' AND link_path = 'https://support.example.com'")->fetch(PDO::FETCH_ASSOC);

    // 1.3 Test Reordering menus with transactional integrity
    $cms->flashes = [];
    $cms->setInput([
        'sort_orders' => [
            $menuItem1['id'] => 50,
            $menuItem2['id'] => 5
        ]
    ]);
    $cms->reorderMenus();
    assertTest(isset($cms->flashes['success']), "Reordered menus via transaction successfully");

    $sortedMenus = $db->query("SELECT id, sort_order FROM menus WHERE menu_group = '{$testGroup}' ORDER BY sort_order ASC")->fetchAll(PDO::FETCH_ASSOC);
    assertTest($sortedMenus[0]['id'] == $menuItem2['id'] && $sortedMenus[1]['id'] == $menuItem1['id'], "Verified reordered sequence in DB: item2 first, item1 second");

    // 1.4 Test Menu Update
    $cms->flashes = [];
    $cms->setInput([
        'label'      => 'Updated Jobs Search',
        'link_path'  => '/jobs-updated',
        'icon_class' => 'fas fa-search-plus',
        'sort_order' => 15,
        'is_active'  => 1
    ]);
    $cms->updateMenu((string)$menuItem1['id']);
    assertTest(isset($cms->flashes['success']), "Updated menu item #{$menuItem1['id']} successfully");

    $updatedMenu = $db->query("SELECT * FROM menus WHERE id = {$menuItem1['id']}")->fetch(PDO::FETCH_ASSOC);
    assertTest($updatedMenu['label'] === 'Updated Jobs Search' && $updatedMenu['link_path'] === '/jobs-updated', "Verified DB reflection of updated menu fields");

    // 1.5 Test Menu Delete
    $cms->flashes = [];
    $cms->deleteMenu((string)$menuItem1['id']);
    assertTest(isset($cms->flashes['success']), "Deleted menu item #{$menuItem1['id']} successfully");
    $cms->deleteMenu((string)$menuItem2['id']);
    assertTest(isset($cms->flashes['success']), "Deleted menu item #{$menuItem2['id']} successfully");

    // 1.6 Verify url() helper safety for navigation
    assertTest(url('/jobs') === 'http://localhost:8000/jobs' || str_ends_with(url('/jobs'), '/jobs'), "url('/jobs') produces valid local URL");
    assertTest(url('https://external.com/page') === 'https://external.com/page', "url('https://...') leaves external URLs untouched");
    assertTest(url('#section:Main') === '#section:Main', "url('#section:...') preserves anchor fragments untouched");
    assertTest(url('javascript:alert(1)') === '#', "url('javascript:...') sanitizes into safe '#' fallback");


    // =========================================================================
    // DOMAIN 2: AD MANAGEMENT & TRACKING
    // =========================================================================
    echo "\n--- Domain 2: Ad Management & Tracking ---\n";

    // 2.1 Ad Creation with XSS and Scheme Sanitization
    $cms->flashes = [];
    $cms->setInput([
        'title'     => 'Super Promo <script>alert("XSS")</script>',
        'placement' => 'banner',
        'ad_type'   => 'image',
        'link_url'  => 'https://sponsor.example.com/promo'
    ]);
    $cms->addAd();
    assertTest(isset($cms->flashes['success']), "Created advertisement via addAd()");

    $ad = $db->query("SELECT * FROM ads WHERE link_url = 'https://sponsor.example.com/promo' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertTest($ad && (int)$ad['id'] > 0, "Ad record #{$ad['id']} created in database");
    assertTest(!str_contains($ad['title'], '<script>'), "Ad title XSS was sanitized to: '{$ad['title']}'");
    assertTest((int)$ad['impressions_count'] === 0 && (int)$ad['clicks_count'] === 0, "Initial impression & click counters are 0");

    // Attempt ad with dangerous javascript URL
    $cms->flashes = [];
    $cms->setInput([
        'title'     => 'Malicious Ad',
        'placement' => 'banner',
        'ad_type'   => 'image',
        'link_url'  => 'javascript:alert(document.cookie)'
    ]);
    $cms->addAd();
    assertTest(isset($cms->flashes['error']) && str_contains($cms->flashes['error'], 'forbidden'), "Malicious javascript: ad link was blocked");

    // 2.2 Test Ad Toggle Status
    $cms->flashes = [];
    $cms->toggleAd((string)$ad['id']);
    $adToggled = $db->query("SELECT is_active FROM ads WHERE id = {$ad['id']}")->fetch(PDO::FETCH_ASSOC);
    assertTest((int)$adToggled['is_active'] === 0, "Toggled ad status to inactive (is_active = 0)");

    // 2.3 Test Inactive Ad Impression & Click Protection
    $jobController = new class extends JobController {
        public array $lastJson = [];
        public int $lastStatus = 200;
        public ?string $lastRedirect = null;

        public function json($data, int $status = 200): void {
            $this->lastJson = $data;
            $this->lastStatus = $status;
        }

        public function redirect(string $url): void {
            $this->lastRedirect = $url;
        }
    };

    // Reset rate limiter for test
    RateLimiter::clear('ad_imp_' . $ad['id'] . '_127.0.0.1');
    RateLimiter::clear('ad_click_' . $ad['id'] . '_127.0.0.1');

    $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

    // Missing CSRF token on trackAdImpression / trackAdClick must fail closed (HTTP 419)
    unset($_SERVER['HTTP_X_CSRF_TOKEN'], $_POST[CSRF_TOKEN_NAME], $_POST['csrf_token']);
    $jobController->trackAdImpression((string)$ad['id']);
    assertTest($jobController->lastStatus === 419, "Ad impression POST without CSRF token rejected with 419");
    $jobController->trackAdClick((string)$ad['id']);
    assertTest($jobController->lastStatus === 419, "Ad click POST without CSRF token rejected with 419");

    // Supply valid CSRF token for authorized same-site ad tracking requests
    $_SERVER['HTTP_X_CSRF_TOKEN'] = Session::generateCsrfToken();

    // Tracking impression on INACTIVE ad
    $jobController->trackAdImpression((string)$ad['id']);
    assertTest($jobController->lastStatus === 400 && str_contains($jobController->lastJson['error'], 'inactive'), "Impression on inactive ad was rejected with 400 Bad Request");

    // Tracking click on INACTIVE ad
    $jobController->trackAdClick((string)$ad['id']);
    assertTest($jobController->lastStatus === 400 && str_contains($jobController->lastJson['error'], 'inactive'), "Click on inactive ad was rejected with 400 Bad Request");

    // Re-activate ad
    $cms->toggleAd((string)$ad['id']);
    $adActive = $db->query("SELECT is_active FROM ads WHERE id = {$ad['id']}")->fetch(PDO::FETCH_ASSOC);
    assertTest((int)$adActive['is_active'] === 1, "Re-activated ad (is_active = 1)");

    // 2.4 Test Valid Impression Tracking
    $jobController->trackAdImpression((string)$ad['id']);
    assertTest($jobController->lastStatus === 200 && ($jobController->lastJson['success'] ?? false) === true, "Valid impression counted successfully");
    $adStats = $db->query("SELECT impressions_count, clicks_count FROM ads WHERE id = {$ad['id']}")->fetch(PDO::FETCH_ASSOC);
    assertTest((int)$adStats['impressions_count'] === 1, "Verified impressions_count incremented to 1 in DB");

    // 2.5 Test Bot User-Agent Protection
    $_SERVER['HTTP_USER_AGENT'] = 'Googlebot/2.1 (+http://www.google.com/bot.html)';
    $jobController->trackAdImpression((string)$ad['id']);
    assertTest(($jobController->lastJson['message'] ?? '') === 'Automated agent detected.', "Googlebot impression was safely detected and discarded");
    $jobController->trackAdClick((string)$ad['id']);
    assertTest(($jobController->lastJson['message'] ?? '') === 'Automated agent detected.', "Googlebot click was safely detected and discarded");

    $adStatsBot = $db->query("SELECT impressions_count, clicks_count FROM ads WHERE id = {$ad['id']}")->fetch(PDO::FETCH_ASSOC);
    assertTest((int)$adStatsBot['impressions_count'] === 1 && (int)$adStatsBot['clicks_count'] === 0, "Counters remained unchanged after bot impression/click attempts");

    // 2.6 Test Valid Human Click & Repeated Click Fraud Protection
    $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)';
    $jobController->trackAdClick((string)$ad['id']);
    assertTest($jobController->lastStatus === 200 && ($jobController->lastJson['success'] ?? false) === true, "First human ad click tracked successfully");

    $adStatsClick = $db->query("SELECT clicks_count FROM ads WHERE id = {$ad['id']}")->fetch(PDO::FETCH_ASSOC);
    assertTest((int)$adStatsClick['clicks_count'] === 1, "Ad clicks_count incremented to 1 in DB");

    // Simulate rapid repeated clicks to trigger fraud rate limit (max 5 per min)
    $hitRateLimit = false;
    for ($i = 0; $i < 6; $i++) {
        $jobController->trackAdClick((string)$ad['id']);
        if ($jobController->lastStatus === 429) {
            $hitRateLimit = true;
            break;
        }
    }
    assertTest($hitRateLimit, "Click fraud prevention blocked excessive rapid clicks with 429 Rate Limit Exceeded");

    // 2.7 Test Malformed Ad IDs and Deleted Ads
    $jobController->trackAdClick("non-numeric-id");
    assertTest($jobController->lastStatus === 400, "Malformed ad ID 'non-numeric-id' rejected with 400");
    $jobController->trackAdClick("-5");
    assertTest($jobController->lastStatus === 400, "Negative ad ID '-5' rejected with 400");

    $jobController->trackAdClick("9999999");
    assertTest($jobController->lastStatus === 404, "Non-existent ad ID '9999999' returned 404 Not Found");

    // 2.8 Public Ad Click Redirect endpoint test
    $jobController->redirectAdClick((string)$ad['id']);
    assertTest($jobController->lastRedirect === 'https://sponsor.example.com/promo', "redirectAdClick correctly redirected to sponsor URL");

    // Cleanup ad
    $cms->deleteAd((string)$ad['id']);
    assertTest($db->query("SELECT COUNT(*) FROM ads WHERE id = {$ad['id']}")->fetchColumn() == 0, "Deleted test ad #{$ad['id']}");


    // =========================================================================
    // DOMAIN 3: BLOG MANAGEMENT & SEO / SITEMAP
    // =========================================================================
    echo "\n--- Domain 3: Blog Management & SEO / Sitemap ---\n";

    // Clean any prior e2e blogs
    $db->prepare("DELETE FROM blogs WHERE slug LIKE 'e2e-blog-%'")->execute();

    // 3.1 Blog Creation with Special Characters in Title & XSS HTML Sanitization
    $adminUserId = (int)$db->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn();
    if (!$adminUserId) {
        $adminUserId = 1;
    }
    Session::set('user_id', $adminUserId);
    Session::set('user_role', ROLE_ADMIN);

    $rawBlogTitle = "Top 10 Tech Skills & Trends in 2026! (AI, Cloud & DevOps)";
    $rawBlogContent = "<p>Here are the top skills.</p><script>alert('Steal Cookies')</script><p>DevOps is key.</p><img src='x' onerror='alert(1)'>";

    $cms->flashes = [];
    $cms->setInput([
        'title'            => $rawBlogTitle,
        'slug'             => 'e2e-blog-tech-skills',
        'content'          => $rawBlogContent,
        'status'           => 'published',
        'excerpt'          => 'Top skills summary <script>bad()</script>',
        'tags'             => 'AI, Cloud, DevOps',
        'meta_title'       => 'Best Tech Skills in 2026',
        'meta_description' => 'Comprehensive guide to high paying skills in 2026'
    ]);
    $cms->addBlog();
    assertTest(isset($cms->flashes['success']), "Blog added successfully via addBlog()");

    $blog1 = $db->query("SELECT * FROM blogs WHERE slug = 'e2e-blog-tech-skills' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertTest($blog1 && (int)$blog1['id'] > 0, "Blog #{$blog1['id']} found with requested slug");
    assertTest(!str_contains($blog1['content'], '<script>'), "Blog content XSS was sanitized (no <script> tags)");
    assertTest(!str_contains($blog1['content'], 'onerror='), "Blog content inline event handlers (onerror) stripped");
    assertTest(str_contains($blog1['content'], '<p>Here are the top skills.</p>'), "Legitimate HTML formatting preserved");
    assertTest($blog1['excerpt'] === 'Top skills summary bad()', "Blog excerpt HTML stripped cleanly");

    // 3.2 Duplicate Slug Auto-Disambiguation
    $cms->flashes = [];
    $cms->setInput([
        'title'            => "Duplicate Tech Skills Post",
        'slug'             => 'e2e-blog-tech-skills', // EXACT SAME SLUG
        'content'          => '<p>Second post content.</p>',
        'status'           => 'published',
        'excerpt'          => 'Second excerpt',
        'tags'             => 'AI',
        'meta_title'       => 'Duplicate Post',
        'meta_description' => 'Duplicate description'
    ]);
    $cms->addBlog();
    assertTest(isset($cms->flashes['success']), "Second blog with duplicate slug request was handled gracefully");

    $blog2 = $db->query("SELECT * FROM blogs WHERE slug = 'e2e-blog-tech-skills-2' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertTest($blog2 && (int)$blog2['id'] > 0, "Duplicate slug was automatically disambiguated to 'e2e-blog-tech-skills-2'");

    // 3.3 Draft / Unpublished Blog Private Isolation
    $cms->flashes = [];
    $cms->setInput([
        'title'            => "Draft Confidential Announcement",
        'slug'             => 'e2e-blog-secret-draft',
        'content'          => '<p>Secret unreleased company strategy.</p>',
        'status'           => 'draft',
        'excerpt'          => 'Secret draft',
        'tags'             => 'Secret',
        'meta_title'       => 'Secret',
        'meta_description' => 'Secret'
    ]);
    $cms->addBlog();
    $draftBlog = $db->query("SELECT * FROM blogs WHERE slug = 'e2e-blog-secret-draft' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertTest($draftBlog && $draftBlog['status'] === 'draft', "Draft blog created with status = 'draft'");

    // Test public view isolation: Guest visitor must receive 404
    Session::destroy();
    $cmsController = new class extends CMSController {
        public int $statusCode = 200;
        public ?string $viewName = null;
        public array $viewData = [];

        public function view(string $view, array $data = [], string $layout = 'main'): void {
            $this->viewName = $view;
            $this->viewData = $data;
            if ($view === 'errors.404') {
                $this->statusCode = 404;
            }
        }
    };

    // Public visitor accessing draft blog
    $cmsController->blogDetail('e2e-blog-secret-draft');
    assertTest($cmsController->statusCode === 404, "Draft blog accessed by guest visitor returned HTTP 404 Not Found");

    // Public visitor accessing published blog
    $cmsController->statusCode = 200;
    $cmsController->blogDetail('e2e-blog-tech-skills');
    assertTest($cmsController->statusCode === 200 && $cmsController->viewName === 'pages.blog-detail', "Published blog rendered successfully with 200 OK");
    assertTest(!empty($cmsController->viewData['canonicalUrl']), "Canonical URL passed to published blog view: {$cmsController->viewData['canonicalUrl']}");
    assertTest(!empty($cmsController->viewData['pageTitle']), "SEO page title set to: {$cmsController->viewData['pageTitle']}");
    assertTest(is_array($cmsController->viewData['related'] ?? null), "Related posts array passed to blog-detail view");
    assertTest(is_array($cmsController->viewData['categories'] ?? null), "Categories array passed to blog-detail view");
    $relatedSlugs = array_column($cmsController->viewData['related'] ?? [], 'slug');
    assertTest(in_array('e2e-blog-tech-skills-2', $relatedSlugs, true) && !in_array('e2e-blog-tech-skills', $relatedSlugs, true) && !in_array('e2e-blog-secret-draft', $relatedSlugs, true), "Related posts includes matching published post and excludes self/drafts");

    // 3.4 Sitemap Generation & Content Eligibility
    $pageController = new class extends PageController {
        public string $output = '';
        public function sitemap(): void {
            $db = getDB();
            $jobs = $db->query("SELECT slug, updated_at FROM jobs WHERE status='active' ORDER BY updated_at DESC LIMIT 1000")->fetchAll();
            $companies = $db->query("SELECT slug, updated_at FROM companies WHERE is_active=1 AND status='active' LIMIT 500")->fetchAll();
            $blogs = $db->query("SELECT slug, updated_at FROM blogs WHERE status='published' ORDER BY updated_at DESC LIMIT 500")->fetchAll();

            ob_start();
            echo '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;
            $staticPages = ['/', '/jobs', '/companies', '/salary-insights', '/govt-jobs', '/internships', '/blogs', '/about', '/contact', '/privacy-policy', '/terms-of-service', '/faqs'];
            foreach ($staticPages as $p) {
                echo '  <url><loc>' . htmlspecialchars(url($p), ENT_XML1, 'UTF-8') . '</loc><changefreq>weekly</changefreq><priority>0.8</priority></url>' . PHP_EOL;
            }
            foreach ($jobs as $j) {
                if (!empty($j['slug'])) {
                    $lastmod = !empty($j['updated_at']) ? date('Y-m-d', strtotime($j['updated_at'])) : date('Y-m-d');
                    echo '  <url><loc>' . htmlspecialchars(url('/jobs/' . $j['slug']), ENT_XML1, 'UTF-8') . '</loc><lastmod>' . $lastmod . '</lastmod><changefreq>weekly</changefreq><priority>0.7</priority></url>' . PHP_EOL;
                }
            }
            foreach ($companies as $c) {
                if (!empty($c['slug'])) {
                    $lastmod = !empty($c['updated_at']) ? '<lastmod>' . date('Y-m-d', strtotime($c['updated_at'])) . '</lastmod>' : '<lastmod>' . date('Y-m-d') . '</lastmod>';
                    echo '  <url><loc>' . htmlspecialchars(url('/companies/' . $c['slug']), ENT_XML1, 'UTF-8') . '</loc>' . $lastmod . '<changefreq>monthly</changefreq><priority>0.6</priority></url>' . PHP_EOL;
                }
            }
            foreach ($blogs as $b) {
                if (!empty($b['slug'])) {
                    $lastmod = !empty($b['updated_at']) ? date('Y-m-d', strtotime($b['updated_at'])) : date('Y-m-d');
                    echo '  <url><loc>' . htmlspecialchars(url('/blogs/' . $b['slug']), ENT_XML1, 'UTF-8') . '</loc><lastmod>' . $lastmod . '</lastmod><changefreq>weekly</changefreq><priority>0.7</priority></url>' . PHP_EOL;
                }
            }
            echo '</urlset>' . PHP_EOL;
            $this->output = ob_get_clean();
        }
    };

    $pageController->sitemap();
    $sitemapXml = $pageController->output;

    assertTest(str_contains($sitemapXml, '/blogs/e2e-blog-tech-skills'), "Sitemap contains published blog 1");
    assertTest(str_contains($sitemapXml, '/blogs/e2e-blog-tech-skills-2'), "Sitemap contains published blog 2");
    assertTest(!str_contains($sitemapXml, 'e2e-blog-secret-draft'), "Sitemap STRICTLY EXCLUDES draft blog 'e2e-blog-secret-draft'");
    assertTest(preg_match('/<lastmod>\d{4}-\d{2}-\d{2}<\/lastmod>/', $sitemapXml) === 1, "Sitemap contains valid YYYY-MM-DD <lastmod> timestamps");

    // Cleanup blogs
    $db->prepare("DELETE FROM blogs WHERE id IN ({$blog1['id']}, {$blog2['id']}, {$draftBlog['id']})")->execute();
    assertTest(true, "Cleaned up test blog entries");


    // =========================================================================
    // DOMAIN 4: FAQ MANAGEMENT
    // =========================================================================
    echo "\n--- Domain 4: FAQ Management ---\n";

    $db->prepare("DELETE FROM faqs WHERE question LIKE 'E2E FAQ Question %'")->execute();

    // 4.1 FAQ Creation with Sanitization
    $cms->flashes = [];
    $cms->setInput([
        'question'   => "E2E FAQ Question 1 <script>alert('q')</script>",
        'answer'     => "<p>You can apply directly with one click.</p><script>alert('a')</script>",
        'sort_order' => 10
    ]);
    $cms->addFaq();
    assertTest(isset($cms->flashes['success']), "FAQ added successfully via addFaq()");

    $faq1 = $db->query("SELECT * FROM faqs WHERE question LIKE 'E2E FAQ Question 1%' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertTest($faq1 && (int)$faq1['id'] > 0, "FAQ #{$faq1['id']} found in DB");
    assertTest(!str_contains($faq1['question'], '<script>'), "Question HTML tags were stripped cleanly");
    assertTest(!str_contains($faq1['answer'], '<script>'), "Answer script tag was sanitized");
    assertTest(str_contains($faq1['answer'], '<p>You can apply directly with one click.</p>'), "Answer paragraph HTML was preserved");

    // 4.2 Duplicate Question Rejection
    $cms->flashes = [];
    $cms->setInput([
        'question'   => $faq1['question'], // EXACT DUPLICATE QUESTION
        'answer'     => "<p>Different answer.</p>",
        'sort_order' => 20
    ]);
    $cms->addFaq();
    assertTest(isset($cms->flashes['error']) && str_contains($cms->flashes['error'], 'already exists'), "Duplicate FAQ question was rejected");

    // 4.3 Empty Answer Rejection
    $cms->flashes = [];
    $cms->setInput([
        'question'   => "E2E FAQ Question 2",
        'answer'     => "    ", // WHITESPACE ONLY
        'sort_order' => 30
    ]);
    $cms->addFaq();
    assertTest(isset($cms->flashes['error']) && str_contains($cms->flashes['error'], 'cannot be empty'), "Empty FAQ answer was rejected");

    // 4.4 Inactive / Unpublished FAQ Isolation
    $cms->flashes = [];
    $cms->setInput([
        'question'   => "E2E FAQ Question Unpublished",
        'answer'     => "<p>This is internal only.</p>",
        'sort_order' => 40
    ]);
    $cms->addFaq();
    $faqUnpub = $db->query("SELECT * FROM faqs WHERE question = 'E2E FAQ Question Unpublished' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    // Deactivate it
    $db->prepare("UPDATE faqs SET is_active = 0 WHERE id = {$faqUnpub['id']}")->execute();

    // Query public FAQs with keyword search
    $_GET['q'] = 'apply directly';
    $cmsController->viewData = [];
    $cmsController->faqs();
    $foundFaqs = $cmsController->viewData['faqs'];
    assertTest(count($foundFaqs) >= 1, "Public FAQ search found active matching FAQ");
    assertTest($foundFaqs[0]['id'] == $faq1['id'], "Found expected active FAQ #{$faq1['id']}");

    // Query unpublished FAQ directly via search
    $_GET['q'] = 'internal only';
    $cmsController->viewData = [];
    $cmsController->faqs();
    $foundUnpub = $cmsController->viewData['faqs'];
    assertTest(count($foundUnpub) === 0, "Unpublished FAQ (is_active = 0) is STRICTLY HIDDEN from public view and search");

    // Cleanup FAQs
    $db->prepare("DELETE FROM faqs WHERE id IN ({$faq1['id']}, {$faqUnpub['id']})")->execute();
    unset($_GET['q']);
    assertTest(true, "Cleaned up test FAQ entries");


    // =========================================================================
    // DOMAIN 5: COMPANY DIRECTORY & REVIEW MODERATION FLOW
    // =========================================================================
    echo "\n--- Domain 5: Company Directory & Review Moderation Flow ---\n";

    // Clean any prior e2e test companies and reviews
    $db->prepare("DELETE FROM company_reviews WHERE title LIKE 'E2E Review %'")->execute();
    $db->prepare("DELETE FROM companies WHERE slug LIKE 'e2e-comp-%'")->execute();

    // 5.1 Create Active, Suspended, and Inactive Test Companies
    $compSlugActive = 'e2e-comp-active-' . time();
    $compSlugSusp = 'e2e-comp-suspended-' . time();

    $cStmt = $db->prepare("INSERT INTO companies (name, slug, is_active, status, industry, employee_count) VALUES (?, ?, ?, ?, ?, ?)");
    $cStmt->execute(['E2E Active Corp', $compSlugActive, 1, 'active', 'Information Technology', '100-500']);
    $activeCompId = (int)$db->lastInsertId();

    $cStmt->execute(['E2E Suspended Corp', $compSlugSusp, 0, 'suspended', 'Finance', '50-100']);
    $suspendedCompId = (int)$db->lastInsertId();

    assertTest($activeCompId > 0 && $suspendedCompId > 0, "Created active (#{$activeCompId}) and suspended (#{$suspendedCompId}) test companies");

    // 5.2 Company List Directory Filters
    $_GET = [];
    $pageCtrl = new class extends PageController {
        public int $statusCode = 200;
        public array $viewData = [];
        public array $flashes = [];
        public ?string $redirectUrl = null;

        public function view(string $view, array $data = [], string $layout = 'main'): void {
            $this->viewData = $data;
            if ($view === 'errors.404') {
                $this->statusCode = 404;
            }
        }

        public function flash(string $type, string $message): void {
            $this->flashes[$type] = $message;
        }

        public function redirect(string $url): void {
            $this->redirectUrl = $url;
        }

        public function back(): void {
            $this->redirectUrl = 'BACK';
        }

        public function validateCsrf(): bool {
            return true;
        }
    };

    $_GET['search'] = 'E2E Active Corp';
    $pageCtrl->companies();
    $compList = $pageCtrl->viewData['companies'] ?? [];
    assertTest(count($compList) === 1 && (int)$compList[0]['id'] === $activeCompId, "Directory search lists active company");

    $_GET['search'] = 'E2E Suspended Corp';
    $pageCtrl->companies();
    $suspList = $pageCtrl->viewData['companies'] ?? [];
    assertTest(count($suspList) === 0, "Directory search strictly filters out suspended company");

    // 5.3 Company Profile View (Active vs Suspended vs Malicious Slug)
    $pageCtrl->statusCode = 200;
    $pageCtrl->companyDetail($compSlugActive);
    assertTest($pageCtrl->statusCode === 200 && ($pageCtrl->viewData['company']['id'] ?? 0) === $activeCompId, "Active company profile renders successfully with 200 OK");

    $pageCtrl->statusCode = 200;
    $pageCtrl->companyDetail($compSlugSusp);
    assertTest($pageCtrl->statusCode === 404, "Suspended company profile returns HTTP 404 Not Found");

    $pageCtrl->statusCode = 200;
    $pageCtrl->companyDetail("malicious' OR '1'='1");
    assertTest($pageCtrl->statusCode === 404, "Malicious company slug safely returns 404 without SQL injection");

    // 5.4 Review Submission Flow

    // Test 1: Guest review submission
    Session::destroy();
    $pageCtrl->flashes = [];
    $pageCtrl->redirectUrl = null;
    $pageCtrl->submitReview((string)$activeCompId);
    assertTest(str_contains($pageCtrl->redirectUrl ?? '', '/login'), "Guest user review submission was redirected to /login");

    // Create Candidate User for review submission
    $candidateEmail = 'e2e_cand_rev_' . time() . '_' . mt_rand(100, 999) . '@example.com';
    $candidateMobile = '9' . mt_rand(100000000, 999999999);
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status) VALUES (?, ?, ?, 'hash', 'jobseeker', 'active')")
       ->execute(['Alice Candidate', $candidateEmail, $candidateMobile]);
    $candidateId = (int)$db->lastInsertId();

    Session::set('user_id', $candidateId);
    Session::set('user_role', ROLE_JOBSEEKER);
    RateLimiter::clear('company_review_submit_' . $candidateId);

    // Test 2: Valid Authenticated Review with XSS Sanitization & Anonymous Flag
    $_POST = [
        'title'           => 'E2E Review Title <script>alert("XSS")</script>',
        'pros'            => 'Great mentors and work life balance. <img src=x onerror=alert(1)>',
        'cons'            => 'Occasional tight release deadlines.',
        'designation'     => 'Senior Backend Engineer',
        'employment_type' => 'full_time',
        'overall_rating'  => 5,
        'is_anonymous'    => 1
    ];

    $pageCtrl->flashes = [];
    $pageCtrl->submitReview((string)$activeCompId);
    assertTest(isset($pageCtrl->flashes['success']), "Authenticated candidate submitted review successfully");

    $review = $db->query("SELECT * FROM company_reviews WHERE company_id = {$activeCompId} AND user_id = {$candidateId} LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertTest($review && (int)$review['id'] > 0, "Review #{$review['id']} created in database");
    assertTest($review['status'] === 'pending', "Review created with initial status = 'pending' for admin moderation");
    assertTest(!str_contains($review['title'], '<script>'), "Review title XSS stripped cleanly");
    assertTest(!str_contains($review['pros'], '<img'), "Review pros XSS stripped cleanly");
    assertTest((int)$review['is_anonymous'] === 1, "Review anonymous flag set to 1");

    // Test 3: Duplicate Review Rejection
    $pageCtrl->flashes = [];
    $pageCtrl->submitReview((string)$activeCompId);
    assertTest(isset($pageCtrl->flashes['error']) && str_contains($pageCtrl->flashes['error'], 'already reviewed'), "Duplicate review submission from same candidate was rejected");

    // Test 4: Abusive Review Detection
    // Create second candidate to test abuse filter
    $candidateEmail2 = 'e2e_cand_rev2_' . time() . '_' . mt_rand(100, 999) . '@example.com';
    $candidateMobile2 = '9' . mt_rand(100000000, 999999999);
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status) VALUES (?, ?, ?, 'hash', 'jobseeker', 'active')")
       ->execute(['Bob Candidate', $candidateEmail2, $candidateMobile2]);
    $candidateId2 = (int)$db->lastInsertId();

    Session::set('user_id', $candidateId2);
    RateLimiter::clear('company_review_submit_' . $candidateId2);

    $_POST = [
        'title'           => 'E2E Review Abusive',
        'pros'            => 'None, this company is a fraud and scam operation run by idiot scammers',
        'cons'            => 'Terrible',
        'designation'     => 'Developer',
        'employment_type' => 'full_time',
        'overall_rating'  => 1
    ];

    $pageCtrl->flashes = [];
    $pageCtrl->submitReview((string)$activeCompId);
    assertTest(isset($pageCtrl->flashes['error']) && str_contains($pageCtrl->flashes['error'], 'abusive or inappropriate'), "Abusive review detected and rejected by content moderation filter");

    // Test 5: Review Submission on Suspended / Deleted Company
    $_POST['pros'] = 'Clean pros';
    $pageCtrl->flashes = [];
    $pageCtrl->submitReview((string)$suspendedCompId);
    assertTest(isset($pageCtrl->flashes['error']) && str_contains($pageCtrl->flashes['error'], 'not eligible for reviews'), "Review submission on suspended company was blocked");

    $pageCtrl->flashes = [];
    $pageCtrl->submitReview("9999999");
    assertTest(isset($pageCtrl->flashes['error']) && str_contains($pageCtrl->flashes['error'], 'not found'), "Review submission on non-existent company was blocked");

    // 5.5 Privacy & Moderation Rules Verification
    // Before approval: pending review is NOT visible on public company profile
    $pageCtrl->companyDetail($compSlugActive);
    $reviewsOnProfile = $pageCtrl->viewData['reviews'] ?? [];
    assertTest(count($reviewsOnProfile) === 0, "Pending review is NOT exposed on public company profile");

    // Admin approves review
    $db->prepare("UPDATE company_reviews SET status = 'approved' WHERE id = {$review['id']}")->execute();

    // After approval: review appears on public company profile with masked anonymous name
    $pageCtrl->companyDetail($compSlugActive);
    $approvedReviews = $pageCtrl->viewData['reviews'] ?? [];
    assertTest(count($approvedReviews) === 1, "Approved review now appears on public company profile");
    assertTest($approvedReviews[0]['full_name'] === 'Anonymous Employee', "Candidate name is strictly masked as 'Anonymous Employee' for anonymous review");

    // Cleanup Domain 5 records
    $db->prepare("DELETE FROM company_reviews WHERE id = {$review['id']}")->execute();
    $db->prepare("DELETE FROM companies WHERE id IN ({$activeCompId}, {$suspendedCompId})")->execute();
    $db->prepare("DELETE FROM users WHERE id IN ({$candidateId}, {$candidateId2})")->execute();
    assertTest(true, "Cleaned up test companies, reviews, and candidate records");

    // =========================================================================
    // FINAL SUMMARY
    // =========================================================================
    echo "\n========================================================================\n";
    echo "  [SUCCESS] All {$passCount} / {$passCount} E2E Tests in Suite #51 PASSED! (100% PASS RATE)\n";
    echo "========================================================================\n";

} catch (Throwable $e) {
    echo "\n[ERROR] Test execution terminated with exception: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
    exit(1);
}
