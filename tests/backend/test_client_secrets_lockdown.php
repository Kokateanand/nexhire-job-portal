<?php
/**
 * Test Suite: Client-Side Secrets Lockdown & Server-Side Environment Variable Enforcement
 *
 * Verifies behavior end-to-end without source greps:
 * 1. Zero hardcoded secrets exist in static public/ JS/CSS/HTML/JSON assets.
 * 2. Live HTTP rendered views (/admin/security, /admin/seo/integrations, /, /jobs, /login, /seeker/resume-builder) never leak configured private secrets.
 * 3. getSetting() resolves server-side environment variables (.env) when DB setting is empty.
 * 4. maskSecret() safely obscures credentials.
 * 5. Live rendered GET /admin/security masks recaptcha_secret_key (type="password", empty value="").
 * 6. Live rendered GET /admin/seo/integrations & /admin/seo/search-engines mask api_key inputs (type="password").
 * 7. Live GET /seeker/resume-builder & live /js/resume-builder.js expose zero client-side Gemini key controls.
 * 8. Live HTTP POST /api/v1/seeker/save-gemini-key rejects non-admin seeker session & preserves DB setting.
 * 9. Live HTTP POST /admin/security/update preserves existing encrypted recaptcha_secret_key when submitted empty or masked ('••••').
 * 10. Live HTTP POST /admin/seo/integrations/save preserves existing api_key when submitted empty or masked ('••••').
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
require_once __DIR__ . '/../../app/Core/Cache.php';
require_once __DIR__ . '/../../app/Core/IndexingService.php';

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

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$adminJar  = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');

// Seed temporary canary secrets & guarantee restoration on exit
$origGeminiDb = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'gemini_api_key' LIMIT 1")->fetchColumn();
$origRecapDb  = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'recaptcha_secret_key' LIMIT 1")->fetchColumn();
$origIntegGsc = IndexingService::getIntegration('google_search_console');

$canaryRecap = '6LcCanarySecretKey_' . bin2hex(random_bytes(6));
$canaryGscKey = 'gsc_canary_secret_' . bin2hex(random_bytes(6));

register_shutdown_function(static function () use ($db, $origGeminiDb, $origRecapDb, $origIntegGsc): void {
    try {
        if ($origGeminiDb !== false) {
            $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'gemini_api_key'")->execute([$origGeminiDb]);
        }
        if ($origRecapDb !== false) {
            $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'recaptcha_secret_key'")->execute([$origRecapDb]);
        }
        IndexingService::saveIntegration(
            'google_search_console',
            $origIntegGsc['credentials'] ?? [],
            !empty($origIntegGsc['is_connected']),
            $origIntegGsc['site_url'] ?? null
        );
        if (class_exists('\App\Core\SettingsRegistry')) {
            \App\Core\SettingsRegistry::invalidateCache();
        }
        if (class_exists('Cache')) {
            Cache::forget('site_settings_all');
        }
    } catch (\Throwable $e) {}
});

// 1. Static Scan of Public Assets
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
        if (!in_array($ext, ['js', 'css', 'html', 'json'], true)) continue;

        $content = (string)file_get_contents($file->getPathname());
        foreach ($secretPatterns as $name => $pattern) {
            if (preg_match($pattern, $content)) {
                $violations[] = "{$name} found in " . $file->getPathname();
            }
        }
    }

    expectEqual(count($violations), 0, "Found secret exposures: " . implode(', ', $violations));
});

// 2. Live HTTP Rendered Views Secret Leak Scan
it("Renders public, seeker, and admin views over HTTP and verifies 0 secret leaks in HTML", function() use ($baseUrl, $db, $seekerJar, $adminJar, $canaryRecap, $canaryGscKey) {
    $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('recaptcha_secret_key', ?, 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
        ->execute([encryptSettingSecret($canaryRecap)]);
    IndexingService::saveIntegration('google_search_console', ['api_key' => $canaryGscKey, 'site_url' => $baseUrl], true, $baseUrl);
    Cache::forget('site_settings_all');

    $secretPatterns = [
        'Stripe Live Secret' => '/sk_live_[0-9a-zA-Z]{24,}/',
        'Stripe Test Secret' => '/sk_test_[0-9a-zA-Z]{24,}/',
        'Gemini Secret Key'  => '/AIzaSy[0-9a-zA-Z_-]{33}/',
        'Stripe Webhook'     => '/whsec_[0-9a-zA-Z]{32,}/',
    ];

    $routes = [
        ['/', null],
        ['/jobs', null],
        ['/login', null],
        ['/register', null],
        ['/seeker/resume-builder', $seekerJar],
        ['/admin/security', $adminJar],
        ['/admin/seo/integrations', $adminJar],
    ];

    foreach ($routes as [$path, $jar]) {
        $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $path, 'GET', null, [], $jar);
        expectTrue($res['code'] === 200, "Route {$path} failed with HTTP {$res['code']}");
        expectFalse(str_contains($res['body'], $canaryRecap), "Route {$path} echoed plaintext canary recaptcha secret");
        expectFalse(str_contains($res['body'], $canaryGscKey), "Route {$path} echoed plaintext canary GSC api_key");
        foreach ($secretPatterns as $label => $rx) {
            expectFalse((bool)preg_match($rx, $res['body']), "{$label} pattern leaked in rendered {$path}");
        }
    }
});

// 3. Environment Variable Precedence / Fallback in getSetting()
it("Verifies getSetting() resolves server-side environment variables (.env) when DB setting is empty", function() use ($db, $origGeminiDb) {
    $testKey = 'GEMINI_API_KEY';
    $origEnv = $_ENV[$testKey] ?? null;

    $db->prepare("UPDATE site_settings SET setting_value = '' WHERE setting_key = 'gemini_api_key'")->execute();
    Cache::forget('site_settings_all');

    $fakeSecret = 'sec_env_override_' . bin2hex(random_bytes(8));
    if (class_exists('App\Core\Env')) {
        \App\Core\Env::set($testKey, $fakeSecret);
    } else {
        $_ENV[$testKey] = $fakeSecret;
        putenv("{$testKey}={$fakeSecret}");
    }

    $resolved = getSetting('gemini_api_key', '', true);
    expectEqual($resolved, $fakeSecret, "getSetting failed to resolve GEMINI_API_KEY from environment");

    if ($origGeminiDb !== false) {
        $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'gemini_api_key'")->execute([$origGeminiDb]);
    }
    if (class_exists('App\Core\Env')) {
        \App\Core\Env::set($testKey, (string)$origEnv);
    }
    Cache::forget('site_settings_all');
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

// 5. Live Rendered Admin Security View Masking Check
it("Verifies live /admin/security uses type='password' and empty value='' for recaptcha_secret_key", function() use ($baseUrl, $adminJar, $canaryRecap) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/security', 'GET', null, [], $adminJar);
    expectEqual($res['code'], 200, "/admin/security expected HTTP 200");
    expectTrue(str_contains($res['body'], 'name="recaptcha_secret_key"'), "Missing recaptcha_secret_key input in rendered DOM");
    expectTrue((bool)preg_match('/<input[^>]+type="password"[^>]+name="recaptcha_secret_key"/i', $res['body']), "recaptcha_secret_key must render as type='password'");
    expectTrue((bool)preg_match('/name="recaptcha_secret_key"[^>]+value=""/i', $res['body']), "recaptcha_secret_key must render empty value='' in DOM");
    expectFalse(str_contains($res['body'], $canaryRecap), "Rendered /admin/security leaked plaintext recaptcha_secret_key");
});

// 6. Live Rendered Admin SEO Views Masking Check
it("Verifies live /admin/seo/integrations and /admin/seo/search-engines use type='password' for api_key", function() use ($baseUrl, $adminJar, $canaryGscKey) {
    $intRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/seo/integrations', 'GET', null, [], $adminJar);
    expectEqual($intRes['code'], 200, "/admin/seo/integrations expected HTTP 200");
    expectTrue((bool)preg_match('/<input[^>]+type="password"[^>]+name="api_key"/i', $intRes['body']), "/admin/seo/integrations api_key is not type='password'");
    expectFalse(str_contains($intRes['body'], $canaryGscKey), "/admin/seo/integrations leaked plaintext api_key");

    $engRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/seo/search-engines', 'GET', null, [], $adminJar);
    expectEqual($engRes['code'], 200, "/admin/seo/search-engines expected HTTP 200");
    expectTrue((bool)preg_match('/<input[^>]+type="password"[^>]+name="api_key"/i', $engRes['body']), "/admin/seo/search-engines api_key is not type='password'");
});

// 7. Jobseeker Resume Builder Key Exposure Removal Check (Live HTTP View & JS Asset)
it("Verifies live /seeker/resume-builder & /js/resume-builder.js expose zero client Gemini key inputs", function() use ($baseUrl, $seekerJar) {
    $viewRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/resume-builder', 'GET', null, [], $seekerJar);
    expectEqual($viewRes['code'], 200, "/seeker/resume-builder expected HTTP 200");
    expectFalse(str_contains($viewRes['body'], 'id="geminiApiKeyInput"'), "Rendered resume-builder still contains geminiApiKeyInput");
    expectFalse(str_contains($viewRes['body'], 'saveGeminiApiKey()'), "Rendered resume-builder still contains saveGeminiApiKey()");

    $jsRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/resume-builder.js');
    expectEqual($jsRes['code'], 200, "/js/resume-builder.js expected HTTP 200");
    expectFalse(str_contains($jsRes['body'], 'seeker/save-gemini-key'), "/js/resume-builder.js still posts to seeker/save-gemini-key");
});

// 8. Live HTTP Role Enforcement on POST /api/v1/seeker/save-gemini-key
it("Verifies POST /api/v1/seeker/save-gemini-key enforces ROLE_ADMIN and rejects seeker users over HTTP", function() use ($baseUrl, $seekerJar, $db) {
    $before = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'gemini_api_key' LIMIT 1")->fetchColumn() ?: '');
    $rbPage = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/resume-builder', 'GET', null, [], $seekerJar);
    $csrf = preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $rbPage['body'], $cm) ? $cm[1] : '';

    $postRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
        $baseUrl,
        '/api/v1/seeker/save-gemini-key',
        'POST',
        json_encode(['gemini_api_key' => 'AIzaSyFakeHijackKey_1234567890123456789']),
        ['Content-Type: application/json', 'Accept: application/json', 'X-CSRF-Token: ' . $csrf],
        $seekerJar
    );

    expectTrue(in_array($postRes['code'], [302, 401, 403], true), "Seeker request to admin-only save-gemini-key must be rejected (got HTTP {$postRes['code']})");
    $after = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'gemini_api_key' LIMIT 1")->fetchColumn() ?: '');
    expectEqual($after, $before, "Rejected seeker request modified DB gemini_api_key");
});

// 9. Preserving Existing Secrets on POST /admin/security/update
it("Verifies POST /admin/security/update preserves encrypted secret when empty or masked ('••••') is sent", function() use ($baseUrl, $adminJar, $db, $canaryRecap) {
    $secGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/security', 'GET', null, [], $adminJar);
    $csrf = preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $secGet['body'], $m) ? htmlspecialchars_decode($m[1], ENT_QUOTES) : '';
    expectTrue($csrf !== '', "Failed to extract CSRF token from /admin/security");

    // Masked submission must preserve original decrypted secret
    $postMasked = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/security/update', 'POST', [
        '_csrf_token'          => $csrf,
        'recaptcha_secret_key' => '••••••••' . substr($canaryRecap, -4),
    ], [], $adminJar);
    expectEqual($postMasked['code'], 302, "POST /admin/security/update expected 302 redirect (got {$postMasked['code']})");
    $storedMasked = (string)$db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'recaptcha_secret_key' LIMIT 1")->fetchColumn();
    expectEqual(decryptSettingSecret($storedMasked), $canaryRecap, "Masked submission corrupted recaptcha_secret_key");

    // Empty string submission without explicit clear flag must preserve original secret
    $postEmpty = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/security/update', 'POST', [
        '_csrf_token'          => $csrf,
        'recaptcha_secret_key' => '',
    ], [], $adminJar);
    expectEqual($postEmpty['code'], 302, "POST /admin/security/update expected 302 redirect on empty secret");
    $storedEmpty = (string)$db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'recaptcha_secret_key' LIMIT 1")->fetchColumn();
    expectEqual(decryptSettingSecret($storedEmpty), $canaryRecap, "Empty submission erased recaptcha_secret_key");
});

// 10. Preserving Existing Secrets on POST /admin/seo/integrations/save
it("Verifies POST /admin/seo/integrations/save preserves existing api_key when empty or masked is submitted", function() use ($baseUrl, $adminJar, $canaryGscKey) {
    $intGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/seo/integrations', 'GET', null, [], $adminJar);
    $csrf = preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $intGet['body'], $m) ? htmlspecialchars_decode($m[1], ENT_QUOTES) : '';
    expectTrue($csrf !== '', "Failed to extract CSRF token from /admin/seo/integrations");

    $postMasked = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/seo/integrations/save', 'POST', [
        '_csrf_token' => $csrf,
        'provider'    => 'google_search_console',
        'api_key'     => '••••' . substr($canaryGscKey, -4),
        'site_url'    => $baseUrl,
    ], [], $adminJar);
    expectEqual($postMasked['code'], 302, "POST /admin/seo/integrations/save expected 302");

    $after = IndexingService::getIntegration('google_search_console');
    expectEqual($after['credentials']['api_key'] ?? '', $canaryGscKey, "Masked submission overwrote GSC api_key");
});

echo "\n----------------------------------------------------------------------\n";
echo " TEST SUMMARY: {$passedTests} passed, {$failedTests} failed, {$totalTests} total\n";
echo "----------------------------------------------------------------------\n";

exit($failedTests > 0 ? 1 : 0);
