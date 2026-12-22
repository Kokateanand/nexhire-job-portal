<?php
/**
 * NexHire - Admin LLM & Multi-AI Orchestration Controller Trait
 * Manages LLM providers (Gemini, ChatGPT, Claude, DeepSeek, Groq, Mistral, Custom),
 * model routing, automated failovers, live connection testing, and telemetry.
 */

require_once dirname(dirname(__DIR__)) . '/Services/LLMService.php';

trait AdminLlmTrait {

    /**
     * Display LLM Management Dashboard
     */
    public function llmDashboard(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('llm') && !AdminScopeService::canAccessModule('settings')) {
            AdminScopeService::assertModuleAccess('llm');
            return;
        }
        
        $kpis = \App\Services\LLMService::getKpis();
        $providers = \App\Services\LLMService::getProviders();
        $logs = \App\Services\LLMService::getRecentLogs(35);
        $settings = [
            'ai_provider' => getSetting('ai_provider', 'gemini'),
            'ai_fallback_provider' => getSetting('ai_fallback_provider', 'chatgpt'),
            'ai_fallback_enabled' => (bool)getSetting('ai_fallback_enabled', 1),
            'ai_temperature' => (float)getSetting('ai_temperature', 0.3),
            'ai_max_tokens' => (int)getSetting('ai_max_tokens', 1000),
            'ai_timeout_seconds' => (int)getSetting('ai_timeout_seconds', 15),
            'ai_daily_call_limit' => (int)getSetting('ai_daily_call_limit', 2000),
            'ai_per_user_daily_limit' => (int)getSetting('ai_per_user_daily_limit', 100),
        ];

        $this->view('admin.llm.dashboard', [
            'pageTitle' => 'LLM & AI Engine Manager',
            'kpis' => $kpis,
            'providers' => $providers,
            'logs' => $logs,
            'settings' => $settings,
        ], 'dashboard');
    }

    /**
     * Save/Update Provider Configuration
     */
    public function llmSave(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('llm') && !AdminScopeService::canAccessModule('settings')) {
            AdminScopeService::assertModuleAccess('llm');
            return;
        }
        if (!$this->validateCsrf()) {
            $this->flash('error', 'Security token expired. Please refresh and try again.');
            $this->redirect(url('/admin/llm'));
            return;
        }

        $providerKey = trim((string)$this->input('provider_key', ''));
        if (empty($providerKey)) {
            $this->flash('error', 'Invalid provider specified.');
            $this->redirect(url('/admin/llm'));
            return;
        }

        $model = trim((string)$this->input('model', ''));
        $apiKey = trim((string)$this->input('api_key', ''));
        $apiEndpoint = trim((string)$this->input('api_endpoint', ''));

        $data = [];
        if (!empty($model)) {
            $data['model'] = $model;
        }
        if (!empty($apiKey) && !str_contains($apiKey, '••••') && !str_contains($apiKey, '***')) {
            $data['api_key'] = $apiKey;
        }
        if (isset($_POST['api_endpoint'])) {
            $data['api_endpoint'] = $apiEndpoint;
        }

        $saved = \App\Services\LLMService::saveProvider($providerKey, $data);
        if ($saved) {
            $this->flash('success', "LLM Provider '{$providerKey}' configuration saved successfully.");
        } else {
            $this->flash('error', "Failed to update LLM Provider '{$providerKey}'.");
        }

        $this->redirect(url('/admin/llm'));
    }

    /**
     * Save Global LLM Settings (Primary, Fallback, Failover, Hyperparameters)
     */
    public function llmSaveSettings(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['llm', 'settings'])) return;
        if (!$this->validateCsrf()) {
            $this->flash('error', 'Security token expired. Please try again.');
            $this->redirect(url('/admin/llm'));
            return;
        }

        $primary = trim((string)$this->input('ai_provider', 'gemini'));
        $fallback = trim((string)$this->input('ai_fallback_provider', 'chatgpt'));
        $fallbackEnabled = $this->input('ai_fallback_enabled') ? 1 : 0;
        $temperature = max(0.0, min(1.0, (float)$this->input('ai_temperature', 0.3)));
        $maxTokens = max(100, min(8192, (int)$this->input('ai_max_tokens', 1000)));
        $timeout = max(5, min(120, (int)$this->input('ai_timeout_seconds', 15)));
        $dailyLimit = max(0, min(1000000, (int)$this->input('ai_daily_call_limit', getSetting('ai_daily_call_limit', '2000'))));
        $perUserLimit = max(0, min(50000, (int)$this->input('ai_per_user_daily_limit', getSetting('ai_per_user_daily_limit', '100'))));

        \App\Services\LLMService::setActiveProviders($primary, $fallback);

        $settingsToUpdate = [
            'ai_fallback_enabled' => (string)$fallbackEnabled,
            'ai_temperature' => (string)$temperature,
            'ai_max_tokens' => (string)$maxTokens,
            'ai_timeout_seconds' => (string)$timeout,
            'ai_daily_call_limit' => (string)$dailyLimit,
            'ai_per_user_daily_limit' => (string)$perUserLimit,
        ];

        \App\Services\LLMService::saveProviderPolicySettings($settingsToUpdate, Session::userId());

        $this->flash('success', 'Global AI Engine and Routing parameters updated successfully.');
        $this->redirect(url('/admin/llm'));
    }

    /**
     * Live AJAX Test Connection to Provider
     */
    public function llmTest(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['llm', 'settings'])) return;

        if (!$this->validateCsrf()) {
            $this->json(['success' => false, 'message' => 'CSRF verification failed'], 403);
            return;
        }

        $providerKey = trim((string)$this->input('provider_key', ''));
        if (empty($providerKey)) {
            $this->json(['success' => false, 'message' => 'Missing provider_key parameter.'], 400);
            return;
        }

        $res = \App\Services\LLMService::testConnection($providerKey);
        $this->json($res, $res['success'] ? 200 : 400);
    }

    /**
     * Live AI Prompt Playground (Interactive Sandbox)
     */
    public function llmPromptPlayground(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['llm', 'settings'])) return;

        if (!$this->validateCsrf()) {
            $this->json(['success' => false, 'message' => 'CSRF verification failed'], 403);
            return;
        }

        $provider = trim((string)$this->input('provider', 'gemini'));
        $prompt = trim((string)$this->input('prompt', ''));
        $brandName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $systemPrompt = trim((string)$this->input('system_prompt', "You are an intelligent, helpful AI assistant for {$brandName} Job Portal."));
        $temperature = (float)$this->input('temperature', 0.4);
        $maxTokens = (int)$this->input('max_tokens', 500);

        if (empty($prompt)) {
            $this->json(['success' => false, 'message' => 'Please enter a prompt to test.'], 400);
            return;
        }

        $startTime = microtime(true);
        $reply = \App\Services\LLMService::call($systemPrompt, $prompt, [
            'provider' => $provider,
            'temperature' => $temperature,
            'maxTokens' => $maxTokens,
            'feature' => 'Admin Playground'
        ]);
        $latencyMs = round((microtime(true) - $startTime) * 1000);

        if ($reply !== null) {
            $this->json([
                'success' => true,
                'output' => $reply,
                'provider' => $provider,
                'latency_ms' => $latencyMs,
            ]);
        } else {
            $this->json([
                'success' => false,
                'message' => "Execution failed or provider returned no response. Check your API key and provider logs.",
                'latency_ms' => $latencyMs
            ], 500);
        }
    }

    /**
     * Clear LLM Invocation Telemetry Logs
     */
    public function llmClearLogs(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['llm', 'settings'])) return;
        if (!$this->validateCsrf()) {
            $this->flash('error', 'Security token expired.');
            $this->redirect(url('/admin/llm'));
            return;
        }

        \App\Services\LLMService::clearLogs();
        $this->flash('success', 'LLM telemetry and invocation logs cleared.');
        $this->redirect(url('/admin/llm'));
    }
}
