<?php
namespace App\Services\Adapters;

use App\Contracts\AIServiceInterface;

/**
 * NexHire - Mock AI Service Adapter (Testing)
 * Returns static fixtures and deterministic responses for resume parsing,
 * job extraction, and chatbot assistance without external API calls.
 */
class MockAIService implements AIServiceInterface {

    public function generateText(string $prompt, array $options = []): string {
        return "Mock AI response for prompt: " . substr($prompt, 0, 50) . "...";
    }

    public function parseResume(string $filePath): array {
        return [
            'full_name'        => 'Jane Candidate',
            'email'            => 'jane.candidate@example.com',
            'phone'            => '+91 9876543210',
            'skills'           => ['PHP', 'MySQL', 'JavaScript', 'Laravel', 'Docker'],
            'experience_years' => 4.5,
            'education'        => [
                [
                    'degree'      => 'Bachelor of Computer Science',
                    'institution' => 'National University',
                    'year'        => 2021
                ]
            ],
            'summary'          => 'Passionate full-stack developer with 4+ years building high-throughput web applications.'
        ];
    }

    public function chat(string $message, array $history = []): string {
        $lower = strtolower($message);
        if (str_contains($lower, 'job') || str_contains($lower, 'apply')) {
            return "You can explore active job vacancies on our Search page and filter by industry and location.";
        }
        if (str_contains($lower, 'resume')) {
            return "You can upload and update your resume anytime directly from your profile settings.";
        }
        $brand = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        return "Hello! I am your AI career assistant on {$brand}. How can I assist you with your job search today?";
    }

    public function extractJobData(string $rawHtmlOrText): array {
        $sym = function_exists('currencySymbol') ? currencySymbol() : '₹';
        $code = function_exists('currencyCode') ? currencyCode() : 'INR';
        return [
            'title'            => 'Senior Software Engineer',
            'company_name'     => 'Acme Technologies',
            'description'      => 'We are seeking an experienced developer to scale backend cloud infrastructure.',
            'skills'           => ['PHP', 'MySQL', 'Redis'],
            'experience_level' => 'senior',
            'salary_range'     => $code === 'INR' ? ($sym . '12,00,000 - ' . $sym . '18,00,000') : ($sym . '90,000 - ' . $sym . '130,000')
        ];
    }
}
