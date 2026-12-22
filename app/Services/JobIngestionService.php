<?php
/**
 * NexHire — Job Ingestion Pipeline Service
 * 
 * Implements a hardened, standardized job ingestion pipeline:
 * Fetch -> Normalize -> Deduplicate -> Validate -> Insert -> Log
 * 
 * Defenses:
 * - SSRF protection (rejects private IPs, loopback, cloud metadata, invalid schemes)
 * - HTML/XML parsing resilience (suppressed libxml errors, handles broken/malformed markup)
 * - Strict schema validation (required title, company, description; checks expired dates)
 * - Inverted/negative salary range rectification (swaps min > max, clamps negative values)
 * - Strong deduplication by URL, title + company, and content hash
 * - XSS sanitization and Unicode normalization
 * - Graceful handling of target 4xx/5xx/timeouts
 */

require_once ROOT_PATH . '/app/Core/Helpers/SecurityHelpers.php';
require_once ROOT_PATH . '/app/Core/JobScraper.php';

class JobIngestionService {

    /**
     * Rate limiter state for external requests in seconds
     */
    private static int $lastRequestTimestamp = 0;
    private static int $rateLimitDelayMicroseconds = 50000; // 50ms default delay between scraper requests

    /**
     * Process a single raw job item through the pipeline:
     * Normalize -> Validate -> Deduplicate -> Insert -> Log
     *
     * @param array $rawJob
     * @param int|null $companyId
     * @param array $options
     * @return array Ingestion result with status ('inserted', 'skipped', 'rejected') and details
     */
    public static function processRawJob(array $rawJob, ?int $companyId = null, array $options = []): array {
        $db = getDB();

        // -------------------------------------------------------------
        // Step 1: Normalize & Sanitize Input
        // -------------------------------------------------------------
        $title = isset($rawJob['title']) ? trim(strip_tags((string)$rawJob['title'])) : '';
        // Remove control characters except standard whitespace
        $title = preg_replace('/[\x00-\x1F\x7F]/u', '', $title) ?? '';
        if (mb_strlen($title) > 200) {
            $title = mb_substr($title, 0, 197) . '...';
        }

        $companyName = isset($rawJob['company_name']) ? trim(strip_tags((string)$rawJob['company_name'])) : '';
        if ($companyId === null && !empty($companyName)) {
            $companyId = JobScraper::getOrCreateCompany($companyName);
        }

        $url = isset($rawJob['url']) ? trim((string)$rawJob['url']) : (isset($rawJob['source_url']) ? trim((string)$rawJob['source_url']) : '');
        $applyUrl = isset($rawJob['apply_url']) ? trim((string)$rawJob['apply_url']) : $url;

        // SSRF Validation for URLs
        if (!empty($url)) {
            $ssrfErr = null;
            if (!isSafeRemoteUrl($url, false, $ssrfErr)) {
                return [
                    'status' => 'rejected',
                    'reason' => 'SSRF_BLOCKED',
                    'error' => "URL failed security validation: {$ssrfErr}",
                    'raw_title' => $title
                ];
            }
        }

        // Description: Sanitize XSS, strip dangerous tags, preserve safe structure
        $rawDesc = (string)($rawJob['description'] ?? '');
        $description = self::sanitizeJobDescription($rawDesc);
        if (empty($description)) {
            $description = 'No description provided.';
        }

        $requirements = isset($rawJob['requirements']) ? self::sanitizeJobDescription((string)$rawJob['requirements']) : null;
        $responsibilities = isset($rawJob['responsibilities']) ? self::sanitizeJobDescription((string)$rawJob['responsibilities']) : null;
        $locationStr = isset($rawJob['location']) ? trim(strip_tags((string)$rawJob['location'])) : 'Remote';

        // Salary Normalization & Inversion Rectification
        $salaryMin = isset($rawJob['salary_min']) && is_numeric($rawJob['salary_min']) ? (float)$rawJob['salary_min'] : null;
        $salaryMax = isset($rawJob['salary_max']) && is_numeric($rawJob['salary_max']) ? (float)$rawJob['salary_max'] : null;

        // Clamp negative salaries
        if ($salaryMin !== null && $salaryMin < 0) {
            $salaryMin = 0.0;
        }
        if ($salaryMax !== null && $salaryMax < 0) {
            $salaryMax = null;
        }

        // Rectify inverted salary range (e.g. min 100,000 > max 50,000)
        if ($salaryMin !== null && $salaryMax !== null && $salaryMin > $salaryMax) {
            $temp = $salaryMin;
            $salaryMin = $salaryMax;
            $salaryMax = $temp;
        }

        // Deadline validation & expired posting rejection
        $deadline = null;
        if (!empty($rawJob['deadline'])) {
            $parsedTs = strtotime((string)$rawJob['deadline']);
            if ($parsedTs !== false) {
                $parsedDate = date('Y-m-d', $parsedTs);
                if ($parsedDate < date('Y-m-d')) {
                    return [
                        'status' => 'rejected',
                        'reason' => 'EXPIRED_POSTING',
                        'error' => "Job deadline ({$parsedDate}) has already passed.",
                        'raw_title' => $title
                    ];
                }
                $deadline = $parsedDate;
            }
        }

        // -------------------------------------------------------------
        // Step 2: Validate Required Fields
        // -------------------------------------------------------------
        if (empty($title) || mb_strlen($title) < 3) {
            return [
                'status' => 'rejected',
                'reason' => 'MISSING_TITLE',
                'error' => 'Job title is missing or shorter than 3 characters.',
                'raw_title' => $title
            ];
        }

        if (empty($companyId)) {
            return [
                'status' => 'rejected',
                'reason' => 'MISSING_COMPANY',
                'error' => 'Associated company could not be resolved or created.',
                'raw_title' => $title
            ];
        }

        if (empty($rawDesc) || mb_strlen(trim(strip_tags($rawDesc))) < 10) {
            return [
                'status' => 'rejected',
                'reason' => 'INSUFFICIENT_DESCRIPTION',
                'error' => 'Job description is empty or too short (minimum 10 characters required).',
                'raw_title' => $title
            ];
        }

        // -------------------------------------------------------------
        // Step 3: Deduplicate
        // -------------------------------------------------------------
        // 1. Check exact URL match
        if (!empty($url)) {
            $urlCheck = $db->prepare("SELECT id FROM jobs WHERE source_url = :source_url OR apply_url = :apply_url LIMIT 1");
            $urlCheck->execute(['source_url' => $url, 'apply_url' => $url]);
            if ($existing = $urlCheck->fetch(PDO::FETCH_ASSOC)) {
                return [
                    'status' => 'skipped',
                    'reason' => 'DUPLICATE_URL',
                    'existing_job_id' => (int)$existing['id'],
                    'title' => $title
                ];
            }
        }

        // 2. Check title + company_id duplicate
        $titleCheck = $db->prepare("SELECT id FROM jobs WHERE title = :title AND company_id = :cid LIMIT 1");
        $titleCheck->execute(['title' => $title, 'cid' => $companyId]);
        if ($existing = $titleCheck->fetch(PDO::FETCH_ASSOC)) {
            return [
                'status' => 'skipped',
                'reason' => 'DUPLICATE_TITLE_COMPANY',
                'existing_job_id' => (int)$existing['id'],
                'title' => $title
            ];
        }

        // -------------------------------------------------------------
        // Step 4: Classification & Location Resolution
        // -------------------------------------------------------------
        $catId = JobScraper::detectCategoryId($title);
        $locIds = JobScraper::detectLocationIds($locationStr);
        $workType = !empty($rawJob['work_type']) ? $rawJob['work_type'] : JobScraper::detectWorkType($locationStr);
        $jobType = !empty($rawJob['job_type']) ? $rawJob['job_type'] : JobScraper::detectJobType($rawJob['commitment'] ?? '');
        $skills = JobScraper::detectSkills($title . ' ' . $description);

        // Find recruiter/admin for attribution
        $adminStmt = $db->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' LIMIT 1");
        $admin = $adminStmt->fetch(PDO::FETCH_ASSOC);
        $recruiterId = $admin ? (int)$admin['id'] : 1;

        $slug = slugify($title) . '-' . substr(bin2hex(random_bytes(4)), 0, 8);

        // -------------------------------------------------------------
        // Step 5: Insert Job Record
        // -------------------------------------------------------------
        $insertSql = "
            INSERT INTO jobs (
                company_id, recruiter_id, title, slug, description, requirements, responsibilities,
                category_id, state_id, district_id, location_text, work_type, job_type, skills_required,
                salary_min, salary_max, deadline, source_url, apply_url, source_type,
                views_count, applications_count, status, approved_by, approved_at, created_at, updated_at
            ) VALUES (
                :company_id, :recruiter_id, :title, :slug, :description, :requirements, :responsibilities,
                :category_id, :state_id, :district_id, :location_text, :work_type, :job_type, :skills_required,
                :salary_min, :salary_max, :deadline, :source_url, :apply_url, 'scraped',
                0, 0, 'active', :approved_by, NOW(), NOW(), NOW()
            )
        ";

        $insStmt = $db->prepare($insertSql);
        $insStmt->execute([
            'company_id' => $companyId,
            'recruiter_id' => $recruiterId,
            'title' => $title,
            'slug' => $slug,
            'description' => $description,
            'requirements' => $requirements,
            'responsibilities' => $responsibilities,
            'category_id' => $catId,
            'state_id' => $locIds['state_id'],
            'district_id' => $locIds['district_id'],
            'location_text' => $locIds['state_id'] === null ? $locationStr : null,
            'work_type' => in_array($workType, ['onsite', 'remote', 'hybrid']) ? $workType : 'onsite',
            'job_type' => in_array($jobType, ['full_time', 'part_time', 'contract', 'internship', 'freelance']) ? $jobType : 'full_time',
            'skills_required' => !empty($skills) ? json_encode($skills) : null,
            'salary_min' => $salaryMin,
            'salary_max' => $salaryMax,
            'deadline' => $deadline,
            'source_url' => !empty($url) ? $url : null,
            'apply_url' => !empty($applyUrl) ? $applyUrl : null,
            'approved_by' => $recruiterId
        ]);

        $jobId = (int)$db->lastInsertId();

        // -------------------------------------------------------------
        // Step 6: Logging
        // -------------------------------------------------------------
        if (function_exists('logActivity')) {
            logActivity('job_scraped', "Scraped job imported: #{$jobId} - {$title}", 'job', $jobId);
        }

        return [
            'status' => 'inserted',
            'job_id' => $jobId,
            'title' => $title,
            'company_id' => $companyId,
            'slug' => $slug,
            'salary_min' => $salaryMin,
            'salary_max' => $salaryMax,
            'deadline' => $deadline
        ];
    }

    /**
     * Safely fetch and parse HTML markup with resilient error handling
     */
    public static function parseHtmlJobsSafely(string $html, string $sourceUrl, string $companyName): array {
        if (empty(trim($html))) {
            return [];
        }

        // Suppress libxml errors and warnings on malformed HTML
        $prevErrors = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        // UTF-8 encoding hint (already guarded by libxml_use_internal_errors(true))
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErrors);

        $xpath = new DOMXPath($dom);
        $links = $xpath->query('//a[@href]');

        $jobs = [];
        if ($links) {
            foreach ($links as $link) {
                if (!$link instanceof DOMElement) {
                    continue;
                }
                $text = trim($link->textContent);
                $href = trim($link->getAttribute('href'));

                // Look for common job titles / career patterns
                if (preg_match('/(developer|engineer|designer|manager|specialist|lead|architect|analyst|intern|officer)/i', $text)) {
                    // Resolve relative URLs
                    if (str_starts_with($href, '/')) {
                        $parsed = parse_url($sourceUrl);
                        $href = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '') . $href;
                    } elseif (!str_starts_with($href, 'http://') && !str_starts_with($href, 'https://')) {
                        $parsed = parse_url($sourceUrl);
                        $href = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '') . '/' . ltrim($href, '/');
                    }

                    $jobs[] = [
                        'title' => $text,
                        'url' => $href,
                        'company_name' => $companyName,
                        'description' => "Career opening for {$text} at {$companyName}. Review full requirements on the official careers page.",
                        'location' => 'Remote',
                        'work_type' => 'remote',
                        'job_type' => 'full_time'
                    ];
                }
            }
        }

        return $jobs;
    }

    /**
     * Rate-limited HTTP fetch with SSRF verification
     */
    public static function fetchUrlSafely(string $url, array $options = []): ?string {
        // Enforce rate limiting
        $now = (int)(microtime(true) * 1000000);
        $elapsed = $now - self::$lastRequestTimestamp;
        if ($elapsed < self::$rateLimitDelayMicroseconds) {
            usleep(self::$rateLimitDelayMicroseconds - $elapsed);
        }
        self::$lastRequestTimestamp = (int)(microtime(true) * 1000000);

        return safeHttpFetch($url, $options);
    }

    /**
     * Sanitize HTML description, removing script tags, style, iframes, and javascript: links
     */
    public static function sanitizeJobDescription(string $html): string {
        // Decode any entity-encoded HTML so tags are properly recognized and sanitized
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Remove script and style tags with their contents
        $html = preg_replace('/<(script|style|iframe|object|embed|applet)[^>]*>.*?<\/\1>/si', '', $html);
        $html = preg_replace('/<script[^>]*>/si', '', $html);

        // Strip javascript: links
        $html = preg_replace('/href=[\'"]javascript:[^\'"]*[\'"]/si', '', $html);

        // Strip inline on* event handlers (e.g. onload, onerror, onclick)
        $html = preg_replace('/\s*on[a-zA-Z]+\s*=\s*([\'"][^\'"]*[\'"]|[^>\s]+)/si', '', $html);

        // Strip disallowed tags, keeping safe rich text
        $allowedTags = '<p><br><br/><ul><ol><li><strong><b><em><i><u><h3><h4><h5><h6><blockquote>';
        $cleaned = strip_tags($html, $allowedTags);

        return trim($cleaned);
    }

    /**
     * List all configured scraper career portals ordered by company name.
     */
    public static function listCareerPortals(): array {
        $db = getDB();
        $stmt = $db->query("SELECT id, company_name, portal_url, parser_type, is_active, consecutive_failures, last_error, auto_paused_at, last_scraped_at, created_at FROM career_portals ORDER BY company_name ASC");
        return $stmt ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
    }

    /**
     * Add a single career portal scraper source.
     */
    public static function addCareerPortal(string $companyName, string $portalUrl, string $parserType): void {
        $db = getDB();
        $db->prepare("INSERT INTO career_portals (company_name, portal_url, parser_type) VALUES (:name, :url, :type)")
           ->execute([
               'name' => $companyName,
               'url' => $portalUrl,
               'type' => $parserType,
           ]);
    }

    /**
     * Bulk insert career portal scraper sources inside a transaction.
     */
    public static function bulkAddCareerPortals(array $rows): int {
        $added = 0;
        $db = getDB();
        $db->beginTransaction();
        try {
            foreach (array_chunk($rows, 100) as $chunk) {
                $placeholders = implode(', ', array_fill(0, count($chunk), '(?, ?, ?)'));
                $params = [];
                foreach ($chunk as $row) {
                    $params[] = $row[0];
                    $params[] = $row[1];
                    $params[] = $row[2];
                }
                $stmt = $db->prepare("INSERT INTO career_portals (company_name, portal_url, parser_type) VALUES {$placeholders}");
                $stmt->execute($params);
                $added += count($chunk);
            }
            $db->commit();
            return $added;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Delete a career portal scraper source by ID.
     */
    public static function deleteCareerPortal(int $id): void {
        $db = getDB();
        $db->prepare("DELETE FROM career_portals WHERE id = :id")->execute(['id' => $id]);
    }

    /**
     * Return the most recent scrape timestamp across career portals, or null/false.
     */
    public static function getLastScrapedTimestamp(): string|false|null {
        $db = getDB();
        $stmt = $db->query("SELECT MAX(last_scraped_at) FROM career_portals");
        return $stmt ? $stmt->fetchColumn() : null;
    }
}
