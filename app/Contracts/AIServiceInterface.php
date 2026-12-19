<?php
namespace App\Contracts;

/**
 * NexHire - AI Service Contract
 * Abstract AI service contract implemented by Gemini / OpenAI providers and test mock adapters.
 */
interface AIServiceInterface {

    /**
     * Generate text from prompt
     */
    public function generateText(string $prompt, array $options = []): string;

    /**
     * Parse resume document and extract structured candidate profile
     * @return array{full_name?: string, email?: string, phone?: string, skills?: array, experience_years?: float, education?: array}
     */
    public function parseResume(string $filePath): array;

    /**
     * Process chatbot message with conversational context
     */
    public function chat(string $message, array $history = []): string;

    /**
     * Extract structured job fields from scraped text/HTML
     * @return array{title: string, company_name: string, description: string, skills: array, experience_level: string, salary_range: string}
     */
    public function extractJobData(string $rawHtmlOrText): array;
}
