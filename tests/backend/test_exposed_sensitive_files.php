<?php
/**
 * Test Suite: Exposed Sensitive Files & Directory Protection Verification
 *
 * Verifies end-to-end without reading PHP source files for strings:
 * 1. Zero sensitive files exist inside the web root (public/)
 * 2. Root and Public Apache .htaccess <FilesMatch> regexes actively match sensitive extensions (.env, .git, .sql, .map, .bak, .log)
 * 3. public/uploads/.htaccess disables CGI, indexing, and PHP execution and rewrites private folders
 * 4. Live HTTP requests reject sensitive paths (.env, .git/HEAD, /app/Core/App.php, /composer.json, /vendor/autoload.php, .map) with 403/404 and strip SourceMap headers
 * 5. Live HTTP requests reject direct access to /uploads/resumes/* and /uploads/documents/* with 403/404 and never execute PHP inside uploads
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

$root = dirname(__DIR__, 2);
$publicDir = $root . '/public';

echo "========================================================\n";
echo "   Running Exposed Sensitive Files Security Tests       \n";
echo "========================================================\n\n";

$testsPassed = 0;
$failedTests = 0;
$totalTests = 5;

function runSensitiveTest(string $name, callable $fn): void {
    global $testsPassed, $failedTests;
    try {
        $fn();
        echo " [PASS] {$name}\n";
        $testsPassed++;
    } catch (Throwable $e) {
        echo " [FAIL] {$name}: " . $e->getMessage() . "\n";
        $failedTests++;
    }
}

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];

// TEST 1: Scan public/ for sensitive files
runSensitiveTest("Test 1: Public web root contains zero sensitive files (.env, .git, .sql, .map, backups)", function() use ($publicDir) {
    $sensitivePatterns = [
        '#^\.env#i',
        '#^\.git#i',
        '#\.(sql|dump|sqlite|db)$#i',
        '#\.(bak|backup|old|orig|save|swp)$#i',
        '#\.(zip|tar|gz|rar|7z)$#i',
        '#\.map(\.js|\.css)?$#i',
        '#\.(key|pem|cert|p12)$#i',
        '#\.(sh|bat|cmd|ps1)$#i',
        '#composer\.(json|lock)$#i',
        '#package(-lock)?\.json$#i',
        '#phpunit\.xml$#i'
    ];

    $found = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($publicDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $item) {
        if ($item->isFile()) {
            $filename = $item->getFilename();
            foreach ($sensitivePatterns as $pattern) {
                if (preg_match($pattern, $filename)) {
                    $found[] = $item->getPathname();
                }
            }
        }
    }

    if (!empty($found)) {
        throw new Exception("Found " . count($found) . " sensitive file(s) in public/: " . implode(', ', $found));
    }
});

// TEST 2: Evaluate Apache .htaccess <FilesMatch> regex behavior against sensitive filenames
runSensitiveTest("Test 2: Root and Public .htaccess FilesMatch rules match sensitive filenames", function() use ($root) {
    $targets = ['.env', '.env.testing', '.git', 'dump.sql', 'backup.bak', 'app.js.map', 'error.log', 'archive.zip'];
    foreach ([$root . '/.htaccess', $root . '/public/.htaccess'] as $htPath) {
        $ht = (string)file_get_contents($htPath);
        preg_match_all('/<FilesMatch\s+"([^"]+)"/i', $ht, $m);
        $patterns = $m[1] ?? [];
        if (empty($patterns)) {
            throw new Exception("{$htPath} contains no <FilesMatch> blocks");
        }
        foreach ($targets as $file) {
            $matched = false;
            foreach ($patterns as $pat) {
                if (@preg_match('#' . str_replace('#', '\#', $pat) . '#i', $file)) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                throw new Exception("{$htPath} <FilesMatch> rules do not deny '{$file}'");
            }
        }
    }
});

// TEST 3: Uploads directory Apache config blocks PHP execution & indexing
runSensitiveTest("Test 3: public/uploads/.htaccess blocks script execution and directory browsing", function() use ($root) {
    $uploadsHt = (string)file_get_contents($root . '/public/uploads/.htaccess');
    if (stripos($uploadsHt, 'php_flag engine off') === false) {
        throw new Exception("public/uploads/.htaccess is missing php_flag engine off");
    }
    if (stripos($uploadsHt, '-ExecCGI') === false || stripos($uploadsHt, '-Indexes') === false) {
        throw new Exception("public/uploads/.htaccess is missing Options -ExecCGI -Indexes");
    }
    if (!preg_match('/RewriteRule\s+\^\(resumes\|documents\|kyc\|reports\|screenshots\)/i', $uploadsHt)) {
        throw new Exception("public/uploads/.htaccess is missing RewriteRule protecting private uploads");
    }
});

// TEST 4: Live HTTP checks reject sensitive files and core paths without SourceMap leakage
runSensitiveTest("Test 4: Live HTTP requests reject sensitive files and protected core paths (403/404)", function() use ($baseUrl) {
    $pathsToTest = [
        '/.env',
        '/.git/HEAD',
        '/.user.ini',
        '/database/schema.sql',
        '/app/Core/App.php',
        '/composer.json',
        '/vendor/autoload.php',
        '/assets/js/main.js.map',
        '/writable/logs/app.log',
    ];

    foreach ($pathsToTest as $path) {
        $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $path);
        if (!in_array($res['code'], [403, 404], true)) {
            throw new Exception("Request to {$path} returned HTTP {$res['code']}, expected 403 or 404");
        }
        if (stripos($res['headers'], 'SourceMap:') !== false || stripos($res['headers'], 'X-SourceMap:') !== false) {
            throw new Exception("Request to {$path} leaked SourceMap header");
        }
    }
});

// TEST 5: Live HTTP rejects direct upload path traversal & PHP upload probe
runSensitiveTest("Test 5: Live HTTP blocks direct /uploads/resumes/*, /uploads/documents/*, and .htaccess retrieval", function() use ($baseUrl) {
    foreach (['/uploads/resumes/probe.pdf', '/uploads/documents/probe.php', '/uploads/.htaccess', '/.htaccess'] as $path) {
        $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $path);
        if (!in_array($res['code'], [403, 404], true)) {
            throw new Exception("Direct request to {$path} returned HTTP {$res['code']}, expected 403 or 404");
        }
    }
});

echo "\n--------------------------------------------------------\n";
echo "Results: {$testsPassed} / {$totalTests} tests passed.\n";
echo "========================================================\n";

exit($failedTests > 0 ? 1 : 0);
