<?php
/**
 * Test Suite: Exposed Sensitive Files & Directory Protection Verification
 * 
 * Verifies that:
 * 1. Zero sensitive files exist inside the web root (public/)
 * 2. .htaccess FilesMatch blocks all sensitive extensions (.env, .git, .sql, .dump, .map, .bak, .zip, etc.)
 * 3. public/uploads/.htaccess disables script execution and directory indexing
 * 4. public/index.php early interceptor drops sensitive requests with HTTP 403 / 404
 * 5. Live HTTP checks against dev server confirm 403/404 rejections and zero SourceMap leakage
 * 6. build_hostinger_zip.php excludes all sensitive paths and extensions from production packaging
 */

$root = dirname(__DIR__, 2);
$publicDir = $root . '/public';

echo "========================================================\n";
echo "   Running Exposed Sensitive Files Security Tests       \n";
echo "========================================================\n\n";

$testsPassed = 0;
$totalTests = 6;

function runTest($name, callable $fn) {
    global $testsPassed;
    try {
        $fn();
        echo " [PASS] $name\n";
        $testsPassed++;
    } catch (Throwable $e) {
        echo " [FAIL] $name: " . $e->getMessage() . "\n";
    }
}

// TEST 1: Scan public/ for sensitive files
runTest("Test 1: Public web root contains zero sensitive files (.env, .git, .sql, .map, backups)", function() use ($publicDir) {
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

// TEST 2: Root and Public .htaccess FilesMatch blocks sensitive files
runTest("Test 2: Root and Public .htaccess enforce comprehensive FilesMatch denial", function() use ($root) {
    $rootHtaccess = file_get_contents($root . '/.htaccess');
    $publicHtaccess = file_get_contents($root . '/public/.htaccess');

    $requiredExtensions = ['\.map', '\.env.*', '\.git.*', '\.sql', '\.dump', '\.sqlite', '\.db', '\.bak', '\.backup', '\.zip', '\.tar', '\.gz', '\.log'];

    foreach ($requiredExtensions as $ext) {
        if (!str_contains($rootHtaccess, $ext)) {
            throw new Exception("Root .htaccess is missing FilesMatch protection for: $ext");
        }
        if (!str_contains($publicHtaccess, $ext)) {
            throw new Exception("Public .htaccess is missing FilesMatch protection for: $ext");
        }
    }
});

// TEST 3: Uploads directory execution prevention
runTest("Test 3: public/uploads/.htaccess blocks script execution and directory browsing", function() use ($root) {
    $uploadsHtaccess = file_get_contents($root . '/public/uploads/.htaccess');

    if (!str_contains($uploadsHtaccess, 'php_flag engine off')) {
        throw new Exception("public/uploads/.htaccess is missing 'php_flag engine off'");
    }
    if (!str_contains($uploadsHtaccess, 'Options -ExecCGI -Indexes')) {
        throw new Exception("public/uploads/.htaccess is missing 'Options -ExecCGI -Indexes'");
    }
    if (!str_contains($uploadsHtaccess, 'RewriteRule ^(resumes|documents|kyc|reports|screenshots)')) {
        throw new Exception("public/uploads/.htaccess is missing RewriteRule protecting private uploads");
    }
});

// TEST 4: Early interceptor in public/index.php
runTest("Test 4: public/index.php has early security interceptor for sensitive files and core folders", function() use ($root) {
    $indexContent = file_get_contents($root . '/public/index.php');

    if (!str_contains($indexContent, 'header_remove(\'SourceMap\');')) {
        throw new Exception("public/index.php does not strip SourceMap headers");
    }
    if (!str_contains($indexContent, 'Forbidden: Access to sensitive file is prohibited.')) {
        throw new Exception("public/index.php does not contain sensitive file denial message");
    }
    if (!str_contains($indexContent, 'Forbidden: Direct access to protected application directory is denied.')) {
        throw new Exception("public/index.php does not contain protected core directory denial message");
    }
});

// TEST 5: Live HTTP checks against dev server (http://127.0.0.1:8000)
runTest("Test 5: Live HTTP requests reject sensitive files with 403 Forbidden or 404", function() {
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

    $pathsToTest = [
        '/.env' => 403,
        '/.git/HEAD' => 403,
        '/.user.ini' => 403,
        '/database/schema.sql' => 403,
        '/app/Core/App.php' => 403,
        '/composer.json' => 403,
        '/vendor/autoload.php' => 403,
        '/assets/js/main.js.map' => 403 // Caught by sensitive file or map interceptor
    ];

    foreach ($pathsToTest as $path => $expectedCode) {
        $ch = curl_init($baseUrl . $path);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_NOBODY, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== $expectedCode && $httpCode !== 404) {
            throw new Exception("Request to $path returned HTTP $httpCode, expected $expectedCode or 404");
        }

        // Verify SourceMap headers are not leaked
        if (stripos($response, 'SourceMap:') !== false || stripos($response, 'X-SourceMap:') !== false) {
            throw new Exception("Request to $path leaked SourceMap header in response!");
        }
    }
});

// TEST 6: build_hostinger_zip.php exclusion list
runTest("Test 6: build_hostinger_zip.php strictly excludes sensitive files, dirs, and extensions", function() use ($root) {
    $builderContent = file_get_contents($root . '/build_hostinger_zip.php');

    $requiredExclusions = [
        '/.git', '/scratch', '/tests', '/writable/logs', '/writable/backups',
        '.env', '.env.testing', 'nexhire_deploy.zip',
        'dump', 'tar', 'gz', 'bak', 'backup', 'map'
    ];

    foreach ($requiredExclusions as $item) {
        if (!str_contains($builderContent, $item)) {
            throw new Exception("build_hostinger_zip.php is missing exclusion for '$item'");
        }
    }
});

echo "\n--------------------------------------------------------\n";
echo "Results: $testsPassed / $totalTests tests passed.\n";
echo "========================================================\n";

if ($testsPassed === $totalTests) {
    echo "SUCCESS: All sensitive file exposure checks passed!\n";
    exit(0);
} else {
    echo "FAILURE: Some checks failed.\n";
    exit(1);
}
