<?php
namespace App\Services\Adapters;

use App\Contracts\AIServiceInterface;
use RuntimeException;

/**
 * NexHire - Production Gemini AI Service Adapter
 * Communicates with Google Gemini API endpoints via safeHttpRequest.
 */
class GeminiAIService implements AIServiceInterface {

    private string $apiKey;
    private string $model;

    public function __construct(?string $apiKey = null, string $model = 'gemini-1.5-flash') {
        $this->apiKey = $apiKey ?? (string)getSetting('gemini_api_key', defined('GEMINI_API_KEY') ? GEMINI_API_KEY : '');
        $this->model = $model;
    }

    public function generateText(string $prompt, array $options = []): string {
        if (empty($this->apiKey)) {
            throw new RuntimeException("Gemini API key is not configured.");
        }

        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent?key=" . urlencode($this->apiKey);
        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ]
        ];

        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 25);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            $data = json_decode($response, true);
            return $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        }

        return '';
    }

    public function parseResume(string $filePath): array {
        if (!file_exists($filePath)) {
            return [];
        }

        $text = function_exists('nhReadFile') ? (nhReadFile($filePath) ?? '') : (is_readable($filePath) ? (string)file_get_contents($filePath) : '');
        if ($text === '') {
            return [];
        }
        $prompt = "Extract resume JSON with keys: full_name, email, phone, skills (array), experience_years (float), education (array), summary:\n" . substr($text, 0, 4000);
        $raw = $this->generateText($prompt);

        // Strip markdown backticks if present
        $cleaned = trim(preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $raw));
        $data = json_decode($cleaned, true);

        return is_array($data) ? $data : ['summary' => $raw];
    }

    public function chat(string $message, array $history = []): string {
        $brand = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $prompt = "You are {$brand} AI assistant. Answer the user query helpfully and concisely:\n\nUser: " . $message;
        $resp = $this->generateText($prompt);
        return $resp ?: "I am here to help you navigate your job search on {$brand}.";
    }

    public function extractJobData(string $rawHtmlOrText): array {
        $prompt = "Extract structured job details as JSON (title, company_name, description, skills (array), experience_level, salary_range) from the following text:\n\n" . substr($rawHtmlOrText, 0, 4000);
        $raw = $this->generateText($prompt);
        $cleaned = trim(preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $raw));
        $data = json_decode($cleaned, true);

        return is_array($data) ? $data : [
            'title' => 'Extracted Job',
            'company_name' => 'Unknown',
            'description' => substr($rawHtmlOrText, 0, 200),
            'skills' => [],
            'experience_level' => 'mid',
            'salary_range' => 'Competitive'
        ];
    }
}
