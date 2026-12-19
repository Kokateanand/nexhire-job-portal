<?php
/**
 * NexHire - Microsoft Clarity Integration & Behavioral Analytics Test Suite
 * 
 * Verifies standard-compliant Microsoft Clarity tracking:
 * 1. Database settings & migration tracking (`clarity_project_id`, `seo_clarity_project_id`, `migration_history`)
 * 2. Layout-level snippet injection & nonce security across main.php, auth.php, and dashboard.php
 * 3. Content-Security-Policy (CSP) whitelist for https://www.clarity.ms and https://*.clarity.ms
 * 4. Admin UI controls in seo.php, customization.php, and seo/integrations.php
 * 5. IndexingService integration resolution & connection testing
 */

putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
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
echo " NexHire Microsoft Clarity Integration Test Suite\n";
echo "====================================================================\n\n";

// -------------------------------------------------------------
// 1. Database Settings & Migration Tracking
// -------------------------------------------------------------
echo "1. Auditing Database Settings & Migration System...\n";
$db = getDB();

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

// -------------------------------------------------------------
// 2. Auditing Layout Snippets & Nonce Security
// -------------------------------------------------------------
echo "\n2. Auditing Layout Snippets & Nonce Security...\n";
$mainLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/main.php');
$authLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/auth.php');
$dashLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/dashboard.php');

// main.php assertions
assertClarityTest(str_contains($mainLayout, 'clarity_project_id'), "main.php checks 'clarity_project_id' setting");
assertClarityTest(str_contains($mainLayout, 'https://www.clarity.ms/tag/'), "main.php loads official Clarity script source (clarity.ms/tag/)");
assertClarityTest(str_contains($mainLayout, 'nonce="<?= cspNonce() ?>"'), "main.php attaches cryptographic CSP nonce to Clarity script");
assertClarityTest(str_contains($mainLayout, 'window.nexhireClarityId'), "main.php exposes window.nexhireClarityId for client-side state");
assertClarityTest(str_contains($mainLayout, "cookie_consent_accepted"), "main.php respects cookie consent policy before activating Clarity");

// auth.php assertions
assertClarityTest(str_contains($authLayout, 'clarity_project_id'), "auth.php checks 'clarity_project_id' setting");
assertClarityTest(str_contains($authLayout, 'https://www.clarity.ms/tag/'), "auth.php loads official Clarity script source");
assertClarityTest(str_contains($authLayout, 'nonce="<?= cspNonce() ?>"'), "auth.php attaches cryptographic CSP nonce to Clarity script");

// dashboard.php assertions
assertClarityTest(str_contains($dashLayout, 'clarity_project_id'), "dashboard.php checks 'clarity_project_id' setting");
assertClarityTest(str_contains($dashLayout, 'https://www.clarity.ms/tag/'), "dashboard.php loads official Clarity script source");
assertClarityTest(str_contains($dashLayout, 'nonce="<?= cspNonce() ?>"'), "dashboard.php attaches cryptographic CSP nonce to Clarity script");

// -------------------------------------------------------------
// 3. Content Security Policy (CSP) Directives Verification
// -------------------------------------------------------------
echo "\n3. Testing Content Security Policy (CSP) Directives...\n";
$csp = \App\Core\SecurityHeaders::buildCsp(false);

assertClarityTest(str_contains($csp, 'https://www.clarity.ms'), "CSP script-src authorizes 'https://www.clarity.ms'");
assertClarityTest(str_contains($csp, 'https://scripts.clarity.ms'), "CSP script-src authorizes 'https://scripts.clarity.ms'");
assertClarityTest(str_contains($csp, 'https://*.clarity.ms'), "CSP connect-src authorizes 'https://*.clarity.ms' telemetry endpoint");

// -------------------------------------------------------------
// 4. Admin UI Controls & Integration Views
// -------------------------------------------------------------
echo "\n4. Auditing Admin UI Controls & Integrations Views...\n";
$seoView = file_get_contents(__DIR__ . '/../../app/Views/admin/seo.php');
$custView = file_get_contents(__DIR__ . '/../../app/Views/admin/customization.php');
foreach (glob(__DIR__ . '/../../app/Views/admin/partials/customization/*.php') ?: [] as $partFile) {
    $custView .= "\n" . file_get_contents($partFile);
}
$integView = file_get_contents(__DIR__ . '/../../app/Views/admin/seo/integrations.php');

assertClarityTest(str_contains($seoView, 'name="clarity_project_id"'), "admin/seo.php provides input for 'clarity_project_id'");
assertClarityTest(str_contains($seoView, 'Microsoft Clarity Project ID'), "admin/seo.php labels Microsoft Clarity Project ID");

assertClarityTest(str_contains($custView, 'name="clarity_project_id"'), "admin/customization.php provides input for 'clarity_project_id'");
assertClarityTest(str_contains($custView, 'https://clarity.microsoft.com'), "admin/customization.php provides direct link to Clarity portal");

assertClarityTest(str_contains($integView, 'name="provider" value="microsoft_clarity"'), "admin/seo/integrations.php includes form for 'microsoft_clarity'");
assertClarityTest(str_contains($integView, "testConnectionAjax('microsoft_clarity')") || (str_contains($integView, 'data-csp-click="testConnectionAjax"') && str_contains($integView, 'data-csp-arg0="microsoft_clarity"')), "admin/seo/integrations.php provides test connection button");

// -------------------------------------------------------------
// 5. IndexingService Integration Connection Test
// -------------------------------------------------------------
echo "\n5. Testing IndexingService Connection Testing Handler...\n";

// Test unconfigured state
$db->exec("UPDATE site_settings SET setting_value = '' WHERE setting_key IN ('clarity_project_id', 'seo_clarity_project_id')");
if (class_exists('Cache')) {
    Cache::forget('site_settings_all');
}
$unconfiguredRes = IndexingService::testConnection('microsoft_clarity');
assertClarityTest($unconfiguredRes['success'] === false, "IndexingService reports unconfigured when project ID is empty");

// Test active state
$testId = 'test_clarity_12345';
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'clarity_project_id'")->execute([$testId]);
if (class_exists('Cache')) {
    Cache::forget('site_settings_all');
}
$activeRes = IndexingService::testConnection('microsoft_clarity');
assertClarityTest($activeRes['success'] === true, "IndexingService reports active when project ID is configured");
assertClarityTest(str_contains($activeRes['message'], $testId), "IndexingService active message includes project ID");

// Clean up test value
$db->exec("UPDATE site_settings SET setting_value = '' WHERE setting_key IN ('clarity_project_id', 'seo_clarity_project_id')");
if (class_exists('Cache')) {
    Cache::forget('site_settings_all');
}

// -------------------------------------------------------------
// 6. Verification Summary
// -------------------------------------------------------------
echo "\n====================================================================\n";
echo " Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    echo "VERDICT: FAIL - {$failed} Microsoft Clarity check(s) failed.\n";
    exit(1);
} else {
    echo "VERDICT: PASS - 100% of Microsoft Clarity specifications verified.\n";
    exit(0);
}
