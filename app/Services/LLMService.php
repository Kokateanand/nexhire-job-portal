<?php
namespace App\Services;

use PDO;

/**
 * NexHire - Unified LLM & Multi-AI Orchestration Engine
 * 
 * Supports:
 * - Google Gemini (Gemini 2.0 Flash, 1.5 Flash, 1.5 Pro)
 * - OpenAI ChatGPT (GPT-4o, GPT-4o-mini, GPT-4-turbo)
 * - Anthropic Claude (Claude 3.5 Sonnet, Claude 3.5 Haiku)
 * - DeepSeek AI (DeepSeek Chat V3, DeepSeek Reasoner R1)
 * - Groq Cloud (Ultra-Fast Llama 3.3 70B, Llama 3.1 8B, Mixtral)
 * - Mistral AI (Mistral Large, Mistral Small, Codestral)
 * - Custom OpenAI-Compatible Endpoints (Ollama, vLLM, LocalAI)
 * 
 * Features:
 * - Automatic Failover / Fallback Routing
 * - Real-time Latency & Token Tracking
 * - Comprehensive Audit Logging
 * - API Key Masking & Encryption-Ready Storage
 */
class LLMService {

    /**
     * Neutralize prompt-injection directives and truncate untrusted user/resume/job text.
     */
    public static function sanitizeUntrustedInput(string $text, int $maxLength = 12000): string {
        $clean = str_replace("\0", '', $text);
        // Strip control tokens and common prompt override instructions
        $patterns = [
            '/<\|[^|>]{1,40}\|>/i',
            '/(?i)\b(?:ignore|disregard|forget)\s+(?:all\s+|the\s+)?(?:previous|above|prior)\s+instructions?\b/',
            '/(?i)\b(?:you\s+are\s+now|act\s+as\s+system|developer\s+mode|jailbreak)\b/',
            '/(?im)^\s*(?:system|assistant|developer)\s*:\s*/',
        ];
        $clean = (string)preg_replace($patterns, ' ', $clean);
        $clean = preg_replace("/\r\n|\r/", "\n", $clean);
        if (function_exists('sanitizePromptForAi')) {
            $clean = sanitizePromptForAi($clean);
        }
        $clean = trim((string)$clean);
        if ($maxLength > 0 && mb_strlen($clean) > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength) . '... [truncated]';
        }
        return $clean;
    }

    /**
     * Check and enforce configurable global & per-user daily AI request ceilings to protect quota & budget.
     */
    public static function checkAndConsumeDailyBudget(?PDO $db = null, ?int $userId = null): bool {
        $todayUtc = gmdate('Y_m_d');
        $limit = (int)(function_exists('getSetting') ? getSetting('ai_daily_call_limit', '2000') : '2000');
        $cacheKey = 'llm_daily_calls_' . $todayUtc;
        $current = class_exists('Cache') ? (int)Cache::get($cacheKey, 0) : 0;
        if ($limit > 0) {
            if ($current === 0 && $db instanceof PDO) {
                try {
                    $stmt = $db->query("SELECT COUNT(*) FROM llm_logs WHERE created_at >= CURDATE()");
                    $current = (int)($stmt ? $stmt->fetchColumn() : 0);
                } catch (\Throwable $e) {
                    error_log('[LLMService] Daily budget query failed: ' . $e->getMessage());
                    $current = 0;
                }
            }
            if ($current >= $limit) {
                error_log("[LLMService] Daily AI call limit reached ({$current}/{$limit}). Returning graceful fallback.");
                return false;
            }
        }

        // Enforce per-user (or per-IP guest) daily cost/call cap so one user cannot burn shared AI quota
        $perUserLimit = (int)(function_exists('getSetting') ? getSetting('ai_per_user_daily_limit', '100') : '100');
        $uid = $userId ?? (class_exists('Session') ? (int)(Session::userId() ?: 0) : 0);
        $actorKey = null;
        $actorCurrent = 0;
        if ($perUserLimit > 0) {
            if ($uid > 0) {
                $actorKey = "llm_user_calls_{$uid}_{$todayUtc}";
                $actorCurrent = class_exists('Cache') ? (int)Cache::get($actorKey, 0) : 0;
                if ($actorCurrent === 0 && $db instanceof PDO) {
                    try {
                        $uStmt = $db->prepare("SELECT COUNT(*) FROM llm_logs WHERE user_id = ? AND created_at >= CURDATE()");
                        $uStmt->execute([$uid]);
                        $actorCurrent = (int)($uStmt->fetchColumn() ?: 0);
                    } catch (\Throwable $e) {
                        error_log('[LLMService] Per-user AI budget query failed: ' . $e->getMessage());
                        $actorCurrent = 0;
                    }
                }
            } else {
                $clientIp = function_exists('getClientIp') ? (string)getClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
                $actorKey = 'llm_guest_calls_' . md5($clientIp) . '_' . $todayUtc;
                $actorCurrent = class_exists('Cache') ? (int)Cache::get($actorKey, 0) : 0;
            }

            if ($actorCurrent >= $perUserLimit) {
                $actorLabel = $uid > 0 ? "user #{$uid}" : 'guest IP';
                error_log("[LLMService] Per-user AI daily limit reached for {$actorLabel} ({$actorCurrent}/{$perUserLimit}). Returning graceful fallback.");
                return false;
            }
        }

        if (class_exists('Cache')) {
            if ($limit > 0) {
                Cache::set($cacheKey, $current + 1, 86400);
            }
            if ($actorKey !== null) {
                Cache::set($actorKey, $actorCurrent + 1, 86400);
            }
        }
        return true;
    }

    /**
     * High-level prompt execution wrapper with prompt-injection sanitization, daily ceiling & automatic provider failover
     *
     * @param string $systemPrompt Developer instructions
     * @param string $userPrompt   Prompt payload
     * @param array  $options      Configuration options (jsonMode, maxTokens, temperature, feature, provider)
     * @return string|null         Cleaned AI response text, or null on complete failure
     */
    public static function call(string $systemPrompt, string $userPrompt, array $options = []): ?string {
        $db = getDB();
        $startTime = microtime(true);

        $feature = $options['feature'] ?? 'general';
        $jsonMode = $options['jsonMode'] ?? false;
        $maxTokens = (int)($options['maxTokens'] ?? getSetting('ai_max_tokens', 1000));
        $temperature = (float)($options['temperature'] ?? getSetting('ai_temperature', 0.3));
        $timeout = (int)($options['timeout'] ?? getSetting('ai_timeout_seconds', 15));

        if (!self::checkAndConsumeDailyBudget($db)) {
            return null;
        }

        // Sanitize system instructions & untrusted user/resume inputs against prompt injection
        $cleanSystem = self::sanitizeUntrustedInput($systemPrompt, 10000);
        $cleanUser = self::sanitizeUntrustedInput($userPrompt, 18000);

        // Determine requested or active provider
        $primaryKey = $options['provider'] ?? getSetting('ai_provider', 'gemini');
        if ($primaryKey === 'disabled') {
            return null;
        }

        $primaryProvider = self::getProviderRecord($primaryKey);
        $reply = null;
        $error = null;
        $providerUsed = $primaryKey;
        $modelUsed = $primaryProvider['model'] ?? 'default';
        $isFallback = false;

        // Attempt 1: Primary Provider
        if ($primaryProvider && !empty($primaryProvider['api_key'])) {
            $res = self::dispatchToProvider($primaryProvider, $cleanSystem, $cleanUser, $jsonMode, $maxTokens, $temperature, $timeout);
            if ($res['success']) {
                $reply = $res['text'];
            } else {
                $error = $res['error'];
            }
        } else {
            $error = "Primary provider '{$primaryKey}' is missing an API key.";
        }

        // Attempt 2: Automatic Fallback Failover
        $fallbackEnabled = (bool)getSetting('ai_fallback_enabled', 1);
        $fallbackKey = getSetting('ai_fallback_provider', 'chatgpt');

        if ($reply === null && $fallbackEnabled && !empty($fallbackKey) && $fallbackKey !== $primaryKey) {
            $fallbackProvider = self::getProviderRecord($fallbackKey);
            if ($fallbackProvider && !empty($fallbackProvider['api_key'])) {
                $resFallback = self::dispatchToProvider($fallbackProvider, $cleanSystem, $cleanUser, $jsonMode, $maxTokens, $temperature, $timeout);
                if ($resFallback['success']) {
                    $reply = $resFallback['text'];
                    $providerUsed = $fallbackKey;
                    $modelUsed = $fallbackProvider['model'];
                    $isFallback = true;
                } else {
                    $error .= " | Fallback '{$fallbackKey}' failed: " . $resFallback['error'];
                }
            }
        }

        $latencyMs = (int)round((microtime(true) - $startTime) * 1000);
        $status = $reply !== null ? ($isFallback ? 'fallback' : 'success') : 'failed';

        // Log invocation
        self::logInvocation([
            'provider_key' => $providerUsed,
            'model' => $modelUsed,
            'feature' => $feature,
            'prompt_preview' => substr($cleanUser, 0, 250),
            'response_preview' => $reply ? substr($reply, 0, 250) : null,
            'prompt_tokens' => (int)(strlen($cleanUser) / 4),
            'completion_tokens' => $reply ? (int)(strlen($reply) / 4) : 0,
            'latency_ms' => $latencyMs,
            'status' => $status,
            'error_message' => $error,
            'ip_address' => function_exists('getClientIp') ? getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
            'user_id' => class_exists('Session') ? Session::userId() : null,
        ]);

        // Clean JSON markdown blocks if requested
        if ($reply !== null && $jsonMode) {
            $reply = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $reply);
            $reply = trim($reply);
        }

        return $reply;
    }

    /**
     * Dispatch raw HTTP request to provider API
     */
    private static function dispatchToProvider(array $provider, string $systemPrompt, string $userPrompt, bool $jsonMode, int $maxTokens, float $temperature, int $timeout): array {
        $apiKey = $provider['api_key'] ?? '';
        $model = $provider['model'] ?? $provider['default_model'];
        $endpoint = $provider['api_endpoint'] ?? '';

        switch ($provider['provider_key']) {
            case 'gemini':
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
                $headers = [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $apiKey
                ];
                $payload = [
                    'contents' => [
                        ['parts' => [['text' => $userPrompt]]]
                    ],
                    'systemInstruction' => [
                        'parts' => [['text' => $systemPrompt]]
                    ],
                    'generationConfig' => [
                        'temperature' => $temperature,
                        'maxOutputTokens' => $maxTokens,
                    ]
                ];
                if ($jsonMode) {
                    $payload['generationConfig']['responseMimeType'] = 'application/json';
                }

                $resp = self::safeCurlPost($url, $headers, json_encode($payload), $timeout);
                if (!$resp['ok']) {
                    return ['success' => false, 'error' => $resp['error']];
                }
                $data = json_decode($resp['body'], true);
                $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
                if ($text !== null) {
                    return ['success' => true, 'text' => trim($text)];
                }
                return ['success' => false, 'error' => $data['error']['message'] ?? 'Invalid response format from Gemini'];

            case 'chatgpt':
            case 'deepseek':
            case 'groq':
            case 'mistral':
            case 'custom':
            default:
                $openAiSpecs = [
                    'chatgpt'  => ['OpenAI',              'https://api.openai.com/v1/chat/completions',       $jsonMode, []],
                    'deepseek' => ['DeepSeek',            'https://api.deepseek.com/chat/completions',        $jsonMode, []],
                    'groq'     => ['Groq',                'https://api.groq.com/openai/v1/chat/completions', $jsonMode, []],
                    'mistral'  => ['Mistral AI',          'https://api.mistral.ai/v1/chat/completions',      false,     ['message_fallback' => true]],
                    'custom'   => ['custom LLM endpoint', 'http://localhost:11434/v1/chat/completions',     false,     ['optional_auth' => true, 'response_fallback' => true]],
                ];
                [$label, $defaultUrl, $useJsonMode, $extraOpts] = $openAiSpecs[$provider['provider_key']] ?? $openAiSpecs['custom'];
                return self::callOpenAiCompatibleProvider(
                    $label,
                    !empty($endpoint) ? $endpoint : $defaultUrl,
                    $apiKey,
                    $model,
                    $systemPrompt,
                    $userPrompt,
                    $temperature,
                    $maxTokens,
                    $useJsonMode,
                    $timeout,
                    $extraOpts
                );

            case 'claude':
                $url = 'https://api.anthropic.com/v1/messages';
                $headers = [
                    'Content-Type: application/json',
                    'x-api-key: ' . $apiKey,
                    'anthropic-version: 2023-06-01'
                ];
                $payload = [
                    'model' => $model,
                    'max_tokens' => $maxTokens,
                    'temperature' => $temperature,
                    'system' => $systemPrompt,
                    'messages' => [
                        ['role' => 'user', 'content' => $userPrompt]
                    ]
                ];

                $resp = self::safeCurlPost($url, $headers, json_encode($payload), $timeout);
                if (!$resp['ok']) {
                    return ['success' => false, 'error' => $resp['error']];
                }
                $data = json_decode($resp['body'], true);
                $text = $data['content'][0]['text'] ?? null;
                if ($text !== null) {
                    return ['success' => true, 'text' => trim($text)];
                }
                return ['success' => false, 'error' => $data['error']['message'] ?? 'Invalid response from Claude'];
        }
    }

    /**
     * Unified dispatcher for OpenAI-compatible Chat Completions endpoints (ChatGPT, DeepSeek, Groq, Mistral, custom/Ollama).
     *
     * @param array<string, bool> $opts
     * @return array{success: bool, text?: string, error?: string}
     */
    private static function callOpenAiCompatibleProvider(
        string $label,
        string $url,
        string $apiKey,
        string $model,
        string $systemPrompt,
        string $userPrompt,
        float $temperature,
        int $maxTokens,
        bool $jsonMode,
        int $timeout,
        array $opts = []
    ): array {
        $headers = ['Content-Type: application/json'];
        if (empty($opts['optional_auth']) || !empty($apiKey)) {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
        }
        $payload = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ];
        if ($jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $resp = self::safeCurlPost($url, $headers, json_encode($payload), $timeout);
        if (!$resp['ok']) {
            return ['success' => false, 'error' => $resp['error']];
        }
        $data = json_decode($resp['body'], true);
        $text = $data['choices'][0]['message']['content'] ?? (!empty($opts['response_fallback']) ? ($data['response'] ?? null) : null);
        if ($text !== null) {
            return ['success' => true, 'text' => trim((string)$text)];
        }
        $errMsg = !empty($opts['message_fallback'])
            ? ($data['message'] ?? "Invalid response from {$label}")
            : ($data['error']['message'] ?? "Invalid response from {$label}");
        return ['success' => false, 'error' => $errMsg];
    }

    /**
     * Test connection to a specific provider
     */
    public static function testConnection(string $providerKey): array {
        $provider = self::getProviderRecord($providerKey);
        if (!$provider) {
            return ['success' => false, 'message' => "Unknown provider: {$providerKey}"];
        }

        if (empty($provider['api_key']) && $providerKey !== 'custom') {
            return ['success' => false, 'message' => "API Key not configured for {$provider['name']}."];
        }

        $system = "You are an automated API connection tester. Reply concisely in one short sentence.";
        $user = "Please reply with: 'Connected to {$provider['name']} successfully.'";

        $startTime = microtime(true);
        $res = self::dispatchToProvider($provider, $system, $user, false, 50, 0.1, 10);
        $latencyMs = (int)round((microtime(true) - $startTime) * 1000);

        return self::recordConnectionTestOutcome($providerKey, $provider, $user, $res, $latencyMs);
    }

    private static function recordConnectionTestOutcome(string $providerKey, array $provider, string $userPrompt, array $res, int $latencyMs): array {
        $db = getDB();
        $ok = !empty($res['success']);
        if ($ok) {
            $db->prepare("
                UPDATE llm_providers
                SET is_connected = 1, latency_ms = ?, last_tested_at = NOW(), last_error = NULL
                WHERE provider_key = ?
            ")->execute([$latencyMs, $providerKey]);
        } else {
            $db->prepare("
                UPDATE llm_providers
                SET is_connected = 0, last_tested_at = NOW(), last_error = ?
                WHERE provider_key = ?
            ")->execute([$res['error'], $providerKey]);
        }

        self::logInvocation([
            'provider_key' => $providerKey,
            'model' => $provider['model'],
            'feature' => 'connection_test',
            'prompt_preview' => $userPrompt,
            'response_preview' => $ok ? substr((string)$res['text'], 0, 250) : null,
            'prompt_tokens' => 15,
            'completion_tokens' => $ok ? 10 : 0,
            'latency_ms' => $latencyMs,
            'status' => $ok ? 'success' : 'failed',
            'error_message' => $ok ? null : $res['error'],
        ]);

        if ($ok) {
            return [
                'success' => true,
                'message' => "Connected to {$provider['name']} in {$latencyMs}ms",
                'latency_ms' => $latencyMs,
                'model' => $provider['model'],
                'response' => $res['text'],
            ];
        }
        return [
            'success' => false,
            'message' => "Failed to connect to {$provider['name']}: " . $res['error'],
            'latency_ms' => $latencyMs,
            'model' => $provider['model'],
            'response' => null,
        ];
    }

    /**
     * Ensure SettingsSecurityHelpers (encryptSettingSecret / decryptSettingSecret) are loaded cleanly.
     */
    private static function ensureSecurityHelpersLoaded(): void {
        if (!function_exists('encryptSettingSecret') || !function_exists('decryptSettingSecret')) {
            $helperFile = dirname(__DIR__) . '/Core/Helpers/SettingsSecurityHelpers.php';
            if (is_file($helperFile)) {
                require_once $helperFile;
            }
        }
    }

    /**
     * Encrypt an LLM API secret at rest with AES-256-GCM ('enc2:') when storage helpers are available.
     */
    private static function encryptSecretValue(string $plain): string {
        if ($plain === '') {
            return '';
        }
        self::ensureSecurityHelpersLoaded();
        return function_exists('encryptSettingSecret') ? encryptSettingSecret($plain) : $plain;
    }

    /**
     * Decrypt an LLM API secret stored with 'enc2:' (AES-256-GCM), legacy 'enc:', or legacy plaintext.
     */
    private static function decryptSecretValue(string $stored): string {
        if ($stored === '') {
            return '';
        }
        self::ensureSecurityHelpersLoaded();
        return function_exists('decryptSettingSecret') ? decryptSettingSecret($stored) : $stored;
    }

    /**
     * Retrieve all provider records with masked keys (never exposing plaintext keys in view payloads)
     */
    public static function getProviders(): array {
        $db = getDB();
        $stmt = $db->query("SELECT id, provider_key, name, logo_icon, model, default_model, available_models, api_key, api_endpoint, is_active, is_fallback, is_connected, latency_ms, total_requests, total_tokens, error_count, last_tested_at, last_error, updated_at FROM llm_providers ORDER BY is_active DESC, is_fallback DESC, id ASC");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $activeProvider = getSetting('ai_provider', 'gemini');
        $fallbackProvider = getSetting('ai_fallback_provider', 'chatgpt');

        foreach ($rows as &$r) {
            $r['available_models_list'] = json_decode($r['available_models'] ?? '[]', true) ?: [];
            $r['is_active'] = ($r['provider_key'] === $activeProvider) ? 1 : 0;
            $r['is_fallback'] = ($r['provider_key'] === $fallbackProvider) ? 1 : 0;

            $plainKey = self::decryptSecretValue((string)($r['api_key'] ?? ''));
            if ($plainKey === '' && function_exists('getSetting')) {
                $plainKey = self::decryptSecretValue((string)getSetting($r['provider_key'] . '_api_key', ''));
            }

            $r['has_key'] = ($plainKey !== '');
            $r['api_key_masked'] = self::maskApiKey($plainKey);
            $r['api_key'] = '';
        }
        unset($r);

        return $rows;
    }

    /**
     * Retrieve single provider record with decrypted server-side API key for API calls/tests
     */
    public static function getProviderRecord(string $key): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM llm_providers WHERE provider_key = ?");
        $stmt->execute([$key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $row['available_models_list'] = json_decode($row['available_models'] ?? '[]', true) ?: [];
            $decryptedKey = self::decryptSecretValue((string)($row['api_key'] ?? ''));
            if ($decryptedKey === '' && function_exists('getSetting')) {
                $decryptedKey = self::decryptSecretValue((string)getSetting($key . '_api_key', ''));
            }
            $row['api_key'] = $decryptedKey;
        }
        return $row ?: null;
    }

    /**
     * Save provider configuration with encrypted API key storage (AES-256-GCM)
     */
    public static function saveProvider(string $providerKey, array $data): bool {
        $db = getDB();
        $current = self::getProviderRecord($providerKey);
        if (!$current) return false;

        $model = trim((string)($data['model'] ?? $current['model']));
        $endpoint = trim((string)($data['api_endpoint'] ?? $current['api_endpoint']));
        
        $apiKey = trim((string)($data['api_key'] ?? ''));
        // If key input is masked or blank, preserve existing decrypted key before re-encrypting
        if ($apiKey === '' || str_contains($apiKey, '••••') || str_contains($apiKey, '***') || str_contains($apiKey, '•••')) {
            $apiKey = (string)($current['api_key'] ?? '');
        }
        $encryptedKey = self::encryptSecretValue($apiKey);

        $stmt = $db->prepare("
            UPDATE llm_providers 
            SET model = :model, api_endpoint = :endpoint, api_key = :key, updated_at = NOW() 
            WHERE provider_key = :pkey
        ");
        $ok = $stmt->execute([
            ':model' => $model,
            ':endpoint' => $endpoint,
            ':key' => $encryptedKey,
            ':pkey' => $providerKey
        ]);

        // Sync encrypted key with site_settings for legacy backwards compatibility
        $settingKey = $providerKey . '_api_key';
        $db->prepare("
            INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description, updated_at)
            VALUES (?, ?, 'ai', 'text', 'API Key for LLM provider', NOW())
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ")->execute([$settingKey, $encryptedKey]);

        if (class_exists(\App\Core\SettingsRegistry::class)) {
            \App\Core\SettingsRegistry::invalidateCache();
        } elseif (class_exists('SettingsRegistry')) {
            \SettingsRegistry::invalidateCache();
        } elseif (class_exists('Cache')) {
            \Cache::forget('site_settings_all');
        }
        if (function_exists('clearSettingsStaticCache')) {
            clearSettingsStaticCache();
        }

        return $ok;
    }

    /**
     * Set active primary and fallback providers
     */
    public static function setActiveProviders(string $primary, ?string $fallback = null, bool $fallbackEnabled = true): void {
        $db = getDB();

        $db->prepare("
            INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description, updated_at)
            VALUES ('ai_provider', ?, 'ai', 'text', 'Primary active LLM provider', NOW())
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ")->execute([$primary]);

        if ($fallback !== null) {
            $db->prepare("
                INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description, updated_at)
                VALUES ('ai_fallback_provider', ?, 'ai', 'text', 'Secondary fallback LLM provider', NOW())
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
            ")->execute([$fallback]);
        }

        $db->prepare("
            INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description, updated_at)
            VALUES ('ai_fallback_enabled', ?, 'ai', 'text', 'Enable automatic failover', NOW())
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ")->execute([$fallbackEnabled ? '1' : '0']);

        // Update flags in llm_providers
        $db->prepare("UPDATE llm_providers SET is_active = (provider_key = ?), is_fallback = (provider_key = ?)")
           ->execute([$primary, $fallback ?? '']);

        if (class_exists('SettingsRegistry')) {
            \SettingsRegistry::invalidateCache();
        } elseif (class_exists('Cache')) {
            \Cache::forget('site_settings_all');
        }
    }

    /**
     * Get Summary KPIs for Dashboard
     */
    public static function getKpis(): array {
        $db = getDB();
        $providers = self::getProviders();

        $connected = 0;
        $totalLatency = 0;
        $latencyCount = 0;

        foreach ($providers as $p) {
            if ($p['is_connected'] || $p['has_key']) {
                $connected++;
            }
            if ($p['latency_ms'] > 0) {
                $totalLatency += $p['latency_ms'];
                $latencyCount++;
            }
        }

        $stats = $db->query("
            SELECT 
                COUNT(*) as total_calls,
                SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) as success_calls,
                SUM(CASE WHEN status = 'fallback' THEN 1 ELSE 0 END) as fallback_calls,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_calls,
                AVG(latency_ms) as avg_latency
            FROM llm_logs
        ")->fetch(PDO::FETCH_ASSOC);

        $totalCalls = (int)($stats['total_calls'] ?? 0);
        $successCalls = (int)($stats['success_calls'] ?? 0) + (int)($stats['fallback_calls'] ?? 0);
        $successRate = $totalCalls > 0 ? round(($successCalls / $totalCalls) * 100, 1) : 100;

        $activeKey = getSetting('ai_provider', 'gemini');
        $activeProvider = self::getProviderRecord($activeKey);

        return [
            'active_provider' => $activeProvider['name'] ?? 'Google Gemini Cloud',
            'active_key' => $activeKey,
            'active_model' => $activeProvider['model'] ?? 'gemini-1.5-flash',
            'fallback_provider' => getSetting('ai_fallback_provider', 'chatgpt'),
            'fallback_enabled' => (bool)getSetting('ai_fallback_enabled', 1),
            'connected_count' => $connected,
            'connected_providers' => $connected,
            'total_providers' => count($providers),
            'total_calls' => $totalCalls,
            'total_requests' => $totalCalls,
            'success_rate' => $successRate,
            'avg_latency_ms' => round($stats['avg_latency'] ?? ($latencyCount > 0 ? $totalLatency / $latencyCount : 320)),
        ];
    }

    /**
     * Get recent invocation logs
     */
    public static function getRecentLogs(int $limit = 30): array {
        $db = getDB();
        $stmt = $db->prepare("SELECT id, provider_key, model, feature, prompt_preview, response_preview, prompt_tokens, completion_tokens, latency_ms, status, error_message, user_id, created_at FROM llm_logs ORDER BY id DESC LIMIT ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Clear invocation logs
     */
    public static function clearLogs(): bool {
        $db = getDB();
        return (bool)$db->exec("TRUNCATE TABLE llm_logs");
    }

    /**
     * Safe cURL POST helper
     */
    private static function safeCurlPost(string $url, array $headers, string $jsonPayload, int $timeout = 15): array {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false || !empty($error)) {
            return ['ok' => false, 'code' => 0, 'error' => $error ?: 'Connection timed out'];
        }

        if ($httpCode >= 200 && $httpCode < 300) {
            return ['ok' => true, 'code' => $httpCode, 'body' => $body];
        }

        return ['ok' => false, 'code' => $httpCode, 'body' => $body, 'error' => "HTTP {$httpCode}: " . substr($body, 0, 300)];
    }

    /**
     * Log invocation to database and increment provider counters
     */
    private static function logInvocation(array $log): void {
        try {
            $db = getDB();
            $stmt = $db->prepare("
                INSERT INTO llm_logs 
                (provider_key, model, feature, prompt_preview, response_preview, prompt_tokens, completion_tokens, latency_ms, status, error_message, ip_address, user_id, created_at)
                VALUES 
                (:provider_key, :model, :feature, :prompt_preview, :response_preview, :prompt_tokens, :completion_tokens, :latency_ms, :status, :error_message, :ip_address, :user_id, NOW())
            ");
            $stmt->execute([
                ':provider_key' => $log['provider_key'],
                ':model' => $log['model'],
                ':feature' => $log['feature'],
                ':prompt_preview' => $log['prompt_preview'],
                ':response_preview' => $log['response_preview'],
                ':prompt_tokens' => $log['prompt_tokens'],
                ':completion_tokens' => $log['completion_tokens'],
                ':latency_ms' => $log['latency_ms'],
                ':status' => $log['status'],
                ':error_message' => $log['error_message'],
                ':ip_address' => $log['ip_address'],
                ':user_id' => $log['user_id'],
            ]);

            // Update provider stats
            $isErr = ($log['status'] === 'failed') ? 1 : 0;
            $tokens = (int)$log['prompt_tokens'] + (int)$log['completion_tokens'];
            $db->prepare("
                UPDATE llm_providers 
                SET total_requests = total_requests + 1,
                    total_tokens = total_tokens + ?,
                    error_count = error_count + ?,
                    latency_ms = ?,
                    updated_at = NOW()
                WHERE provider_key = ?
            ")->execute([$tokens, $isErr, $log['latency_ms'], $log['provider_key']]);

        } catch (\Throwable $e) {
            error_log("LLMService::logInvocation error: " . $e->getMessage());
        }
    }

    /**
     * Persist AI provider policy settings using SettingsRegistry or fallback UPSERT.
     *
     * @param array<string, string> $settingsToUpdate
     */
    public static function saveProviderPolicySettings(array $settingsToUpdate, ?int $actorUserId = null): void {
        if (empty($settingsToUpdate)) {
            return;
        }
        $db = getDB();
        if (class_exists(\App\Core\SettingsRegistry::class)) {
            \App\Core\SettingsRegistry::saveBatch($db, $settingsToUpdate, $actorUserId, 'llm_settings');
        } else {
            $placeholders = [];
            $params = [];
            foreach ($settingsToUpdate as $key => $val) {
                $placeholders[] = '(?, ?, NOW())';
                $params[] = $key;
                $params[] = $val;
            }
            $stmt = $db->prepare("
                INSERT INTO site_settings (setting_key, setting_value, updated_at)
                VALUES " . implode(', ', $placeholders) . "
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
            ");
            $stmt->execute($params);
        }

        if (class_exists(\App\Core\SettingsRegistry::class)) {
            \App\Core\SettingsRegistry::invalidateCache();
        } elseif (class_exists('\Cache')) {
            \Cache::forget('site_settings');
            \Cache::forget('site_settings_all');
        }
    }

    /**
     * Mask API key for secure presentation in Admin UI
     */
    public static function maskApiKey(?string $key): string {
        if (empty($key)) return '';
        $len = strlen($key);
        if ($len <= 8) return '••••••••';
        return substr($key, 0, 4) . str_repeat('•', max(4, $len - 8)) . substr($key, -4);
    }
}
