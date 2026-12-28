<?php
/**
 * NexHire - Frontend UI / UX / CSS / JS / Responsive Quality Assurance Test Suite
 *
 * Self-contained live HTTP QA suite (no filesystem reads on app PHP views/layouts):
 * 1. Live CSS & JS asset delivery & layout proportion checks (/css/style.css, auth.css, dashboard.css, responsive.css, *.min.css, modern-select*.js)
 * 2. Live HTTP Public Pages light theme, viewport, navbar, universal footer & active link checks
 * 3. Live HTTP Auth Pages distraction-free headerless layout & password-toggle checks
 * 4. Live HTTP Jobseeker Dashboard & Subpages rendered UI checks
 * 5. Live HTTP Recruiter Dashboard & Subpages rendered UI checks
 * 6. Live HTTP Admin Dashboard & Subpages rendered UI checks
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];

$passed = 0;
$failed = 0;

function assertTest(string $title, bool $condition, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$title}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$title}" . ($details ? " - {$details}" : "") . "\n";
    }
}

echo "\n=======================================================\n";
echo "  NEXHIRE FULL FRONTEND & VISUAL QA AUDIT SUITE\n";
echo "=======================================================\n\n";

$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$recJar    = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');
$adminJar  = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');

// -----------------------------------------------------
// 1. Live Rendered Layout Integrity (Public, Auth, Dashboard)
// -----------------------------------------------------
echo "--- 1. Testing Live Rendered Layout Shells (Main, Auth, Dashboard) ---\n";
foreach ([
    ['Main Layout (/)', '/', null],
    ['Auth Layout (/login)', '/login', null],
    ['Dashboard Layout (/seeker/dashboard)', '/seeker/dashboard', $seekerJar],
] as [$label, $path, $jar]) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $path, 'GET', null, [], $jar);
    assertTest("{$label} loads local FontAwesome", str_contains($res['body'], 'vendor/fontawesome/css/all.min.css'));
    assertTest("{$label} enforces data-theme=\"light\"", str_contains($res['body'], 'data-theme="light"'));
    assertTest("{$label} includes viewport meta tag", str_contains($res['body'], 'name="viewport"'));
}

// -----------------------------------------------------
// 2. CSS & JS Live Asset Delivery & Rules
// -----------------------------------------------------
echo "\n--- 2. Testing Live CSS & JS Asset Endpoints ---\n";

$styleRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/style.css');
$styleMinRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/style.min.css');
assertTest("Asset /css/style.css returns HTTP 200", $styleRes['code'] === 200);
assertTest("style.css has password-toggle offset rules", str_contains($styleRes['body'], '.password-toggle') && str_contains($styleRes['body'], 'padding-right: 46px'));

$authCssRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/auth.css');
$authMinRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/auth.min.css');
assertTest("Asset /css/auth.css returns HTTP 200", $authCssRes['code'] === 200);
assertTest("auth.css has input-icon & password-toggle rules", str_contains($authCssRes['body'], '.input-icon') && str_contains($authCssRes['body'], 'padding-right: 46px'));

$dashCssRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/dashboard.css');
$dashMinRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/dashboard.min.css');
assertTest("Asset /css/dashboard.css returns HTTP 200 & .dashboard-layout", $dashCssRes['code'] === 200 && str_contains($dashCssRes['body'], '.dashboard-layout'));

$respCssRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/responsive.css');
$respMinRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/responsive.min.css');
assertTest("Asset /css/responsive.css returns HTTP 200 & overflow-x: clip", $respCssRes['code'] === 200 && str_contains($respCssRes['body'], 'overflow-x: clip'));

// -----------------------------------------------------
// 3. Public Pages Live HTTP Inspection
// -----------------------------------------------------
echo "\n--- 3. Testing Public Pages (Light Theme, No Errors) ---\n";

$publicPages = [
    '/' => 'Homepage',
    '/jobs' => 'Job Search',
    '/companies' => 'Companies Listing',
    '/about' => 'About Page',
    '/contact' => 'Contact Page',
    '/privacy' => 'Privacy Policy',
    '/terms' => 'Terms of Service',
    '/faqs' => 'FAQs Page',
    '/blogs' => 'Blogs Listing',
    '/tools' => 'Career Tools Index',
];

$homeHeaderSignature = null;
$homeFooterSignature = null;

foreach ($publicPages as $route => $name) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $route);
    assertTest("Public: {$name} ({$route}) returns HTTP 200", $res['code'] === 200, "Got HTTP {$res['code']}");
    assertTest("Public: {$name} has FontAwesome loaded", str_contains($res['body'], 'fontawesome') || str_contains($res['body'], 'font-awesome'));
    assertTest("Public: {$name} data-theme is light", str_contains($res['body'], 'data-theme="light"'));
    assertTest("Public: {$name} has universal navbar & footer", str_contains($res['body'], '<nav class="navbar" id="navbar"') && str_contains($res['body'], 'class="navbar-inner"') && str_contains($res['body'], '<footer class="footer">'));
    if (preg_match_all('/<a\s+href="([^"]+)"[^>]*class="nav-link[^"]*"/i', $res['body'], $m)) {
        if ($homeHeaderSignature === null) {
            $homeHeaderSignature = $m[1];
        } else {
            assertTest("Public: {$name} shares identical header links with Homepage", $m[1] === $homeHeaderSignature);
        }
    }
    if (preg_match('/<footer class="footer">.*?<\/footer>/is', $res['body'], $fm)) {
        if ($homeFooterSignature === null) {
            $homeFooterSignature = $fm[0];
            assertTest("Public: footer renders Privacy Policy, Terms & Sitemap links cleanly", substr_count($fm[0], '/privacy-policy') === 1 && substr_count($fm[0], '/terms-of-service') === 1 && substr_count($fm[0], '/sitemap.xml') === 1);
        } else {
            assertTest("Public: {$name} shares identical universal footer HTML", $fm[0] === $homeFooterSignature);
        }
    }
    if ($route === '/jobs') {
        assertTest("Public: /jobs sort input avoids double select wrap", str_contains($res['body'], '<input type="hidden" name="sort" id="jobsSortSelect"') && substr_count($res['body'], 'id="jobsSortDropdownWrap"') === 1 && !str_contains($res['body'], 'id="jobsSortSelect_custom_wrap"'));
    }
    assertTest("Public: {$name} has zero fatal PHP errors", !str_contains($res['body'], 'Fatal error') && !str_contains($res['body'], 'Uncaught Exception'));
}

$toolsRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/tools/resume-checker');
if ($toolsRes['code'] === 200) {
    assertTest("Public: nested tool route (/tools/resume-checker) renders header & footer", str_contains($toolsRes['body'], '<nav class="navbar" id="navbar"') && str_contains($toolsRes['body'], '<footer class="footer">'));
    assertTest("Public: nested tool route highlights Tools nav link active", (bool)preg_match('/href="[^"]*\/tools"[^>]*class="nav-link\s+active"/i', $toolsRes['body']));
}

// -----------------------------------------------------
// 4. Authentication Pages Live HTTP Inspection
// -----------------------------------------------------
echo "\n--- 4. Testing Authentication Pages ---\n";
foreach ([
    '/login' => 'Login Page',
    '/register' => 'Candidate Register Page',
    '/register/recruiter' => 'Recruiter Register Wizard',
    '/forgot-password' => 'Forgot Password Page',
    '/admin-login' => 'Admin Login Page',
] as $route => $name) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $route);
    assertTest("Auth: {$name} ({$route}) returns HTTP 200", $res['code'] === 200, "Got HTTP {$res['code']}");
    assertTest("Auth: {$name} has FontAwesome & light theme", (str_contains($res['body'], 'fontawesome') || str_contains($res['body'], 'font-awesome')) && str_contains($res['body'], 'data-theme="light"'));
    assertTest("Auth: {$name} uses distraction-free card flow", !str_contains($res['body'], '<nav class="navbar"') && !str_contains($res['body'], '<footer class="footer'));
    assertTest("Auth: {$name} renders brand link & zero fatal errors", (str_contains($res['body'], 'class="auth-brand"') || str_contains($res['body'], 'class="showcase-brand"')) && !str_contains($res['body'], 'Fatal error'));
    if (str_contains($res['body'], 'type="password"')) {
        assertTest("Auth: {$name} includes password-toggle icon button", str_contains($res['body'], 'password-toggle'));
    }
}

// -----------------------------------------------------
// 5-7. Authenticated Dashboard Pages Over Live HTTP
// -----------------------------------------------------
echo "\n--- 5. Testing Jobseeker Dashboard & Subpages Over HTTP ---\n";
foreach ([
    '/seeker/dashboard' => 'Dashboard Overview',
    '/seeker/preferences' => 'Preferences Tab',
    '/seeker/applications' => 'Applications History',
    '/seeker/saved-jobs' => 'Saved Jobs',
    '/seeker/job-alerts' => 'Job Alerts',
    '/seeker/interviews' => 'Interviews',
    '/seeker/settings' => 'Account Settings',
    '/seeker/profile' => 'Candidate Profile',
] as $route => $name) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $route, 'GET', null, [], $seekerJar);
    assertTest("Seeker: {$name} ({$route}) renders HTTP 200 cleanly", $res['code'] === 200 && strlen($res['body']) > 500 && str_contains($res['body'], 'data-theme="light"') && str_contains($res['body'], '<nav class="navbar dashboard-navbar" id="navbar"') && !str_contains($res['body'], 'Fatal error'));
}

echo "\n--- 6. Testing Recruiter Dashboard & Subpages Over HTTP ---\n";
foreach ([
    '/recruiter/dashboard' => 'Recruiter Dashboard',
    '/recruiter/jobs' => 'Jobs Management',
    '/recruiter/jobs/create' => 'Create Job View',
    '/recruiter/company' => 'Company Profile',
    '/recruiter/talent-search' => 'Talent Search',
    '/recruiter/plans' => 'Plans & Pricing',
    '/recruiter/billing' => 'Billing & Invoices',
    '/recruiter/ads' => 'Ads Marketplace',
    '/recruiter/settings' => 'Recruiter Settings',
] as $route => $name) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $route, 'GET', null, [], $recJar);
    assertTest("Recruiter: {$name} ({$route}) renders HTTP 200 cleanly", $res['code'] === 200 && strlen($res['body']) > 500 && str_contains($res['body'], 'data-theme="light"') && str_contains($res['body'], '<nav class="navbar dashboard-navbar" id="navbar"') && !str_contains($res['body'], 'Fatal error'));
}

echo "\n--- 7. Testing Admin Dashboard & Subpages Over HTTP ---\n";
foreach ([
    '/admin/dashboard' => 'Admin Dashboard',
    '/admin/users' => 'Users Management',
    '/admin/jobs' => 'Jobs Moderation',
    '/admin/companies' => 'Companies & KYC',
    '/admin/categories' => 'Categories',
    '/admin/locations' => 'Locations',
    '/admin/reviews' => 'Company Reviews',
    '/admin/ads' => 'Ads Management',
    '/admin/cms/blogs' => 'CMS Blogs List',
    '/admin/cms/faqs' => 'CMS FAQs List',
    '/admin/subscriptions' => 'Subscriptions',
    '/admin/customization' => 'Site Customizer',
] as $route => $name) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $route, 'GET', null, [], $adminJar);
    assertTest("Admin: {$name} ({$route}) renders HTTP 200 cleanly", $res['code'] === 200 && strlen($res['body']) > 500 && str_contains($res['body'], 'data-theme="light"') && str_contains($res['body'], '<nav class="navbar dashboard-navbar" id="navbar"') && !str_contains($res['body'], 'Fatal error'));
}

// -----------------------------------------------------
// 8. Live Layout Proportions & Width Containment
// -----------------------------------------------------
echo "\n--- 8. Layout Proportions & JS Guard Verification Over Live HTTP ---\n";
$authCss = $authCssRes['body'];
$authMin = $authMinRes['body'];
$respCss = $respCssRes['body'];
$respMin = $respMinRes['body'];
$dashCss = $dashCssRes['body'];
$dashMin = $dashMinRes['body'];
$styleCss = $styleRes['body'];
$styleMin = $styleMinRes['body'];

assertTest("auth.css & auth.min.css enforce 420px single card & 1020px 2-card container", str_contains($authCss, 'max-width: 420px') && str_contains($authCss, 'max-width: 1020px') && str_contains($authMin, 'max-width:420px') && str_contains($authMin, 'max-width:1020px'));
assertTest("auth.css 2-card layout pairs 280px side card with .auth-main-card", str_contains($authCss, 'width: 280px') && str_contains($authMin, 'width:280px') && str_contains($authCss, '.auth-main-card') && str_contains($authMin, '.auth-main-card'));
assertTest("responsive CSS does not override .auth-container with max-width: 100% !important", !preg_match('/\.auth-container[^{]*\{[^}]*max-width:\s*100%\s*!important/i', $respCss) && !preg_match('/\.auth-container[^{]*\{[^}]*max-width:\s*100%\s*!important/i', $respMin));
assertTest("responsive.css & style.css enforce 1200px desktop container bounds", str_contains($styleCss, '--container-max: 1200px') && str_contains($styleMin, '--container-max:1200px') && str_contains($respCss, '--container-width: 1200px') && str_contains($respMin, '--container-width:1200px'));
assertTest("dashboard.css & dashboard.min.css center workspace cleanly at 1200px / 820px", str_contains($dashCss, '#dashboard-tab-content') && str_contains($dashCss, 'max-width: 1200px') && str_contains($dashCss, 'max-width: 820px') && str_contains($dashMin, 'max-width:1200px'));
assertTest("Universal header token is consistent 70px", str_contains($styleCss, '--header-height: 70px') && str_contains($styleMin, '--header-height:70px') && !str_contains($styleMin, 'height:62px'));

$modernJs  = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/modules/modern-select.js')['body'];
$modernMin = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/modules/modern-select.min.js')['body'];
assertTest("Live /js/modules/modern-select*.js guard custom-wrapped selects against double render", str_contains($modernJs, 'shouldSkipSelect') && str_contains($modernJs, 'custom-dropdown-wrap') && str_contains($modernMin, 'shouldSkipSelect') && str_contains($modernMin, 'custom-dropdown-wrap'));

echo "\n=======================================================\n";
echo "  QA AUDIT COMPLETE: {$passed} Passed, {$failed} Failed\n";
echo "=======================================================\n";

exit($failed > 0 ? 1 : 0);
