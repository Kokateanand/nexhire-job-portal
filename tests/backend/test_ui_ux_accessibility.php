<?php
/**
 * test_ui_ux_accessibility.php
 * Behavioral HTTP & Asset verification suite for UI, UX, Responsive behavior, and Accessibility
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
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Models/PasswordReset.php';

$totalPassed = 0;
$totalFailed = 0;

function assertCondition(bool $condition, string $label): void {
    global $totalPassed, $totalFailed;
    if ($condition) {
        $totalPassed++;
        echo "  [PASS] {$label}\n";
    } else {
        $totalFailed++;
        echo "  [FAIL] {$label}\n";
    }
}

echo "\n=======================================================\n";
echo "--- UI, UX, Responsive & Accessibility Verification ---\n";
echo "=======================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$adminJar  = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');

// 1. Served Design Tokens & Color Contrast Tokens
echo "1. Served Design Tokens & Color Contrast Tokens:\n";
$styleRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/style.css');
$uiDefRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/ui-deferred.css');
$respRes  = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/responsive.css');

assertCondition($styleRes['code'] === 200, "Served /css/style.css returns HTTP 200");
assertCondition($uiDefRes['code'] === 200, "Served /css/ui-deferred.css returns HTTP 200");
assertCondition($respRes['code'] === 200, "Served /css/responsive.css returns HTTP 200");

$styleCss = $styleRes['body'];
$uiDeferredCss = $uiDefRes['body'];
$respCss = $respRes['body'] . "\n" . $uiDeferredCss;
$styleAllCss = $styleCss . "\n" . $uiDeferredCss;

assertCondition(strpos($styleCss, '--link-color: #4338CA;') !== false, "Served style.css defines accessible --link-color: #4338CA");
assertCondition(strpos($styleCss, '--link-hover-color: #312E81;') !== false, "Served style.css defines --link-hover-color: #312E81");
assertCondition(strpos($styleCss, '--link-color: #A594FD;') !== false, "Served style.css defines high-contrast dark --link-color: #A594FD");
assertCondition(strpos($styleCss, 'color: var(--link-color') !== false, "Served style.css applies var(--link-color) to links");

// 2. Served Location & Lifecycle Scripts
echo "\n2. Served Location & PJAX Lifecycle Scripts:\n";
$locStubRes1 = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/location.js');
$locStubRes2 = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/location_hierarchy.js');
$locSelRes   = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/location-selector.js');
$dashTabsRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/modules/dashboard-tabs.js');
$dashJsRes   = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/dashboard.js');
$appJsRes    = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/app.js');
$chatbotJsRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/modules/chatbot.js');

assertCondition($locStubRes1['code'] === 200, "Served /js/location.js stub returns HTTP 200");
assertCondition($locStubRes2['code'] === 200, "Served /js/location_hierarchy.js stub returns HTTP 200");
assertCondition($locSelRes['code'] === 200, "Served /js/location-selector.js returns HTTP 200");

$locSelJs = $locSelRes['body'];
assertCondition(strpos($locSelJs, 'location-selector-styles') !== false, "location-selector.js guards style injection against duplicates");
assertCondition(strpos($locSelJs, "role', 'combobox'") !== false, "Searchable select trigger sets role='combobox'");
assertCondition(strpos($locSelJs, "role', 'listbox'") !== false, "Searchable select options list sets role='listbox'");
assertCondition(strpos($locSelJs, "role', 'option'") !== false, "Searchable select option item sets role='option'");
assertCondition(strpos($locSelJs, "window.addEventListener('tab:loaded'") === false, "Eliminated duplicate window.addEventListener('tab:loaded')");

// 3. Dynamic PJAX / Lifecycle Cleanup
echo "\n3. Dynamic Page / PJAX Lifecycle Management:\n";
$dashRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/dashboard', 'GET', null, [], $seekerJar);
assertCondition($dashRes['code'] === 200, "Authenticated GET /seeker/dashboard returns HTTP 200");
$dashPjaxSource = $dashRes['body'] . "\n" . $dashTabsRes['body'];
assertCondition(strpos($dashPjaxSource, "tab:unload") !== false, "Dashboard / dashboard-tabs.js fires tab:unload before swapping content");
assertCondition(strpos($dashPjaxSource, "window.__tabAbortController") !== false, "Dashboard / dashboard-tabs.js manages AbortController lifecycle");
assertCondition(strpos($dashJsRes['body'], 'window.registerTabListener') !== false, "Served dashboard.js defines window.registerTabListener helper");
assertCondition(strpos($dashJsRes['body'], "document.addEventListener('tab:loaded'") !== false, "Served dashboard.js re-initializes widgets on tab:loaded");

// 4. Responsive CSS - Sticky Sidebars, Modals & Tables
echo "\n4. Responsive Behavior (Served CSS):\n";
assertCondition(strpos($respCss, 'position: static !important;') !== false, "Desktop sticky sidebars reset to static on <= 768px");
assertCondition(strpos($respCss, 'width: calc(100vw - 24px) !important;') !== false, "Mobile modals constrained to viewport width on <= 768px");
assertCondition(strpos($respCss, 'max-height: calc(100vh - 32px) !important;') !== false, "Mobile modals constrained to viewport height on <= 768px");
assertCondition(strpos($respCss, 'table:not(.table-stacked)') !== false, "Unstacked mobile tables have horizontal scroll min-width protection");
assertCondition(strpos($respCss, '@media (max-width: 360px)') !== false, "Micro-viewport (<360px) adaptation rules present");

// 5. Loading, Error, and Empty States
echo "\n5. Loading, Error, and Empty States:\n";
assertCondition(strpos($styleAllCss, '.btn-loading') !== false, "Served CSS defines .btn-loading state");
assertCondition(strpos($styleAllCss, '.loading-state') !== false, "Served CSS defines .loading-state placeholder");
assertCondition(strpos($styleAllCss, '.error-state') !== false, "Served CSS defines .error-state container");
assertCondition(strpos($styleAllCss, '.empty-state') !== false, "Served CSS defines .empty-state container");

// 6. Form Feedback Tokens
echo "\n6. Form Feedback Consistency:\n";
assertCondition(strpos($styleAllCss, '.form-control.is-valid') !== false, "Served CSS defines .form-control.is-valid styling");
assertCondition(strpos($styleAllCss, '.form-control.is-invalid') !== false, "Served CSS defines .form-control.is-invalid styling");
assertCondition(strpos($styleAllCss, '.valid-feedback') !== false, "Served CSS defines .valid-feedback styling");
assertCondition(strpos($styleAllCss, '.invalid-feedback') !== false, "Served CSS defines .invalid-feedback styling");

// 7. Accessibility - Live Rendered HTML Across Public, Auth, Dashboard & Admin Pages
echo "\n7. Live Rendered Accessibility & Keyboard Navigation:\n";
$homeRes     = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/');
$contactRes  = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/contact');
$registerRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/register');
$loginRes    = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login');
$forgotRes   = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/forgot-password');

$seekerRow = $db->query("SELECT id, email FROM users WHERE email = 'audit_seeker@example.test' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$resetTok = '';
if ($seekerRow) {
    $resetTok = (new PasswordReset())->createToken((int)$seekerRow['id'], (string)$seekerRow['email'], 10);
    register_shutdown_function(static function () use ($db, $resetTok): void {
        if ($resetTok !== '') {
            try { $db->prepare("DELETE FROM password_resets WHERE token = ?")->execute([hash('sha256', $resetTok)]); } catch (\Throwable $e) {}
        }
    });
}
$resetRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/reset-password?token=' . urlencode($resetTok));

$jobSlug = (string)($db->query("SELECT slug FROM jobs WHERE deleted_at IS NULL AND status = 'active' LIMIT 1")->fetchColumn() ?: '');
$jobRes = $jobSlug !== '' ? \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs/' . $jobSlug) : ['code' => 404, 'body' => ''];
$blogCreateRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/cms/blogs/create', 'GET', null, [], $adminJar);

$mainHtml = $homeRes['body'];
assertCondition(strpos($mainHtml, 'class="skip-to-content"') !== false, "Rendered / includes skip-to-content accessibility link");
assertCondition(strpos($mainHtml, 'id="main-content"') !== false, "Rendered / includes focusable target main-content");
assertCondition(strpos($dashRes['body'], 'class="skip-to-content"') !== false, "Rendered /seeker/dashboard includes skip-to-content link");
assertCondition(strpos($dashRes['body'], 'id="main-dashboard-content"') !== false, "Rendered /seeker/dashboard includes target main-dashboard-content");
assertCondition(strpos($loginRes['body'], 'class="skip-to-content"') !== false, "Rendered /login includes skip-to-content link");
assertCondition(strpos($loginRes['body'], 'id="main-auth-content"') !== false, "Rendered /login includes target main-auth-content");

assertCondition($contactRes['code'] === 200 && strpos($contactRes['body'], 'for="contact_name"') !== false, "Rendered /contact binds label for contact_name");
assertCondition(strpos($contactRes['body'], 'for="contact_email"') !== false, "Rendered /contact binds label for contact_email");
assertCondition(strpos($contactRes['body'], 'for="contact_message"') !== false, "Rendered /contact binds label for contact_message");

assertCondition($registerRes['code'] === 200 && strpos($registerRes['body'], 'for="fullName"') !== false, "Rendered /register binds label for fullName");
assertCondition(strpos($registerRes['body'], 'for="email"') !== false, "Rendered /register binds label for email");
assertCondition(strpos($registerRes['body'], 'for="mobile"') !== false, "Rendered /register binds label for mobile");
assertCondition(strpos($registerRes['body'], 'for="password"') !== false, "Rendered /register binds label for password");

assertCondition(strpos($mainHtml, 'role="dialog"') !== false, "Rendered / chatbot dialog has role='dialog'");
assertCondition(strpos($mainHtml, 'role="log"') !== false, "Rendered / chatbot message pane has role='log'");
assertCondition(strpos($mainHtml, 'aria-label="Send message"') !== false, "Rendered / chatbot send button has descriptive aria-label");
assertCondition(strpos($chatbotJsRes['body'], 'Escape') !== false, "Served chatbot.js closes dialog on Escape key");

assertCondition(strpos($dashRes['body'], 'role="dialog"') !== false && strpos($dashRes['body'], 'aria-modal="true"') !== false, "Rendered /seeker/dashboard modal exposes role='dialog' & aria-modal='true'");
assertCondition(strpos($appJsRes['body'], 'Escape') !== false, "Served app.js dismisses modal/toast via Escape key");
assertCondition(strpos($appJsRes['body'], "'role', 'region'") !== false, "Served app.js toast container sets role='region'");

assertCondition($resetRes['code'] === 200 && strpos($resetRes['body'], 'for="password"') !== false, "Rendered /reset-password binds label for password");
assertCondition(strpos($resetRes['body'], 'for="confirm_password"') !== false, "Rendered /reset-password binds label for confirm_password");
assertCondition(strpos($resetRes['body'], 'aria-label="Action"') === false, "Rendered /reset-password avoids generic aria-label='Action'");

assertCondition($forgotRes['code'] === 200 && strpos($forgotRes['body'], 'for="forgot_email"') !== false, "Rendered /forgot-password binds label for forgot_email");
assertCondition(strpos($forgotRes['body'], 'aria-label="Action"') === false, "Rendered /forgot-password avoids generic aria-label='Action'");

assertCondition($jobRes['code'] === 200 && strpos($jobRes['body'], 'aria-label="Back to Jobs"') !== false, "Rendered /jobs/{slug} mobile bar has accessible Back button");
assertCondition(strpos($jobRes['body'], 'aria-label="Share this job on WhatsApp"') !== false, "Rendered /jobs/{slug} mobile bar has accessible WhatsApp share button");
assertCondition($blogCreateRes['code'] === 200 && strpos($blogCreateRes['body'], 'aria-label="Action"') === false, "Rendered /admin/blogs/create avoids generic aria-label='Action'");

echo "\n=======================================================\n";
echo "Total Assertions: " . ($totalPassed + $totalFailed) . "\n";
echo "Passed: {$totalPassed}\n";
echo "Failed: {$totalFailed}\n";
echo "=======================================================\n\n";

if ($totalFailed > 0) {
    exit(1);
}
exit(0);
