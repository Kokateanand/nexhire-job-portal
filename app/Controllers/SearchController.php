<?php
/**
 * NexHire - Global Site Search Controller
 * Handles unified search across jobs, companies, blogs, FAQs, and platform pages.
 */
class SearchController extends Controller {

    /**
     * Curated site pages and features for instant navigation
     */
    private static array $sitePages = [
        [
            'title'       => 'Browse All Jobs',
            'url'         => '/jobs',
            'icon'        => 'fa-search',
            'category'    => 'Page',
            'description' => 'Explore active job vacancies, filter by skill, location, and salary',
            'keywords'    => 'jobs browse find positions openings work hiring vacancy career'
        ],
        [
            'title'       => 'Govt / Sarkari Jobs',
            'url'         => '/govt-jobs',
            'icon'        => 'fa-landmark',
            'category'    => 'Page',
            'description' => 'Official government recruitment, exam dates, and notifications',
            'keywords'    => 'govt sarkari government public sector bank ssc upsc railway exam'
        ],
        [
            'title'       => 'Internships & Freshers',
            'url'         => '/internships',
            'icon'        => 'fa-graduation-cap',
            'category'    => 'Page',
            'description' => 'College internships, trainee roles, and entry-level positions',
            'keywords'    => 'internship intern fresher student college training stipend graduate'
        ],
        [
            'title'       => 'Top Companies Directory',
            'url'         => '/companies',
            'icon'        => 'fa-building',
            'category'    => 'Page',
            'description' => 'Verified corporate employers, company profiles, and employee reviews',
            'keywords'    => 'companies employer directory hiring business corporate reviews'
        ],
        [
            'title'       => 'Salary Insights & Benchmarks',
            'url'         => '/salary-insights',
            'icon'        => 'fa-chart-pie',
            'category'    => 'Page',
            'description' => 'Compensation data, pay ranges, and market salary analysis',
            'keywords'    => 'salary compensation wages pay scale benchmark CTC income'
        ],
        [
            'title'       => 'Pricing & Recruiter Plans',
            'url'         => '/pricing',
            'icon'        => 'fa-tags',
            'category'    => 'Page',
            'description' => 'Job posting packages, talent search subscriptions, and pricing',
            'keywords'    => 'pricing cost plans packages recruiter subscription billing buy'
        ],
        [
            'title'       => 'Free Online Career Tools',
            'url'         => '/tools',
            'icon'        => 'fa-toolbox',
            'category'    => 'Tools',
            'description' => 'Resume ATS scorer, PDF/Image compressor, LinkedIn optimizer & mock interview tools',
            'keywords'    => 'tools ats resume checker pdf image compress typing test age calculator mock interview'
        ],
        [
            'title'       => 'Career Communities & Forums',
            'url'         => '/communities',
            'icon'        => 'fa-users',
            'category'    => 'Community',
            'description' => 'Industry groups, peer networking discussions, and career advice communities',
            'keywords'    => 'communities forums groups networking chat discussions'
        ],
        [
            'title'       => 'Interview Questions & Answers',
            'url'         => '/interview-questions',
            'icon'        => 'fa-comments',
            'category'    => 'Prep',
            'description' => 'Real company interview questions, coding challenges, and candidate preparation tips',
            'keywords'    => 'interview questions answers prep coding behavioral company'
        ],
        [
            'title'       => 'Career Blogs & Guides',
            'url'         => '/blogs',
            'icon'        => 'fa-newspaper',
            'category'    => 'Page',
            'description' => 'Interview preparation, resume tips, and career advancement guides',
            'keywords'    => 'blog article news career advice tips interview resume guide'
        ],
        [
            'title'       => 'Frequently Asked Questions (FAQs)',
            'url'         => '/faqs',
            'icon'        => 'fa-question-circle',
            'category'    => 'Page',
            'description' => 'Help center, account settings, application questions, and guides',
            'keywords'    => 'faq help questions answers support ticket contact how to'
        ],
        [
            'title'       => 'About Us',
            'url'         => '/about',
            'icon'        => 'fa-info-circle',
            'category'    => 'Page',
            'description' => 'Learn about our mission, vision, values, and platform security',
            'keywords'    => 'about company story mission team vision who we are'
        ],
        [
            'title'       => 'Contact & Support',
            'url'         => '/contact',
            'icon'        => 'fa-envelope',
            'category'    => 'Page',
            'description' => 'Reach our customer support team for inquiries and technical help',
            'keywords'    => 'contact email support phone help reach message ticket'
        ],
        [
            'title'       => 'Privacy Policy',
            'url'         => '/privacy-policy',
            'icon'        => 'fa-shield-alt',
            'category'    => 'Legal',
            'description' => 'Data protection guidelines, security policies, and user privacy',
            'keywords'    => 'privacy policy terms legal data security gdpr'
        ],
        [
            'title'       => 'Terms of Service',
            'url'         => '/terms-of-service',
            'icon'        => 'fa-file-contract',
            'category'    => 'Legal',
            'description' => 'Platform terms of use, guidelines, and user agreement',
            'keywords'    => 'terms service rules agreement conditions legal'
        ]
    ];

    /**
     * Full Search Results Page
     * Route: GET /search?q=keyword
     */
    public function index(): void {
        $q = trim((string)($this->input('q') ?? $this->input('query') ?? ''));
        $tab = strtolower(trim((string)($this->input('tab') ?? 'all')));
        if (!in_array($tab, ['all', 'jobs', 'companies', 'blogs', 'pages', 'faqs'], true)) {
            $tab = 'all';
        }

        $results = [
            'jobs'      => [],
            'companies' => [],
            'blogs'     => [],
            'faqs'      => [],
            'pages'     => []
        ];

        if ($q !== '') {
            $results = $this->performSearch($q, 20, 15, 12, 10, 10);
        }

        $totalCount = count($results['jobs']) + count($results['companies']) + count($results['blogs']) + count($results['faqs']) + count($results['pages']);

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $searchTitle = ($q !== '' ? "Search: " . e($q) : "Site Search") . " | " . $siteName;
        $searchDesc = $q !== ''
            ? "Explore search results for \"" . e($q) . "\" across jobs, companies, blogs, FAQs, and career guides on {$siteName} ({$totalCount} matches)."
            : "Search jobs, companies, career blogs, FAQs, and career guides across {$siteName}.";
        $this->view('pages.search', [
            'pageTitle'       => $searchTitle,
            'metaDescription' => $searchDesc,
            'ogTitle'         => $searchTitle,
            'ogDescription'   => $searchDesc,
            'canonicalUrl'    => url('/search'),
            'metaRobots'      => 'noindex, follow',
            'query'           => $q,
            'tab'             => $tab,
            'results'         => $results,
            'totalCount'      => $totalCount,
        ]);
    }

    /**
     * Real-time AJAX / JSON Search Endpoint
     * Route: GET /api/site-search?q=keyword
     */
    public function apiSearch(): void {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        if (Session::isLoggedIn()) {
            header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        } else {
            header('Cache-Control: public, max-age=60, stale-while-revalidate=120');
        }

        $q = trim((string)($this->input('q') ?? $this->input('query') ?? ''));
        if (mb_strlen($q, 'UTF-8') > 100) {
            $q = mb_substr($q, 0, 100, 'UTF-8');
        }

        $qLen = mb_strlen($q, 'UTF-8');
        $hasNonAscii = ($qLen === 1 && preg_match('/[^\x00-\x7F]/u', $q) === 1);
        if ($qLen === 0 || ($qLen < 2 && !$hasNonAscii)) {
            $emptyPayload = [
                'success' => true,
                'query'   => $q,
                'total'   => 0,
                'results' => [
                    'jobs'      => [],
                    'companies' => [],
                    'blogs'     => [],
                    'faqs'      => [],
                    'pages'     => $this->getPopularPages()
                ]
            ];
            $json = json_encode($emptyPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $etag = '"' . md5($json) . '"';
            header('ETag: ' . $etag);
            if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
                http_response_code(304);
                exit;
            }
            echo $json;
            exit;
        }

        $results = $this->performSearch($q, 6, 4, 4, 3, 4);
        $total = count($results['jobs']) + count($results['companies']) + count($results['blogs']) + count($results['faqs']) + count($results['pages']);

        $payload = [
            'success' => true,
            'query'   => $q,
            'total'   => $total,
            'results' => $results
        ];
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $etag = '"' . md5($json) . '"';
        header('ETag: ' . $etag);
        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
            http_response_code(304);
            exit;
        }
        echo $json;
        exit;
    }

    /**
     * Executes queries across all searchable entities
     */
    private function performSearch(string $q, int $limitJobs, int $limitCompanies, int $limitBlogs, int $limitFaqs, int $limitPages): array {
        if (!class_exists(\App\Services\SiteSearchService::class, false)) {
            require_once dirname(__DIR__) . '/Services/SiteSearchService.php';
        }
        $dbResults = \App\Services\SiteSearchService::searchEntities($q, $limitJobs, $limitCompanies, $limitBlogs, $limitFaqs);
        $pages = [];

        // 5. Match Static Site Pages & Navigation
        $qLower = mb_strtolower($q);
        $countPages = 0;
        foreach (self::getDynamicSitePages() as $page) {
            if ($countPages >= $limitPages) break;
            $titleLower = mb_strtolower($page['title']);
            $descLower  = mb_strtolower($page['description']);
            $kwLower    = mb_strtolower($page['keywords']);

            if (str_contains($titleLower, $qLower) || str_contains($descLower, $qLower) || str_contains($kwLower, $qLower)) {
                $pages[] = [
                    'title'       => $page['title'],
                    'url'         => url($page['url']),
                    'icon'        => $page['icon'],
                    'category'    => $page['category'],
                    'description' => $page['description']
                ];
                $countPages++;
            }
        }

        return [
            'jobs'      => $dbResults['jobs'],
            'companies' => $dbResults['companies'],
            'blogs'     => $dbResults['blogs'],
            'faqs'      => $dbResults['faqs'],
            'pages'     => $pages
        ];
    }

    /**
     * Resolve curated site pages with dynamic branding and active module gating
     */
    private static function getDynamicSitePages(): array {
        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $moduleMap = [
            '/govt-jobs'           => 'module_govt_jobs_enabled',
            '/internships'         => 'module_internships_enabled',
            '/salary-insights'     => 'module_salary_insights_enabled',
            '/blogs'               => 'module_blogs_enabled',
            '/faqs'                => 'module_faqs_enabled',
            '/tools'               => 'module_tools_enabled',
            '/communities'         => 'module_communities_enabled',
            '/interview-questions' => 'module_interview_questions_enabled',
        ];
        $pages = [];
        foreach (self::$sitePages as $p) {
            if (isset($moduleMap[$p['url']]) && function_exists('isModuleEnabled') && !isModuleEnabled($moduleMap[$p['url']])) {
                continue;
            }
            if ($p['url'] === '/about') {
                $p['title'] = 'About ' . $siteName;
            }
            $pages[] = $p;
        }
        return $pages;
    }

    /**
     * Top recommended pages shown when search input is empty
     */
    private function getPopularPages(): array {
        $popular = array_slice(self::getDynamicSitePages(), 0, 5);
        $res = [];
        foreach ($popular as $p) {
            $res[] = [
                'title'       => $p['title'],
                'url'         => url($p['url']),
                'icon'        => $p['icon'],
                'category'    => $p['category'],
                'description' => $p['description']
            ];
        }
        return $res;
    }
}
