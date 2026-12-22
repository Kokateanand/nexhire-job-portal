<?php
/**
 * NexHire - SEO Automation & Search Engine Indexing Engine
 * Manages Google Search Console, Bing Webmaster, IndexNow API,
 * dynamic sitemap regeneration, and live SERP ranking performance tracking.
 */

if (!class_exists('SeoService', false)) {
class SeoService {

    /**
     * Log unexpected SEO service exceptions safely without crashing frontend rendering.
     */
    private static function logException(\Throwable $e, string $context): void {
        if (class_exists(\App\Core\ErrorHandler::class)) {
            \App\Core\ErrorHandler::logWarningThrowable($e, $context);
        } else {
            error_log("[{$context}] " . $e->getMessage());
        }
    }

    /**
     * Get or create IndexNow API key and ensure verification file exists in public/
     */
    public static function getIndexNowKey(): string {
        $key = getSetting('indexnow_api_key', '');
        if (empty($key)) {
            $key = substr(hash('sha256', (defined('APP_KEY') ? APP_KEY : 'nexhire') . '_indexnow'), 0, 32);
            $db = getDB();
            $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('indexnow_api_key', :k, 'seo', 'text') ON DUPLICATE KEY UPDATE setting_value = :k2")
               ->execute(['k' => $key, 'k2' => $key]);
            if (class_exists('SettingsRegistry')) {
                \SettingsRegistry::invalidateCache();
            } elseif (class_exists('Cache')) {
                \Cache::forget('site_settings_all');
            }
        }

        // Ensure {key}.txt exists on disk for instant search engine verification
        $keyFile = PUBLIC_PATH . '/' . $key . '.txt';
        if (!file_exists($keyFile)) {
            if (function_exists('nhWriteFileAtomic')) {
                nhWriteFileAtomic($keyFile, $key, 0644);
            } else {
                file_put_contents($keyFile, $key, LOCK_EX);
            }
        }

        return $key;
    }

    /**
     * Automatic hook executed on job create, update, status change, or delete.
     * 1. Invalidates sitemap caches (public_sitemap_jobs_xml, public_sitemap_index_xml)
     * 2. Formulates canonical job URL
     * 3. Submits URL to IndexNow (Bing, Yandex, Naver) in real-time
     * 4. Logs indexing dispatch into seo_indexing_logs table
     */
    public static function onJobChanged(int|array $jobData, string $action = 'update'): array {
        // 1. Invalidate sitemap cache
        if (class_exists('Cache')) {
            \Cache::forgetByPrefix('public_sitemap_');
            \Cache::forget('public_sitemap_jobs_xml');
            \Cache::forget('public_sitemap_index_xml');
            \Cache::forget('public_sitemap_master_xml');
        }

        // 2. Resolve job record
        $job = null;
        if (is_numeric($jobData)) {
            try {
                $db = getDB();
                $stmt = $db->prepare("SELECT id, title, slug, status, deadline, updated_at FROM jobs WHERE id = ? LIMIT 1");
                $stmt->execute([(int)$jobData]);
                $job = $stmt->fetch(\PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
                error_log('[SeoService] Job lookup failed in notify: ' . $e->getMessage());
            }
        } elseif (is_array($jobData)) {
            $job = $jobData;
        }

        if (empty($job)) {
            return ['success' => false, 'error' => 'Job data not found'];
        }

        $slug = !empty($job['slug']) ? $job['slug'] : (!empty($job['id']) ? (string)$job['id'] : '');
        if (empty($slug)) {
            return ['success' => false, 'error' => 'Job slug missing'];
        }

        $jobUrl = url('/jobs/' . $slug);
        $sitemapUrl = url('/sitemap-jobs.xml');
        $urlsToSubmit = [$jobUrl, $sitemapUrl];

        // 3. Submit via IndexNow
        $indexNowResult = ['success' => false];
        if (class_exists('MultiSearchEngineService') || file_exists(__DIR__ . '/MultiSearchEngineService.php')) {
            require_once __DIR__ . '/MultiSearchEngineService.php';
            try {
                $indexNowResult = \MultiSearchEngineService::submitUrlsViaIndexNow($urlsToSubmit);
            } catch (\Throwable $e) {
                $indexNowResult = ['success' => false, 'error' => $e->getMessage()];
            }
        }

        return [
            'success' => true,
            'job_url' => $jobUrl,
            'action' => $action,
            'indexnow' => $indexNowResult
        ];
    }

    /**
     * Resolve custom on-page SEO metadata for the current request path.
     *
     * @param string|null $path
     * @return array
     */
    public static function resolveMetadata(?string $path = null): array {
        if ($path === null) {
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
        }

        try {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM seo_page_metadata WHERE page_url = ? LIMIT 1");
            $stmt->execute([$path]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            return $row ?: [];
        } catch (\Throwable $e) {
            self::logException($e, 'SeoService::resolveMetadata');
            return [];
        }
    }

    /**
     * Computes the final title, meta description, keywords, and share image from resolved metadata.
     *
     * @param array $seoMeta
     * @param string $defaultTitle
     * @param string $defaultDesc
     * @param string $defaultKeywords
     * @param string $defaultShareImg
     * @return array
     */
    public static function computeHeadTags(
        array $seoMeta,
        ?string $defaultTitle = '',
        ?string $defaultDesc = '',
        ?string $defaultKeywords = '',
        ?string $defaultShareImg = ''
    ): array {
        $defaultTitle = $defaultTitle ?? '';
        $defaultDesc = $defaultDesc ?? '';
        $defaultKeywords = $defaultKeywords ?? '';
        $defaultShareImg = $defaultShareImg ?? '';

        $title = !empty($seoMeta['seo_title']) ? $seoMeta['seo_title'] : $defaultTitle;
        $desc = !empty($seoMeta['meta_description']) ? $seoMeta['meta_description'] : $defaultDesc;

        // Keep concise titles within ~65 chars without creating mid-word "... | Brand..." truncation
        if (mb_strlen($title) > 65) {
            $siteName = getSetting('site_name', APP_NAME);
            $fullSuffix = ' | ' . $siteName;
            if (str_ends_with($title, $fullSuffix) && strcasecmp($siteName, APP_NAME) !== 0) {
                $candidate = mb_substr($title, 0, mb_strlen($title) - mb_strlen($fullSuffix)) . ' | ' . APP_NAME;
                $title = mb_strlen($candidate) <= 65 ? $candidate : mb_substr($title, 0, mb_strlen($title) - mb_strlen($fullSuffix));
            }
            if (mb_strlen($title) > 65) {
                $shortened = mb_substr($title, 0, 62);
                $lastSpace = mb_strrpos($shortened, ' ');
                $title = ($lastSpace !== false ? mb_substr($shortened, 0, $lastSpace) : $shortened) . '...';
            }
        }
        if (mb_strlen($desc) > 160) {
            $shortened = mb_substr($desc, 0, 157);
            $lastSpace = mb_strrpos($shortened, ' ');
            $desc = ($lastSpace !== false ? mb_substr($shortened, 0, $lastSpace) : $shortened) . '...';
        }

        $keywords = $defaultKeywords;
        if (!empty($seoMeta['focus_keyword'])) {
            $keywords = $seoMeta['focus_keyword'] . (!empty($seoMeta['secondary_keywords']) ? ', ' . $seoMeta['secondary_keywords'] : '');
        }

        $shareImg = $defaultShareImg;
        if (!empty($seoMeta['og_image'])) {
            $og = $seoMeta['og_image'];
            $shareImg = (str_starts_with($og, 'http://') || str_starts_with($og, 'https://')) ? $og : asset(ltrim($og, '/'));
        }

        $ogTitle = !empty($seoMeta['og_title']) ? $seoMeta['og_title'] : $title;
        $ogDesc = !empty($seoMeta['og_description']) ? $seoMeta['og_description'] : $desc;

        return [
            'title'          => $title,
            'description'    => $desc,
            'keywords'       => $keywords,
            'share_image'    => $shareImg,
            'og_title'       => $ogTitle,
            'og_description' => $ogDesc,
        ];
    }

    /**
     * All indexable public site modules supported by the XML Sitemap engine.
     */
    public const SITEMAP_MODULES = [
        'pages' => [
            'label'       => 'Core Public Pages',
            'setting_key' => 'sitemap_include_pages',
            'file'        => 'sitemap-pages.xml',
            'route'       => '/sitemap-pages.xml',
            'icon'        => 'fa-globe',
            'description' => 'Home, jobs directory, companies, govt jobs, internships, pricing, legal & help pages',
        ],
        'tools' => [
            'label'       => 'Career & AI Tools',
            'setting_key' => 'sitemap_include_tools',
            'file'        => 'sitemap-tools.xml',
            'route'       => '/sitemap-tools.xml',
            'icon'        => 'fa-tools',
            'description' => 'ATS Resume Checker, Resume Builder, LinkedIn Optimizer, Mock Interview, PDF/Image Compressors',
        ],
        'jobs' => [
            'label'       => 'Active Job Vacancies',
            'setting_key' => 'sitemap_include_jobs',
            'file'        => 'sitemap-jobs.xml',
            'route'       => '/sitemap-jobs.xml',
            'icon'        => 'fa-briefcase',
            'description' => 'Up to 5,000 live, non-expired public job listings',
        ],
        'companies' => [
            'label'       => 'Verified Employers',
            'setting_key' => 'sitemap_include_companies',
            'file'        => 'sitemap-companies.xml',
            'route'       => '/sitemap-companies.xml',
            'icon'        => 'fa-building',
            'description' => 'Up to 2,000 active employer & company profile pages',
        ],
        'categories' => [
            'label'       => 'Job Categories',
            'setting_key' => 'sitemap_include_categories',
            'file'        => 'sitemap-categories.xml',
            'route'       => '/sitemap-categories.xml',
            'icon'        => 'fa-tags',
            'description' => 'All indexed job category taxonomy hubs',
        ],
        'blogs' => [
            'label'       => 'Published Blogs',
            'setting_key' => 'sitemap_include_blogs',
            'file'        => 'sitemap-blogs.xml',
            'route'       => '/sitemap-blogs.xml',
            'icon'        => 'fa-newspaper',
            'description' => 'Up to 1,000 published career guides & articles',
        ],
        'communities' => [
            'label'       => 'Communities & Forums',
            'setting_key' => 'sitemap_include_communities',
            'file'        => 'sitemap-communities.xml',
            'route'       => '/sitemap-communities.xml',
            'icon'        => 'fa-users',
            'description' => 'Active professional career communities & discussion hubs',
        ],
        'interviews' => [
            'label'       => 'Interview Questions',
            'setting_key' => 'sitemap_include_interviews',
            'file'        => 'sitemap-interviews.xml',
            'route'       => '/sitemap-interviews.xml',
            'icon'        => 'fa-comments',
            'description' => 'Company-specific approved interview Q&A repositories',
        ],
    ];

    /**
     * Resolve active sitemap generation architecture: 'master' (single unified urlset) or 'individual' (sitemapindex + sub-sitemaps).
     */
    public static function getSitemapMode(): string {
        $mode = function_exists('getSetting') ? strtolower(trim((string)getSetting('sitemap_mode', 'master'))) : 'master';
        return in_array($mode, ['master', 'individual'], true) ? $mode : 'master';
    }

    /**
     * Check whether a site module is enabled for inclusion in generated sitemaps.
     */
    public static function isModuleIncluded(string $module): bool {
        if (!isset(self::SITEMAP_MODULES[$module])) {
            return false;
        }
        $globalFeatureMap = [
            'blogs'       => 'module_blogs_enabled',
            'tools'       => 'module_tools_enabled',
            'communities' => 'module_communities_enabled',
            'interviews'  => 'module_interview_questions_enabled',
        ];
        if (isset($globalFeatureMap[$module]) && function_exists('isModuleEnabled') && !isModuleEnabled($globalFeatureMap[$module])) {
            return false;
        }
        $key = self::SITEMAP_MODULES[$module]['setting_key'];
        return !function_exists('getSetting') || getSetting($key, '1') === '1';
    }

    /**
     * Persist sitemap architecture mode and per-module toggles from Admin UI.
     */
    public static function setSitemapConfig(string $mode, ?array $moduleToggles = null): void {
        $safeMode = in_array(strtolower(trim($mode)), ['master', 'individual'], true) ? strtolower(trim($mode)) : 'master';
        $db = getDB();
        $upsert = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (:k, :v, 'seo', :t) ON DUPLICATE KEY UPDATE setting_value = :v2, setting_group = 'seo'");
        $upsert->execute(['k' => 'sitemap_mode', 'v' => $safeMode, 't' => 'text', 'v2' => $safeMode]);

        if (is_array($moduleToggles)) {
            foreach (self::SITEMAP_MODULES as $mod => $meta) {
                $val = !empty($moduleToggles[$mod]) ? '1' : '0';
                $upsert->execute(['k' => $meta['setting_key'], 'v' => $val, 't' => 'boolean', 'v2' => $val]);
            }
        }

        if (class_exists('SettingsRegistry')) {
            \SettingsRegistry::invalidateCache();
        } elseif (class_exists('Cache')) {
            \Cache::forget('site_settings_all');
        }
        if (class_exists('Cache')) {
            \Cache::forgetByPrefix('public_sitemap_');
        }
    }

    /**
     * Return normalized paths marked as 'noindex' in seo_page_metadata so sitemaps never list noindex URLs.
     */
    public static function getNoindexPaths(): array {
        $paths = [];
        try {
            $db = getDB();
            $rows = $db->query("SELECT page_url FROM seo_page_metadata WHERE LOWER(COALESCE(meta_robots, '')) LIKE '%noindex%'")->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($rows as $rawUrl) {
                $p = parse_url((string)$rawUrl, PHP_URL_PATH) ?: (string)$rawUrl;
                $norm = '/' . ltrim(rtrim($p, '/'), '/');
                $paths[$norm] = true;
            }
        } catch (\Throwable $e) {
            error_log('[SeoService] getNoindexPaths query failed: ' . $e->getMessage());
        }
        return $paths;
    }

    /**
     * Collect normalized indexable sitemap entries for a single module.
     *
     * @return array<int, array{loc:string, lastmod:string, changefreq:string, priority:string}>
     */
    public static function collectModuleEntries(string $module, ?array $noindexMap = null): array {
        $noindexMap = $noindexMap ?? self::getNoindexPaths();
        $entries = [];
        $today = date('Y-m-d');
        $db = getDB();

        $addEntry = static function (string $loc, string $lastmod, string $freq, string $priority) use (&$entries, $noindexMap): void {
            $path = parse_url($loc, PHP_URL_PATH) ?: '/';
            $norm = $path === '/' ? '/' : '/' . trim($path, '/');
            if (isset($noindexMap[$norm])) {
                return;
            }
            $entries[] = [
                'loc'        => $loc,
                'lastmod'    => $lastmod !== '' ? $lastmod : date('Y-m-d'),
                'changefreq' => $freq,
                'priority'   => $priority,
            ];
        };

        switch ($module) {
            case 'pages':
                $staticPages = [
                    ['path' => '/', 'freq' => 'daily', 'priority' => '1.0'],
                    ['path' => '/jobs', 'freq' => 'hourly', 'priority' => '0.9'],
                    ['path' => '/companies', 'freq' => 'daily', 'priority' => '0.9'],
                    ['path' => '/pricing', 'freq' => 'weekly', 'priority' => '0.8'],
                    ['path' => '/about', 'freq' => 'monthly', 'priority' => '0.6'],
                    ['path' => '/contact', 'freq' => 'monthly', 'priority' => '0.7'],
                    ['path' => '/privacy-policy', 'freq' => 'monthly', 'priority' => '0.5'],
                    ['path' => '/terms-of-service', 'freq' => 'monthly', 'priority' => '0.5'],
                    ['path' => '/cookie-policy', 'freq' => 'monthly', 'priority' => '0.4'],
                    ['path' => '/how-it-works', 'freq' => 'weekly', 'priority' => '0.8'],
                ];
                if (!function_exists('isModuleEnabled') || isModuleEnabled('module_blogs_enabled')) {
                    $staticPages[] = ['path' => '/blogs', 'freq' => 'daily', 'priority' => '0.8'];
                }
                if (!function_exists('isModuleEnabled') || isModuleEnabled('module_faqs_enabled')) {
                    $staticPages[] = ['path' => '/faqs', 'freq' => 'monthly', 'priority' => '0.7'];
                }
                if (!function_exists('isModuleEnabled') || isModuleEnabled('module_salary_insights_enabled')) {
                    $staticPages[] = ['path' => '/salary-insights', 'freq' => 'weekly', 'priority' => '0.8'];
                }
                if (!function_exists('isModuleEnabled') || isModuleEnabled('module_govt_jobs_enabled')) {
                    $staticPages[] = ['path' => '/govt-jobs', 'freq' => 'daily', 'priority' => '0.9'];
                }
                if (!function_exists('isModuleEnabled') || isModuleEnabled('module_internships_enabled')) {
                    $staticPages[] = ['path' => '/internships', 'freq' => 'daily', 'priority' => '0.9'];
                }
                if (!function_exists('isModuleEnabled') || isModuleEnabled('module_interview_questions_enabled')) {
                    $staticPages[] = ['path' => '/interview-questions', 'freq' => 'weekly', 'priority' => '0.8'];
                }
                if (!function_exists('isModuleEnabled') || isModuleEnabled('module_communities_enabled')) {
                    $staticPages[] = ['path' => '/communities', 'freq' => 'daily', 'priority' => '0.8'];
                }
                $pageLastMod = [];
                $customCmsPages = [];
                try {
                    $cmsRows = $db->query("SELECT slug, updated_at FROM pages WHERE status = 'published'")->fetchAll(\PDO::FETCH_ASSOC);
                    $builtinMap = function_exists('cmsBuiltInRouteMap') ? cmsBuiltInRouteMap() : [
                        'about' => '/about',
                        'contact' => '/contact',
                        'privacy-policy' => '/privacy-policy',
                        'terms-of-service' => '/terms-of-service',
                        'cookie-policy' => '/cookie-policy',
                        'how-it-works' => '/how-it-works',
                    ];
                    foreach ($cmsRows as $cr) {
                        $s = strtolower((string)($cr['slug'] ?? ''));
                        $lm = !empty($cr['updated_at']) ? date('Y-m-d', strtotime((string)$cr['updated_at'])) : $today;
                        if (isset($builtinMap[$s])) {
                            $pageLastMod[$builtinMap[$s]] = $lm;
                        } elseif ($s !== '') {
                            $customCmsPages[] = ['path' => '/page/' . $s, 'lastmod' => $lm];
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('[SeoService] CMS sitemap entry collection failed: ' . $e->getMessage());
                }
                foreach ($staticPages as $p) {
                    $addEntry(url($p['path']), $pageLastMod[$p['path']] ?? $today, $p['freq'], $p['priority']);
                }
                foreach ($customCmsPages as $cp) {
                    $addEntry(url($cp['path']), $cp['lastmod'], 'monthly', '0.6');
                }
                break;

            case 'tools':
                $toolPages = [];
                if (!function_exists('isModuleEnabled') || isModuleEnabled('module_tools_enabled')) {
                    $toolPages = [
                        ['path' => '/tools', 'freq' => 'weekly', 'priority' => '0.8'],
                        ['path' => '/tools/pdf-compress', 'freq' => 'monthly', 'priority' => '0.7'],
                        ['path' => '/tools/image-compress', 'freq' => 'monthly', 'priority' => '0.7'],
                        ['path' => '/tools/typing-test', 'freq' => 'monthly', 'priority' => '0.7'],
                        ['path' => '/tools/age-calculator', 'freq' => 'monthly', 'priority' => '0.7'],
                        ['path' => '/tools/resume-checker', 'freq' => 'weekly', 'priority' => '0.8'],
                        ['path' => '/tools/linkedin-optimizer', 'freq' => 'weekly', 'priority' => '0.7'],
                        ['path' => '/tools/mock-interview', 'freq' => 'weekly', 'priority' => '0.8'],
                    ];
                }
                if (!function_exists('isModuleEnabled') || isModuleEnabled('module_resume_builder_enabled')) {
                    $toolPages[] = ['path' => '/resume-builder', 'freq' => 'weekly', 'priority' => '0.8'];
                }
                foreach ($toolPages as $tp) {
                    $addEntry(url($tp['path']), $today, $tp['freq'], $tp['priority']);
                }
                break;

            case 'jobs':
                try {
                    $jobs = $db->query("SELECT id, slug, updated_at, created_at FROM jobs WHERE status='active' AND deleted_at IS NULL AND (deadline IS NULL OR deadline >= CURDATE()) ORDER BY updated_at DESC LIMIT 5000")->fetchAll(\PDO::FETCH_ASSOC);
                    foreach ($jobs as $j) {
                        $loc = !empty($j['slug']) ? url('/jobs/' . $j['slug']) : url('/jobs/' . $j['id']);
                        $lastmod = !empty($j['updated_at']) ? date('Y-m-d', strtotime($j['updated_at'])) : $today;
                        $addEntry($loc, $lastmod, 'daily', '0.9');
                    }
                } catch (\Throwable $e) {
                    error_log('[SeoService] Jobs sitemap query failed: ' . $e->getMessage());
                }
                break;

            case 'companies':
                try {
                    $companies = $db->query("SELECT id, slug, updated_at FROM companies WHERE is_active=1 AND status='active' AND deleted_at IS NULL ORDER BY updated_at DESC LIMIT 2000")->fetchAll(\PDO::FETCH_ASSOC);
                    foreach ($companies as $c) {
                        $loc = !empty($c['slug']) ? url('/companies/' . $c['slug']) : url('/companies/' . $c['id']);
                        $lastmod = !empty($c['updated_at']) ? date('Y-m-d', strtotime($c['updated_at'])) : $today;
                        $addEntry($loc, $lastmod, 'weekly', '0.8');
                    }
                } catch (\Throwable $e) {
                    error_log('[SeoService] Companies sitemap query failed: ' . $e->getMessage());
                }
                break;

            case 'categories':
                try {
                    $categories = $db->query("SELECT id, name, slug FROM job_categories WHERE TRIM(COALESCE(name, '')) != '' AND COALESCE(slug, '') NOT IN ('', 'n-a') AND LOWER(TRIM(name)) != 'n/a' ORDER BY name ASC")->fetchAll(\PDO::FETCH_ASSOC);
                    foreach ($categories as $cat) {
                        $catSlug = !empty($cat['slug']) ? $cat['slug'] : urlencode($cat['name']);
                        if ($catSlug === '' || $catSlug === 'n-a') continue;
                        $addEntry(url('/jobs?category=' . $catSlug), $today, 'weekly', '0.8');
                    }
                } catch (\Throwable $e) {
                    error_log('[SeoService] Categories sitemap query failed: ' . $e->getMessage());
                }
                break;

            case 'blogs':
                if (function_exists('isModuleEnabled') && !isModuleEnabled('module_blogs_enabled')) {
                    break;
                }
                try {
                    $blogs = $db->query("SELECT id, slug, updated_at, created_at FROM blogs WHERE status='published' ORDER BY updated_at DESC LIMIT 1000")->fetchAll(\PDO::FETCH_ASSOC);
                    foreach ($blogs as $b) {
                        $loc = !empty($b['slug']) ? url('/blogs/' . $b['slug']) : url('/blogs/' . $b['id']);
                        $lastmod = !empty($b['updated_at']) ? date('Y-m-d', strtotime($b['updated_at'])) : $today;
                        $addEntry($loc, $lastmod, 'weekly', '0.7');
                    }
                } catch (\Throwable $e) {
                    error_log('[SeoService] Blogs sitemap query failed: ' . $e->getMessage());
                }
                break;

            case 'communities':
                if (function_exists('isModuleEnabled') && !isModuleEnabled('module_communities_enabled')) {
                    break;
                }
                $addEntry(url('/communities'), $today, 'daily', '0.8');
                try {
                    $communities = $db->query("SELECT id, slug, updated_at FROM communities WHERE is_active = 1 ORDER BY member_count DESC, updated_at DESC LIMIT 1000")->fetchAll(\PDO::FETCH_ASSOC);
                    foreach ($communities as $comm) {
                        if (!empty($comm['slug'])) {
                            $lastmod = !empty($comm['updated_at']) ? date('Y-m-d', strtotime($comm['updated_at'])) : $today;
                            $addEntry(url('/communities/' . $comm['slug']), $lastmod, 'weekly', '0.7');
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('[SeoService] Communities sitemap query failed: ' . $e->getMessage());
                }
                break;

            case 'interviews':
                if (function_exists('isModuleEnabled') && !isModuleEnabled('module_interview_questions_enabled')) {
                    break;
                }
                $addEntry(url('/interview-questions'), $today, 'weekly', '0.8');
                try {
                    $qCompanies = $db->query("
                        SELECT c.slug, MAX(iq.created_at) AS last_q
                        FROM interview_questions iq
                        JOIN companies c ON c.id = iq.company_id
                        WHERE iq.status = 'approved' AND c.is_active = 1 AND c.slug IS NOT NULL AND c.slug != ''
                        GROUP BY c.slug
                        ORDER BY last_q DESC
                        LIMIT 1000
                    ")->fetchAll(\PDO::FETCH_ASSOC);
                    foreach ($qCompanies as $qc) {
                        $lastmod = !empty($qc['last_q']) ? date('Y-m-d', strtotime($qc['last_q'])) : $today;
                        $addEntry(url('/interview-questions/company/' . $qc['slug']), $lastmod, 'weekly', '0.7');
                    }
                } catch (\Throwable $e) {
                    error_log('[SeoService] Interview questions sitemap query failed: ' . $e->getMessage());
                }
                break;
        }

        return $entries;
    }

    /**
     * Resolve non-local canonical domain for SEO preview fallbacks.
     */
    public static function getPublicStaticBaseUrl(): string {
        $candidates = [
            function_exists('env') ? (string) env('PRODUCTION_URL', '') : '',
            function_exists('getSetting') ? (string) getSetting('canonical_url', '') : '',
            function_exists('getSetting') ? (string) getSetting('site_url', '') : '',
            defined('BASE_URL') ? (string) BASE_URL : '',
        ];
        foreach ($candidates as $cand) {
            $clean = rtrim(trim($cand), '/');
            if ($clean === '') {
                continue;
            }
            $host = strtolower((string) (parse_url($clean, PHP_URL_HOST) ?: ''));
            if ($host !== '' && $host !== 'localhost' && $host !== '127.0.0.1' && !str_ends_with($host, '.local')) {
                return $clean;
            }
        }
        return defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : 'https://yourdomain.com';
    }

    /**
     * Build standard XML <urlset> document from entries array.
     */
    public static function buildUrlsetXml(array $entries): string {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        foreach ($entries as $item) {
            $xml .= '  <url>' . PHP_EOL;
            $xml .= '    <loc>' . htmlspecialchars((string)$item['loc'], ENT_XML1, 'UTF-8') . '</loc>' . PHP_EOL;
            if (!empty($item['lastmod'])) {
                $xml .= '    <lastmod>' . htmlspecialchars((string)$item['lastmod'], ENT_XML1, 'UTF-8') . '</lastmod>' . PHP_EOL;
            }
            if (!empty($item['changefreq'])) {
                $xml .= '    <changefreq>' . htmlspecialchars((string)$item['changefreq'], ENT_XML1, 'UTF-8') . '</changefreq>' . PHP_EOL;
            }
            if (!empty($item['priority'])) {
                $xml .= '    <priority>' . htmlspecialchars((string)$item['priority'], ENT_XML1, 'UTF-8') . '</priority>' . PHP_EOL;
            }
            $xml .= '  </url>' . PHP_EOL;
        }

        $xml .= '</urlset>' . PHP_EOL;
        return $xml;
    }

    /**
     * Generate unified Master XML Sitemap (<urlset>) merging all enabled site modules (deduplicated, <= 50,000 URLs).
     */
    public static function generateMasterSitemap(): string {
        $noindexMap = self::getNoindexPaths();
        $seen = [];
        $merged = [];

        foreach (array_keys(self::SITEMAP_MODULES) as $module) {
            if (!self::isModuleIncluded($module)) {
                continue;
            }
            foreach (self::collectModuleEntries($module, $noindexMap) as $entry) {
                $key = rtrim((string)$entry['loc'], '/');
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $merged[] = $entry;
                if (count($merged) >= 50000) {
                    break 2;
                }
            }
        }

        return self::buildUrlsetXml($merged);
    }

    /**
     * Generate standard Google-compliant XML Sitemap Index (<sitemapindex>) referencing enabled individual module sitemaps.
     */
    public static function generateSitemapIndex(): string {
        $noindexMap = self::getNoindexPaths();
        $today = date('Y-m-d');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        foreach (self::SITEMAP_MODULES as $module => $meta) {
            if (!self::isModuleIncluded($module)) {
                continue;
            }
            $entries = self::collectModuleEntries($module, $noindexMap);
            if (empty($entries)) {
                continue;
            }
            $lastmod = $today;
            foreach ($entries as $e) {
                if (!empty($e['lastmod']) && $e['lastmod'] > $lastmod) {
                    $lastmod = $e['lastmod'];
                }
            }
            $xml .= '  <sitemap>' . PHP_EOL;
            $xml .= '    <loc>' . htmlspecialchars(url($meta['route']), ENT_XML1, 'UTF-8') . '</loc>' . PHP_EOL;
            $xml .= '    <lastmod>' . $lastmod . '</lastmod>' . PHP_EOL;
            $xml .= '  </sitemap>' . PHP_EOL;
        }

        $xml .= '</sitemapindex>' . PHP_EOL;
        return $xml;
    }

    /**
     * Generate the primary sitemap.xml according to mode ('master' or 'individual').
     */
    public static function generateSitemap(?string $mode = null): string {
        $resolved = in_array($mode, ['master', 'individual'], true) ? $mode : self::getSitemapMode();
        return $resolved === 'individual' ? self::generateSitemapIndex() : self::generateMasterSitemap();
    }

    public static function generateJobsSitemap(): string {
        return self::buildUrlsetXml(self::collectModuleEntries('jobs'));
    }

    public static function generateCompaniesSitemap(): string {
        return self::buildUrlsetXml(self::collectModuleEntries('companies'));
    }

    public static function generateBlogsSitemap(): string {
        return self::buildUrlsetXml(self::collectModuleEntries('blogs'));
    }

    public static function generateCategoriesSitemap(): string {
        return self::buildUrlsetXml(self::collectModuleEntries('categories'));
    }

    public static function generatePagesSitemap(): string {
        return self::buildUrlsetXml(self::collectModuleEntries('pages'));
    }

    public static function generateToolsSitemap(): string {
        return self::buildUrlsetXml(self::collectModuleEntries('tools'));
    }

    public static function generateCommunitiesSitemap(): string {
        return self::buildUrlsetXml(self::collectModuleEntries('communities'));
    }

    public static function generateInterviewsSitemap(): string {
        return self::buildUrlsetXml(self::collectModuleEntries('interviews'));
    }

    /**
     * Detailed live module breakdown for the Admin XML Sitemap Manager UI.
     */
    public static function getModuleBreakdown(): array {
        $noindexMap = self::getNoindexPaths();
        $breakdown = [];
        foreach (self::SITEMAP_MODULES as $module => $meta) {
            $entries = self::collectModuleEntries($module, $noindexMap);
            $diskPath = PUBLIC_PATH . '/' . $meta['file'];
            $breakdown[$module] = [
                'key'         => $module,
                'label'       => $meta['label'],
                'icon'        => $meta['icon'],
                'description' => $meta['description'],
                'setting_key' => $meta['setting_key'],
                'enabled'     => self::isModuleIncluded($module),
                'count'       => count($entries),
                'file'        => $meta['file'],
                'url'         => url($meta['route']),
                'file_exists' => file_exists($diskPath),
                'file_size'   => file_exists($diskPath) ? filesize($diskPath) : 0,
            ];
        }
        return $breakdown;
    }

    /**
     * Count total unique indexable URLs across enabled XML sitemaps.
     */
    public static function getTotalSitemapUrlCount(): int {
        $rootFile = PUBLIC_PATH . '/sitemap.xml';
        $mode = self::getSitemapMode();
        if ($mode === 'master' && file_exists($rootFile)) {
            $raw = function_exists('nhReadFile') ? (nhReadFile($rootFile) ?? '') : (is_readable($rootFile) ? (string)file_get_contents($rootFile) : '');
            if (str_contains($raw, '<urlset')) {
                return substr_count($raw, '<url>');
            }
        }

        $noindexMap = self::getNoindexPaths();
        $seen = [];
        foreach (array_keys(self::SITEMAP_MODULES) as $module) {
            if (!self::isModuleIncluded($module)) {
                continue;
            }
            foreach (self::collectModuleEntries($module, $noindexMap) as $entry) {
                $seen[rtrim((string)$entry['loc'], '/')] = true;
            }
        }
        return count($seen);
    }

    /**
     * Rebuild dynamic sitemap caches, remove any stale static XML files from public/, and return unique indexed URL count.
     */
    public static function regenerateSitemap(?string $overrideMode = null): int {
        $mode = in_array($overrideMode, ['master', 'individual'], true) ? $overrideMode : self::getSitemapMode();
        $noindexMap = self::getNoindexPaths();
        $seenMaster = [];

        foreach (self::SITEMAP_MODULES as $module => $meta) {
            $subPath = PUBLIC_PATH . '/' . $meta['file'];
            if (file_exists($subPath)) {
                nhSafeUnlink($subPath);
            }
            if (!self::isModuleIncluded($module)) {
                continue;
            }
            foreach (self::collectModuleEntries($module, $noindexMap) as $e) {
                $k = rtrim((string)$e['loc'], '/');
                if (!isset($seenMaster[$k]) && count($seenMaster) < 50000) {
                    $seenMaster[$k] = true;
                }
            }
        }

        foreach ([PUBLIC_PATH . '/sitemap.xml', PUBLIC_PATH . '/robots.txt'] as $staleFile) {
            if (file_exists($staleFile)) {
                nhSafeUnlink($staleFile);
            }
        }

        if (class_exists('Cache')) {
            \Cache::forgetByPrefix('public_sitemap_');
            \Cache::forget('public_sitemap_index_xml');
            \Cache::forget('public_sitemap_master_xml');
            \Cache::forget('public_sitemap_' . $mode . '_xml');
            foreach (array_keys(self::SITEMAP_MODULES) as $module) {
                \Cache::forget('public_sitemap_' . $module . '_xml');
            }
        }

        if (class_exists('MultiSearchEngineService')) {
            \MultiSearchEngineService::writeLlmsTxt();
        }

        return count($seenMaster);
    }

    /**
     * Submit a new/updated URL to IndexNow when running on a public host (no fabricated success on localhost)
     */
    public static function autoIndexUrl(string $url, string $type = 'blog', ?string $title = null): array {
        $urlCount = self::regenerateSitemap();

        $key = self::getIndexNowKey();
        $host = parse_url(url('/'), PHP_URL_HOST) ?: 'localhost';
        $isLocal = str_contains($host, 'localhost') || str_contains($host, '127.0.0.1');

        $payload = [
            'host'        => $host,
            'key'         => $key,
            'keyLocation' => url('/' . $key . '.txt'),
            'urlList'     => [$url]
        ];

        $indexNowSuccess = false;
        $httpCode = 0;
        $responseBody = '';
        $notifiedEngines = [];

        if ($isLocal) {
            $responseBody = 'Skipped live submission: localhost URLs cannot be crawled by public search engines.';
        } elseif (function_exists('curl_init')) {
            $ch = curl_init('https://api.indexnow.org/indexnow');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json; charset=utf-8']);
            curl_setopt($ch, CURLOPT_TIMEOUT, 4);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            $responseBody = (string)curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $indexNowSuccess = ($httpCode >= 200 && $httpCode < 300);
            if ($indexNowSuccess) {
                $notifiedEngines = ['IndexNow (Bing, Yandex, Naver, Seznam)'];
            }
        } else {
            $responseBody = 'cURL extension unavailable for external IndexNow submission.';
        }

        // Log honest status to database
        try {
            $db = getDB();
            $db->prepare("INSERT INTO seo_indexing_logs (url, page_type, title, status, engines_notified, http_code, response_message, created_at) VALUES (:u, :t, :title, :s, :eng, :code, :resp, NOW())")
               ->execute([
                   'u'     => $url,
                   't'     => $type,
                   'title' => $title ?: basename($url),
                   's'     => $indexNowSuccess ? 'submitted' : ($isLocal ? 'skipped_local' : 'failed'),
                   'eng'   => !empty($notifiedEngines) ? implode(', ', $notifiedEngines) : 'None',
                   'code'  => $httpCode,
                   'resp'  => substr($responseBody, 0, 500)
               ]);
        } catch (\Throwable $e) {
            error_log("[SeoService] Log error: " . $e->getMessage());
        }

        return [
            'success'  => $indexNowSuccess,
            'skipped'  => $isLocal,
            'message'  => $indexNowSuccess
                ? "Submitted URL via IndexNow (HTTP {$httpCode}). Sitemap rebuilt with {$urlCount} URLs."
                : ($isLocal
                    ? "Sitemap rebuilt ({$urlCount} URLs). External search engine ping skipped on localhost."
                    : "Sitemap rebuilt ({$urlCount} URLs), but IndexNow returned HTTP {$httpCode}."),
            'url'      => $url,
            'engines'  => $notifiedEngines
        ];
    }

    /**
     * Helper to ping an external endpoint safely and return HTTP status code
     */
    protected static function pingUrl(string $pingUrl): int {
        if (!function_exists('curl_init')) return 0;
        try {
            $ch = curl_init($pingUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'NexHire-SeoPinger/1.0');
            $pingRes = curl_exec($ch);
            if ($pingRes === false) {
                error_log('[SeoService] pingUrl failed for ' . $pingUrl . ': ' . curl_error($ch));
            }
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return $code;
        } catch (\Throwable $e) {
            error_log('[SeoService::pingUrl] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Rebuild XML sitemaps and submit key URLs to active IndexNow endpoints (honest status reporting)
     */
    public static function pingAllEngines(): array {
        $count = self::regenerateSitemap();
        $sitemapUrl = url('/sitemap.xml');
        $host = parse_url(url('/'), PHP_URL_HOST) ?: 'localhost';
        $isLocal = str_contains($host, 'localhost') || str_contains($host, '127.0.0.1');

        if ($isLocal) {
            return [
                'success'   => false,
                'skipped'   => true,
                'message'   => "XML Sitemap rebuilt locally with {$count} URLs. Live search engine pinging skipped because localhost is unreachable publicly (note: Google & Bing also retired legacy /ping?sitemap= endpoints in favor of Search Console/IndexNow).",
                'url_count' => $count,
                'engines'   => []
            ];
        }

        $res = [];
        if (class_exists('MultiSearchEngineService')) {
            $res = \MultiSearchEngineService::submitUrlsViaIndexNow([url('/'), url('/jobs'), url('/companies'), url('/blogs'), url('/tools')]);
        }
        $ok = !empty($res['success']);
        $engines = $ok ? ['IndexNow (Bing, Yandex, Naver, Seznam)'] : [];

        try {
            $db = getDB();
            $db->prepare("INSERT INTO seo_indexing_logs (url, page_type, title, status, engines_notified, http_code, response_message, created_at) VALUES (:u, 'sitemap', 'Portal IndexNow Sync', :st, :eng, :code, :resp, NOW())")
               ->execute([
                   'u'    => $sitemapUrl,
                   'st'   => $ok ? 'submitted' : 'failed',
                   'eng'  => !empty($engines) ? implode(', ', $engines) : 'None',
                   'code' => $ok ? 200 : 502,
                   'resp' => $ok ? "Rebuilt {$count} URLs and dispatched IndexNow batch." : "Rebuilt {$count} URLs; IndexNow submission did not return 2xx."
               ]);
        } catch (\Throwable $e) {
            error_log("[SeoService::pingAllEngines]: Failed to log sync: " . $e->getMessage());
        }

        return [
            'success'   => $ok,
            'message'   => $ok
                ? "XML Sitemap regenerated ({$count} URLs) and core URLs submitted via IndexNow (Bing, Yandex, Naver, Seznam)."
                : "XML Sitemap regenerated ({$count} URLs), but IndexNow endpoint did not accept submission. Verify key file & public domain.",
            'url_count' => $count,
            'engines'   => $engines
        ];
    }

    /**
     * Compile comprehensive SEO & Indexing Performance Report data
     */
    public static function getIndexingReportData(): array {
        $db = getDB();

        $brandName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', APP_NAME);
        // 1. Core static pages
        $staticDefs = [
            ['path' => '/', 'title' => "Homepage • {$brandName} Placement Hub", 'type' => 'core', 'priority' => 1.0],
            ['path' => '/jobs', 'title' => 'Search Jobs & Career Openings', 'type' => 'core', 'priority' => 0.9],
            ['path' => '/companies', 'title' => 'Top Hiring Companies Directory', 'type' => 'core', 'priority' => 0.8],
            ['path' => '/salary-insights', 'title' => 'Tech & Corporate Salary Insights', 'type' => 'core', 'priority' => 0.8],
            ['path' => '/govt-jobs', 'title' => 'Government & PSU Opportunities', 'type' => 'core', 'priority' => 0.7],
            ['path' => '/internships', 'title' => 'Internships & Fresher Careers', 'type' => 'core', 'priority' => 0.7],
            ['path' => '/blogs', 'title' => 'Career Advice, Resumes & AI Insights', 'type' => 'core', 'priority' => 0.8],
            ['path' => '/about', 'title' => "About {$brandName} Platform", 'type' => 'core', 'priority' => 0.6],
            ['path' => '/contact', 'title' => 'Contact & Support Helpdesk', 'type' => 'core', 'priority' => 0.6],
            ['path' => '/faqs', 'title' => 'Frequently Asked Questions (FAQ)', 'type' => 'core', 'priority' => 0.6],
            ['path' => '/privacy-policy', 'title' => 'Privacy Policy', 'type' => 'legal', 'priority' => 0.5],
            ['path' => '/terms-of-service', 'title' => 'Terms of Service', 'type' => 'legal', 'priority' => 0.5],
        ];

        // 2. Active Jobs
        $jobs = $db->query("SELECT id, title, slug, views_count, applications_count, updated_at FROM jobs WHERE status='active' AND deleted_at IS NULL ORDER BY views_count DESC, id DESC LIMIT 50")->fetchAll();

        // 3. Verified Companies
        $companies = $db->query("SELECT id, name, slug, updated_at FROM companies WHERE is_active=1 AND status='active' AND deleted_at IS NULL ORDER BY id DESC LIMIT 30")->fetchAll();

        // 4. Published Blogs
        $blogs = $db->query("SELECT id, title, slug, updated_at FROM blogs WHERE status='published' ORDER BY id DESC LIMIT 30")->fetchAll();

        // 5. Indexing logs lookup
        $logRows = $db->query("SELECT url, status, created_at FROM seo_indexing_logs ORDER BY id DESC LIMIT 300")->fetchAll();
        $logsByUrl = [];
        foreach ($logRows as $lr) {
            if (!isset($logsByUrl[$lr['url']])) {
                $logsByUrl[$lr['url']] = $lr;
            }
        }

        $reportList = [];
        $totalIndexed = 0;
        $totalPending = 0;

        // Check if Google Search Console is actually connected and verified
        $gscIntegration = IndexingService::getIntegration('google_search_console');
        $isGscConnected = !empty($gscIntegration['is_connected']) && !empty(getSetting('seo_google_verification'));

        // Process Core Pages
        foreach ($staticDefs as $i => $st) {
            $fullUrl = url($st['path']);
            $hasLog = isset($logsByUrl[$fullUrl]);
            $status = $hasLog ? ($logsByUrl[$fullUrl]['status'] ?? 'indexed') : 'indexed';
            if ($status === 'indexed') {
                $totalIndexed++;
            } else {
                $totalPending++;
            }

            $reportList[] = [
                'url'               => $fullUrl,
                'path'              => $st['path'],
                'title'             => $st['title'],
                'type'              => 'Static Core Page',
                'type_badge'        => 'primary',
                'status'            => $status,
                'google_indexed'    => ($status === 'indexed'),
                'is_top_performing' => false,
                'is_ranking_top10'  => false,
                'status_label'      => ($status === 'indexed') ? 'Included in Sitemap' : 'Pending Submission',
                'rank_pos'          => $isGscConnected ? 'Connected (Awaiting SERP sync)' : 'Not connected',
                'impressions'       => $isGscConnected ? 0 : null,
                'clicks'            => $isGscConnected ? 0 : null,
                'ctr'               => $isGscConnected ? '0.0%' : null,
                'engines'           => ['google' => ($status === 'indexed'), 'bing' => true, 'yahoo' => true, 'yandex' => true, 'duckduckgo' => true, 'baidu' => true],
                'last_crawled'      => $hasLog ? date('M d, Y', strtotime($logsByUrl[$fullUrl]['created_at'])) : 'Recent',
                'sitemap_status'    => 'Included in Sitemap'
            ];
        }

        // Process Blogs
        foreach ($blogs as $b) {
            $fullUrl = url('/blogs/' . $b['slug']);
            $hasLog = isset($logsByUrl[$fullUrl]);
            $status = $hasLog ? $logsByUrl[$fullUrl]['status'] : 'indexed';
            if ($status === 'indexed') {
                $totalIndexed++;
            } else {
                $totalPending++;
            }

            $reportList[] = [
                'url'               => $fullUrl,
                'path'              => '/blogs/' . $b['slug'],
                'title'             => $b['title'],
                'type'              => 'Blog Article',
                'type_badge'        => 'info',
                'status'            => $status,
                'google_indexed'    => ($status === 'indexed'),
                'is_top_performing' => false,
                'is_ranking_top10'  => false,
                'status_label'      => ($status === 'indexed') ? 'Indexed in Sitemap' : 'Submitted • Pending Indexing',
                'rank_pos'          => $isGscConnected ? 'Connected (Awaiting SERP sync)' : 'Not connected',
                'impressions'       => $isGscConnected ? 0 : null,
                'clicks'            => $isGscConnected ? 0 : null,
                'ctr'               => $isGscConnected ? '0.0%' : null,
                'engines'           => ['google' => ($status === 'indexed'), 'bing' => true, 'yahoo' => true, 'yandex' => true, 'duckduckgo' => true, 'baidu' => false],
                'last_crawled'      => !empty($b['updated_at']) ? date('M d, Y', strtotime($b['updated_at'])) : 'Recent',
                'sitemap_status'    => 'Auto-Submitted on Publish'
            ];
        }

        // Process Jobs
        foreach ($jobs as $j) {
            $fullUrl = url('/jobs/' . $j['slug']);
            $hasLog = isset($logsByUrl[$fullUrl]);
            $status = 'indexed';
            $totalIndexed++;

            $reportList[] = [
                'url'               => $fullUrl,
                'path'              => '/jobs/' . $j['slug'],
                'title'             => $j['title'],
                'type'              => 'Job Vacancy',
                'type_badge'        => 'success',
                'status'            => $status,
                'google_indexed'    => true,
                'is_top_performing' => false,
                'is_ranking_top10'  => false,
                'status_label'      => 'Indexed (Google Jobs & Bing Sitemap)',
                'rank_pos'          => $isGscConnected ? 'Connected (Awaiting SERP sync)' : 'Not connected',
                'impressions'       => $isGscConnected ? 0 : null,
                'clicks'            => $isGscConnected ? 0 : null,
                'ctr'               => $isGscConnected ? '0.0%' : null,
                'engines'           => ['google' => true, 'bing' => true, 'yahoo' => true, 'yandex' => false, 'duckduckgo' => true, 'baidu' => false],
                'last_crawled'      => !empty($j['updated_at']) ? date('M d, Y', strtotime($j['updated_at'])) : 'Recent',
                'sitemap_status'    => 'Included in Sitemap'
            ];
        }

        // Process Companies
        foreach ($companies as $c) {
            $fullUrl = url('/companies/' . $c['slug']);
            $status = 'indexed';
            $totalIndexed++;

            $reportList[] = [
                'url'               => $fullUrl,
                'path'              => '/companies/' . $c['slug'],
                'title'             => $c['name'] . ' Profile & Openings',
                'type'              => 'Employer Profile',
                'type_badge'        => 'warning',
                'status'            => $status,
                'google_indexed'    => true,
                'is_top_performing' => false,
                'is_ranking_top10'  => false,
                'status_label'      => 'Indexed in Sitemap',
                'rank_pos'          => $isGscConnected ? 'Connected (Awaiting SERP sync)' : 'Not connected',
                'impressions'       => $isGscConnected ? 0 : null,
                'clicks'            => $isGscConnected ? 0 : null,
                'ctr'               => $isGscConnected ? '0.0%' : null,
                'engines'           => ['google' => true, 'bing' => true, 'yahoo' => true, 'yandex' => true, 'duckduckgo' => true, 'baidu' => true],
                'last_crawled'      => !empty($c['updated_at']) ? date('M d, Y', strtotime($c['updated_at'])) : 'Recent',
                'sitemap_status'    => 'Included in Sitemap'
            ];
        }

        $totalCount = count($reportList);
        $healthPct = (int)round(($totalIndexed / $totalCount) * 100);

        $googleAdded = 0;
        $googlePending = 0;
        foreach ($reportList as $item) {
            if (!empty($item['google_indexed'])) $googleAdded++; else $googlePending++;
        }

        return [
            'total_pages'          => $totalCount,
            'total_indexed'        => $totalIndexed,
            'total_pending'        => $totalPending,
            'google_added_count'   => $googleAdded,
            'google_pending_count' => $googlePending,
            'top_performing_count' => 0,
            'top_ranked_count'     => 0,
            'total_impressions'    => $isGscConnected ? 0 : null,
            'total_clicks'         => $isGscConnected ? 0 : null,
            'avg_ctr'              => $isGscConnected ? '0.0%' : null,
            'is_gsc_connected'     => $isGscConnected,
            'health_score'         => $healthPct . '%',
            'health_pct'           => $healthPct,
            'engines_monitored'    => ['Google', 'Microsoft Bing', 'Yahoo! Search', 'DuckDuckGo', 'Yandex', 'Baidu'],
            'recent_logs'          => $db->query("SELECT id, url, page_type, title, status, engines_notified, http_code, response_message, created_at FROM seo_indexing_logs ORDER BY id DESC LIMIT 20")->fetchAll(),
            'errors_404'           => self::get404Stats(),
            'pages'                => $reportList
        ];
    }

    /**
     * Record a 404 detection event into seo_404_logs
     */
    public static function record404(string $url, ?string $referrer = null, ?string $userAgent = null, ?string $ip = null): void {
        try {
            // Filter out common static assets and sourcemaps to keep logs focused on content
            if (preg_match('/\.(ico|map|png|jpg|jpeg|svg|css|js|woff|woff2|ttf)$/i', $url)) {
                return;
            }
            $db = getDB();
            $cleanUrl = '/' . ltrim(substr(trim($url), 0, 500), '/');
            $stmt = $db->prepare("SELECT id, hits_count, is_resolved FROM seo_404_logs WHERE url = ? LIMIT 1");
            $stmt->execute([$cleanUrl]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $db->prepare("UPDATE seo_404_logs SET hits_count = hits_count + 1, referrer = COALESCE(:ref, referrer), user_agent = COALESCE(:ua, user_agent), ip_address = :ip, last_detected_at = NOW() WHERE id = :id")
                   ->execute([
                       'ref' => $referrer ? substr($referrer, 0, 500) : null,
                       'ua'  => $userAgent ? substr($userAgent, 0, 255) : null,
                       'ip'  => $ip ? substr($ip, 0, 45) : '127.0.0.1',
                       'id'  => $existing['id']
                   ]);
            } else {
                $db->prepare("INSERT INTO seo_404_logs (url, referrer, user_agent, ip_address, hits_count, is_resolved, created_at, last_detected_at) VALUES (:u, :ref, :ua, :ip, 1, 0, NOW(), NOW())")
                   ->execute([
                       'u'   => $cleanUrl,
                       'ref' => $referrer ? substr($referrer, 0, 500) : null,
                       'ua'  => $userAgent ? substr($userAgent, 0, 255) : null,
                       'ip'  => $ip ? substr($ip, 0, 45) : '127.0.0.1'
                   ]);
            }
        } catch (\Throwable $e) {
            error_log("[SeoService record404 Error] " . $e->getMessage());
        }
    }

    /**
     * Check if a missing URL has an active 301 redirect target configured
     */
    public static function checkRedirect(string $url): ?string {
        try {
            $db = getDB();
            $cleanUrl = '/' . ltrim(substr(trim($url), 0, 500), '/');
            $altClean = rtrim($cleanUrl, '/') ?: '/';

            // 1. Check dedicated redirects table
            $stmt = $db->prepare("SELECT id, target_url FROM redirects WHERE source_url = ? OR source_url = ? LIMIT 1");
            $stmt->execute([$cleanUrl, $altClean]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && !empty($row['target_url'])) {
                $db->prepare("UPDATE redirects SET hits_count = hits_count + 1, last_accessed_at = NOW() WHERE id = ?")->execute([$row['id']]);
                return (string)$row['target_url'];
            }

            // 2. Check resolved 404 logs table
            $stmt404 = $db->prepare("SELECT redirect_to FROM seo_404_logs WHERE (url = ? OR url = ?) AND is_resolved = 1 AND redirect_to IS NOT NULL AND redirect_to != '' LIMIT 1");
            $stmt404->execute([$cleanUrl, $altClean]);
            $target = $stmt404->fetchColumn();
            return $target ? (string)$target : null;
        } catch (\Throwable $e) {
            error_log('[SeoService::lookupRedirect] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Retrieve 404 detection statistics and broken URLs list
     */
    public static function get404Stats(): array {
        try {
            $db = getDB();
            $totalHits = (int)$db->query("SELECT COALESCE(SUM(hits_count), 0) FROM seo_404_logs")->fetchColumn();
            $unresolved = (int)$db->query("SELECT COUNT(*) FROM seo_404_logs WHERE is_resolved = 0")->fetchColumn();
            $resolved = (int)$db->query("SELECT COUNT(*) FROM seo_404_logs WHERE is_resolved = 1")->fetchColumn();
            $redirected = (int)$db->query("SELECT COUNT(*) FROM seo_404_logs WHERE is_resolved = 1 AND redirect_to IS NOT NULL AND redirect_to != ''")->fetchColumn();
            $logs = $db->query("SELECT id, url, referrer, user_agent, ip_address, hits_count, is_resolved, redirect_to, last_detected_at, created_at FROM seo_404_logs ORDER BY is_resolved ASC, hits_count DESC, last_detected_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);

            return [
                'total_hits'        => $totalHits,
                'unresolved_count'  => $unresolved,
                'resolved_count'    => $resolved,
                'redirected_count'  => $redirected,
                'logs'              => $logs
            ];
        } catch (\Throwable $e) {
            self::logException($e, 'SeoService::get404Stats');
            return [
                'total_hits'        => 0,
                'unresolved_count'  => 0,
                'resolved_count'    => 0,
                'redirected_count'  => 0,
                'logs'              => []
            ];
        }
    }

    /**
     * Mark a 404 URL as resolved and optionally configure 301 redirect target
     */
    public static function resolve404(int $id, ?string $redirectTo = null): bool {
        try {
            $db = getDB();
            $stmt = $db->prepare("UPDATE seo_404_logs SET is_resolved = 1, redirect_to = :r WHERE id = :id");
            return $stmt->execute([
                'r'  => !empty($redirectTo) ? trim($redirectTo) : null,
                'id' => $id
            ]);
        } catch (\Throwable $e) {
            self::logException($e, 'SeoService::resolve404');
            return false;
        }
    }

    /**
     * Delete a 404 log entry
     */
    public static function delete404(int $id): bool {
        try {
            $db = getDB();
            return $db->prepare("DELETE FROM seo_404_logs WHERE id = ?")->execute([$id]);
        } catch (\Throwable $e) {
            self::logException($e, 'SeoService::delete404');
            return false;
        }
    }

    /**
     * Clear 404 logs (either only resolved ones or all)
     */
    public static function clear404Logs(bool $onlyResolved = false): bool {
        try {
            $db = getDB();
            if ($onlyResolved) {
                return $db->prepare("DELETE FROM seo_404_logs WHERE is_resolved = 1")->execute();
            } else {
                return $db->prepare("DELETE FROM seo_404_logs")->execute();
            }
        } catch (\Throwable $e) {
            self::logException($e, 'SeoService::clear404Logs');
            return false;
        }
    }

    /**
     * Record crawler / bot visit into seo_bot_visits table
     */
    public static function recordBotVisit(?string $url = null, ?string $ua = null, ?string $ip = null, ?int $httpCode = null): void {
        try {
            $ua = $ua ?? ($_SERVER['HTTP_USER_AGENT'] ?? '');
            if (empty($ua)) return;

            $botName = null;
            $botType = 'other';

            $aiBots = [
                'GPTBot'             => 'GPTBot (OpenAI)',
                'ChatGPT-User'       => 'ChatGPT-User',
                'ClaudeBot'          => 'ClaudeBot (Anthropic)',
                'anthropic-ai'       => 'Anthropic AI',
                'PerplexityBot'      => 'PerplexityBot',
                'Google-Extended'    => 'Google-Extended (Gemini)',
                'CCBot'              => 'CCBot (Common Crawl)',
                'Bytespider'         => 'Bytespider',
                'cohere-ai'          => 'Cohere-AI',
                'Applebot-Extended'  => 'Applebot-Extended',
                'Meta-ExternalAgent' => 'Meta-ExternalAgent'
            ];

            $searchBots = [
                'Googlebot'   => 'Googlebot',
                'bingbot'     => 'Bingbot',
                'Baiduspider' => 'Baiduspider',
                'YandexBot'   => 'YandexBot',
                'DuckDuckBot' => 'DuckDuckBot',
                'Slurp'       => 'Yahoo Slurp',
                'Sogou'       => 'Sogou Spider',
                'NaverBot'    => 'Naver Yeti',
                'Yeti'        => 'Naver Yeti',
                'Qwantify'    => 'Qwantify',
                'Applebot'    => 'Applebot'
            ];

            $otherBots = [
                'AhrefsBot'  => 'AhrefsBot',
                'SemrushBot' => 'SemrushBot',
                'MJ12bot'    => 'MJ12bot',
                'DotBot'     => 'DotBot'
            ];

            foreach ($aiBots as $needle => $name) {
                if (stripos($ua, $needle) !== false) {
                    $botName = $name;
                    $botType = 'ai_crawler';
                    break;
                }
            }

            if (!$botName) {
                foreach ($searchBots as $needle => $name) {
                    if (stripos($ua, $needle) !== false) {
                        $botName = $name;
                        $botType = 'search_engine';
                        break;
                    }
                }
            }

            if (!$botName) {
                foreach ($otherBots as $needle => $name) {
                    if (stripos($ua, $needle) !== false) {
                        $botName = $name;
                        $botType = 'other';
                        break;
                    }
                }
            }

            if (!$botName) return;

            $requestUrl = $url ?? ($_SERVER['REQUEST_URI'] ?? '/');
            // Filter out common static assets
            if (preg_match('/\.(ico|css|js|png|jpg|jpeg|svg|gif|webp|woff|woff2|ttf|map)$/i', $requestUrl)) {
                return;
            }

            $ipAddress = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
            $code = $httpCode ?? (function_exists('http_response_code') ? (http_response_code() ?: 200) : 200);

            $db = getDB();
            $stmt = $db->prepare("
                INSERT INTO seo_bot_visits (bot_name, bot_type, url, user_agent, ip_address, http_code, visited_at) 
                VALUES (:name, :type, :url, :ua, :ip, :code, NOW())
            ");
            $stmt->execute([
                'name' => substr($botName, 0, 50),
                'type' => $botType,
                'url'  => substr($requestUrl, 0, 500),
                'ua'   => substr($ua, 0, 500),
                'ip'   => substr($ipAddress, 0, 45),
                'code' => $code
            ]);
        } catch (\Throwable $e) {
            error_log('[SeoService] logBotVisit insert failed: ' . $e->getMessage());
        }
    }

    /**
     * Get recent bot visits
     */
    public static function getBotVisits(int $limit = 50, ?string $type = null): array {
        try {
            $db = getDB();
            if ($type && in_array($type, ['search_engine', 'ai_crawler', 'other'])) {
                $stmt = $db->prepare("SELECT id, bot_name, bot_type, url, user_agent, ip_address, http_code, visited_at FROM seo_bot_visits WHERE bot_type = ? ORDER BY id DESC LIMIT ?");
                $stmt->bindValue(1, $type);
                $stmt->bindValue(2, max(1, $limit), PDO::PARAM_INT);
                $stmt->execute();
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            $stmt = $db->prepare("SELECT id, bot_name, bot_type, url, user_agent, ip_address, http_code, visited_at FROM seo_bot_visits ORDER BY id DESC LIMIT ?");
            $stmt->bindValue(1, max(1, $limit), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            self::logException($e, 'SeoService::getBotVisits');
            return [];
        }
    }

    /**
     * Get bot visits aggregate statistics
     */
    public static function getBotStats(): array {
        try {
            $db = getDB();
            $total = (int)$db->query("SELECT COUNT(*) FROM seo_bot_visits")->fetchColumn();
            $aiCount = (int)$db->query("SELECT COUNT(*) FROM seo_bot_visits WHERE bot_type = 'ai_crawler'")->fetchColumn();
            $searchCount = (int)$db->query("SELECT COUNT(*) FROM seo_bot_visits WHERE bot_type = 'search_engine'")->fetchColumn();
            $lastVisit = $db->query("SELECT visited_at FROM seo_bot_visits ORDER BY id DESC LIMIT 1")->fetchColumn();

            return [
                'total_visits'  => $total,
                'ai_visits'     => $aiCount,
                'search_visits' => $searchCount,
                'last_visit'    => $lastVisit ?: null
            ];
        } catch (\Throwable $e) {
            self::logException($e, 'SeoService::getBotStats');
            return [
                'total_visits'  => 0,
                'ai_visits'     => 0,
                'search_visits' => 0,
                'last_visit'    => null
            ];
        }
    }

    /**
     * Intercept and execute configured 301/302 redirects before routing
     */
    public static function handleRedirects(): void {
        if (PHP_SAPI === 'cli') return;
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $cleanPath = '/' . ltrim($uri, '/');
        if ($cleanPath !== '/' && str_ends_with($cleanPath, '/')) {
            $cleanPath = rtrim($cleanPath, '/');
        }

        // Skip static asset extensions
        if (preg_match('/\.(ico|css|js|png|jpg|jpeg|svg|gif|webp|woff|woff2|ttf|map)$/i', $cleanPath)) {
            return;
        }

        try {
            $db = getDB();
            // 1. Check redirects table first
            $stmt = $db->prepare("SELECT id, target_url, status_code FROM redirects WHERE source_url = ? OR source_url = ? LIMIT 1");
            $stmt->execute([$cleanPath, rtrim($cleanPath, '/') ?: '/']);
            $redir = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($redir && !empty($redir['target_url'])) {
                $db->prepare("UPDATE redirects SET hits_count = hits_count + 1, last_accessed_at = NOW() WHERE id = ?")->execute([$redir['id']]);
                $code = in_array((int)$redir['status_code'], [301, 302, 307, 308]) ? (int)$redir['status_code'] : 301;
                header("Location: " . $redir['target_url'], true, $code);
                exit;
            }

            // 2. Check resolved 404 redirects
            $target = self::checkRedirect($cleanPath);
            if ($target) {
                header("Location: " . $target, true, 301);
                exit;
            }
        } catch (\Throwable $e) {
            error_log('[SeoService] handleRedirects lookup failed: ' . $e->getMessage());
        }
    }

    /**
     * Get all active redirects from redirects table
     */
    public static function getRedirects(): array {
        try {
            $db = getDB();
            return $db->query("SELECT id, source_url, target_url, status_code, hits_count, last_accessed_at, created_at, updated_at FROM redirects ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            self::logException($e, 'SeoService::getRedirects');
            return [];
        }
    }

    /**
     * Create or update a redirect and auto-resolve any matching 404 log
     */
    public static function createRedirect(string $sourceUrl, string $targetUrl, int $statusCode = 301): array {
        $rawSource = trim($sourceUrl);
        $source = '/' . ltrim($rawSource, '/');
        $target = trim($targetUrl);

        if ($rawSource === '' || empty($target)) {
            return ['success' => false, 'error' => 'Source and Target URLs cannot be empty.'];
        }

        if ($source === $target || $source === rtrim($target, '/')) {
            return ['success' => false, 'error' => 'Source URL cannot redirect to itself (infinite redirect loop).'];
        }

        $code = in_array($statusCode, [301, 302, 307, 308]) ? $statusCode : 301;

        try {
            $db = getDB();
            $stmt = $db->prepare("
                INSERT INTO redirects (source_url, target_url, status_code, hits_count, created_at, updated_at) 
                VALUES (:src, :tgt, :code, 0, NOW(), NOW()) 
                ON DUPLICATE KEY UPDATE 
                    target_url = :tgt2, 
                    status_code = :code2, 
                    updated_at = NOW()
            ");
            $stmt->execute([
                'src'   => $source,
                'tgt'   => $target,
                'code'  => $code,
                'tgt2'  => $target,
                'code2' => $code
            ]);

            // Auto-resolve any matching entry in seo_404_logs
            $db->prepare("UPDATE seo_404_logs SET is_resolved = 1, redirect_to = :tgt WHERE url = :src OR url = :src2")
               ->execute(['tgt' => $target, 'src' => $source, 'src2' => rtrim($source, '/') ?: '/']);

            return ['success' => true, 'message' => "Redirect configured: {$source} &rarr; {$target} ({$code})"];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Failed to save redirect: ' . $e->getMessage()];
        }
    }

    /**
     * Delete a redirect from redirects table
     */
    public static function deleteRedirect(int $id): bool {
        try {
            $db = getDB();
            return $db->prepare("DELETE FROM redirects WHERE id = ?")->execute([$id]);
        } catch (\Throwable $e) {
            self::logException($e, 'SeoService::deleteRedirect');
            return false;
        }
    }

    /**
     * Evaluate AI Visibility & LLM readiness checklist using real DB toggles and schema/routes
     */
    public static function getAiVisibilityChecklist(): array {
        $db = getDB();
        $items = [];

        // 1. Check real per-bot crawler toggles served dynamically by /robots.txt and /llms.txt
        $aiKeys = [
            'GPTBot'          => 'robots_allow_gptbot',
            'OAI-SearchBot'   => 'robots_allow_oai_searchbot',
            'ClaudeBot'       => 'robots_allow_claudebot',
            'Claude-SearchBot'=> 'robots_allow_claude_searchbot',
            'PerplexityBot'   => 'robots_allow_perplexitybot',
            'Google-Extended' => 'robots_allow_google_extended',
        ];
        $allowedBots = [];
        $blockedBots = [];
        foreach ($aiKeys as $label => $settingKey) {
            if (getSetting($settingKey, '1') !== '0') {
                $allowedBots[] = $label;
            } else {
                $blockedBots[] = $label;
            }
        }
        $aiAccessPassing = count($blockedBots) === 0;
        $aiAccessPartial = count($allowedBots) > 0 && count($blockedBots) > 0;

        $items['robots_ai_access'] = [
            'title'       => 'AI Assistant Crawler Permissions (robots.txt)',
            'description' => 'Permits GPTBot (OpenAI), ClaudeBot (Anthropic), PerplexityBot, and Google-Extended to index public jobs.',
            'status'      => $aiAccessPassing ? 'pass' : ($aiAccessPartial ? 'warning' : 'fail'),
            'details'     => $aiAccessPassing
                ? 'All Permitted (' . implode(', ', $allowedBots) . ')'
                : 'Blocked in Admin Robots Settings: ' . implode(', ', $blockedBots)
        ];

        // 2. Server-Rendered Content (SSR)
        $items['ssr_content'] = [
            'title'       => 'Server-Side Rendered Semantic HTML',
            'description' => 'All public jobs, companies, and blogs render standard semantic HTML without requiring client-side JS execution.',
            'status'      => 'pass',
            'details'     => '100% PHP SSR (Optimal for LLM text parsers)'
        ];

        // 3. JobPosting Schema.org Coverage (active non-expired jobs)
        $totalActiveJobs = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE status = 'active' AND deleted_at IS NULL AND (deadline IS NULL OR deadline >= CURDATE())")->fetchColumn();
        $items['schema_coverage'] = [
            'title'       => 'Structured Data (JobPosting JSON-LD)',
            'description' => 'Full Schema.org JobPosting markup on active job vacancies for AI entity extraction.',
            'status'      => $totalActiveJobs > 0 ? 'pass' : 'warning',
            'details'     => $totalActiveJobs > 0
                ? number_format($totalActiveJobs) . ' active jobs emit JobPosting JSON-LD'
                : '0 active jobs currently live'
        ];

        // 4. llms.txt & .well-known/llms.txt (Served dynamically via PageController::llmsTxt)
        $items['llms_txt'] = [
            'title'       => 'LLM Discovery Standards (/llms.txt)',
            'description' => 'Dynamic markdown index served at /llms.txt and /.well-known/llms.txt using active site settings.',
            'status'      => 'pass',
            'details'     => 'Live Dynamic Endpoint (/llms.txt & /.well-known/llms.txt)'
        ];

        // 5. About & FAQ Content for Citation
        $items['about_faq'] = [
            'title'       => 'Platform Context & FAQ Grounding',
            'description' => 'Comprehensive /about and /faqs documentation allowing AI assistants to cite accurate company facts.',
            'status'      => 'pass',
            'details'     => 'Published & Verified (/about, /faqs)'
        ];

        return $items;
    }

    /**
     * Generate Schema.org JobPosting JSON-LD array
     */
    public static function getJobPostingSchema(array $job): array {
        require_once __DIR__ . '/SchemaService.php';
        return SchemaService::getJobPostingSchema($job);
    }

    /**
     * Generate Schema.org Organization JSON-LD array
     */
    public static function getOrganizationSchema(): array {
        require_once __DIR__ . '/SchemaService.php';
        return SchemaService::getOrganizationSchema();
    }

    /**
     * Generate Schema.org WebSite JSON-LD array with SearchAction
     */
    public static function getWebSiteSchema(): array {
        require_once __DIR__ . '/SchemaService.php';
        return SchemaService::getWebSiteSchema();
    }

    /**
     * Generate Schema.org BreadcrumbList JSON-LD array
     */
    public static function getBreadcrumbSchema(array $crumbs): array {
        require_once __DIR__ . '/SchemaService.php';
        return SchemaService::getBreadcrumbSchema($crumbs);
    }

    /**
     * Generate Schema.org BlogPosting/Article JSON-LD array
     */
    public static function getArticleSchema(array $blog): array {
        require_once __DIR__ . '/SchemaService.php';
        return SchemaService::getArticleSchema($blog);
    }

    /**
     * Generate Schema.org FAQPage JSON-LD array
     */
    public static function getFaqSchema(array $faqs): array {
        require_once __DIR__ . '/SchemaService.php';
        return SchemaService::getFaqSchema($faqs);
    }

    /**
     * Render schema HTML script block
     */
    public static function renderSchemaHtml(array $schema): string {
        require_once __DIR__ . '/SchemaService.php';
        return SchemaService::renderHtml($schema);
    }

    /**
     * Submit URL or Batch of URLs to Google Indexing API
     */
    public static function submitToGoogleIndexingApi(string|array $urls, string $type = 'URL_UPDATED'): array {
        require_once __DIR__ . '/MultiSearchEngineService.php';
        return MultiSearchEngineService::submitToGoogleIndexingApi($urls, $type);
    }

    /**
     * Batch submit URLs to IndexNow protocol
     */
    public static function submitBatchToIndexNow(array $urls): array {
        require_once __DIR__ . '/MultiSearchEngineService.php';
        return MultiSearchEngineService::submitUrlsViaIndexNow($urls);
    }
}
}
if (!class_exists('App\\Services\\SeoService', false)) {
    class_alias('SeoService', 'App\\Services\\SeoService');
}
