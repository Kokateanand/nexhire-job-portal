<?php
/**
 * NexHire - AI Helpers
 * Global utility functions for AI calling with fallback support.
 */

/**
 * Universal AI API caller supporting Gemini and ChatGPT with graceful fallback.
 *
 * @param string $systemPrompt  System instruction / persona for the AI
 * @param string $userPrompt    User message / content to process
 * @param bool   $jsonMode      If true, request structured JSON output
 * @param int    $maxTokens     Maximum output tokens
 * @param float  $temperature   Creativity level (0.0 = deterministic, 1.0 = creative)
 * @return string|null  AI response text, or null on failure
 */
if (!function_exists('sanitizePromptForAi')) {
    /**
     * Sanitize prompt text to ensure private secrets and API keys are never exposed to external AI models.
     */
    function sanitizePromptForAi(string $text): string {
        // Mask OpenAI API keys
        $text = preg_replace('/sk-[a-zA-Z0-9]{20,}/i', '[REDACTED_API_KEY]', $text);
        // Mask Google Gemini API keys
        $text = preg_replace('/AIza[a-zA-Z0-9_-]{25,50}/i', '[REDACTED_API_KEY]', $text);
        // Mask Bearer tokens
        $text = preg_replace('/Bearer\s+[a-zA-Z0-9._\-]+/i', 'Bearer [REDACTED_TOKEN]', $text);
        // Mask JWT tokens
        $text = preg_replace('/eyJ[a-zA-Z0-9_\-]{10,}\.[a-zA-Z0-9_\-]{10,}\.[a-zA-Z0-9_\-]{10,}/', '[REDACTED_JWT]', $text);
        // Mask potential passwords or credentials
        $text = preg_replace('/(password|db_pass|api_secret)\s*[:=]\s*[^\s,;]+/i', '$1=[REDACTED]', $text);
        return $text;
    }
}

/**
 * Universal AI API caller supporting Gemini and ChatGPT with graceful fallback.
 *
 * @param string $systemPrompt  System instruction / persona for the AI
 * @param string $userPrompt    User message / content to process
 * @param bool   $jsonMode      If true, request structured JSON output
 * @param int    $maxTokens     Maximum output tokens
 * @param float  $temperature   Creativity level (0.0 = deterministic, 1.0 = creative)
 * @return string|null  AI response text, or null on failure
 */
if (!function_exists('callAI')) {
    function callAI(string $systemPrompt, string $userPrompt, bool $jsonMode = false, int $maxTokens = 1000, float $temperature = 0.3): ?string {
        // Forward through unified LLM Orchestration Engine if available
        if (class_exists('\App\Services\LLMService')) {
            return \App\Services\LLMService::call($systemPrompt, $userPrompt, [
                'jsonMode' => $jsonMode,
                'maxTokens' => $maxTokens,
                'temperature' => $temperature,
                'feature' => 'General AI Helper',
            ]);
        }

        $provider = getSetting('ai_provider', 'gemini');
        if ($provider === 'disabled') {
            return null;
        }

        // Limit huge inputs to prevent payload-too-large or excessive resource consumption
        $systemPrompt = sanitizePromptForAi(substr($systemPrompt, 0, 10000));
        $userPrompt = sanitizePromptForAi(substr($userPrompt, 0, 30000));
        
        // ── Gemini API ──
        if ($provider === 'gemini') {
            $geminiKey = getSetting('gemini_api_key');
            if (empty($geminiKey) && defined('GEMINI_API_KEY')) {
                $geminiKey = GEMINI_API_KEY;
            }
            if (empty($geminiKey)) return null;
            
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent";
            $data = [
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
                $data['generationConfig']['responseMimeType'] = 'application/json';
            }
            
            try {
                $headers = [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $geminiKey
                ];
                $response = safeHttpRequest($url, 'POST', $headers, json_encode($data), 12, 3);
                if ($response !== null) {
                    $resData = json_decode($response, true);
                    if (isset($resData['candidates'][0]['content']['parts'][0]['text'])) {
                        $reply = trim($resData['candidates'][0]['content']['parts'][0]['text']);
                        if ($jsonMode) {
                            $reply = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $reply);
                            $reply = trim($reply);
                        }
                        return $reply;
                    }
                }
            } catch (\Throwable $e) {
                error_log("callAI Gemini error: " . $e->getMessage());
            }
        }
        
        // ── ChatGPT API ──
        if ($provider === 'chatgpt') {
            $chatgptKey = getSetting('chatgpt_api_key');
            if (empty($chatgptKey)) return null;
            
            $url = "https://api.openai.com/v1/chat/completions";
            $data = [
                'model' => 'gpt-4o-mini',
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt]
                ],
                'temperature' => $temperature,
                'max_tokens' => $maxTokens
            ];
            if ($jsonMode) {
                $data['response_format'] = ['type' => 'json_object'];
            }
            
            try {
                $headers = [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $chatgptKey
                ];
                $response = safeHttpRequest($url, 'POST', $headers, json_encode($data), 12, 3);
                if ($response !== null) {
                    $resData = json_decode($response, true);
                    if (isset($resData['choices'][0]['message']['content'])) {
                        $reply = trim($resData['choices'][0]['message']['content']);
                        if ($jsonMode) {
                            $reply = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $reply);
                            $reply = trim($reply);
                        }
                        return $reply;
                    }
                }
            } catch (\Throwable $e) {
                error_log("callAI ChatGPT error: " . $e->getMessage());
            }
        }
        
        return null;
    }
}
