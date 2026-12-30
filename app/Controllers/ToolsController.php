<?php
/**
 * NexHire — Tools Controller
 * Client-side tools: PDF compress, Image compress, Typing test, Age calculator, Resume Checker, LinkedIn Optimizer
 */
class ToolsController extends Controller {

    public function index(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('pages.tools.index', [
            'pageTitle'       => 'Free Online Tools | ' . $siteName,
            'metaDescription' => 'Explore free career and document productivity tools on ' . $siteName . ': PDF compression, image resizing, typing speed tests, Govt job age calculation, and ATS resume scoring.',
            'metaKeywords'    => 'free career tools, job search productivity tools, online resume tools, free pdf compressor, typing speed test, age calculator govt exams, ats resume scorer',
        ]);
    }

    public function pdfCompress(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('pages.tools.pdf-compress', [
            'pageTitle'       => 'PDF Compressor | ' . $siteName,
            'metaDescription' => 'Compress and optimize PDF documents directly in your browser. Reduce file size without quality loss for job applications, resumes, and document uploads.',
            'metaKeywords'    => 'pdf compressor online, reduce pdf file size free, resume pdf compressor, compress pdf to 200kb, optimize pdf for job application, fast browser pdf compression',
        ]);
    }

    public function imageCompress(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('pages.tools.image-compress', [
            'pageTitle'       => 'Image Compressor & Resizer | ' . $siteName,
            'metaDescription' => 'Resize and compress PNG, JPEG, and WebP images quickly in your browser. Optimize passport photos and documents for career portal uploads.',
            'metaKeywords'    => 'image compressor, passport photo resizer, compress jpg png online, photo size reducer for job portals, signature compressor, passport photo size converter',
        ]);
    }

    public function typingTest(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('pages.tools.typing-test', [
            'pageTitle'       => 'Typing Speed Test — Free Online Tool | ' . $siteName,
            'metaDescription' => 'Test your typing speed and accuracy in Words Per Minute (WPM) with real-time feedback and certification-style testing for data entry and clerical jobs.',
            'metaKeywords'    => 'typing speed test, typing test online, test typing speed WPM, typing accuracy test, data entry typing practice, clerical exam typing test, words per minute test free',
        ]);
    }

    public function ageCalculator(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('pages.tools.age-calculator', [
            'pageTitle'       => 'Age Calculator for Govt Jobs | ' . $siteName,
            'metaDescription' => 'Calculate your exact age in years, months, and days as of any cutoff date for Central and State government recruitment (Sarkari Naukri) eligibility.',
            'metaKeywords'    => 'age calculator for govt jobs, sarkari exam age calculator, calculate exact age as on cutoff date, government job age eligibility, age limit calculator UPSC SSC',
        ]);
    }

    public function resumeChecker(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('pages.tools.resume-checker', [
            'pageTitle'       => 'ATS Resume Checker — Free Online Tool | ' . $siteName,
            'metaDescription' => 'Check your resume ATS compatibility score, identify missing skills and action keywords, and receive instant AI feedback to pass applicant tracking systems.',
            'metaKeywords'    => 'ats resume checker, free resume score, resume ats compatibility, check resume for ats keywords, resume scanner free, ats friendly resume review, improve resume score AI',
        ]);
    }

    /**
     * Render LinkedIn Profile Optimizer tool page
     */
    public function linkedinOptimizer(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('pages.tools.linkedin-optimizer', [
            'pageTitle'       => 'LinkedIn Profile Optimizer & AI Review | ' . $siteName,
            'metaDescription' => 'Audit your LinkedIn profile headline, summary, and experience sections with AI-driven scoring to attract recruiters and boost profile visibility.',
            'metaKeywords'    => 'linkedin profile optimizer, optimize linkedin for recruiters, linkedin headline generator, boost profile visibility, ai linkedin review, attract hiring managers',
        ]);
    }

    /**
     * AJAX endpoint to analyze LinkedIn profile details
     */
    public function analyzeLinkedin(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        if (!$this->validateCsrf()) {
            return;
        }
        $userId = Session::userId() ?: (int)Session::get('user_id');
        if (!RateLimiter::checkAi('linkedin_analyze', $userId, 10, 60)) {
            $this->json(['error' => 'Too many requests. Please wait a minute.'], 429);
            return;
        }
        $rawText = (string)$this->input('profile_text', '');
        $profileText = cleanUtf8(substr(strip_tags(trim($rawText)), 0, 15000));
        
        if ($profileText === '') {
            $this->json(['error' => 'Please provide some profile text to analyze.'], 400);
            return;
        }

        try {
            $analysis = $this->getLinkedinAnalysis($profileText);
            $this->json($analysis);
        } catch (\Throwable $e) {
            error_log("ToolsController::analyzeLinkedin error: " . $e->getMessage());
            $this->json(['error' => 'Unable to analyze profile. Please check your text and try again.'], 500);
        }
    }

    /**
     * Execute LinkedIn assessment with rule heuristics or Gemini API
     */
    private function getLinkedinAnalysis(string $profileText): array {
        $wordCount = str_word_count($profileText);
        $score = 45; // Base score
        
        $hasActionVerbs = false;
        $actionVerbs = ['led', 'developed', 'managed', 'designed', 'optimized', 'increased', 'built', 'implemented', 'created', 'engineered'];
        $foundActionVerbs = [];
        foreach ($actionVerbs as $verb) {
            if (stripos($profileText, $verb) !== false) {
                $foundActionVerbs[] = $verb;
            }
        }
        if (count($foundActionVerbs) > 0) {
            $score += min(15, count($foundActionVerbs) * 3);
            $hasActionVerbs = true;
        }
        
        $buzzwords = ['passionate', 'ninja', 'guru', 'motivated', 'detail-oriented', 'hardworking', 'dynamic'];
        $foundBuzzwords = [];
        foreach ($buzzwords as $buzz) {
            if (stripos($profileText, $buzz) !== false) {
                $foundBuzzwords[] = $buzz;
            }
        }
        $score -= count($foundBuzzwords) * 4;
        
        $skills = ['php', 'javascript', 'python', 'java', 'sql', 'react', 'aws', 'docker', 'git', 'css', 'html', 'node'];
        $foundSkills = [];
        foreach ($skills as $skill) {
            if (stripos($profileText, $skill) !== false) {
                $foundSkills[] = ucfirst($skill);
            }
        }
        if (count($foundSkills) > 0) {
            $score += min(20, count($foundSkills) * 4);
        }
        
        if ($wordCount > 150) $score += 15;
        elseif ($wordCount > 50) $score += 8;
        
        $score = min(98, max(20, $score));

        $headlineRecs = [
            "Senior Software Engineer | Specialized in PHP, React & Cloud Solutions | Scaling Web Applications",
            "Full Stack Developer | Building High-Performance Solutions with Node.js & SQL",
            "Tech Lead & Architect | Passionate about Clean Code, Mentorship, and System Optimization"
        ];
        
        $summaryRec = "Innovative Software Engineer with over " . (count($foundActionVerbs) ?: '3') . " years of experience designing and optimizing scalable web systems. Proficient in " . (count($foundSkills) > 0 ? implode(', ', array_slice($foundSkills, 0, 4)) : 'PHP, JavaScript, and database design') . ". Proven track record of " . ($hasActionVerbs ? implode(' and ', array_slice($foundActionVerbs, 0, 2)) : 'developing and implementing') . " clean solutions to improve efficiency and application response times.";

        $recommendations = [];
        if ($wordCount < 100) {
            $recommendations[] = "Your profile description is too brief ($wordCount words). Expand your Summary to at least 150-200 words to show depth and keyword density.";
        }
        if (count($foundBuzzwords) > 0) {
            $recommendations[] = "Remove generic corporate buzzwords: \"" . implode(', ', $foundBuzzwords) . "\". Instead, replace them with concrete, quantifiable achievements.";
        }
        if (count($foundActionVerbs) < 2) {
            $recommendations[] = "Use strong action verbs (like 'Engineered', 'Architected', 'Pioneered') at the start of your bullet points instead of passive descriptions.";
        }
        if (count($foundSkills) < 3) {
            $recommendations[] = "Add more tech stack skill keywords to increase your search visibility for recruiter queries.";
        }

        // Gemini API integration
        $geminiKey = getSetting('gemini_api_key');
        if (empty($geminiKey) && defined('GEMINI_API_KEY')) {
            $geminiKey = GEMINI_API_KEY;
        }
        if (!empty($geminiKey)) {
            $systemInstruction = "You are a professional LinkedIn Profile Optimizer and Executive Resume Writer. Analyze the user's provided LinkedIn profile content. Output a JSON object containing:
- score: an integer between 10 and 100.
- headline_suggestions: an array of 3 optimized professional headlines.
- optimized_summary: a refined 2-paragraph profile summary utilizing standard action verbs.
- technical_skills: an array of detected/recommended tech skills.
- recommendations: an array of 3-5 specific, bulleted actionable optimization suggestions.
Format your response as pure JSON without any markdown code block wrap (e.g. no ```json).";

            $aiData = $this->callGeminiStructuredJson(
                $geminiKey,
                $systemInstruction,
                "Here is my profile content:\n\n" . (function_exists('sanitizePromptForAi') ? sanitizePromptForAi($profileText) : $profileText),
                0.2,
                800,
                'LinkedIn optimizer AI call failed'
            );
            if (is_array($aiData) && isset($aiData['score'])) {
                return [
                    'score' => min(100, max(10, (int)$aiData['score'])),
                    'headline_suggestions' => $aiData['headline_suggestions'] ?? $headlineRecs,
                    'optimized_summary' => $aiData['optimized_summary'] ?? $summaryRec,
                    'technical_skills' => $aiData['technical_skills'] ?? $foundSkills,
                    'recommendations' => $aiData['recommendations'] ?? $recommendations,
                    'is_ai' => true
                ];
            }
        }

        return [
            'score' => $score,
            'headline_suggestions' => $headlineRecs,
            'optimized_summary' => $summaryRec,
            'technical_skills' => $foundSkills ?: ['PHP', 'SQL', 'JavaScript', 'HTML/CSS'],
            'recommendations' => $recommendations ?: ["Great start! Refine your bullet points by adding metric percentages to show your business impact."],
            'is_ai' => false
        ];
    }

    public function mockInterview(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        $companies = (new Company())->getActiveDirectory();

        // Get seeker profile info for resume-aware feature
        $userId = Session::userId();
        $resumeKey = '';
        if ($userId) {
            $profile = (new Profile())->findByUserId((int)$userId);
            if ($profile) {
                $resumeKey = $profile['profile_summary'] ?? '';
            }
        }

        $this->view('pages.tools.mock-interview', [
            'pageTitle'       => 'AI Mock Interview Practice Tool',
            'metaDescription' => 'Practice job interviews with role-specific AI questions, optional voice dictation, and readiness feedback.',
            'metaKeywords'    => 'ai mock interview, practice job interview online, technical interview simulation, role specific interview prep, voice mock interview AI, behavioral interview practice',
            'companies'       => $companies,
            'resumeKey'       => $resumeKey,
            'session'         => $_SESSION['mock_interview'] ?? null
        ]);
    }

    public function startMockInterview(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        if (!$this->validateCsrf()) {
            return;
        }
        $action = $this->input('action', '');
        
        if ($action === 'start') {
            $userId = Session::userId() ?: (int)Session::get('user_id');
            if (!RateLimiter::checkAi('mock_interview_start', $userId, 10, 60)) {
                $this->json(['error' => 'Too many requests. Please wait a minute.'], 429);
                return;
            }
            $role = cleanUtf8(substr(strip_tags(trim((string)$this->input('role', ''))), 0, 100));
            if ($role === '' || mb_strlen($role) < 2) {
                $this->json(['success' => false, 'error' => 'Please enter a target job role (at least 2 characters).'], 400);
                return;
            }
            $companyId = (int)$this->input('company_id', 0);
            $type = in_array($this->input('type', 'technical'), ['technical', 'behavioral', 'hr', 'aptitude', 'mixed'], true) ? $this->input('type', 'technical') : 'technical';
            
            $companyName = '';
            if ($companyId > 0) {
                $compRow = (new Company())->find($companyId);
                $companyName = (string)($compRow['name'] ?? '');
            }

            // Load questions via InterviewService (fallback built below if sparse)
            $questions = (new InterviewService())->getMockInterviewQuestions($companyId, $type, 5);

            if (count($questions) < 3) {
                $fallback = $this->getFallbackQuestions($role, $type);
                foreach ($fallback as $fQ) {
                    if (count($questions) >= 5) break;
                    $questions[] = $fQ;
                }
            }

            // Shuffle questions to make it dynamic
            shuffle($questions);
            // Limit to 3 questions
            $questions = array_slice($questions, 0, 3);

            $_SESSION['mock_interview'] = [
                'role' => $role,
                'company' => $companyName,
                'type' => $type,
                'questions' => $questions,
                'answers' => array_fill(0, count($questions), ''),
                'reviews' => array_fill(0, count($questions), null),
                'current_index' => 0,
                'start_time' => time(),
                'status' => 'active'
            ];

            $this->json([
                'success' => true,
                'role' => $role,
                'company' => $companyName,
                'total_questions' => count($questions),
                'first_question' => $questions[0]['question']
            ]);
            return;
        }

        if ($action === 'submit_answer') {
            $userId = Session::userId() ?: (int)Session::get('user_id');
            if (!RateLimiter::checkAi('mock_interview_submit', $userId, 10, 60)) {
                $this->json(['error' => 'Too many requests. Please wait a minute.'], 429);
                return;
            }
            if (!isset($_SESSION['mock_interview'])) {
                $this->json(['error' => 'No active interview session.'], 400);
                return;
            }

            $session = &$_SESSION['mock_interview'];
            $currentIndex = (int)$session['current_index'];
            $answer = cleanUtf8(substr(strip_tags(trim($this->input('answer', ''))), 0, 10000));

            if (empty($answer)) {
                $this->json(['error' => 'Please provide an answer.'], 400);
                return;
            }

            $question = $session['questions'][$currentIndex]['question'];
            $evaluation = $this->evaluateAnswer($question, $answer, $session['role'], $session['company']);
            
            $session['answers'][$currentIndex] = $answer;
            $session['reviews'][$currentIndex] = $evaluation;

            $this->json([
                'success' => true,
                'evaluation' => $evaluation,
                'is_last' => ($currentIndex >= count($session['questions']) - 1)
            ]);
            return;
        }

        if ($action === 'next') {
            if (!isset($_SESSION['mock_interview'])) {
                $this->json(['error' => 'No active interview session.'], 400);
                return;
            }

            $session = &$_SESSION['mock_interview'];
            $currentIndex = (int)$session['current_index'];

            if ($currentIndex < count($session['questions']) - 1) {
                $session['current_index']++;
                $nextIndex = $session['current_index'];
                $this->json([
                    'success' => true,
                    'current_index' => $nextIndex,
                    'question' => $session['questions'][$nextIndex]['question']
                ]);
            } else {
                $this->json(['error' => 'Already at last question.'], 400);
            }
            return;
        }

        if ($action === 'finish') {
            if (!isset($_SESSION['mock_interview'])) {
                $this->json(['error' => 'No active interview session.'], 400);
                return;
            }

            $session = &$_SESSION['mock_interview'];
            $totalScore = 0;
            $gradedCount = 0;
            $redFlags = [];
            $strengths = [];

            foreach ($session['reviews'] as $rev) {
                if ($rev !== null) {
                    $totalScore += $rev['score'] ?? 0;
                    $gradedCount++;
                    if (!empty($rev['red_flags'])) {
                        $redFlags = array_merge($redFlags, $rev['red_flags']);
                    }
                    if (!empty($rev['strengths'])) {
                        $strengths = array_merge($strengths, $rev['strengths']);
                    }
                }
            }

            $overallScore = $gradedCount > 0 ? round($totalScore / $gradedCount) : 0;
            $redFlags = array_slice(array_unique($redFlags), 0, 3);
            $strengths = array_slice(array_unique($strengths), 0, 3);

            $session['overall_score'] = $overallScore;
            $session['red_flags'] = $redFlags;
            $session['strengths'] = $strengths;
            $session['status'] = 'finished';

            $this->json([
                'success' => true,
                'overall_score' => $overallScore,
                'red_flags' => $redFlags ?: ['None detected! Great structural alignment.'],
                'strengths' => $strengths ?: ['Confident tone and good technical vocabulary.'],
                'role' => $session['role'],
                'company' => $session['company'],
                'questions' => $session['questions'],
                'answers' => $session['answers'],
                'reviews' => $session['reviews']
            ]);
            return;
        }

        if ($action === 'reset') {
            unset($_SESSION['mock_interview']);
            $this->json(['success' => true, 'message' => 'Mock interview session reset successfully.']);
            return;
        }

        $this->json(['error' => 'Invalid action.'], 400);
    }

    private function getFallbackQuestions(string $role, string $type): array {
        $questions = [];
        if ($type === 'technical' || $type === 'mixed') {
            if (stripos($role, 'engineer') !== false || stripos($role, 'developer') !== false || stripos($role, 'tech') !== false) {
                $questions[] = ['question' => 'Explain the architectural differences between SQL and NoSQL databases, and when you would choose one over the other.', 'hint' => 'Talk about ACID properties, scalability (vertical vs horizontal), and structured vs unstructured data.', 'type' => 'technical'];
                $questions[] = ['question' => 'How do you handle error logging and exception handling in production-grade backend applications?', 'hint' => 'Mention centralized logging (ELK, CloudWatch), HTTP response status codes, try-catch scopes, and user-friendly error messages.', 'type' => 'technical'];
                $questions[] = ['question' => 'What is the role of caching in high-throughput systems? How do you maintain cache consistency?', 'hint' => 'Discuss tools like Redis, Cache-aside pattern, Cache expiration policies, and cache invalidation strategies.', 'type' => 'technical'];
            } elseif (stripos($role, 'analyst') !== false || stripos($role, 'data') !== false) {
                $questions[] = ['question' => 'What is your procedure for cleaning up a raw dataset containing missing, corrupt, or outlier values?', 'hint' => 'Mention mean/median imputation, removal of outliers via IQR, and data profiling techniques in Python/SQL.', 'type' => 'technical'];
                $questions[] = ['question' => 'Explain the difference between a Dimension table and a Fact table in data warehousing.', 'hint' => 'Fact tables contain quantitative metrics/keys; Dimension tables store attributes/context.', 'type' => 'technical'];
            } else {
                $questions[] = ['question' => 'Describe the design cycle/process you follow from requirement scoping to final launch.', 'hint' => 'Scoping, design, implementation, testing, deployment, and feedback loops.', 'type' => 'technical'];
            }
        }
        
        if ($type === 'behavioral' || $type === 'mixed') {
            $questions[] = ['question' => 'Tell me about a time you had a serious conflict/disagreement with a peer or manager. How did you resolve it?', 'hint' => 'Use STAR method. Focus on communication, empathy, and professional compromise.', 'type' => 'behavioral'];
            $questions[] = ['question' => 'Describe a project milestone you failed to deliver on time. What did you learn and how did you communicate it?', 'hint' => 'Show ownership of mistakes, proactive management of client/manager expectations, and post-mortem improvements.', 'type' => 'behavioral'];
        }
        
        if ($type === 'hr' || $type === 'mixed') {
            $questions[] = ['question' => 'Why do you want to work with our organization, and what makes you stand out from other candidates?', 'hint' => 'Demonstrate research on company vision/culture and link your specific accomplishments directly.', 'type' => 'hr'];
            $questions[] = ['question' => 'Where do you see your career heading in the next 3 to 5 years, and how does this role fit that journey?', 'hint' => 'Show eagerness for growth, interest in taking tech lead or management ownership, and skill deepening.', 'type' => 'hr'];
        }

        if ($type === 'aptitude' || $type === 'mixed') {
            $questions[] = ['question' => 'A team productivity rate drops by 20% after moving remote. How would you diagnose and solve this problem?', 'hint' => 'Propose data gathering (surveys, tool analytics), identifying bottlenecks, and introducing clear asynchronous channels.', 'type' => 'aptitude'];
        }

        return $questions;
    }

    private function evaluateAnswer(string $question, string $answer, string $role, string $company): array {
        $wordCount = str_word_count($answer);
        
        // Base scoring heuristics
        $score = 40;
        if ($wordCount > 100) $score += 25;
        elseif ($wordCount > 50) $score += 15;
        elseif ($wordCount > 20) $score += 8;
        
        // Action verbs matching
        $actionVerbs = ['implemented', 'optimized', 'led', 'designed', 'developed', 'architected', 'resolved', 'scalable', 'metrics', 'efficiency'];
        $foundVerbs = [];
        foreach ($actionVerbs as $verb) {
            if (stripos($answer, $verb) !== false) {
                $foundVerbs[] = $verb;
            }
        }
        $score += min(15, count($foundVerbs) * 3);

        // Technical keyword match indicators
        $techKeywords = ['database', 'cache', 'redis', 'api', 'server', 'testing', 'agile', 'sprint', 'data', 'analytics', 'index', 'query', 'scale'];
        $foundTech = [];
        foreach ($techKeywords as $tech) {
            if (stripos($answer, $tech) !== false) {
                $foundTech[] = $tech;
            }
        }
        $score += min(15, count($foundTech) * 3);

        // Structure check
        $hasStructure = false;
        if (preg_match('/(firstly|secondly|finally|specifically|for example|for instance|because|since)/i', $answer)) {
            $score += 5;
            $hasStructure = true;
        }

        $score = min(98, max(25, $score));

        // Strengths compilation
        $strengths = [];
        if ($wordCount > 60) {
            $strengths[] = "Excellent response depth with a word count of $wordCount words.";
        } else {
            $strengths[] = "Clear and concise explanation format.";
        }
        if (count($foundVerbs) > 0) {
            $strengths[] = "Personal accountability shown using verbs: " . implode(', ', array_slice($foundVerbs, 0, 2)) . ".";
        } else {
            $strengths[] = "Directly addresses the main query topic.";
        }

        // Improvements compilation
        $improvements = [];
        if ($wordCount < 40) {
            $improvements[] = "Expand your response details to at least 70-100 words to demonstrate comprehensive competency.";
        }
        if (count($foundVerbs) < 2) {
            $improvements[] = "Incorporate stronger action verbs to emphasize your active execution role (e.g. 'I architected', 'I optimized').";
        }
        if (count($foundTech) < 2) {
            $improvements[] = "Use specific technological keywords or methodology references (e.g. indices, normalization, API caching).";
        }
        if (!$hasStructure) {
            $improvements[] = "Improve structural flow using ordering connectors like 'First', 'Second', or 'For example'.";
        }

        // Red Flags compilation
        $redFlags = [];
        if ($wordCount < 15) {
            $redFlags[] = "Exceedingly brief answer might suggest a lack of hands-on experience.";
        }
        if (preg_match('/(i guess|maybe|i think|sort of|dunno|not sure)/i', $answer)) {
            $redFlags[] = "Tentative phrases ('maybe', 'i think') reduce overall authority and confidence.";
        }

        // Gemini API dynamic check
        $geminiKey = getSetting('gemini_api_key');
        if (empty($geminiKey) && defined('GEMINI_API_KEY')) {
            $geminiKey = GEMINI_API_KEY;
        }
        if (!empty($geminiKey)) {
            $systemInstruction = "You are an expert technical recruiter and senior tech interviewer.
Evaluate the user's answer to the given interview question.
Target Role: $role
Target Company: $company
Evaluate answer criteria (correctness, structure, delivery, technical depth).
Output a pure JSON object containing:
- score: integer between 10 and 100.
- strengths: array of 2 bullet strings.
- improvements: array of 2 bullet strings.
- red_flags: array of 0-2 bullet strings.
Format your response as pure JSON without any markdown code block wrapping (e.g. no ```json).";

            $sanitizedQ = function_exists('sanitizePromptForAi') ? sanitizePromptForAi($question) : $question;
            $sanitizedA = function_exists('sanitizePromptForAi') ? sanitizePromptForAi($answer) : $answer;
            $aiData = $this->callGeminiStructuredJson(
                $geminiKey,
                $systemInstruction,
                "Question: $sanitizedQ\nUser's Answer: $sanitizedA",
                0.3,
                600,
                'Mock interview evaluator AI call failed'
            );
            if (is_array($aiData) && isset($aiData['score'])) {
                return [
                    'score' => (int)$aiData['score'],
                    'strengths' => $aiData['strengths'] ?? $strengths,
                    'improvements' => $aiData['improvements'] ?? $improvements,
                    'red_flags' => $aiData['red_flags'] ?? $redFlags,
                    'is_ai' => true
                ];
            }
        }

        return [
            'score' => $score,
            'strengths' => array_slice($strengths, 0, 2),
            'improvements' => array_slice($improvements, 0, 2),
            'red_flags' => array_slice($redFlags, 0, 2),
            'is_ai' => false
        ];
    }

    /**
     * POST /tools/resume-checker/analyze
     * Server-side ATS analysis endpoint. Accepts file upload or raw text.
     */
    public function analyzeResume(): void {
        if (!$this->requireModuleEnabled('module_tools_enabled', 'Career Tools')) return;
        if (!$this->validateCsrf()) {
            return;
        }
        $userId = Session::userId() ?: (int)Session::get('user_id');
        if (!RateLimiter::checkAi('resume_analyze', $userId, 10, 60)) {
            $this->json(['error' => 'Too many requests. Please wait a minute.'], 429);
            return;
        }
        $jobDesc = cleanUtf8(substr(trim((string)$this->input('job_desc', '')), 0, 10000));
        $resumeText = cleanUtf8(substr(trim((string)$this->input('resume_text', '')), 0, 50000));
        
        // Extract text from uploaded file if available
        $file = $_FILES['resume_file'] ?? null;
        if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                    $this->json(['error' => 'Resume file exceeds maximum allowed upload size.'], 400);
                    return;
                }
                $this->json(['error' => 'File upload error occurred. Please try again.'], 400);
                return;
            }

            if (($file['size'] ?? 0) === 0) {
                $this->json(['error' => 'Uploaded resume file is empty (0 bytes).'], 400);
                return;
            }

            $maxSize = function_exists('getMaxResumeBytes') ? getMaxResumeBytes() : (defined('MAX_RESUME_SIZE') ? MAX_RESUME_SIZE : (5 * 1024 * 1024));
            if (($file['size'] ?? 0) > $maxSize) {
                $maxMb = round($maxSize / (1024 * 1024), 1);
                $this->json(['error' => "Resume file exceeds maximum allowed size of {$maxMb}MB."], 400);
                return;
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExts = ['pdf', 'docx', 'txt'];
            if (function_exists('getAllowedUploadExtensions') && in_array($ext, ['pdf', 'docx'], true) && !in_array($ext, getAllowedUploadExtensions(), true)) {
                $this->json(['error' => 'File format .' . $ext . ' is disabled by upload policy.'], 400);
                return;
            }
            if (!in_array($ext, $allowedExts, true)) {
                $this->json(['error' => 'Unsupported file format. Only PDF, DOCX, and TXT files are accepted.'], 400);
                return;
            }

            $tmpName = $file['tmp_name'];
            if (!is_uploaded_file($tmpName) && !file_exists($tmpName)) {
                $this->json(['error' => 'Invalid file upload.'], 400);
                return;
            }

            // Verify MIME signature to block disguised executables or malicious files
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $tmpName);
            finfo_close($finfo);

            // A04-BUG-08: Disallow application/octet-stream for PDF and verify magic bytes & script tags
            $allowedMimes = [
                'pdf' => ['application/pdf', 'application/x-pdf'],
                'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
                'txt' => ['text/plain', 'text/x-c', 'text/x-c++']
            ];
            if (!in_array($mimeType, $allowedMimes[$ext], true)) {
                $this->json(['error' => 'Invalid file content signature. File appears corrupted or unsupported.'], 400);
                return;
            }
            if (class_exists('FileManager') || file_exists(ROOT_PATH . '/app/Services/FileManager.php')) {
                require_once ROOT_PATH . '/app/Services/FileManager.php';
                if (FileManager::containsScriptExecutionTags($tmpName) || !FileManager::verifyMagicBytes($tmpName, (string)$mimeType, $ext)) {
                    $this->json(['error' => 'Security rejection: File signature or content failed validation.'], 400);
                    return;
                }
            }

            try {
                if ($ext === 'pdf') {
                    $extracted = pdf_to_text($tmpName);
                    if (!empty($extracted)) {
                        $resumeText = cleanUtf8(substr($extracted, 0, 50000));
                    }
                } elseif ($ext === 'docx') {
                    $extracted = docx_to_text($tmpName);
                    if (!empty($extracted)) {
                        $resumeText = cleanUtf8(substr($extracted, 0, 50000));
                    }
                } elseif ($ext === 'txt') {
                    $extracted = nhReadFile($tmpName);
                    if (!empty($extracted)) {
                        $resumeText = cleanUtf8(substr($extracted, 0, 50000));
                    }
                }
            } catch (\Throwable $e) {
                error_log("ToolsController::analyzeResume extraction error: " . $e->getMessage());
                $this->json(['error' => 'Could not parse document. The file may be password-protected or corrupted.'], 400);
                return;
            }
        }
        
        if (empty($resumeText)) {
            $this->json(['error' => 'Please provide your resume text or upload a supported file (PDF, DOCX, TXT).'], 400);
            return;
        }
        
        if (empty($jobDesc)) {
            $this->json(['error' => 'Please provide the target job description to match against.'], 400);
            return;
        }
        
        $analysis = $this->performAtsAnalysis($resumeText, $jobDesc);
        $this->json($analysis);
    }

    /**
     * High-quality multi-factor ATS analyzer (Gemini with heuristic fallback)
     */
    private function performAtsAnalysis(string $resumeText, string $jobDesc): array {
        $resumeLower = strtolower($resumeText);
        $jdLower = strtolower($jobDesc);
        
        $stopWordsArr = ['the','a','an','is','are','was','were','be','been','being','have','has','had','do','does','did','will','would','shall','should','may','might','must','can','could','and','but','or','nor','not','so','yet','both','either','neither','each','every','all','any','few','more','most','other','some','such','no','only','own','same','than','too','very','just','because','as','until','while','of','at','by','for','with','about','against','between','through','during','before','after','above','below','to','from','up','down','in','out','on','off','over','under','again','further','then','once','here','there','when','where','why','how','what','which','who','whom','this','that','these','those','i','me','my','myself','we','our','ours','you','your','he','him','his','she','her','it','its','they','them','their','with','about','for','to','from','in','on','at','by','an','or','of','and'];
        
        preg_match_all('/\b[a-z]{3,}\b/', $jdLower, $words);
        $keywordMap = [];
        if (!empty($words[0])) {
            foreach ($words[0] as $w) {
                if (!in_array($w, $stopWordsArr)) {
                    $keywordMap[$w] = ($keywordMap[$w] ?? 0) + 1;
                }
            }
        }
        arsort($keywordMap);
        $topKeywords = array_slice($keywordMap, 0, 30, true);
        
        $matchedKeywords = [];
        $missingKeywords = [];
        foreach ($topKeywords as $word => $count) {
            $occurrences = substr_count($resumeLower, $word);
            if ($occurrences > 0) {
                $matchedKeywords[] = ['word' => $word, 'count' => $occurrences];
            } else {
                $missingKeywords[] = ['word' => $word, 'count' => 0];
            }
        }
        
        // Heuristic Scores
        // 1. Searchability (max 20)
        $hasEmail = preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $resumeText) ? 6 : 0;
        $hasPhone = preg_match('/(?:\+?\d{1,3}[- ]?)?\(?\d{3}\)?[- ]?\d{3}[- ]?\d{4}/', $resumeText) ? 6 : 0;
        $hasLinkedIn = str_contains($resumeLower, 'linkedin.com') ? 4 : 0;
        $hasHeaders = (str_contains($resumeLower, 'experience') || str_contains($resumeLower, 'education') || str_contains($resumeLower, 'skills')) ? 4 : 0;
        $searchabilityScore = $hasEmail + $hasPhone + $hasLinkedIn + $hasHeaders;
        
        // 2. Hard Skills (max 30)
        $totalKeywords = count($topKeywords);
        $foundCount = count($matchedKeywords);
        $hardSkillsScore = $totalKeywords > 0 ? round(($foundCount / $totalKeywords) * 30) : 20;
        
        // 3. Soft Skills (max 10)
        $softSkillsList = ['collaborate', 'communication', 'leadership', 'teamwork', 'solve', 'problem', 'critical', 'creativity', 'adaptability', 'management'];
        $foundSoft = 0;
        foreach ($softSkillsList as $soft) {
            if (str_contains($resumeLower, $soft)) {
                $foundSoft++;
            }
        }
        $softSkillsScore = min(10, $foundSoft * 1.5);
        
        // 4. Measurable Results (max 10)
        $metricsCount = preg_match_all('/\b\d+(?:\s*%|\s*Lakh|\s*LPA|\s*Cr|\s*users|\s*percent|\s*projects|\s*team|\s*dollars|\s*usd)?\b/i', $resumeText);
        $measurableScore = min(10, round($metricsCount * 1.5));
        
        // 5. Formatting (max 15)
        $wordCount = str_word_count($resumeLower);
        $formattingScore = 15;
        if ($wordCount < 150 || $wordCount > 1500) {
            $formattingScore -= 5;
        }
        if (preg_match('/[★●■▪]{3,}/', $resumeText)) {
            $formattingScore -= 3;
        }
        if (str_contains($resumeLower, 'table') || str_contains($resumeLower, 'column')) {
            $formattingScore -= 2;
        }
        $formattingScore = max(5, $formattingScore);
        
        // 6. Recruiter Tips (max 15)
        $tipsScore = 15;
        $buzzwords = ['guru', 'ninja', 'synergy', 'detail-oriented', 'motivated', 'hardworking'];
        foreach ($buzzwords as $buzz) {
            if (str_contains($resumeLower, $buzz)) {
                $tipsScore -= 2;
            }
        }
        $tipsScore = max(5, $tipsScore);
        
        $finalScore = $searchabilityScore + $hardSkillsScore + $softSkillsScore + $measurableScore + $formattingScore + $tipsScore;
        $finalScore = min(100, max(10, $finalScore));
        
        // Default recommendations
        $recs = [];
        if ($searchabilityScore < 20) {
            if (!$hasEmail) $recs[] = ['section' => 'searchability', 'tip' => 'Add a professional email address to the header.'];
            if (!$hasPhone) $recs[] = ['section' => 'searchability', 'tip' => 'Add your telephone/mobile number for recruiter contact.'];
            if (!$hasLinkedIn) $recs[] = ['section' => 'searchability', 'tip' => 'Include your LinkedIn profile link to improve online presence.'];
        }
        if ($hardSkillsScore < 20 && !empty($missingKeywords)) {
            $missingNames = array_slice(array_column($missingKeywords, 'word'), 0, 3);
            $recs[] = ['section' => 'hard_skills', 'tip' => 'Integrate missing job-specific keywords: ' . implode(', ', $missingNames) . '.'];
        }
        if ($softSkillsScore < 8) {
            $recs[] = ['section' => 'soft_skills', 'tip' => 'Add key action terms like "Collaborated", "Led", or "Solved" to describe your contributions.'];
        }
        if ($measurableScore < 7) {
            $recs[] = ['section' => 'measurable_results', 'tip' => 'Quantify your impact (e.g., "Reduced page load time by 40%", "Managed a team of 4").'];
        }
        if ($formattingScore < 13) {
            $recs[] = ['section' => 'formatting', 'tip' => 'Ensure a clean layout without non-standard symbols or double-column layouts that confuse ATS.'];
        }
        if ($tipsScore < 13) {
            $recs[] = ['section' => 'recruiter_tips', 'tip' => 'Remove generic buzzwords like "ninja" or "guru" and replace with concrete achievements.'];
        }
        
        $heuristicResult = [
            'score' => (int)$finalScore,
            'is_ai' => false,
            'breakdown' => [
                'searchability' => [
                    'score' => (int)$searchabilityScore,
                    'max' => 20,
                    'status' => $searchabilityScore >= 16 ? 'Excellent' : ($searchabilityScore >= 12 ? 'Good' : 'Needs Review'),
                    'details' => 'Evaluates contact info, email, phone, and standard section headers.'
                ],
                'hard_skills' => [
                    'score' => (int)$hardSkillsScore,
                    'max' => 30,
                    'status' => $hardSkillsScore >= 22 ? 'Excellent' : ($hardSkillsScore >= 15 ? 'Good' : 'Needs Review'),
                    'details' => 'Measures keyword match density against the target job description.'
                ],
                'soft_skills' => [
                    'score' => (int)$softSkillsScore,
                    'max' => 10,
                    'status' => $softSkillsScore >= 8 ? 'Excellent' : ($softSkillsScore >= 5 ? 'Good' : 'Needs Review'),
                    'details' => 'Looks for action verbs and key interpersonal descriptors.'
                ],
                'measurable_results' => [
                    'score' => (int)$measurableScore,
                    'max' => 10,
                    'status' => $measurableScore >= 8 ? 'Excellent' : ($measurableScore >= 5 ? 'Good' : 'Needs Review'),
                    'details' => 'Checks for metrics, numbers, percentages, and business impact.'
                ],
                'formatting' => [
                    'score' => (int)$formattingScore,
                    'max' => 15,
                    'status' => $formattingScore >= 12 ? 'Excellent' : ($formattingScore >= 9 ? 'Good' : 'Needs Review'),
                    'details' => 'Analyzes length, clean characters, and ATS-friendly design.'
                ],
                'recruiter_tips' => [
                    'score' => (int)$tipsScore,
                    'max' => 15,
                    'status' => $tipsScore >= 12 ? 'Excellent' : ($tipsScore >= 9 ? 'Good' : 'Needs Review'),
                    'details' => 'Flags wordy summaries, generic buzzwords, and redundant sections.'
                ]
            ],
            'keywords' => [
                'matched' => $matchedKeywords,
                'missing' => $missingKeywords
            ],
            'recommendations' => $recs
        ];
        
        // Gemini API dynamic check
        $geminiKey = getSetting('gemini_api_key');
        if (empty($geminiKey) && defined('GEMINI_API_KEY')) {
            $geminiKey = GEMINI_API_KEY;
        }
        if (!empty($geminiKey)) {
            $systemInstruction = "You are a professional ATS resume scanner (Jobscan/Naukri style).
Analyze the provided resume text against the target job description.
You must output a JSON object containing:
- score: overall integer score (0-100) based on weighted average of sections.
- breakdown: object with keys: searchability, hard_skills, soft_skills, measurable_results, formatting, recruiter_tips. Each must have: score (integer), max (integer), status (string), details (string).
  Weights are: searchability max 20, hard_skills max 30, soft_skills max 10, measurable_results max 10, formatting max 15, recruiter_tips max 15.
- keywords: object with: matched (array of objects with 'word' and 'count'), missing (array of objects with 'word' and 'count'). Limit each list to max 15 key terms.
- recommendations: array of objects, each with 'section' (string) and 'tip' (string) outlining actionable improvements.
Format your response as pure JSON without any markdown code block wrapping (no ```json).";

            $sanitizedResume = function_exists('sanitizePromptForAi') ? sanitizePromptForAi($resumeText) : $resumeText;
            $sanitizedJobDesc = function_exists('sanitizePromptForAi') ? sanitizePromptForAi($jobDesc) : $jobDesc;
            $aiData = $this->callGeminiStructuredJson(
                $geminiKey,
                $systemInstruction,
                "Resume Text:\n$sanitizedResume\n\nJob Description:\n$sanitizedJobDesc",
                0.2,
                1200,
                'Resume checker AI call failed',
                8
            );
            if (is_array($aiData) && isset($aiData['score'])) {
                $aiData['is_ai'] = true;
                return $aiData;
            }
        }
        
        return $heuristicResult;
    }

    /**
     * Execute a structured JSON Gemini 1.5 Flash request cleanly without duplicating HTTP boilerplate.
     *
     * @return array<string, mixed>|null
     */
    private function callGeminiStructuredJson(
        string $geminiKey,
        string $systemInstruction,
        string $userContent,
        float $temperature,
        int $maxOutputTokens,
        string $logContext,
        int $timeout = 5
    ): ?array {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent';
        $data = [
            'contents' => [
                ['parts' => [['text' => $userContent]]]
            ],
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]]
            ],
            'generationConfig' => [
                'temperature'      => $temperature,
                'maxOutputTokens'  => $maxOutputTokens,
                'responseMimeType' => 'application/json',
            ],
        ];
        $options = [
            'http' => [
                'header'        => "Content-Type: application/json\r\n" . 'x-goog-api-key: ' . $geminiKey . "\r\n",
                'method'        => 'POST',
                'content'       => json_encode($data),
                'ignore_errors' => true,
                'timeout'       => $timeout,
            ],
        ];

        try {
            $context = stream_context_create($options);
            $httpErr = null;
            $response = nhStreamCall(static fn () => file_get_contents($url, false, $context), $httpErr);
            if ($response === false && $httpErr !== null) {
                error_log("ToolsController: {$logContext} HTTP fetch error: {$httpErr}");
            }
            if ($response !== false) {
                $resData = json_decode($response, true);
                if (isset($resData['candidates'][0]['content']['parts'][0]['text'])) {
                    $reply = trim($resData['candidates'][0]['content']['parts'][0]['text']);
                    $aiData = json_decode($reply, true);
                    return is_array($aiData) ? $aiData : null;
                }
            }
        } catch (\Throwable $e) {
            error_log("ToolsController: {$logContext}: " . $e->getMessage());
        }
        return null;
    }
}
