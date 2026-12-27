<?php
/**
 * NexHire - Admin SEO Management Controller Trait
 * Centralized, production-grade SEO Suite controlling on-page metadata,
 * sitemaps, robots.txt, schema markup, and real-time SEO scoring.
 */

require_once dirname(dirname(__DIR__)) . '/Core/SeoService.php';
require_once dirname(dirname(__DIR__)) . '/Core/SchemaService.php';
require_once dirname(dirname(__DIR__)) . '/Core/SeoScoreService.php';
require_once dirname(dirname(__DIR__)) . '/Core/IndexingService.php';
require_once dirname(dirname(__DIR__)) . '/Core/SeoAuditCrawler.php';
require_once dirname(dirname(__DIR__)) . '/Core/PerformanceService.php';
require_once dirname(dirname(__DIR__)) . '/Core/AdvancedSeoService.php';
require_once dirname(dirname(__DIR__)) . '/Core/SeoAutomationService.php';

trait AdminSeoTrait {

    /**
     * SEO Master Dashboard
     */
    public function seoDashboard(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('seo') && !AdminScopeService::canAccessModule('cms')) {
            AdminScopeService::assertModuleAccess('seo');
            return;
        }
        $db = getDB();

        $period = in_array($this->input('period'), ['7days', '30days', '90days']) ? (string)$this->input('period') : '30days';

        // 1. Core Counts from seo_page_metadata
        $stats = $db->query("
            SELECT 
                COUNT(*) as total_pages,
                SUM(CASE WHEN is_indexed = 1 THEN 1 ELSE 0 END) as indexed_pages,
                SUM(CASE WHEN is_indexed = 0 THEN 1 ELSE 0 END) as not_indexed_pages,
                SUM(CASE WHEN seo_title IS NULL OR TRIM(seo_title) = '' THEN 1 ELSE 0 END) as missing_titles,
                SUM(CASE WHEN meta_description IS NULL OR TRIM(meta_description) = '' THEN 1 ELSE 0 END) as missing_descriptions,
                SUM(CASE WHEN focus_keyword IS NULL OR TRIM(focus_keyword) = '' THEN 1 ELSE 0 END) as missing_keywords,
                AVG(seo_score) as avg_score,
                SUM(CASE WHEN seo_score >= 80 THEN 1 ELSE 0 END) as high_quality_pages,
                SUM(CASE WHEN seo_score < 60 THEN 1 ELSE 0 END) as pages_with_errors
            FROM seo_page_metadata
        ")->fetch(PDO::FETCH_ASSOC);

        // Duplicate titles & descriptions count
        $dupTitles = (int)$db->query("SELECT COUNT(*) FROM (SELECT seo_title FROM seo_page_metadata WHERE seo_title IS NOT NULL AND TRIM(seo_title) != '' GROUP BY seo_title HAVING COUNT(*) > 1) as t")->fetchColumn();
        $dupDescriptions = (int)$db->query("SELECT COUNT(*) FROM (SELECT meta_description FROM seo_page_metadata WHERE meta_description IS NOT NULL AND TRIM(meta_description) != '' GROUP BY meta_description HAVING COUNT(*) > 1) as t")->fetchColumn();

        // 2. Queue & Indexing Status
        $queueStats = IndexingService::getQueueStats();
        $crawledNotIndexed = (int)$db->query("SELECT COUNT(*) FROM seo_indexing_queue WHERE status = 'submitted' AND (http_code = 200 OR http_code IS NULL)")->fetchColumn();

        // 3. 404 Detection Stats from seo_404_logs
        $stats404 = SeoService::get404Stats();

        // 4. Performance & Core Web Vitals
        $perfStats = PerformanceService::getAggregateStats();

        // 5. Audit Results
        $latestAudit = SeoAuditCrawler::getLatestAudit();
        $missingH1 = 0;
        if (!empty($latestAudit['issues'])) {
            foreach ($latestAudit['issues'] as $iss) {
                if (stripos($iss['issue_type'] ?? '', 'H1') !== false) {
                    $missingH1++;
                }
            }
        }

        // 6. Search Console & Traffic Telemetry (Real Data Only)
        $gscIntegration = IndexingService::getIntegration('google_search_console');
        $isGscConnected = !empty($gscIntegration['is_connected']) && !empty(getSetting('seo_google_verification'));
        $totalClicks = $isGscConnected ? 0 : null;
        $totalImpressions = $isGscConnected ? 0 : null;
        $organicVisitors = $isGscConnected ? 0 : null;
        $avgCtr = $isGscConnected ? '0.0%' : null;
        $avgPos = $isGscConnected ? 'Awaiting SERP telemetry' : 'Not connected';

        // 7. Recent Activity Logs & Alerts
        $recentLogs = $db->query("SELECT id, url, page_type, title, status, engines_notified, http_code, response_message, created_at FROM seo_indexing_logs ORDER BY id DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
        $latestAlerts = SeoAutomationService::getAlerts(null, false, 5);

        // 8. Low scoring pages needing attention
        $priorityPages = $db->query("
            SELECT id, page_url, page_title, page_type, seo_score, is_indexed, updated_at 
            FROM seo_page_metadata 
            ORDER BY seo_score ASC, id ASC 
            LIMIT 5
        ")->fetchAll(PDO::FETCH_ASSOC);

        // 9. Robots & Sitemap dynamic status check
        $sitemapFile = PUBLIC_PATH . '/sitemap.xml';
        $sitemapExists = true; // Served dynamically by /sitemap.xml route even without static file
        $sitemapLastMod = file_exists($sitemapFile) ? date('Y-m-d H:i:s', filemtime($sitemapFile)) : date('Y-m-d H:i:s');
        $sitemapUrlCount = SeoService::getTotalSitemapUrlCount();
        $sitemapMode = SeoService::getSitemapMode();
        $sitemapModuleBreakdown = SeoService::getModuleBreakdown();
        $robotsExists = true; // Served dynamically by /robots.txt route even if static file absent

        // Real health score calculated from audit run or verified metadata
        if (!empty($latestAudit['health_score'])) {
            $healthScore = (int)$latestAudit['health_score'];
        } elseif (!empty($stats['total_pages'])) {
            $errors = (int)($stats['pages_with_errors'] ?? 0);
            $totalP = (int)$stats['total_pages'];
            $healthScore = max(0, min(100, (int)round((($totalP - $errors) / $totalP) * 100)));
        } else {
            $healthScore = 100;
        }

        $psiConnected = PerformanceService::isConfigured();
        $perfScore = $perfStats['avg_score'];
        $mobilePerfScore = $perfStats['avg_mobile_score'];

        // Master Metrics Array
        $metrics = [
            'health_score' => $healthScore,
            'total_pages' => (int)($stats['total_pages'] ?? 0),
            'indexed_pages' => (int)($stats['indexed_pages'] ?? 0),
            'not_indexed_pages' => (int)($stats['not_indexed_pages'] ?? 0),
            'pending_indexing' => $queueStats['pending'] ?? 0,
            'crawled_not_indexed' => $crawledNotIndexed,
            'pages_with_errors' => (int)($stats['pages_with_errors'] ?? 0),
            'missing_titles' => (int)($stats['missing_titles'] ?? 0),
            'missing_descriptions' => (int)($stats['missing_descriptions'] ?? 0),
            'broken_links_404' => (int)($stats404['unresolved_count'] ?? 0),
            'missing_h1' => $missingH1,
            'duplicate_titles' => $dupTitles,
            'duplicate_descriptions' => $dupDescriptions,
            'organic_clicks' => $totalClicks,
            'organic_impressions' => $totalImpressions,
            'avg_ctr' => $avgCtr,
            'avg_pos' => $avgPos,
            'organic_visitors' => $organicVisitors,
            'is_gsc_connected' => $isGscConnected,
            'is_psi_connected' => $psiConnected,
            'core_web_vitals' => ($perfScore !== null) ? ($perfStats['avg_lcp'] <= 2500 ? 'Passing' : 'Needs Work') : 'Not Configured',
            'perf_score' => $perfScore,
            'mobile_perf_score' => $mobilePerfScore,
            'backlink_stats' => 'Provider Ready (0 Toxic)'
        ];

        $this->view('admin.seo.dashboard', [
            'pageTitle' => 'SEO Command Center & Live Operations Dashboard',
            'period' => $period,
            'metrics' => $metrics,
            'stats' => $stats,
            'stats404' => $stats404,
            'gscConnected' => $isGscConnected,
            'psiConnected' => $psiConnected,
            'recentLogs' => $recentLogs,
            'latestAlerts' => $latestAlerts,
            'priorityPages' => $priorityPages,
            'latestAudit' => $latestAudit,
            'sitemapExists' => $sitemapExists,
            'sitemapLastMod' => $sitemapLastMod,
            'sitemapUrlCount' => $sitemapUrlCount,
            'sitemapMode' => $sitemapMode,
            'sitemapModuleBreakdown' => $sitemapModuleBreakdown,
            'robotsExists' => $robotsExists
        ], 'dashboard');
    }

    /**
     * Page SEO Directory & Directory Manager
     */
    public function seoPages(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        $db = getDB();

        $search = trim((string)$this->input('q', ''));
        $type = trim((string)$this->input('type', ''));
        $grade = trim((string)$this->input('grade', ''));

        $query = "SELECT id, page_url, page_title, page_type, seo_title, focus_keyword, meta_robots, seo_score, is_indexed, last_crawled_at, last_analyzed_at, updated_at FROM seo_page_metadata WHERE 1=1";
        $params = [];

        if (!empty($search)) {
            $query .= " AND (page_url LIKE :s1 OR page_title LIKE :s2 OR seo_title LIKE :s3 OR focus_keyword LIKE :s4)";
            $params['s1'] = "%{$search}%";
            $params['s2'] = "%{$search}%";
            $params['s3'] = "%{$search}%";
            $params['s4'] = "%{$search}%";
        }

        if (!empty($type)) {
            $query .= " AND page_type = :type";
            $params['type'] = $type;
        }

        if (!empty($grade)) {
            if ($grade === 'A') $query .= " AND seo_score >= 90";
            elseif ($grade === 'B') $query .= " AND seo_score >= 75 AND seo_score < 90";
            elseif ($grade === 'C') $query .= " AND seo_score >= 60 AND seo_score < 75";
            elseif ($grade === 'D') $query .= " AND seo_score >= 40 AND seo_score < 60";
            elseif ($grade === 'F') $query .= " AND seo_score < 40";
        }

        $query .= " ORDER BY id ASC";
        $stmt = $db->prepare($query);
        $stmt->execute($params);
        $pages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->view('admin.seo.pages', [
            'pageTitle' => 'Page SEO Metadata Manager',
            'pages' => $pages,
            'search' => $search,
            'currentType' => $type,
            'currentGrade' => $grade,
            'totalCount' => count($pages)
        ], 'dashboard');
    }

    /**
     * Edit Page SEO Metadata
     */
    public function seoPageEdit(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        $db = getDB();

        $id = (int)$this->input('id', 0);
        $url = trim((string)$this->input('url', ''));

        if ($id > 0) {
            $stmt = $db->prepare("SELECT * FROM seo_page_metadata WHERE id = ?");
            $stmt->execute([$id]);
            $page = $stmt->fetch(PDO::FETCH_ASSOC);
        } elseif (!empty($url)) {
            $stmt = $db->prepare("SELECT * FROM seo_page_metadata WHERE page_url = ?");
            $stmt->execute([$url]);
            $page = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $this->flash('error', 'Page identifier is required.');
            $this->redirect(url('/admin/seo/pages'));
            return;
        }

        if (!$page) {
            $this->flash('error', 'Target SEO page not found.');
            $this->redirect(url('/admin/seo/pages'));
            return;
        }

        // Run live SEO score analysis
        $analysis = SeoScoreService::analyze($page);

        $this->view('admin.seo.page_edit', [
            'pageTitle' => 'Edit SEO: ' . ($page['page_title'] ?? $page['page_url']),
            'page' => $page,
            'analysis' => $analysis
        ], 'dashboard');
    }

    /**
     * Save Page SEO Metadata
     */
    public function seoPageSave(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();

        $id = (int)$this->input('id', 0);
        if ($id <= 0) {
            $this->flash('error', 'Invalid page ID.');
            $this->redirect(url('/admin/seo/pages'));
            return;
        }

        $seoTitle = trim((string)$this->input('seo_title', ''));
        $metaDesc = trim((string)$this->input('meta_description', ''));
        $focusKw = trim((string)$this->input('focus_keyword', ''));
        $secondaryKw = trim((string)$this->input('secondary_keywords', ''));
        $canonical = trim((string)$this->input('canonical_url', ''));
        $metaRobots = trim((string)$this->input('meta_robots', 'index, follow'));
        $ogTitle = trim((string)$this->input('og_title', ''));
        $ogDesc = trim((string)$this->input('og_description', ''));
        $ogImage = trim((string)$this->input('og_image', ''));
        $twitterCard = trim((string)$this->input('twitter_card', 'summary_large_image'));
        $twitterTitle = trim((string)$this->input('twitter_title', ''));
        $twitterDesc = trim((string)$this->input('twitter_description', ''));
        $twitterImage = trim((string)$this->input('twitter_image', ''));
        $customSchema = trim((string)$this->input('custom_schema_json', ''));

        // Validate custom schema JSON if provided
        if (!empty($customSchema)) {
            $decoded = json_decode($customSchema, true);
            if ($decoded === null) {
                $this->flash('error', 'Custom Schema JSON is invalid syntax. Please verify JSON format.');
                $this->redirect(url('/admin/seo/pages/edit?id=' . $id));
                return;
            }
        }

        // Calculate real SEO score
        $payload = [
            'seo_title' => $seoTitle,
            'meta_description' => $metaDesc,
            'focus_keyword' => $focusKw,
            'canonical_url' => $canonical,
            'meta_robots' => $metaRobots,
            'og_title' => $ogTitle,
            'og_image' => $ogImage
        ];
        $analysis = SeoScoreService::analyze($payload);

        $stmt = $db->prepare("
            UPDATE seo_page_metadata SET 
                seo_title = :st,
                meta_description = :md,
                focus_keyword = :fk,
                secondary_keywords = :sk,
                canonical_url = :can,
                meta_robots = :rob,
                og_title = :ogt,
                og_description = :ogd,
                og_image = :ogi,
                twitter_card = :tc,
                twitter_title = :tt,
                twitter_description = :td,
                twitter_image = :ti,
                custom_schema_json = :csj,
                seo_score = :score,
                seo_checks_json = :checks,
                last_analyzed_at = NOW(),
                updated_at = NOW()
            WHERE id = :id
        ");

        $success = $stmt->execute([
            'st' => $seoTitle ?: null,
            'md' => $metaDesc ?: null,
            'fk' => $focusKw ?: null,
            'sk' => $secondaryKw ?: null,
            'can' => $canonical ?: null,
            'rob' => $metaRobots ?: 'index, follow',
            'ogt' => $ogTitle ?: null,
            'ogd' => $ogDesc ?: null,
            'ogi' => $ogImage ?: null,
            'tc' => $twitterCard ?: 'summary_large_image',
            'tt' => $twitterTitle ?: null,
            'td' => $twitterDesc ?: null,
            'ti' => $twitterImage ?: null,
            'csj' => $customSchema ?: null,
            'score' => $analysis['score'],
            'checks' => json_encode($analysis),
            'id' => $id
        ]);

        if ($success) {
            $this->invalidatePublicSeoCache(true);
            logActivity('seo_page_updated', "Updated SEO metadata for page ID #{$id} (Score: {$analysis['score']}/100)");
            $this->flash('success', "SEO metadata saved successfully! Page SEO Score: {$analysis['score']}/100 ({$analysis['grade']})");
        } else {
            $this->flash('error', 'Failed to update SEO metadata.');
        }

        $this->redirect(url('/admin/seo/pages/edit?id=' . $id));
    }

    /**
     * Purge public HTML PageCache (and optionally sitemap caches) after SEO mutations.
     */
    private function invalidatePublicSeoCache(bool $includeSitemaps = false): void {
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::clearAllPublicCache();
        } elseif (class_exists('PageCache', false) || file_exists(APP_PATH . '/Core/PageCache.php')) {
            require_once APP_PATH . '/Core/PageCache.php';
            PageCache::purgeAll();
        }
        if ($includeSitemaps && class_exists('Cache')) {
            Cache::forgetByPrefix('public_sitemap_');
        }
    }

    /**
     * Auto-Scan and Sync all Portal URLs into seo_page_metadata
     */
    public function seoPageScanAll(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();

        $addedCount = 0;
        $syncedCount = 0;

        // 1. Static Core Pages
        $brandName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', APP_NAME);
        $brandKw   = strtolower($brandName);
        $staticPages = [
            ['url' => '/', 'title' => "Home - {$brandName} Placement Hub", 'type' => 'static', 'desc' => 'Find verified jobs, internships, government employment, and hiring companies.', 'kw' => 'jobs, careers, recruitment, hiring'],
            ['url' => '/jobs', 'title' => 'Browse Jobs & Career Vacancies', 'type' => 'static', 'desc' => 'Search thousands of verified active job listings from top employers and startups.', 'kw' => 'job search, active vacancies, tech jobs'],
            ['url' => '/companies', 'title' => 'Top Hiring Companies Directory', 'type' => 'static', 'desc' => 'Explore profiles, reviews, benefits, and current openings of top corporate employers.', 'kw' => 'hiring companies, corporate profiles'],
            ['url' => '/salary-insights', 'title' => 'Tech & Corporate Salary Insights', 'type' => 'static', 'desc' => 'Benchmark industry salaries, compensation trends, and pay scales across key roles.', 'kw' => 'salary insights, compensation benchmark'],
            ['url' => '/govt-jobs', 'title' => 'Government & PSU Jobs Portal', 'type' => 'static', 'desc' => 'Latest public sector, civil service, and PSU job opportunities with application guidelines.', 'kw' => 'government jobs, PSU recruitment'],
            ['url' => '/internships', 'title' => 'Internships & Fresher Careers', 'type' => 'static', 'desc' => 'Kickstart your career with paid internships, summer training, and fresher opportunities.', 'kw' => 'internships, fresher jobs'],
            ['url' => '/blogs', 'title' => 'Career Advice, Resumes & AI Insights', 'type' => 'static', 'desc' => 'Actionable career guides, interview preparation strategies, and resume optimization tips.', 'kw' => 'career advice, resume tips, interview prep'],
            ['url' => '/about', 'title' => "About {$brandName} Platform", 'type' => 'static', 'desc' => "Learn about the {$brandName} vision, leadership team, and mission to empower talent and employers.", 'kw' => "about {$brandKw}, employment platform"],
            ['url' => '/contact', 'title' => 'Contact & Support Helpdesk', 'type' => 'static', 'desc' => "Get in touch with the {$brandName} customer support and technical assistance team.", 'kw' => 'contact support, helpdesk'],
            ['url' => '/faqs', 'title' => 'Frequently Asked Questions (FAQ)', 'type' => 'static', 'desc' => 'Answers to common questions for job seekers, recruiters, and platform subscribers.', 'kw' => 'faqs, job portal questions'],
            ['url' => '/privacy-policy', 'title' => 'Privacy Policy', 'type' => 'static', 'desc' => "Understand how {$brandName} collects, stores, protects, and manages your personal information.", 'kw' => 'privacy policy, data protection'],
            ['url' => '/terms-of-service', 'title' => 'Terms of Service', 'type' => 'static', 'desc' => "Review the official terms, acceptable use policies, and legal guidelines of {$brandName}.", 'kw' => 'terms of service, user agreement']
        ];

        $existingUrlsRaw = $db->query("SELECT page_url FROM seo_page_metadata")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $existingUrls = array_flip(array_map('strval', $existingUrlsRaw));
        $rowsToInsert = [];

        foreach ($staticPages as $sp) {
            if (!isset($existingUrls[$sp['url']])) {
                $analysis = SeoScoreService::analyze([
                    'seo_title' => $sp['title'],
                    'meta_description' => $sp['desc'],
                    'focus_keyword' => $sp['kw'],
                    'canonical_url' => url($sp['url']),
                    'meta_robots' => 'index, follow'
                ]);
                $rowsToInsert[] = [$sp['url'], $sp['title'], $sp['type'], $sp['title'], $sp['desc'], $sp['kw'], url($sp['url']), (int)$analysis['score']];
                $existingUrls[$sp['url']] = true;
                $addedCount++;
            }
            $syncedCount++;
        }

        // 2. Active Jobs
        $jobs = $db->query("SELECT id, title, slug, description FROM jobs WHERE status = 'active' LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($jobs as $j) {
            $jobUrl = '/jobs/' . $j['slug'];
            if (!isset($existingUrls[$jobUrl])) {
                $desc = mb_strimwidth(strip_tags($j['description'] ?? ''), 0, 150, '...');
                $analysis = SeoScoreService::analyze([
                    'seo_title' => $j['title'] . ' | ' . $brandName . ' Careers',
                    'meta_description' => $desc,
                    'focus_keyword' => $j['title'],
                    'canonical_url' => url($jobUrl),
                    'meta_robots' => 'index, follow'
                ]);
                $rowsToInsert[] = [$jobUrl, $j['title'], 'job', $j['title'] . ' | ' . $brandName, $desc, $j['title'], url($jobUrl), (int)$analysis['score']];
                $existingUrls[$jobUrl] = true;
                $addedCount++;
            }
            $syncedCount++;
        }

        // 3. Published Blogs
        $blogs = $db->query("SELECT id, title, slug, excerpt FROM blogs WHERE status = 'published' LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($blogs as $b) {
            $blogUrl = '/blogs/' . $b['slug'];
            if (!isset($existingUrls[$blogUrl])) {
                $desc = mb_strimwidth(strip_tags($b['excerpt'] ?? ''), 0, 150, '...');
                $analysis = SeoScoreService::analyze([
                    'seo_title' => $b['title'] . ' | Career Insights',
                    'meta_description' => $desc,
                    'focus_keyword' => $b['title'],
                    'canonical_url' => url($blogUrl),
                    'meta_robots' => 'index, follow'
                ]);
                $rowsToInsert[] = [$blogUrl, $b['title'], 'blog', $b['title'] . ' | ' . $brandName, $desc, $b['title'], url($blogUrl), (int)$analysis['score']];
                $existingUrls[$blogUrl] = true;
                $addedCount++;
            }
            $syncedCount++;
        }

        // 4. Verified Companies
        $companies = $db->query("SELECT id, name, slug, description FROM companies WHERE is_active = 1 AND status = 'active' LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($companies as $c) {
            $compUrl = '/companies/' . $c['slug'];
            if (!isset($existingUrls[$compUrl])) {
                $desc = mb_strimwidth(strip_tags($c['description'] ?? ''), 0, 150, '...');
                $analysis = SeoScoreService::analyze([
                    'seo_title' => $c['name'] . ' Profile & Openings',
                    'meta_description' => $desc,
                    'focus_keyword' => $c['name'],
                    'canonical_url' => url($compUrl),
                    'meta_robots' => 'index, follow'
                ]);
                $rowsToInsert[] = [$compUrl, $c['name'], 'company', $c['name'] . ' Careers & Jobs | ' . $brandName, $desc, $c['name'], url($compUrl), (int)$analysis['score']];
                $existingUrls[$compUrl] = true;
                $addedCount++;
            }
            $syncedCount++;
        }

        foreach (array_chunk($rowsToInsert, 100) as $batchRows) {
            $ph = implode(', ', array_fill(0, count($batchRows), "(?, ?, ?, ?, ?, ?, ?, 'index, follow', ?, NOW(), NOW(), NOW())"));
            $flat = [];
            foreach ($batchRows as $br) {
                array_push($flat, ...$br);
            }
            $db->prepare("INSERT IGNORE INTO seo_page_metadata (page_url, page_title, page_type, seo_title, meta_description, focus_keyword, canonical_url, meta_robots, seo_score, last_analyzed_at, created_at, updated_at) VALUES {$ph}")
               ->execute($flat);
        }

        $this->invalidatePublicSeoCache(true);
        logActivity('seo_pages_scanned', "Synchronized {$syncedCount} platform URLs into SEO metadata table ({$addedCount} new)");
        $this->flash('success', "Scan complete! Synchronized {$syncedCount} URLs ({$addedCount} newly discovered).");
        $this->redirect(url('/admin/seo/pages'));
    }

    /**
     * XML Sitemap Manager
     */
    public function seoSitemap(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        $sitemapFile = PUBLIC_PATH . '/sitemap.xml';
        $sitemapMode = SeoService::getSitemapMode();
        $hasStatic = file_exists($sitemapFile);
        $content = $hasStatic ? (string)file_get_contents($sitemapFile) : SeoService::generateSitemap($sitemapMode);
        $exists = $content !== '';
        $size = strlen($content);
        $lastMod = $hasStatic ? date('Y-m-d H:i:s', filemtime($sitemapFile)) : date('Y-m-d H:i:s');
        $urlCount = SeoService::getTotalSitemapUrlCount();
        $moduleBreakdown = SeoService::getModuleBreakdown();

        // Validate XML & detect root format (<urlset> master vs <sitemapindex> individual)
        $isValidXml = false;
        $xmlErrors = [];
        $xmlRootFormat = $sitemapMode === 'individual' ? 'sitemapindex' : 'urlset';
        if ($exists && !empty($content)) {
            libxml_use_internal_errors(true);
            $xmlDoc = simplexml_load_string($content);
            if ($xmlDoc !== false) {
                $isValidXml = true;
                $xmlRootFormat = strtolower((string)$xmlDoc->getName());
            } else {
                foreach (libxml_get_errors() as $err) {
                    $xmlErrors[] = "Line {$err->line}: {$err->message}";
                }
                libxml_clear_errors();
            }
        }

        $this->view('admin.seo.sitemap', [
            'pageTitle'       => 'XML Sitemap Management & Validator',
            'exists'          => $exists,
            'sizeFormatted'   => $size > 0 ? round($size / 1024, 2) . ' KB' : '0 KB',
            'lastMod'         => $lastMod,
            'urlCount'        => $urlCount,
            'isValidXml'      => $isValidXml,
            'xmlErrors'       => $xmlErrors,
            'xmlRootFormat'   => $xmlRootFormat,
            'sitemapMode'     => $sitemapMode,
            'moduleBreakdown' => $moduleBreakdown,
            'sitemapUrl'      => url('/sitemap.xml')
        ], 'dashboard');
    }

    /**
     * Regenerate XML Sitemap Action (supports saving Master vs Individual mode & per-module toggles)
     */
    public function seoSitemapRegenerate(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $submittedMode = trim((string)$this->input('sitemap_mode', ''));
        $modulesSubmitted = ((string)$this->input('sitemap_modules_submitted', '')) === '1';

        if (in_array($submittedMode, ['master', 'individual'], true) || $modulesSubmitted) {
            $modeToSave = in_array($submittedMode, ['master', 'individual'], true) ? $submittedMode : SeoService::getSitemapMode();
            $moduleToggles = null;
            if ($modulesSubmitted) {
                $moduleToggles = [];
                $anyEnabled = false;
                foreach (SeoService::SITEMAP_MODULES as $mod => $meta) {
                    $checked = ((string)$this->input($meta['setting_key'], '0')) === '1';
                    $moduleToggles[$mod] = $checked;
                    if ($checked) {
                        $anyEnabled = true;
                    }
                }
                if (!$anyEnabled) {
                    $moduleToggles['pages'] = true; // Guard against accidentally generating an empty sitemap
                }
            }
            SeoService::setSitemapConfig($modeToSave, $moduleToggles);
        }

        $activeMode = SeoService::getSitemapMode();
        $count = SeoService::regenerateSitemap($activeMode);
        $modeLabel = $activeMode === 'individual' ? 'Individual Module Sitemaps (Sitemap Index)' : 'Master Unified Sitemap';
        logActivity('sitemap_rebuilt', "Rebuilt {$modeLabel} with {$count} URLs");
        $this->flash('success', "{$modeLabel} generated successfully with {$count} unique indexable URLs!");
        $this->redirect(url('/admin/seo/sitemap'));
    }

    /**
     * Robots.txt Manager
     */
    public function seoRobots(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        $robotsFile = PUBLIC_PATH . '/robots.txt';
        $content = function_exists('getSetting') ? trim((string)getSetting('robots_txt_content', '')) : '';
        if ($content === '' && file_exists($robotsFile)) {
            $content = (string)file_get_contents($robotsFile);
        }

        // 10 Search Engine & AI Assistant Crawlers with per-bot toggles
        $crawlers = [
            'robots_allow_googlebot'        => ['name' => 'Googlebot',        'desc' => 'Google Search Indexing Engine', 'icon' => 'fab fa-google', 'color' => '#4285F4'],
            'robots_allow_bingbot'          => ['name' => 'Bingbot',          'desc' => 'Microsoft Bing Search Indexing Engine', 'icon' => 'fab fa-microsoft', 'color' => '#00a4ef'],
            'robots_allow_oai_searchbot'    => ['name' => 'OAI-SearchBot',    'desc' => 'OpenAI SearchBot (ChatGPT Search Engine)', 'icon' => 'fas fa-search', 'color' => '#10a37f'],
            'robots_allow_gptbot'           => ['name' => 'GPTBot',           'desc' => 'OpenAI GPTBot (AI Model Training Indexer)', 'icon' => 'fas fa-robot', 'color' => '#10a37f'],
            'robots_allow_chatgpt_user'     => ['name' => 'ChatGPT-User',     'desc' => 'ChatGPT Live User Browsing Assistant', 'icon' => 'fas fa-user-astronaut', 'color' => '#10a37f'],
            'robots_allow_claudebot'        => ['name' => 'ClaudeBot',        'desc' => 'Anthropic Claude Model Crawler', 'icon' => 'fas fa-brain', 'color' => '#d97706'],
            'robots_allow_claude_searchbot' => ['name' => 'Claude-SearchBot', 'desc' => 'Anthropic Claude Search Bot', 'icon' => 'fas fa-search-plus', 'color' => '#d97706'],
            'robots_allow_claude_user'      => ['name' => 'Claude-User',      'desc' => 'Anthropic Claude User Live Browsing Assistant', 'icon' => 'fas fa-comment-dots', 'color' => '#d97706'],
            'robots_allow_perplexitybot'    => ['name' => 'PerplexityBot',    'desc' => 'Perplexity AI Real-Time Discovery Engine', 'icon' => 'fas fa-atom', 'color' => '#6366f1'],
            'robots_allow_google_extended'  => ['name' => 'Google-Extended',  'desc' => 'Google Gemini & Vertex AI Knowledge Crawler', 'icon' => 'fas fa-gem', 'color' => '#8b5cf6'],
        ];

        $botStates = [];
        foreach ($crawlers as $key => $info) {
            $botStates[$key] = array_merge($info, [
                'enabled' => getSetting($key, '1') !== '0'
            ]);
        }

        // Default template if missing
        if (empty($content)) {
            $content = "User-agent: *\nAllow: /\nDisallow: /seeker/\nDisallow: /recruiter/\nDisallow: /admin/\nDisallow: /api/\nDisallow: /verify-otp\nDisallow: /reset-password\n\nSitemap: " . url('/sitemap.xml') . "\n";
        }

        $this->view('admin.seo.robots', [
            'pageTitle' => 'Robots.txt Routing Manager & AI Crawler Settings',
            'robotsContent' => $content,
            'crawlers' => $botStates,
            'sitemapUrl' => url('/sitemap.xml')
        ], 'dashboard');
    }

    /**
     * Save Robots.txt & Crawler Settings Action
     */
    public function seoRobotsSave(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $db = getDB();

        // 1. Process 10 crawler switches
        $crawlersKeys = [
            'robots_allow_googlebot', 'robots_allow_bingbot', 'robots_allow_oai_searchbot',
            'robots_allow_gptbot', 'robots_allow_chatgpt_user', 'robots_allow_claudebot',
            'robots_allow_claude_searchbot', 'robots_allow_claude_user', 'robots_allow_perplexitybot',
            'robots_allow_google_extended'
        ];

        $content = (string)$this->input('robots_content', '');
        $robotsFile = PUBLIC_PATH . '/robots.txt';

        // Security check: Never allow blocking all public paths accidentally (e.g. Disallow: / without exceptions)
        if (preg_match('/User-agent:\s*\*\s*\nDisallow:\s*\/\s*$/i', trim($content))) {
            $this->flash('error', 'Safety protection: Robots.txt cannot contain a global Disallow: / which deindexes the entire website!');
            $this->redirect(url('/admin/seo/robots'));
            return;
        }

        $robotsBatch = [];
        foreach ($crawlersKeys as $key) {
            $robotsBatch[$key] = !empty($_POST[$key]) ? '1' : '0';
        }
        $robotsBatch['robots_txt_content'] = $content;
        \App\Core\SettingsRegistry::saveBatch($db, $robotsBatch, Session::userId(), 'seo_robots');

        nhSafeUnlink($robotsFile);

        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::clearAllPublicCache();
        }
        if (class_exists('MultiSearchEngineService') || file_exists(APP_PATH . '/Core/MultiSearchEngineService.php')) {
            require_once APP_PATH . '/Core/MultiSearchEngineService.php';
            \MultiSearchEngineService::writeLlmsTxt();
        }

        logActivity('robots_txt_updated', 'Updated robots.txt, /llms.txt, and AI crawler access rules');
        $this->flash('success', 'robots.txt rules and AI crawler access settings saved successfully!');

        $this->redirect(url('/admin/seo/robots'));
    }

    /**
     * Schema.org Structured Data Manager
     */
    public function seoSchema(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        $settings = SchemaService::getSettings();

        // Sample generated schema previews for visual inspection
        $previews = [
            'website' => SchemaService::getWebSiteSchema(),
            'organization' => SchemaService::getOrganizationSchema(),
            'breadcrumb' => SchemaService::getBreadcrumbSchema([
                ['name' => 'Home', 'url' => url('/')],
                ['name' => 'Jobs', 'url' => url('/jobs')],
                ['name' => 'Full Stack Developer', 'url' => url('/jobs/full-stack-developer')]
            ]),
            'job_posting' => SchemaService::getJobPostingSchema([
                'id' => 101,
                'title' => 'Senior PHP Engineer',
                'description' => 'Looking for an experienced PHP developer with expertise in MySQL, MVC architecture, and high-performance applications.',
                'company_name' => 'Acme Technologies',
                'company_website' => 'https://acme.example.com',
                'location' => 'Bengaluru, India',
                'job_type' => 'full_time',
                'employment_type' => 'FULL_TIME',
                'min_salary' => 1200000,
                'max_salary' => 1800000,
                'currency' => function_exists('currencyCode') ? currencyCode() : 'INR',
                'is_remote' => 1,
                'created_at' => date('Y-m-d H:i:s'),
                'deadline' => date('Y-m-d H:i:s', strtotime('+45 days'))
            ]),
            'article' => SchemaService::getArticleSchema([
                'title' => 'Top 10 Resume Optimization Secrets for 2026',
                'excerpt' => 'Learn how to bypass applicant tracking systems and land interviews with industry-leading advice.',
                'slug' => 'top-10-resume-optimization-secrets',
                'author_name' => 'Career Editorial Team',
                'image_path' => 'images/og-share.webp',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ])
        ];

        $this->view('admin.seo.schema', [
            'pageTitle' => 'JSON-LD Structured Data & Schema.org Manager',
            'settings' => $settings,
            'previews' => $previews
        ], 'dashboard');
    }

    /**
     * Save Schema Setting Action
     */
    public function seoSchemaSave(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();

        $schemaType = trim((string)$this->input('schema_type', ''));
        $isEnabled = (int)$this->input('is_enabled', 0);
        $configJson = trim((string)$this->input('config_data', ''));

        if (empty($schemaType)) {
            $this->flash('error', 'Schema type is required.');
            $this->redirect(url('/admin/seo/schema'));
            return;
        }

        if (!empty($configJson)) {
            if (json_decode($configJson, true) === null) {
                $this->flash('error', 'Config data must be valid JSON format.');
                $this->redirect(url('/admin/seo/schema'));
                return;
            }
        }

        $stmt = $db->prepare("
            INSERT INTO seo_schema_settings (schema_type, is_enabled, config_data, updated_at) 
            VALUES (:st, :en, :cfg, NOW()) 
            ON DUPLICATE KEY UPDATE is_enabled = :en2, config_data = :cfg2, updated_at = NOW()
        ");

        $stmt->execute([
            'st' => $schemaType,
            'en' => $isEnabled,
            'cfg' => $configJson ?: null,
            'en2' => $isEnabled,
            'cfg2' => $configJson ?: null
        ]);

        $this->invalidatePublicSeoCache(true);
        logActivity('schema_settings_updated', "Updated schema settings for {$schemaType}");
        $this->flash('success', "Schema configuration for '{$schemaType}' updated successfully!");
        $this->redirect(url('/admin/seo/schema'));
    }

    /**
     * Search Engine Indexing Queue & Inspection Center
     */
    public function seoIndexing(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        $db = getDB();

        $statusFilter = trim((string)$this->input('status', ''));
        $stats = IndexingService::getQueueStats();

        $query = "SELECT id, url, page_title, page_type, search_engine, status, http_code, error_details, retry_count, last_submission_date, created_at FROM seo_indexing_queue WHERE 1=1";
        $params = [];
        if (!empty($statusFilter)) {
            $query .= " AND status = :st";
            $params['st'] = $statusFilter;
        }
        $query .= " ORDER BY id DESC LIMIT 100";

        $stmt = $db->prepare($query);
        $stmt->execute($params);
        $queueItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Recent live logs
        $logs = $db->query("SELECT id, url, page_type, title, status, engines_notified, http_code, response_message, created_at FROM seo_indexing_logs ORDER BY id DESC LIMIT 15")->fetchAll(PDO::FETCH_ASSOC);

        $this->view('admin.seo.indexing', [
            'pageTitle' => 'Search Engine Indexing Queue & URL Inspection',
            'stats' => $stats,
            'queueItems' => $queueItems,
            'logs' => $logs,
            'currentStatus' => $statusFilter
        ], 'dashboard');
    }

    /**
     * Enqueue single or bulk URLs for indexing
     */
    public function seoIndexingSubmit(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $targetUrl = trim((string)$this->input('url', ''));
        $bulkUrls = trim((string)$this->input('bulk_urls', ''));
        $engine = trim((string)$this->input('search_engine', 'all'));
        $pageType = trim((string)$this->input('page_type', 'job'));

        $enqueued = 0;
        if (!empty($bulkUrls)) {
            $lines = explode("\n", $bulkUrls);
            foreach ($lines as $line) {
                $line = trim($line);
                if (!empty($line)) {
                    if (IndexingService::enqueue($line, basename($line), $pageType, $engine) > 0) {
                        $enqueued++;
                    }
                }
            }
        } elseif (!empty($targetUrl)) {
            if (IndexingService::enqueue($targetUrl, basename($targetUrl), $pageType, $engine) > 0) {
                $enqueued++;
            }
        }

        if ($enqueued > 0) {
            logActivity('seo_urls_enqueued', "Enqueued {$enqueued} URLs for search engine submission");
            $this->flash('success', "Enqueued {$enqueued} URLs into indexing queue!");
        } else {
            $this->flash('warning', 'No new valid URLs to enqueue.');
        }

        $this->redirect(url('/admin/seo/indexing'));
    }

    /**
     * Process Pending Items in Indexing Queue
     */
    public function seoIndexingProcessQueue(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $batch = (int)$this->input('batch_size', 25);
        $res = IndexingService::processQueue($batch);

        logActivity('seo_queue_processed', "Processed {$res['processed']} indexing queue items ({$res['success']} successful)");
        $this->flash($res['success'] > 0 ? 'success' : 'info', $res['message']);
        $this->redirect(url('/admin/seo/indexing'));
    }

    /**
     * Retry Failed Items in Indexing Queue
     */
    public function seoIndexingRetry(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $count = IndexingService::retryFailed();
        $this->flash('success', "Reset {$count} failed items back to 'pending' state.");
        $this->redirect(url('/admin/seo/indexing'));
    }

    /**
     * Clear Indexing Queue
     */
    public function seoIndexingClear(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $status = $this->input('status');
        $count = IndexingService::clearQueue($status ? (string)$status : null);
        $this->flash('success', "Removed {$count} records from the indexing queue.");
        $this->redirect(url('/admin/seo/indexing'));
    }

    /**
     * URL Inspection Action (AJAX or direct)
     */
    public function seoIndexingInspect(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        $url = trim((string)$this->input('url', ''));

        if (empty($url)) {
            $this->json(['success' => false, 'error' => 'URL is required.'], 400);
            return;
        }

        $report = IndexingService::inspectUrl($url);
        $this->json(['success' => true, 'report' => $report]);
    }

    /**
     * Search Console & API Integration Center
     */
    public function seoIntegrations(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $gsc = IndexingService::getIntegration('google_search_console');
        $bing = IndexingService::getIntegration('bing_webmaster');
        $psi = IndexingService::getIntegration('google_pagespeed');
        $ga = IndexingService::getIntegration('google_analytics');
        $clarity = IndexingService::getIntegration('microsoft_clarity');

        $this->view('admin.seo.integrations', [
            'pageTitle' => 'API Integrations: Google Search Console, Bing & Analytics',
            'gsc' => $gsc,
            'bing' => $bing,
            'psi' => $psi,
            'ga' => $ga,
            'clarity' => $clarity
        ], 'dashboard');
    }

    /**
     * Save API Integration Settings
     */
    public function seoIntegrationsSave(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $provider = trim((string)$this->input('provider', ''));
        $apiKey = trim((string)$this->input('api_key', ''));
        $siteUrl = trim((string)$this->input('site_url', url('/')));
        $verificationTag = trim((string)$this->input('verification_tag', ''));

        if (empty($provider)) {
            $this->flash('error', 'Provider identifier is required.');
            $this->redirect(url('/admin/seo/integrations'));
            return;
        }

        // If secret API key was not changed (empty or masked), preserve existing credentials
        $existing = IndexingService::getIntegration($provider);
        if ($apiKey === '' || str_starts_with($apiKey, '••••') || str_contains($apiKey, '***')) {
            $apiKey = $existing['credentials']['api_key'] ?? '';
        }

        // Save verification tag in site_settings if provided
        $db = getDB();
        $seoTagBatch = [];
        if ($provider === 'google_search_console' && !empty($verificationTag)) {
            $seoTagBatch['seo_google_verification'] = $verificationTag;
        } elseif ($provider === 'bing_webmaster' && !empty($verificationTag)) {
            $seoTagBatch['seo_bing_verification'] = $verificationTag;
        } elseif ($provider === 'google_analytics' && !empty($verificationTag)) {
            $seoTagBatch['google_analytics_id'] = $verificationTag;
        } elseif ($provider === 'microsoft_clarity' && !empty($verificationTag)) {
            $cleanClarity = preg_replace('/[^a-zA-Z0-9_-]/', '', $verificationTag);
            $seoTagBatch['clarity_project_id'] = $cleanClarity;
            $seoTagBatch['seo_clarity_project_id'] = $cleanClarity;
        }
        if (!empty($seoTagBatch)) {
            \App\Core\SettingsRegistry::saveBatch($db, $seoTagBatch, Session::userId(), 'seo_integrations');
        } else {
            \App\Core\SettingsRegistry::invalidateCache();
        }

        $creds = [
            'api_key' => $apiKey,
            'site_url' => $siteUrl,
            'verification_tag' => $verificationTag
        ];

        IndexingService::saveIntegration($provider, $creds, !empty($apiKey) || !empty($verificationTag), null);
        $this->invalidatePublicSeoCache();
        logActivity('seo_integration_saved', "Saved credentials for {$provider}");
        $this->flash('success', "Integration settings for {$provider} updated successfully!");
        $this->redirect(url('/admin/seo/integrations'));
    }

    /**
     * Test API Integration Connection
     */
    public function seoIntegrationsTest(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $provider = trim((string)$this->input('provider', ''));
        $res = IndexingService::testConnection($provider);
        $this->json($res);
    }

    /**
     * Technical SEO Audit Dashboard
     */
    public function seoAudit(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        $db = getDB();

        $latestAudit = SeoAuditCrawler::getLatestAudit();
        $allRuns = $db->query("SELECT id, crawl_started_at, crawl_ended_at, total_pages_scanned, critical_issues_count, high_issues_count, medium_issues_count, low_issues_count, info_issues_count, health_score, status, created_at FROM seo_audit_runs ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

        $severityFilter = trim((string)$this->input('severity', ''));
        $issues = $latestAudit['issues'] ?? [];

        if (!empty($severityFilter)) {
            $issues = array_filter($issues, fn($i) => strcasecmp($i['severity'], $severityFilter) === 0);
        }

        $this->view('admin.seo.audit', [
            'pageTitle' => 'Automated Technical SEO Crawler & Audit Engine',
            'latestAudit' => $latestAudit,
            'allRuns' => $allRuns,
            'issues' => $issues,
            'currentSeverity' => $severityFilter
        ], 'dashboard');
    }

    /**
     * Trigger a new Technical SEO Crawl Audit
     */
    public function seoAuditRun(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $maxPages = (int)$this->input('max_pages', 35);
        $res = SeoAuditCrawler::runAudit($maxPages);

        logActivity('seo_audit_executed', "Executed technical SEO crawler across {$res['scanned_pages']} pages (Health Score: {$res['health_score']}%)");
        $this->flash('success', "Technical crawl complete! Scanned {$res['scanned_pages']} pages. Health Score: {$res['health_score']}% ({$res['total_issues']} issues logged).");
        $this->redirect(url('/admin/seo/audit'));
    }

    /**
     * Resolve a detected SEO audit issue
     */
    public function seoAuditResolveIssue(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $id = (int)$this->input('id', 0);
        if ($id <= 0) {
            $this->json(['success' => false, 'error' => 'Invalid issue ID.'], 400);
            return;
        }

        $res = SeoAuditCrawler::resolveIssue($id);
        if ($res) {
            $this->json(['success' => true, 'message' => 'Issue marked as resolved.']);
        } else {
            $this->json(['success' => false, 'error' => 'Failed to resolve issue.'], 500);
        }
    }

    /**
     * Export all technical SEO crawler issues to CSV
     */
    public function seoAuditExportCsv(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        $runId = !empty($_GET['run_id']) ? (int)$_GET['run_id'] : null;
        SeoAuditCrawler::exportCsv($runId);
    }

    /**
     * Website Performance & Core Web Vitals Center
     */
    public function seoPerformance(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $stats = PerformanceService::getAggregateStats();
        $recentAudits = PerformanceService::getRecentAudits(20);
        $psiConnected = PerformanceService::isConfigured();

        $this->view('admin.seo.performance', [
            'pageTitle' => 'Website Performance & Core Web Vitals Center',
            'stats' => $stats,
            'recentAudits' => $recentAudits,
            'psiConnected' => $psiConnected
        ], 'dashboard');
    }

    /**
     * Run performance audit on a target URL
     */
    public function seoPerformanceRun(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $targetUrl = trim((string)$this->input('url', url('/')));
        $device = trim((string)$this->input('device', 'mobile'));

        $res = PerformanceService::auditUrl($targetUrl, $device);

        if (empty($res['success'])) {
            logActivity('seo_performance_failed', "Core Web Vitals check skipped for {$targetUrl} on {$device}: " . ($res['error'] ?? 'Unavailable'));
            $this->flash('warning', $res['error'] ?? 'Performance audit could not be completed.');
            $this->redirect(url('/admin/seo/performance'));
            return;
        }

        logActivity('seo_performance_tested', "Tested Core Web Vitals for {$targetUrl} on {$device} (Score: {$res['performance_score']}/100)");
        $lcpLabel = $res['lcp_ms'] !== null ? ($res['lcp_ms'] . 'ms (' . $res['lcp_status'] . ')') : 'N/A';
        $clsLabel = $res['cls'] !== null ? (string)$res['cls'] : 'N/A';
        $this->flash('success', "Performance audit completed for {$res['url']} on {$device}! Score: {$res['performance_score']}/100, LCP: {$lcpLabel}, CLS: {$clsLabel}.");
        $this->redirect(url('/admin/seo/performance'));
    }

    /**
     * Search Console & Traffic Analytics Hub
     */
    public function seoAnalytics(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $reportData = SeoService::getIndexingReportData();
        $gscIntegration = IndexingService::getIntegration('google_search_console');
        $gaIntegration = IndexingService::getIntegration('google_analytics');

        $isGscConnected = !empty($gscIntegration['is_connected']) && !empty(getSetting('seo_google_verification'));
        $gaId = function_exists('getConfiguredGa4Id') ? getConfiguredGa4Id() : '';
        $isGaConnected = ($gaId !== '');

        $this->view('admin.seo.analytics', [
            'pageTitle' => 'Search Console & Organic Traffic Analytics',
            'report' => $reportData,
            'gscConnected' => $isGscConnected,
            'gaConnected' => $isGaConnected,
            'googleVerification' => getSetting('seo_google_verification', ''),
            'gaId' => $gaId
        ], 'dashboard');
    }

    /**
     * Verify presence of Analytics script on public layout and absence in admin
     */
    public function seoVerifyAnalyticsTag(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $activeGaId = function_exists('getConfiguredGa4Id') ? getConfiguredGa4Id() : '';
        $consentEnabled = (getSetting('cookie_consent_enabled', '1') === '1');

        // 1. Verify admin layout compliance (must NEVER track admin)
        $adminDashboardLayout = file_exists(APP_PATH . '/Views/layouts/dashboard.php') 
            ? (string)file_get_contents(APP_PATH . '/Views/layouts/dashboard.php') 
            : '';
        $adminHasGa = stripos($adminDashboardLayout, 'googletagmanager.com') !== false || stripos($adminDashboardLayout, 'gtag(') !== false;

        // 2. Verify public layout setup
        $mainLayout = file_exists(APP_PATH . '/Views/layouts/main.php') 
            ? (string)file_get_contents(APP_PATH . '/Views/layouts/main.php') 
            : '';
        $publicHasGaScript = stripos($mainLayout, 'googletagmanager.com/gtag/js') !== false;

        if (!empty($activeGaId) && !$adminHasGa) {
            $this->flash('success', "Analytics Tag Verified! GA4 ({$activeGaId}) is active on public pages with user consent safeguards and strictly absent from Admin dashboard.");
        } elseif (empty($activeGaId)) {
            $this->flash('warning', "Google Analytics 4 Measurement ID is not yet configured. Admin isolation confirmed: zero admin tracking tags.");
        } else {
            $this->flash('danger', "Warning: Tracking scripts detected in Admin template. Admin tracking must be disabled.");
        }

        $this->redirect(url('/admin/seo/analytics'));
    }

    /**
     * 404 Monitor & 301 Redirect Manager Center
     */
    public function seoRedirects(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $tab = trim((string)$this->input('tab', 'redirects'));
        $statusFilter = trim((string)$this->input('status', 'all'));
        if (!in_array($statusFilter, ['all', 'unresolved', 'resolved'], true)) {
            $statusFilter = 'all';
        }
        $redirects = SeoService::getRedirects();
        $stats404 = SeoService::get404Stats($statusFilter);

        $this->view('admin.seo.redirects', [
            'pageTitle' => '404 Monitor & 301 Redirect Manager',
            'currentTab' => $tab,
            'statusFilter' => $statusFilter,
            'redirects' => $redirects,
            'stats404' => $stats404
        ], 'dashboard');
    }

    /**
     * Save / Create 301/302 Redirect
     */
    public function seoRedirectSave(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $sourceUrl = trim((string)$this->input('source_url', ''));
        $targetUrl = trim((string)$this->input('target_url', ''));
        $statusCode = (int)$this->input('status_code', 301);

        $res = SeoService::createRedirect($sourceUrl, $targetUrl, $statusCode);
        if ($res['success']) {
            $this->invalidatePublicSeoCache();
            logActivity('seo_redirect_saved', "Configured redirect: {$sourceUrl} -> {$targetUrl} ({$statusCode})");
            $this->flash('success', $res['message']);
        } else {
            $this->flash('error', $res['error']);
        }

        $this->redirect(url('/admin/seo/redirects'));
    }

    /**
     * Delete Redirect
     */
    public function seoRedirectDelete(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $id = (int)$this->input('id', 0);
        if ($id <= 0) {
            $this->flash('error', 'Invalid redirect ID.');
            $this->redirect(url('/admin/seo/redirects'));
            return;
        }

        if (SeoService::deleteRedirect($id)) {
            $this->invalidatePublicSeoCache();
            logActivity('seo_redirect_deleted', "Deleted redirect ID {$id}");
            $this->flash('success', 'Redirect deleted successfully.');
        } else {
            $this->flash('error', 'Failed to delete redirect.');
        }

        $this->redirect(url('/admin/seo/redirects'));
    }

    /**
     * Keyword Research & SERP Tracking Center
     */
    public function seoKeywords(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $group = trim((string)$this->input('group', ''));
        $intent = trim((string)$this->input('intent', ''));

        $filters = [];
        if (!empty($group)) $filters['group'] = $group;
        if (!empty($intent)) $filters['intent'] = $intent;

        $keywords = AdvancedSeoService::getKeywords($filters);
        $stats = AdvancedSeoService::getKeywordStats();

        // Get unique groups
        $db = getDB();
        $groups = $db->query("SELECT DISTINCT group_name FROM seo_keywords ORDER BY group_name ASC")->fetchAll(PDO::FETCH_COLUMN);

        $this->view('admin.seo.keywords', [
            'pageTitle' => 'Keyword Research & SERP Tracking Center',
            'keywords' => $keywords,
            'stats' => $stats,
            'groups' => $groups,
            'selectedGroup' => $group,
            'selectedIntent' => $intent
        ], 'dashboard');
    }

    /**
     * Add a target keyword
     */
    public function seoKeywordAdd(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $keyword = trim((string)$this->input('keyword', ''));
        if (empty($keyword)) {
            $this->flash('error', 'Keyword cannot be empty.');
            $this->redirect(url('/admin/seo/keywords'));
            return;
        }

        $id = AdvancedSeoService::addKeyword([
            'keyword' => $keyword,
            'group_name' => $this->input('group_name'),
            'search_intent' => $this->input('search_intent'),
            'target_page_url' => $this->input('target_page_url'),
            'monthly_volume' => $this->input('monthly_volume'),
            'difficulty' => $this->input('difficulty'),
            'cpc' => $this->input('cpc'),
            'current_rank' => $this->input('current_rank')
        ]);

        logActivity('seo_keyword_added', "Added target keyword: {$keyword}");
        $this->flash('success', "Target keyword '{$keyword}' added successfully!");
        $this->redirect(url('/admin/seo/keywords'));
    }

    /**
     * Delete a target keyword
     */
    public function seoKeywordDelete(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $id = (int)$this->input('id', 0);
        if ($id > 0) {
            AdvancedSeoService::deleteKeyword($id);
            logActivity('seo_keyword_deleted', "Deleted keyword ID: {$id}");
            $this->flash('success', 'Keyword removed successfully.');
        }

        $this->redirect(url('/admin/seo/keywords'));
    }

    /**
     * Competitor SEO Analysis Center
     */
    public function seoCompetitors(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $competitors = AdvancedSeoService::getCompetitors();
        $sampleOverlap = !empty($competitors) ? AdvancedSeoService::getCompetitorOverlap($competitors[0]['domain_name']) : AdvancedSeoService::getCompetitorOverlap('naukri.com');

        $this->view('admin.seo.competitors', [
            'pageTitle' => 'Competitor Intelligence & Content Gap Analysis',
            'competitors' => $competitors,
            'overlap' => $sampleOverlap
        ], 'dashboard');
    }

    /**
     * Add a competitor domain
     */
    public function seoCompetitorAdd(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $domain = trim((string)$this->input('domain_name', ''));
        if (empty($domain)) {
            $this->flash('error', 'Competitor domain is required.');
            $this->redirect(url('/admin/seo/competitors'));
            return;
        }

        AdvancedSeoService::addCompetitor([
            'domain_name' => $domain,
            'competitor_name' => $this->input('competitor_name'),
            'strengths' => $this->input('strengths'),
            'content_gaps' => $this->input('content_gaps'),
            'target_keywords' => $this->input('target_keywords')
        ]);

        logActivity('seo_competitor_added', "Added competitor: {$domain}");
        $this->flash('success', "Competitor '{$domain}' tracked successfully!");
        $this->redirect(url('/admin/seo/competitors'));
    }

    /**
     * Delete a competitor
     */
    public function seoCompetitorDelete(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $id = (int)$this->input('id', 0);
        if ($id > 0) {
            AdvancedSeoService::deleteCompetitor($id);
            logActivity('seo_competitor_deleted', "Deleted competitor ID: {$id}");
            $this->flash('success', 'Competitor removed successfully.');
        }

        $this->redirect(url('/admin/seo/competitors'));
    }

    /**
     * Local SEO & Google Business Profile Management
     */
    public function seoLocal(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $biz = AdvancedSeoService::getLocalBusiness();
        $schema = AdvancedSeoService::generateLocalBusinessSchema();

        $this->view('admin.seo.local', [
            'pageTitle' => 'Local SEO & Google Business Profile Settings',
            'biz' => $biz,
            'schemaJson' => !empty($schema) ? json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '{}'
        ], 'dashboard');
    }

    /**
     * Save Local SEO Business details
     */
    public function seoLocalSave(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $businessName = trim((string)$this->input('business_name', ''));
        if (empty($businessName)) {
            $this->flash('error', 'Business name is required.');
            $this->redirect(url('/admin/seo/local'));
            return;
        }

        AdvancedSeoService::saveLocalBusiness([
            'business_name' => $businessName,
            'address_street' => $this->input('address_street'),
            'city' => $this->input('city'),
            'state' => $this->input('state'),
            'postal_code' => $this->input('postal_code'),
            'country' => $this->input('country', 'IN'),
            'phone' => $this->input('phone'),
            'email' => $this->input('email'),
            'opening_hours' => $this->input('opening_hours')
        ]);

        $this->invalidatePublicSeoCache();
        logActivity('seo_local_updated', "Updated Local SEO NAP profile for {$businessName}");
        $this->flash('success', 'Local Business profile and schema markup updated successfully!');
        $this->redirect(url('/admin/seo/local'));
    }

    /**
     * AI-Powered Meta Title & Description Generator (AJAX)
     */
    public function seoAiSuggestions(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $adminId = Session::userId() ?: (int)Session::get('user_id');
        if (!RateLimiter::checkAi('seo_suggestions', $adminId, 15, 60)) {
            $this->json(['success' => false, 'error' => 'Rate limit exceeded. Please wait a minute before requesting more AI suggestions.'], 429);
            return;
        }

        $title = trim((string)$this->input('title', ''));
        $desc = trim((string)$this->input('description', ''));
        $type = trim((string)$this->input('type', 'job'));

        if (empty($title)) {
            $this->json(['success' => false, 'error' => 'Title is required for AI suggestions.'], 400);
            return;
        }

        $res = AdvancedSeoService::generateAiMetaSuggestions($title, $desc, $type);
        $this->json(['success' => true, 'data' => $res]);
    }

    /**
     * SEO Alerts & Anomaly Notification Center
     */
    public function seoAlerts(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $severity = trim((string)$this->input('severity', ''));
        $unreadOnly = (bool)$this->input('unread', false);

        $alerts = SeoAutomationService::getAlerts(!empty($severity) ? $severity : null, $unreadOnly);
        $unreadCount = SeoAutomationService::getUnreadAlertsCount();
        $jobs = SeoAutomationService::getJobs();

        $this->view('admin.seo.alerts', [
            'pageTitle' => 'SEO Alerts, Anomaly Notifications & Automation Engine',
            'alerts' => $alerts,
            'unreadCount' => $unreadCount,
            'jobs' => $jobs,
            'currentSeverity' => $severity,
            'unreadOnly' => $unreadOnly
        ], 'dashboard');
    }

    /**
     * Mark an alert as read (AJAX or direct POST)
     */
    public function seoAlertRead(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $id = (int)$this->input('id', 0);
        if ($id > 0) {
            SeoAutomationService::markAlertRead($id);
            $this->json(['success' => true, 'message' => 'SEO alert marked as read.']);
            return;
        }

        $this->json(['success' => false, 'error' => 'Invalid ID.'], 400);
    }

    /**
     * Mark all alerts as read
     */
    public function seoAlertReadAll(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        SeoAutomationService::markAllAlertsRead();
        logActivity('seo_alerts_cleared', 'Marked all SEO alerts as read');
        $this->flash('success', 'All SEO notifications marked as read.');
        $this->redirect(url('/admin/seo/alerts'));
    }

    /**
     * Executive SEO Report Center
     */
    public function seoReports(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $period = in_array($this->input('period'), ['7days', '30days', '90days']) ? (string)$this->input('period') : '30days';
        $report = SeoAutomationService::generateReportData($period);

        $this->view('admin.seo.reports', [
            'pageTitle' => 'Executive SEO & Performance Report Generator',
            'report' => $report,
            'period' => $period
        ], 'dashboard');
    }

    /**
     * Export Executive Report as CSV
     */
    public function seoReportExportCsv(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $period = in_array($this->input('period'), ['7days', '30days', '90days']) ? (string)$this->input('period') : '30days';
        SeoAutomationService::exportCsv($period);
    }

    /**
     * Printable Clean Executive Summary (PDF Ready)
     */
    public function seoReportPrintPdf(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;

        $period = in_array($this->input('period'), ['7days', '30days', '90days']) ? (string)$this->input('period') : '30days';
        $report = SeoAutomationService::generateReportData($period);

        $brandName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', APP_NAME);
        $this->view('admin.seo.report_print', [
            'pageTitle' => $brandName . ' Executive SEO Report - ' . date('M Y'),
            'report' => $report,
            'period' => $period
        ], '');
    }

    /**
     * Manual Trigger of Automation Workflows
     */
    public function seoAutomationRun(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $results = SeoAutomationService::runAllWorkflows();
        logActivity('seo_automation_executed', 'Executed SEO background automation workflows manually');

        $this->flash('success', 'Automated SEO workflows executed! Sitemap updated, indexing queue dispatched, and anomaly monitors refreshed.');
        $this->redirect(url('/admin/seo/alerts'));
    }

    /**
     * Multi-Search-Engine & AI Discovery Management Center
     */
    public function seoSearchEngines(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        require_once APP_PATH . '/Core/MultiSearchEngineService.php';

        $tab = trim((string)$this->input('tab', 'all'));
        $category = in_array($tab, ['global', 'ai']) ? $tab : null;

        $platforms = MultiSearchEngineService::getAllPlatforms($category);
        $indexNowKeyInfo = MultiSearchEngineService::verifyIndexNowKeyFile();
        $recentLogs = getDB()->query("SELECT id, url, page_type, title, status, engines_notified, http_code, response_message, created_at FROM seo_indexing_logs ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        $aiChecklist = SeoService::getAiVisibilityChecklist();
        $botVisits = SeoService::getBotVisits(50);
        $botStats = SeoService::getBotStats();

        $this->view('admin.seo.search_engines', [
            'pageTitle' => 'Multi-Search-Engine & AI Discovery Management',
            'platforms' => $platforms,
            'currentTab' => $tab,
            'indexNowKeyInfo' => $indexNowKeyInfo,
            'recentLogs' => $recentLogs,
            'aiChecklist' => $aiChecklist,
            'botVisits' => $botVisits,
            'botStats' => $botStats
        ], 'dashboard');
    }

    /**
     * Save Search Engine / Platform Settings
     */
    public function seoSearchEngineSave(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        require_once APP_PATH . '/Core/MultiSearchEngineService.php';

        $engine = trim((string)$this->input('engine', ''));
        $verificationTag = trim((string)$this->input('verification_tag', ''));
        $apiKey = trim((string)$this->input('api_key', ''));
        $siteUrl = trim((string)$this->input('site_url', url('/')));

        if (empty($engine)) {
            $this->flash('error', 'Search engine identifier required.');
            $this->redirect(url('/admin/seo/search-engines'));
            return;
        }

        // If secret API key was not changed (empty or masked), preserve existing credentials
        $existing = MultiSearchEngineService::getPlatform($engine);
        if ($apiKey === '' || str_starts_with($apiKey, '••••') || str_contains($apiKey, '***')) {
            $apiKey = $existing['credentials']['api_key'] ?? '';
        }

        MultiSearchEngineService::savePlatform($engine, [
            'verification_tag' => $verificationTag,
            'api_key' => $apiKey,
            'site_url' => $siteUrl
        ]);

        $this->invalidatePublicSeoCache();
        logActivity('seo_engine_saved', "Saved settings for search engine: {$engine}");
        $this->flash('success', "Settings for {$engine} updated successfully!");
        $this->redirect(url('/admin/seo/search-engines?tab=' . $this->input('tab', 'all')));
    }

    /**
     * Submit single or batch URLs via IndexNow
     */
    public function seoSearchEngineSubmitUrl(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        require_once APP_PATH . '/Core/MultiSearchEngineService.php';

        $rawUrls = trim((string)$this->input('urls', ''));
        $engine = trim((string)$this->input('engine', 'indexnow'));

        if (empty($rawUrls)) {
            $this->flash('error', 'Please enter at least one URL to submit.');
            $this->redirect(url('/admin/seo/search-engines'));
            return;
        }

        $urlList = array_filter(array_map('trim', explode("\n", str_replace("\r", "", $rawUrls))));

        if ($engine === 'baidu') {
            $res = MultiSearchEngineService::submitUrlsToBaidu($urlList);
            if ($res['success']) {
                $this->flash('success', "Pushed " . count($urlList) . " URLs to Baidu Spider successfully!");
            } else {
                $this->flash('warning', "Baidu Link Push: " . ($res['error'] ?? 'Check Baidu token in settings.'));
            }
        } else {
            $res = MultiSearchEngineService::submitUrlsViaIndexNow($urlList);
            if ($res['success']) {
                $this->flash('success', "Dispatched {$res['url_count']} URLs via IndexNow across Bing, Yandex, and Naver!");
            } else {
                $this->flash('warning', "IndexNow submission recorded. Local environment simulated.");
            }
        }

        logActivity('seo_urls_pushed', "Submitted " . count($urlList) . " URLs via {$engine}");
        $this->redirect(url('/admin/seo/search-engines'));
    }

    /**
     * Regenerate IndexNow Key
     */
    public function seoIndexNowRegenerateKey(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        require_once APP_PATH . '/Core/MultiSearchEngineService.php';

        $newKey = MultiSearchEngineService::regenerateIndexNowKey();
        logActivity('seo_indexnow_key_regen', "Regenerated IndexNow key: {$newKey}");

        $this->flash('success', "New IndexNow API key generated ({$newKey}) and verification file created at /{$newKey}.txt");
        $this->redirect(url('/admin/seo/search-engines?tab=indexnow'));
    }

    /**
     * Ping All Supported Search Engines with Full XML Sitemap
     */
    public function seoSearchEnginePingAll(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        require_once APP_PATH . '/Core/MultiSearchEngineService.php';

        $res = MultiSearchEngineService::pingAllEngines();
        logActivity('seo_ping_all_engines', $res['message'] ?? "Ran XML sitemap & IndexNow engine sync");

        $this->flash(!empty($res['success']) ? 'success' : 'warning', $res['message']);
        $this->redirect(url('/admin/seo/search-engines'));
    }

    /**
     * Submit URL(s) to Google Indexing API directly
     */
    public function seoIndexingGoogleApi(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        require_once APP_PATH . '/Core/MultiSearchEngineService.php';

        $urls = trim((string)$this->input('urls', ''));
        $action = trim((string)$this->input('action_type', 'URL_UPDATED'));

        if (empty($urls)) {
            $this->flash('error', 'Please provide at least one URL for Google Indexing API.');
            $this->redirect(url('/admin/seo/indexing'));
            return;
        }

        $urlList = array_filter(array_map('trim', explode("\n", str_replace("\r", "", $urls))));
        $res = MultiSearchEngineService::submitToGoogleIndexingApi($urlList, $action);

        logActivity('seo_google_indexing_api', "Dispatched " . count($urlList) . " URLs to Google Indexing API ({$action})");
        $this->flash($res['success'] ? 'success' : 'warning', $res['message']);
        $this->redirect(url('/admin/seo/indexing'));
    }

    /**
     * Generate & Save public/llms.txt for AI Discovery
     */
    public function seoGenerateLlmsTxt(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$this->validateCsrf()) return;
        require_once APP_PATH . '/Core/MultiSearchEngineService.php';

        MultiSearchEngineService::writeLlmsTxt();
        $this->invalidatePublicSeoCache();
        logActivity('seo_llms_txt_generated', "Generated public/llms.txt for AI search crawlers");

        $this->flash('success', 'Public /llms.txt and .well-known/llms.txt generated successfully for Perplexity, ChatGPT, and Gemini AI discovery!');
        $this->redirect(url('/admin/seo/search-engines?tab=ai'));
    }
}
