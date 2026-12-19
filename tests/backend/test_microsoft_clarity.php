<?php
/**
 * NexHire - Microsoft Clarity Integration & Behavioral Analytics Test Suite
 *
 * Verifies Microsoft Clarity integration via DB state, live HTTP HTML rendering,
 * CSP headers, Admin UI rendering, and IndexingService::testConnection():
 * 1. Database settings & migration tracking (`clarity_project_id`, `seo_clarity_project_id`, `migration_history`)
 * 2. Live HTTP snippet rendering & CSP nonce attachment across /, /login, and /seeker/dashboard
 * 3. Content-Security-Policy (CSP) whitelist in live HTTP headers
 * 4. Live HTTP Admin UI controls in /admin/seo, /admin/customization, and /admin/seo/integrations
 * 5. IndexingService::testConnection('microsoft_clarity') unconfigured vs active checks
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
require_once __DIR__ . '/../../app/Core/SecurityHeaders.php';
require_once __DIR__ . '/../../app/Core/IndexingService.php';

$passed = 0;
$failed = 0;
$testNum = 0;

function assertClarityTest(bool $condition, string $description, string $detail = ''): void {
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
echo " NexHire Microsoft Clarity Behavioral Test Suite\n";
echo "====================================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

// -------------------------------------------------------------
// 1. Database Settings & Migration Tracking
// -------------------------------------------------------------
echo "1. Auditing Database Settings & Migration System...\n";
$settingStmt = $db->query("SELECT setting_key, setting_group FROM site_settings WHERE setting_key IN ('clarity_project_id', 'seo_clarity_project_id')");
$settings = $settingStmt->fetchAll(PDO::FETCH_KEY_PAIR);
$settingStmt->closeCursor();

assertClarityTest(isset($settings['clarity_project_id']), "site_settings contains 'clarity_project_id'");
assertClarityTest(isset($settings['seo_clarity_project_id']), "site_settings contains 'seo_clarity_project_id'");
assertClarityTest(($settings['clarity_project_id'] ?? '') === 'seo', "'clarity_project_id' belongs to 'seo' group");

$mStmt = $db->query("SELECT migration FROM migration_history WHERE migration = '2026_11_27_003_add_microsoft_clarity_setting'");
$migrated = $mStmt->fetchColumn();
$mStmt->closeCursor();
assertClarityTest(!empty($migrated), "Migration '2026_11_27_003_add_microsoft_clarity_setting' recorded in migration_history");

$integStmt = $db->query("SELECT provider FROM seo_integrations WHERE provider = 'microsoft_clarity'");
$integ = $integStmt->fetchColumn();
$integStmt->closeCursor();
assertClarityTest(!empty($integ), "Provider 'microsoft_clarity' registered in seo_integrations");

// Save original settings & clear in-process + file cache cleanly on shutdown
$origClarity = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'clarity_project_id' LIMIT 1")->fetchColumn() ?: '');
$origSeoClarity = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'seo_clarity_project_id' LIMIT 1")->fetchColumn() ?: '');
register_shutdown_function(static function () use ($db, $origClarity, $origSeoClarity): void {
    try {
        $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'clarity_project_id'")->execute([$origClarity]);
        $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'seo_clarity_project_id'")->execute([$origSeoClarity]);
        if (class_exists('Cache')) {
            Cache::forget('site_settings_all');
        }
    } catch (\Throwable $e) {}
});

$testId = 'test_clarity_12345';
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'clarity_project_id'")->execute([$testId]);
if (class_exists('Cache')) {
    Cache::forget('site_settings_all');
}

// -------------------------------------------------------------
// 2. Live HTTP Layout Snippets, Nonce & Cookie Consent Behavior
// -------------------------------------------------------------
echo "\n2. Testing Live Rendered Clarity Snippets & Nonce Security...\n";
$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$adminJar  = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');

// Without cookie consent, main.php defers clarity execution until consent; with consent cookie, emits full script
$homeNoConsent = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/');
assertClarityTest($homeNoConsent['code'] === 200, "GET / returns HTTP 200");
assertClarityTest(!str_contains($homeNoConsent['body'], 'https://www.clarity.ms/tag/'), "GET / respects cookie consent (withholds Clarity tag prior to consent)");

$homeConsent = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/', 'GET', null, ['Cookie: cookie_consent_accepted=all']);
assertClarityTest($homeConsent['code'] === 200, "GET / with cookie_consent_accepted=all returns HTTP 200");
assertClarityTest(
    str_contains($homeConsent['body'], 'https://www.clarity.ms/tag/') && str_contains($homeConsent['body'], "\"script\", \"{$testId}\""),
    "GET / with consent emits official Clarity script loader with configured ID"
);
assertClarityTest(str_contains($homeConsent['body'], "window.nexhireClarityId = '{$testId}'"), "GET / exposes window.nexhireClarityId");
assertClarityTest(
    (bool)preg_match('/<script\b[^>]*\bnonce="([^"]{16,})"[^>]*>(?:(?!(<\/script>)).)*?clarity\.ms\/tag\//is', $homeConsent['body']),
    "GET / attaches cryptographic CSP nonce to Clarity script"
);

// Non-public workspaces (auth & dashboards) withhold third-party Clarity telemetry via PageContext::canShow('analytics')
$loginRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login', 'GET', null, ['Cookie: cookie_consent_accepted=all']);
assertClarityTest($loginRes['code'] === 200 && str_contains($loginRes['body'], "window.nexhireClarityId = '{$testId}'"), "GET /login renders with window.nexhireClarityId");
assertClarityTest(!str_contains($loginRes['body'], 'https://www.clarity.ms/tag/'), "GET /login (auth context) withholds active Clarity beacon execution");

$dashRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/dashboard', 'GET', null, ['Cookie: cookie_consent_accepted=all'], $seekerJar);
assertClarityTest($dashRes['code'] === 200 && str_contains($dashRes['body'], "window.nexhireClarityId = '{$testId}'"), "GET /seeker/dashboard renders cleanly with nonce-guarded clarity ID");
assertClarityTest(!str_contains($dashRes['body'], 'https://www.clarity.ms/tag/'), "GET /seeker/dashboard (user workspace) withholds active Clarity beacon execution");

$adminDashRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/dashboard', 'GET', null, ['Cookie: cookie_consent_accepted=all'], $adminJar);
assertClarityTest($adminDashRes['code'] === 200 && !str_contains($adminDashRes['body'], 'https://www.clarity.ms/tag/'), "GET /admin/dashboard never emits analytics tracking beacons");

// -------------------------------------------------------------
// 3. Live HTTP Content Security Policy (CSP) Directives
// -------------------------------------------------------------
echo "\n3. Testing Live HTTP CSP Directives...\n";
$cspHeader = '';
if (preg_match('/^Content-Security-Policy:\s*(.+)$/im', $homeConsent['headers'], $mCsp)) {
    $cspHeader = trim($mCsp[1]);
}
assertClarityTest(str_contains($cspHeader, 'https://www.clarity.ms'), "Live CSP header authorizes 'https://www.clarity.ms'");
assertClarityTest(str_contains($cspHeader, 'https://scripts.clarity.ms'), "Live CSP header authorizes 'https://scripts.clarity.ms'");
assertClarityTest(str_contains($cspHeader, 'https://*.clarity.ms'), "Live CSP header authorizes 'https://*.clarity.ms' telemetry");

// -------------------------------------------------------------
// 4. Live HTTP Admin UI Controls & Integration Views
// -------------------------------------------------------------
echo "\n4. Testing Live Rendered Admin UI Controls & Integrations Views...\n";
$custRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/customization', 'GET', null, [], $adminJar);
assertClarityTest($custRes['code'] === 200, "Admin GET /admin/customization returns HTTP 200");
assertClarityTest(str_contains($custRes['body'], 'name="clarity_project_id"'), "Rendered /admin/customization exposes input for 'clarity_project_id'");
assertClarityTest(str_contains($custRes['body'], 'Clarity Project ID'), "Rendered /admin/customization labels Clarity Project ID");
assertClarityTest(str_contains($custRes['body'], 'https://clarity.microsoft.com'), "Rendered /admin/customization links to Clarity portal");

$integRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/seo/integrations', 'GET', null, [], $adminJar);
assertClarityTest($integRes['code'] === 200, "Admin GET /admin/seo/integrations returns HTTP 200");
assertClarityTest(str_contains($integRes['body'], 'name="provider" value="microsoft_clarity"'), "Rendered /admin/seo/integrations includes form for 'microsoft_clarity'");
assertClarityTest(
    str_contains($integRes['body'], 'data-csp-click="testConnectionAjax"') && str_contains($integRes['body'], 'data-csp-arg0="microsoft_clarity"'),
    "Rendered /admin/seo/integrations provides testConnectionAjax trigger for microsoft_clarity"
);

// -------------------------------------------------------------
// 5. IndexingService Integration Connection Test
// -------------------------------------------------------------
echo "\n5. Testing IndexingService Connection Testing Handler...\n";
$db->exec("UPDATE site_settings SET setting_value = '' WHERE setting_key IN ('clarity_project_id', 'seo_clarity_project_id')");
if (class_exists('Cache')) {
    Cache::forget('site_settings_all');
}
$unconfiguredRes = IndexingService::testConnection('microsoft_clarity');
assertClarityTest($unconfiguredRes['success'] === false, "IndexingService reports unconfigured when project ID is empty");

$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'clarity_project_id'")->execute([$testId]);
if (class_exists('Cache')) {
    Cache::forget('site_settings_all');
}
$activeRes = IndexingService::testConnection('microsoft_clarity');
assertClarityTest($activeRes['success'] === true, "IndexingService reports active when project ID is configured");
assertClarityTest(str_contains($activeRes['message'], $testId), "IndexingService active message includes project ID");

echo "\n====================================================================\n";
echo " Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    echo "VERDICT: FAIL - {$failed} Microsoft Clarity check(s) failed.\n";
    exit(1);
}
echo "VERDICT: PASS - 100% of Microsoft Clarity specifications verified.\n";
exit(0);
