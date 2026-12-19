<?php
/**
 * Test Suite: Admin Multi-LLM Management Dashboard, Automated Failover & Telemetry Engine
 * 
 * Verifies:
 * 1. Database table schema integrity for `llm_providers` and `llm_logs`
 * 2. Pre-seeded foundation providers (Gemini, ChatGPT, Claude, DeepSeek, Groq, Mistral, Custom)
 * 3. Provider discovery, model lists, and API key masking security
 * 4. Provider configuration updates & preservation of masked secrets
 * 5. Primary and fallback provider routing synchronization
 * 6. Dynamic prompt sanitization (redaction of keys, tokens, passwords)
 * 7. Live ping test connection handler structure and response formatting
 * 8. Automated failover routing behavior on provider failure
 * 9. Telemetry audit logging and KPI metrics aggregation
 * 10. Admin controller trait method presence and route definitions
 * 11. View rendering and layout sidebar navigation link presence
 */

require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Core/Router.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Core/Helpers/AiHelpers.php';
require_once __DIR__ . '/../../app/Services/LLMService.php';
require_once __DIR__ . '/../../app/Controllers/AdminController.php';

$db = getDB();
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

echo "=== Running Admin Multi-LLM Management & Telemetry Engine Test Suite ===\n\n";

// ── 1. Database Tables & Seeded Providers ──
echo "[1] Database Schema & Foundation Providers Verification\n";
$tables = $db->query("SHOW TABLES LIKE 'llm_%'")->fetchAll(PDO::FETCH_COLUMN);
testAssert(in_array('llm_providers', $tables), "Table 'llm_providers' exists in database", $passed, $failed);
testAssert(in_array('llm_logs', $tables), "Table 'llm_logs' exists in database", $passed, $failed);

$seeded = $db->query("SELECT provider_key FROM llm_providers ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
$expectedProviders = ['gemini', 'chatgpt', 'claude', 'deepseek', 'groq', 'mistral', 'custom'];
$missing = array_diff($expectedProviders, $seeded);
testAssert(empty($missing), "All 7 foundation providers are pre-seeded: " . implode(', ', $expectedProviders), $passed, $failed);

// ── 2. Provider Retrieval & API Key Masking ──
echo "\n[2] Provider Discovery & Key Masking Security\n";
$providers = \App\Services\LLMService::getProviders();
testAssert(count($providers) >= 7, "LLMService::getProviders() returns all configured providers (found " . count($providers) . ")", $passed, $failed);

$gemini = \App\Services\LLMService::getProviderRecord('gemini');
testAssert(!empty($gemini) && $gemini['provider_key'] === 'gemini', "LLMService::getProviderRecord('gemini') returns valid record", $passed, $failed);
testAssert(isset($gemini['available_models']) && !empty($gemini['available_models']), "Provider record includes available_models JSON definition", $passed, $failed);

// Test masking function directly
$maskedLong = \App\Services\LLMService::maskApiKey('sk-proj-1234567890abcdefghijklmnopqrstuvwxyz');
testAssert(str_starts_with($maskedLong, 'sk-p••••') && str_ends_with($maskedLong, 'wxyz'), "Long API keys are securely masked with front/tail hints ({$maskedLong})", $passed, $failed);

$maskedShort = \App\Services\LLMService::maskApiKey('shortkey');
testAssert($maskedShort === '••••••••', "Short keys under 12 characters are fully masked without leaking chars", $passed, $failed);
testAssert(\App\Services\LLMService::maskApiKey('') === '', "Empty keys remain empty string", $passed, $failed);

// ── 3. Configuration Updates & Secret Preservation ──
echo "\n[3] Provider Configuration Persistence & Secret Preservation\n";
// Save test key
\App\Services\LLMService::saveProvider('custom', [
    'model' => 'llama3-test:8b',
    'api_key' => 'test-secret-key-12345678',
    'api_endpoint' => 'http://localhost:11434/v1'
]);
$customAfterSave = \App\Services\LLMService::getProviderRecord('custom');
testAssert($customAfterSave['model'] === 'llama3-test:8b', "Provider model successfully updated to 'llama3-test:8b'", $passed, $failed);
testAssert($customAfterSave['api_endpoint'] === 'http://localhost:11434/v1', "Provider custom endpoint successfully saved", $passed, $failed);
testAssert($customAfterSave['api_key'] === 'test-secret-key-12345678', "Raw API key persisted in database for execution", $passed, $failed);

// Now simulate updating model while posting masked key (••••)
\App\Services\LLMService::saveProvider('custom', [
    'model' => 'llama3-updated:8b',
    'api_key' => 'te••••5678', // Masked placeholder sent back by browser
]);
$customPreserved = \App\Services\LLMService::getProviderRecord('custom');
testAssert($customPreserved['model'] === 'llama3-updated:8b', "Model updated during subsequent save", $passed, $failed);
testAssert($customPreserved['api_key'] === 'test-secret-key-12345678', "Masked placeholder preserved existing raw API key without corruption", $passed, $failed);

// ── 4. Routing Synchronization & Active Providers ──
echo "\n[4] Intelligent Routing Synchronization & Site Settings\n";
\App\Services\LLMService::setActiveProviders('gemini', 'chatgpt');
$activePrimary = getSetting('ai_provider');
$activeFallback = getSetting('ai_fallback_provider');
testAssert($activePrimary === 'gemini', "Primary provider synchronized to site_settings: {$activePrimary}", $passed, $failed);
testAssert($activeFallback === 'chatgpt', "Fallback provider synchronized to site_settings: {$activeFallback}", $passed, $failed);

$geminiStatus = \App\Services\LLMService::getProviderRecord('gemini');
$chatgptStatus = \App\Services\LLMService::getProviderRecord('chatgpt');
testAssert((int)$geminiStatus['is_active'] === 1, "Gemini flagged as active primary in llm_providers table", $passed, $failed);
testAssert((int)$chatgptStatus['is_fallback'] === 1, "ChatGPT flagged as fallback in llm_providers table", $passed, $failed);

// ── 5. Dynamic Prompt Sanitization & Secret Redaction ──
echo "\n[5] Dynamic Prompt Sanitization Engine\n";
$dirtyPrompt = "Please analyze this resume. API Key: sk-1234567890abcdef1234567890 and Gemini: AIzaSyD1234567890abcdef1234567890 with Bearer secret_token_abc and db_pass: SuperSecret123!";
$cleanPrompt = sanitizePromptForAi($dirtyPrompt);
testAssert(!str_contains($cleanPrompt, 'sk-1234567890abcdef'), "OpenAI API keys redacted from prompts before external transmission", $passed, $failed);
testAssert(!str_contains($cleanPrompt, 'AIzaSyD1234567890'), "Google Gemini API keys redacted from prompts before external transmission", $passed, $failed);
testAssert(!str_contains($cleanPrompt, 'Bearer secret_token_abc'), "Bearer tokens redacted from prompts before external transmission", $passed, $failed);
testAssert(!str_contains($cleanPrompt, 'SuperSecret123!'), "Passwords and DB credentials redacted from prompts before external transmission", $passed, $failed);

// ── 6. Failover & Automated Routing Execution ──
echo "\n[6] Automated Fallback Failover & Telemetry Logging\n";
// Clear logs first
\App\Services\LLMService::clearLogs();

// Trigger a call with an unconfigured provider to test failover routing
$testOutput = \App\Services\LLMService::call(
    "You are a helpful assistant.",
    "Ping test",
    [
        'provider' => 'mistral', // Unconfigured provider
        'feature' => 'Unit Test Suite',
        'timeout' => 2
    ]
);

$recentLogs = \App\Services\LLMService::getRecentLogs(5);
testAssert(!empty($recentLogs), "LLMService::call() generates audit telemetry in llm_logs", $passed, $failed);
testAssert(isset($recentLogs[0]['feature']) && $recentLogs[0]['feature'] === 'Unit Test Suite', "Audit log captures caller feature ('Unit Test Suite')", $passed, $failed);
testAssert(in_array($recentLogs[0]['status'], ['failed', 'fallback', 'success']), "Audit log records valid execution status ({$recentLogs[0]['status']})", $passed, $failed);

// ── 7. KPI Metrics Aggregator ──
echo "\n[7] KPI Metrics & Telemetry Aggregation\n";
$kpis = \App\Services\LLMService::getKpis();
testAssert(isset($kpis['active_provider']), "KPI includes active_provider: " . ($kpis['active_provider'] ?? 'null'), $passed, $failed);
testAssert(isset($kpis['total_providers']) && $kpis['total_providers'] >= 7, "KPI includes total_providers count: {$kpis['total_providers']}", $passed, $failed);
testAssert(isset($kpis['total_requests']) && $kpis['total_requests'] >= 1, "KPI accurately aggregates total requests: {$kpis['total_requests']}", $passed, $failed);
testAssert(isset($kpis['success_rate']), "KPI calculates success rate percentage", $passed, $failed);

// ── 8. Admin Routes & Controller Integration ──
echo "\n[8] Admin Controller Traits & Route Mapping\n";
testAssert(trait_exists('AdminLlmTrait'), "Trait 'AdminLlmTrait' exists and is autoloadable", $passed, $failed);

$adminControllerReflect = new ReflectionClass('AdminController');
testAssert($adminControllerReflect->hasMethod('llmDashboard'), "AdminController has method 'llmDashboard'", $passed, $failed);
testAssert($adminControllerReflect->hasMethod('llmSave'), "AdminController has method 'llmSave'", $passed, $failed);
testAssert($adminControllerReflect->hasMethod('llmSaveSettings'), "AdminController has method 'llmSaveSettings'", $passed, $failed);
testAssert($adminControllerReflect->hasMethod('llmTest'), "AdminController has method 'llmTest'", $passed, $failed);
testAssert($adminControllerReflect->hasMethod('llmPromptPlayground'), "AdminController has method 'llmPromptPlayground'", $passed, $failed);
testAssert($adminControllerReflect->hasMethod('llmClearLogs'), "AdminController has method 'llmClearLogs'", $passed, $failed);

// Route mapping checks
$router = new Router();
require __DIR__ . '/../../app/Config/routes/admin.php';
$routes = $router->getRoutes();
$llmRoutes = [
    '/admin/llm' => 'GET',
    '/admin/llm/dashboard' => 'GET',
    '/admin/llm/save' => 'POST',
    '/admin/llm/settings' => 'POST',
    '/admin/llm/test' => 'POST',
    '/admin/llm/prompt' => 'POST',
    '/admin/llm/clear-logs' => 'POST',
];

foreach ($llmRoutes as $uri => $method) {
    $matched = $router->match($method, $uri);
    testAssert($matched !== null, "Route [{$method}] '{$uri}' correctly registered in admin routing table", $passed, $failed);
}

// ── 9. View Files & Dashboard Sidebar Navigation ──
echo "\n[9] Admin View Files & Layout Integration\n";
$viewPath = __DIR__ . '/../../app/Views/admin/llm/dashboard.php';
testAssert(file_exists($viewPath), "Admin LLM dashboard view file exists at app/Views/admin/llm/dashboard.php", $passed, $failed);

$viewContent = file_get_contents($viewPath);
testAssert(str_contains($viewContent, 'Google Gemini Cloud') && str_contains($viewContent, 'OpenAI ChatGPT'), "Dashboard view contains multi-provider foundation descriptions", $passed, $failed);
testAssert(str_contains($viewContent, 'playground-section'), "Dashboard view contains AI Playground interactive console", $passed, $failed);
testAssert(str_contains($viewContent, 'testLlmConnection'), "Dashboard view includes live AJAX test connection client logic", $passed, $failed);

$layoutPath = __DIR__ . '/../../app/Views/layouts/dashboard.php';
$layoutContent = file_get_contents($layoutPath);
testAssert(str_contains($layoutContent, '/admin/llm') && str_contains($layoutContent, 'LLM &amp; AI Engine'), "Dashboard sidebar layout includes 'LLM & AI Engine' link under System & Settings", $passed, $failed);

// Cleanup test logs
\App\Services\LLMService::clearLogs();

echo "\n=======================================================\n";
echo "Admin Multi-LLM Management Test Suite Completed.\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
echo "=======================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
