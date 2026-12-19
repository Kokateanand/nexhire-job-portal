<?php
/**
 * Test Suite: iPad & Tablet Enterprise Responsive & Touch Optimization
 * 
 * Verifies:
 * 1. Apple iPadOS / iOS Web App Meta Tags across all layout templates (main, dashboard, auth)
 * 2. Viewport-fit=cover and format-detection (telephone=no) anti-link hijacking
 * 3. iPad Tablet Portrait Breakpoint (768px to 1024px) for iPad Mini, iPad 10.2", iPad Air, iPad Pro 11", iPad Pro 12.9"
 * 4. Off-canvas sidebar drawer & full-width workspace margin reset on iPad portrait
 * 5. Touch-friendly floating sidebar toggle button visibility and dimensions on iPad
 * 6. Responsive grid wrapping (.grid-6, .grid-4, .grid-3, .split-grid, .charts-grid) on iPad
 * 7. iPad Pro & Large Tablet Landscape Breakpoint (1025px to 1366px)
 * 8. Touch-First Human Interface Guidelines (@media (hover: none) and (pointer: coarse), 44px min touch targets)
 * 9. International user support: salary badge no-wrap, font smoothing, anti-auto-zoom (16px form controls)
 * 10. Minified CSS synchronization and hostinger_live parity
 */

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';

$passed = 0;
$failed = 0;

function testAssert(bool $cond, string $message, &$passed, &$failed): void {
    if ($cond) {
        echo "  [PASS] {$message}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$message}\n";
        $failed++;
    }
}

echo "=== Running iPad & Tablet Enterprise Responsive Test Suite ===\n\n";

// ── 1. Layout Meta Tags Audit (main.php, dashboard.php, auth.php) ──
echo "[1] Apple iPadOS / iOS Meta Tags & Viewport-fit Verification\n";
$layouts = [
    'main' => ROOT_PATH . '/app/Views/layouts/main.php',
    'dashboard' => ROOT_PATH . '/app/Views/layouts/dashboard.php',
    'auth' => ROOT_PATH . '/app/Views/layouts/auth.php'
];

$renderedFavicons = renderFaviconTags();
foreach ($layouts as $name => $path) {
    testAssert(file_exists($path), "Layout '{$name}.php' exists", $passed, $failed);
    $content = file_get_contents($path);

    testAssert(str_contains($content, 'viewport-fit=cover'), "Layout '{$name}.php' contains viewport-fit=cover for edge-to-edge iPad screens", $passed, $failed);
    testAssert(str_contains($content, 'apple-mobile-web-app-capable'), "Layout '{$name}.php' declares apple-mobile-web-app-capable", $passed, $failed);
    testAssert(str_contains($content, 'apple-mobile-web-app-status-bar-style'), "Layout '{$name}.php' declares apple-mobile-web-app-status-bar-style", $passed, $failed);
    testAssert(str_contains($content, 'apple-mobile-web-app-title') || (str_contains($content, 'renderFaviconTags()') && str_contains($renderedFavicons, 'apple-mobile-web-app-title')), "Layout '{$name}.php' declares apple-mobile-web-app-title", $passed, $failed);
    testAssert(str_contains($content, 'format-detection') && str_contains($content, 'telephone=no'), "Layout '{$name}.php' declares format-detection telephone=no (prevents salary/pincode auto-link on iPad)", $passed, $failed);
}

// ── 2. iPad Tablet Portrait Breakpoint (768px - 1024px) in responsive.css ──
echo "\n[2] iPad Tablet Portrait Breakpoint (768px to 1024px) Audit\n";
$cssPath = ROOT_PATH . '/public/css/responsive.css';
testAssert(file_exists($cssPath), "responsive.css exists at public/css/responsive.css", $passed, $failed);
$css = file_get_contents($cssPath);
$dashCssTablet = file_exists(ROOT_PATH . '/public/css/dashboard.css') ? file_get_contents(ROOT_PATH . '/public/css/dashboard.css') : '';
$combinedCss = $css . "\n" . $dashCssTablet;

testAssert(str_contains($css, '@media (min-width: 768px) and (max-width: 1024px)'), "responsive.css defines tablet portrait media query: (min-width: 768px) and (max-width: 1024px)", $passed, $failed);

// Sub-rules within tablet portrait
testAssert(str_contains($css, 'IPAD & TABLET ENTERPRISE OPTIMIZATIONS'), "responsive.css contains dedicated iPad & Tablet Enterprise section", $passed, $failed);

// Off-canvas sidebar
testAssert(str_contains($combinedCss, 'width: min(320px, 80vw) !important') || str_contains($combinedCss, 'transform: translateX(-100%) !important'), "Sidebar configured as off-canvas drawer on iPad portrait", $passed, $failed);

// Dashboard content margin-left reset
testAssert(str_contains($combinedCss, '.dashboard-content {') && str_contains($combinedCss, 'margin-left: 0 !important;'), "Dashboard content margin-left resets to 0 on iPad portrait for full-width readability", $passed, $failed);

// Toggle button visibility
testAssert(str_contains($combinedCss, '.sidebar-toggle-btn {') && str_contains($combinedCss, 'display: flex !important;'), "Sidebar toggle button made visible (display: flex) on iPad portrait", $passed, $failed);

// Grid adaptations for iPad
testAssert(str_contains($css, '.grid-4 { grid-template-columns: repeat(2, 1fr) !important;'), "Grid-4 wraps to 2 columns on iPad portrait to prevent squeezed cards", $passed, $failed);
testAssert(str_contains($css, '.grid-3 { grid-template-columns: repeat(2, 1fr) !important;'), "Grid-3 wraps cleanly on iPad portrait", $passed, $failed);
testAssert(str_contains($combinedCss, '.split-grid { grid-template-columns: 1fr !important;'), "Split-grid stacks gracefully on iPad portrait", $passed, $failed);
testAssert(str_contains($combinedCss, '.charts-grid { grid-template-columns: 1fr !important;'), "Charts-grid stacks into full-width cards on iPad portrait", $passed, $failed);

// ── 3. iPad Pro & Large Tablet Landscape Breakpoint (1025px - 1366px) ──
echo "\n[3] iPad Pro & Large Tablet Landscape (1025px to 1366px) Audit\n";
testAssert(str_contains($combinedCss, '@media (min-width: 1025px) and (max-width: 1366px)'), "CSS defines iPad Pro landscape query: (min-width: 1025px) and (max-width: 1366px)", $passed, $failed);
testAssert(str_contains($combinedCss, 'body.sidebar-collapsed .sidebar'), "iPad Pro landscape supports body.sidebar-collapsed for full-screen workspace mode", $passed, $failed);

// ── 4. Touch-First Guidelines (@media (hover: none) and (pointer: coarse)) ──
echo "\n[4] Touch-First Human Interface Guidelines (44px targets, safe areas)\n";
testAssert(str_contains($css, '@media (hover: none) and (pointer: coarse)'), "responsive.css defines pointer: coarse media query for iPad and touch devices", $passed, $failed);
testAssert(str_contains($css, 'min-height: 44px;') && str_contains($css, 'touch-action: manipulation;'), "Touch targets enforce minimum 44px height and touch-action: manipulation", $passed, $failed);
testAssert(str_contains($css, '-webkit-overflow-scrolling: touch;'), "Tables and sidebars enforce smooth inertia scrolling (-webkit-overflow-scrolling: touch)", $passed, $failed);
testAssert(str_contains($css, 'env(safe-area-inset-bottom'), "Layout respects Apple Home Indicator bar (safe-area-inset-bottom)", $passed, $failed);

// ── 5. International Users & Typography Refinements ──
echo "\n[5] International Users & Anti-Zoom Verification\n";
testAssert(str_contains($css, 'white-space: nowrap !important;') && str_contains($css, '.salary-badge'), "Salary and currency badges enforce white-space: nowrap for multi-currency safety", $passed, $failed);
testAssert(str_contains($css, '-webkit-font-smoothing: antialiased;'), "Global typography enforces WebKit antialiasing and subpixel rendering", $passed, $failed);
testAssert(str_contains($css, 'font-size: 16px !important;'), "Form controls enforce 16px font-size on tablet viewports (prevents iOS auto-zoom on input focus)", $passed, $failed);

// ── 6. Minified CSS Synchronization & Hash Parity ──
echo "\n[6] Minified CSS & Hostinger Live Parity Audit\n";
$minCssPath = ROOT_PATH . '/public/css/responsive.min.css';
testAssert(file_exists($minCssPath), "responsive.min.css exists", $passed, $failed);
$minCss = file_get_contents($minCssPath);
testAssert(str_contains($minCss, 'min-width:768px') && str_contains($minCss, 'max-width:1024px'), "responsive.min.css contains compiled tablet portrait rules", $passed, $failed);
testAssert(str_contains($minCss, 'pointer:coarse'), "responsive.min.css contains compiled touch rules", $passed, $failed);

// Verify hostinger_live parity
$checkFiles = [
    'app/Views/layouts/main.php',
    'app/Views/layouts/dashboard.php',
    'app/Views/layouts/auth.php',
    'public/css/responsive.css',
    'public/css/responsive.min.css'
];

foreach ($checkFiles as $file) {
    $src = ROOT_PATH . '/' . $file;
    $dst = ROOT_PATH . '/hostinger_live/' . $file;
    testAssert(file_exists($dst), "hostinger_live/{$file} exists", $passed, $failed);
    $hashSrc = hash_file('sha256', $src);
    $hashDst = hash_file('sha256', $dst);
    testAssert($hashSrc === $hashDst, "SHA-256 parity match for {$file}", $passed, $failed);
}

echo "\n=======================================================\n";
echo "iPad & Tablet Enterprise Responsive Test Suite Completed.\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
echo "=======================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
