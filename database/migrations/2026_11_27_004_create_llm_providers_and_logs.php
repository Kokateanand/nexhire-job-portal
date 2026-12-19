<?php
/**
 * Migration: 2026_11_27_004_create_llm_providers_and_logs
 * 
 * Creates LLM multi-provider infrastructure:
 * 1. Table `llm_providers`: Stores connected LLM services (Gemini, ChatGPT, Claude, DeepSeek, Groq, Mistral, Custom).
 * 2. Table `llm_logs`: Detailed audit trail and latency metrics for all AI invocations.
 * 3. Seeds initial multi-model metadata and site settings.
 */

return [
    'up' => function(PDO $db) {
        // 1. Table: llm_providers
        $db->exec("
            CREATE TABLE IF NOT EXISTS `llm_providers` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `provider_key` VARCHAR(50) NOT NULL UNIQUE,
                `name` VARCHAR(100) NOT NULL,
                `logo_icon` VARCHAR(50) DEFAULT 'fas fa-brain',
                `model` VARCHAR(100) NOT NULL,
                `default_model` VARCHAR(100) NOT NULL,
                `available_models` TEXT NOT NULL,
                `api_key` TEXT NULL,
                `api_endpoint` VARCHAR(255) NULL,
                `is_active` TINYINT(1) DEFAULT 0,
                `is_fallback` TINYINT(1) DEFAULT 0,
                `is_connected` TINYINT(1) DEFAULT 0,
                `latency_ms` INT DEFAULT 0,
                `total_requests` INT DEFAULT 0,
                `total_tokens` BIGINT DEFAULT 0,
                `error_count` INT DEFAULT 0,
                `last_tested_at` DATETIME NULL,
                `last_error` TEXT NULL,
                `settings_json` TEXT NULL,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_provider_active (`is_active`),
                INDEX idx_provider_fallback (`is_fallback`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 2. Table: llm_logs
        $db->exec("
            CREATE TABLE IF NOT EXISTS `llm_logs` (
                `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                `provider_key` VARCHAR(50) NOT NULL,
                `model` VARCHAR(100) NOT NULL,
                `feature` VARCHAR(100) DEFAULT 'general',
                `prompt_preview` VARCHAR(255) NULL,
                `response_preview` VARCHAR(255) NULL,
                `prompt_tokens` INT DEFAULT 0,
                `completion_tokens` INT DEFAULT 0,
                `latency_ms` INT DEFAULT 0,
                `status` ENUM('success', 'failed', 'fallback') DEFAULT 'success',
                `error_message` TEXT NULL,
                `ip_address` VARCHAR(45) NULL,
                `user_id` INT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_llm_provider (`provider_key`),
                INDEX idx_llm_status (`status`),
                INDEX idx_llm_feature (`feature`),
                INDEX idx_llm_created (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 3. Seed Default LLM Providers
        $providers = [
            [
                'provider_key' => 'gemini',
                'name' => 'Google Gemini Cloud',
                'logo_icon' => 'fab fa-google',
                'model' => 'gemini-1.5-flash',
                'default_model' => 'gemini-1.5-flash',
                'available_models' => json_encode(['gemini-2.0-flash', 'gemini-1.5-flash', 'gemini-1.5-pro']),
                'api_endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
                'is_active' => 1,
                'is_fallback' => 0,
            ],
            [
                'provider_key' => 'chatgpt',
                'name' => 'OpenAI ChatGPT',
                'logo_icon' => 'fas fa-robot',
                'model' => 'gpt-4o-mini',
                'default_model' => 'gpt-4o-mini',
                'available_models' => json_encode(['gpt-4o', 'gpt-4o-mini', 'gpt-4-turbo', 'gpt-3.5-turbo']),
                'api_endpoint' => 'https://api.openai.com/v1/chat/completions',
                'is_active' => 0,
                'is_fallback' => 1,
            ],
            [
                'provider_key' => 'claude',
                'name' => 'Anthropic Claude',
                'logo_icon' => 'fas fa-feather-alt',
                'model' => 'claude-3-5-haiku-20241022',
                'default_model' => 'claude-3-5-haiku-20241022',
                'available_models' => json_encode(['claude-3-5-sonnet-20241022', 'claude-3-5-haiku-20241022', 'claude-3-opus-20240229']),
                'api_endpoint' => 'https://api.anthropic.com/v1/messages',
                'is_active' => 0,
                'is_fallback' => 0,
            ],
            [
                'provider_key' => 'deepseek',
                'name' => 'DeepSeek AI',
                'logo_icon' => 'fas fa-bolt',
                'model' => 'deepseek-chat',
                'default_model' => 'deepseek-chat',
                'available_models' => json_encode(['deepseek-chat', 'deepseek-reasoner']),
                'api_endpoint' => 'https://api.deepseek.com/chat/completions',
                'is_active' => 0,
                'is_fallback' => 0,
            ],
            [
                'provider_key' => 'groq',
                'name' => 'Groq Cloud (Llama 3.3)',
                'logo_icon' => 'fas fa-microchip',
                'model' => 'llama-3.3-70b-versatile',
                'default_model' => 'llama-3.3-70b-versatile',
                'available_models' => json_encode(['llama-3.3-70b-versatile', 'llama-3.1-8b-instant', 'mixtral-8x7b-32768']),
                'api_endpoint' => 'https://api.groq.com/openai/v1/chat/completions',
                'is_active' => 0,
                'is_fallback' => 0,
            ],
            [
                'provider_key' => 'mistral',
                'name' => 'Mistral AI',
                'logo_icon' => 'fas fa-wind',
                'model' => 'mistral-small-latest',
                'default_model' => 'mistral-small-latest',
                'available_models' => json_encode(['mistral-large-latest', 'mistral-small-latest', 'codestral-latest']),
                'api_endpoint' => 'https://api.mistral.ai/v1/chat/completions',
                'is_active' => 0,
                'is_fallback' => 0,
            ],
            [
                'provider_key' => 'custom',
                'name' => 'Custom OpenAI-Compatible',
                'logo_icon' => 'fas fa-network-wired',
                'model' => 'default',
                'default_model' => 'default',
                'available_models' => json_encode(['default', 'llama3', 'mistral', 'qwen']),
                'api_endpoint' => 'http://localhost:11434/v1/chat/completions',
                'is_active' => 0,
                'is_fallback' => 0,
            ]
        ];

        $stmt = $db->prepare("
            INSERT INTO `llm_providers` 
            (`provider_key`, `name`, `logo_icon`, `model`, `default_model`, `available_models`, `api_endpoint`, `is_active`, `is_fallback`, `updated_at`)
            VALUES 
            (:key, :name, :icon, :model, :default_model, :models, :endpoint, :is_active, :is_fallback, NOW())
            ON DUPLICATE KEY UPDATE
                `name` = VALUES(`name`),
                `logo_icon` = VALUES(`logo_icon`),
                `available_models` = VALUES(`available_models`),
                `api_endpoint` = VALUES(`api_endpoint`),
                `updated_at` = NOW()
        ");

        foreach ($providers as $p) {
            $stmt->execute([
                ':key' => $p['provider_key'],
                ':name' => $p['name'],
                ':icon' => $p['logo_icon'],
                ':model' => $p['model'],
                ':default_model' => $p['default_model'],
                ':models' => $p['available_models'],
                ':endpoint' => $p['api_endpoint'],
                ':is_active' => $p['is_active'],
                ':is_fallback' => $p['is_fallback'],
            ]);
        }

        // Sync existing Gemini / ChatGPT keys from site_settings if available
        $existingKeys = $db->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('gemini_api_key', 'chatgpt_api_key')")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (!empty($existingKeys['gemini_api_key'])) {
            $db->prepare("UPDATE llm_providers SET api_key = ?, is_connected = 1 WHERE provider_key = 'gemini'")
               ->execute([$existingKeys['gemini_api_key']]);
        }
        if (!empty($existingKeys['chatgpt_api_key'])) {
            $db->prepare("UPDATE llm_providers SET api_key = ?, is_connected = 1 WHERE provider_key = 'chatgpt'")
               ->execute([$existingKeys['chatgpt_api_key']]);
        }

        // 4. Seed Settings in site_settings
        $defaultSettings = [
            'ai_provider' => ['gemini', 'Primary active LLM provider'],
            'ai_fallback_provider' => ['chatgpt', 'Secondary failover LLM provider if primary fails'],
            'ai_fallback_enabled' => ['1', 'Enable automatic failover to fallback LLM on error'],
            'ai_temperature' => ['0.3', 'Default temperature for AI responses'],
            'ai_max_tokens' => ['1000', 'Default max output tokens'],
            'ai_timeout_seconds' => ['15', 'Timeout in seconds for LLM HTTP calls'],
        ];

        $settingStmt = $db->prepare("
            INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description, updated_at)
            VALUES (?, ?, 'ai', 'text', ?, NOW())
            ON DUPLICATE KEY UPDATE updated_at = NOW()
        ");

        foreach ($defaultSettings as $k => [$val, $desc]) {
            $settingStmt->execute([$k, $val, $desc]);
        }
    },

    'down' => function(PDO $db) {
        $db->exec("DROP TABLE IF EXISTS `llm_logs`");
        $db->exec("DROP TABLE IF EXISTS `llm_providers`");
        $db->exec("DELETE FROM site_settings WHERE setting_group = 'ai'");
    }
];
