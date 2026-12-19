<?php
/**
 * Test Suite: iPad & Tablet Responsive & Touch Optimization (Live HTTP Verification)
 *
 * Verifies rendered HTML layouts and served CSS assets over HTTP:
 * 1. Apple iPadOS / iOS Web App Meta Tags rendered in /, /login, and /seeker/dashboard
 * 2. Viewport-fit=cover and format-detection (telephone=no) anti-link hijacking
 * 3. iPad Tablet Portrait Breakpoint (768px to 1024px) served in CSS
 * 4. Off-canvas sidebar drawer, full-width workspace margin reset, and toggle visibility
 * 5. Responsive grid wrapping (.grid-4, .grid-3, .split-grid, .charts-grid)
 * 6. iPad Pro & Large Tablet Landscape Breakpoint (1025px to 1366px)
 * 7. Touch-First guidelines (pointer: coarse, 44px min touch targets, safe-area-inset-bottom)
 * 8. International user support (salary badge no-wrap, font smoothing, 16px anti-auto-zoom)
 * 9. Minified CSS asset delivery and parity over live HTTP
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

$passed = 0;
$failed = 0;

function testAssert(bool $cond, string $message, int &$passed, int &$failed): void {
    if ($cond) {
        echo "  [PASS] {$message}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$message}\n";
        $failed++;
    }
}

echo "=== Running iPad & Tablet Responsive HTTP Behavioral Test Suite ===\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];

$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');

// ── 1. Live HTTP Layout Meta Tags Audit (/, /login, /seeker/dashboard) ──
echo "[1] Apple iPadOS / iOS Meta Tags & Viewport-fit Verification (Live HTTP)\n";
$pages = [
    'main (/)'                  => ['path' => '/', 'jar' => null],
    'auth (/login)'             => ['path' => '/login', 'jar' => null],
    'dashboard (/seeker/dashboard)' => ['path' => '/seeker/dashboard', 'jar' => $seekerJar],
];

foreach ($pages as $label => $cfg) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $cfg['path'], 'GET', null, [], $cfg['jar']);
    testAssert($res['code'] === 200, "Live GET {$cfg['path']} returns HTTP 200 (got {$res['code']})", $passed, $failed);
    $html = $res['body'];

    testAssert(str_contains($html, 'viewport-fit=cover'), "Rendered {$label} contains viewport-fit=cover", $passed, $failed);
    testAssert(str_contains($html, 'apple-mobile-web-app-capable'), "Rendered {$label} declares apple-mobile-web-app-capable", $passed, $failed);
    testAssert(str_contains($html, 'apple-mobile-web-app-status-bar-style'), "Rendered {$label} declares apple-mobile-web-app-status-bar-style", $passed, $failed);
    testAssert(str_contains($html, 'apple-mobile-web-app-title'), "Rendered {$label} declares apple-mobile-web-app-title", $passed, $failed);
    testAssert(str_contains($html, 'format-detection') && str_contains($html, 'telephone=no'), "Rendered {$label} declares format-detection telephone=no", $passed, $failed);
}

// ── 2. Live Served CSS Assets (/css/responsive.css, /css/dashboard.css, /css/responsive.min.css) ──
echo "\n[2] iPad Tablet Portrait Breakpoint (768px to 1024px) via Served CSS\n";
$respRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/responsive.css');
$dashRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/dashboard.css');
$minRes  = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/responsive.min.css');

testAssert($respRes['code'] === 200, "Served /css/responsive.css returns HTTP 200", $passed, $failed);
testAssert($dashRes['code'] === 200, "Served /css/dashboard.css returns HTTP 200", $passed, $failed);
testAssert($minRes['code'] === 200, "Served /css/responsive.min.css returns HTTP 200", $passed, $failed);

$css = $respRes['body'];
$dashCssTablet = $dashRes['body'];
$combinedCss = $css . "\n" . $dashCssTablet;

testAssert(str_contains($css, '@media (min-width: 768px) and (max-width: 1024px)'), "Served responsive.css defines tablet portrait query (768px-1024px)", $passed, $failed);
testAssert(str_contains($combinedCss, 'width: min(320px, 80vw) !important') || str_contains($combinedCss, 'transform: translateX(-100%) !important'), "Served CSS configures off-canvas sidebar drawer on iPad portrait", $passed, $failed);
testAssert(str_contains($combinedCss, '.dashboard-content {') && str_contains($combinedCss, 'margin-left: 0 !important;'), "Served CSS resets .dashboard-content margin-left on iPad portrait", $passed, $failed);
testAssert(str_contains($combinedCss, '.sidebar-toggle-btn {') && str_contains($combinedCss, 'display: flex !important;'), "Served CSS reveals .sidebar-toggle-btn on iPad portrait", $passed, $failed);
testAssert(str_contains($css, '.grid-4 { grid-template-columns: repeat(2, 1fr) !important;'), "Served responsive.css wraps .grid-4 to 2 columns on iPad portrait", $passed, $failed);
testAssert(str_contains($css, '.grid-3 { grid-template-columns: repeat(2, 1fr) !important;'), "Served responsive.css wraps .grid-3 on iPad portrait", $passed, $failed);
testAssert(str_contains($combinedCss, '.split-grid { grid-template-columns: 1fr !important;'), "Served CSS stacks .split-grid on iPad portrait", $passed, $failed);
testAssert(str_contains($combinedCss, '.charts-grid { grid-template-columns: 1fr !important;'), "Served CSS stacks .charts-grid on iPad portrait", $passed, $failed);

// ── 3. iPad Pro & Large Tablet Landscape Breakpoint (1025px - 1366px) ──
echo "\n[3] iPad Pro & Large Tablet Landscape (1025px to 1366px)\n";
testAssert(str_contains($combinedCss, '@media (min-width: 1025px) and (max-width: 1366px)'), "Served CSS defines iPad Pro landscape query (1025px-1366px)", $passed, $failed);
testAssert(str_contains($combinedCss, 'body.sidebar-collapsed .sidebar'), "Served CSS supports body.sidebar-collapsed for landscape workspace mode", $passed, $failed);

// ── 4. Touch-First Guidelines (@media (hover: none) and (pointer: coarse)) ──
echo "\n[4] Touch-First Human Interface Guidelines (44px targets, safe areas)\n";
testAssert(str_contains($css, '@media (hover: none) and (pointer: coarse)'), "Served responsive.css defines pointer: coarse media query", $passed, $failed);
testAssert(str_contains($css, 'min-height: 44px;') && str_contains($css, 'touch-action: manipulation;'), "Served CSS enforces 44px min-height and touch-action: manipulation", $passed, $failed);
testAssert(str_contains($css, '-webkit-overflow-scrolling: touch;'), "Served CSS enables smooth inertia scrolling", $passed, $failed);
testAssert(str_contains($css, 'env(safe-area-inset-bottom'), "Served CSS respects safe-area-inset-bottom", $passed, $failed);

// ── 5. International Users & Typography Refinements ──
echo "\n[5] International Users & Anti-Zoom Verification\n";
testAssert(str_contains($css, 'white-space: nowrap !important;') && str_contains($css, '.salary-badge'), "Served CSS enforces white-space: nowrap on .salary-badge", $passed, $failed);
testAssert(str_contains($css, '-webkit-font-smoothing: antialiased;'), "Served CSS enforces WebKit font antialiasing", $passed, $failed);
testAssert(str_contains($css, 'font-size: 16px !important;'), "Served CSS enforces 16px form control font-size against iOS auto-zoom", $passed, $failed);

// ── 6. Minified CSS Synchronization Check ──
echo "\n[6] Served Minified CSS Verification\n";
$minCss = $minRes['body'];
testAssert(str_contains($minCss, 'min-width:768px') && str_contains($minCss, 'max-width:1024px'), "Served /css/responsive.min.css contains compiled tablet portrait rules", $passed, $failed);
testAssert(str_contains($minCss, 'pointer:coarse'), "Served /css/responsive.min.css contains compiled touch rules", $passed, $failed);

echo "\n=======================================================\n";
echo "iPad & Tablet Responsive Test Suite Completed.\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
echo "=======================================================\n";

exit($failed > 0 ? 1 : 0);
