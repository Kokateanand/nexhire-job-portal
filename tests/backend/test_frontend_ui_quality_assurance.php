<?php
/**
 * NexHire - Frontend UI / UX / CSS / JS / Responsive Quality Assurance Test Suite
 * Tests asset loading, FontAwesome integration, light theme enforcement, and full view rendering across all 5 modules.
 */

define('IN_UNIT_TEST', true);
define('APP_DEBUG', true);

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Core/Validator.php';
require_once __DIR__ . '/../../app/Core/RateLimiter.php';
require_once __DIR__ . '/../../app/Core/Cache.php';

// Controllers
require_once __DIR__ . '/../../app/Controllers/PageController.php';
require_once __DIR__ . '/../../app/Controllers/JobController.php';
require_once __DIR__ . '/../../app/Controllers/CMSController.php';
require_once __DIR__ . '/../../app/Controllers/ToolsController.php';
require_once __DIR__ . '/../../app/Controllers/AuthController.php';
require_once __DIR__ . '/../../app/Controllers/JobSeekerController.php';
require_once __DIR__ . '/../../app/Controllers/ProfileController.php';
require_once __DIR__ . '/../../app/Controllers/RecruiterController.php';
require_once __DIR__ . '/../../app/Controllers/AdminController.php';

$baseUrl = 'http://127.0.0.1:8000';
$passed = 0;
$failed = 0;
$tests = [];

function assertTest(string $title, bool $condition, string $details = '') {
    global $passed, $failed, $tests;
    if ($condition) {
        $passed++;
        echo "  [\033[32mPASS\033[0m] {$title}\n";
    } else {
        $failed++;
        echo "  [\033[31mFAIL\033[0m] {$title}" . ($details ? " - {$details}" : "") . "\n";
    }
    $tests[] = ['title' => $title, 'passed' => $condition, 'details' => $details];
}

function fetchUrl(string $url, array $cookies = []): array {
    $headerLines = [
        "User-Agent: NexHire-QA-Audit/1.0",
        "Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8"
    ];
    if (!empty($cookies)) {
        $cookieStr = '';
        foreach ($cookies as $k => $v) {
            $cookieStr .= "{$k}={$v}; ";
        }
        $headerLines[] = "Cookie: " . rtrim($cookieStr, '; ');
    }
    
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headerLines),
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => 8
        ]
    ]);
    
    $body = @file_get_contents($url, false, $context);
    $headers = $http_response_header ?? [];
    $code = 0;
    if (!empty($headers[0]) && preg_match('#HTTP/\d+\.\d+\s+(\d+)#i', $headers[0], $m)) {
        $code = (int)$m[1];
    }
    
    return [
        'code' => $code,
        'header' => implode("\n", $headers),
        'body' => (string)$body
    ];
}

echo "\n=======================================================\n";
echo "  NEXHIRE FULL FRONTEND & VISUAL QA AUDIT SUITE\n";
echo "=======================================================\n\n";

// -----------------------------------------------------
// 1. Layout Source Inspection
// -----------------------------------------------------
echo "--- 1. Testing Core Layout Source Integrity ---\n";

$authLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/auth.php');
assertTest("Auth Layout loads FontAwesome (Local)", str_contains($authLayout, 'vendor/fontawesome/css/all.min.css'));
assertTest("Auth Layout enforces data-theme='light'", str_contains($authLayout, "data-theme=\"light\""));
assertTest("Auth Layout has viewport meta tag", str_contains($authLayout, 'name="viewport"'));

$dashLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/dashboard.php');
assertTest("Dashboard Layout loads FontAwesome (Local)", str_contains($dashLayout, 'vendor/fontawesome/css/all.min.css'));
assertTest("Dashboard Layout enforces data-theme='light'", str_contains($dashLayout, "data-theme=\"light\""));
assertTest("Dashboard Layout has viewport meta tag", str_contains($dashLayout, 'name="viewport"'));

$mainLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/main.php');
assertTest("Main Layout loads FontAwesome (Local)", str_contains($mainLayout, 'vendor/fontawesome/css/all.min.css'));
assertTest("Main Layout enforces data-theme='light'", str_contains($mainLayout, "data-theme=\"light\""));
assertTest("Main Layout has viewport meta tag", str_contains($mainLayout, 'name="viewport"'));

// -----------------------------------------------------
// 2. CSS Asset Resolution & Content Inspection
// -----------------------------------------------------
echo "\n--- 2. Testing CSS & Asset Endpoints ---\n";

// Ensure ephemeral test server is running for HTTP asset/route inspections
$qaServerProcess = null;
$qaFp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 1);
if ($qaFp) {
    fclose($qaFp);
} else {
    $qaLogFile = dirname(__DIR__, 2) . '/writable/logs/test_qa_server.log';
    $desc = [0 => ['pipe', 'r'], 1 => ['file', $qaLogFile, 'a'], 2 => ['file', $qaLogFile, 'a']];
    $qaServerProcess = proc_open('php -S 127.0.0.1:8000 -t public public/index.php', $desc, $pipes, dirname(__DIR__, 2), null, ['bypass_shell' => true]);
    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }
    for ($i = 0; $i < 20; $i++) {
        usleep(150000);
        $testFp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 0.5);
        if ($testFp) {
            fclose($testFp);
            break;
        }
    }
    register_shutdown_function(function () use (&$qaServerProcess) {
        if ($qaServerProcess && is_resource($qaServerProcess)) {
            $status = proc_get_status($qaServerProcess);
            if (!empty($status['pid'])) {
                if (stripos(PHP_OS, 'WIN') === 0) {
                    shell_exec("taskkill /F /T /PID {$status['pid']} 2>nul");
                } else {
                    posix_kill($status['pid'], SIGKILL);
                }
            }
            @proc_terminate($qaServerProcess);
            @proc_close($qaServerProcess);
        }
    });
}

$res = fetchUrl("{$baseUrl}/css/style.css");
assertTest("Asset /css/style.css returns HTTP 200", $res['code'] === 200);
assertTest("style.css has password-toggle offset rules", str_contains($res['body'], '.password-toggle') && str_contains($res['body'], 'padding-right: 46px'));

$res = fetchUrl("{$baseUrl}/css/auth.css");
assertTest("Asset /css/auth.css returns HTTP 200", $res['code'] === 200);
assertTest("auth.css has input-icon rules", str_contains($res['body'], '.input-icon'));
assertTest("auth.css has password-toggle offset rules", str_contains($res['body'], 'padding-right: 46px'));

$res = fetchUrl("{$baseUrl}/css/dashboard.css");
assertTest("Asset /css/dashboard.css returns HTTP 200", $res['code'] === 200);
assertTest("dashboard.css has dashboard-layout rules", str_contains($res['body'], '.dashboard-layout'));

$res = fetchUrl("{$baseUrl}/css/responsive.css");
assertTest("Asset /css/responsive.css returns HTTP 200", $res['code'] === 200);
assertTest("responsive.css has overflow containment rules", str_contains($res['body'], 'overflow-x: clip'));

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
    '/tools' => 'Career Tools Index'
];

$homeHeaderSignature = null;
$homeFooterSignature = null;

foreach ($publicPages as $route => $name) {
    $res = fetchUrl("{$baseUrl}{$route}");
    assertTest("Public: {$name} ({$route}) returns HTTP 200", $res['code'] === 200, "Got HTTP {$res['code']}");
    assertTest("Public: {$name} has FontAwesome loaded", (str_contains($res['body'], 'fontawesome') || str_contains($res['body'], 'font-awesome')), "Missing FontAwesome");
    assertTest("Public: {$name} data-theme is light", str_contains($res['body'], 'data-theme="light"'), "Missing light theme");
    assertTest("Public: {$name} has universal navbar & footer", str_contains($res['body'], '<nav class="navbar" id="navbar"') && str_contains($res['body'], 'class="navbar-inner"') && str_contains($res['body'], '<footer class="footer">'));
    if (preg_match_all('/<a\s+href="([^"]+)"[^>]*class="nav-link[^"]*"/i', $res['body'], $m)) {
        if ($homeHeaderSignature === null) {
            $homeHeaderSignature = $m[1];
        } else {
            assertTest("Public: {$name} shares identical header links with Homepage", $m[1] === $homeHeaderSignature, 'Header link mismatch vs /');
        }
    }
    if (preg_match('/<footer class="footer">.*?<\/footer>/is', $res['body'], $fm)) {
        if ($homeFooterSignature === null) {
            $homeFooterSignature = $fm[0];
            assertTest("Public: footer renders Privacy Policy, Terms & Sitemap links cleanly without duplicates", substr_count($fm[0], '/privacy-policy') === 1 && substr_count($fm[0], '/terms-of-service') === 1 && substr_count($fm[0], '/sitemap.xml') === 1);
        } else {
            assertTest("Public: {$name} shares identical universal footer HTML", $fm[0] === $homeFooterSignature, 'Footer HTML mismatch vs /');
        }
    }
    if ($route === '/jobs') {
        assertTest("Public: /jobs sort input uses hidden input + single #jobsSortDropdownWrap (no double Latest First select)", str_contains($res['body'], '<input type="hidden" name="sort" id="jobsSortSelect"') && substr_count($res['body'], 'id="jobsSortDropdownWrap"') === 1 && !str_contains($res['body'], 'id="jobsSortSelect_custom_wrap"'));
    }
    assertTest("Public: {$name} has zero fatal PHP errors", !str_contains($res['body'], 'Fatal error') && !str_contains($res['body'], 'Uncaught Exception'));
}

// Verify active nav-link isolation (nested routes like /tools and /jobs do not break or get wrong active link)
$toolsRes = fetchUrl("{$baseUrl}/tools/resume-checker");
if ($toolsRes['code'] === 200) {
    assertTest("Public: nested tool route (/tools/resume-checker) renders universal header & footer", str_contains($toolsRes['body'], '<nav class="navbar" id="navbar"') && str_contains($toolsRes['body'], '<footer class="footer">'));
    assertTest("Public: nested tool route highlights Tools nav link as active", (bool)preg_match('/href="[^"]*\/tools"[^>]*class="nav-link\s+active"/i', $toolsRes['body']));
}

// -----------------------------------------------------
// 4. Authentication Pages Live HTTP Inspection
// -----------------------------------------------------
echo "\n--- 4. Testing Authentication Pages ---\n";

$authPages = [
    '/login' => 'Login Page',
    '/register' => 'Candidate Register Page',
    '/register/recruiter' => 'Recruiter Register Wizard',
    '/forgot-password' => 'Forgot Password Page',
    '/admin-login' => 'Admin Login Page'
];

foreach ($authPages as $route => $name) {
    $res = fetchUrl("{$baseUrl}{$route}");
    assertTest("Auth: {$name} ({$route}) returns HTTP 200", $res['code'] === 200, "Got HTTP {$res['code']}");
    assertTest("Auth: {$name} has FontAwesome loaded", (str_contains($res['body'], 'fontawesome') || str_contains($res['body'], 'font-awesome')), "Missing FontAwesome link in auth layout");
    assertTest("Auth: {$name} data-theme is light", str_contains($res['body'], 'data-theme="light"'), "Missing light theme");
    assertTest("Auth: {$name} uses distraction-free headerless & footerless card flow", !str_contains($res['body'], '<nav class="navbar"') && !str_contains($res['body'], '<footer class="footer'));
    assertTest("Auth: {$name} renders clickable brand logo inside card/showcase", str_contains($res['body'], 'class="auth-brand"') || str_contains($res['body'], 'class="showcase-brand"'));
    assertTest("Auth: {$name} has zero fatal PHP errors", !str_contains($res['body'], 'Fatal error') && !str_contains($res['body'], 'Uncaught Exception'));
    if (str_contains($res['body'], 'type="password"')) {
        assertTest("Auth: {$name} includes password-toggle icon button", str_contains($res['body'], 'password-toggle'));
    }
}

// -----------------------------------------------------
// 5. Authenticated Jobseeker Views (Direct Full Render)
// -----------------------------------------------------
echo "\n--- 5. Testing Jobseeker Dashboard & Subpages (Rendered HTML) ---\n";

$db = getDB();
$seekerUser = $db->query("SELECT * FROM users WHERE role = 'jobseeker' AND status = 'active' ORDER BY id DESC LIMIT 1")->fetch();

if ($seekerUser) {
    Session::login($seekerUser);
    $seekerCtrl = new JobSeekerController();
    $profileCtrl = new ProfileController();

    $seekerRenderTests = [
        'Dashboard Overview' => fn() => $seekerCtrl->dashboard(),
        'Preferences Tab' => fn() => $seekerCtrl->preferences(),
        'Applications History' => fn() => $seekerCtrl->applications(),
        'Saved Jobs' => fn() => $seekerCtrl->savedJobs(),
        'Job Alerts' => fn() => $seekerCtrl->jobAlerts(),
        'Interviews' => fn() => $seekerCtrl->interviews(),
        'Account Settings' => fn() => $seekerCtrl->settings(),
        'Candidate Profile (10 Sections)' => fn() => $profileCtrl->show()
    ];

    foreach ($seekerRenderTests as $name => $fn) {
        ob_start();
        try {
            $fn();
            $html = ob_get_clean();
            $hasFA = str_contains($html, 'fontawesome') || str_contains($html, 'font-awesome');
            $hasLight = str_contains($html, 'data-theme="light"');
            $noFatal = !str_contains($html, 'Fatal error') && !str_contains($html, 'Uncaught Exception');
            
            assertTest("Seeker: {$name} rendered", strlen($html) > 500, "HTML length: " . strlen($html));
            assertTest("Seeker: {$name} has FontAwesome loaded", $hasFA);
            assertTest("Seeker: {$name} data-theme is light", $hasLight);
            assertTest("Seeker: {$name} includes universal header & footer", str_contains($html, '<nav class="navbar dashboard-navbar" id="navbar"') && str_contains($html, 'class="navbar-inner"') && str_contains($html, '<footer class="footer">'));
            assertTest("Seeker: {$name} zero fatal PHP errors", $noFatal);
        } catch (\Throwable $e) {
            ob_end_clean();
            assertTest("Seeker: {$name} render exception", false, $e->getMessage());
        }
    }
} else {
    echo "  [WARN] No active jobseeker found in DB\n";
}

// -----------------------------------------------------
// 6. Authenticated Recruiter Views (Direct Full Render)
// -----------------------------------------------------
echo "\n--- 6. Testing Recruiter Dashboard & Subpages (Rendered HTML) ---\n";

$recruiterUser = $db->query("SELECT * FROM users WHERE role = 'recruiter' AND status = 'active' ORDER BY id DESC LIMIT 1")->fetch();

if ($recruiterUser) {
    Session::login($recruiterUser);
    $recruiterCtrl = new RecruiterController();

    $recruiterRenderTests = [
        'Recruiter Dashboard' => fn() => $recruiterCtrl->dashboard(),
        'Jobs Management' => fn() => $recruiterCtrl->manageJobs(),
        'Create Job View' => fn() => $recruiterCtrl->createJob(),
        'Company Profile' => fn() => $recruiterCtrl->companyProfile(),
        'Talent Search' => fn() => $recruiterCtrl->talentSearch(),
        'Plans & Pricing' => fn() => $recruiterCtrl->plans(),
        'Billing & Invoices' => fn() => $recruiterCtrl->billing(),
        'Ads Marketplace' => fn() => $recruiterCtrl->ads(),
        'Recruiter Settings' => fn() => $recruiterCtrl->settings()
    ];

    foreach ($recruiterRenderTests as $name => $fn) {
        ob_start();
        try {
            $fn();
            $html = ob_get_clean();
            $hasFA = str_contains($html, 'fontawesome') || str_contains($html, 'font-awesome');
            $hasLight = str_contains($html, 'data-theme="light"');
            $noFatal = !str_contains($html, 'Fatal error') && !str_contains($html, 'Uncaught Exception');
            
            assertTest("Recruiter: {$name} rendered", strlen($html) > 500, "HTML length: " . strlen($html));
            assertTest("Recruiter: {$name} has FontAwesome loaded", $hasFA);
            assertTest("Recruiter: {$name} data-theme is light", $hasLight);
            assertTest("Recruiter: {$name} includes universal header & footer", str_contains($html, '<nav class="navbar dashboard-navbar" id="navbar"') && str_contains($html, 'class="navbar-inner"') && str_contains($html, '<footer class="footer">'));
            assertTest("Recruiter: {$name} zero fatal PHP errors", $noFatal);
        } catch (\Throwable $e) {
            ob_end_clean();
            assertTest("Recruiter: {$name} render exception", false, $e->getMessage());
        }
    }
} else {
    echo "  [WARN] No active recruiter found in DB\n";
}

// -----------------------------------------------------
// 7. Authenticated Admin Views (Direct Full Render)
// -----------------------------------------------------
echo "\n--- 7. Testing Admin Dashboard & Subpages (Rendered HTML) ---\n";

$adminUser = $db->query("SELECT * FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id DESC LIMIT 1")->fetch();

if ($adminUser) {
    Session::login($adminUser);
    $adminCtrl = new AdminController();

    $adminRenderTests = [
        'Admin Dashboard' => fn() => $adminCtrl->dashboard(),
        'Users Management' => fn() => $adminCtrl->users(),
        'Jobs Moderation' => fn() => $adminCtrl->jobs(),
        'Companies & KYC' => fn() => $adminCtrl->companies(),
        'Categories' => fn() => $adminCtrl->categories(),
        'Locations' => fn() => $adminCtrl->locations(),
        'Company Reviews' => fn() => $adminCtrl->reviews(),
        'Ads Management' => fn() => $adminCtrl->ads(),
        'CMS Blogs List' => fn() => $adminCtrl->blogsList(),
        'CMS FAQs List' => fn() => $adminCtrl->faqsList(),
        'Subscriptions' => fn() => $adminCtrl->subscriptions(),
        'Site Customizer' => fn() => $adminCtrl->customization()
    ];

    foreach ($adminRenderTests as $name => $fn) {
        ob_start();
        try {
            $fn();
            $html = ob_get_clean();
            $hasFA = str_contains($html, 'fontawesome') || str_contains($html, 'font-awesome');
            $hasLight = str_contains($html, 'data-theme="light"');
            $noFatal = !str_contains($html, 'Fatal error') && !str_contains($html, 'Uncaught Exception');
            
            assertTest("Admin: {$name} rendered", strlen($html) > 500, "HTML length: " . strlen($html));
            assertTest("Admin: {$name} has FontAwesome loaded", $hasFA);
            assertTest("Admin: {$name} data-theme is light", $hasLight);
            assertTest("Admin: {$name} includes universal header & footer", str_contains($html, '<nav class="navbar dashboard-navbar" id="navbar"') && str_contains($html, 'class="navbar-inner"') && str_contains($html, '<footer class="footer">'));
            assertTest("Admin: {$name} zero fatal PHP errors", $noFatal);
        } catch (\Throwable $e) {
            ob_end_clean();
            assertTest("Admin: {$name} render exception", false, $e->getMessage());
        }
    }
} else {
    echo "  [WARN] No active admin found in DB\n";
}

echo "\n--- 8. Layout Proportions & Width Containment Verification ---\n";
$cssRoot = ROOT_PATH . '/public/css';
$authCss = file_get_contents($cssRoot . '/auth.css');
$authMin = file_get_contents($cssRoot . '/auth.min.css');
$respCss = file_get_contents($cssRoot . '/responsive.css');
$respMin = file_get_contents($cssRoot . '/responsive.min.css');
$dashCss = file_get_contents($cssRoot . '/dashboard.css');
$dashMin = file_get_contents($cssRoot . '/dashboard.min.css');
$styleCss = file_get_contents($cssRoot . '/style.css');
$styleMin = file_get_contents($cssRoot . '/style.min.css');

assertTest("auth.css & auth.min.css enforce sleek 420px single card and 1020px 2-card container", str_contains($authCss, 'max-width: 420px') && str_contains($authCss, 'max-width: 1020px') && str_contains($authMin, 'max-width:420px') && str_contains($authMin, 'max-width:1020px'));
assertTest("auth.css 2-card layout pairs calm 280px side benefit card with airy form card", str_contains($authCss, 'width: 280px') && str_contains($authMin, 'width:280px') && str_contains($authCss, '.auth-main-card') && str_contains($authMin, '.auth-main-card'));
assertTest("responsive.css & responsive.min.css do not override .auth-container with max-width: 100% !important", !preg_match('/\.auth-container[^{]*\{[^}]*max-width:\s*100%\s*!important/i', $respCss) && !preg_match('/\.auth-container[^{]*\{[^}]*max-width:\s*100%\s*!important/i', $respMin));
assertTest("responsive.css & style.css enforce 1120px-1180px desktop container bounds", str_contains($styleCss, '--container-max: 1160px') && str_contains($styleCss, '760px') && str_contains($respCss, '--container-width: 1120px') && str_contains($respMin, '--container-width:1120px'));
assertTest("dashboard.css & dashboard.min.css center workspace cleanly at 1080px (820px narrow)", str_contains($dashCss, '#dashboard-tab-content') && str_contains($dashCss, 'max-width: 1080px') && str_contains($dashCss, 'max-width: 820px') && str_contains($dashMin, 'max-width:1080px'));
assertTest("Universal header token is consistent 68px without height-shrinking scroll jumps", str_contains($styleCss, '--header-height: 68px') && str_contains($styleMin, '--header-height:68px') && !str_contains($styleMin, 'height:62px'));
$modernJs = file_get_contents(ROOT_PATH . '/public/js/modules/modern-select.js');
$modernMin = file_get_contents(ROOT_PATH . '/public/js/modules/modern-select.min.js');
assertTest("modern-select.js & modern-select.min.js guard hidden and custom-wrapped selects against double render", str_contains($modernJs, 'shouldSkipSelect') && str_contains($modernJs, 'custom-dropdown-wrap') && str_contains($modernMin, 'shouldSkipSelect') && str_contains($modernMin, 'custom-dropdown-wrap'));

echo "\n=======================================================\n";
echo "  QA AUDIT COMPLETE: {$passed} Passed, {$failed} Failed\n";
echo "=======================================================\n";

if ($failed > 0) {
    exit(1);
}
