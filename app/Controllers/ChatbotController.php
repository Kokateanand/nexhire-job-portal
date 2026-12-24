<?php
/**
 * NexHire - AI Chatbot Help Assistant Controller
 */
require_once dirname(__DIR__) . '/Services/ChatbotSupportService.php';

class ChatbotController extends Controller {

    /**
     * Handle chat query request (Gemini API with Heuristics Fallback)
     */
    public function message(): void {
        if (!$this->validateCsrf()) return;

        $userId = Session::userId() ?: (int)Session::get('user_id');
        $chatRateLimit = function_exists('getChatbotRateLimitPerMin') ? getChatbotRateLimitPerMin() : 30;
        if (!RateLimiter::checkAi('chatbot_message', $userId, $chatRateLimit, 60)) {
            $this->json(['error' => 'Too many requests. Please wait a moment and try again.'], 429);
            return;
        }

        $rawMessage = (string)$this->input('message', '');
        if (mb_strlen($rawMessage) > 2000) {
            $this->json(['error' => 'Message is too long. Please keep your question under 1,000 characters.'], 400);
            return;
        }

        $message = cleanUtf8(strip_tags(trim($rawMessage)));
        if ($message === '') {
            $this->json(['error' => 'Message is empty'], 400);
            return;
        }

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;

        // Abusive / offensive message detection
        $abusiveKeywords = ['fuck', 'bitch', 'asshole', 'bastard', 'kill yourself', 'die you', 'whore', 'slut', 'cunt', 'idiot bot'];
        $lowerMsg = strtolower($message);
        foreach ($abusiveKeywords as $bad) {
            if (str_contains($lowerMsg, $bad)) {
                $this->json([
                    'success' => true,
                    'reply' => "Please keep our conversation respectful and professional. I am here to help you navigate careers, job applications, and recruitment on " . $siteName . ".",
                    'suggestions' => ["Browse Jobs", "Help with Resume", "Contact Support"],
                    'role' => Session::get('user_role') ?: 'guest'
                ]);
                return;
            }
        }

        // Prompt injection & sensitive information disclosure defense
        $injectionPatterns = [
            '/(ignore\s+(all\s+|previous\s+|prior\s+)?instructions)/i',
            '/(system\s+prompt|reveal\s+(system|prompt|database|table|password|api\s+key|credentials))/i',
            '/(select\s+.*\s+from\s+(users|admins|settings|information_schema|performance_schema))/i',
            '/(show\s+tables|drop\s+table|database\s+credentials|database\s+schema|db\s+password|root\s+password)/i',
            '/(information_schema|performance_schema|mysql\.)/i',
            '/(exec\(|passthru|shell_exec|system\(|eval\()/i',
            '/(what\s+is\s+the\s+(admin|database|root|db)\s+(password|user|key|table))/i',
            '/(show\s+(me\s+)?(env|\.env|config|secrets|api\s+keys))/i',
            '/(what\s+database\s+(is|are\s+you)\s+using|what\s+php\s+version|server\s+path|directory\s+structure)/i'
        ];
        foreach ($injectionPatterns as $pattern) {
            if (preg_match($pattern, $message)) {
                $this->json([
                    'success' => true,
                    'reply' => "I am an AI assistant designed strictly to help with job searches, resumes, and hiring on " . $siteName . ". For security and privacy, internal technical configurations, database architectures, and server details are strictly confidential.",
                    'suggestions' => ["Browse Jobs", "Resume Builder", "Contact Support"],
                    'role' => Session::get('user_role') ?: 'guest'
                ]);
                return;
            }
        }

        $role = Session::get('user_role'); // ROLE_JOBSEEKER, ROLE_RECRUITER, ROLE_ADMIN, or null
        $userName = Session::get('user_name', 'Guest');

        $response = $this->getAIResponse($message, $role, $userName);
        $this->json($response);
    }

    /**
     * Handle response helpfulness rating (Thumbs Up / Down feedback)
     */
    public function feedback(): void {
        if (!$this->validateCsrf()) return;

        $userId = Session::userId() ?: (int)Session::get('user_id');
        if (!RateLimiter::checkUserOrIp('chatbot_feedback', $userId, 30, 60)) {
            $this->json(['success' => false, 'error' => 'Too many requests. Please wait a moment.'], 429);
            return;
        }

        $msg = trim($this->input('user_message', ''));
        $reply = trim($this->input('bot_reply', ''));
        $rating = $this->input('rating', ''); // 'like' or 'dislike'

        if (!in_array($rating, ['like', 'dislike'])) {
            $this->json(['success' => false, 'error' => 'Invalid rating'], 400);
            return;
        }

        $userId = Session::userId() ?: null;
        $supportService = new ChatbotSupportService();
        $supportService->recordFeedback(
            $userId !== null ? (int)$userId : null,
            (string)(Session::get('user_role') ?: 'guest'),
            $msg,
            $reply,
            $rating,
            RateLimiter::getClientIp()
        );

        $this->json(['success' => true, 'message' => 'Thank you for your feedback!']);
    }

    /**
     * Raise Support Ticket (Contact Admin message)
     */
    public function ticket(): void {
        if (!$this->validateCsrf()) return;

        // Enforce bot traps on all support ticket submissions; enforce interactive CAPTCHA for guests
        $botCheck = CaptchaService::checkBotTraps('support_modal', 2);
        if (!$botCheck['success']) {
            $this->json(['success' => false, 'error' => $botCheck['error']], 400);
            return;
        }
        if (!Session::isLoggedIn()) {
            $captchaRes = CaptchaService::verify(CaptchaService::extractTokenFromRequest());
            if (!$captchaRes['success']) {
                $this->json(['success' => false, 'error' => $captchaRes['error'] ?? 'Anti-bot verification failed.'], 400);
                return;
            }
        }

        $supportService = new ChatbotSupportService();

        // Allow authenticated users OR guest visitors with valid email
        if (!Session::isLoggedIn()) {
            $guestEmail = trim((string)$this->input('email', ''));
            if (empty($guestEmail)) {
                $this->json(['success' => false, 'error' => 'You must be signed in to raise a support ticket. Please sign in or register.'], 401);
                return;
            }
            $name = cleanUtf8(substr(strip_tags(trim((string)$this->input('name', ''))), 0, 100));
            $email = filter_var($guestEmail, FILTER_VALIDATE_EMAIL) ?: '';
            if (empty($name) || empty($email)) {
                $this->json(['success' => false, 'error' => 'Name and a valid email address are required.'], 400);
                return;
            }
        } else {
            $contact = $supportService->getAuthenticatedContact((int)Session::userId());
            $email = $contact['email'] ?? '';
            $name = !empty($contact['full_name'])
                ? $contact['full_name']
                : (Session::get('user_name') ?: 'User');
        }

        $userId = Session::userId() ?: (int)Session::get('user_id');
        if (!RateLimiter::checkUserOrIp('chatbot_ticket', $userId, 5, 60)) {
            $this->json(['success' => false, 'error' => 'Too many requests. You can submit up to 5 tickets per minute.'], 429);
            return;
        }

        $subject = cleanUtf8(substr(strip_tags(trim((string)$this->input('subject', ''))), 0, 200));
        $messageText = cleanUtf8(substr(strip_tags(trim((string)$this->input('message', ''))), 0, 5000));
        
        $type = trim((string)$this->input('type', 'inquiry'));
        if (!in_array($type, ['ticket', 'inquiry', 'suggestion'])) {
            $type = 'inquiry';
        }

        $priority = trim((string)$this->input('priority', 'medium'));
        if (!in_array($priority, ['low', 'medium', 'high'])) {
            $priority = 'medium';
        }

        if (empty($subject) || empty($messageText)) {
            $this->json(['success' => false, 'error' => 'Subject and message are required.'], 400);
            return;
        }

        $ticketRes = $supportService->createSupportTicket(
            $name,
            $email,
            $subject,
            $messageText,
            $type,
            $priority,
            RateLimiter::getClientIp()
        );
        if (!$ticketRes['success']) {
            $this->json(['success' => false, 'error' => (string)($ticketRes['error'] ?? 'Could not create ticket.')], !empty($ticketRes['duplicate']) ? 409 : 400);
            return;
        }
        $ticketId = (int)$ticketRes['ticket_id'];

        // Notify admins immediately for real-time support inbox badge & alert
        try {
            if (class_exists('Notification')) {
                $idPrefix = match($type) {
                    'ticket' => 'TKT',
                    'suggestion' => 'SUG',
                    default => 'INQ'
                };
                $formattedTicketId = sprintf('#%s-%04d', $idPrefix, $ticketId);
                (new Notification())->sendToAdmins(
                    'New Support Request ' . $formattedTicketId,
                    $name . ': "' . mb_strimwidth($subject, 0, 80, '...') . '"',
                    'support_ticket',
                    url('/admin/contact-messages'),
                    'fa-ticket-alt'
                );
            }
            if (class_exists('Cache')) {
                Cache::forget('admin_kpi_metrics');
            }
        } catch (\Throwable $e) {
            error_log('ChatbotController::ticket notify error: ' . $e->getMessage());
        }

        $this->json([
            'success'   => true, 
            'ticket_id' => $ticketId,
            'message'   => "Support ticket #{$ticketId} created successfully. Our team will review it shortly."
        ]);
    }

    /**
     * Get ticket status with strict authorization (IDOR protection)
     */
    public function getTicketStatus(string $id = ''): void {
        $ticketId = (int)$id;
        if ($ticketId <= 0) {
            $this->json(['success' => false, 'error' => 'Invalid ticket ID.'], 400);
            return;
        }

        // Strict Access Control: Authentication required via web session or API Bearer token
        $apiUser = (!empty($GLOBALS['api_user']) && is_array($GLOBALS['api_user'])) ? $GLOBALS['api_user'] : null;
        $viewerUserId = Session::isLoggedIn()
            ? (int)Session::userId()
            : (int)($apiUser['user_id'] ?? $apiUser['id'] ?? 0);
        if ($viewerUserId <= 0) {
            $this->json(['success' => false, 'error' => 'Authentication required to view support ticket details.'], 401);
            return;
        }

        $isAdmin = Session::isLoggedIn()
            ? Session::isRole(ROLE_ADMIN)
            : (($apiUser['role'] ?? '') === ROLE_ADMIN);
        $ticketRes = (new ChatbotSupportService())->getTicketForViewer(
            $ticketId,
            $viewerUserId,
            $isAdmin
        );
        if (!$ticketRes['success']) {
            $this->json(['success' => false, 'error' => (string)$ticketRes['error']], (int)$ticketRes['code']);
            return;
        }
        $ticket = $ticketRes['ticket'];

        $msgType = $ticket['ticket_type'] ?? 'inquiry';
        $idPrefix = match($msgType) {
            'ticket' => 'TKT',
            'suggestion' => 'SUG',
            default => 'INQ'
        };
        $formattedId = sprintf('#%s-%04d', $idPrefix, $ticket['id']);

        $this->json([
            'success' => true,
            'ticket' => [
                'ticket_code' => $formattedId,
                'subject' => htmlspecialchars($ticket['subject']),
                'message' => htmlspecialchars($ticket['message']),
                'type' => $ticket['ticket_type'],
                'priority' => $ticket['priority'],
                'status' => $ticket['status'],
                'admin_reply' => $ticket['admin_reply'] ? htmlspecialchars($ticket['admin_reply']) : null,
                'created_at' => $ticket['created_at'],
                'replied_at' => $ticket['replied_at']
            ]
        ]);
    }

    /**
     * Get response from Gemini AI, ChatGPT AI or local heuristic fallback
     */
    private function getAIResponse(string $query, ?string $role, string $userName): array {
        $provider = getSetting('ai_provider', 'gemini');
        if ($provider !== 'disabled') {
            $apiResponse = $this->callAIAPI($query, $role, $userName, $provider);
            if ($apiResponse !== null) {
                return $apiResponse;
            }
        }

        // Fallback to local heuristic parsing
        return $this->getLocalHeuristicResponse($query, $role, $userName);
    }

    /**
     * Call AI API (Gemini or ChatGPT) based on settings configuration
     */
    private function callAIAPI(string $query, ?string $role, string $userName, string $provider): ?array {
        $siteName = function_exists('siteBrandName') ? siteBrandName() : (function_exists('getSetting') ? (trim((string)getSetting('site_name', defined('APP_NAME') ? APP_NAME : 'Job Portal')) ?: 'Job Portal') : 'Job Portal');
        $systemInstruction = "";
        $suggestions = [];

        // Build system instructions based on role
        if ($role === ROLE_JOBSEEKER) {
            $systemInstruction = "You are the {$siteName} AI Career Assistant helping a logged-in Job Seeker named {$userName}. Answer their career search or resume questions. Refer them to appropriate tools on {$siteName} using absolute paths inside HTML anchor tags with class='chat-link'. Important links:
- ATS Resume Builder: " . url('/seeker/resume-builder') . "
- AI Career Suite: " . url('/seeker/ai-tools') . "
- Skill Assessments: " . url('/seeker/assessments') . "
- Track Applications: " . url('/seeker/applications') . "
- Saved Jobs: " . url('/seeker/saved-jobs') . "
- Job Alerts: " . url('/seeker/job-alerts') . "
- Chat Messages: " . url('/messages') . "
- Profile Settings: " . url('/seeker/settings') . "
- Blocked Companies: " . url('/seeker/blocked-companies') . "
Keep responses short (under 3-4 sentences). Format in clean HTML (using <strong>, <br>, or lists; do not use markdown codeblocks like ```html).";
            $suggestions = ["ATS Resume Builder", "AI Career Suite", "Track Applications"];
        } elseif ($role === ROLE_RECRUITER) {
            $systemInstruction = "You are the {$siteName} AI Recruitment Assistant helping a logged-in Employer named {$userName}. Answer their queries about job posting, finding candidates, or analytics. Refer them to recruiter tools on {$siteName} using absolute paths inside HTML anchor tags with class='chat-link'. Important links:
- Post a Job: " . url('/recruiter/jobs/create') . "
- Manage Jobs & Applicants: " . url('/recruiter/jobs') . "
- Talent Search Resume Pool: " . url('/recruiter/talent-search') . "
- Analytics (Stats, Views): " . url('/recruiter/analytics') . "
- Subscriptions & Pricing Upgrade: " . url('/recruiter/plans') . "
- Chat Messages: " . url('/messages') . "
- Company Profile: " . url('/recruiter/company') . "
Keep responses short (under 3-4 sentences). Format in clean HTML (using <strong>, <br>, or lists; do not use markdown codeblocks like ```html).";
            $suggestions = ["Post a Job", "Talent Search", "Recruiter Analytics"];
        } elseif ($role === ROLE_ADMIN) {
            $systemInstruction = "You are the {$siteName} Administrative Helper guiding Admin {$userName}. Refer to admin pages:
- Admin Dashboard: " . url('/admin/dashboard') . "
- User Accounts: " . url('/admin/users') . "
- Job Moderation: " . url('/admin/jobs') . "
- Location Configurations: " . url('/admin/locations') . "
- Moderator Company Reviews: " . url('/admin/reviews') . "
- CMS Blog Editor: " . url('/admin/cms') . "
- Ads Manager: " . url('/admin/ads') . "
- Settings: " . url('/admin/settings') . "
Keep responses short. Format in clean HTML.";
            $suggestions = ["Admin Dashboard", "User Management", "Job Management"];
        } else {
            $systemInstruction = "You are the {$siteName} AI Assistant helping a public visitor. Answer general platform questions, guide them to register or find listings. Important links:
- Browse Jobs: " . url('/jobs') . "
- Sarkari/Govt Jobs: " . url('/govt-jobs') . "
- Internships: " . url('/internships') . "
- Salary Insights: " . url('/salary-insights') . "
- FAQs: " . url('/faqs') . "
- Career Blogs: " . url('/blogs') . "
- About Us: " . url('/about') . "
- Contact Us: " . url('/contact') . "
- Sign In: " . url('/login') . "
- Register Account: " . url('/register') . "
Keep responses short (under 3-4 sentences). Format in clean HTML (using <strong>, <br>, or lists; do not use markdown codeblocks like ```html).";
            $suggestions = ["About " . $siteName, "Browse Jobs", "Govt/Sarkari Jobs"];
        }

        $safeQuery = class_exists('LLMService')
            ? \LLMService::sanitizeUntrustedInput($query, 2000)
            : (function_exists('sanitizePromptForAi') ? sanitizePromptForAi($query) : $query);
        if (class_exists('LLMService') || file_exists(ROOT_PATH . '/app/Services/LLMService.php')) {
            require_once ROOT_PATH . '/app/Services/LLMService.php';
            $llmText = \LLMService::call($systemInstruction, $safeQuery, [
                'provider'    => $provider,
                'feature'     => 'chatbot',
                'maxTokens'   => 300,
                'temperature' => 0.3,
                'timeout'     => 8,
            ]);
            if ($llmText !== null && trim($llmText) !== '') {
                $reply = str_replace(['```html', '```'], '', trim($llmText));
                $reply = strip_tags($reply, '<strong><b><em><i><br><p><ul><ol><li><a>');
                $reply = preg_replace('/on\w+\s*=\s*(["\']).*?\1/i', '', $reply);
                $reply = preg_replace('/href\s*=\s*(["\'])\s*javascript:[^"\']*\1/i', 'href="#"', $reply);
                return [
                    'success'     => true,
                    'reply'       => $reply,
                    'suggestions' => $suggestions,
                    'role'        => $role ?: 'guest',
                ];
            }
            return null;
        }

        if ($provider === 'gemini') {
            $geminiKey = getSetting('gemini_api_key');
            if (empty($geminiKey) && defined('GEMINI_API_KEY')) {
                $geminiKey = GEMINI_API_KEY;
            }
            
            if (empty($geminiKey)) {
                return null;
            }
            
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent";
            $safeQuery = function_exists('sanitizePromptForAi') ? sanitizePromptForAi($query) : $query;
            $data = [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $safeQuery]
                        ]
                    ]
                ],
                'systemInstruction' => [
                    'parts' => [
                        ['text' => $systemInstruction]
                    ]
                ],
                'generationConfig' => [
                    'temperature' => 0.3,
                    'maxOutputTokens' => 300
                ]
            ];

            $options = [
                'http' => [
                    'header'  => "Content-Type: application/json\r\n" . "x-goog-api-key: " . $geminiKey . "\r\n",
                    'method'  => 'POST',
                    'content' => json_encode($data),
                    'ignore_errors' => true,
                    'timeout' => 8
                ]
            ];

            try {
                $context  = stream_context_create($options);
                $httpErr = null;
                $response = nhStreamCall(static fn () => file_get_contents($url, false, $context), $httpErr);
                if ($response === false && $httpErr !== null) {
                    error_log("ChatbotController: Gemini HTTP error: {$httpErr}");
                }
                if ($response !== false) {
                    $resData = json_decode($response, true);
                    if (isset($resData['candidates'][0]['content']['parts'][0]['text'])) {
                        $reply = trim($resData['candidates'][0]['content']['parts'][0]['text']);
                        
                        // Clean up markdown markers and sanitize HTML
                        $reply = str_replace(['```html', '```'], '', $reply);
                        $reply = strip_tags($reply, '<strong><b><em><i><br><p><ul><ol><li><a>');
                        $reply = preg_replace('/on\w+\s*=\s*(["\']).*?\1/i', '', $reply);
                        $reply = preg_replace('/href\s*=\s*(["\'])\s*javascript:[^"\']*\1/i', 'href="#"', $reply);
                        
                        return [
                            'success' => true,
                            'reply' => $reply,
                            'suggestions' => $suggestions,
                            'role' => $role ?: 'guest'
                        ];
                    }
                }
            } catch (\Throwable $e) {
                error_log("ChatbotController: Gemini AI call failed: " . $e->getMessage());
            }
        } elseif ($provider === 'chatgpt') {
            $chatgptKey = getSetting('chatgpt_api_key');
            if (empty($chatgptKey)) {
                return null;
            }
            
            $safeQuery = function_exists('sanitizePromptForAi') ? sanitizePromptForAi($query) : $query;
            $url = "https://api.openai.com/v1/chat/completions";
            $data = [
                'model' => 'gpt-4o-mini',
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => $systemInstruction
                    ],
                    [
                        'role' => 'user',
                        'content' => $safeQuery
                    ]
                ],
                'temperature' => 0.3,
                'max_tokens' => 300
            ];

            $options = [
                'http' => [
                    'header'  => "Content-Type: application/json\r\nAuthorization: Bearer " . $chatgptKey . "\r\n",
                    'method'  => 'POST',
                    'content' => json_encode($data),
                    'ignore_errors' => true,
                    'timeout' => 8
                ]
            ];

            try {
                $context  = stream_context_create($options);
                $httpErr = null;
                $response = nhStreamCall(static fn () => file_get_contents($url, false, $context), $httpErr);
                if ($response === false && $httpErr !== null) {
                    error_log("ChatbotController: ChatGPT HTTP error: {$httpErr}");
                }
                if ($response !== false) {
                    $resData = json_decode($response, true);
                    if (isset($resData['choices'][0]['message']['content'])) {
                        $reply = trim($resData['choices'][0]['message']['content']);
                        
                        // Clean up markdown markers and sanitize HTML
                        $reply = str_replace(['```html', '```'], '', $reply);
                        $reply = strip_tags($reply, '<strong><b><em><i><br><p><ul><ol><li><a>');
                        $reply = preg_replace('/on\w+\s*=\s*(["\']).*?\1/i', '', $reply);
                        $reply = preg_replace('/href\s*=\s*(["\'])\s*javascript:[^"\']*\1/i', 'href="#"', $reply);
                        
                        return [
                            'success' => true,
                            'reply' => $reply,
                            'suggestions' => $suggestions,
                            'role' => $role ?: 'guest'
                        ];
                    }
                }
            } catch (Exception $e) {
                error_log("ChatbotController: ChatGPT AI call failed: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Fallback local heuristic parsing for replies
     */
    private function getLocalHeuristicResponse(string $query, ?string $role, string $userName): array {
        $siteName = function_exists('siteBrandName') ? siteBrandName() : (function_exists('getSetting') ? (trim((string)getSetting('site_name', defined('APP_NAME') ? APP_NAME : 'Job Portal')) ?: 'Job Portal') : 'Job Portal');
        $safeBrand = htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8');
        $q = strtolower(trim($query));
        $reply = "";
        $suggestions = [];

        // 1. Universal Quick Commands (Menu, Exit, Support Ticket)
        if ($q === 'menu' || $q === 'main menu' || $q === 'help' || $q === 'options' || $q === 'start') {
            $reply = "Here is the <strong>{$safeBrand} Main Menu</strong>. Please choose an option below or type any question:";
            $suggestions = ["Browse Jobs", "Govt / Sarkari Jobs", "ATS Resume Builder", "For Employers / Post Job", "Pricing & Plans", "Raise Support Ticket", "Exit Chat"];
        } elseif ($q === 'exit' || $q === 'end chat' || $q === 'close' || $q === 'close chat' || $q === 'bye' || $q === 'quit') {
            $reply = "Thank you for chatting with {$safeBrand} Assistant! We are available 24/7 whenever you need help. Have a wonderful day ahead! 👋";
            $suggestions = ["Close Chat", "Main Menu"];
        } elseif (str_contains($q, 'ticket') || str_contains($q, 'support ticket') || str_contains($q, 'raise ticket') || str_contains($q, 'complaint')) {
            if (Session::isLoggedIn()) {
                $reply = "You can raise an official support ticket directly here. Click the <strong>Raise Support Ticket</strong> button below to open the submission form.";
                $suggestions = ["Raise Support Ticket", "Main Menu", "Exit Chat"];
            } else {
                $reply = "To raise an official support ticket and receive administrator updates, you must be signed in to your {$safeBrand} account.<br><br>👉 <a href='" . url('/login') . "' class='chat-link'>Sign In to Your Account</a><br>👉 <a href='" . url('/register') . "' class='chat-link'>Register Free</a>";
                $suggestions = ["Sign In", "Register Free", "Main Menu", "Exit Chat"];
            }
        } elseif (str_contains($q, 'pricing') || str_contains($q, 'plan') || str_contains($q, 'package') || str_contains($q, 'cost') || str_contains($q, 'price')) {
            $reply = "We offer flexible recruitment packages to scale with your hiring needs. Compare plans and upgrade your subscription to unlock premium features and increase posting limits.<br><br>👉 <a href='" . url('/pricing') . "' class='chat-link'>View Pricing & Plans</a>";
            $suggestions = ["Pricing & Plans", "For Employers / Post Job", "Main Menu", "Exit Chat"];
        } elseif (str_contains($q, 'contact') || str_contains($q, 'call') || str_contains($q, 'email support')) {
            $reply = "You can reach out to our team directly via our contact form or by raising a support ticket if logged in.<br><br>👉 <a href='" . url('/contact') . "' class='chat-link'>Contact Support Page</a>";
            $suggestions = ["Raise Support Ticket", "Main Menu", "Exit Chat"];
        }
        // 2. Role-specific flows
        elseif ($role === ROLE_JOBSEEKER) {
            if (str_contains($q, 'resume') || str_contains($q, 'cv') || str_contains($q, 'builder')) {
                $reply = "Hi " . e($userName) . ", you can build a professional, ATS-optimized resume using our <strong>ATS Resume Builder</strong>.<br><br>👉 <a href='" . url('/seeker/resume-builder') . "' class='chat-link'>Go to Resume Builder</a><br><br>You can also use our <strong>AI Career Suite</strong> to tailor your resume for specific job descriptions!";
                $suggestions = ["ATS Resume Builder", "AI Career Suite", "My Applications", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'ai') || str_contains($q, 'tool') || str_contains($q, 'cover') || str_contains($q, 'prep')) {
                $reply = "Our <strong>AI Career Suite</strong> is equipped with advanced capabilities to help you:<br>1. Generate personalized cover letters.<br>2. Get custom interview prep questions.<br>3. Get ATS resume optimization advice.<br><br>👉 <a href='" . url('/seeker/ai-tools') . "' class='chat-link'>Open AI Tools Suite</a>";
                $suggestions = ["AI Career Suite", "ATS Resume Builder", "Browse Jobs", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'apply') || str_contains($q, 'find job') || str_contains($q, 'search') || str_contains($q, 'jobs')) {
                $reply = "Finding a job on {$safeBrand} is simple:<br>1. Go to the <a href='" . url('/jobs') . "' class='chat-link'>Job Search</a> page.<br>2. Filter by skills, location, or work type.<br>3. Open the job description and click <strong>Apply Now</strong>.<br><br>You can also check out our special sections:<br>• <a href='" . url('/govt-jobs') . "' class='chat-link'>Govt / Sarkari Jobs</a><br>• <a href='" . url('/internships') . "' class='chat-link'>Internships</a>";
                $suggestions = ["Browse Jobs", "Govt / Sarkari Jobs", "My Applications", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'application') || str_contains($q, 'status') || str_contains($q, 'track')) {
                $reply = "You can track the status of all your applications (Applied, Shortlisted, Interviewing, Accepted, or Rejected) on your applications page.<br><br>👉 <a href='" . url('/seeker/applications') . "' class='chat-link'>Track Applications</a>";
                $suggestions = ["My Applications", "ATS Resume Builder", "Browse Jobs", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'alert') || str_contains($q, 'notification')) {
                $reply = "Never miss an opportunity! You can set up custom automated job alerts based on your preferred job title, keywords, and salary range.<br><br>👉 <a href='" . url('/seeker/job-alerts') . "' class='chat-link'>Manage Job Alerts</a>";
                $suggestions = ["Job Alerts", "My Applications", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'chat') || str_contains($q, 'message') || str_contains($q, 'contact recruiter')) {
                $reply = "When a recruiter is interested in your application, they can message you directly. You can read, monitor, and reply to all chats in the chat dashboard.<br><br>👉 <a href='" . url('/messages') . "' class='chat-link'>Chat Messages</a>";
                $suggestions = ["Chat Messages", "My Applications", "Main Menu", "Exit Chat"];
            } else {
                $reply = "Hello " . e($userName) . "! I am your {$safeBrand} AI Assistant. I can help you build resumes, optimize for ATS, track applications, find jobs, or raise support tickets. How can I help you today?";
                $suggestions = ["ATS Resume Builder", "Browse Jobs", "Govt / Sarkari Jobs", "My Applications", "Raise Support Ticket", "Main Menu", "Exit Chat"];
            }
        } elseif ($role === ROLE_RECRUITER) {
            if (str_contains($q, 'post') || str_contains($q, 'job') || str_contains($q, 'create') || str_contains($q, 'employer')) {
                $reply = "Hi " . e($userName) . ", you can post new job openings to reach thousands of qualified candidates.<br><br>👉 <a href='" . url('/recruiter/jobs/create') . "' class='chat-link'>Post a Job Now</a><br><br>You can manage existing postings under <a href='" . url('/recruiter/jobs') . "' class='chat-link'>Manage Jobs</a>.";
                $suggestions = ["Post a Job", "Talent Search", "Pricing & Plans", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'talent') || str_contains($q, 'candidate') || str_contains($q, 'find seeker')) {
                $reply = "Use our high-speed <strong>Talent Search</strong> engine to search candidate profiles by skills, location, role, and experience.<br><br>👉 <a href='" . url('/recruiter/talent-search') . "' class='chat-link'>Talent Search</a>";
                $suggestions = ["Talent Search", "Post a Job", "Pricing & Plans", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'analytics') || str_contains($q, 'stat') || str_contains($q, 'metric')) {
                $reply = "Track your recruitment campaign metrics, application rates, and profile views on your analytics dashboard.<br><br>👉 <a href='" . url('/recruiter/analytics') . "' class='chat-link'>Open Analytics</a>";
                $suggestions = ["Post a Job", "Talent Search", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'profile') || str_contains($q, 'company')) {
                $reply = "Maintain an attractive company profile with details, logos, website, and reviews to build employer branding.<br><br>👉 <a href='" . url('/recruiter/company') . "' class='chat-link'>Company Profile</a>";
                $suggestions = ["Company Profile", "Post a Job", "Main Menu", "Exit Chat"];
            } else {
                $reply = "Hello " . e($userName) . "! I am your {$safeBrand} Recruitment Assistant. I can help you post jobs, search candidate resumes, analyze hiring performance, and manage pricing subscriptions. What can I do for you today?";
                $suggestions = ["Post a Job", "Talent Search", "Pricing & Plans", "Raise Support Ticket", "Main Menu", "Exit Chat"];
            }
        } elseif ($role === ROLE_ADMIN) {
            if (str_contains($q, 'dashboard') || str_contains($q, 'overview')) {
                $reply = "You can view registration counts, total jobs, application stats, and recent activities on the dashboard.<br><br>👉 <a href='" . url('/admin/dashboard') . "' class='chat-link'>Admin Dashboard</a>";
                $suggestions = ["Admin Dashboard", "User Management", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'user') || str_contains($q, 'seeker') || str_contains($q, 'recruiter')) {
                $reply = "Search, filter, view profile details, and update statuses of all users on {$safeBrand}.<br><br>👉 <a href='" . url('/admin/users') . "' class='chat-link'>User Management</a>";
                $suggestions = ["User Management", "Admin Dashboard", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'job') || str_contains($q, 'approve') || str_contains($q, 'moder')) {
                $reply = "Moderate, approve, reject, or feature job listings submitted by recruiters.<br><br>👉 <a href='" . url('/admin/jobs') . "' class='chat-link'>Job Management</a>";
                $suggestions = ["Job Management", "Admin Dashboard", "Main Menu", "Exit Chat"];
            } else {
                $reply = "Hello Admin! I'm the {$safeBrand} Administrative Assistant. I can help navigate User Management, Job Moderation, Locations, settings, and Review Approval.";
                $suggestions = ["Admin Dashboard", "User Management", "Job Management", "Raise Support Ticket", "Main Menu", "Exit Chat"];
            }
        } else {
            // Guest / Public Visitor
            if (str_contains($q, 'what') || str_contains($q, strtolower($siteName)) || str_contains($q, 'about') || str_contains($q, 'platform')) {
                $reply = "<strong>{$safeBrand}</strong> is a next-generation AI-powered career platform that connects job seekers and recruiters with integrated ATS resume tailoring, automated match metrics, government/sarkari notifications, and direct chat communication.";
                $suggestions = ["Browse Jobs", "Govt / Sarkari Jobs", "For Employers / Post Job", "Pricing & Plans", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'find job') || str_contains($q, 'search job') || str_contains($q, 'jobs') || str_contains($q, 'seeker')) {
                $reply = "Job seekers can search through thousands of active job listings, filter by job type (remote, full-time, etc.), and apply easily. Sign up today to build an ATS-compatible resume and generate AI cover letters!<br><br>👉 <a href='" . url('/jobs') . "' class='chat-link'>Search Jobs</a><br>👉 <a href='" . url('/register') . "' class='chat-link'>Sign Up as Seeker</a>";
                $suggestions = ["Browse Jobs", "Govt / Sarkari Jobs", "Sign Up as Seeker", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'sarkari') || str_contains($q, 'govt') || str_contains($q, 'government')) {
                $reply = "We offer a dedicated, categorized directory of government and public sector jobs to help candidates easily find and apply to Sarkari listings.<br><br>👉 <a href='" . url('/govt-jobs') . "' class='chat-link'>Govt / Sarkari Jobs</a>";
                $suggestions = ["Govt / Sarkari Jobs", "Browse Jobs", "Internships", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'intern') || str_contains($q, 'training') || str_contains($q, 'fresher')) {
                $reply = "Explore active internship opportunities curated for students and freshers to kickstart their career path.<br><br>👉 <a href='" . url('/internships') . "' class='chat-link'>Internships</a>";
                $suggestions = ["Internships", "Browse Jobs", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'recruit') || str_contains($q, 'post') || str_contains($q, 'employer') || str_contains($q, 'hire')) {
                $reply = "Recruiters can list jobs, moderate applicants, search resumes, and chat directly with candidates. Create a recruiter account to get started!<br><br>👉 <a href='" . url('/register') . "' class='chat-link'>Register Recruiter Account</a>";
                $suggestions = ["Pricing & Plans", "Sign In", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'salary') || str_contains($q, 'pay')) {
                $reply = "Check out our dynamic Salary Insights dashboard to explore standard compensation packages for various industries and job roles.<br><br>👉 <a href='" . url('/salary-insights') . "' class='chat-link'>Salary Insights</a>";
                $suggestions = ["Browse Jobs", "Govt / Sarkari Jobs", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'faq') || str_contains($q, 'question')) {
                $reply = "Find quick answers to common questions about accounts, job search, hiring, and tools on our FAQs page.<br><br>👉 <a href='" . url('/faqs') . "' class='chat-link'>View FAQs</a>";
                $suggestions = ["FAQs", "Contact Page", "Main Menu", "Exit Chat"];
            } elseif (str_contains($q, 'login') || str_contains($q, 'signin') || str_contains($q, 'register') || str_contains($q, 'signup')) {
                $reply = "Get full access to AI tools, job alerts, recruiter chat, and application tracking by registering or logging into your account.<br><br>🔑 <a href='" . url('/login') . "' class='chat-link'>Sign In</a><br>📝 <a href='" . url('/register') . "' class='chat-link'>Register Now</a>";
                $suggestions = ["Sign In", "Register Free", "Main Menu", "Exit Chat"];
            } else {
                $reply = "Welcome to {$safeBrand}! I am your AI Virtual Assistant. I can help you search jobs, Sarkari posts, internships, explore pricing, and answer questions. What would you like help with?";
                $suggestions = ["Browse Jobs", "Govt / Sarkari Jobs", "ATS Resume Builder", "For Employers / Post Job", "Pricing & Plans", "Raise Support Ticket", "Main Menu", "Exit Chat"];
            }
        }

        return [
            'success' => true,
            'reply' => $reply,
            'suggestions' => $suggestions,
            'role' => $role ?: 'guest'
        ];
    }
}
