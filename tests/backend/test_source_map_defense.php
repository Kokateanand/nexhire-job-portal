<?php
/**
 * NexHire - Source Map Defense Automated Test Suite (Domain 17)
 *
 * CWE-540: Inclusion of Sensitive Information in Source Code
 * OWASP A05:2021: Security Misconfiguration
 *
 * Verifies multi-layered defenses against exposed source maps and source code leakage:
 * Section 1: HTTP-Level Direct URL Blocking & Access Control
 * Section 2: Header Stripping & Security Headers Verification
 * Section 3: SourceMapGuard::isSourceMapPath() Pattern Matching
 * Section 4: SourceMapGuard Directive Stripping & Base64 Map Elimination
 * Section 5: Directory Auditing, Asset Sanitization & Production State
 * Section 6: Web Server Configuration (.htaccess & rewrite rules)
 */

define('TESTING', true);
define('IN_UNIT_TEST', true);

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/SourceMapGuard.php';
require_once __DIR__ . '/../../app/Core/Router.php';

use App\Core\SourceMapGuard;
use App\Core\Router;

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

function httpGet(string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_NOBODY => false,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($response ?: '', 0, $headerSize);
    $body = substr($response ?: '', $headerSize);
    curl_close($ch);
    return [
        'code' => $httpCode,
        'headers' => $headers,
        'body' => $body
    ];
}

$baseUrl = 'http://127.0.0.1:8000';

// Ensure ephemeral test server is running
$serverProcess = null;
$fp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 1);
if ($fp) {
    fclose($fp);
} else {
    $logFile = dirname(__DIR__, 2) . '/writable/logs/test_server.log';
    $desc = [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']];
    $serverProcess = proc_open('php -S 127.0.0.1:8000 -t public public/index.php', $desc, $pipes, dirname(__DIR__, 2));
    for ($i = 0; $i < 20; $i++) {
        usleep(150000); // 150ms
        $testFp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 0.5);
        if ($testFp) {
            fclose($testFp);
            break;
        }
    }
    register_shutdown_function(function() use (&$serverProcess) {
        if ($serverProcess) {
            $status = proc_get_status($serverProcess);
            if (!empty($status['pid'])) {
                exec("taskkill /F /T /PID " . $status['pid'] . " 2>&1");
            }
            proc_terminate($serverProcess);
            proc_close($serverProcess);
        }
    });
}

echo "====================================================================\n";
echo " NexHire Security Audit: Source Map Defense Suite (Domain 17)\n";
echo " CWE-540 / OWASP A05:2021 - Source Map Exposure Prevention\n";
echo "====================================================================\n\n";

// -------------------------------------------------------------------------
// SECTION 1: HTTP-Level Direct URL Blocking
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
    $res = httpGet($baseUrl . $path);
    // Should return 404 or 403, and never leak stack traces or map content
    $blocked = ($res['code'] === 404 || $res['code'] === 403);
    $noLeak = !str_contains($res['body'], '"version":3') && !str_contains($res['body'], 'Fatal error');
    assertTest("Direct request for {$label} returns HTTP 404/403", $blocked && $noLeak, "HTTP Code: {$res['code']}");
}

// -------------------------------------------------------------------------
// SECTION 2: Header Stripping & Security Headers Verification
// -------------------------------------------------------------------------
echo "\n--- Section 2: Header Stripping & Security Headers ---\n";

$indexRes = httpGet($baseUrl . '/');
$loginRes = httpGet($baseUrl . '/login');

assertTest("HTTP response on / does not contain SourceMap header", !preg_match('/^sourcemap:/im', $indexRes['headers']));
assertTest("HTTP response on / does not contain X-SourceMap header", !preg_match('/^x-sourcemap:/im', $indexRes['headers']));
assertTest("HTTP response on /login does not contain SourceMap header", !preg_match('/^sourcemap:/im', $loginRes['headers']));
assertTest("HTTP response on /login does not contain X-SourceMap header", !preg_match('/^x-sourcemap:/im', $loginRes['headers']));

// Verify that our core security headers are intact
assertTest("X-Content-Type-Options: nosniff header present", str_contains($indexRes['headers'], 'X-Content-Type-Options: nosniff'));
assertTest("X-Frame-Options: SAMEORIGIN header present", str_contains($indexRes['headers'], 'X-Frame-Options: SAMEORIGIN'));
assertTest("X-XSS-Protection: 0 modern security header present", str_contains($indexRes['headers'], 'X-XSS-Protection: 0'));

// -------------------------------------------------------------------------
// SECTION 3: SourceMapGuard::isSourceMapPath() Unit Tests
// -------------------------------------------------------------------------
echo "\n--- Section 3: SourceMapGuard::isSourceMapPath() Tests ---\n";

$positivePaths = [
    '/dist/app.js.map',
    '/assets/css/theme.css.map',
    'bundle.map',
    'app.min.js.map',
    'style.MAP',
    'https://example.com/assets/bundle.js.map?v=2#hash',
    '/js/scripts.map.js',
    '/css/main.map.css',
    '../secret/vendor.js.map'
];

foreach ($positivePaths as $path) {
    assertTest("isSourceMapPath() correctly flags: {$path}", SourceMapGuard::isSourceMapPath($path));
}

$negativePaths = [
    '/assets/js/app.js',
    '/assets/css/style.css',
    '/js/map_init.js',
    '/js/sitemap.xml',
    '/api/v1/jobs/mapping',
    '/dashboard/google_maps_loader.js',
    'https://cdn.example.com/leaflet.js'
];

foreach ($negativePaths as $path) {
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
$cleanedLegacy = SourceMapGuard::stripSourceMapDirectives($legacyJs);
assertTest("stripSourceMapDirectives() removes legacy //@ JS directive", !SourceMapGuard::hasSourceMapDirective($cleanedLegacy));

$cssContent = ".btn { color: red; }\n/*# sourceMappingURL=style.css.map */\n";
assertTest("hasSourceMapDirective() detects CSS multiline directive", SourceMapGuard::hasSourceMapDirective($cssContent));
$cleanedCss = SourceMapGuard::stripSourceMapDirectives($cssContent);
assertTest("stripSourceMapDirectives() removes CSS multiline directive", !SourceMapGuard::hasSourceMapDirective($cleanedCss) && str_contains($cleanedCss, ".btn { color: red; }"));

$legacyCss = ".container { display: flex; }\n/*@ sourceMappingURL=container.css.map */\n";
assertTest("hasSourceMapDirective() detects legacy /*@ CSS directive", SourceMapGuard::hasSourceMapDirective($legacyCss));
$cleanedLegacyCss = SourceMapGuard::stripSourceMapDirectives($legacyCss);
assertTest("stripSourceMapDirectives() removes legacy /*@ CSS directive", !SourceMapGuard::hasSourceMapDirective($cleanedLegacyCss));

$base64Map = "const x = 42;\n//# sourceMappingURL=data:application/json;base64,eyJ2ZXJzaW9uIjozLCJmaWxlIjoiYXBwLmpzIiwic291cmNlcyI6WyJhcHAudHMiXSwibmFtZXMiOltdLCJtYXBwaW5ncyI6IkFBQUEifQ==\n";
assertTest("hasSourceMapDirective() detects inline Base64 data URI map", SourceMapGuard::hasSourceMapDirective($base64Map));
$cleanedBase64 = SourceMapGuard::stripSourceMapDirectives($base64Map);
assertTest("stripSourceMapDirectives() removes inline Base64 data URI map", !SourceMapGuard::hasSourceMapDirective($cleanedBase64) && str_contains($cleanedBase64, "const x = 42;"));

$cleanJs = "const token = 'xyz';\nconsole.log(token);\n";
assertTest("stripSourceMapDirectives() leaves clean code intact", SourceMapGuard::stripSourceMapDirectives($cleanJs) === $cleanJs);

// -------------------------------------------------------------------------
// SECTION 5: Directory Auditing, Asset Sanitization & Production State
// -------------------------------------------------------------------------
echo "\n--- Section 5: Directory Auditing & Asset Sanitization ---\n";

$tempDir = str_replace('\\', '/', __DIR__ . '/../../scratch/temp_map_test_' . uniqid());
mkdir($tempDir, 0777, true);

$testJsPath = $tempDir . '/test.js';
$testCssPath = $tempDir . '/test.css';
$testMapPath = $tempDir . '/test.js.map';

file_put_contents($testJsPath, "function test(){ return true; }\n//# sourceMappingURL=test.js.map\n");
file_put_contents($testCssPath, "body { margin: 0; }\n/*# sourceMappingURL=test.css.map */\n");
file_put_contents($testMapPath, '{"version":3,"file":"test.js","sources":["test.ts"],"mappings":""}');

$scan = SourceMapGuard::scanDirectory($tempDir);
assertTest("scanDirectory() accurately detects .map file", in_array($testMapPath, $scan['map_files']));
assertTest("scanDirectory() accurately detects assets with directives", count($scan['files_with_directives']) === 2);

$purgeResult = SourceMapGuard::purgeSourceMaps($tempDir);
assertTest("purgeSourceMaps() deleted 1 map file", $purgeResult['deleted_maps'] === 1);
assertTest("purgeSourceMaps() sanitized 2 asset files", $purgeResult['sanitized_assets'] === 2);
assertTest(".map file was removed from disk", !file_exists($testMapPath));
assertTest("test.js no longer contains source map directive", !SourceMapGuard::hasSourceMapDirective(file_get_contents($testJsPath)));
assertTest("test.css no longer contains source map directive", !SourceMapGuard::hasSourceMapDirective(file_get_contents($testCssPath)));
assertTest("assertNoExposedMaps() returns true on cleaned directory", SourceMapGuard::assertNoExposedMaps($tempDir));

// Clean up temp directory
@unlink($testJsPath);
@unlink($testCssPath);
@rmdir($tempDir);

// Verify actual public directory in repository
$publicScan = SourceMapGuard::scanDirectory(__DIR__ . '/../../public');
assertTest("Live public/ directory contains zero .map files", count($publicScan['map_files']) === 0, "Found: " . count($publicScan['map_files']));
assertTest("assertNoExposedMaps() passes for public/ directory", SourceMapGuard::assertNoExposedMaps(__DIR__ . '/../../public'));

// -------------------------------------------------------------------------
// SECTION 6: Web Server Configuration (.htaccess Verification)
// -------------------------------------------------------------------------
echo "\n--- Section 6: Web Server Configuration (.htaccess) ---\n";

$publicHtaccess = file_get_contents(__DIR__ . '/../../public/.htaccess');
$rootHtaccess = file_get_contents(__DIR__ . '/../../.htaccess');
$hostingerHtaccess = file_get_contents(__DIR__ . '/../../hostinger_live/public/.htaccess');

assertTest("public/.htaccess contains RewriteRule blocking .map files", str_contains($publicHtaccess, 'RewriteRule \.(map|map\..*)$ - [F,L]'));
assertTest("public/.htaccess contains FilesMatch blocking .map files", (bool) preg_match('/<FilesMatch[^>]*\.map/i', $publicHtaccess));
assertTest("public/.htaccess unsets SourceMap response headers", str_contains($publicHtaccess, 'Header unset SourceMap'));
assertTest("public/.htaccess unsets X-SourceMap response headers", str_contains($publicHtaccess, 'Header unset X-SourceMap'));
assertTest("Root .htaccess contains RewriteRule blocking .map files", str_contains($rootHtaccess, 'RewriteRule \.(map|map\..*)$ - [F,L]'));
assertTest("hostinger_live public/.htaccess contains .map blocking rules", str_contains($hostingerHtaccess, 'RewriteRule \.(map|map\..*)$ - [F,L]'));
assertTest("obsolete production_release directory removed in favor of hostinger_live", !is_dir(__DIR__ . '/../../production_release'));

echo "\n====================================================================\n";
echo " Source Map Defense Audit Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
