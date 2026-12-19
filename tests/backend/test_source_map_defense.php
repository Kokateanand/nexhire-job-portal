<?php
/**
 * NexHire - Source Map Defense Automated Test Suite (Domain 17)
 *
 * Verifies multi-layered defenses against exposed source maps without source greps or hostinger_live/ dependencies:
 * Section 1: Live HTTP-Level Direct URL Blocking & Access Control (.map, .js.map, .css.map)
 * Section 2: Live HTTP Header Stripping & Security Headers Verification
 * Section 3: SourceMapGuard::isSourceMapPath() Pattern Matching
 * Section 4: SourceMapGuard Directive Stripping & Base64 Map Elimination
 * Section 5: Directory Auditing, Asset Sanitization & Public Asset Cleanliness
 * Section 6: Web Server Apache Configuration Regex Evaluation (.htaccess) & Live Static Asset Serving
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
require_once __DIR__ . '/../../app/Core/SourceMapGuard.php';

use App\Core\SourceMapGuard;

$passed = 0;
$failed = 0;
$testNum = 0;

function assertTest(string $description, bool $condition, string $detail = ''): void {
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
echo " NexHire Security Audit: Source Map Defense Suite (Domain 17)\n";
echo "====================================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];

// -------------------------------------------------------------------------
// SECTION 1: Live HTTP Direct Request Blocking
// -------------------------------------------------------------------------
echo "--- Section 1: HTTP Direct Request Blocking ---\n";

$mapUrls = [
    '/assets/js/app.js.map' => 'Standard JS Source Map (.js.map)',
    '/assets/css/style.css.map' => 'Standard CSS Source Map (.css.map)',
    '/dist/bundle.map' => 'Generic Bundle Map (.map)',
    '/app.map' => 'Root Map File (.map)',
    '/assets/js/app.JS.MAP' => 'Uppercase Extension (.JS.MAP)',
    '/assets/css/STYLE.CSS.MAP' => 'Uppercase CSS Map (.CSS.MAP)',
    '/assets/js/app.js.map?v=1.2.3' => 'Query String Bypass Attempt (?v=1.2.3)',
    '/assets/css/style.css.map?cache=none' => 'Query String Bypass Attempt (?cache=none)',
    '/modules/dashboard/widgets/chart.min.js.map' => 'Deep Nested Source Map (.min.js.map)',
    '/dist/app.map.js' => 'Reversed Map Extension (.map.js)',
];

foreach ($mapUrls as $path => $label) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $path);
    $blocked = ($res['code'] === 404 || $res['code'] === 403);
    $noLeak = !str_contains($res['body'], '"version":3') && !str_contains($res['body'], 'Fatal error');
    assertTest("Direct request for {$label} returns HTTP 404/403", $blocked && $noLeak, "HTTP Code: {$res['code']}");
}

// -------------------------------------------------------------------------
// SECTION 2: Header Stripping & Security Headers Verification
// -------------------------------------------------------------------------
echo "\n--- Section 2: Header Stripping & Security Headers ---\n";

$indexRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/');
$loginRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login');
$jsAsset  = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/app.js');

assertTest("HTTP response on / does not contain SourceMap header", !preg_match('/^sourcemap:/im', $indexRes['headers']));
assertTest("HTTP response on / does not contain X-SourceMap header", !preg_match('/^x-sourcemap:/im', $indexRes['headers']));
assertTest("HTTP response on /login does not contain SourceMap header", !preg_match('/^sourcemap:/im', $loginRes['headers']));
assertTest("HTTP response on /login does not contain X-SourceMap header", !preg_match('/^x-sourcemap:/im', $loginRes['headers']));
assertTest("Live /js/app.js emits zero sourceMappingURL directives", !SourceMapGuard::hasSourceMapDirective($jsAsset['body']));
assertTest("X-Content-Type-Options: nosniff header present", stripos($indexRes['headers'], 'X-Content-Type-Options: nosniff') !== false);
assertTest("X-Frame-Options: SAMEORIGIN header present", stripos($indexRes['headers'], 'X-Frame-Options: SAMEORIGIN') !== false);
assertTest("X-XSS-Protection: 0 modern security header present", stripos($indexRes['headers'], 'X-XSS-Protection: 0') !== false);

// -------------------------------------------------------------------------
// SECTION 3: SourceMapGuard::isSourceMapPath() Unit Tests
// -------------------------------------------------------------------------
echo "\n--- Section 3: SourceMapGuard::isSourceMapPath() Tests ---\n";

foreach ([
    '/dist/app.js.map',
    '/assets/css/theme.css.map',
    'bundle.map',
    'app.min.js.map',
    'style.MAP',
    'https://example.com/assets/bundle.js.map?v=2#hash',
    '/js/scripts.map.js',
    '/css/main.map.css',
    '../secret/vendor.js.map',
] as $path) {
    assertTest("isSourceMapPath() correctly flags: {$path}", SourceMapGuard::isSourceMapPath($path));
}

foreach ([
    '/assets/js/app.js',
    '/assets/css/style.css',
    '/js/map_init.js',
    '/js/sitemap.xml',
    '/api/v1/jobs/mapping',
    '/dashboard/google_maps_loader.js',
    'https://cdn.example.com/leaflet.js',
] as $path) {
    assertTest("isSourceMapPath() permits legitimate file: {$path}", !SourceMapGuard::isSourceMapPath($path));
}

// -------------------------------------------------------------------------
// SECTION 4: Directive Stripping & Base64 Map Elimination
// -------------------------------------------------------------------------
echo "\n--- Section 4: Directive Stripping & Base64 Maps ---\n";

$singleLineJs = "console.log('App init');\n//# sourceMappingURL=app.js.map\n";
assertTest("hasSourceMapDirective() detects single-line JS directive", SourceMapGuard::hasSourceMapDirective($singleLineJs));
$cleanedJs = SourceMapGuard::stripSourceMapDirectives($singleLineJs);
assertTest("stripSourceMapDirectives() removes single-line JS directive", !SourceMapGuard::hasSourceMapDirective($cleanedJs) && str_contains($cleanedJs, "console.log('App init');"));

$legacyJs = "function foo(){ return 1; }\n//@ sourceMappingURL=legacy.js.map\n";
assertTest("hasSourceMapDirective() detects legacy //@ JS directive", SourceMapGuard::hasSourceMapDirective($legacyJs));
assertTest("stripSourceMapDirectives() removes legacy //@ JS directive", !SourceMapGuard::hasSourceMapDirective(SourceMapGuard::stripSourceMapDirectives($legacyJs)));

$cssContent = ".btn { color: red; }\n/*# sourceMappingURL=style.css.map */\n";
assertTest("hasSourceMapDirective() detects CSS multiline directive", SourceMapGuard::hasSourceMapDirective($cssContent));
$cleanedCss = SourceMapGuard::stripSourceMapDirectives($cssContent);
assertTest("stripSourceMapDirectives() removes CSS multiline directive", !SourceMapGuard::hasSourceMapDirective($cleanedCss) && str_contains($cleanedCss, ".btn { color: red; }"));

$legacyCss = ".container { display: flex; }\n/*@ sourceMappingURL=container.css.map */\n";
assertTest("hasSourceMapDirective() detects legacy /*@ CSS directive", SourceMapGuard::hasSourceMapDirective($legacyCss));
assertTest("stripSourceMapDirectives() removes legacy /*@ CSS directive", !SourceMapGuard::hasSourceMapDirective(SourceMapGuard::stripSourceMapDirectives($legacyCss)));

$base64Map = "const x = 42;\n//# sourceMappingURL=data:application/json;base64,eyJ2ZXJzaW9uIjozLCJmaWxlIjoiYXBwLmpzIiwic291cmNlcyI6WyJhcHAudHMiXSwibmFtZXMiOltdLCJtYXBwaW5ncyI6IkFBQUEifQ==\n";
assertTest("hasSourceMapDirective() detects inline Base64 data URI map", SourceMapGuard::hasSourceMapDirective($base64Map));
$cleanedBase64 = SourceMapGuard::stripSourceMapDirectives($base64Map);
assertTest("stripSourceMapDirectives() removes inline Base64 data URI map", !SourceMapGuard::hasSourceMapDirective($cleanedBase64) && str_contains($cleanedBase64, "const x = 42;"));

$cleanJs = "const token = 'xyz';\nconsole.log(token);\n";
assertTest("stripSourceMapDirectives() leaves clean code intact", SourceMapGuard::stripSourceMapDirectives($cleanJs) === $cleanJs);

// -------------------------------------------------------------------------
// SECTION 5: Directory Auditing & Asset Sanitization (Temp Sys Dir)
// -------------------------------------------------------------------------
echo "\n--- Section 5: Directory Auditing & Asset Sanitization ---\n";

$tempDir = str_replace('\\', '/', sys_get_temp_dir() . '/nh_map_test_' . bin2hex(random_bytes(4)));
mkdir($tempDir, 0777, true);

$testJsPath = $tempDir . '/test.js';
$testCssPath = $tempDir . '/test.css';
$testMapPath = $tempDir . '/test.js.map';

file_put_contents($testJsPath, "function test(){ return true; }\n//# sourceMappingURL=test.js.map\n");
file_put_contents($testCssPath, "body { margin: 0; }\n/*# sourceMappingURL=test.css.map */\n");
file_put_contents($testMapPath, '{"version":3,"file":"test.js","sources":["test.ts"],"mappings":""}');

$scan = SourceMapGuard::scanDirectory($tempDir);
assertTest("scanDirectory() accurately detects .map file", in_array($testMapPath, $scan['map_files'], true));
assertTest("scanDirectory() accurately detects assets with directives", count($scan['files_with_directives']) === 2);

$purgeResult = SourceMapGuard::purgeSourceMaps($tempDir);
assertTest("purgeSourceMaps() deleted 1 map file", $purgeResult['deleted_maps'] === 1);
assertTest("purgeSourceMaps() sanitized 2 asset files", $purgeResult['sanitized_assets'] === 2);
assertTest(".map file was removed from disk", !file_exists($testMapPath));
assertTest("test.js no longer contains source map directive", !SourceMapGuard::hasSourceMapDirective((string)file_get_contents($testJsPath)));
assertTest("test.css no longer contains source map directive", !SourceMapGuard::hasSourceMapDirective((string)file_get_contents($testCssPath)));
assertTest("assertNoExposedMaps() returns true on cleaned directory", SourceMapGuard::assertNoExposedMaps($tempDir));

@unlink($testJsPath);
@unlink($testCssPath);
@rmdir($tempDir);

$publicScan = SourceMapGuard::scanDirectory(dirname(__DIR__, 2) . '/public');
assertTest("Live public/ directory contains zero .map files", count($publicScan['map_files']) === 0, "Found: " . count($publicScan['map_files']));
assertTest("assertNoExposedMaps() passes for public/ directory", SourceMapGuard::assertNoExposedMaps(dirname(__DIR__, 2) . '/public'));

// -------------------------------------------------------------------------
// SECTION 6: Apache .htaccess Rule Evaluation (Self-Contained, No hostinger_live)
// -------------------------------------------------------------------------
echo "\n--- Section 6: Web Server Configuration (.htaccess Rule Check) ---\n";

$rootDir = dirname(__DIR__, 2);
foreach (['public/.htaccess', '.htaccess'] as $relHt) {
    $ht = (string)file_get_contents($rootDir . '/' . $relHt);
    preg_match_all('/RewriteRule\s+([^\s]+)\s+-\s+\[[^\]]*F[^\]]*\]/i', $ht, $rwM);
    $matchedMapRewrite = false;
    foreach ($rwM[1] ?? [] as $pat) {
        if (@preg_match('#' . str_replace('#', '\#', $pat) . '#i', 'assets/app.js.map')) {
            $matchedMapRewrite = true;
            break;
        }
    }
    assertTest("{$relHt} RewriteRule denies .map paths", $matchedMapRewrite);
}

$publicHt = (string)file_get_contents($rootDir . '/public/.htaccess');
preg_match_all('/<FilesMatch\s+"([^"]+)"/i', $publicHt, $fmM);
$matchedMapFile = false;
foreach ($fmM[1] ?? [] as $pat) {
    if (@preg_match('#' . str_replace('#', '\#', $pat) . '#i', 'app.js.map')) {
        $matchedMapFile = true;
        break;
    }
}
assertTest("public/.htaccess FilesMatch rule matches 'app.js.map'", $matchedMapFile);
assertTest("public/.htaccess unsets SourceMap headers", stripos($publicHt, 'Header unset SourceMap') !== false && stripos($publicHt, 'Header unset X-SourceMap') !== false);
assertTest("Obsolete production_release directory does not exist", !is_dir($rootDir . '/production_release'));

echo "\n====================================================================\n";
echo " Source Map Defense Audit Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

exit($failed > 0 ? 1 : 0);
