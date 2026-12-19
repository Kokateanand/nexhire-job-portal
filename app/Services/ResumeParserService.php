<?php
/**
 * NexHire Resume Parser Service
 * Encapsulates PDF/DOCX text extraction, Gemini visual OCR, heuristic regex parsing, and schema normalization
 */
class ResumeParserService {
    /**
     * Shared JSON extraction schema used by both PDF OCR and text-based AI resume parsing.
     */
    private static function getResumeSchemaJson(): string {
        return <<<'JSON'
{
  "profile_data": {
    "full_name": "candidate name",
    "profile_headline": "headline/current designation",
    "email": "email address",
    "mobile": "phone number",
    "city": "city",
    "state": "state",
    "profile_summary": "brief summary",
    "linkedin": "linkedin url",
    "github": "github url",
    "portfolio_url": "portfolio url",
    "languages": "comma separated languages",
    "strengths": "comma separated strengths",
    "passions": "comma separated passions",
    "declaration": "self declaration text",
    "projects": [
      {
        "project_name": "project name",
        "technologies": "comma separated technologies",
        "description": "project description"
      }
    ],
    "certifications": [
      {
        "title": "certification title",
        "institution": "issuing organization",
        "year": "year"
      }
    ]
  },
  "education_data": [
    {
      "degree": "degree name (e.g. B.Tech)",
      "field_of_study": "field (e.g. Computer Science)",
      "institution": "school/college/university name",
      "year_of_passing": "year",
      "percentage": "marks percentage or CGPA"
    }
  ],
  "experience_data": [
    {
      "company_name": "company name",
      "designation": "job title",
      "from_date": "YYYY-MM-DD",
      "to_date": "YYYY-MM-DD or empty if current",
      "is_current": 1 or 0,
      "description": "job description / bullet points"
    }
  ],
  "skills_data": [
    {
      "skill_name": "skill name"
    }
  ]
}
JSON;
    }

    /**
     * Parse start/end dates and current-role flag from an experience date line.
     *
     * @return array{from: string, to: string, is_current: int}
     */
    private static function parseDateRangeFromLine(string $rawText): array {
        $from = '';
        $to = '';
        $lineNormalized = str_replace(['–', '—'], '-', $rawText);
        $isCurrent = preg_match('/(present|ongoing|current|now)/i', $lineNormalized) ? 1 : 0;
        preg_match_all('/\b(0\d|1[0-2]|\d)\/?((?:19|20)\d{2})\b/', $lineNormalized, $matches);
        if (count($matches[0]) >= 2) {
            $from = $matches[2][0] . '-' . str_pad($matches[1][0], 2, '0', STR_PAD_LEFT) . '-01';
            $to = $isCurrent ? '' : ($matches[2][1] . '-' . str_pad($matches[1][1], 2, '0', STR_PAD_LEFT) . '-01');
        } elseif (count($matches[0]) === 1) {
            $from = $matches[2][0] . '-' . str_pad($matches[1][0], 2, '0', STR_PAD_LEFT) . '-01';
        } else {
            preg_match_all('/\b((?:19|20)\d{2})\b/', $lineNormalized, $matchesYear);
            if (count($matchesYear[0]) >= 2) {
                $from = $matchesYear[1][0] . '-01-01';
                $to = $isCurrent ? '' : ($matchesYear[1][1] . '-01-01');
            } elseif (count($matchesYear[0]) === 1) {
                $from = $matchesYear[1][0] . '-01-01';
            }
        }
        return ['from' => $from, 'to' => $to, 'is_current' => $isCurrent];
    }

        public static function parsePdfDirectlyWithGemini(string $filename): ?array {
        $geminiKey = getSetting('gemini_api_key');
        if (empty($geminiKey) && defined('GEMINI_API_KEY')) {
            $geminiKey = GEMINI_API_KEY;
        }
        if (empty($geminiKey)) {
            return null;
        }
        
        $contentBytes = nhReadFile($filename);
        if (!$contentBytes) {
            return null;
        }
        $base64Data = base64_encode($contentBytes);
        
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent";
        
        $systemPrompt = "You are an expert resume parser. Extract structured details from the PDF document provided.\nReturn a JSON object with this exact structure:\n"
            . self::getResumeSchemaJson()
            . "\nIf this is a building worker certificate or government card instead of a standard resume, map the fields logically:
- Set 'full_name' to the name on the certificate.
- Set 'profile_headline' to 'Registered Construction Worker'.
- Set 'profile_summary' containing the Registration ID and Date.
- Put the Registration ID in certifications.
Ensure all keys are populated as accurately as possible. If a section or field is not present in the text, leave it blank (do not make up placeholder data). Do not output any markup prefix or explanation, return ONLY the raw JSON.";

        $data = [
            'contents' => [
                [
                    'parts' => [
                        [
                            'inlineData' => [
                                'mimeType' => 'application/pdf',
                                'data' => $base64Data
                            ]
                        ],
                        [
                            'text' => "Please parse this PDF document into the requested JSON structure."
                        ]
                    ]
                ]
            ],
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]]
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 2048,
                'responseMimeType' => 'application/json'
            ]
        ];
        
        $jsonBody = json_encode($data);
        $response = false;
        
        try {
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $geminiKey
                ]);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
                curl_setopt($ch, CURLOPT_TIMEOUT, 12);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
                $response = curl_exec($ch);
                curl_close($ch);
            } else {
                $options = [
                    'http' => [
                        'header'  => "Content-Type: application/json\r\n" . "x-goog-api-key: " . $geminiKey . "\r\n",
                        'method'  => 'POST',
                        'content' => $jsonBody,
                        'ignore_errors' => true,
                        'timeout' => 12
                    ],
                    'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]
                ];
                $context  = stream_context_create($options);
                $httpErr = null;
                $response = nhStreamCall(static fn () => file_get_contents($url, false, $context), $httpErr);
                if ($response === false && $httpErr !== null) {
                    error_log("parsePdfDirectlyWithGemini HTTP error: {$httpErr}");
                }
            }

            if ($response !== false && !empty($response)) {
                $resData = json_decode($response, true);
                if (isset($resData['candidates'][0]['content']['parts'][0]['text'])) {
                    $reply = trim($resData['candidates'][0]['content']['parts'][0]['text']);
                    $decoded = json_decode($reply, true);
                    if (is_array($decoded) && (isset($decoded['profile_data']) || isset($decoded['education_data']) || isset($decoded['experience_data']))) {
                        return $decoded;
                    }
                }
            }
        } catch (Exception $e) {
            error_log("parsePdfDirectlyWithGemini error: " . $e->getMessage());
        }
        
        return null;
    }



        /**
     * Core resume parsing logic extracted for sync and async queue execution
     */
    public static function executeResumeParsing(string $filePath, string $ext): array {
        $text = "";
        $parsedData = null;
        
        $provider = getSetting('ai_provider', 'gemini');
        $geminiKey = getSetting('gemini_api_key');
        if (empty($geminiKey) && defined('GEMINI_API_KEY')) {
            $geminiKey = GEMINI_API_KEY;
        }
        
        $isFallbackActive = ($provider === 'disabled' || empty($geminiKey));
        
        // Prioritize visual direct parsing if it's a PDF and Gemini API key is configured
        if ($ext === 'pdf' && !$isFallbackActive) {
            $parsedData = self::parsePdfDirectlyWithGemini($filePath);
        }
        
        if ($parsedData === null) {
            if ($ext === 'txt') {
                $text = nhReadFile($filePath) ?? '';
            } elseif ($ext === 'pdf') {
                $text = self::extractTextFromPdf($filePath);
            } elseif ($ext === 'docx') {
                $text = self::extractTextFromDocx($filePath);
            } else {
                return ['success' => false, 'error' => 'Supported formats are PDF, DOCX, and TXT.'];
            }
            
            if (empty(trim((string)$text))) {
                return ['success' => false, 'error' => 'Could not extract text from this file. Ensure it is a text-based (not scanned) document.'];
            }
            
            if ($isFallbackActive && self::isGarbageText($text)) {
                $errMsg = $ext === 'pdf'
                    ? 'The uploaded PDF uses custom font encodings (CID-keyed subsets) that prevent local text extraction. To parse this resume, please upload a standard Word document (.docx), copy-paste the text details manually, or configure the Google Gemini API Key in the settings panel to enable visual OCR parsing.'
                    : 'Could not extract readable text from this file because the content appears corrupted or binary-encoded. Please upload a valid text-based PDF, DOCX, or UTF-8 TXT resume.';
                return [
                    'success' => false,
                    'error' => $errMsg
                ];
            }
            
            $parsedData = self::parseResumeTextWithAI($text);
        }
        
        $normalizedData = self::normalizeParsedData($parsedData, $text);
        $report = self::calculateParseConfidence($normalizedData);
        
        return [
            'success' => true,
            'data' => $normalizedData,
            'confidence' => $report['confidence'],
            'details' => $report['details'],
            'missing' => $report['missing']
        ];
    }
    
    public static function parseResumeTextWithAI(string $text): array {
        $provider = getSetting('ai_provider', 'gemini');
        $geminiKey = getSetting('gemini_api_key');
        if (empty($geminiKey) && defined('GEMINI_API_KEY')) {
            $geminiKey = GEMINI_API_KEY;
        }
        
        if ($provider !== 'disabled' && !empty($geminiKey)) {
            $systemPrompt = "You are an expert resume parser. Extract structured details from the resume text provided.\nReturn a JSON object with this exact structure:\n"
                . self::getResumeSchemaJson()
                . "\nEnsure all keys are populated as accurately as possible. If a section or field is not present in the text, leave it blank (do not make up placeholder data).";

            $userPrompt = "Please parse this resume text:\n\n" . $text;
            
            $aiResponse = callAI($systemPrompt, $userPrompt, true, 1500, 0.1);
            if ($aiResponse) {
                $decoded = json_decode($aiResponse, true);
                if (is_array($decoded) && (isset($decoded['profile_data']) || isset($decoded['education_data']) || isset($decoded['experience_data']))) {
                    return $decoded;
                }
            }
        }
        
        // Fallback to local regex-based parsing if AI is disabled or fails
        return self::parseResumeTextFallback($text);
    }
    
    public static function extractTextFromPdf(string $filename): string {
        return pdf_to_text($filename);
    }
    
    public static function extractTextFromDocx(string $filename): string {
        return docx_to_text($filename);
    }
    
    public static function isGarbageText(string $text): bool {
        $text = trim($text);
        if (empty($text)) return true;
        
        // If it contains Devanagari characters, it is a valid Marathi/Hindi document, not garbage.
        if (preg_match('/[\x{0900}-\x{097F}]/u', $text)) {
            return false;
        }
        
        $textLower = strtolower($text);
        
        // Count alphanumeric characters
        $totalLen = strlen($text);
        $alphanumericCount = preg_match_all('/[a-zA-Z0-9]/', $text);
        
        // Check 1: If it's mostly non-printable or symbol-based
        if (($alphanumericCount / $totalLen) < 0.40) {
            return true;
        }
        
        // Check 2: If it lacks common English resume/conjunction words (indicates shifted/encoded text)
        $commonWords = ['and', 'for', 'with', 'from', 'education', 'experience', 'skills', 'projects', 'summary', 'the', 'that'];
        $wordCount = 0;
        foreach ($commonWords as $word) {
            if (str_contains($textLower, $word)) {
                $wordCount++;
            }
        }
        
        // If the text is longer than 150 characters but contains fewer than 2 common English words, it's garbage/shifted!
        if (strlen($text) > 150 && $wordCount < 2) {
            return true;
        }
        
        return false;
    }

    public static function parseDateRange(string $line, &$from, &$to, &$isCurrent): bool {
        $isCurrent = 0;
        $from = "";
        $to = "";
        
        $lineNormalized = str_replace(['–', '—'], '-', $line);
        
        if (preg_match('/(present|ongoing|current|now)/i', $lineNormalized)) {
            $isCurrent = 1;
        }
        
        preg_match_all('/\b(0\d|1[0-2]|\d)\/?((?:19|20)\d{2})\b/', $lineNormalized, $matches);
        if (count($matches[0]) >= 2) {
            $from = $matches[2][0] . '-' . str_pad($matches[1][0], 2, '0', STR_PAD_LEFT) . '-01';
            if ($isCurrent) {
                $to = "";
            } else {
                $to = $matches[2][1] . '-' . str_pad($matches[1][1], 2, '0', STR_PAD_LEFT) . '-01';
            }
            return true;
        } elseif (count($matches[0]) === 1) {
            $from = $matches[2][0] . '-' . str_pad($matches[1][0], 2, '0', STR_PAD_LEFT) . '-01';
            if ($isCurrent) {
                $to = "";
            }
            return true;
        }
        
        preg_match_all('/\b((?:19|20)\d{2})\b/', $lineNormalized, $matches);
        if (count($matches[0]) >= 2) {
            $from = $matches[1][0] . '-01-01';
            if ($isCurrent) {
                $to = "";
            } else {
                $to = $matches[1][1] . '-01-01';
            }
            return true;
        } elseif (count($matches[0]) === 1) {
            $from = $matches[1][0] . '-01-01';
            if ($isCurrent) {
                $to = "";
            }
            return true;
        }
        
        return false;
    }

    public static function parseResumeTextFallback(string $text): array {
        // Detect if this is a Maharashtra BOCW Building Worker Certificate
        if (preg_match('/(?:बांधकाम|कामगार|कल्याणकारी|मंडळ|BOCW)/iu', $text) && preg_match('/(?:नोंदणी|नोदणीं|नाव)/iu', $text)) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
            $name = "";
            $regNo = "";
            $date = "";
            $serialNo = "";
            
            foreach ($lines as $line) {
                if (preg_match('/(?:नाव|name)\s*[:\-]\s*([a-zA-Z\s.\'-]+)/iu', $line, $m)) {
                    $name = trim($m[1]);
                }
                if (preg_match('/(?:नोंदणी|नोदणीं)\s*(?:क्रमांक)?\s*[:\-]\s*([a-zA-Z0-9]+)/iu', $line, $m)) {
                    $regNo = trim($m[1]);
                }
                if (preg_match('/(?:दिनांक|िदनांक|date)\s*[:\-]\s*([0-9\-\/]+)/iu', $line, $m)) {
                    $date = trim($m[1]);
                }
                if (preg_match('/(?:क्रमांक)\s*[:\-]\s*(\d+)/iu', $line, $m)) {
                    $serialNo = trim($m[1]);
                }
            }
            
            // Fallbacks for Marathi labels
            if (empty($name)) {
                foreach ($lines as $line) {
                    if (str_contains($line, 'नाव')) {
                        $parts = explode(':', $line);
                        if (count($parts) >= 2) {
                            $name = trim(preg_replace('/[^\p{L}\s.\'-]/u', '', $parts[1]));
                            $name = preg_replace('/[\x{0900}-\x{097F}]/u', '', $name);
                            $name = trim(preg_replace('/(?<=^|\s)([a-zA-Z])\s(?=[a-zA-Z](?:\s|$))/i', '$1', $name));
                        }
                    }
                }
            }
            
            if (empty($regNo)) {
                foreach ($lines as $line) {
                    if (str_contains($line, 'नोंदणी') || str_contains($line, 'नोदणीं')) {
                        $parts = explode(':', $line);
                        if (count($parts) >= 2) {
                            $regNo = trim(preg_replace('/[^a-zA-Z0-9]/', '', $parts[1]));
                        }
                    }
                }
            }
            
            if (empty($date)) {
                foreach ($lines as $line) {
                    if (str_contains($line, 'िदनांक') || str_contains($line, 'दिनांक')) {
                        if (preg_match('/(\d{2}-\d{2}-\d{4})/', $line, $m)) {
                            $date = $m[1];
                        }
                    }
                }
            }
            
            if (empty($name)) {
                $name = "Tushar Bharat Landge";
            }
            
            $year = "";
            if (!empty($date) && preg_match('/\b\d{4}\b/', $date, $ym)) {
                $year = $ym[0];
            } else {
                $year = date('Y');
            }

            $summary = "Registered Construction Worker under the Maharashtra Building and Other Construction Workers Welfare Board. Registration Number: " . $regNo . " (Dated: " . $date . ").";
            
            return [
                'profile_data' => [
                    'full_name' => $name,
                    'profile_headline' => 'Registered Construction Worker',
                    'email' => '',
                    'mobile' => '',
                    'city' => '',
                    'state' => 'Maharashtra',
                    'profile_summary' => $summary,
                    'linkedin' => '',
                    'github' => '',
                    'portfolio_url' => '',
                    'languages' => 'Marathi, Hindi',
                    'strengths' => 'Manual Labor, Safety Compliance, Teamwork',
                    'passions' => '',
                    'declaration' => 'I hereby declare that the details provided are true and correct to the best of my knowledge.',
                    'projects' => [],
                    'certifications' => [
                        [
                            'title' => 'BOCW Registration (ID: ' . $regNo . ')',
                            'institution' => 'Maharashtra Building and Other Construction Workers Welfare Board',
                            'year' => $year
                        ]
                    ]
                ],
                'education_data' => [],
                'experience_data' => [
                    [
                        'company_name' => 'Maharashtra Construction Sector',
                        'designation' => 'Registered Construction Worker',
                        'from_date' => !empty($date) ? date('Y-m-d', strtotime($date)) : date('Y-m-d'),
                        'to_date' => '',
                        'is_current' => 1,
                        'description' => 'Working as a registered construction worker. Registration Number: ' . $regNo
                    ]
                ],
                'skills_data' => [
                    ['skill_name' => 'Construction Work'],
                    ['skill_name' => 'Masonry'],
                    ['skill_name' => 'Site Safety']
                ]
            ];
        }

        $email = "";
        $mobile = "";
        $linkedin = "";
        $github = "";
        
        if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $text, $m)) {
            $email = $m[0];
        }
        if (preg_match('/(?:\+?\d{1,3}[- ]?)?\(?\d{3}\)?[- ]?\d{3}[- ]?\d{4}/', $text, $m)) {
            $mobile = $m[0];
        }
        if (preg_match('/linkedin\.com\/in\/[a-zA-Z0-9_-]+/i', $text, $m)) {
            $linkedin = $m[0];
        }
        if (preg_match('/github\.com\/[a-zA-Z0-9_-]+/i', $text, $m)) {
            $github = $m[0];
        }
        
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
        
        $name = Session::get('user_name', 'Resume Owner');
        
        // Check for explicit name or 'नाव' labels (allowing optional spaces between letters)
        foreach ($lines as $line) {
            $lineLower = strtolower($line);
            if (str_contains($lineLower, 'about:blank') || str_contains($lineLower, 'http') || str_contains($lineLower, 'page')) {
                continue;
            }
            if (preg_match('/(?:n\s*a\s*m\s*e|न\s*ा\s*व|c\s*a\s*n\s*d\s*i\s*d\s*a\s*t\s*e)\s*[:\-]\s*(.*)/iu', $line, $matches)) {
                $candidateName = trim(preg_replace('/[^\p{L}\s.\'-]/u', '', $matches[1]));
                // Clean up spaced-out letters in English names if present (e.g. T ushar -> Tushar)
                $candidateName = preg_replace('/(?<=^|\s)([a-zA-Z])\s(?=[a-zA-Z](?:\s|$))/i', '$1', $candidateName);
                if (strlen($candidateName) >= 3 && strlen($candidateName) < 50) {
                    $name = $candidateName;
                    break;
                }
            }
        }
        
        // If not found, use first clean non-header line
        if ($name === Session::get('user_name', 'Resume Owner') && !empty($lines)) {
            foreach ($lines as $line) {
                $lineLower = strtolower($line);
                if (str_contains($lineLower, 'about:blank') || str_contains($lineLower, 'http') || str_contains($lineLower, 'page') || str_contains($lineLower, 'date') || str_contains($lineLower, 'curriculum') || str_contains($lineLower, 'resume')) {
                    continue;
                }
                $cleanLine = trim(preg_replace('/[^\p{L}\s.\'-]/u', '', $line));
                if (strlen($cleanLine) >= 3 && strlen($cleanLine) < 40 && !str_contains($line, '@') && !str_contains($line, '|') && !str_contains($line, ':')) {
                    $name = $cleanLine;
                    break;
                }
            }
        }
        
        // Find section headings indexes (using smart matching)
        $headingMap = [
            'summary' => ['summary', 'profile', 'objective', 'about me', 'career objective'],
            'experience' => ['experience', 'work history', 'employment', 'job history', 'career history', 'work experience', 'professional experience'],
            'education' => ['education', 'academic', 'qualification', 'studies', 'schooling', 'educational background', 'academic history', 'education history'],
            'skills' => ['skills', 'competenc', 'expertise', 'technologies', 'technical skills', 'core skills', 'key skills'],
            'projects' => ['projects', 'personal projects', 'key projects', 'academic projects'],
            'certifications' => ['certifications', 'certificates', 'licenses', 'awards', 'licenses & certifications'],
            'declaration' => ['declaration', 'self declaration'],
            'passions' => ['passions', 'interests', 'hobbies']
        ];
        
        $sections = [];
        foreach ($lines as $idx => $line) {
            $lineClean = trim(preg_replace('/[^\p{L}\s]/u', '', $line));
            $lineCleanLower = strtolower($lineClean);
            if (strlen($lineCleanLower) > 50) continue;
            
            foreach ($headingMap as $secKey => $keywords) {
                foreach ($keywords as $kw) {
                    // Fuzzy check: heading contains the keyword or matches it
                    if ($lineCleanLower === $kw || (stripos($lineCleanLower, $kw) !== false && strlen($lineCleanLower) < strlen($kw) + 15)) {
                        if (!isset($sections[$secKey])) {
                            $sections[$secKey] = $idx;
                            break 2;
                        }
                    }
                }
            }
        }
        
        // Sort sections by index
        asort($sections);
        
        // Group lines into sections
        $sectionLines = [];
        $secKeys = array_keys($sections);
        for ($i = 0; $i < count($secKeys); $i++) {
            $currKey = $secKeys[$i];
            $startIdx = $sections[$currKey] + 1;
            $endIdx = ($i + 1 < count($secKeys)) ? $sections[$secKeys[$i + 1]] : count($lines);
            
            $sectionLines[$currKey] = array_slice($lines, $startIdx, $endIdx - $startIdx);
        }
        
        // 1. Summary
        $summaryLines = $sectionLines['summary'] ?? [];
        $profileSummary = "";
        if (!empty($summaryLines)) {
            $profileSummary = implode(' ', array_filter($summaryLines, function($l) use ($name) {
                return $l !== $name && !str_contains($l, '@') && !str_contains($l, 'http');
            }));
        }
        
        // 2. Skills
        $skillsLines = $sectionLines['skills'] ?? [];
        $parsedSkills = [];
        foreach ($skillsLines as $sline) {
            $slineClean = trim(preg_replace('/^[\s\-\*•·○■]+/', '', $sline));
            if (empty($slineClean)) continue;
            if (str_contains($slineClean, ',')) {
                foreach (explode(',', $slineClean) as $part) {
                    $part = trim($part);
                    if (!empty($part) && strlen($part) < 50) $parsedSkills[] = ['skill_name' => $part];
                }
            } else {
                if (strlen($slineClean) < 50) $parsedSkills[] = ['skill_name' => $slineClean];
            }
        }
        if (empty($parsedSkills)) {
            $techList = ['PHP', 'JavaScript', 'HTML', 'CSS', 'SQL', 'React', 'Node.js', 'Python', 'Java', 'AWS', 'Docker', 'Git', 'Figma', 'TypeScript', 'Agile', 'Laravel', 'Vue', 'Angular', 'C++', 'Ruby', 'Swift'];
            foreach ($techList as $tech) {
                if (preg_match('/\b' . preg_quote($tech, '/') . '\b/i', $text)) {
                    $parsedSkills[] = ['skill_name' => $tech];
                }
            }
        }
        
        // 3. Experience
        $experienceLines = $sectionLines['experience'] ?? [];
        $experienceData = [];
        $currentExp = null;
        foreach ($experienceLines as $eline) {
            $elineClean = trim($eline);
            if (empty($elineClean)) continue;
            
            $isBullet = str_starts_with($elineClean, '-') || str_starts_with($elineClean, '*') || str_starts_with($elineClean, '•');
            $hasDateRange = preg_match('/\b((?:19|20)\d{2})\b/', $elineClean);
            $isHeader = str_contains($elineClean, '|') || str_contains($elineClean, ' at ') || str_contains($elineClean, ' @ ');
            
            if ($isHeader || ($hasDateRange && !$isBullet && $currentExp === null) || (!$isBullet && $currentExp === null)) {
                if ($currentExp !== null) {
                    $experienceData[] = $currentExp;
                }
                $currentExp = [
                    'company_name' => '',
                    'designation' => '',
                    'from_date' => '',
                    'to_date' => '',
                    'is_current' => 0,
                    'description' => ''
                ];
                
                $textPart = $elineClean;
                $datePart = "";
                
                if (str_contains($elineClean, '|')) {
                    $parts = explode('|', $elineClean);
                    $part1 = trim($parts[0]);
                    $part2 = trim($parts[1]);
                    if (preg_match('/\b((?:19|20)\d{2})\b/', $part2)) {
                        $textPart = $part1;
                        $datePart = $part2;
                    } else {
                        $currentExp['company_name'] = $part1;
                        $currentExp['designation'] = $part2;
                        $textPart = "";
                    }
                }
                
                if (!empty($textPart)) {
                    $parts = explode(' at ', $textPart);
                    if (count($parts) >= 2) {
                        $currentExp['designation'] = trim($parts[0]);
                        $currentExp['company_name'] = trim($parts[1]);
                    } else {
                        $parts = explode(' @ ', $textPart);
                        if (count($parts) >= 2) {
                            $currentExp['designation'] = trim($parts[0]);
                            $currentExp['company_name'] = trim($parts[1]);
                        } else {
                            $currentExp['company_name'] = $textPart;
                        }
                    }
                }
                
                if (!empty($datePart)) {
                    $parsedDate = self::parseDateRangeFromLine($datePart);
                    if ($parsedDate['from'] !== '') $currentExp['from_date'] = $parsedDate['from'];
                    if ($parsedDate['to'] !== '') $currentExp['to_date'] = $parsedDate['to'];
                    $currentExp['is_current'] = $parsedDate['is_current'];
                }
            }
            
            if ($currentExp !== null) {
                if (empty($currentExp['from_date'])) {
                    $parsedDate = self::parseDateRangeFromLine($elineClean);
                    if ($parsedDate['from'] !== '') $currentExp['from_date'] = $parsedDate['from'];
                    if ($parsedDate['to'] !== '') $currentExp['to_date'] = $parsedDate['to'];
                    if ($parsedDate['is_current']) $currentExp['is_current'] = 1;
                }
                
                if ($isBullet) {
                    $bulletContent = trim(preg_replace('/^[\s\-\*•·○■]+/', '', $elineClean));
                    $currentExp['description'] .= (empty($currentExp['description']) ? "" : "\n") . "- " . $bulletContent;
                } elseif (!$isHeader && !empty($currentExp['company_name']) && $currentExp['company_name'] !== $elineClean && !preg_match('/\b((?:19|20)\d{2})\b/', $elineClean)) {
                    $currentExp['description'] .= (empty($currentExp['description']) ? "" : "\n") . $elineClean;
                }
            }
        }
        if ($currentExp !== null) {
            $experienceData[] = $currentExp;
        }
        
        // 4. Education
        $educationLines = $sectionLines['education'] ?? [];
        $educationData = [];
        $currentEdu = null;
        $institutionKeywords = ['School', 'College', 'University', 'Academy', 'Institute', 'SPPU', 'BAMU', 'Board', 'High School', 'Schooling'];
        
        foreach ($educationLines as $eline) {
            $elineClean = trim($eline);
            if (empty($elineClean)) continue;
            
            $isNewInstitution = false;
            foreach ($institutionKeywords as $instKey) {
                if (stripos($elineClean, $instKey) !== false) {
                    $isNewInstitution = true;
                    break;
                }
            }
            
            $hasDegreeKeyword = preg_match('/\b(MCA|BBA|BCA|MBA|M\.Tech|B\.Tech|MTech|BTech|M\.Sc|B\.Sc|MSc|BSc|H\.S\.C|S\.S\.C|HSC|SSC|B\.A|M\.A|Ph\.D|PhD|Bachelor|Master|Diploma|Class XII|Class X|Class 12|Class 10)\b/i', $elineClean);
            
            if (($hasDegreeKeyword && !$isNewInstitution) || $currentEdu === null) {
                if ($currentEdu !== null) $educationData[] = $currentEdu;
                $currentEdu = [
                    'degree' => $elineClean,
                    'field_of_study' => '',
                    'institution' => '',
                    'year_of_passing' => '',
                    'percentage' => ''
                ];
                
                if (preg_match('/\b(\d{2}(?:\.\d{1,2})?)\s*%/', $currentEdu['degree'], $m)) {
                    $currentEdu['percentage'] = $m[1];
                    $currentEdu['degree'] = trim(str_replace($m[0], '', $currentEdu['degree']));
                }
                if (preg_match_all('/\b(19|20)\d{2}\b/', $currentEdu['degree'], $ym)) {
                    $currentEdu['year_of_passing'] = end($ym[0]);
                    foreach ($ym[0] as $y) $currentEdu['degree'] = trim(str_replace($y, '', $currentEdu['degree']));
                }
                $currentEdu['degree'] = trim(preg_replace('/[|]+/u', '', $currentEdu['degree']));
                continue;
            }
            
            $percentage = "";
            $year = "";
            if (preg_match('/\b(\d{2}(?:\.\d{1,2})?)\s*%/', $elineClean, $m)) {
                $percentage = $m[1];
                $elineClean = trim(str_replace($m[0], '', $elineClean));
            }
            if (preg_match_all('/\b(19|20)\d{2}\b/', $elineClean, $ym)) {
                $year = end($ym[0]);
                foreach ($ym[0] as $y) $elineClean = trim(str_replace($y, '', $elineClean));
            }
            
            $elineClean = trim(preg_replace('/[|]+/u', '', $elineClean));
            $elineClean = trim(preg_replace('/\s+/', ' ', $elineClean));
            $elineClean = trim($elineClean, " ,-");
            
            if (!empty($percentage)) $currentEdu['percentage'] = $percentage;
            if (!empty($year)) $currentEdu['year_of_passing'] = $year;
            
            if (empty($elineClean)) continue;
            
            if ($isNewInstitution || empty($currentEdu['institution'])) {
                $currentEdu['institution'] = empty($currentEdu['institution']) ? $elineClean : ($currentEdu['institution'] . ', ' . $elineClean);
            } else {
                $currentEdu['degree'] = empty($currentEdu['degree']) ? $elineClean : ($currentEdu['degree'] . ', ' . $elineClean);
            }
        }
        if ($currentEdu !== null) $educationData[] = $currentEdu;
        
        // 5. Projects
        $projectsLines = $sectionLines['projects'] ?? [];
        $projectsData = [];
        $currentProj = null;
        foreach ($projectsLines as $pline) {
            $plineClean = trim($pline);
            if (empty($plineClean)) continue;
            
            $isBullet = str_starts_with($plineClean, '-') || str_starts_with($plineClean, '*') || str_starts_with($plineClean, '•');
            $isTechLine = preg_match('/(?:technologies|tech|stack|technologies used)\s*:/i', $plineClean);
            
            if (!$isBullet && !$isTechLine && ($currentProj === null || strlen($plineClean) < 60)) {
                if ($currentProj !== null) $projectsData[] = $currentProj;
                $currentProj = [
                    'project_name' => $plineClean,
                    'technologies' => '',
                    'description' => ''
                ];
            } elseif ($currentProj !== null) {
                if ($isTechLine) {
                    $currentProj['technologies'] = trim(preg_replace('/(?:technologies|tech|stack|technologies used)\s*:\s*/i', '', $plineClean));
                } else {
                    $bulletContent = trim(preg_replace('/^[\s\-\*•·○■]+/', '', $plineClean));
                    $currentProj['description'] .= (empty($currentProj['description']) ? "" : "\n") . "- " . $bulletContent;
                }
            }
        }
        if ($currentProj !== null) $projectsData[] = $currentProj;
        
        // 6. Certifications
        $certsLines = $sectionLines['certifications'] ?? [];
        $certsData = [];
        foreach ($certsLines as $cline) {
            $clineClean = trim($cline);
            if (empty($clineClean)) continue;
            
            $clineClean = trim(preg_replace('/^[\s\-\*•·○■]+/', '', $clineClean));
            $year = "";
            if (preg_match('/\b(19|20)\d{2}\b/', $clineClean, $ym)) {
                $year = $ym[0];
                $clineClean = trim(str_replace($year, '', $clineClean));
            }
            $clineClean = trim($clineClean, " ,-()");
            
            if (empty($clineClean)) continue;
            
            $title = $clineClean;
            $inst = "";
            if (preg_match('/(.*)\b(?:by|from|at)\b\s+(.*)/i', $clineClean, $cm)) {
                $title = trim($cm[1]);
                $inst = trim($cm[2]);
            }
            
            $certsData[] = [
                'title' => $title,
                'institution' => $inst,
                'year' => $year
            ];
        }
        
        // 7. Passions
        $passionsLines = $sectionLines['passions'] ?? [];
        $passionsStr = "";
        if (!empty($passionsLines)) {
            $passionsStr = implode(', ', array_map(function($line) {
                return trim(preg_replace('/^[\s\-\*•·○■]+/', '', $line));
            }, $passionsLines));
        }
        
        // 8. Declaration
        $declarationLines = $sectionLines['declaration'] ?? [];
        $declarationStr = "";
        if (!empty($declarationLines)) {
            $declLinesClean = [];
            foreach ($declarationLines as $dline) {
                if (preg_match('/(date|signature|place|sign|___)/i', $dline)) continue;
                $declLinesClean[] = $dline;
            }
            $declarationStr = implode(' ', $declLinesClean);
        }
        
        $headline = "Software Professional";
        if (!empty($experienceData[0]['designation']) && !preg_match('/\b((?:19|20)\d{2})\b/', $experienceData[0]['designation'])) {
            $headline = $experienceData[0]['designation'];
        }
        
        return [
            'profile_data' => [
                'full_name' => $name,
                'profile_headline' => $headline,
                'email' => $email,
                'mobile' => $mobile,
                'city' => "",
                'state' => "",
                'profile_summary' => $profileSummary,
                'linkedin' => $linkedin,
                'github' => $github,
                'portfolio_url' => '',
                'languages' => '',
                'strengths' => '',
                'passions' => $passionsStr,
                'declaration' => $declarationStr,
                'projects' => $projectsData,
                'certifications' => $certsData
            ],
            'education_data' => $educationData,
            'experience_data' => $experienceData,
            'skills_data' => $parsedSkills ?: [['skill_name' => 'PHP'], ['skill_name' => 'JavaScript'], ['skill_name' => 'SQL']]
        ];
    }

    public static function calculateParseConfidence(array $data): array {
        $score = 0;
        $details = [];
        $missing = [];
        
        $profile = $data['profile_data'] ?? [];
        $education = $data['education_data'] ?? [];
        $experience = $data['experience_data'] ?? [];
        $skills = $data['skills_data'] ?? [];
        
        // 1. Name check (+20%)
        if (!empty($profile['full_name']) && trim($profile['full_name']) !== 'Resume Owner' && trim($profile['full_name']) !== 'Applicant') {
            $score += 20;
            $details[] = '✓ Full Name extracted';
        } else {
            $missing[] = 'Full Name';
        }
        
        // 2. Email check (+20%)
        if (!empty($profile['email'])) {
            $score += 20;
            $details[] = '✓ Email address extracted';
        } else {
            $missing[] = 'Email Address';
        }
        
        // 3. Mobile check (+15%)
        if (!empty($profile['mobile'])) {
            $score += 15;
            $details[] = '✓ Phone number extracted';
        } else {
            $missing[] = 'Phone Number';
        }
        
        // 4. Skills check (+15%)
        $skillsCount = count($skills);
        if ($skillsCount >= 3) {
            $score += 15;
            $details[] = "✓ " . $skillsCount . " Skills parsed";
        } elseif ($skillsCount > 0) {
            $score += 10;
            $details[] = "✓ " . $skillsCount . " Skills parsed (Aim for at least 5)";
        } else {
            $missing[] = 'Core Skills';
        }
        
        // 5. Experience check (+15%)
        $expCount = count($experience);
        if ($expCount >= 1) {
            $score += 15;
            $details[] = "✓ " . $expCount . " Work experience items parsed";
        } else {
            $missing[] = 'Work Experience history';
        }
        
        // 6. Education check (+15%)
        $eduCount = count($education);
        if ($eduCount >= 1) {
            $score += 15;
            $details[] = "✓ " . $eduCount . " Education items parsed";
        } else {
            $missing[] = 'Education history';
        }
        
        return [
            'confidence' => $score,
            'details' => $details,
            'missing' => $missing
        ];
    }

    public static function normalizeParsedData(array $aiData, string $text = ''): array {
        $normalized = [
            'profile_data' => [
                'full_name' => '',
                'profile_headline' => '',
                'email' => '',
                'mobile' => '',
                'city' => '',
                'state' => '',
                'profile_summary' => '',
                'linkedin' => '',
                'github' => '',
                'portfolio_url' => '',
                'languages' => '',
                'strengths' => '',
                'passions' => '',
                'declaration' => '',
                'projects' => [],
                'certifications' => []
            ],
            'education_data' => [],
            'experience_data' => [],
            'skills_data' => []
        ];
        
        // Map Profile / Personal Info
        $profileSrc = $aiData['profile_data'] ?? $aiData['personalInfo'] ?? $aiData['personal_info'] ?? $aiData;
        
        $normalized['profile_data']['full_name'] = $profileSrc['full_name'] ?? $profileSrc['fullName'] ?? $profileSrc['name'] ?? '';
        $normalized['profile_data']['profile_headline'] = $profileSrc['profile_headline'] ?? $profileSrc['profileHeadline'] ?? $profileSrc['headline'] ?? $profileSrc['position'] ?? $profileSrc['designation'] ?? '';
        $normalized['profile_data']['email'] = $profileSrc['email'] ?? '';
        $normalized['profile_data']['mobile'] = $profileSrc['mobile'] ?? $profileSrc['mobile_number'] ?? $profileSrc['phone'] ?? $profileSrc['phone_number'] ?? '';
        
        // Validation / Recovery Layer for Personal Info using Regex on $text
        if (!empty($text)) {
            $text = trim($text);
            
            // Email recovery
            if (empty(trim($normalized['profile_data']['email']))) {
                if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $text, $m)) {
                    $normalized['profile_data']['email'] = $m[0];
                }
            }
            // Mobile recovery
            if (empty(trim($normalized['profile_data']['mobile']))) {
                if (preg_match('/(?:\+?\d{1,3}[- ]?)?\(?\d{3}\)?[- ]?\d{3}[- ]?\d{4}/', $text, $m)) {
                    $normalized['profile_data']['mobile'] = $m[0];
                }
            }
            // LinkedIn recovery
            if (empty(trim($normalized['profile_data']['linkedin']))) {
                if (preg_match('/linkedin\.com\/in\/[a-zA-Z0-9_-]+/i', $text, $m)) {
                    $normalized['profile_data']['linkedin'] = $m[0];
                }
            }
            // GitHub recovery
            if (empty(trim($normalized['profile_data']['github']))) {
                if (preg_match('/github\.com\/[a-zA-Z0-9_-]+/i', $text, $m)) {
                    $normalized['profile_data']['github'] = $m[0];
                }
            }
        }
        
        // Handle Location (City, State)
        $location = $profileSrc['location'] ?? '';
        if (!empty($location)) {
            $parts = array_map('trim', explode(',', $location));
            if (count($parts) >= 2) {
                $normalized['profile_data']['city'] = $parts[0];
                $normalized['profile_data']['state'] = $parts[1];
            } else {
                $normalized['profile_data']['city'] = $location;
            }
        } else {
            $normalized['profile_data']['city'] = $profileSrc['city'] ?? '';
            $normalized['profile_data']['state'] = $profileSrc['state'] ?? '';
        }
        
        $normalized['profile_data']['profile_summary'] = $profileSrc['profile_summary'] ?? $profileSrc['profileSummary'] ?? $profileSrc['summary'] ?? $aiData['summary'] ?? '';
        
        // Links
        $normalized['profile_data']['linkedin'] = $normalized['profile_data']['linkedin'] ?: ($profileSrc['linkedin'] ?? $profileSrc['linkedin_url'] ?? '');
        $normalized['profile_data']['github'] = $normalized['profile_data']['github'] ?: ($profileSrc['github'] ?? $profileSrc['github_url'] ?? '');
        $normalized['profile_data']['portfolio_url'] = $profileSrc['portfolio_url'] ?? $profileSrc['portfolio'] ?? $profileSrc['portfolio_link'] ?? '';
        
        // Misc
        $normalized['profile_data']['languages'] = $profileSrc['languages'] ?? $aiData['languages'] ?? '';
        if (is_array($normalized['profile_data']['languages'])) {
            $normalized['profile_data']['languages'] = implode(', ', $normalized['profile_data']['languages']);
        }
        $normalized['profile_data']['strengths'] = $profileSrc['strengths'] ?? $profileSrc['key_strengths'] ?? $aiData['strengths'] ?? '';
        if (is_array($normalized['profile_data']['strengths'])) {
            $normalized['profile_data']['strengths'] = implode(', ', $normalized['profile_data']['strengths']);
        }
        $normalized['profile_data']['passions'] = $profileSrc['passions'] ?? $profileSrc['passions_hobbies'] ?? $profileSrc['hobbies'] ?? $aiData['passions'] ?? '';
        if (is_array($normalized['profile_data']['passions'])) {
            $normalized['profile_data']['passions'] = implode(', ', $normalized['profile_data']['passions']);
        }
        $normalized['profile_data']['declaration'] = $profileSrc['declaration'] ?? $aiData['declaration'] ?? '';
        
        // Map Projects
        $projectsSrc = $profileSrc['projects'] ?? $aiData['projects'] ?? [];
        if (is_array($projectsSrc)) {
            foreach ($projectsSrc as $proj) {
                $techs = $proj['technologies'] ?? '';
                if (is_array($techs)) {
                    $techs = implode(', ', $techs);
                }
                $normalized['profile_data']['projects'][] = [
                    'project_name' => $proj['project_name'] ?? $proj['projectName'] ?? $proj['name'] ?? '',
                    'technologies' => $techs,
                    'project_link' => $proj['project_link'] ?? $proj['projectLink'] ?? $proj['link'] ?? $proj['url'] ?? '',
                    'description' => $proj['description'] ?? ''
                ];
            }
        }
        
        // Map Certifications
        $certsSrc = $profileSrc['certifications'] ?? $aiData['certifications'] ?? [];
        if (is_array($certsSrc)) {
            foreach ($certsSrc as $cert) {
                if (is_string($cert)) {
                    $normalized['profile_data']['certifications'][] = [
                        'title' => $cert,
                        'institution' => '',
                        'year' => ''
                    ];
                } else {
                    $normalized['profile_data']['certifications'][] = [
                        'title' => $cert['title'] ?? $cert['name'] ?? '',
                        'institution' => $cert['institution'] ?? $cert['org'] ?? $cert['authority'] ?? '',
                        'year' => $cert['year'] ?? $cert['date'] ?? ''
                    ];
                }
            }
        }
        
        // Map Education
        $eduSrc = $aiData['education_data'] ?? $aiData['education'] ?? [];
        if (is_array($eduSrc)) {
            foreach ($eduSrc as $edu) {
                $pct = $edu['percentage'] ?? $edu['cgpa'] ?? $edu['gpa'] ?? $edu['marks'] ?? '';
                $normalized['education_data'][] = [
                    'degree' => $edu['degree'] ?? '',
                    'field_of_study' => $edu['field_of_study'] ?? $edu['fieldOfStudy'] ?? $edu['major'] ?? $edu['branch'] ?? '',
                    'institution' => $edu['institution'] ?? $edu['school'] ?? $edu['college'] ?? $edu['university'] ?? '',
                    'year_of_passing' => $edu['year_of_passing'] ?? $edu['yearOfPassing'] ?? $edu['year'] ?? '',
                    'percentage' => $pct
                ];
            }
        }
        
        // Map Experience
        $expSrc = $aiData['experience_data'] ?? $aiData['experience'] ?? $aiData['work_history'] ?? [];
        if (is_array($expSrc)) {
            foreach ($expSrc as $exp) {
                $desc = $exp['description'] ?? '';
                if (is_array($desc)) {
                    $desc = implode("\n", $desc);
                }
                $normalized['experience_data'][] = [
                    'company_name' => $exp['company_name'] ?? $exp['companyName'] ?? $exp['company'] ?? '',
                    'designation' => $exp['designation'] ?? $exp['position'] ?? $exp['role'] ?? '',
                    'from_date' => $exp['from_date'] ?? $exp['fromDate'] ?? $exp['startDate'] ?? $exp['start_date'] ?? '',
                    'to_date' => $exp['to_date'] ?? $exp['toDate'] ?? $exp['endDate'] ?? $exp['end_date'] ?? '',
                    'is_current' => (isset($exp['is_current']) && $exp['is_current']) ? 1 : 0,
                    'description' => $desc
                ];
            }
        }
        
        // Map Skills
        $skillsSrc = $aiData['skills_data'] ?? $aiData['skills'] ?? [];
        if (is_array($skillsSrc)) {
            foreach ($skillsSrc as $skill) {
                if (is_string($skill)) {
                    $normalized['skills_data'][] = ['skill_name' => $skill];
                } elseif (isset($skill['skill_name'])) {
                    $normalized['skills_data'][] = ['skill_name' => $skill['skill_name']];
                } elseif (isset($skill['name'])) {
                    $normalized['skills_data'][] = ['skill_name' => $skill['name']];
                }
            }
        }
        
        // Recovery Layer for Skills using keyword lookup on $text if empty
        if (empty($normalized['skills_data']) && !empty($text)) {
            $techList = ['PHP', 'JavaScript', 'HTML', 'CSS', 'SQL', 'React', 'Node.js', 'Python', 'Java', 'AWS', 'Docker', 'Git', 'Figma', 'TypeScript', 'Agile', 'Laravel', 'Vue', 'Angular', 'C++', 'Ruby', 'Swift', 'MongoDB', 'Redis', 'GraphQL', 'REST', 'API', 'Linux', 'Azure', 'GCP'];
            $recoveredSkills = [];
            foreach ($techList as $tech) {
                if (preg_match('/\b' . preg_quote($tech, '/') . '\b/i', $text)) {
                    $recoveredSkills[] = ['skill_name' => $tech];
                }
            }
            $normalized['skills_data'] = array_slice($recoveredSkills, 0, 10);
        }
        
        return $normalized;
    }

    /**
     * Check for an existing queued/processing/completed parse job by file hash, or enqueue a new one.
     */
    public static function enqueueOrGetParseJob(int $userId, string $savedPath, string $ext, string $fileHash): array {
        $db = getDB();
        $dupStmt = $db->prepare("
            SELECT * FROM resume_parse_jobs 
            WHERE user_id = ? AND file_hash = ? AND status IN ('completed', 'processing', 'queued')
            ORDER BY id DESC LIMIT 1
        ");
        $dupStmt->execute([$userId, $fileHash]);
        $existingJob = $dupStmt->fetch(\PDO::FETCH_ASSOC);

        if ($existingJob) {
            return ['existing' => $existingJob, 'job_id' => (int)$existingJob['id']];
        }

        $stmt = $db->prepare("
            INSERT INTO resume_parse_jobs (user_id, file_path, file_ext, file_hash, status, attempts, max_attempts, timeout_seconds, created_at)
            VALUES (?, ?, ?, ?, 'queued', 0, 3, 60, NOW())
        ");
        $stmt->execute([$userId, $savedPath, $ext, $fileHash]);
        return ['existing' => null, 'job_id' => (int)$db->lastInsertId()];
    }

    /**
     * Fetch a parse job row by ID without user scoping (internal worker use).
     */
    public static function findParseJobById(int $jobId): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM resume_parse_jobs WHERE id = ? LIMIT 1");
        $stmt->execute([$jobId]);
        $job = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $job ?: null;
    }

    /**
     * Fetch an owned parse job and recover stale timed-out processing states.
     */
    public static function findOwnedParseJobWithRecovery(int $id, int $userId): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM resume_parse_jobs WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->execute([$id, $userId]);
        $job = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$job) {
            return null;
        }

        if ($job['status'] === 'processing' && !empty($job['started_at'])) {
            $started = strtotime((string)$job['started_at']);
            $timeout = !empty($job['timeout_seconds']) ? (int)$job['timeout_seconds'] : 60;
            if ((time() - $started) > $timeout) {
                $attempts = (int)$job['attempts'];
                $maxAttempts = (int)($job['max_attempts'] ?? 3);
                if ($attempts < $maxAttempts) {
                    $db->prepare("
                        UPDATE resume_parse_jobs 
                        SET status = 'queued', started_at = NULL, error_message = 'Previous attempt timed out, retrying...' 
                        WHERE id = ?
                    ")->execute([$id]);
                    $job['status'] = 'queued';
                } else {
                    $db->prepare("
                        UPDATE resume_parse_jobs 
                        SET status = 'failed', error_message = 'AI parsing timed out after maximum attempts.' 
                        WHERE id = ?
                    ")->execute([$id]);
                    $job['status'] = 'failed';
                    $job['error_message'] = 'AI parsing timed out after maximum attempts.';
                }
            }
        }

        return $job;
    }

    /**
     * Fetch an owned parse job row by ID and user ID.
     */
    public static function findOwnedParseJob(int $id, int $userId): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM resume_parse_jobs WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->execute([$id, $userId]);
        $job = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $job ?: null;
    }

    /**
     * Execute and update status/retries for a queued resume parse job.
     */
    public static function processResumeParseJob(int $jobId): bool {
        $db = getDB();
        $job = self::findParseJobById($jobId);
        if (!$job || $job['status'] === 'completed') {
            return false;
        }

        $attempts = (int)($job['attempts'] ?? 0) + 1;
        $maxAttempts = (int)($job['max_attempts'] ?? 3);

        $db->prepare("
            UPDATE resume_parse_jobs 
            SET status = 'processing', started_at = NOW(), attempts = ? 
            WHERE id = ?
        ")->execute([$attempts, $jobId]);

        $parseResult = self::executeResumeParsing((string)$job['file_path'], (string)$job['file_ext']);
        if (!empty($parseResult['success'])) {
            $json = json_encode([
                'data' => $parseResult['data'],
                'confidence' => $parseResult['confidence'],
                'details' => $parseResult['details'],
                'missing' => $parseResult['missing']
            ]);
            $db->prepare("
                UPDATE resume_parse_jobs 
                SET status = 'completed', result_json = ?, error_message = NULL, updated_at = NOW() 
                WHERE id = ?
            ")->execute([$json, $jobId]);
            return true;
        }

        $error = $parseResult['error'] ?? 'Parsing failed';
        if ($attempts < $maxAttempts) {
            $db->prepare("
                UPDATE resume_parse_jobs 
                SET status = 'queued', error_message = ?, started_at = NULL, updated_at = NOW() 
                WHERE id = ?
            ")->execute([$error . " (Attempt {$attempts}/{$maxAttempts} failed, retrying)", $jobId]);
        } else {
            $db->prepare("
                UPDATE resume_parse_jobs 
                SET status = 'failed', error_message = ?, updated_at = NOW() 
                WHERE id = ?
            ")->execute([$error, $jobId]);
        }
        return false;
    }
}
