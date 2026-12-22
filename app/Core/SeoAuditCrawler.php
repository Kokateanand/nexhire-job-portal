<?php
/**
 * NexHire - Technical SEO Audit Crawler Engine
 * Safe, rate-limited internal crawler that audits HTML, status codes,
 * heading hierarchy, meta tags, image alt text, broken links, redirect chains,
 * sitemap inclusion/noindex conflicts, and structured data.
 * 
 * Optimized for shared hosting (Hostinger) with chunked execution and execution time guards.
 */

require_once __DIR__ . '/SeoService.php';
require_once __DIR__ . '/IndexingService.php';

class SeoAuditCrawler {

    /**
     * Discover all public portal URLs eligible for technical auditing
     * 
     * @return array List of URL paths
     */
    public static function discoverPublicUrls(int $limit = 60): array {
        $db = getDB();
        $urls = [
            '/' => ['type' => 'static', 'title' => 'Homepage'],
            '/jobs' => ['type' => 'static', 'title' => 'Jobs Directory'],
            '/companies' => ['type' => 'static', 'title' => 'Companies Directory'],
            '/blogs' => ['type' => 'static', 'title' => 'Career Blog'],
            '/how-it-works' => ['type' => 'static', 'title' => 'How It Works Guide'],
            '/salary-insights' => ['type' => 'static', 'title' => 'Salary Insights'],
            '/govt-jobs' => ['type' => 'static', 'title' => 'Government Employment'],
            '/internships' => ['type' => 'static', 'title' => 'Internships Portal'],
            '/interview-questions' => ['type' => 'static', 'title' => 'Interview Questions'],
            '/communities' => ['type' => 'static', 'title' => 'Communities Hub'],
            '/tools' => ['type' => 'static', 'title' => 'Career Tools'],
            '/faqs' => ['type' => 'static', 'title' => 'Frequently Asked Questions'],
            '/pricing' => ['type' => 'static', 'title' => 'Employer Pricing'],
            '/about' => ['type' => 'static', 'title' => 'About ' . (function_exists('siteBrandName') ? siteBrandName() : 'Our Platform')],
            '/contact' => ['type' => 'static', 'title' => 'Contact & Support'],
            '/privacy-policy' => ['type' => 'static', 'title' => 'Privacy Policy'],
            '/terms-of-service' => ['type' => 'static', 'title' => 'Terms of Service']
        ];

        // 1. Add active jobs
        try {
            $jobs = $db->query("SELECT slug, title FROM jobs WHERE status = 'active' AND deleted_at IS NULL ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($jobs as $j) {
                if (!empty($j['slug'])) {
                    $urls['/jobs/' . $j['slug']] = ['type' => 'job', 'title' => $j['title'] ?? 'Job Listing'];
                }
            }
        } catch (\Throwable $e) {
            error_log('[SeoAuditCrawler] Active jobs query failed: ' . $e->getMessage());
        }

        // 2. Add verified companies
        try {
            $comps = $db->query("SELECT slug, name FROM companies WHERE deleted_at IS NULL AND (is_verified = 1 OR status = 'approved') ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($comps as $c) {
                if (!empty($c['slug'])) {
                    $urls['/companies/' . $c['slug']] = ['type' => 'company', 'title' => $c['name'] ?? 'Company Profile'];
                }
            }
        } catch (\Throwable $e) {
            error_log('[SeoAuditCrawler] Companies query failed: ' . $e->getMessage());
        }

        // 3. Add published blogs
        try {
            $blogs = $db->query("SELECT slug, title FROM blogs WHERE status = 'published' ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($blogs as $b) {
                if (!empty($b['slug'])) {
                    $urls['/blogs/' . $b['slug']] = ['type' => 'blog', 'title' => $b['title'] ?? 'Blog Article'];
                }
            }
        } catch (\Throwable $e) {
            error_log('[SeoAuditCrawler] Blogs query failed: ' . $e->getMessage());
        }

        // 4. Merge any custom URLs in seo_page_metadata
        try {
            $metaPages = $db->query("SELECT page_url, page_title, page_type FROM seo_page_metadata LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($metaPages as $mp) {
                $pUrl = $mp['page_url'];
                if (!empty($pUrl) && !isset($urls[$pUrl])) {
                    $urls[$pUrl] = ['type' => $mp['page_type'] ?? 'custom', 'title' => $mp['page_title'] ?? $pUrl];
                }
            }
        } catch (\Throwable $e) {
            error_log('[SeoAuditCrawler] seo_page_metadata query failed: ' . $e->getMessage());
        }

        return array_slice($urls, 0, $limit, true);
    }

    /**
     * Load all URLs declared across public/sitemap.xml and its sub-sitemaps
     */
    public static function getSitemapUrls(): array {
        $urls = [];
        $sitemapIndex = PUBLIC_PATH . '/sitemap.xml';
        if (!file_exists($sitemapIndex)) {
            if (class_exists('SeoService') || file_exists(APP_PATH . '/Core/SeoService.php')) {
                require_once APP_PATH . '/Core/SeoService.php';
                $noindexMap = \SeoService::getNoindexPaths();
                foreach (\SeoService::SITEMAP_MODULES as $module => $meta) {
                    if (!\SeoService::isModuleIncluded($module)) {
                        continue;
                    }
                    foreach (\SeoService::collectModuleEntries($module, $noindexMap) as $entry) {
                        $parsed = parse_url($entry['loc'], PHP_URL_PATH) ?: '/';
                        $urls[rtrim($parsed, '/') ?: '/'] = true;
                    }
                }
            }
            return $urls;
        }

        $content = function_exists('nhReadFile') ? (nhReadFile($sitemapIndex) ?? '') : (is_readable($sitemapIndex) ? (string)file_get_contents($sitemapIndex) : '');
        if (preg_match_all('/<loc>(https?:\/\/[^<]+)<\/loc>/i', $content, $m)) {
            foreach ($m[1] as $loc) {
                if (str_ends_with($loc, '.xml')) {
                    // Sub-sitemap
                    $subFile = PUBLIC_PATH . '/' . basename($loc);
                    if (file_exists($subFile)) {
                        $subContent = function_exists('nhReadFile') ? (nhReadFile($subFile) ?? '') : (is_readable($subFile) ? (string)file_get_contents($subFile) : '');
                        if (preg_match_all('/<loc>(https?:\/\/[^<]+)<\/loc>/i', $subContent, $subM)) {
                            foreach ($subM[1] as $subLoc) {
                                $parsed = parse_url($subLoc, PHP_URL_PATH) ?: '/';
                                $urls[rtrim($parsed, '/') ?: '/'] = true;
                            }
                        }
                    }
                } else {
                    $parsed = parse_url($loc, PHP_URL_PATH) ?: '/';
                    $urls[rtrim($parsed, '/') ?: '/'] = true;
                }
            }
        }
        return $urls;
    }

    /**
     * Run a technical SEO audit across discoverable portal pages
     * 
     * @param int $maxPages Maximum pages to scan per run to respect shared hosting quotas
     * @return array Audit summary report
     */
    public static function runAudit(int $maxPages = 35): array {
        $db = getDB();
        $startTime = date('Y-m-d H:i:s');
        $startMicro = microtime(true);
        $timeBudgetSeconds = 22; // Guard for 30s hosting limit

        // Create running record
        $stmt = $db->prepare("INSERT INTO seo_audit_runs (crawl_started_at, status) VALUES (:st, 'running')");
        $stmt->execute(['st' => $startTime]);
        $runId = (int)$db->lastInsertId();

        $publicUrls = self::discoverPublicUrls($maxPages);
        $sitemapUrls = self::getSitemapUrls();

        $criticalCount = 0;
        $highCount = 0;
        $mediumCount = 0;
        $lowCount = 0;
        $infoCount = 0;
        $scannedCount = 0;
        $issues = [];
        $seenTitles = [];
        $seenDescriptions = [];

        // 1. Broken Links Check from seo_404_logs
        $stats404 = SeoService::get404Stats();
        if (!empty($stats404['logs'])) {
            foreach ($stats404['logs'] as $err) {
                if (empty($err['is_resolved'])) {
                    $criticalCount++;
                    $issues[] = [
                        'audit_run_id' => $runId,
                        'url' => $err['url'],
                        'issue_type' => 'Broken Link (HTTP 404)',
                        'severity' => 'Critical',
                        'description' => "Missing URL requested by crawlers {$err['hits_count']} times without redirection.",
                        'recommendation' => 'Set up a 301 permanent redirect in 404 Monitor & Redirect Manager or restore missing content.'
                    ];
                }
            }
        }

        // 2. Global Site Discovery Verification (Dynamic Sitemap, Robots, LLMs.txt)
        $sitemapCount = class_exists('SeoService') ? (int)\SeoService::getTotalSitemapUrlCount() : 0;
        if ($sitemapCount <= 0) {
            $criticalCount++;
            $issues[] = [
                'audit_run_id' => $runId,
                'url' => '/sitemap.xml',
                'issue_type' => 'Empty XML Sitemap',
                'severity' => 'Critical',
                'description' => 'Dynamic /sitemap.xml index reports zero publishable URLs.',
                'recommendation' => 'Verify Sitemap module inclusion and active jobs/pages in SEO Sitemap Manager.'
            ];
        }

        $robotsSetting = function_exists('getSetting') ? trim((string)getSetting('robots_txt_content', '')) : '';
        $robotsTxtFile = PUBLIC_PATH . '/robots.txt';
        $rContent = $robotsSetting !== '' ? $robotsSetting : (file_exists($robotsTxtFile) ? (string)file_get_contents($robotsTxtFile) : '');
        $disallowDirectives = [];
        if ($rContent !== '') {
            if (preg_match_all('/^Disallow:\s*(.+)$/im', $rContent, $m)) {
                $disallowDirectives = array_filter(array_map('trim', $m[1]));
            }
            if (preg_match('/User-agent:\s*\*\s*\R\s*Disallow:\s*\/\s*$/im', $rContent)) {
                $criticalCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => '/robots.txt',
                    'issue_type' => 'Global Disallow in robots.txt',
                    'severity' => 'Critical',
                    'description' => 'Saved robots.txt directives block all crawlers with Disallow: /.',
                    'recommendation' => 'Update Robots.txt Rules in Admin SEO Manager to allow public routes.'
                ];
            }
        }

        $llmsContent = (class_exists('MultiSearchEngineService') || file_exists(APP_PATH . '/Core/MultiSearchEngineService.php'))
            ? (function () {
                require_once APP_PATH . '/Core/MultiSearchEngineService.php';
                return \MultiSearchEngineService::generateLlmsTxt();
            })()
            : '';
        if (trim($llmsContent) === '') {
            $mediumCount++;
            $issues[] = [
                'audit_run_id' => $runId,
                'url' => '/llms.txt',
                'issue_type' => 'Empty AI Discovery Index (/llms.txt)',
                'severity' => 'Medium',
                'description' => 'Dynamic /llms.txt generator returned empty output.',
                'recommendation' => 'Check AI Visibility settings in Admin SEO Manager.'
            ];
        }

        // Base domain URL for local curl/fetching
        $baseUrl = url('/');

        // 3. Audit each public page
        foreach ($publicUrls as $path => $meta) {
            // Check time budget to prevent hitting PHP execution timeout
            if ((microtime(true) - $startMicro) > $timeBudgetSeconds) {
                break;
            }

            $scannedCount++;
            $cleanPath = rtrim($path, '/') ?: '/';
            $pageUrl = url($cleanPath);

            // Fetch page HTML and measure latency
            $pageStart = microtime(true);
            $httpCode = 200;
            $html = '';
            $effectiveUrl = $pageUrl;
            $redirectCount = 0;

            if (function_exists('curl_init')) {
                $ch = curl_init($pageUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
                curl_setopt($ch, CURLOPT_TIMEOUT, 3);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
                curl_setopt($ch, CURLOPT_USERAGENT, 'NexHire-SEO-Audit-Crawler/1.0');
                // Send essential cookie to bypass consent popup during internal crawl
                curl_setopt($ch, CURLOPT_COOKIE, 'nexhire_cookie_consent=essential');
                $html = (string)curl_exec($ch);
                $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $effectiveUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
                $redirectCount = (int)curl_getinfo($ch, CURLINFO_REDIRECT_COUNT);
                curl_close($ch);
            } else {
                $ctx = stream_context_create([
                    'http' => [
                        'timeout' => 3,
                        'user_agent' => 'NexHire-SEO-Audit-Crawler/1.0',
                        'header' => "Cookie: nexhire_cookie_consent=essential\r\n"
                    ]
                ]);
                $http_response_header = [];
                set_error_handler(static fn (): bool => true);
                try {
                    $rawPage = file_get_contents($pageUrl, false, $ctx);
                } finally {
                    restore_error_handler();
                }
                $html = is_string($rawPage) ? $rawPage : '';
                if (!empty($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d+)/i', $http_response_header[0], $mCode)) {
                    $httpCode = (int)$mCode[1];
                }
            }
            $latencyMs = (int)round((microtime(true) - $pageStart) * 1000);

            // CHECK 1: HTTP Status Code (404/500 pages)
            if ($httpCode >= 500) {
                $criticalCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Server Error (HTTP ' . $httpCode . ')',
                    'severity' => 'Critical',
                    'description' => "Server returned HTTP status {$httpCode} during technical crawl.",
                    'recommendation' => 'Inspect server logs and resolve PHP execution errors or database connectivity issues.'
                ];
                continue;
            } elseif ($httpCode === 404) {
                $criticalCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Page Not Found (HTTP 404)',
                    'severity' => 'Critical',
                    'description' => 'Target URL returned a 404 status. Crawlers cannot access this link.',
                    'recommendation' => 'Create a 301 redirect in 404 Monitor & Redirect Manager or restore the page route.'
                ];
                continue;
            }

            // CHECK 2: Redirect Chains
            if ($redirectCount > 1) {
                $highCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Redirect Chain Detected (' . $redirectCount . ' hops)',
                    'severity' => 'High',
                    'description' => "URL triggers {$redirectCount} redirect hops before reaching final target: {$effectiveUrl}.",
                    'recommendation' => 'Update links and redirect rules to point directly to the final destination URL.'
                ];
            }

            // CHECK 3: Slow Pages (> 1500ms response or server lag)
            if ($latencyMs > 1500) {
                $mediumCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Slow Page Response (' . $latencyMs . 'ms)',
                    'severity' => 'Medium',
                    'description' => "Page took {$latencyMs}ms to respond. Google prioritizes pages with TTFB under 800ms.",
                    'recommendation' => 'Leverage database query indexing and enable Hostinger PHP caching.'
                ];
            }

            if (empty($html)) {
                continue;
            }

            // CHECK 4: Title Tag (Missing / Too Short <30 / Too Long >60)
            $title = '';
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $mTitle)) {
                $title = trim(html_entity_decode(strip_tags($mTitle[1]), ENT_QUOTES, 'UTF-8'));
            }

            if (empty($title)) {
                $criticalCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Missing Title Tag',
                    'severity' => 'Critical',
                    'description' => 'The HTML <head> is completely missing a <title> tag.',
                    'recommendation' => 'Add an informative meta title between 30 and 60 characters in Page SEO Manager.'
                ];
            } elseif (mb_strlen($title) < 25) {
                $lowCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Title Tag Too Short (' . mb_strlen($title) . ' chars)',
                    'severity' => 'Low',
                    'description' => "Title is only " . mb_strlen($title) . " characters. May not capture search intent.",
                    'recommendation' => 'Expand title with relevant job search keywords and branding.'
                ];
            } elseif (mb_strlen($title) > 65) {
                $lowCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Title Tag Too Long (' . mb_strlen($title) . ' chars)',
                    'severity' => 'Low',
                    'description' => "Title is " . mb_strlen($title) . " characters. Google clips titles longer than 60 chars in search snippets.",
                    'recommendation' => 'Shorten title to 50-60 characters in Page SEO Manager.'
                ];
            }

            if (!empty($title)) {
                $seenTitles[$title][] = $cleanPath;
            }

            // CHECK 5: Meta Description (Missing / Too Short <80 / Too Long >160)
            $desc = '';
            if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/i', $html, $mDesc) ||
                preg_match('/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/i', $html, $mDesc)) {
                $desc = trim(html_entity_decode(strip_tags($mDesc[1]), ENT_QUOTES, 'UTF-8'));
            }

            if (empty($desc)) {
                $highCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Missing Meta Description',
                    'severity' => 'High',
                    'description' => 'Search engines cannot find a declared description snippet.',
                    'recommendation' => 'Provide a compelling description (120-160 characters) summarizing page purpose in Page SEO Manager.'
                ];
            } elseif (mb_strlen($desc) < 60) {
                $mediumCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Meta Description Too Short (' . mb_strlen($desc) . ' chars)',
                    'severity' => 'Medium',
                    'description' => "Meta description is only " . mb_strlen($desc) . " characters.",
                    'recommendation' => 'Expand description to 120-160 characters with key value points and keywords.'
                ];
            } elseif (mb_strlen($desc) > 165) {
                $lowCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Meta Description Too Long (' . mb_strlen($desc) . ' chars)',
                    'severity' => 'Low',
                    'description' => "Meta description is " . mb_strlen($desc) . " characters and may be truncated.",
                    'recommendation' => 'Trim description to under 160 characters.'
                ];
            }

            if (!empty($desc)) {
                $seenDescriptions[$desc][] = $cleanPath;
            }

            // CHECK 6: Single H1 Tag (Missing or Multiple H1)
            $h1Count = 0;
            if (preg_match_all('/<h1[^>]*>/i', $html, $mH1)) {
                $h1Count = count($mH1[0]);
            }

            if ($h1Count === 0) {
                $highCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Missing H1 Heading',
                    'severity' => 'High',
                    'description' => 'The page lacks a primary <h1> heading to establish topic hierarchy.',
                    'recommendation' => 'Add exactly one descriptive <h1> element representing the main page subject.'
                ];
            } elseif ($h1Count > 1) {
                $mediumCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Multiple H1 Headings (' . $h1Count . ' found)',
                    'severity' => 'Medium',
                    'description' => "Page declares {$h1Count} separate <h1> tags, diluting semantic topic clarity.",
                    'recommendation' => 'Keep only one primary <h1> per page; change secondary headings to <h2> or <h3>.'
                ];
            }

            // CHECK 7: Canonical URL (Missing Canonical)
            $canonical = '';
            if (preg_match('/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']*)["\']/i', $html, $mCan) ||
                preg_match('/<link[^>]+href=["\']([^"\']*)["\'][^>]+rel=["\']canonical["\']/i', $html, $mCan)) {
                $canonical = trim($mCan[1]);
            }

            if (empty($canonical)) {
                $highCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Missing Canonical URL',
                    'severity' => 'High',
                    'description' => 'Canonical link tag is undeclared, leaving the page vulnerable to duplicate parameter indexation.',
                    'recommendation' => 'Declare an authoritative self-referencing canonical URL in Page SEO Manager.'
                ];
            }

            // CHECK 8: Images Without Alt Text
            $imagesWithoutAlt = 0;
            if (preg_match_all('/<img\s+[^>]*>/i', $html, $mImgs)) {
                foreach ($mImgs[0] as $imgTag) {
                    if (!preg_match('/\balt=["\']([^"\']+)["\']/i', $imgTag)) {
                        $imagesWithoutAlt++;
                    }
                }
            }

            if ($imagesWithoutAlt > 0) {
                $mediumCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Images Missing Alt Text (' . $imagesWithoutAlt . ' images)',
                    'severity' => 'Medium',
                    'description' => "Found {$imagesWithoutAlt} image(s) lacking descriptive alt attributes.",
                    'recommendation' => 'Add informative alt attributes to all <img> elements for accessibility and Google Image indexing.'
                ];
            }

            // CHECK 9: Structured Data (Invalid JSON-LD)
            if (preg_match_all('/<script\s+[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $mJsonLd)) {
                foreach ($mJsonLd[1] as $jsonText) {
                    $trimmedJson = trim($jsonText);
                    if (!empty($trimmedJson)) {
                        json_decode($trimmedJson, true);
                        if (json_last_error() !== JSON_ERROR_NONE) {
                            $criticalCount++;
                            $issues[] = [
                                'audit_run_id' => $runId,
                                'url' => $cleanPath,
                                'issue_type' => 'Invalid Structured Data (JSON Syntax Error)',
                                'severity' => 'Critical',
                                'description' => 'Structured data contains invalid JSON syntax: ' . json_last_error_msg(),
                                'recommendation' => 'Validate JSON syntax in Google Rich Results Test and fix quote escaping.'
                            ];
                        }
                    }
                }
            }

            // CHECK 10: Robots Noindex vs Sitemap Conflict
            $isNoindex = false;
            if (preg_match('/<meta[^>]+name=["\']robots["\'][^>]+content=["\']([^"\']*)["\']/i', $html, $mRobots)) {
                $robotsVal = strtolower($mRobots[1]);
                if (str_contains($robotsVal, 'noindex')) {
                    $isNoindex = true;
                }
            }

            $inSitemap = isset($sitemapUrls[$cleanPath]);

            if ($isNoindex && $inSitemap) {
                $highCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Noindex Page Inside Sitemap',
                    'severity' => 'High',
                    'description' => 'Page has a noindex directive but is listed in sitemap.xml, sending contradictory signals to search engines.',
                    'recommendation' => 'Remove this page from the sitemap or change its robots directive to index, follow.'
                ];
            } elseif (!$isNoindex && !$inSitemap && !empty($sitemapUrls)) {
                // Public indexable page missing from sitemap
                $lowCount++;
                $issues[] = [
                    'audit_run_id' => $runId,
                    'url' => $cleanPath,
                    'issue_type' => 'Page Missing From Sitemap',
                    'severity' => 'Low',
                    'description' => 'Indexable public page is not declared in sitemap.xml.',
                    'recommendation' => 'Click "Rebuild Sitemaps" in the Sitemap & Robots tab to ensure full sitemap coverage.'
                ];
            }
        }

        // CHECK 11: Duplicate Titles Across Multiple Pages
        foreach ($seenTitles as $t => $urls) {
            if (count($urls) > 1) {
                $highCount += count($urls);
                foreach ($urls as $u) {
                    $issues[] = [
                        'audit_run_id' => $runId,
                        'url' => $u,
                        'issue_type' => 'Duplicate Meta Title',
                        'severity' => 'High',
                        'description' => "Shares identical title ('" . mb_strimwidth($t, 0, 45, '...') . "') with " . (count($urls) - 1) . " other page(s).",
                        'recommendation' => 'Provide a unique title customized for this specific page.'
                    ];
                }
            }
        }

        // CHECK 12: Duplicate Meta Descriptions Across Multiple Pages
        foreach ($seenDescriptions as $d => $urls) {
            if (count($urls) > 1) {
                $mediumCount += count($urls);
                foreach ($urls as $u) {
                    $issues[] = [
                        'audit_run_id' => $runId,
                        'url' => $u,
                        'issue_type' => 'Duplicate Meta Description',
                        'severity' => 'Medium',
                        'description' => "Shares identical meta description with " . (count($urls) - 1) . " other page(s).",
                        'recommendation' => 'Write unique description text targeting the specific intent of each page.'
                    ];
                }
            }
        }

        // Deduct points from 100 based on issues found
        $totalDeductions = ($criticalCount * 12) + ($highCount * 6) + ($mediumCount * 3) + ($lowCount * 1);
        $healthScore = max(20, min(100, 100 - $totalDeductions));

        // Insert issues into database
        if (!empty($issues)) {
            $stmtIssue = $db->prepare("
                INSERT INTO seo_audit_issues (audit_run_id, url, issue_type, severity, description, recommendation, is_resolved, created_at) 
                VALUES (:rid, :u, :it, :sev, :d, :rec, 0, NOW())
            ");
            foreach ($issues as $iss) {
                $stmtIssue->execute([
                    'rid' => $runId,
                    'u' => $iss['url'],
                    'it' => $iss['issue_type'],
                    'sev' => $iss['severity'],
                    'd' => $iss['description'],
                    'rec' => $iss['recommendation']
                ]);
            }
        }

        // Finalize run record
        $endTime = date('Y-m-d H:i:s');
        $stmtFinal = $db->prepare("
            UPDATE seo_audit_runs SET 
                crawl_ended_at = :end,
                total_pages_scanned = :scanned,
                critical_issues_count = :crit,
                high_issues_count = :high,
                medium_issues_count = :med,
                low_issues_count = :low,
                info_issues_count = :info,
                health_score = :score,
                status = 'completed'
            WHERE id = :id
        ");
        $stmtFinal->execute([
            'end' => $endTime,
            'scanned' => $scannedCount,
            'crit' => $criticalCount,
            'high' => $highCount,
            'med' => $mediumCount,
            'low' => $lowCount,
            'info' => $infoCount,
            'score' => $healthScore,
            'id' => $runId
        ]);

        return [
            'run_id' => $runId,
            'health_score' => $healthScore,
            'scanned_pages' => $scannedCount,
            'critical' => $criticalCount,
            'high' => $highCount,
            'medium' => $mediumCount,
            'low' => $lowCount,
            'info' => $infoCount,
            'total_issues' => count($issues)
        ];
    }

    /**
     * Get latest audit run summary with issues
     */
    public static function getLatestAudit(): ?array {
        $db = getDB();
        $run = $db->query("SELECT id, crawl_started_at, crawl_ended_at, total_pages_scanned, critical_issues_count, high_issues_count, medium_issues_count, low_issues_count, info_issues_count, health_score, status, created_at FROM seo_audit_runs ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$run) return null;

        $issues = $db->prepare("SELECT id, audit_run_id, url, issue_type, severity, description, recommendation, is_resolved, resolved_at, created_at FROM seo_audit_issues WHERE audit_run_id = ? ORDER BY CASE severity WHEN 'Critical' THEN 1 WHEN 'High' THEN 2 WHEN 'Medium' THEN 3 WHEN 'Low' THEN 4 ELSE 5 END, id DESC");
        $issues->execute([$run['id']]);
        $run['issues'] = $issues->fetchAll(PDO::FETCH_ASSOC);

        return $run;
    }

    /**
     * Mark an audit issue as resolved
     */
    public static function resolveIssue(int $id): bool {
        $db = getDB();
        $stmt = $db->prepare("UPDATE seo_audit_issues SET is_resolved = 1, resolved_at = NOW() WHERE id = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Export audit issues to CSV format
     */
    public static function exportCsv(?int $runId = null): void {
        $db = getDB();
        if ($runId) {
            $stmt = $db->prepare("SELECT id, audit_run_id, url, issue_type, severity, description, recommendation, is_resolved, created_at FROM seo_audit_issues WHERE audit_run_id = ? ORDER BY CASE severity WHEN 'Critical' THEN 1 WHEN 'High' THEN 2 WHEN 'Medium' THEN 3 WHEN 'Low' THEN 4 ELSE 5 END, id DESC");
            $stmt->execute([$runId]);
        } else {
            $latest = self::getLatestAudit();
            $latestRunId = $latest['id'] ?? 0;
            $stmt = $db->prepare("SELECT id, audit_run_id, url, issue_type, severity, description, recommendation, is_resolved, created_at FROM seo_audit_issues WHERE audit_run_id = ? ORDER BY CASE severity WHEN 'Critical' THEN 1 WHEN 'High' THEN 2 WHEN 'Medium' THEN 3 WHEN 'Low' THEN 4 ELSE 5 END, id DESC");
            $stmt->execute([$latestRunId]);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $filename = 'seo_audit_issues_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Microsoft Excel
        fputs($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Issue ID', 'Run ID', 'Affected URL', 'Issue Type', 'Severity', 'Description', 'How To Fix', 'Resolved Status', 'Detected At']);

        foreach ($rows as $r) {
            // Anti-formula injection
            $cleanUrl = preg_match('/^[=+\-@]/', $r['url']) ? "'" . $r['url'] : $r['url'];
            $cleanDesc = preg_match('/^[=+\-@]/', $r['description']) ? "'" . $r['description'] : $r['description'];
            $cleanRec = preg_match('/^[=+\-@]/', $r['recommendation']) ? "'" . $r['recommendation'] : $r['recommendation'];

            fputcsv($out, [
                $r['id'],
                $r['audit_run_id'],
                $cleanUrl,
                $r['issue_type'],
                $r['severity'],
                $cleanDesc,
                $cleanRec,
                $r['is_resolved'] ? 'Resolved' : 'Active',
                $r['created_at']
            ]);
        }
        fclose($out);
        exit;
    }
}
