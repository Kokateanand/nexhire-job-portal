<?php
/**
 * NexHire - AI Service
 * Unified domain facade for all AI features: ATS resume tailoring, resume parsing,
 * job description drafting, interview question generation, and chatbot responses.
 */
class AiService {

    /**
     * Generate Cover Letter
     */
    public function generateCoverLetter(array $candidate, array $job): array {
        if (class_exists('AIGenerationService')) {
            return AIGenerationService::generateCoverLetter($candidate, $job);
        }
        return ['success' => false, 'error' => 'AI Generation Service unavailable.'];
    }

    /**
     * Parse Resume File into normalized schema
     */
    public function parseResume(string $filePath): array {
        if (class_exists('ResumeParserService')) {
            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            return ResumeParserService::executeResumeParsing($filePath, $ext);
        }
        return ['success' => false, 'error' => 'Resume Parser Service unavailable.'];
    }

    /**
     * Tailor Resume for ATS keywords
     */
    public function tailorResume(string $resumeText, string $jobDescription): array {
        $systemPrompt = "You are an ATS optimization expert. Analyze the resume against the job description. Return JSON with:
        - match_score (0-100)
        - missing_keywords (array of strings)
        - suggested_improvements (array of strings)
        - tailored_summary (string)";

        $userPrompt = "JOB DESCRIPTION:\n" . truncate($jobDescription, 1500) . "\n\nRESUME:\n" . truncate($resumeText, 2500);

        $response = $this->callRaw($systemPrompt, $userPrompt, true, 800, 0.2);
        if ($response) {
            $data = json_decode($response, true);
            if (is_array($data)) {
                return array_merge(['success' => true], $data);
            }
        }

        return [
            'success'                => false,
            'match_score'            => 50,
            'missing_keywords'       => [],
            'suggested_improvements' => ['Add relevant keywords from job description'],
            'tailored_summary'       => 'Resume tailored to match job requirements.'
        ];
    }

    /**
     * Generate Job Description from Title and Industry
     */
    public function generateJobDescription(string $title, string $industry, array $skills = []): string {
        $skillsStr = implode(', ', $skills);
        $systemPrompt = "You are a professional HR recruiter. Write a comprehensive, attractive job description including: Job Overview, Key Responsibilities, Required Qualifications, and Preferred Skills. Format cleanly in HTML with <h3>, <p>, and <ul> tags.";
        $userPrompt = "Job Title: {$title}\nIndustry: {$industry}\nKey Skills: {$skillsStr}";

        $res = $this->callRaw($systemPrompt, $userPrompt, false, 800, 0.4);
        return $res ?: "<p>We are seeking a talented {$title} to join our team in the {$industry} industry.</p>";
    }

    /**
     * Generate Mock Interview Questions
     */
    public function generateInterviewQuestions(string $role, string $experienceLevel = 'mid', int $count = 5): array {
        $systemPrompt = "You are an expert technical interviewer. Generate {$count} targeted interview questions for a {$experienceLevel}-level {$role}. Return a JSON array of strings containing the questions.";
        $userPrompt = "Role: {$role}, Level: {$experienceLevel}, Count: {$count}";

        $res = $this->callRaw($systemPrompt, $userPrompt, true, 600, 0.3);
        if ($res) {
            $data = json_decode($res, true);
            if (is_array($data)) {
                return $data;
            }
        }

        return [
            "Tell us about a challenging project you worked on as a {$role}.",
            "How do you approach problem-solving in a fast-paced environment?",
            "What technical skills do you consider your greatest strength?",
            "Describe how you handle conflicting priorities.",
            "Where do you see your expertise growing over the next two years?"
        ];
    }

    /**
     * Raw AI API Call using system and user prompts
     */
    public function callRaw(string $systemPrompt, string $userPrompt, bool $isJson = false, int $maxTokens = 1000, float $temperature = 0.3): ?string {
        try {
            if (function_exists('callAI')) {
                return callAI($systemPrompt, $userPrompt, $isJson, $maxTokens, $temperature);
            }
        } catch (\Throwable $e) {
            error_log("[AiService::callRaw Error] " . $e->getMessage());
        }
        return null;
    }
}
