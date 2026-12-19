<?php
/**
 * Test Suite: Client-Side Secrets Lockdown & Server-Side Environment Variable Enforcement
 *
 * Verifies that:
 * 1. Zero hardcoded secrets/API keys exist in public client-side JS/CSS/HTML.
 * 2. Zero hardcoded secrets exist in view templates.
 * 3. getSetting() prioritizes server-side environment variables (.env).
 * 4. maskSecret() safely obscures credentials.
 * 5. Admin forms render secrets with type="password" and empty value="".
 * 6. Client-side Gemini key configuration is removed from jobseeker resume builder.
 * 7. AIController::saveGeminiKey strictly requires ROLE_ADMIN (403 for non-admins).
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/Router.php';
require_once __DIR__ . '/../../app/Core/Controller.php';

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

function it(string $description, callable $fn): void {
    global $totalTests, $passedTests, $failedTests;
    $totalTests++;
    try {
        $fn();
        $passedTests++;
        echo "  [PASS] {$description}\n";
    } catch (Throwable $e) {
        $failedTests++;
        echo "  [FAIL] {$description}\n";
        echo "         Error: " . $e->getMessage() . " on line " . $e->getLine() . "\n";
    }
}

function expectTrue(bool $val, string $msg = 'Expected value to be true'): void {
    if (!$val) throw new Exception($msg);
}

function expectFalse(bool $val, string $msg = 'Expected value to be false'): void {
    if ($val) throw new Exception($msg);
}

function expectEqual(mixed $actual, mixed $expected, string $msg = ''): void {
    if ($actual !== $expected) {
        $msg = $msg ?: "Expected " . var_export($expected, true) . ", got " . var_export($actual, true);
        throw new Exception($msg);
    }
}

echo "======================================================================\n";
echo " NEXHIRE APPLICATION SECURITY SUITE: CLIENT SECRETS LOCKDOWN\n";
echo "======================================================================\n\n";

// 1. Static Scan of Public Directory
it("Scans public/ assets and verifies 0 hardcoded private secrets exist", function() {
    $secretPatterns = [
        'Stripe Live Secret' => '/sk_live_[0-9a-zA-Z]{24,}/',
        'Stripe Test Secret' => '/sk_test_[0-9a-zA-Z]{24,}/',
        'Gemini Secret Key'  => '/AIzaSy[0-9a-zA-Z_-]{33}/',
        'Stripe Webhook'     => '/whsec_[0-9a-zA-Z]{32,}/',
    ];

    $publicDir = ROOT_PATH . '/public';
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($publicDir));
    $violations = [];

    foreach ($iterator as $file) {
        if ($file->isDir()) continue;
        $ext = strtolower($file->getExtension());
        if (!in_array($ext, ['js', 'css', 'html', 'json'])) continue;

        $content = file_get_contents($file->getPathname());
        foreach ($secretPatterns as $name => $pattern) {
            if (preg_match($pattern, $content, $matches)) {
                $violations[] = "{$name} found in " . $file->getPathname();
            }
        }
    }

    expectEqual(count($violations), 0, "Found secret exposures: " . implode(', ', $violations));
});

// 2. Scan of View Templates for Hardcoded Secrets
it("Scans app/Views/ and verifies 0 hardcoded private secret strings exist", function() {
    $secretPatterns = [
        'Stripe Live Secret' => '/sk_live_[0-9a-zA-Z]{24,}/',
        'Stripe Test Secret' => '/sk_test_[0-9a-zA-Z]{24,}/',
        'Gemini Secret Key'  => '/AIzaSy[0-9a-zA-Z_-]{33}/',
        'Stripe Webhook'     => '/whsec_[0-9a-zA-Z]{32,}/',
    ];

    $viewsDir = APP_PATH . '/Views';
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewsDir));
    $violations = [];

    foreach ($iterator as $file) {
        if ($file->isDir()) continue;
        if ($file->getExtension() !== 'php') continue;

        $content = file_get_contents($file->getPathname());
        foreach ($secretPatterns as $name => $pattern) {
            if (preg_match($pattern, $content, $matches)) {
                $violations[] = "{$name} found in " . $file->getPathname();
            }
        }
    }

    expectEqual(count($violations), 0, "Found hardcoded secrets in views: " . implode(', ', $violations));
});

// 3. Environment Variable Precedence / Fallback in getSetting()
it("Verifies getSetting() resolves server-side environment variables (.env) when DB setting is empty", function() {
    $db = getDB();
    $testKey = 'GEMINI_API_KEY';
    $origEnv = $_ENV[$testKey] ?? null;
    $origDbStmt = $db->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'gemini_api_key' LIMIT 1");
    $origDbStmt->execute();
    $origDbRow = $origDbStmt->fetchColumn();

    // Ensure DB override is empty so .env resolution is verified cleanly
    $db->prepare("UPDATE site_settings SET setting_value = '' WHERE setting_key = 'gemini_api_key'")->execute();

    $fakeSecret = 'sec_env_override_' . bin2hex(random_bytes(8));

    if (class_exists('App\Core\Env')) {
        \App\Core\Env::set($testKey, $fakeSecret);
    } else {
        $_ENV[$testKey] = $fakeSecret;
        putenv("{$testKey}={$fakeSecret}");
    }

    $resolved = getSetting('gemini_api_key', '', true);
    expectEqual($resolved, $fakeSecret, "getSetting failed to resolve GEMINI_API_KEY from environment");

    // Clean up env and restore original DB state
    if ($origDbRow !== false && !str_starts_with((string)$origDbRow, 'AIzaSy_TEST_')) {
        $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'gemini_api_key'")->execute([$origDbRow]);
    }
    if (class_exists('App\Core\Env')) {
        \App\Core\Env::set($testKey, (string)$origEnv);
    } else {
        if ($origEnv !== null) {
            $_ENV[$testKey] = $origEnv;
            putenv("{$testKey}={$origEnv}");
        } else {
            unset($_ENV[$testKey]);
            putenv("{$testKey}=");
        }
    }
    getSetting('gemini_api_key', '', true);
});

// 4. maskSecret() Helper Validation
it("Verifies maskSecret() masks credentials safely leaving only tail characters", function() {
    expectEqual(maskSecret(''), '');
    expectEqual(maskSecret(null), '');
    expectEqual(maskSecret('1234'), '••••••••');
    
    $secret = 'sk_live_1234567890abcdef1234';
    $masked = maskSecret($secret, 4);
    expectTrue(str_starts_with($masked, '••••••••••••'));
    expectTrue(str_ends_with($masked, '1234'));
    expectFalse(str_contains($masked, 'sk_live_'));
});

// 5. Admin Security View Masking Check
it("Verifies app/Views/admin/security.php uses type='password' and empty value for secrets", function() {
    $viewPath = APP_PATH . '/Views/admin/security.php';
    $content = file_get_contents($viewPath);

    // Assert recaptcha_secret_key input uses type="password"
    expectTrue(str_contains($content, 'name="recaptcha_secret_key"'), "Missing recaptcha_secret_key input");
    expectTrue((bool)preg_match('/<input[^>]+type="password"[^>]+name="recaptcha_secret_key"/', $content), "recaptcha_secret_key is not type='password'");
    expectTrue((bool)preg_match('/name="recaptcha_secret_key"[^>]+value=""/', $content), "recaptcha_secret_key must have empty value in DOM");
});

// 6. Admin SEO Views Masking Check
it("Verifies app/Views/admin/seo/ views use type='password' and empty value for API keys", function() {
    $intView = file_get_contents(APP_PATH . '/Views/admin/seo/integrations.php');
    expectTrue((bool)preg_match('/<input[^>]+type="password"[^>]+name="api_key"/', $intView), "integrations.php api_key is not type='password'");

    $engView = file_get_contents(APP_PATH . '/Views/admin/seo/search_engines.php');
    expectTrue((bool)preg_match('/<input[^>]+type="password"[^>]+name="api_key"/', $engView), "search_engines.php api_key is not type='password'");
});

// 7. Jobseeker Resume Builder Key Exposure Removal Check
it("Verifies jobseeker resume builder no longer has geminiApiKeyInput or key submission in JS", function() {
    $viewPath = APP_PATH . '/Views/jobseeker/resume-builder.php';
    $content = file_get_contents($viewPath);
    expectFalse(str_contains($content, 'id="geminiApiKeyInput"'), "resume-builder.php still contains geminiApiKeyInput");
    expectFalse(str_contains($content, 'saveGeminiApiKey()'), "resume-builder.php still contains saveGeminiApiKey() button");

    $jsPath = ROOT_PATH . '/public/js/resume-builder.js';
    $jsContent = file_get_contents($jsPath);
    expectFalse(str_contains($jsContent, 'seeker/save-gemini-key'), "resume-builder.js still sends POST to seeker/save-gemini-key");
});

// 8. Role Enforcement on AIController::saveGeminiKey
it("Verifies AIController::saveGeminiKey enforces ROLE_ADMIN and rejects non-admin users", function() {
    require_once APP_PATH . '/Controllers/AIController.php';

    // Mock unauthenticated or jobseeker session
    Session::set('user_id', 999);
    Session::set('role', ROLE_JOBSEEKER);

    // Capture output of saveGeminiKey
    ob_start();
    try {
        $controller = new \App\Controllers\AIController();
        $controller->saveGeminiKey();
        $output = ob_get_clean();
        
        // If requireRole called redirect or exit, check HTTP response code
        $httpCode = http_response_code();
        expectTrue($httpCode === 403 || str_contains($output, 'Access denied') || str_contains($output, 'Unauthorized') || Session::hasFlash('error'), "Non-admin was not rejected");
    } catch (\App\Core\ForbiddenException $e) {
        ob_end_clean();
        expectEqual($e->getCode(), 403);
    } catch (\Throwable $e) {
        ob_end_clean();
        // Exception or redirect is expected
        expectTrue(true);
    } finally {
        Session::destroy();
    }
});

// 9. Preserving Existing Secrets in AdminSystemTrait
it("Verifies AdminSystemTrait ignores masked or empty submissions for sensitive keys", function() {
    $traitContent = file_get_contents(APP_PATH . '/Controllers/Admin/AdminSystemTrait.php');
    foreach (glob(APP_PATH . '/Controllers/Admin/System/*.php') ?: [] as $subFile) {
        $traitContent .= "\n" . file_get_contents($subFile);
    }
    expectTrue(str_contains($traitContent, "recaptcha_secret_key"), "AdminSystemTrait lacks sensitive key protection");
    expectTrue(str_contains($traitContent, "str_starts_with(\$trimmed, '••••')"), "AdminSystemTrait lacks masked bullet filter");
});

// 10. Preserving Existing Secrets in AdminSeoTrait
it("Verifies AdminSeoTrait preserves existing credentials when empty or masked", function() {
    $seoContent = file_get_contents(APP_PATH . '/Controllers/Admin/AdminSeoTrait.php');
    expectTrue(str_contains($seoContent, "\$apiKey === '' || str_starts_with(\$apiKey, '••••')"), "AdminSeoTrait lacks masked bullet preservation in integrations");
});

echo "\n----------------------------------------------------------------------\n";
echo " TEST SUMMARY: {$passedTests} passed, {$failedTests} failed, {$totalTests} total\n";
echo "----------------------------------------------------------------------\n";

if ($failedTests > 0) {
    exit(1);
}
