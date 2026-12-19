<?php
/**
 * NexHire - Job Scraper Engine
 * Fetches and parses job openings from Lever, Greenhouse, RSS feeds, and HTML
 */

class JobScraper {
    public const MAX_CONSECUTIVE_FAILURES = 3;

    /**
     * Check once per process whether career_portals has failure tracking columns.
     */
    private static function hasPortalFailureColumns(PDO $db): bool {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        try {
            $col = $db->query("SHOW COLUMNS FROM career_portals LIKE 'consecutive_failures'")->fetch();
            $cached = (bool)$col;
        } catch (\Throwable $e) {
            error_log('JobScraper::hasPortalFailureColumns check failed: ' . $e->getMessage());
            $cached = false;
        }
        return $cached;
    }

    /**
     * Record a portal scrape failure; auto-pause after MAX_CONSECUTIVE_FAILURES and alert admin.
     *
     * @return array{failures: int, auto_paused: bool}
     */
    public static function recordPortalFailure(int $portalId, string $companyName, string $errorMsg, ?PDO $db = null): array {
        $db = $db ?? getDB();
        $cleanErr = mb_substr(trim($errorMsg), 0, 480);
        $failures = 1;
        $autoPaused = false;

        if ($portalId > 0 && self::hasPortalFailureColumns($db)) {
            $stmt = $db->prepare("SELECT consecutive_failures, is_active FROM career_portals WHERE id = ? LIMIT 1");
            $stmt->execute([$portalId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $failures = ((int)($row['consecutive_failures'] ?? 0)) + 1;
                if ($failures >= self::MAX_CONSECUTIVE_FAILURES) {
                    $autoPaused = true;
                    $db->prepare("UPDATE career_portals SET consecutive_failures = ?, last_error = ?, is_active = 0, auto_paused_at = NOW() WHERE id = ?")
                       ->execute([$failures, $cleanErr, $portalId]);
                } else {
                    $db->prepare("UPDATE career_portals SET consecutive_failures = ?, last_error = ? WHERE id = ?")
                       ->execute([$failures, $cleanErr, $portalId]);
                }
            }
        } elseif ($portalId > 0 && class_exists('Cache')) {
            $cacheKey = 'scraper_fail_cnt_' . $portalId;
            $failures = ((int)Cache::get($cacheKey, 0)) + 1;
            Cache::set($cacheKey, $failures, 86400 * 7);
            if ($failures >= self::MAX_CONSECUTIVE_FAILURES) {
                $autoPaused = true;
                $db->prepare("UPDATE career_portals SET is_active = 0 WHERE id = ?")->execute([$portalId]);
            }
        }

        if ($autoPaused) {
            error_log("[JobScraper] Auto-paused source '{$companyName}' (#{$portalId}) after {$failures} consecutive failures: {$cleanErr}");
            try {
                if (class_exists('Notification')) {
                    (new Notification())->sendToAdmins(
                        'Scraper Auto-Paused',
                        "Career source '{$companyName}' was automatically paused after {$failures} consecutive failures ({$cleanErr}).",
                        'system_alert',
                        '/admin/scrapers',
                        'fa-exclamation-triangle'
                    );
                }
            } catch (\Throwable $ne) {
                error_log('[JobScraper] Failed to dispatch admin alert: ' . $ne->getMessage());
            }
        }

        return ['failures' => $failures, 'auto_paused' => $autoPaused];
    }

    /**
     * Reset failure tracking counters when a portal scrape succeeds.
     */
    public static function resetPortalFailures(int $portalId, ?PDO $db = null): void {
        if ($portalId <= 0) return;
        $db = $db ?? getDB();
        if (self::hasPortalFailureColumns($db)) {
            $db->prepare("UPDATE career_portals SET last_scraped_at = NOW(), consecutive_failures = 0, last_error = NULL, auto_paused_at = NULL WHERE id = ?")
               ->execute([$portalId]);
        } else {
            $db->prepare("UPDATE career_portals SET last_scraped_at = NOW() WHERE id = ?")->execute([$portalId]);
            if (class_exists('Cache')) {
                Cache::forget('scraper_fail_cnt_' . $portalId);
            }
        }
    }

    /**
     * Run all active scrapers
     * @return array Summary of scraped listings
     */
    public static function runAll(): array {
        $db = getDB();
        // Auto-close expired jobs whose deadline has passed
        $db->exec("UPDATE jobs SET status = 'expired' WHERE status = 'active' AND deadline IS NOT NULL AND deadline < CURDATE()");
        
        $stmt = $db->query("SELECT * FROM career_portals WHERE is_active = 1");
        $portals = $stmt->fetchAll();
        
        $results = [
            'total_processed' => 0,
            'total_added' => 0,
            'paused_sources' => 0,
            'details' => []
        ];

        foreach ($portals as $portal) {
            $portalId = (int)($portal['id'] ?? 0);
            try {
                $count = self::scrapePortal($portal);
                $results['total_processed']++;
                $results['total_added'] += $count;
                self::resetPortalFailures($portalId, $db);
                $results['details'][] = [
                    'company' => $portal['company_name'],
                    'url' => $portal['portal_url'],
                    'added' => $count,
                    'status' => 'success'
                ];
            } catch (\Throwable $e) {
                error_log("Scraper Error for {$portal['company_name']}: " . $e->getMessage());
                $failOutcome = self::recordPortalFailure($portalId, (string)$portal['company_name'], $e->getMessage(), $db);
                if (!empty($failOutcome['auto_paused'])) {
                    $results['paused_sources']++;
                }
                $results['details'][] = [
                    'company' => $portal['company_name'],
                    'url' => $portal['portal_url'],
                    'added' => 0,
                    'status' => 'error',
                    'failures' => $failOutcome['failures'],
                    'auto_paused' => $failOutcome['auto_paused'],
                    'error' => $e->getMessage()
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Scrape a single portal source
     */
    public static function scrapePortal(array $portal): int {
        $companyName = $portal['company_name'];
        $url = $portal['portal_url'];
        $type = $portal['parser_type'];
        
        // Find or create company
        $companyId = self::getOrCreateCompany($companyName);
        
        $jobs = [];
        switch ($type) {
            case 'lever':
                $jobs = self::fetchLeverJobs($url);
                break;
            case 'greenhouse':
                $jobs = self::fetchGreenhouseJobs($url);
                break;
            case 'rss':
                $jobs = self::fetchRssJobs($url);
                break;
            case 'generic_html':
                $jobs = self::fetchHtmlJobs($companyName, $url);
                break;
        }
        
        return self::importJobs($companyId, $jobs);
    }
    
    /**
     * Get company ID or create new company
     */
    public static function getOrCreateCompany(string $name): int {
        $db = getDB();
        $slug = slugify($name);
        
        $stmt = $db->prepare("SELECT id FROM companies WHERE slug = :slug LIMIT 1");
        $stmt->execute(['slug' => $slug]);
        $company = $stmt->fetch();
        
        if ($company) {
            return (int) $company['id'];
        }
        
        $stmt = $db->prepare("INSERT INTO companies (name, slug, industry, description, is_verified, status) VALUES (:name, :slug, 'Technology', :desc, 0, 'active')");
        $stmt->execute([
            'name' => $name,
            'slug' => $slug,
            'desc' => "Scraped openings from {$name}'s official career board."
        ]);
        
        return (int) $db->lastInsertId();
    }
    
    /**
     * Parse Lever listings JSON
     */
    private static function fetchLeverJobs(string $companySlug): array {
        $apiUrl = "https://api.lever.co/v0/postings/" . trim($companySlug);
        $json = self::httpGet($apiUrl);
        if ($json === null || trim($json) === '') {
            throw new \RuntimeException("Empty or failed HTTP response from Lever API ({$companySlug}).");
        }
        
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new \RuntimeException("Invalid JSON returned by Lever API ({$companySlug}).");
        }
        
        $jobs = [];
        foreach ($data as $post) {
            if (!isset($post['title']) || !isset($post['hostedUrl'])) {
                continue;
            }
            $location = $post['categories']['location'] ?? 'Remote';
            $description = $post['descriptionPlain'] ?? ($post['description'] ?? '');
            
            $jobs[] = [
                'title' => $post['title'],
                'url' => $post['hostedUrl'],
                'description' => $description,
                'requirements' => $post['additionalPlain'] ?? '',
                'responsibilities' => $post['lists'][0]['content'] ?? '',
                'location' => $location,
                'job_type' => self::detectJobType($post['categories']['commitment'] ?? ''),
                'work_type' => self::detectWorkType($location)
            ];
        }
        return $jobs;
    }
    
    /**
     * Parse Greenhouse listings JSON
     */
    private static function fetchGreenhouseJobs(string $boardToken): array {
        $apiUrl = "https://boards-api.greenhouse.io/v1/boards/" . trim($boardToken) . "/jobs?content=true";
        $json = self::httpGet($apiUrl);
        if ($json === null || trim($json) === '') {
            throw new \RuntimeException("Empty or failed HTTP response from Greenhouse API ({$boardToken}).");
        }
        
        $data = json_decode($json, true);
        if (!isset($data['jobs']) || !is_array($data['jobs'])) {
            throw new \RuntimeException("Unexpected Greenhouse schema (missing 'jobs' array) for {$boardToken}.");
        }
        
        $jobs = [];
        foreach ($data['jobs'] as $post) {
            $location = $post['location']['name'] ?? 'Remote';
            
            $jobs[] = [
                'title' => $post['title'],
                'url' => $post['absolute_url'],
                'description' => $post['content'] ?? '',
                'requirements' => '',
                'responsibilities' => '',
                'location' => $location,
                'job_type' => 'full_time',
                'work_type' => self::detectWorkType($location)
            ];
        }
        return $jobs;
    }
    
    /**
     * Parse RSS XML feeds
     */
    private static function fetchRssJobs(string $feedUrl): array {
        $xmlStr = self::httpGet($feedUrl);
        if ($xmlStr === null || trim($xmlStr) === '') {
            throw new \RuntimeException("Empty or unreachable RSS feed ({$feedUrl}).");
        }
        
        try {
            libxml_use_internal_errors(true);
            $xml = new SimpleXMLElement($xmlStr);
            libxml_clear_errors();
        } catch (Exception $e) {
            libxml_clear_errors();
            throw new \RuntimeException("Malformed RSS/Atom XML at {$feedUrl}: " . $e->getMessage());
        }
        
        $jobs = [];
        $items = $xml->xpath('//item');
        if (empty($items)) {
            $items = $xml->xpath('//entry'); // Atom support
        }
        
        foreach ($items as $item) {
            $title = trim(preg_replace('/\s+/', ' ', (string) $item->title));
            $link = trim((string) $item->link);
            if (empty($link) && isset($item->link['href'])) {
                $link = (string) $item->link['href'];
            }
            $description = (string) ($item->description ?? ($item->content ?? ($item->summary ?? '')));
            
            $jobs[] = [
                'title' => $title,
                'url' => $link,
                'description' => strip_tags($description),
                'requirements' => '',
                'responsibilities' => '',
                'location' => 'Remote',
                'job_type' => 'full_time',
                'work_type' => 'remote'
            ];
        }
        return $jobs;
    }
    
    /**
     * Simple HTML crawling fallback
     */
    private static function fetchHtmlJobs(string $companyName, string $pageUrl): array {
        $html = self::httpGet($pageUrl);
        if ($html === null || trim($html) === '') {
            throw new \RuntimeException("Empty or unreachable career HTML page ({$pageUrl}).");
        }
        
        // Find anchor links containing common job terms
        preg_match_all('/<a[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $html, $matches);
        
        $jobs = [];
        if (!empty($matches[1])) {
            foreach ($matches[1] as $i => $link) {
                $text = trim(strip_tags($matches[2][$i]));
                // Filter anchors representing career postings (e.g. contains Developer, Engineer, Manager, Specialist)
                if (preg_match('/(developer|engineer|designer|manager|specialist|lead|architect|analyst)/i', $text)) {
                    // Normalize relative link URLs
                    if (str_starts_with($link, '/')) {
                        $parsed = parse_url($pageUrl);
                        $link = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '') . $link;
                    }
                    
                    $jobs[] = [
                        'title' => $text,
                        'url' => $link,
                        'description' => "Apply on the {$companyName} careers portal.",
                        'requirements' => '',
                        'responsibilities' => '',
                        'location' => 'Remote',
                        'job_type' => 'full_time',
                        'work_type' => 'remote'
                    ];
                }
            }
        }
        return array_slice($jobs, 0, 15); // limit to 15 html scraped jobs per run
    }
    
    /**
     * Import parsed listings into the local DB
     */
    private static function importJobs(int $companyId, array $jobs): int {
        require_once ROOT_PATH . '/app/Services/JobIngestionService.php';
        $added = 0;
        foreach ($jobs as $job) {
            $res = JobIngestionService::processRawJob($job, $companyId);
            if ($res['status'] === 'inserted') {
                $added++;
            }
        }
        return $added;
    }
    
    /**
     * Detect matching Category ID
     */
    public static function detectCategoryId(string $title): int {
        $title = strtolower($title);
        if (preg_match('/(marketing|seo|brand|copywriter)/i', $title)) return 2; // Marketing
        if (preg_match('/(sales|account executive|business development)/i', $title)) return 3; // Sales
        if (preg_match('/(finance|accountant|analyst|audit)/i', $title)) return 4; // Finance
        if (preg_match('/(hr|recruiter|human resources|talent)/i', $title)) return 5; // HR
        if (preg_match('/(design|ux|ui|illustrator|creative|figma)/i', $title)) return 7; // Design
        if (preg_match('/(developer|engineer|software|coder|programmer|architect|tech|qa|test)/i', $title)) return 1; // IT
        return 15; // Others
    }
    
    /**
     * Detect matching location hierarchy IDs from a location string
     * Returns ['state_id' => int|null, 'district_id' => int|null]
     */
    public static function detectLocationIds(string $locationStr): array {
        $locationStr = strtolower(trim($locationStr));
        $db = getDB();
        $result = ['state_id' => null, 'district_id' => null];
        
        // Try to match district first (more specific)
        static $districts = null;
        if ($districts === null) {
            $districts = $db->query("SELECT d.id, d.name, d.state_id FROM districts d")->fetchAll();
        }
        foreach ($districts as $d) {
            if (str_contains($locationStr, strtolower($d['name']))) {
                $result['district_id'] = (int)$d['id'];
                $result['state_id'] = (int)$d['state_id'];
                return $result;
            }
        }
        
        // Fall back to state match
        static $states = null;
        if ($states === null) {
            $states = $db->query("SELECT id, name FROM states")->fetchAll();
        }
        foreach ($states as $s) {
            if (str_contains($locationStr, strtolower($s['name']))) {
                $result['state_id'] = (int)$s['id'];
                return $result;
            }
        }
        
        return $result;
    }
    
    /**
     * Detect job type (full_time, part_time, internship, contract)
     */
    public static function detectJobType(string $commitment): string {
        $commitment = strtolower($commitment);
        if (str_contains($commitment, 'part')) return 'part_time';
        if (str_contains($commitment, 'intern') || str_contains($commitment, 'co-op')) return 'internship';
        if (str_contains($commitment, 'contract') || str_contains($commitment, 'temp')) return 'contract';
        if (str_contains($commitment, 'freelance')) return 'freelance';
        return 'full_time';
    }
    
    /**
     * Detect work mode (onsite, remote, hybrid)
     */
    public static function detectWorkType(string $location): string {
        $location = strtolower($location);
        if (str_contains($location, 'remote') || str_contains($location, 'anywhere') || str_contains($location, 'wfh')) return 'remote';
        if (str_contains($location, 'hybrid') || str_contains($location, 'flexible')) return 'hybrid';
        return 'onsite';
    }
    
    /**
     * Extract key skills from title/desc
     */
    public static function detectSkills(string $text): array {
        $text = strtolower($text);
        $skillsList = ['php', 'laravel', 'javascript', 'react', 'vue', 'node', 'python', 'java', 'sql', 'mysql', 'css', 'html', 'figma', 'aws', 'docker', 'git', 'c++', 'ruby', 'swift', 'typescript'];
        
        $detected = [];
        foreach ($skillsList as $skill) {
            if (preg_match('/\b' . preg_quote($skill, '/') . '\b/i', $text)) {
                $detected[] = ucfirst($skill);
            }
        }
        return $detected;
    }
    
    /**
     * Helper: GET HTTP Request
     */
    private static function httpGet(string $url): ?string {
        return safeHttpFetch($url, ['timeout' => 15]);
    }
}
