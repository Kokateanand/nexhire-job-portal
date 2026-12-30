<?php
/**
 * NexHire - Page Controller (Public pages)
 */
class PageController extends Controller {
    
    public function home(): void {
        $jobModel = new Job();
        $categoryModel = new Category();
        $userModel = new User();
        $companyModel = new Company();
        $db = getDB();
        
        $faqs = Cache::remember('homepage_faqs', 3600, function() use ($db) {
            return $db->query("SELECT id, category_id, question, answer FROM faqs WHERE is_active = 1 ORDER BY sort_order ASC, id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        });
        
        $livePortal = getPortalStats();
        $stats = [
            'jobs'      => $livePortal['active_jobs'],
            'companies' => $livePortal['total_companies'],
            'seekers'   => $livePortal['total_seekers'],
        ];
        
        // Compute hero image URL & responsive srcset for LCP preload (prefer AVIF/WebP when available)
        $heroSectionVisible = !function_exists('isHomepageSectionEnabled') || isHomepageSectionEnabled('hero');
        $heroImageUrl = null;
        $heroPreloadSrcset = '';
        $heroPreloadType = '';
        $heroPreloadSizes = '(max-width: 768px) 1px, 400px';
        if ($heroSectionVisible) {
            $heroImageSetting = getSetting('hero_image') ?: getSetting('homepage_hero_image', 'images/hero_premium.webp');
            $resolvedHeroPath = (str_starts_with($heroImageSetting, 'images/') && file_exists(PUBLIC_PATH . '/' . $heroImageSetting))
                ? $heroImageSetting
                : (file_exists(PUBLIC_PATH . '/uploads/' . ltrim($heroImageSetting, '/'))
                    ? ('uploads/' . ltrim($heroImageSetting, '/'))
                    : 'images/hero_premium.webp');
            $heroSources = function_exists('responsiveImageSources')
                ? responsiveImageSources($resolvedHeroPath, [540, 768])
                : ['preload_href' => webpAsset($resolvedHeroPath), 'preload_srcset' => '', 'preload_type' => 'image/webp'];
            $heroImageUrl = $heroSources['preload_href'];
            $heroPreloadSrcset = $heroSources['preload_srcset'];
            $heroPreloadType = $heroSources['preload_type'];
        }
        
        $homepageFeaturedAds = [];
        $adsSectionVisible = !function_exists('isHomepageSectionEnabled') || isHomepageSectionEnabled('featured_ads');
        if ($adsSectionVisible && (class_exists('AdMarketplaceService') || file_exists(dirname(__DIR__) . '/Services/AdMarketplaceService.php'))) {
            require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';
            if (AdMarketplaceService::isAdvertisingEnabled()) {
                $homepageFeaturedAds = Cache::remember('active_ads_homepage', 60, function () {
                    return AdMarketplaceService::getActivePromotionsForPlacement('homepage_featured', 4);
                });
                AdMarketplaceService::recordImpressionsDeferred(
                    $homepageFeaturedAds,
                    RateLimiter::getClientIp(),
                    $_SERVER['HTTP_USER_AGENT'] ?? null
                );
            }
        }

        $featuredJobs = Cache::remember('homepage_featured_jobs_6', 300, function() use ($jobModel) {
            return $jobModel->getFeatured(6);
        });

        $latestJobs = Cache::remember('homepage_latest_jobs_8', 300, function() use ($jobModel) {
            return $jobModel->getLatest(8);
        });

        $siteName = getSetting('site_name', APP_NAME);
        $data = [
            'pageTitle'            => __('common.tagline'),
            'metaDescription'      => $siteName . ' - Next-Gen Automated Career Portal. Explore jobs, build ATS-optimized resumes with AI, join professional channels, and access mock interviews.',
            'metaKeywords'         => 'jobs in India, IT jobs, search jobs, software engineer jobs, fresher jobs, work from home jobs, resume builder, AI mock interview, employer hiring, apply online',
            'featuredJobs'         => $featuredJobs,
            'homepageFeaturedAds'  => $homepageFeaturedAds,
            'latestJobs'           => $latestJobs,
            'categories'           => $categoryModel->getActive(),
            'totalJobs'            => $stats['jobs'] ?? 0,
            'totalCompanies'       => $stats['companies'] ?? 0,
            'totalSeekers'         => $stats['seekers'] ?? 0,
            'dynamicStats'         => getDynamicPortalStats(),
            'faqs'                 => $faqs,
            'extraCss'             => ['pages-home.css', 'jobs-cards.css'],
            'preloadHeroImage'     => $heroImageUrl,
            'preloadHeroSrcset'    => $heroPreloadSrcset,
            'preloadHeroType'      => $heroPreloadType,
            'preloadHeroSizes'     => $heroPreloadSizes,
        ];
        
        $this->view('pages.home', $data);
    }
    
    public function about(): void {
        $siteName = getSetting('site_name', APP_NAME);
        $this->renderCmsPageOrFallback('about', 'pages.about', [
            'pageTitle' => __('common.about'),
            'metaDescription' => 'Learn more about ' . $siteName . ', our mission to empower career growth through automated job matching and AI-powered interview preparation.',
            'metaKeywords' => 'about ' . strtolower($siteName) . ', employment platform India, smart job recruitment, talent matching, job seeker career tools, employer hiring technology',
        ]);
    }
    
    public function contact(): void {
        $siteName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', APP_NAME);
        $cmsPage = $this->resolveCmsPage('contact');
        $defaultTitle = __('common.contact');
        $defaultDesc  = 'Get in touch with the ' . $siteName . ' advisory and support team. Submit support inquiries, feedback, or employer partnership requests.';
        $metaTitle = ($cmsPage && trim((string)($cmsPage['meta_title'] ?? '')) !== '')
            ? (function_exists('renderCmsTokens') ? renderCmsTokens((string)$cmsPage['meta_title']) : (string)$cmsPage['meta_title'])
            : ($cmsPage && trim((string)($cmsPage['title'] ?? '')) !== ''
                ? ((function_exists('renderCmsTokens') ? renderCmsTokens((string)$cmsPage['title']) : (string)$cmsPage['title']) . ' | ' . $siteName)
                : $defaultTitle);
        $metaDesc = ($cmsPage && trim((string)($cmsPage['meta_description'] ?? '')) !== '')
            ? (function_exists('renderCmsTokens') ? renderCmsTokens((string)$cmsPage['meta_description']) : (string)$cmsPage['meta_description'])
            : $defaultDesc;
        $authUser = null;
        if (Session::isLoggedIn() && Session::userId()) {
            $authUser = (new User())->findById((int)Session::userId());
        }
        $this->view('pages.contact', [
            'pageTitle'       => $metaTitle,
            'metaDescription' => $metaDesc,
            'metaKeywords'    => 'contact ' . strtolower($siteName) . ', customer support, employer helpdesk, candidate support, career inquiry, job portal contact email',
            'cmsPage'         => $cmsPage,
            'authUser'        => $authUser,
        ]);
    }

    public function pricing(): void {
        $db = getDB();
        $plans = Cache::remember('active_subscription_plans', 3600, function() use ($db) {
            return $db->query("SELECT id, name, description, price, duration_days, job_post_limit, resume_view_limit, featured_jobs, is_popular FROM subscription_plans WHERE is_active = 1 AND deleted_at IS NULL ORDER BY sort_order ASC")->fetchAll();
        });
        $this->view('pages.pricing', [
            'pageTitle' => 'Employer Pricing & Subscription Plans',
            'metaDescription' => 'Transparent, high-value recruitment plans for growing companies. Post jobs, search verified resumes, and manage candidates.',
            'metaKeywords' => 'recruiter pricing, job posting plans, hiring packages, talent search database, candidate ATS access, affordable recruiter subscriptions India',
            'extraCss' => ['pages-home.css'],
            'plans' => $plans
        ]);
    }
    
    public function contactSubmit(): void {
        if (!$this->validateCsrf()) return;

        // Enforce bot traps & server-verified CAPTCHA
        $botCheck = CaptchaService::checkBotTraps('contact', 2);
        if (!$botCheck['success']) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $botCheck['error']], 400);
                return;
            }
            $this->flash('error', $botCheck['error']);
            $this->redirect(url('/contact'));
            return;
        }

        // Verify Anti-Bot CAPTCHA
        $captchaToken = CaptchaService::extractTokenFromRequest();
        $verifyResult = CaptchaService::verify($captchaToken);
        if (!$verifyResult['success']) {
            $err = $verifyResult['error'] ?? 'Security verification failed. Please complete the CAPTCHA.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], 400);
                return;
            }
            $this->flash('error', $err);
            $this->redirect(url('/contact'));
            return;
        }
        
        if (!RateLimiter::check('contact_page_submit', 5, 60)) {
            Validator::make($_POST)->flashErrors();
            $err = 'Too many messages sent. Please wait a moment and try again.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], 429);
                return;
            }
            $this->flash('error', $err);
            $this->redirect(url('/contact'));
            return;
        }
        
        $validator = Validator::make($_POST)
            ->required('name')->required('email')->email('email')
            ->required('subject')->required('message');
        
        if ($validator->fails()) {
            $validator->flashErrors();
            $err = $validator->allErrors()[0];
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], 400);
                return;
            }
            $this->flash('error', $err);
            $this->redirect(url('/contact'));
            return;
        }
        
        $db = getDB();

        $stmt = $db->prepare("INSERT INTO contact_messages (name, email, phone, subject, message, ip_address) VALUES (:name, :email, :phone, :subject, :message, :ip)");
        $stmt->execute([
            'name' => $this->input('name'), 'email' => $this->input('email'),
            'phone' => \App\Core\Crypto::encryptField((string)$this->input('phone', ''), 'contact_messages.phone', false), 'subject' => $this->input('subject'),
            'message' => $this->input('message'), 'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ]);
        
        $inquiryId = $db->lastInsertId();

        // Dispatch admin email alert and record truthful status in email_queue outbox
        $adminEmail = function_exists('siteAdminEmail') ? siteAdminEmail() : trim((string)(getSetting('contact_email', '') ?: getSetting('site_email', '')));
        if (filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            $safeName = htmlspecialchars((string)$this->input('name'), ENT_QUOTES, 'UTF-8');
            $safeSender = htmlspecialchars((string)$this->input('email'), ENT_QUOTES, 'UTF-8');
            $safeSubj = htmlspecialchars((string)$this->input('subject'), ENT_QUOTES, 'UTF-8');
            $safeMsg = nl2br(htmlspecialchars((string)$this->input('message'), ENT_QUOTES, 'UTF-8'));
            $emailHtml = "<h3>New Contact Inquiry #{$inquiryId}</h3>"
                . "<p><strong>From:</strong> {$safeName} ({$safeSender})</p>"
                . "<p><strong>Subject:</strong> {$safeSubj}</p>"
                . "<div style='padding:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;'>{$safeMsg}</div>";
            try {
                Mailer::sendImmediateWithLog(
                    $adminEmail,
                    'Site Admin',
                    '[Contact #' . $inquiryId . '] ' . (string)$this->input('subject'),
                    $emailHtml,
                    'contact_inquiry',
                    2
                );
            } catch (\Throwable $e) {
                error_log('[PageController::contactSubmit] Outbox log error: ' . $e->getMessage());
            }
        }

        // Record marketing campaign conversion
        if (class_exists('UtmTrackingService')) {
            UtmTrackingService::recordConversion('contact_inquiry', (string)$inquiryId, Session::userId() ?: null);
        }

        // Notify admins in real time
        try {
            if (class_exists('Notification')) {
                $senderDisplay = trim((string)$this->input('name', 'A visitor'));
                $subjectPreview = mb_strimwidth(trim((string)$this->input('subject', 'Contact Inquiry')), 0, 80, '...');
                (new Notification())->sendToAdmins(
                    'New Contact Inquiry #' . $inquiryId,
                    $senderDisplay . ': "' . $subjectPreview . '"',
                    'support_ticket',
                    url('/admin/contact-messages'),
                    'fa-envelope-open-text'
                );
            }
            if (class_exists('Cache')) {
                Cache::forget('admin_kpi_metrics');
            }
        } catch (\Throwable $e) {
            error_log('PageController::contactSubmit notify error: ' . $e->getMessage());
        }
        
        if ($this->isAjax()) {
            $this->json([
                'success'      => true,
                'title'        => 'Message Sent Successfully!',
                'message'      => 'Thank you! Your message has been sent successfully.',
                'reference_id' => $inquiryId
            ]);
            return;
        }

        $this->flash('success', 'Thank you! Your message has been sent successfully.');
        $this->redirect(url('/contact'));
    }

    /**
     * 2.1 Public Companies Listing
     */
    public function companies(): void {
        $db = getDB();
        $search = trim($_GET['search'] ?? '');
        $industry = trim($_GET['industry'] ?? '');
        $letter = strtoupper(trim($_GET['letter'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 12;
        $offset = ($page - 1) * $perPage;

        $conditions = ["c.is_active = 1", "c.status = 'active'", "c.deleted_at IS NULL"];
        $params = [];
        $orderBy = "open_jobs DESC, c.is_verified DESC, c.name ASC";

        if ($letter !== '' && preg_match('/^[A-Z]$/', $letter)) {
            $conditions[] = "c.name LIKE :letter_start";
            $params['letter_start'] = "{$letter}%";
            $orderBy = "open_jobs DESC, c.is_verified DESC, c.name ASC";
        }

        if ($search) {
            $conditions[] = "c.name LIKE :s";
            $params['s'] = "%{$search}%";
            $params['s_start'] = "{$search}%";
            $params['s_word'] = "% {$search}%";
            $orderBy = "(CASE WHEN LOWER(c.name) LIKE LOWER(:s_start) THEN 1 WHEN LOWER(c.name) LIKE LOWER(:s_word) THEN 2 ELSE 3 END) ASC, open_jobs DESC, c.is_verified DESC, c.name ASC";
        }
        if ($industry) { $conditions[] = "c.industry = :ind"; $params['ind'] = $industry; }
        $where = implode(' AND ', $conditions);

        $countParams = $params;
        unset($countParams['s_start'], $countParams['s_word']);
        $countStmt = $db->prepare("SELECT COUNT(*) as total FROM companies c WHERE {$where}");
        $countStmt->execute($countParams);
        $total = (int)$countStmt->fetch()['total'];

        $stmt = $db->prepare("SELECT c.*,
                                     (SELECT COUNT(*) FROM jobs j WHERE j.company_id = c.id AND j.status = 'active' AND j.deleted_at IS NULL) as open_jobs
                               FROM companies c
                               WHERE {$where}
                               ORDER BY {$orderBy}
                               LIMIT :lim OFFSET :off");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':lim', (int)$perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $companies = $stmt->fetchAll();

        // Batch-load approved review aggregates for only this page's companies (avoids correlated N*2 subqueries)
        $companyIds = array_values(array_unique(array_filter(array_map(
            static fn(array $r): int => (int)($r['id'] ?? 0),
            $companies
        ))));
        $reviewStats = [];
        if (!empty($companyIds)) {
            $ph = implode(',', array_fill(0, count($companyIds), '?'));
            $revStmt = $db->prepare(
                "SELECT company_id, AVG(overall_rating) AS avg_rating, COUNT(*) AS review_count
                 FROM company_reviews
                 WHERE company_id IN ({$ph}) AND status = 'approved'
                 GROUP BY company_id"
            );
            $revStmt->execute($companyIds);
            foreach ($revStmt->fetchAll(PDO::FETCH_ASSOC) as $agg) {
                $reviewStats[(int)$agg['company_id']] = [
                    'avg_rating'   => $agg['avg_rating'],
                    'review_count' => (int)$agg['review_count'],
                ];
            }
        }
        foreach ($companies as &$compRow) {
            $cid = (int)($compRow['id'] ?? 0);
            $compRow['avg_rating'] = $reviewStats[$cid]['avg_rating'] ?? null;
            $compRow['review_count'] = $reviewStats[$cid]['review_count'] ?? 0;
        }
        unset($compRow);

        $industries = Cache::remember('active_company_industries', 3600, function() use ($db) {
            return $db->query("SELECT DISTINCT industry FROM companies WHERE industry IS NOT NULL AND industry != '' AND is_active = 1 AND status = 'active' AND deleted_at IS NULL ORDER BY industry")->fetchAll();
        });

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $this->view('pages.companies', [
            'pageTitle'       => 'Top Companies Hiring | ' . $siteName,
            'metaDescription' => 'Explore top hiring IT companies, startups, and enterprises. Read detailed employee reviews, overall salary guidelines, and apply directly to active job vacancies.',
            'metaKeywords'    => 'top hiring companies, IT companies India, startup careers, tech enterprises, company reviews, employee salaries, verified companies',
            'companies'       => $companies,
            'total'           => $total,
            'totalPages'      => ceil($total / $perPage),
            'currentPage'     => $page,
            'search'          => $search,
            'industry'        => $industry,
            'letter'          => $letter,
            'industries'      => $industries,
        ]);
    }

    /**
     * API for live company search & autocomplete
     * GET /api/companies/search?q=...
     */
    public function apiCompaniesSearch(): void {
        $q = trim((string)($this->input('q') ?? $this->input('search') ?? ''));
        if (strlen($q) < 1) {
            $this->json([]);
            return;
        }
        $db = getDB();

        $stmt = $db->prepare("
            SELECT c.id, c.name, c.slug, c.logo_path, c.industry, c.city, c.state, COUNT(j.id) as open_jobs
            FROM companies c
            LEFT JOIN jobs j ON j.company_id = c.id AND j.status = 'active' AND j.deleted_at IS NULL AND (j.deadline IS NULL OR j.deadline >= CURDATE())
            WHERE c.is_active = 1 AND c.status = 'active' AND c.deleted_at IS NULL AND c.name LIKE :s
            GROUP BY c.id
            ORDER BY 
                (CASE 
                    WHEN LOWER(c.name) LIKE LOWER(:s_start) THEN 1 
                    WHEN LOWER(c.name) LIKE LOWER(:s_word) THEN 2 
                    ELSE 3 
                END) ASC, 
                open_jobs DESC, 
                c.is_verified DESC, 
                c.name ASC 
            LIMIT 10
        ");
        $stmt->execute([
            's' => "%{$q}%",
            's_start' => "{$q}%",
            's_word' => "% {$q}%"
        ]);
        $companies = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $pruned = [];
        foreach ($companies as $c) {
            $name = trim((string)$c['name']);
            $slug = !empty($c['slug']) ? $c['slug'] : slugify($name);
            $pruned[] = [
                'id' => (int)$c['id'],
                'name' => $name,
                'slug' => $slug,
                'industry' => $c['industry'] ?? '',
                'city' => $c['city'] ?? '',
                'state' => $c['state'] ?? '',
                'open_jobs' => (int)($c['open_jobs'] ?? 0),
                'url' => url('/companies/' . $slug),
                'logo_url' => !empty($c['logo_path']) ? asset('uploads/' . $c['logo_path']) : null
            ];
        }
        $this->json($pruned, 200, [
            'Cache-Control' => 'public, max-age=300, stale-while-revalidate=600'
        ]);
    }

    /**
     * 2.1 Company Detail with Reviews
     */
    public function companyDetail(string $slug): void {
        $db = getDB();
        $cleanSlug = trim($slug);
        if ($cleanSlug === '' || preg_match('/[<>"\']/', $cleanSlug)) {
            if (!headers_sent()) {
                http_response_code(404);
            }
            $this->view('errors.404', ['pageTitle' => 'Company Not Found']);
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && str_starts_with($this->normalizedRequestPath(), 'company/')) {
            $this->redirectCanonicalAlias('/companies/' . ltrim($cleanSlug, '/'));
            return;
        }

        if (ctype_digit($cleanSlug)) {
            $idStmt = $db->prepare("SELECT slug FROM companies WHERE id = :id AND is_active = 1 AND status = 'active' AND deleted_at IS NULL LIMIT 1");
            $idStmt->execute(['id' => (int)$cleanSlug]);
            $foundSlug = $idStmt->fetchColumn();
            if ($foundSlug) {
                header('Location: ' . url('/companies/' . $foundSlug), true, 301);
                exit;
            }
        }

        $stmt = $db->prepare("
            SELECT 
                c.id, c.name, c.legal_name, c.company_type, c.slug, c.logo_path, c.cover_path,
                c.website, c.industry, c.description, c.mission, c.culture, c.benefits,
                c.headquarters, c.employee_count, c.founded_year, c.city, c.district,
                c.state, c.country, c.address, c.phone, c.official_email, c.pincode,
                c.is_verified, c.is_active, c.status,
                COUNT(DISTINCT j.id) as open_jobs, 
                AVG(cr.overall_rating) as avg_rating, 
                COUNT(DISTINCT cr.id) as review_count
            FROM companies c
            LEFT JOIN jobs j ON j.company_id = c.id AND j.status = 'active' AND j.deleted_at IS NULL AND (j.deadline IS NULL OR j.deadline >= CURDATE())
            LEFT JOIN company_reviews cr ON cr.company_id = c.id AND cr.status = 'approved'
            WHERE (c.slug = :slug OR c.name = :name)
              AND c.is_active = 1 AND c.status = 'active' AND c.deleted_at IS NULL
            GROUP BY c.id LIMIT 1
        ");
        $stmt->execute(['slug' => $cleanSlug, 'name' => str_replace('-', ' ', $cleanSlug)]);
        $company = $stmt->fetch();

        if (!$company) { 
            if (!headers_sent()) {
                http_response_code(404);
            }
            $this->view('errors.404', ['pageTitle' => 'Company Not Found']); 
            return; 
        }

        // A09-BUG-02: Decrypt encrypted contact fields (phone/address) before rendering public company page
        $company = Company::decryptRecord($company);

        $jobsStmt = $db->prepare("SELECT j.*, st.name as state, COALESCE(vl.name, tk.name, j.location_text) as city FROM jobs j LEFT JOIN states st ON j.state_id = st.id LEFT JOIN talukas tk ON j.taluka_id = tk.id LEFT JOIN villages vl ON j.village_id = vl.id WHERE j.company_id = :cid AND j.status = 'active' AND j.deleted_at IS NULL AND (j.deadline IS NULL OR j.deadline >= CURDATE()) ORDER BY j.created_at DESC LIMIT 10");
        $jobsStmt->execute(['cid' => $company['id']]);

        // Mask reviewer name in SQL when is_anonymous = 1 for privacy protection
        $reviewsStmt = $db->prepare("
            SELECT cr.*, 
                   CASE WHEN cr.is_anonymous = 1 THEN 'Anonymous Employee' ELSE COALESCE(u.full_name, 'Verified Employee') END as full_name 
            FROM company_reviews cr 
            LEFT JOIN users u ON cr.user_id = u.id 
            WHERE cr.company_id = :cid AND cr.status = 'approved' 
            ORDER BY cr.created_at DESC LIMIT 20
        ");
        $reviewsStmt->execute(['cid' => $company['id']]);

        $hasReviewed = false;
        $isBlocked = false;
        if (Session::isLoggedIn()) {
            $uid = (int)Session::userId();
            $hr = $db->prepare("SELECT id FROM company_reviews WHERE company_id = :cid AND user_id = :uid LIMIT 1");
            $hr->execute(['cid' => $company['id'], 'uid' => $uid]);
            $hasReviewed = (bool)$hr->fetch();

            if (Session::isRole(ROLE_JOBSEEKER)) {
                $blk = $db->prepare("SELECT 1 FROM blocked_companies WHERE user_id = :uid AND company_id = :cid LIMIT 1");
                $blk->execute(['uid' => $uid, 'cid' => $company['id']]);
                $isBlocked = (bool)$blk->fetchColumn();
            }
        }

        $compLoc = !empty($company['city']) ? ' in ' . $company['city'] : (!empty($company['location']) ? ' in ' . $company['location'] : '');
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('pages.company-detail', [
            'pageTitle'       => $company['name'] . ' Jobs & Reviews',
            'metaDescription' => 'Explore careers, active job vacancies, employee reviews, and company culture at ' . ($company['name'] ?? 'Company') . $compLoc . '. Apply directly on ' . $siteName . '.',
            'metaKeywords'    => $company['name'] . ', ' . $company['name'] . ' careers, ' . $company['name'] . ' jobs, ' . $company['name'] . ' reviews, employee salaries, hiring, company culture' . ($compLoc ? ', ' . $company['name'] . $compLoc : ''),
            'canonicalUrl'    => url('/companies/' . ($company['slug'] ?? $slug)),
            'extraCss'        => ['jobs-cards.css'],
            'company'         => $company,
            'jobs'            => $jobsStmt->fetchAll(),
            'reviews'         => $reviewsStmt->fetchAll(),
            'hasReviewed'     => $hasReviewed,
            'isBlocked'       => $isBlocked,
        ]);
    }

    /**
     * Company Review Submit
     */
    public function submitReview(string $id): void {
        if (!Session::isLoggedIn()) { 
            $this->flash('error', 'Please log in to submit a review.');
            $this->redirect(url('/login')); 
            return; 
        }
        if (!$this->validateCsrf()) return;

        // Enforce bot traps & server-verified CAPTCHA
        $botCheck = CaptchaService::checkBotTraps('company_review', 2);
        if (!$botCheck['success']) {
            $this->flash('error', $botCheck['error']);
            $this->back();
            return;
        }

        // Anti-Bot CAPTCHA Verification
        $captchaToken = CaptchaService::extractTokenFromRequest();
        $verifyResult = CaptchaService::verify($captchaToken);
        if (!$verifyResult['success']) {
            $this->flash('error', $verifyResult['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->back();
            return;
        }
        
        if (!RateLimiter::check('company_review_submit_' . Session::userId(), 5, 60)) {
            $this->flash('error', 'Too many requests. Please wait a moment.');
            $this->back();
            return;
        }

        $companyId = (int)$id;
        if ($companyId <= 0) {
            $this->flash('error', 'Invalid company.');
            $this->back();
            return;
        }

        $db = getDB();
        $comp = $db->prepare("SELECT id, is_active, status FROM companies WHERE id = ?");
        $comp->execute([$companyId]);
        $companyRow = $comp->fetch(PDO::FETCH_ASSOC);
        if (!$companyRow) {
            $this->flash('error', 'Company not found or no longer exists.');
            $this->back();
            return;
        }

        if (!$companyRow['is_active'] || $companyRow['status'] !== 'active') {
            $this->flash('error', 'This company is not eligible for reviews.');
            $this->back();
            return;
        }

        $dup = $db->prepare("SELECT id FROM company_reviews WHERE company_id = ? AND user_id = ?");
        $dup->execute([$companyId, Session::userId()]);
        if ($dup->fetch()) {
            $this->flash('error', 'You have already reviewed this company.');
            $this->back();
            return;
        }

        $title = trim(strip_tags((string)$this->input('title', '')));
        $pros = trim(strip_tags((string)$this->input('pros', '')));
        $cons = trim(strip_tags((string)$this->input('cons', '')));
        $des = trim(strip_tags((string)$this->input('designation', '')));
        $empType = trim(strip_tags((string)$this->input('employment_type', 'full_time')));
        $rating = min(5, max(1, (int)$this->input('overall_rating', 3)));

        if ($title === '' || $pros === '') {
            $this->flash('error', 'Review title and pros are required.');
            $this->back();
            return;
        }

        // Validate employment type against whitelist
        $allowedEmpTypes = ['full_time', 'part_time', 'contract', 'intern', 'former'];
        if (!in_array($empType, $allowedEmpTypes, true)) {
            $empType = 'full_time';
        }

        // Abusive / offensive content filter (A06-BUG-08: word-boundary profanity only; leave neutral safety terms for moderator review)
        $abusiveKeywords = [
            'bastard', 'idiot', 'asshole', 'bitch', 'fuck', 'shit', 'cunt', 'kill you'
        ];
        $textToCheck = strtolower($title . ' ' . $pros . ' ' . $cons);
        foreach ($abusiveKeywords as $word) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/i', $textToCheck)) {
                $this->flash('error', 'Your review contains abusive or inappropriate language. Please keep your feedback professional.');
                $this->back();
                return;
            }
        }

        try {
            $db->prepare("INSERT INTO company_reviews (company_id, user_id, overall_rating, title, pros, cons, designation, employment_type, is_anonymous, status) VALUES (:cid,:uid,:rating,:title,:pros,:cons,:des,:emptype,:anon,'pending')")
               ->execute([
                   'cid'     => $companyId,
                   'uid'     => Session::userId(),
                   'rating'  => $rating,
                   'title'   => $title,
                   'pros'    => $pros,
                   'cons'    => $cons,
                   'des'     => $des,
                   'emptype' => $empType,
                   'anon'    => $this->input('is_anonymous') ? 1 : 0,
               ]);
            logActivity('company_review_submitted', "User #" . Session::userId() . " submitted review for company #{$companyId}", 'company_review', (int)$db->lastInsertId());
            $this->flash('success', 'Review submitted! It will appear after admin approval.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Unable to submit review. Please try again.');
        }
        $this->back();
    }

    /**
     * Candidate Reports Employer / Company
     */
    public function reportCompany(string $id): void {
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
                  || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

        if (!Session::isLoggedIn()) {
            if ($isAjax) { $this->json(['error' => 'Authentication required to report an employer.'], 401); return; }
            $this->redirect(url('/login'));
            return;
        }

        if (!$this->validateCsrf()) return;

        if (!RateLimiter::check('report_company_' . Session::userId(), 3, 60)) {
            if ($isAjax) { $this->json(['error' => 'Too many reports submitted. Please wait a moment.'], 429); return; }
            $this->flash('error', 'Too many reports submitted. Please wait a moment.');
            $this->back();
            return;
        }

        $companyId = (int)$id;
        if ($companyId <= 0) {
            if ($isAjax) { $this->json(['error' => 'Invalid company ID.'], 400); return; }
            $this->flash('error', 'Invalid company ID.');
            $this->back();
            return;
        }

        $db = getDB();
        $compStmt = $db->prepare("SELECT id, name FROM companies WHERE id = ?");
        $compStmt->execute([$companyId]);
        $company = $compStmt->fetch(PDO::FETCH_ASSOC);
        if (!$company) {
            if ($isAjax) { $this->json(['error' => 'Company not found or no longer exists.'], 404); return; }
            $this->flash('error', 'Company not found or no longer exists.');
            $this->back();
            return;
        }

        $recId = null;
        try {
            $recStmt = $db->prepare("SELECT user_id FROM recruiter_profiles WHERE company_id = ? LIMIT 1");
            $recStmt->execute([$companyId]);
            $val = $recStmt->fetchColumn();
            $recId = $val ? (int)$val : null;
        } catch (\Throwable $e) {
            error_log("[PageController::reportCompany]: Failed to fetch recruiter user_id: " . $e->getMessage());
        }

        $reason = trim(strip_tags((string)$this->input('reason', '')));
        $details = trim(strip_tags((string)$this->input('details', '')));

        if ($reason === '') {
            if ($isAjax) { $this->json(['error' => 'Please provide a reason for the report.'], 400); return; }
            $this->flash('error', 'Please provide a reason for the report.');
            $this->back();
            return;
        }

        // Check for duplicate active reports from this user for this company
        $dupStmt = $db->prepare("SELECT id FROM fraud_reports WHERE reporter_id = ? AND reported_company_id = ? AND status IN ('open', 'investigating')");
        $dupStmt->execute([Session::userId(), $companyId]);
        if ($dupStmt->fetch()) {
            $msg = 'You already have an active report under review for this employer.';
            if ($isAjax) { $this->json(['error' => $msg], 400); return; }
            $this->flash('error', $msg);
            $this->back();
            return;
        }

        $proofFile = $this->file('proof_file');
        $proofUrl = null;
        if ($proofFile && !empty($proofFile['tmp_name']) && $proofFile['error'] === UPLOAD_ERR_OK) {
            $allowedMimes = ['image/png', 'image/jpeg', 'image/jpg', 'application/pdf'];
            $maxSizeBytes = function_exists('getMaxDocBytes') ? getMaxDocBytes() : (5 * 1024 * 1024);
            $result = uploadFile($proofFile, 'reports/proofs', $allowedMimes, $maxSizeBytes);
            if ($result['success']) {
                $proofUrl = url($result['path']);
            } else {
                if ($isAjax) { $this->json(['error' => 'Proof file upload failed: ' . $result['error']], 400); return; }
                $this->flash('error', 'Proof file upload failed: ' . $result['error']);
                $this->back();
                return;
            }
        }

        $catMap = [
            'fake' => 'fake_job',
            'money' => 'money_demand',
            'fee' => 'money_demand',
            'scam' => 'money_demand',
            'harassment' => 'harassment',
            'spam' => 'spam',
            'impersonation' => 'impersonation',
        ];
        $category = 'other';
        $reasonLower = strtolower($reason);
        foreach ($catMap as $key => $cat) {
            if (str_contains($reasonLower, $key)) {
                $category = $cat;
                break;
            }
        }

        try {
            $desc = "Reason: {$reason}" . ($details !== '' ? "\n\nDetails: {$details}" : '');
            $reportResult = FraudReportService::fileReport([
                'reporter_id'         => Session::userId(),
                'target_type'         => 'company',
                'target_id'           => $companyId,
                'reported_user_id'    => $recId,
                'reported_company_id' => $companyId,
                'category'            => $category,
                'description'         => $desc,
                'evidence_path'       => $proofUrl
            ]);
            $ref = $reportResult['reference'] ?? 'FR-' . $companyId;
            $successMsg = "Thank you for reporting. Your tracking reference is {$ref}. Our moderation team has been notified.";
            if ($isAjax) {
                $this->json(['success' => true, 'message' => $successMsg, 'report_id' => $reportResult['id'], 'reference' => $ref]);
                return;
            }
            $this->flash('success', $successMsg);
        } catch (\Throwable $e) {
            error_log("Failed inserting company fraud report: " . $e->getMessage());
            if ($isAjax) { $this->json(['error' => 'Unable to submit report. Please try again.'], 500); return; }
            $this->flash('error', 'Unable to submit report. Please try again.');
        }

        $this->back();
    }

    /**
     * 3.3 Salary Insights
     */
    public function salaryInsights(): void {
        if (!$this->requireModuleEnabled('module_salary_insights_enabled', 'Salary Insights')) return;
        $db = getDB();
        $role = trim($_GET['role'] ?? '');
        $location = trim($_GET['location'] ?? '');

        $conditions = ["j.status = 'active'", "j.salary_min IS NOT NULL"];
        $params = [];
        if ($role) { $conditions[] = "j.title LIKE :role"; $params['role'] = "%{$role}%"; }
        if ($location) { $conditions[] = "(st.name LIKE :loc OR vl.name LIKE :loc2 OR tk.name LIKE :loc3 OR j.location_text LIKE :loc4)"; $params['loc'] = $params['loc2'] = $params['loc3'] = $params['loc4'] = "%{$location}%"; }
        $where = implode(' AND ', $conditions);

        if (empty($role) && empty($location)) {
            $salaries = Cache::remember('salary_insights_default_50', 1800, function() use ($db, $where, $params) {
                $stmt = $db->prepare("SELECT j.title, cat.name as category, st.name as state,
                                              COALESCE(vl.name, tk.name, j.location_text) as city,
                                              AVG(j.salary_min) as avg_min, AVG(j.salary_max) as avg_max,
                                              MIN(j.salary_min) as min_salary, MAX(j.salary_max) as max_salary,
                                              COUNT(*) as sample_count
                                       FROM jobs j
                                       LEFT JOIN job_categories cat ON j.category_id = cat.id
                                       LEFT JOIN states st ON j.state_id = st.id
                                       LEFT JOIN talukas tk ON j.taluka_id = tk.id
                                       LEFT JOIN villages vl ON j.village_id = vl.id
                                       WHERE {$where}
                                       GROUP BY j.title, cat.name, st.name, city
                                       HAVING sample_count >= 1
                                       ORDER BY avg_max DESC LIMIT 50");
                $stmt->execute($params);
                return $stmt->fetchAll();
            });
        } else {
            $stmt = $db->prepare("SELECT j.title, cat.name as category, st.name as state,
                                          COALESCE(vl.name, tk.name, j.location_text) as city,
                                          AVG(j.salary_min) as avg_min, AVG(j.salary_max) as avg_max,
                                          MIN(j.salary_min) as min_salary, MAX(j.salary_max) as max_salary,
                                          COUNT(*) as sample_count
                                   FROM jobs j
                                   LEFT JOIN job_categories cat ON j.category_id = cat.id
                                   LEFT JOIN states st ON j.state_id = st.id
                                   LEFT JOIN talukas tk ON j.taluka_id = tk.id
                                   LEFT JOIN villages vl ON j.village_id = vl.id
                                   WHERE {$where}
                                   GROUP BY j.title, cat.name, st.name, city
                                   HAVING sample_count >= 1
                                   ORDER BY avg_max DESC LIMIT 50");
            $stmt->execute($params);
            $salaries = $stmt->fetchAll();
        }

        // Category-wise averages
        $categories = Cache::remember('salary_insights_cat_averages', 3600, function() use ($db) {
            return $db->query("SELECT cat.name, AVG(j.salary_min) as avg_min, AVG(j.salary_max) as avg_max, COUNT(*) as count
                               FROM jobs j JOIN job_categories cat ON j.category_id = cat.id
                               WHERE j.status='active' AND j.salary_min IS NOT NULL
                               GROUP BY cat.id ORDER BY avg_max DESC LIMIT 12")->fetchAll();
        });

        $this->view('pages.salary-insights', [
            'pageTitle'       => 'Salary Guide India 2026 — All Roles & Cities',
            'metaDescription' => 'Explore the comprehensive Salary Guide India 2026. Compare average packages, minimum and maximum salary ranges for 31+ roles and cities across India.',
            'metaKeywords'    => 'salary insights India 2026, salary guide, IT salary benchmark, software engineer pay scale, fresher vs senior salary, tech compensation India',
            'salaries'        => $salaries,
            'categories'      => $categories,
            'role'            => $role,
            'location'        => $location,
        ]);
    }

    /**
     * 3.4 Government Jobs Section
     */
    public function govtJobs(): void {
        if (!$this->requireModuleEnabled('module_govt_jobs_enabled', 'Government Jobs Directory')) return;
        $db = getDB();
        $userSearch = trim($_GET['search'] ?? '');

        // Base government keywords using valid MySQL fulltext boolean prefix tokens (A05-BUG-07: require at least one govt keyword)
        $baseTokens = ['+(government* govt* sarkari* municipal* mpsc* upsc* ssc* railway* psu*)'];

        if (!empty($userSearch)) {
            preg_match_all('/[\p{L}\p{N}_]+/u', $userSearch, $matches);
            $words = array_filter($matches[0], fn($w) => mb_strlen($w) >= 2);
            foreach ($words as $w) {
                $baseTokens[] = '+' . $w . '*';
            }
        }

        $ftQuery = implode(' ', array_unique($baseTokens));

        $govtJobCols = "j.id, j.title, j.slug, j.company_id, j.work_type, j.job_type, j.salary_min, j.salary_max, j.experience_min, j.experience_max, j.vacancies, j.deadline, j.created_at";
        $viewerSeekerId = (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)) ? (int)Session::userId() : 0;
        $blockedClause = $viewerSeekerId > 0
            ? " AND NOT EXISTS (SELECT 1 FROM blocked_companies bc WHERE bc.user_id = :blocked_viewer_id AND bc.company_id = j.company_id)"
            : "";

        $runGovtQuery = static function () use ($db, $ftQuery, $govtJobCols, $blockedClause, $viewerSeekerId): array {
            $stmt = $db->prepare("
                SELECT {$govtJobCols}, c.name as company_name, c.logo_path as company_logo, c.is_verified as company_verified, 
                       st.name as state, COALESCE(vl.name, tk.name, j.location_text) as city
                FROM jobs j 
                LEFT JOIN companies c ON j.company_id = c.id 
                LEFT JOIN states st ON j.state_id = st.id 
                LEFT JOIN talukas tk ON j.taluka_id = tk.id 
                LEFT JOIN villages vl ON j.village_id = vl.id
                WHERE j.status = 'active' AND j.deleted_at IS NULL
                  AND (j.deadline IS NULL OR j.deadline >= CURDATE())
                  AND (c.id IS NULL OR (c.deleted_at IS NULL AND c.is_active = 1 AND c.status = 'active'))
                  AND MATCH(j.title, j.description, j.location_text) AGAINST(:ft_query IN BOOLEAN MODE){$blockedClause}
                ORDER BY j.created_at DESC LIMIT 40
            ");
            $execParams = ['ft_query' => $ftQuery];
            if ($viewerSeekerId > 0) {
                $execParams['blocked_viewer_id'] = $viewerSeekerId;
            }
            $stmt->execute($execParams);
            return $stmt->fetchAll();
        };

        if (empty($userSearch) && $viewerSeekerId === 0) {
            $jobs = Cache::remember('govt_jobs_default_list', 900, $runGovtQuery);
        } else {
            $jobs = $runGovtQuery();
        }

        $siteName = getSetting('site_name', APP_NAME);
        $this->view('pages.govt-jobs', [
            'pageTitle'       => 'Government Jobs | Sarkari Naukri | ' . $siteName,
            'metaDescription' => 'Explore the latest Central and State Government Jobs (Sarkari Naukri) in India. View application deadlines, qualifications, and eligibility criteria.',
            'metaKeywords'    => 'government jobs, sarkari naukri, PSU recruitment 2026, central govt jobs, state govt vacancies, railway recruitment, bank PO jobs, defense recruitment',
            'jobs'            => $jobs,
            'search'          => $userSearch
        ]);
    }

    /**
     * 3.8 Internships Section
     */
    public function internships(): void {
        if (!$this->requireModuleEnabled('module_internships_enabled', 'Internships Directory')) return;
        $db = getDB();
        $search = trim($_GET['search'] ?? '');
        $conditions = [
            "j.status = 'active'",
            "j.deleted_at IS NULL",
            "(j.deadline IS NULL OR j.deadline >= CURDATE())",
            "(c.id IS NULL OR (c.deleted_at IS NULL AND c.is_active = 1 AND c.status = 'active'))",
            "j.job_type = 'internship'",
        ];
        $params = [];
        if ($search !== '') {
            $escSearch = addcslashes($search, '%_\\');
            $conditions[] = "(j.title LIKE :s ESCAPE '\\\\' OR c.name LIKE :s2 ESCAPE '\\\\')";
            $params['s'] = $params['s2'] = "%{$escSearch}%";
        }
        $govtJobCols = "j.id, j.title, j.slug, j.company_id, j.work_type, j.job_type, j.salary_min, j.salary_max, j.experience_min, j.experience_max, j.vacancies, j.deadline, j.created_at";
        $viewerSeekerId = (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)) ? (int)Session::userId() : 0;
        if ($viewerSeekerId > 0) {
            $conditions[] = "NOT EXISTS (SELECT 1 FROM blocked_companies bc WHERE bc.user_id = :blocked_viewer_id AND bc.company_id = j.company_id)";
            $params['blocked_viewer_id'] = $viewerSeekerId;
        }
        $where = implode(' AND ', $conditions);
        
        $internJobCols = "j.id, j.title, j.slug, j.company_id, j.work_type, j.job_type, j.salary_min, j.salary_max, j.experience_min, j.experience_max, j.vacancies, j.deadline, j.created_at";
        $runInternQuery = static function () use ($db, $where, $params, $internJobCols): array {
            $stmt = $db->prepare("SELECT {$internJobCols}, c.name as company_name, c.logo_path as company_logo, c.is_verified as company_verified, st.name as state, COALESCE(vl.name, tk.name, j.location_text) as city
                                   FROM jobs j LEFT JOIN companies c ON j.company_id = c.id LEFT JOIN states st ON j.state_id = st.id LEFT JOIN talukas tk ON j.taluka_id = tk.id LEFT JOIN villages vl ON j.village_id = vl.id
                                   WHERE {$where} ORDER BY j.created_at DESC LIMIT 40");
            $stmt->execute($params);
            return $stmt->fetchAll();
        };

        if (empty($search) && $viewerSeekerId === 0) {
            $jobs = Cache::remember('internships_default_list', 900, $runInternQuery);
        } else {
            $jobs = $runInternQuery();
        }
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('pages.internships', [
            'pageTitle'       => 'Internships | ' . $siteName,
            'metaDescription' => 'Browse and apply for winter and summer internships in top startup companies and corporate groups. Launch your career in technology, marketing, and business fields.',
            'metaKeywords'    => 'internships in India, summer internship 2026, winter internship, paid internships, fresher jobs, college graduate careers, remote IT internships',
            'extraCss'        => ['jobs-cards.css'],
            'jobs'            => $jobs,
            'search'          => $search,
        ]);
    }

    /**
     * 2.8 XML Sitemap
     */
    public function sitemap(): void {
        $type = trim((string)($this->input('type') ?? ''));
        $this->serveSitemap($type);
    }

    public function sitemapJobs(): void {
        $this->serveSitemap('jobs');
    }

    public function sitemapCompanies(): void {
        $this->serveSitemap('companies');
    }

    public function sitemapBlogs(): void {
        $this->serveSitemap('blogs');
    }

    public function sitemapCategories(): void {
        $this->serveSitemap('categories');
    }

    public function sitemapPages(): void {
        $this->serveSitemap('pages');
    }

    public function sitemapTools(): void {
        $this->serveSitemap('tools');
    }

    public function sitemapCommunities(): void {
        $this->serveSitemap('communities');
    }

    public function sitemapInterviews(): void {
        $this->serveSitemap('interviews');
    }

    protected function serveSitemap(string $type = ''): void {
        require_once APP_PATH . '/Core/SeoService.php';

        $resolvedType = $type !== '' ? $type : \SeoService::getSitemapMode();
        $originTag = substr(md5(rtrim(url('/'), '/')), 0, 12);
        $cacheKey = 'public_sitemap_' . $resolvedType . '_' . $originTag . '_xml';
        $xml = Cache::remember($cacheKey, 1800, function() use ($resolvedType) {
            return match($resolvedType) {
                'jobs'        => \SeoService::generateJobsSitemap(),
                'companies'   => \SeoService::generateCompaniesSitemap(),
                'blogs'       => \SeoService::generateBlogsSitemap(),
                'categories'  => \SeoService::generateCategoriesSitemap(),
                'pages'       => \SeoService::generatePagesSitemap(),
                'tools'       => \SeoService::generateToolsSitemap(),
                'communities' => \SeoService::generateCommunitiesSitemap(),
                'interviews'  => \SeoService::generateInterviewsSitemap(),
                'individual', 'index' => \SeoService::generateSitemapIndex(),
                default       => \SeoService::generateSitemap()
            };
        }, ['sitemap']);

        if (!headers_sent()) {
            header('Content-Type: application/xml; charset=utf-8');
            header('Cache-Control: public, max-age=1800, s-maxage=3600');
            header('X-LiteSpeed-Cache-Control: public, max-age=1800');
            header('X-LiteSpeed-Tag: sitemap');
        }
        echo $xml;
        exit;
    }

    /**
     * Secure Resume Download with Authentication & Access Checks
     */
    public function downloadResume(string $filename): void {
        // Support signed expiring URLs for unauthenticated or direct access
        $sig = (string)($this->input('sig', '') ?? ($this->input('signature', '') ?? ''));
        $expires = (int)($this->input('expires', 0) ?? 0);
        if (!empty($sig) && $expires > 0 && class_exists('App\\Services\\StorageService')) {
            $val = \App\Services\StorageService::validateSignature('resumes/' . basename($filename), $expires, $sig, ['download' => $this->input('download') === '1']);
            if ($val['valid']) {
                \App\Services\StorageService::serve($val['file_path'], ['filename' => $val['filename'], 'mime' => $val['mime']]);
                return;
            } else {
                $this->render403($val['error'] ?? 'Invalid or expired signed URL. Access denied.');
                return;
            }
        }

        $this->requireAuth();
        if (!Session::isLoggedIn()) {
            return;
        }

        $userId = Session::userId();
        $db = getDB();
        $filename = basename($filename);

        // Retrieve user role
        $stmt = $db->prepare("SELECT role FROM users WHERE id = :uid LIMIT 1");
        $stmt->execute(['uid' => $userId]);
        $user = $stmt->fetch();
        $userRole = $user['role'] ?? null;

        $allowed = false;
        $fileVariants = [
            $filename,
            'uploads/resumes/' . $filename,
            'resumes/' . $filename,
        ];

        if ($userRole === ROLE_ADMIN) {
            // Admins can download any resume
            $allowed = true;
        } elseif ($userRole === ROLE_RECRUITER) {
            // Privacy Isolation: Resolve candidate and verify they have not blocked this recruiter's company
            $targetCandStmt = $db->prepare("
                SELECT user_id FROM jobseeker_profiles WHERE resume_path IN (?, ?, ?) 
                UNION 
                SELECT jobseeker_id as user_id FROM job_applications WHERE resume_path IN (?, ?, ?) 
                LIMIT 1
            ");
            $targetCandStmt->execute([
                $fileVariants[0], $fileVariants[1], $fileVariants[2],
                $fileVariants[0], $fileVariants[1], $fileVariants[2]
            ]);
            $targetCandId = (int)$targetCandStmt->fetchColumn();

            $recCompStmt = $db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
            $recCompStmt->execute([$userId]);
            $recCompanyId = (int)$recCompStmt->fetchColumn();

            if ($targetCandId > 0 && $recCompanyId > 0) {
                $blockCheck = $db->prepare("SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1");
                $blockCheck->execute([$targetCandId, $recCompanyId]);
                if ($blockCheck->fetch()) {
                    $this->flash('error', 'Access denied. You do not have permission to download this resume.');
                    $this->redirect(url('/dashboard'));
                    return;
                }
            }

            // Recruiters & authorized company teammates can download resumes of candidates who applied to their company's jobs (A13-BUG-01)
            $stmt = $db->prepare("
                SELECT a.id, j.recruiter_id, j.company_id FROM job_applications a
                JOIN jobs j ON a.job_id = j.id
                JOIN jobseeker_profiles p ON a.jobseeker_id = p.user_id
                WHERE (j.recruiter_id = ? OR (? > 0 AND j.company_id = ?))
                  AND (a.resume_path IN (?, ?, ?) OR ((a.resume_path IS NULL OR a.resume_path = '') AND p.resume_path IN (?, ?, ?)))
                LIMIT 10
            ");
            $stmt->execute([
                $userId,
                $recCompanyId,
                $recCompanyId,
                $fileVariants[0], $fileVariants[1], $fileVariants[2],
                $fileVariants[0], $fileVariants[1], $fileVariants[2]
            ]);
            $matchedApps = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $teamAuthorized = false;
            foreach ($matchedApps as $mApp) {
                $ownerRid = (int)($mApp['recruiter_id'] ?? 0);
                $jobCid = (int)($mApp['company_id'] ?? 0);
                if ($ownerRid === $userId) {
                    $teamAuthorized = true;
                    break;
                }
                if (class_exists('TeamAccessService') && TeamAccessService::canAccessCompanyResource($userId, $ownerRid, $jobCid, 'manage_applicants')) {
                    $teamAuthorized = true;
                    break;
                }
            }
            if ($teamAuthorized) {
                $allowed = true;
            } else {
                // Talent Search Entitlement Authorization Flow:
                // 1. Verify recruiter account holds approved employer KYC verification
                $kycStmt = $db->prepare("
                    SELECT rp.owner_document_status, c.is_verified, c.company_document_status, rp.account_type
                    FROM recruiter_profiles rp
                    LEFT JOIN companies c ON rp.company_id = c.id
                    WHERE rp.user_id = ? LIMIT 1
                ");
                $kycStmt->execute([$userId]);
                $kyc = $kycStmt->fetch();
                $isKycApproved = false;
                if ($kyc) {
                    $ownerOk = (($kyc['owner_document_status'] ?? '') === 'approved');
                    if (($kyc['account_type'] ?? 'company') === 'individual') {
                        $isKycApproved = $ownerOk;
                    } else {
                        $compOk = (!empty($kyc['is_verified']) && $kyc['is_verified'] == 1) || (in_array($kyc['company_document_status'] ?? '', ['verified', 'approved']));
                        $isKycApproved = ($ownerOk && $compOk);
                    }
                }

                if (!$isKycApproved) {
                    $this->flash('error', 'Please complete your employer KYC verification to download candidate resumes from talent search.');
                    $this->redirect(url('/recruiter/approval'));
                    return;
                }

                // 2. Verify recruiter account is active
                $recActiveStmt = $db->prepare("SELECT status FROM users WHERE id = ? LIMIT 1");
                $recActiveStmt->execute([$userId]);
                $recStatus = $recActiveStmt->fetchColumn();

                if ($recStatus === 'active') {
                    // 2. Verify candidate account is active, profile exists, and candidate has allowed recruiter visibility
                    $candStmt = $db->prepare("
                        SELECT p.id, p.user_id, u.status 
                        FROM jobseeker_profiles p 
                        JOIN users u ON p.user_id = u.id
                        WHERE p.resume_path IN (?, ?, ?)
                          AND (p.is_visible_to_recruiters IS NULL OR p.is_visible_to_recruiters = 1)
                        LIMIT 1
                    ");
                    $candStmt->execute([$fileVariants[0], $fileVariants[1], $fileVariants[2]]);
                    $candidate = $candStmt->fetch();

                    if ($candidate && $candidate['status'] === 'active') {
                        $candUserId = (int)$candidate['user_id'];
                        
                        $db->beginTransaction();
                        try {
                            // Check if recruiter has already unlocked this candidate's resume (a profile view alone does not unlock resume quota)
                            $viewCheck = $db->prepare("
                                SELECT p.id
                                FROM profile_views p
                                INNER JOIN activity_log a
                                    ON a.user_id = p.viewer_id
                                   AND a.entity_type = 'user'
                                   AND a.entity_id = p.profile_user_id
                                   AND a.action = 'resume_unlocked'
                                WHERE p.profile_user_id = :cand_uid
                                  AND p.viewer_id = :rec_uid
                                  AND p.viewer_role = 'recruiter'
                                LIMIT 1 FOR UPDATE
                            ");
                            $viewCheck->execute(['cand_uid' => $candUserId, 'rec_uid' => $userId]);
                            if ($viewCheck->fetch()) {
                                $allowed = true;
                                $db->commit();
                            } else {
                                // 3. Verify recruiter holds active candidate-viewing subscription with remaining quota
                                $subStmt = $db->prepare("
                                    SELECT s.id, s.resumes_viewed, COALESCE(s.resume_view_limit, p.resume_view_limit) AS resume_view_limit
                                    FROM user_subscriptions s 
                                    JOIN subscription_plans p ON s.plan_id = p.id 
                                    WHERE s.user_id = :uid AND s.status = 'active' AND s.ends_at > NOW() 
                                    LIMIT 1 FOR UPDATE
                                ");
                                $subStmt->execute(['uid' => $userId]);
                                $sub = $subStmt->fetch();

                                $markResumeUnlocked = static function (\PDO $conn, int $recUid, int $targetCandUid): void {
                                    $stmtUnlock = $conn->prepare("
                                        INSERT INTO activity_log (user_id, actor_role, action, category, description, entity_type, entity_id, created_at)
                                        VALUES (:uid, 'recruiter', 'resume_unlocked', 'recruiter', :desc, 'user', :eid, NOW())
                                    ");
                                    $stmtUnlock->execute([
                                        'uid'  => $recUid,
                                        'desc' => 'Unlocked candidate resume #' . $targetCandUid,
                                        'eid'  => $targetCandUid,
                                    ]);
                                };

                                if ($sub) {
                                    $limit = ($sub['resume_view_limit'] === null) ? null : (int)$sub['resume_view_limit'];
                                    if ($limit !== null) {
                                        // Atomic quota consumption prevents race conditions
                                        $upd = $db->prepare("
                                            UPDATE user_subscriptions 
                                            SET resumes_viewed = resumes_viewed + 1 
                                            WHERE id = :id AND resumes_viewed < :limit
                                        ");
                                        $upd->execute(['id' => $sub['id'], 'limit' => $limit]);
                                        if ($upd->rowCount() > 0) {
                                            $allowed = true;
                                            require_once __DIR__ . '/../Services/ProfileViewService.php';
                                            ProfileViewService::recordView($candUserId, $userId, 'recruiter');
                                            $markResumeUnlocked($db, $userId, $candUserId);
                                        }
                                    } else {
                                        // Unlimited plan
                                        $db->prepare("UPDATE user_subscriptions SET resumes_viewed = resumes_viewed + 1 WHERE id = ?")
                                           ->execute([$sub['id']]);
                                        $allowed = true;
                                        require_once __DIR__ . '/../Services/ProfileViewService.php';
                                        ProfileViewService::recordView($candUserId, $userId, 'recruiter');
                                        $markResumeUnlocked($db, $userId, $candUserId);
                                    }
                                }
                                $db->commit();
                            }
                        } catch (\Throwable $e) {
                            if ($db->inTransaction()) {
                                $db->rollBack();
                            }
                            error_log("downloadResume - Transaction error: " . $e->getMessage());
                        }
                    }
                }
            }
        } elseif ($userRole === ROLE_JOBSEEKER) {
            // Check if this is the seeker's own resume (profile or job application)
            $stmt = $db->prepare("
                SELECT id FROM jobseeker_profiles WHERE user_id = ? AND resume_path IN (?, ?, ?)
                UNION
                SELECT id FROM job_applications WHERE jobseeker_id = ? AND resume_path IN (?, ?, ?)
                LIMIT 1
            ");
            $stmt->execute([
                $userId, $fileVariants[0], $fileVariants[1], $fileVariants[2],
                $userId, $fileVariants[0], $fileVariants[1], $fileVariants[2]
            ]);
            if ($stmt->fetch()) {
                $allowed = true;
            }
        }

        if (!$allowed) {
            if ($userRole === ROLE_RECRUITER) {
                $this->flash('warning', 'Resume download requires an active recruiter plan with available resume views (or an application to your job).');
                $this->redirect(url('/recruiter/plans'));
                return;
            }
            $this->flash('error', 'Access denied. You do not have permission to download this resume.');
            $this->redirect(url('/dashboard'));
            return;
        }

        $filename = basename($filename);
        $allowedDirs = [
            ROOT_PATH . '/writable/uploads/resumes',
            ROOT_PATH . '/public/uploads/resumes'
        ];

        $filePath = null;
        foreach ($allowedDirs as $dir) {
            $realDir = realpath($dir);
            if ($realDir && file_exists($realDir . DIRECTORY_SEPARATOR . $filename)) {
                $realCandidate = realpath($realDir . DIRECTORY_SEPARATOR . $filename);
                if ($realCandidate && str_starts_with($realCandidate, $realDir) && is_file($realCandidate)) {
                    $filePath = $realCandidate;
                    break;
                }
            }
        }

        if (!$filePath || !is_file($filePath)) {
            $this->render404('The requested resume file could not be located on the server.');
            return;
        }

        $this->serveDownload($filePath, $filename);
    }

    protected function serveDownload(string $filePath, string $filename): void {
        // Dynamically resolve MIME type to prevent corrupting Word documents (.doc/.docx)
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mimeTypes = [
            'pdf'  => 'application/pdf',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ];
        $contentType = $mimeTypes[$ext] ?? (function_exists('mime_content_type') ? (mime_content_type($filePath) ?: 'application/octet-stream') : 'application/octet-stream');
        $disposition = ($ext === 'pdf') ? 'inline' : 'attachment';

        // Send headers and output file stream securely
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: ' . $disposition . '; filename="' . addcslashes(preg_replace('/[^\w.\-]/', '_', $filename), '"\\') . '"');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Expires: 0');
        header('Cache-Control: private, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Content-Length: ' . filesize($filePath));
        
        // Clean output buffer to prevent corrupted downloads
        if (ob_get_level()) {
            ob_end_clean();
        }
        readfile($filePath);
        exit;
    }

    /**
     * Authenticated download and stream for sensitive KYC & verification documents
     */
    public function downloadDocument(string $folder, string $filename): void {
        $folder = basename($folder);
        $filename = basename($filename);

        // Support signed expiring URLs for unauthenticated or direct document access
        $sig = (string)($this->input('sig', '') ?? ($this->input('signature', '') ?? ''));
        $expires = (int)($this->input('expires', 0) ?? 0);
        if (!empty($sig) && $expires > 0 && class_exists('App\\Services\\StorageService')) {
            $docPath = ($folder === 'screenshots') ? "screenshots/{$filename}" : (($folder === 'proofs') ? "reports/proofs/{$filename}" : "documents/{$folder}/{$filename}");
            $val = \App\Services\StorageService::validateSignature($docPath, $expires, $sig, ['download' => $this->input('download') === '1']);
            if ($val['valid']) {
                \App\Services\StorageService::serve($val['file_path'], ['filename' => $val['filename'], 'mime' => $val['mime']]);
                return;
            } else {
                $this->render403($val['error'] ?? 'Invalid or expired signed URL. Access denied.');
                return;
            }
        }

        $this->requireAuth();
        if (!Session::isLoggedIn()) {
            return;
        }
        $userId = Session::userId();
        $userRole = Session::get('user_role');
        
        if (!in_array($folder, ['owner', 'company', 'proofs', 'screenshots'])) {
            $this->render403("Invalid document scope.");
            return;
        }
        
        $db = getDB();
        $allowed = false;
        
        if ($userRole === ROLE_ADMIN) {
            if (class_exists('AdminScopeService')) {
                $adminCtx = AdminScopeService::getAdminContext();
                if (!empty($adminCtx['company_id']) && ($folder === 'company' || $folder === 'owner')) {
                    $searchPath = "%{$folder}/{$filename}%";
                    $chk = $db->prepare("SELECT id FROM companies WHERE id = ? AND company_document_path LIKE ?");
                    $chk->execute([$adminCtx['company_id'], $searchPath]);
                    $allowed = (bool) $chk->fetch();
                } else {
                    $allowed = true;
                }
            } else {
                $allowed = true;
            }
        } elseif ($folder === 'screenshots') {
            $searchPath = "%{$filename}%";
            if ($userRole === ROLE_JOBSEEKER) {
                // Jobseeker owner of the application
                $appStmt = $db->prepare("
                    SELECT id FROM job_applications 
                    WHERE jobseeker_id = ? AND submission_screenshot_path LIKE ? 
                    LIMIT 1
                ");
                $appStmt->execute([$userId, $searchPath]);
                if ($appStmt->fetch()) {
                    $allowed = true;
                }
            } elseif ($userRole === ROLE_RECRUITER) {
                // Recruiter who owns the job for this application
                $appStmt = $db->prepare("
                    SELECT ja.id FROM job_applications ja
                    JOIN jobs j ON ja.job_id = j.id
                    WHERE j.recruiter_id = ? AND ja.submission_screenshot_path LIKE ?
                    LIMIT 1
                ");
                $appStmt->execute([$userId, $searchPath]);
                if ($appStmt->fetch()) {
                    $allowed = true;
                }
            }
        } elseif ($userRole === ROLE_RECRUITER) {
            // Check if document belongs to recruiter's profile or associated company
            $searchPath = "%{$folder}/{$filename}%";
            $rpStmt = $db->prepare("
                SELECT rp.id FROM recruiter_profiles rp 
                LEFT JOIN companies c ON rp.company_id = c.id 
                WHERE rp.user_id = :uid 
                  AND (rp.owner_document_path LIKE :sp1 OR c.company_document_path LIKE :sp2)
                LIMIT 1
            ");
            $rpStmt->execute(['uid' => $userId, 'sp1' => $searchPath, 'sp2' => $searchPath]);
            if ($rpStmt->fetch()) {
                $allowed = true;
            }
        }
        
        if (!$allowed) {
            $this->render403("Access Denied: You do not have permission to access this document.");
            return;
        }
        
        // Strictly resolve document from secure private storage (outside public webroot)
        if ($folder === 'screenshots') {
            $baseDir = ROOT_PATH . "/writable/uploads/screenshots";
        } elseif ($folder === 'proofs') {
            $baseDir = ROOT_PATH . "/writable/uploads/reports/proofs";
        } else {
            $baseDir = ROOT_PATH . "/writable/uploads/documents/{$folder}";
        }

        $realBase = realpath($baseDir);
        $realFile = ($realBase && file_exists($realBase . DIRECTORY_SEPARATOR . $filename)) 
            ? realpath($realBase . DIRECTORY_SEPARATOR . $filename) 
            : null;
        
        if (!$realFile || !str_starts_with($realFile, (string)$realBase) || !is_file($realFile)) {
            $this->render404('Document not found on server.');
            return;
        }
        $filePath = $realFile;
        
        $mime = mime_content_type($filePath) ?: 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . addcslashes($filename, '"\\') . '"');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: no-cache');
        
        if (ob_get_level()) {
            ob_end_clean();
        }
        readfile($filePath);
        exit;
    }

    /**
     * Dynamic Robots.txt Generation with Valid Sitemap URL
     */
    /**
     * Dynamic Robots.txt Generation with Valid Sitemap URL & AI Bot Directives
     */
    public function robots(): void {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: public, max-age=86400');
        }
        $sitemapUrl = url('/sitemap.xml');
        $llmsUrl = url('/llms.txt');

        $siteName = function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : APP_NAME;
        $modulePaths = [
            'module_blogs_enabled'               => '/blogs',
            'module_salary_insights_enabled'     => '/salary-insights',
            'module_govt_jobs_enabled'           => '/govt-jobs',
            'module_internships_enabled'         => '/internships',
            'module_interview_questions_enabled' => '/interview-questions',
            'module_communities_enabled'         => '/communities',
            'module_tools_enabled'               => '/tools',
            'module_faqs_enabled'                => '/faqs',
        ];
        $customRobots = function_exists('getSetting') ? trim((string)getSetting('robots_txt_content', '')) : '';
        if ($customRobots !== '') {
            $liveBase = rtrim(url('/'), '/');
            $normalizedRobots = preg_replace_callback(
                '/^((?:Sitemap:|#\s*LLM Knowledge Index:)\s*)https?:\/\/(?:localhost|127\.0\.0\.1|yourdomain\.com|www\.yourdomain\.com|example\.com|www\.example\.com|job\.ansoftio\.com)(?::\d+)?(.*)$/im',
                static fn($m) => $m[1] . $liveBase . $m[2],
                $customRobots
            ) ?? $customRobots;
            if (function_exists('isModuleEnabled')) {
                $missingDisallows = [];
                foreach ($modulePaths as $settingKey => $modPath) {
                    if (!isModuleEnabled($settingKey)) {
                        $quoted = preg_quote($modPath, '/');
                        $normalizedRobots = preg_replace(
                            '/^Allow:\s*' . $quoted . '\s*\r?$/im',
                            'Disallow: ' . $modPath,
                            $normalizedRobots
                        ) ?? $normalizedRobots;
                        if (!preg_match('/^Disallow:\s*' . $quoted . '\s*$/im', $normalizedRobots)) {
                            $missingDisallows[] = 'Disallow: ' . $modPath;
                        }
                    }
                }
                if ($missingDisallows !== []) {
                    $inject = implode("\n", $missingDisallows);
                    if (preg_match('/^User-agent:\s*\*\s*$/im', $normalizedRobots)) {
                        $normalizedRobots = preg_replace('/^(User-agent:\s*\*\s*\r?)$/im', "$1\n" . $inject, $normalizedRobots, 1) ?? ($normalizedRobots . "\n" . $inject);
                    } else {
                        $normalizedRobots = "User-agent: *\n" . $inject . "\n\n" . $normalizedRobots;
                    }
                }
            }
            echo rtrim($normalizedRobots) . "\n";
            exit;
        }
        $brandRobotsHeader = preg_match('/job\s*portal/i', $siteName) ? $siteName : ($siteName . ' Job Portal');
        echo "# =============================================================================\n";
        echo "# {$brandRobotsHeader} - Production Robots.txt\n";
        echo "# Generated dynamically with per-bot crawler access management\n";
        echo "# =============================================================================\n\n";

        // Global default directives
        echo "User-agent: *\n";
        echo "Allow: /\n";
        echo "Allow: /jobs\n";
        echo "Allow: /companies\n";
        echo (isModuleEnabled('module_blogs_enabled') ? "Allow: /blogs\n" : "Disallow: /blogs\n");
        echo "Allow: /how-it-works\n";
        foreach ($modulePaths as $settingKey => $modPath) {
            if ($settingKey === 'module_blogs_enabled') {
                continue;
            }
            echo (isModuleEnabled($settingKey) ? "Allow: {$modPath}\n" : "Disallow: {$modPath}\n");
        }
        echo "Allow: /pricing\n";
        echo "Allow: /about\n";
        echo "Allow: /contact\n";
        echo "Allow: /privacy-policy\n";
        echo "Allow: /terms-of-service\n";
        echo "Disallow: /admin/\n";
        echo "Disallow: /seeker/\n";
        echo "Disallow: /recruiter/\n";
        echo "Disallow: /user/\n";
        echo "Disallow: /api/\n";
        echo "Disallow: /login\n";
        echo "Disallow: /register\n";
        echo "Disallow: /verify-otp\n";
        echo "Disallow: /reset-password\n";
        echo "Disallow: /forgot-password\n";
        echo "Disallow: /checkout/\n";
        echo "Disallow: /payment/\n";
        echo "Disallow: /app/\n";
        echo "Disallow: /vendor/\n";
        echo "Disallow: /writable/\n";
        echo "Disallow: /storage/\n";
        echo "Disallow: /uploads/resumes/\n";
        echo "Disallow: /uploads/documents/\n";
        echo "Disallow: /uploads/kyc/\n";
        echo "Disallow: /uploads/reports/\n";
        echo "Disallow: /uploads/screenshots/\n";
        echo "Disallow: /webhook/\n";
        echo "Disallow: /webhooks/\n";
        echo "Disallow: /cron/\n";
        echo "Disallow: /*?*sort=\n";
        echo "Disallow: /*?*q=\n";
        echo "Disallow: /*?*filter=\n";
        echo "Disallow: /*?*keyword=\n\n";

        // 10 Search Engine & AI Assistant Crawlers with per-bot toggles
        $crawlers = [
            'Googlebot'        => ['setting' => 'robots_allow_googlebot',        'desc' => 'Google Search Indexing Engine'],
            'Bingbot'          => ['setting' => 'robots_allow_bingbot',          'desc' => 'Microsoft Bing Search Indexing Engine'],
            'OAI-SearchBot'    => ['setting' => 'robots_allow_oai_searchbot',    'desc' => 'OpenAI SearchBot (ChatGPT Search Engine)'],
            'GPTBot'           => ['setting' => 'robots_allow_gptbot',           'desc' => 'OpenAI GPTBot (AI Training & Model Indexer)'],
            'ChatGPT-User'     => ['setting' => 'robots_allow_chatgpt_user',     'desc' => 'ChatGPT Live User Browsing Assistant'],
            'ClaudeBot'        => ['setting' => 'robots_allow_claudebot',        'desc' => 'Anthropic Claude Model Crawler'],
            'Claude-SearchBot' => ['setting' => 'robots_allow_claude_searchbot', 'desc' => 'Anthropic Claude Search Bot'],
            'Claude-User'      => ['setting' => 'robots_allow_claude_user',      'desc' => 'Anthropic Claude User Live Browsing Assistant'],
            'PerplexityBot'    => ['setting' => 'robots_allow_perplexitybot',    'desc' => 'Perplexity AI Real-Time Discovery Engine'],
            'Google-Extended'  => ['setting' => 'robots_allow_google_extended',  'desc' => 'Google Gemini & Vertex AI Knowledge Crawler'],
        ];

        foreach ($crawlers as $botName => $botInfo) {
            $isAllowed = getSetting($botInfo['setting'], '1') !== '0';
            echo "# {$botInfo['desc']}\n";
            echo "User-agent: {$botName}\n";
            if ($isAllowed) {
                echo "Allow: /\n";
                echo "Allow: /jobs\n";
                echo "Allow: /companies\n";
                echo (isModuleEnabled('module_blogs_enabled') ? "Allow: /blogs\n" : "Disallow: /blogs\n");
                echo "Allow: /how-it-works\n";
                echo (isModuleEnabled('module_salary_insights_enabled') ? "Allow: /salary-insights\n" : "Disallow: /salary-insights\n");
                echo (isModuleEnabled('module_govt_jobs_enabled') ? "Allow: /govt-jobs\n" : "Disallow: /govt-jobs\n");
                echo (isModuleEnabled('module_internships_enabled') ? "Allow: /internships\n" : "Disallow: /internships\n");
                echo (isModuleEnabled('module_interview_questions_enabled') ? "Allow: /interview-questions\n" : "Disallow: /interview-questions\n");
                echo (isModuleEnabled('module_communities_enabled') ? "Allow: /communities\n" : "Disallow: /communities\n");
                echo (isModuleEnabled('module_tools_enabled') ? "Allow: /tools\n" : "Disallow: /tools\n");
                echo (isModuleEnabled('module_faqs_enabled') ? "Allow: /faqs\n" : "Disallow: /faqs\n");
                echo "Disallow: /admin/\n";
                echo "Disallow: /seeker/\n";
                echo "Disallow: /recruiter/\n";
                echo "Disallow: /user/\n";
                echo "Disallow: /api/\n";
                echo "Disallow: /login\n";
                echo "Disallow: /register\n";
                echo "Disallow: /verify-otp\n";
                echo "Disallow: /reset-password\n";
                echo "Disallow: /forgot-password\n";
                echo "Disallow: /checkout/\n";
                echo "Disallow: /payment/\n";
                echo "Disallow: /uploads/resumes/\n";
                echo "Disallow: /uploads/documents/\n";
                echo "Disallow: /uploads/kyc/\n";
                echo "Disallow: /uploads/reports/\n";
                echo "Disallow: /uploads/screenshots/\n";
                echo "Disallow: /writable/\n";
                echo "Disallow: /storage/\n";
                echo "Disallow: /*?*sort=\n";
                echo "Disallow: /*?*q=\n";
                echo "Disallow: /*?*filter=\n";
                echo "Disallow: /*?*keyword=\n\n";
            } else {
                echo "Disallow: /\n\n";
            }
        }

        echo "# XML Sitemaps & AI Standard Discovery\n";
        echo "Sitemap: {$sitemapUrl}\n";
        echo "# LLM Knowledge Index: {$llmsUrl}\n";
        exit;
    }

    /**
     * Machine-Readable AI Assistant Discovery Standard (llms.txt)
     */
    public function llmsTxt(): void {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: public, max-age=86400');
        }
        if (class_exists('MultiSearchEngineService') || file_exists(APP_PATH . '/Core/MultiSearchEngineService.php')) {
            require_once APP_PATH . '/Core/MultiSearchEngineService.php';
            echo \MultiSearchEngineService::generateLlmsTxt();
        } else {
            $llmsSiteName = trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME;
            $llmsHeader = preg_match('/job\s*portal/i', $llmsSiteName) ? $llmsSiteName : ($llmsSiteName . ' Job Portal');
            echo "# {$llmsHeader}\n> Verified Talent Platform\n";
        }
        exit;
    }

    public function privacyPolicy(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $this->normalizedRequestPath() === 'privacy') {
            $this->redirectCanonicalAlias('/privacy-policy');
            return;
        }
        $siteName = getSetting('site_name', APP_NAME);
        $this->renderCmsPageOrFallback('privacy-policy', 'pages.privacy', [
            'pageTitle' => 'Privacy Policy | ' . $siteName,
            'metaDescription' => 'Review the ' . $siteName . ' Privacy Policy to learn how we protect, process, and respect your personal information.',
            'metaKeywords' => strtolower($siteName) . ' privacy policy, candidate data protection, user privacy, secure job portal',
            'canonicalUrl' => url('/privacy-policy')
        ]);
    }

    public function cookiePolicy(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $this->normalizedRequestPath() === 'cookies') {
            $this->redirectCanonicalAlias('/cookie-policy');
            return;
        }
        $siteName = getSetting('site_name', APP_NAME);
        $this->renderCmsPageOrFallback('cookie-policy', 'pages.cookie-policy', [
            'pageTitle' => 'Cookie Policy | ' . $siteName,
            'metaDescription' => 'Learn how ' . $siteName . ' uses essential security cookies and optional analytics preferences, and how to manage your consent choices.',
            'metaKeywords' => strtolower($siteName) . ' cookie policy, privacy preferences, essential cookies, analytics consent',
            'canonicalUrl' => url('/cookie-policy')
        ]);
    }

    public function termsOfService(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $this->normalizedRequestPath() === 'terms') {
            $this->redirectCanonicalAlias('/terms-of-service');
            return;
        }
        $siteName = getSetting('site_name', APP_NAME);
        $this->renderCmsPageOrFallback('terms-of-service', 'pages.terms', [
            'pageTitle' => 'Terms of Service | ' . $siteName,
            'metaDescription' => 'Review the Terms of Service for using the ' . $siteName . ' career portal.',
            'metaKeywords' => strtolower($siteName) . ' terms of service, user agreement, job seeker terms, recruiter policies',
            'canonicalUrl' => url('/terms-of-service')
        ]);
    }

    /**
     * Frequently Asked Questions (FAQ)
     */
    public function faqs(): void {
        $siteName = getSetting('site_name', APP_NAME);
        $db = getDB();
        $categories = $db->query("SELECT id, name, slug FROM faq_categories ORDER BY id ASC")->fetchAll();
        $faqs = $db->query("
            SELECT f.id, f.category_id, f.question, f.answer, fc.name as category_name, fc.slug as category_slug
            FROM faqs f
            LEFT JOIN faq_categories fc ON f.category_id = fc.id
            WHERE f.is_active = 1
            ORDER BY f.sort_order ASC, f.id DESC
        ")->fetchAll();

        $this->view('pages.faqs', [
            'pageTitle' => 'Frequently Asked Questions (FAQ) | ' . $siteName,
            'metaDescription' => 'Got questions about ' . $siteName . '? Find answers to frequently asked questions about job searching, recruiter tools, resume scoring, and more.',
            'metaKeywords' => strtolower($siteName) . ' faq, job seeker questions, recruiter help, how to apply for jobs, how to post job vacancy, career tools help',
            'canonicalUrl' => url('/faqs'),
            'extraCss' => ['pages-home.css', 'jobs-cards.css'],
            'categories' => $categories,
            'faqs' => $faqs
        ]);
    }

    /**
     * Web Cron trigger for Hostinger Shared Hosting
     * Allows executing unified background tasks via Hostinger hPanel Custom URL or webhooks
     * GET /cron/run?token=YOUR_TOKEN
     */
    public function runHostingerCron(): void {
        $token = (string)($_GET['token'] ?? $_GET['key'] ?? '');
        $configuredToken = defined('SCRAPER_CRON_TOKEN') ? trim((string)SCRAPER_CRON_TOKEN) : '';

        // Security: fail closed when SCRAPER_CRON_TOKEN is unset, short, or placeholder (never fall back to APP_KEY)
        $blockedPlaceholders = [
            '',
            'nexhire_cron_token',
            'nexhire_scraper_secret_token',
            'generate_random_64_char_secure_token_for_cron',
        ];
        $isPlaceholder = in_array(strtolower($configuredToken), $blockedPlaceholders, true)
            || str_starts_with(strtolower($configuredToken), 'change_this_to_')
            || strlen($configuredToken) < 32
            || in_array(strtolower(trim($token)), $blockedPlaceholders, true);

        if ($token === '' || $configuredToken === '' || $isPlaceholder || !hash_equals($configuredToken, $token)) {
            $this->json(['status' => 'error', 'message' => 'Access Denied: Invalid or unauthorized cron authorization token.'], 403);
            return;
        }

        require_once ROOT_PATH . '/app/Core/HostingerCronService.php';
        $results = HostingerCronService::run();
        $this->json(['status' => 'success', 'timestamp' => date('Y-m-d H:i:s'), 'results' => $results]);
    }

    /**
     * How It Works Guide (AI-Friendly, Answer-First SSR)
     */
    public function howItWorks(): void {
        $siteName = getSetting('site_name', APP_NAME);
        $this->renderCmsPageOrFallback('how-it-works', 'pages.how-it-works', [
            'pageTitle' => 'How It Works — Seeker & Employer Guide',
            'metaDescription' => 'Learn how ' . $siteName . ' works: step-by-step guidance for finding and applying to jobs, creating ATS resumes, and posting vacancies to hire talent.',
            'metaKeywords' => 'how ' . strtolower($siteName) . ' works, job application process, candidate guide, recruiter posting guide, ats resume scoring'
        ]);
    }

    /**
     * Serve dynamic PWA Web App Manifest (/site.webmanifest & /manifest.json)
     */
    public function manifest(): void {
        if (class_exists('WebPushService') || file_exists(APP_PATH . '/Services/WebPushService.php')) {
            require_once APP_PATH . '/Services/WebPushService.php';
        }
        if (class_exists('WebPushService') && !WebPushService::isPwaEnabled()) {
            if (!headers_sent()) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store, no-cache, must-revalidate');
            }
            echo json_encode(['error' => 'PWA is disabled by administrator.']);
            exit;
        }
        if (!headers_sent()) {
            header('Content-Type: application/manifest+json; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
        }
        $json = Cache::remember('public_manifest_json', 3600, function () {
            $siteName = trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME;
            $tagline  = trim((string)getSetting('site_tagline', 'Modern Career & Recruitment Platform')) ?: 'Modern Career & Recruitment Platform';

            $rawAppName   = trim((string)getSetting('pwa_app_name', ''));
            $rawShortName = trim((string)getSetting('pwa_short_name', ''));
            $rawDesc      = trim((string)getSetting('pwa_description', ''));
            $rawStartUrl  = trim((string)getSetting('pwa_start_url', '/'));
            $rawDisplay   = strtolower(trim((string)getSetting('pwa_display', 'standalone')));
            $rawTheme     = trim((string)getSetting('pwa_theme_color', ''));
            $rawBg        = trim((string)getSetting('pwa_background_color', ''));

            $appName = $rawAppName !== ''
                ? str_ireplace(['{{site_name}}', '{site_name}'], $siteName, $rawAppName)
                : ($siteName . ' - ' . $tagline);
            $shortName = $rawShortName !== ''
                ? str_ireplace(['{{site_name}}', '{site_name}'], $siteName, $rawShortName)
                : $siteName;
            $desc = $rawDesc !== ''
                ? str_ireplace(['{{site_name}}', '{site_name}'], $siteName, $rawDesc)
                : (trim((string)getSetting('seo_meta_description', '')) ?: ($siteName . ' - ' . $tagline));

            $startUrl = ($rawStartUrl !== '' && str_starts_with($rawStartUrl, '/') && !str_starts_with($rawStartUrl, '//'))
                ? $rawStartUrl
                : '/';
            $display = in_array($rawDisplay, ['standalone', 'minimal-ui', 'fullscreen', 'browser'], true)
                ? $rawDisplay
                : 'standalone';

            $fallbackTheme = trim((string)getSetting('theme_primary_color', '#6C63FF')) ?: '#6C63FF';
            $theme = preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/', $rawTheme) ? $rawTheme : $fallbackTheme;
            $fallbackBg = trim((string)getSetting('theme_bg_color', '#ffffff')) ?: '#ffffff';
            $bg = preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/', $rawBg) ? $rawBg : $fallbackBg;

            $favicon  = trim((string)getSetting('site_favicon', ''));
            $icons = [];
            if ($favicon !== '' && function_exists('getSettingMediaUrl')) {
                $favUrl = getSettingMediaUrl($favicon);
                $ext = strtolower(pathinfo(parse_url($favUrl, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'svg'  => 'image/svg+xml',
                    'webp' => 'image/webp',
                    'jpg', 'jpeg' => 'image/jpeg',
                    'ico'  => 'image/x-icon',
                    default => 'image/png',
                };
                $icons[] = ['src' => $favUrl, 'sizes' => 'any', 'type' => $mime];
            }
            $icons[] = ['src' => '/android-chrome-192x192.png', 'sizes' => '192x192', 'type' => 'image/png'];
            $icons[] = ['src' => '/android-chrome-512x512.png', 'sizes' => '512x512', 'type' => 'image/png'];
            $icons[] = ['src' => '/favicon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml'];

            return json_encode([
                'id'               => '/',
                'name'             => $appName,
                'short_name'       => mb_substr($shortName, 0, 20),
                'description'      => $desc,
                'start_url'        => $startUrl,
                'scope'            => '/',
                'display'          => $display,
                'background_color' => $bg,
                'theme_color'      => $theme,
                'icons'            => $icons,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        });
        echo $json;
        exit;
    }

    /**
     * Resolve an Admin-published dynamic page override from `pages` table.
     */
    private function resolveCmsPage(string $slug): ?array {
        $cleanSlug = strtolower(trim($slug));
        if ($cleanSlug === '') {
            return null;
        }
        try {
            return Cache::remember('cms_page_' . $cleanSlug, 1800, function () use ($cleanSlug) {
                $db = getDB();
                $stmt = $db->prepare("SELECT * FROM pages WHERE slug = :slug AND status = 'published' LIMIT 1");
                $stmt->execute(['slug' => $cleanSlug]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return ($row && trim(strip_tags((string)($row['content'] ?? ''))) !== '') ? $row : false;
            }) ?: null;
        } catch (\Throwable $e) {
            if (class_exists('\\App\\Core\\ErrorHandler')) {
                \App\Core\ErrorHandler::logWarningThrowable($e, 'PageController::resolveCmsPage');
            } else {
                error_log('[PageController::resolveCmsPage] ' . $e->getMessage());
            }
            return null;
        }
    }

    /**
     * Render a published DB page when present/non-empty, or gracefully fall back to the template view.
     */
    private function renderCmsPageOrFallback(string $slug, string $fallbackView, array $fallbackData): void {
        $cmsPage = $this->resolveCmsPage($slug);
        if ($cmsPage) {
            $siteName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', APP_NAME);
            $rawTitle = (string)($cmsPage['title'] ?? '');
            $resolvedTitle = function_exists('renderCmsTokens') ? renderCmsTokens($rawTitle) : $rawTitle;
            $rawMetaTitle = trim((string)($cmsPage['meta_title'] ?? ''));
            $metaTitle = $rawMetaTitle !== ''
                ? (function_exists('renderCmsTokens') ? renderCmsTokens($rawMetaTitle) : $rawMetaTitle)
                : ($resolvedTitle . ' | ' . $siteName);
            $rawMetaDesc = trim((string)($cmsPage['meta_description'] ?? ''));
            $metaDesc = $rawMetaDesc !== ''
                ? (function_exists('renderCmsTokens') ? renderCmsTokens($rawMetaDesc) : $rawMetaDesc)
                : ($fallbackData['metaDescription'] ?? '');
            $this->view('pages.cms-page', [
                'pageTitle'       => $metaTitle,
                'metaDescription' => $metaDesc,
                'metaKeywords'    => $fallbackData['metaKeywords'] ?? '',
                'canonicalUrl'    => $fallbackData['canonicalUrl'] ?? url('/' . ltrim($slug, '/')),
                'cmsPage'         => $cmsPage,
            ]);
            return;
        }
        $this->view($fallbackView, $fallbackData);
    }

    /**
     * Public dynamic custom CMS page route (/page/{slug})
     */
    public function showCustomPage(string $slug): void {
        $cleanSlug = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($slug)));
        $builtIns = function_exists('cmsBuiltInRouteMap') ? cmsBuiltInRouteMap() : [];
        if ($cleanSlug !== '' && isset($builtIns[$cleanSlug])) {
            $this->redirectPermanent(url($builtIns[$cleanSlug]));
            return;
        }
        $cmsPage = $cleanSlug !== '' ? $this->resolveCmsPage($cleanSlug) : null;
        if (!$cmsPage) {
            $this->render404();
            return;
        }
        $siteName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', APP_NAME);
        $rawTitle = (string)($cmsPage['title'] ?? 'Information');
        $resolvedTitle = function_exists('renderCmsTokens') ? renderCmsTokens($rawTitle) : $rawTitle;
        $rawMetaTitle = trim((string)($cmsPage['meta_title'] ?? ''));
        $rawMetaDesc = trim((string)($cmsPage['meta_description'] ?? ''));
        $this->view('pages.cms-page', [
            'pageTitle'       => $rawMetaTitle !== '' ? (function_exists('renderCmsTokens') ? renderCmsTokens($rawMetaTitle) : $rawMetaTitle) : ($resolvedTitle . ' | ' . $siteName),
            'metaDescription' => $rawMetaDesc !== '' ? (function_exists('renderCmsTokens') ? renderCmsTokens($rawMetaDesc) : $rawMetaDesc) : '',
            'cmsPage'         => $cmsPage,
        ]);
    }

    /**
     * Google Search Console File Verification Handler (serves google[hash].html)
     */
    public function googleVerificationFile(string $hash): void {
        $expectedHash = getSetting('seo_google_file_hash', '');
        // Validate hash format (hex characters, length 12-64)
        if (!preg_match('/^[a-f0-9]{12,64}$/i', $hash)) {
            http_response_code(404);
            echo 'File not found';
            exit;
        }

        // If configured, verify against stored hash; if not configured or matches, output the verification string
        if (!empty($expectedHash) && !hash_equals(strtolower($expectedHash), strtolower($hash))) {
            http_response_code(404);
            echo 'Verification hash mismatch';
            exit;
        }

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
            header('X-Robots-Tag: noindex, nofollow');
        }
        echo 'google-site-verification: google' . htmlspecialchars($hash) . '.html';
        exit;
    }

    /**
     * Bing Webmaster Tools File Verification Handler (serves BingSiteAuth.xml)
     */
    public function bingSiteAuthXml(): void {
        $bingCode = trim((string) getSetting('seo_bing_verification', getSetting('seo_bing_verification_code', getSetting('bing_verification_code', ''))));
        if ($bingCode === '') {
            try {
                $db = getDB();
                $rows = $db->query("SELECT credentials_json, auth_token FROM seo_integrations WHERE provider IN ('bing', 'bing_webmaster') LIMIT 2")->fetchAll(\PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $cred = !empty($row['credentials_json']) ? json_decode((string)$row['credentials_json'], true) : [];
                    $cand = trim((string)($cred['verification_tag'] ?? ($row['auth_token'] ?? '')));
                    if ($cand !== '') {
                        $bingCode = $cand;
                        break;
                    }
                }
            } catch (\Throwable $e) {
                error_log('[PageController] Bing verification lookup failed: ' . $e->getMessage());
            }
        }

        // Extract clean token if full meta tag was entered
        $cleanCode = class_exists('MultiSearchEngineService') ? \MultiSearchEngineService::extractToken($bingCode) : trim($bingCode);
        if ($cleanCode === '') {
            if (!headers_sent()) {
                http_response_code(404);
                header('Content-Type: text/plain; charset=utf-8');
                header('X-Robots-Tag: noindex, nofollow');
            }
            echo 'Bing site verification is not configured.';
            exit;
        }

        if (!headers_sent()) {
            header('Content-Type: application/xml; charset=utf-8');
            header('X-Robots-Tag: noindex, nofollow');
        }
        echo "<?xml version=\"1.0\"?>\n";
        echo "<users>\n";
        echo "    <user>" . htmlspecialchars($cleanCode, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</user>\n";
        echo "</users>";
        exit;
    }

    /**
     * Accept a Company Team Seat Invitation (/team/invite/accept/{token})
     */
    public function acceptTeamInvite(string $token): void {
        $cleanTok = preg_replace('/[^a-f0-9]/i', '', trim($token));
        if ($cleanTok === '') {
            $this->flash('error', 'Invalid team invitation token.');
            $this->redirect(url('/login'));
            return;
        }

        if (!Session::isLoggedIn()) {
            Session::set('pending_team_invite', $cleanTok);
            $this->flash('info', 'Please sign in as a Recruiter or create an Employer account to join your company team.');
            $this->redirect(url('/register/recruiter?team_invite=' . urlencode($cleanTok)));
            return;
        }

        $res = TeamAccessService::acceptInviteByToken($cleanTok, (int)Session::userId());
        if ($res['success']) {
            $this->flash('success', "Welcome to {$res['company_name']}! Your team seat (" . TeamAccessService::getRoleLabel($res['team_role']) . ") is now active.");
            $this->redirect(url('/recruiter/team'));
        } else {
            $this->flash('error', $res['error'] ?? 'Could not accept team invitation.');
            $this->redirect(url('/dashboard'));
        }
    }

    /**
     * Collect and log sanitized Content-Security-Policy violation reports (/csp-report).
     */
    public function cspReport(): void {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            return;
        }
        if (class_exists('RateLimiter') && !RateLimiter::check('csp_report_' . RateLimiter::getClientIp(), 60, 60)) {
            http_response_code(429);
            return;
        }

        $raw = (string)file_get_contents('php://input', false, null, 0, 16384);
        if (trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $rep = null;
            if (is_array($decoded)) {
                if (isset($decoded['csp-report']) && is_array($decoded['csp-report'])) {
                    $rep = $decoded['csp-report'];
                } elseif (isset($decoded[0]['body']) && is_array($decoded[0]['body'])) {
                    $rep = $decoded[0]['body'];
                } elseif (isset($decoded['violated-directive']) || isset($decoded['effective-directive'])) {
                    $rep = $decoded;
                }
            }
            if (is_array($rep)) {
                $cleanField = static function (mixed $v, bool $stripQuery = false): string {
                    $s = preg_replace('/[\x00-\x1F\x7F]/', '', (string)$v) ?? '';
                    if ($stripQuery) {
                        $s = strtok($s, '?#') ?: $s;
                    }
                    return mb_substr(trim($s), 0, 255);
                };
                $entry = [
                    'ts'         => gmdate('c'),
                    'ip'         => class_exists('RateLimiter') ? RateLimiter::getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? ''),
                    'doc'        => $cleanField($rep['document-uri'] ?? ($rep['documentURL'] ?? ''), true),
                    'directive'  => $cleanField($rep['effective-directive'] ?? ($rep['effectiveDirective'] ?? ($rep['violated-directive'] ?? '')), false),
                    'blocked'    => $cleanField($rep['blocked-uri'] ?? ($rep['blockedURL'] ?? ''), true),
                    'source'     => $cleanField($rep['source-file'] ?? ($rep['sourceFile'] ?? ''), true),
                    'line'       => (int)($rep['line-number'] ?? ($rep['lineNumber'] ?? 0)),
                    'disposition'=> $cleanField($rep['disposition'] ?? '', false),
                ];
                $logDir = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/writable/logs';
                nhEnsureDir($logDir, 0755);
                $logPath = $logDir . '/csp_violations.log';
                if (is_file($logPath) && (int)filesize($logPath) > 2 * 1024 * 1024) {
                    nhStreamCall(static fn (): bool => rename($logPath, $logDir . '/csp_violations_' . gmdate('Ymd_His') . '.old.log'), $_);
                }
                nhStreamCall(static fn (): int|false => file_put_contents($logPath, json_encode($entry, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX), $_);
            }
        }

        if (!headers_sent()) {
            http_response_code(204);
            header('Cache-Control: no-store');
        }
        if (PHP_SAPI !== 'cli' && (!defined('TESTING') || !TESTING)) {
            exit;
        }
    }

    private function normalizedRequestPath(): string {
        $reqPath = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
        $basePath = trim((string)parse_url(defined('BASE_URL') ? BASE_URL : '', PHP_URL_PATH), '/');
        if ($basePath !== '' && ($reqPath === $basePath || str_starts_with($reqPath, $basePath . '/'))) {
            $reqPath = ltrim(substr($reqPath, strlen($basePath)), '/');
        }
        return $reqPath;
    }

    private function redirectCanonicalAlias(string $canonicalPath): void {
        $query = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
        $target = url($canonicalPath) . ($query !== '' ? '?' . $query : '');
        $this->redirectPermanent($target);
    }

    public function redirectToolPdfCompressor(): void { header('Location: ' . url('/tools/pdf-compress'), true, 301); exit; }
    public function redirectToolImageCompressor(): void { header('Location: ' . url('/tools/image-compress'), true, 301); exit; }
    public function redirectToolAtsChecker(): void { header('Location: ' . url('/tools/resume-checker'), true, 301); exit; }
    public function redirectToolInterviewPractice(): void { header('Location: ' . url('/tools/mock-interview'), true, 301); exit; }
}
