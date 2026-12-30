<?php
require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';

class JobController extends Controller {
    public function index(): void {
        $page = max(1, (int) ($this->input('page') ?? 1));
        $rawSort = $this->input('sort');
        $allJobsMode = ((string)$this->input('all_jobs', '') === '1');
        $filters = [
            'search'         => $this->input('search') ?? $this->input('keyword') ?? $this->input('q'),
            'category_id'    => $this->input('category_id') ?? $this->input('category'),
            'state_id'       => $this->input('state_id') ?? $this->input('state'),
            'district_id'    => $this->input('district_id') ?? $this->input('district'),
            'work_type'      => $this->input('work_type') ?? $this->input('work_mode'),
            'job_type'       => $this->input('job_type') ?? $this->input('employment_type'),
            'salary_min'     => $this->input('salary_min') ?? $this->input('salary'),
            'experience_max' => $this->input('experience_max') ?? $this->input('experience'),
            'education'      => $this->input('education'),
            'sort'           => $rawSort ?: 'latest',
            'is_urgent'      => $this->input('is_urgent'),
            'is_walk_in'     => $this->input('is_walk_in'),
        ];
        if ($allJobsMode) {
            $filters['all_jobs'] = '1';
        }
        // Remove empty values for clean URLs (retaining 'sort' explicitly)
        $filters = array_filter($filters, fn($v) => $v !== null && $v !== '');

        // Personalized experience & location ranking for logged-in jobseekers (never restricts access to any job)
        $seekerContext = null;
        $isPersonalizedFeed = false;
        if (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)) {
            $seekerContext = SeekerPreferenceService::getSeekerContext((int)Session::userId());
            if ($seekerContext && !empty($seekerContext['has_signals']) && !$allJobsMode && ($rawSort === null || $rawSort === '' || $rawSort === 'recommended')) {
                $filters['sort'] = 'recommended';
                $isPersonalizedFeed = true;
            }
        }

        $jobModel = new Job();
        $perPage = function_exists('getItemsPerPage') ? getItemsPerPage() : ITEMS_PER_PAGE;
        $queryFilters = $filters;
        if (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)) {
            $queryFilters['viewer_seeker_id'] = (int)Session::userId();
        }
        if ($filters['sort'] === 'recommended' && $seekerContext) {
            $queryFilters['seeker_context'] = $seekerContext;
        }
        $isDefaultListing = !Session::isLoggedIn() && ($page === 1) && (count($filters) === 1 && $filters['sort'] === 'latest');
        $isCacheablePublicFilter = !Session::isLoggedIn() && ($page <= 5) && empty($queryFilters['search']);
        if ($isDefaultListing) {
            $jobs = Cache::remember('jobs_public_page_1', 180, function() use ($jobModel, $page, $perPage, $queryFilters) {
                return $jobModel->getActiveJobs($page, $perPage, $queryFilters);
            }, ['jobs']);
        } elseif ($isCacheablePublicFilter) {
            $filterCacheKey = 'jobs_public_f_' . md5((string)json_encode([$page, $perPage, $queryFilters]));
            $jobs = Cache::remember($filterCacheKey, 120, function() use ($jobModel, $page, $perPage, $queryFilters) {
                return $jobModel->getActiveJobs($page, $perPage, $queryFilters);
            }, ['jobs']);
        } else {
            $jobs = $jobModel->getActiveJobs($page, $perPage, $queryFilters);
        }
        $categories = (new Category())->getActive();
        
        // Load states for the location filter dropdown (cached 1 hour)
        $states = Cache::remember('all_states_dropdown', 3600, static function(): array {
            return LocationService::getStates();
        });
        $districts = [];
        if (!empty($filters['state_id'])) {
            $stateId = (int)$filters['state_id'];
            $districts = Cache::remember("districts_state_{$stateId}", 3600, static function() use ($stateId): array {
                return LocationService::getDistricts($stateId);
            });
        }
        
        $activeAds = Cache::remember('active_ads_list', 120, static function(): array {
            return AdMarketplaceService::getActiveHouseAds();
        });

        // Pre-fetch applied and saved job IDs for logged-in seekers in 2 bulk queries (eliminates N+1 in view)
        $appliedJobIds = [];
        $savedJobIds = [];
        if (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)) {
            $userId = (int)Session::userId();
            $jobList = $jobs['data'] ?? ($jobs['jobs'] ?? []);
            if (!empty($jobList)) {
                $jobIds = array_column($jobList, 'id');
                if (!empty($jobIds)) {
                    $appliedJobIds = (new Application())->getAppliedJobIdsForSeeker($userId, $jobIds);
                    $savedJobIds = (new SavedJob())->getSavedJobIdsForSeeker($userId, $jobIds);
                }
            }
        }
        
        $topPinnedAds = [];
        $sidebarMarketplaceAds = [];
        if (class_exists('AdMarketplaceService') || file_exists(dirname(__DIR__) . '/Services/AdMarketplaceService.php')) {
            require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';
            $topPinnedAds = Cache::remember('active_ads_search_top_3', 60, function () {
                return AdMarketplaceService::getActivePromotionsForPlacement('search_top_pin', 3);
            });
            $sidebarMarketplaceAds = Cache::remember('active_ads_sidebar_5', 60, function () {
                return AdMarketplaceService::getActivePromotionsForPlacement('sidebar_banner', 5);
            });
            AdMarketplaceService::recordImpressionsDeferred(
                array_merge($topPinnedAds, $sidebarMarketplaceAds),
                RateLimiter::getClientIp(),
                $_SERVER['HTTP_USER_AGENT'] ?? null
            );
        }

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $jobsReqPath = rtrim((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/jobs', PHP_URL_PATH) ?: '/jobs'), '/');
        $isJobsSearchAlias = ($jobsReqPath === '/jobs/search');
        $viewPayload = [
            'pageTitle'              => 'Browse Jobs | ' . $siteName,
            'metaDescription'        => 'Explore active job vacancies, employment opportunities, and careers across top companies. Filter by role, location, salary, and experience on ' . $siteName . '.',
            'metaKeywords'           => 'find jobs, search job vacancies, latest jobs in India, software developer jobs, remote IT jobs, corporate careers, walk-in interviews',
            'extraCss'               => ['jobs-search.css', 'jobs-cards.css'],
            'jobs'                   => $jobs,
            'filters'                => $filters,
            'categories'             => $categories,
            'states'                 => $states,
            'districts'              => $districts,
            'activeAds'              => $activeAds,
            'topPinnedAds'           => $topPinnedAds,
            'sidebarMarketplaceAds'  => $sidebarMarketplaceAds,
            'appliedJobIds'          => $appliedJobIds,
            'savedJobIds'            => $savedJobIds,
            'seekerContext'          => $seekerContext,
            'isPersonalizedFeed'     => $isPersonalizedFeed,
            'allJobsMode'            => $allJobsMode,
        ];
        if ($isJobsSearchAlias) {
            $viewPayload['canonicalUrl'] = url('/jobs');
            $viewPayload['metaRobots'] = 'noindex, follow';
        }
        $this->view('jobs.search', $viewPayload);
    }
    
    public function search(): void { $this->index(); }
    
    public function showById(string $id): void {
        $this->show($id);
    }

    public function show(string $slug): void {
        $jobModel = new Job();
        $cacheKey = 'job_detail_slug_' . md5($slug);
        $job = Cache::remember($cacheKey, 600, function() use ($jobModel, $slug) {
            return $jobModel->getJobBySlug($slug);
        }, ['jobs']);

        if (!$job) {
            Cache::forget($cacheKey);
            $job = $jobModel->getJobBySlug($slug, true);
        }

        if (!$job) { 
            http_response_code(404); 
            header('X-Robots-Tag: noindex, follow');
            $this->view('errors.404', ['pageTitle' => 'Job Not Found']); 
            return; 
        }
        
        // Safety & Moderation: Draft, pending_review, rejected, suspended recruiter or rejected company KYC jobs
        // can only be viewed by an admin or owning recruiter
        $jobStatus = strtolower((string)($job['status'] ?? 'active'));
        $isRecruiterActive = empty($job['recruiter_status']) || $job['recruiter_status'] === 'active';
        $isCompanyValid = (empty($job['company_document_status']) || $job['company_document_status'] !== 'rejected')
            && empty($job['company_deleted_at'])
            && (!isset($job['company_is_active']) || (int)$job['company_is_active'] === 1);
        $isModerationHidden = in_array($jobStatus, ['draft', 'pending_review', 'rejected'], true);
        $canViewRestricted = Session::isLoggedIn() && (
            Session::isRole(ROLE_ADMIN)
            || ((int)Session::userId() === (int)$job['recruiter_id'] && $isRecruiterActive)
        );

        if (($isModerationHidden || !$isRecruiterActive || !$isCompanyValid) && !$canViewRestricted) {
            http_response_code(404);
            header('X-Robots-Tag: noindex, follow');
            $this->view('errors.404', ['pageTitle' => 'Job Not Found']);
            return;
        }

        // Removed / soft-deleted listings: return HTTP 410 Gone with explanation & similar active roles
        if ($jobStatus === 'removed' || !empty($job['deleted_at'])) {
            $catId = (int)($job['category_id'] ?? 0);
            $similarJobs = $catId > 0 ? $jobModel->getRelated((int)$job['id'], $catId, 4) : [];
            if (empty($similarJobs)) {
                $similarJobs = array_values(array_filter(
                    $jobModel->getLatest(6),
                    static fn(array $r): bool => (int)$r['id'] !== (int)$job['id']
                ));
                $similarJobs = array_slice($similarJobs, 0, 4);
            }
            http_response_code(410);
            header('X-Robots-Tag: noindex, follow');
            $this->view('jobs.unavailable', [
                'pageTitle'   => 'Job No Longer Available',
                'metaRobots'  => 'noindex, follow',
                'extraCss'    => ['job-details.css', 'jobs-cards.css'],
                'jobTitle'    => (string)($job['title'] ?? ''),
                'categoryId'  => $catId,
                'similarJobs' => $similarJobs,
            ]);
            return;
        }

        // Canonical 301 redirect from legacy /job/{slug}, numeric /jobs/id/{id}, or numeric /jobs/{id} to /jobs/{slug} (BUG-A03-01)
        $reqPath = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
        if (!empty($job['slug']) && (
            str_starts_with($reqPath, 'job/')
            || str_starts_with($reqPath, 'jobs/id/')
            || preg_match('#^jobs/\d+$#', $reqPath) === 1
        )) {
            $targetUrl = url('/jobs/' . $job['slug']);
            if (!headers_sent()) {
                header('Location: ' . $targetUrl, true, 301);
            }
            exit;
        }

        $isPaused = ($jobStatus === 'paused');
        $isExpired = ($jobStatus === 'expired') || (!$isPaused && !empty($job['deadline']) && $job['deadline'] < date('Y-m-d'));
        $isClosed = !$isPaused && !$isExpired && ($jobStatus !== 'active');
        $isUnavailableForApply = ($isPaused || $isExpired || $isClosed);
        
        // Deduplicate view count per active session; anonymous cached visits avoid session writes
        if (Session::isActive()) {
            $viewedKey = 'viewed_jobs';
            $viewedJobs = Session::get($viewedKey, []);
            if (!in_array($job['id'], $viewedJobs)) {
                $jobModel->incrementViews($job['id']);
                $viewedJobs[] = $job['id'];
                Session::set($viewedKey, $viewedJobs);
            }
        } else {
            $jobModel->incrementViews($job['id']);
        }
        $hasApplied = false; 
        $isSaved = false;
        $seekerProfile = null;
        $seekerUser = null;
        $seekerSkills = [];
        if (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)) {
            $hasApplied = (new Application())->hasApplied($job['id'], Session::userId());
            $isSaved = (new SavedJob())->isSaved(Session::userId(), $job['id']);
            $seekerProfile = (new Profile())->getByUserId(Session::userId());
            $seekerUser = (new User())->find(Session::userId());
            if ($seekerProfile) {
                $skillsRaw = (new Profile())->getSkills($seekerProfile['id']);
                if (!empty($skillsRaw)) {
                    $seekerSkills = array_column($skillsRaw, 'skill_name');
                }
            }
        }
        
        $relatedCacheKey = 'job_related_' . (int)$job['id'];
        $relatedJobs = Cache::remember($relatedCacheKey, 600, function() use ($jobModel, $job) {
            $rel = $jobModel->getRelated((int)$job['id'], (int)($job['category_id'] ?? 0), 4);
            if (empty($rel)) {
                $rel = array_values(array_filter(
                    $jobModel->getLatest(6),
                    static fn(array $r): bool => (int)$r['id'] !== (int)$job['id']
                ));
                $rel = array_slice($rel, 0, 4);
            }
            return $rel;
        }, ['jobs']);

        // Fetch Screening Questions (for Modal Application Flow)
        $qCacheKey = 'job_screening_' . (int)$job['id'];
        $screeningQuestions = Cache::remember($qCacheKey, 600, static function() use ($jobModel, $job): array {
            return $jobModel->getScreeningQuestions((int)$job['id']);
        }, ['jobs']);

        $sidebarAds = [];
        if (class_exists('AdMarketplaceService') || file_exists(dirname(__DIR__) . '/Services/AdMarketplaceService.php')) {
            require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';
            $sidebarAds = Cache::remember('jobs_detail_sidebar_ads', 300, function() {
                return AdMarketplaceService::getActivePromotionsForPlacement('sidebar_banner', 3);
            }, ['ads']);
            AdMarketplaceService::recordImpressionsDeferred(
                $sidebarAds,
                RateLimiter::getClientIp(),
                $_SERVER['HTTP_USER_AGENT'] ?? null
            );
        }

        $jobKws = array_filter([
            $job['title'] ?? null,
            $job['company_name'] ?? null,
            !empty($job['title']) ? ($job['title'] . ' jobs') : null,
            $job['category_name'] ?? null,
            $job['city'] ?? ($job['location_text'] ?? null),
            $job['state_name'] ?? null,
            $job['work_type'] ?? null,
            $job['job_type'] ?? null,
            'jobs in India',
            'apply online',
            'hiring vacancy'
        ]);
        $jobMetaKeywords = implode(', ', array_unique($jobKws));

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $jobMetaDesc = cleanSnippet($job['description'] ?? '', 160);
        if (mb_strlen($jobMetaDesc) < 60) {
            $locMeta = trim((string)($job['city'] ?? ($job['location_text'] ?? '')));
            $compMeta = trim((string)($job['client_company_name'] ?: ($job['company_name'] ?? $siteName)));
            $prefixMeta = trim($job['title'] . ' at ' . $compMeta . ($locMeta !== '' ? ' in ' . $locMeta : ''));
            $jobMetaDesc = cleanSnippet($prefixMeta . ($jobMetaDesc !== '' ? ' — ' . $jobMetaDesc : ' — Apply now on ' . $siteName . '.'), 160);
        }

        $this->view('jobs.details', [
            'pageTitle' => $job['title'],
            'extraCss' => ['job-details.css', 'jobs-cards.css'], 
            'canonicalUrl' => url('/jobs/' . (!empty($job['slug']) ? $job['slug'] : $job['id'])),
            'job' => $job, 
            'isPaused' => $isPaused,
            'isExpired' => $isExpired,
            'isClosed' => $isClosed,
            'metaRobots' => $isUnavailableForApply ? 'noindex, follow' : null,
            'hasApplied' => $hasApplied,
            'isSaved' => $isSaved, 
            'relatedJobs' => $relatedJobs,
            'screeningQuestions' => $screeningQuestions,
            'metaDescription' => $jobMetaDesc,
            'metaKeywords' => $jobMetaKeywords,
            'seekerProfile' => $seekerProfile,
            'seekerUser' => $seekerUser,
            'seekerSkills' => $seekerSkills,
            'sidebarAds' => $sidebarAds,
            'extraJs' => ['modules/job-details.js'],
            'disableLazyloadJs' => true,
            'disableModernSelect' => true,
        ]);
    }
    
    public function apiSearch(): void {
        if (!RateLimiter::check('api_search', 60, 60)) {
            $this->json(['error' => 'Too many search requests. Please wait a moment.'], 429);
            return;
        }

        $page = max(1, (int)$this->input('page', '1'));
        $filters = [
            'search'         => $this->input('q') ?? $this->input('search') ?? $this->input('keyword'),
            'category_id'    => $this->input('category') ?? $this->input('category_id'),
            'state_id'       => $this->input('state_id') ?? $this->input('state'),
            'district_id'    => $this->input('district_id') ?? $this->input('district'),
            'work_type'      => $this->input('work_type') ?? $this->input('work_mode'),
            'job_type'       => $this->input('job_type') ?? $this->input('employment_type'),
            'salary_min'     => $this->input('salary_min') ?? $this->input('salary'),
            'experience_max' => $this->input('experience_max') ?? $this->input('experience'),
            'education'      => $this->input('education'),
            'sort'           => $this->input('sort', 'latest'),
        ];
        $filters = array_filter($filters, fn($v) => $v !== null && $v !== '');
        $filters['sort'] = $filters['sort'] ?? 'latest';

        $compact = ($this->input('compact') === '1' || $this->input('card') === '1' || $this->input('full') !== '1');
        $viewerSeekerId = (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)) ? (int)Session::userId() : 0;
        if ($viewerSeekerId > 0) {
            $filters['viewer_seeker_id'] = $viewerSeekerId;
        }

        $buildPayload = static function () use ($page, $filters, $compact): array {
            $data = (new Job())->getActiveJobs($page, 10, $filters);
            if (!empty($data['jobs'])) {
                $prunedJobs = [];
                foreach ($data['jobs'] as $job) {
                    $item = [
                        'id' => (int)$job['id'],
                        'title' => $job['title'],
                        'slug' => $job['slug'],
                        'company_name' => $job['company_name'] ?? '',
                        'company_logo' => $job['company_logo'] ?? '',
                        'company_verified' => (bool)($job['company_verified'] ?? false),
                        'work_type' => $job['work_type'] ?? '',
                        'job_type' => $job['job_type'] ?? '',
                        'salary_min' => $job['salary_min'],
                        'salary_max' => $job['salary_max'],
                        'location_text' => $job['location_text'] ?? ($job['state'] ?? ($job['city'] ?? '')),
                        'is_featured' => (bool)($job['is_featured'] ?? false),
                        'is_urgent' => (bool)($job['is_urgent'] ?? false),
                        'category_name' => $job['category_name'] ?? '',
                        'city' => $job['city'] ?? '',
                        'state' => $job['state'] ?? '',
                        'created_at' => $job['created_at']
                    ];
                    if (!$compact) {
                        $item['description'] = $job['description'] ?? '';
                        $item['skills'] = $job['skills'] ?? '';
                    }
                    $prunedJobs[] = $item;
                }
                $data['jobs'] = $prunedJobs;
                if ($compact && array_key_exists('data', $data)) {
                    $data['data'] = $prunedJobs;
                }
            }
            return $data;
        };

        if ($viewerSeekerId > 0) {
            $response = $buildPayload();
            $cacheHeader = 'private, no-store';
        } else {
            $cacheKey = 'api_search_' . md5(json_encode($filters) . "_{$page}_{$compact}");
            $response = Cache::remember($cacheKey, 30, $buildPayload);
            $cacheHeader = 'public, max-age=60, stale-while-revalidate=120';
        }

        $this->json($response, 200, [
            'Cache-Control' => $cacheHeader
        ]);
    }
    
    public function apiCategories(): void {
        $pruned = class_exists('Cache') ? \Cache::remember('api:categories:all', 600, function() {
            $categories = (new Category())->getActive();
            $pruned = [];
            foreach ($categories as $cat) {
                $pruned[] = [
                    'id' => (int)$cat['id'],
                    'name' => $cat['name'],
                    'slug' => $cat['slug'] ?? slugify($cat['name']),
                    'icon' => $cat['icon'] ?? 'fas fa-briefcase',
                    'job_count' => (int)($cat['job_count'] ?? 0)
                ];
            }
            return $pruned;
        }, ['categories', 'jobs']) : null;

        if ($pruned === null) {
            $categories = (new Category())->getActive();
            $pruned = [];
            foreach ($categories as $cat) {
                $pruned[] = [
                    'id' => (int)$cat['id'],
                    'name' => $cat['name'],
                    'slug' => $cat['slug'] ?? slugify($cat['name']),
                    'icon' => $cat['icon'] ?? 'fas fa-briefcase',
                    'job_count' => (int)($cat['job_count'] ?? 0)
                ];
            }
        }

        $this->json($pruned, 200, [
            'Cache-Control' => 'public, max-age=600, stale-while-revalidate=1200'
        ]);
    }

    public function reportJob(?string $id = null): void {
        if (!Session::isLoggedIn()) {
            $this->json(['error' => 'Authentication required to report jobs.'], 401);
            return;
        }

        if (!$this->validateCsrf()) {
            return;
        }

        // Enforce bot traps & CAPTCHA on job reports
        $botCheck = CaptchaService::checkBotTraps('job_report', 2);
        if (!$botCheck['success']) {
            $this->json(['success' => false, 'error' => $botCheck['error']], 400);
            return;
        }
        $verifyResult = CaptchaService::verify(CaptchaService::extractTokenFromRequest());
        if (!$verifyResult['success']) {
            $this->json(['success' => false, 'error' => $verifyResult['error'] ?? 'Security verification failed. Please complete the CAPTCHA.'], 400);
            return;
        }

        if (!RateLimiter::check('report_job_' . Session::userId(), 3, 60)) {
            $this->json(['error' => 'Too many reports submitted. Please wait a moment.'], 429);
            return;
        }

        $jobId = (int)($this->input('job_id') ?: $id);
        $reason = trim($this->input('reason', ''));
        $details = trim($this->input('details', ''));

        if (empty($reason)) {
            $this->json(['error' => 'Please select a reason for reporting.'], 400);
            return;
        }

        $jobModel = new Job();
        $job = $jobModel->findById($jobId);
        if (!$job) {
            $this->json(['error' => 'Job not found.'], 404);
            return;
        }

        $proofFile = $this->file('proof_file');
        $proofUrl = '';
        if ($proofFile && $proofFile['error'] === UPLOAD_ERR_OK) {
            $allowedMimes = ['image/png', 'image/jpeg', 'image/jpg', 'image/gif', 'application/pdf'];
            $maxSizeBytes = function_exists('getMaxDocBytes') ? getMaxDocBytes() : (5 * 1024 * 1024);
            $result = uploadFile($proofFile, 'reports/proofs', $allowedMimes, $maxSizeBytes);
            if ($result['success']) {
                $proofUrl = url($result['path']);
            } else {
                $this->json(['error' => 'Proof file upload failed: ' . $result['error']], 400);
                return;
            }
        }

        $user = (new User())->find((int)Session::userId());
        
        $name = $user ? (string)($user['full_name'] ?? 'Job Seeker') : 'Job Seeker';
        $email = $user ? (string)($user['email'] ?? '') : '';
        $phone = $user ? (string)($user['mobile'] ?? '') : '';
        
        $companyName = 'Suspicious Company';
        if (!empty($job['company_id'])) {
            $comp = (new Company())->find((int)$job['company_id']);
            if ($comp && !empty($comp['name'])) {
                $companyName = (string)$comp['name'];
            }
        }
        
        $subject = "[Job Fraud Report] ID: {$jobId} - " . $job['title'];
        $message = "Reason: {$reason}\n\nAdditional Details:\n{$details}";
        if (!empty($proofUrl)) {
            $message .= "\n\nProof Attachment: {$proofUrl}";
        }
        $message .= "\n\nJob Title: {$job['title']}\nCompany: {$companyName}\nLink: " . url('/jobs/' . $job['slug']);
        
        FraudReportService::createFraudSupportTicket(
            $name,
            $email,
            $phone,
            $subject,
            $message,
            (string)($_SERVER['REMOTE_ADDR'] ?? '')
        );

        // Also record in the dedicated fraud_reports table for Admin Fraud Center investigation
        $catMap = [
            'fake' => 'fake_job',
            'fake_job' => 'fake_job',
            'money' => 'money_demand',
            'money_demand' => 'money_demand',
            'fee' => 'money_demand',
            'scam' => 'money_demand',
            'harassment' => 'harassment',
            'spam' => 'spam',
            'impersonation' => 'impersonation',
        ];
        $category = 'other';
        $reasonLower = strtolower($reason);
        foreach ($catMap as $key => $cat) {
            if (strpos($reasonLower, $key) !== false) {
                $category = $cat;
                break;
            }
        }

        $reportResult = FraudReportService::fileReport([
            'reporter_id'         => Session::userId(),
            'target_type'         => 'job',
            'target_id'           => $jobId,
            'reported_user_id'    => !empty($job['recruiter_id']) ? (int)$job['recruiter_id'] : null,
            'reported_company_id' => !empty($job['company_id']) ? (int)$job['company_id'] : null,
            'reported_job_id'     => $jobId,
            'category'            => $category,
            'description'         => "Reason: {$reason}\n\nDetails: {$details}",
            'evidence_path'       => $proofUrl ?: null,
        ]);

        $ref = $reportResult['reference'] ?? 'FR-' . $jobId;
        $this->json([
            'success'   => true,
            'reference' => $ref,
            'message'   => "Thank you for reporting. Your tracking reference is {$ref}. Our moderation team has been alerted."
        ]);
    }


    /**
     * Detect automated bot, crawler, prefetch, or subresource agents
     */
    private function isBotUserAgent(bool $blockSubresourceDest = false): bool {
        return AdMarketplaceService::isAutomatedRequest($_SERVER['HTTP_USER_AGENT'] ?? null, $blockSubresourceDest);
    }

    /**
     * Validate that CSRF-exempt POST ad tracking beacons originate from the same site.
     */
    private function validateAdBeaconOrigin(): bool {
        $secFetchSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
        if ($secFetchSite === 'cross-site') {
            $this->json(['success' => false, 'error' => 'Cross-site ad tracking rejected.'], 403);
            return false;
        }

        $allowedHosts = [];
        if (!empty($_SERVER['HTTP_HOST'])) {
            $serverHost = strtolower((string)parse_url('http://' . $_SERVER['HTTP_HOST'], PHP_URL_HOST));
            if ($serverHost !== '') {
                $allowedHosts[] = $serverHost;
            }
        }
        $appBase = defined('APP_URL') ? APP_URL : (defined('BASE_URL') ? BASE_URL : '');
        if ($appBase !== '') {
            $appHost = strtolower((string)parse_url($appBase, PHP_URL_HOST));
            if ($appHost !== '') {
                $allowedHosts[] = $appHost;
            }
        }
        $allowedHosts = array_values(array_unique($allowedHosts));

        $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
        if ($origin !== '') {
            if (strtolower($origin) === 'null') {
                $this->json(['success' => false, 'error' => 'Invalid origin for ad tracking.'], 403);
                return false;
            }
            $originHost = strtolower((string)parse_url($origin, PHP_URL_HOST));
            if ($originHost === '' || (!empty($allowedHosts) && !in_array($originHost, $allowedHosts, true))) {
                $this->json(['success' => false, 'error' => 'Cross-origin ad tracking rejected.'], 403);
                return false;
            }
            return true;
        }

        $referer = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        if ($referer !== '' && preg_match('#^https?://#i', $referer)) {
            $refHost = strtolower((string)parse_url($referer, PHP_URL_HOST));
            if ($refHost === '' || (!empty($allowedHosts) && !in_array($refHost, $allowedHosts, true))) {
                $this->json(['success' => false, 'error' => 'Cross-origin referer rejected for ad tracking.'], 403);
                return false;
            }
        }

        return true;
    }

    /**
     * Check visitor deduplication window (300s) across IP and optional logged-in user session.
     */
    private function claimHouseAdActionWindow(string $action, int $adId, string $ip): bool {
        if (!RateLimiter::check("ad_house_{$action}_dedup_{$adId}_{$ip}", 1, 300)) {
            return false;
        }
        if (class_exists('Session') && Session::isLoggedIn() && Session::userId()) {
            if (!RateLimiter::check("ad_house_{$action}_u_{$adId}_" . (int)Session::userId(), 1, 300)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Track Ad Impression with origin verification, bot defense, deduplication, and marketplace support
     */
    public function trackAdImpression(string $id): void {
        if (!ctype_digit((string)$id) || (int)$id <= 0) {
            $this->json(['error' => 'Invalid advertisement identifier.'], 400);
            return;
        }

        if (!$this->validateAdBeaconOrigin()) {
            return;
        }

        if (!$this->validateCsrf()) {
            return;
        }

        $adId = (int)$id;

        // Discard bot / prefetch impressions silently without incrementing counts
        if ($this->isBotUserAgent(false)) {
            $this->json(['success' => false, 'message' => 'Automated agent detected.'], 200);
            return;
        }

        $type = trim((string)$this->input('type', ''));
        $ip = RateLimiter::getClientIp();
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;

        if ($type === 'marketplace') {
            $recorded = AdMarketplaceService::recordImpression($adId, $ip, $ua);
            $this->json(['success' => $recorded]);
            return;
        }

        if (!RateLimiter::check('ad_imp_post_global_' . $ip, 40, 60) || !RateLimiter::check('ad_imp_' . $adId . '_' . $ip, 15, 60)) {
            $this->json(['error' => 'Rate limit exceeded.'], 429);
            return;
        }

        $ad = AdMarketplaceService::findHouseAdById($adId);

        if ($ad) {
            if (!$ad['is_active']) {
                $this->json(['error' => 'Advertisement is inactive.'], 400);
                return;
            }

            if (!$this->claimHouseAdActionWindow('imp', $adId, $ip)) {
                $this->json(['success' => false, 'duplicate' => true]);
                return;
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            AdMarketplaceService::incrementHouseAdImpression($adId);
            $this->json(['success' => true]);
            return;
        }

        // If not found in standard ads, check if marketplace booking exists with this ID
        $booking = AdMarketplaceService::getBookingById($adId);
        if ($booking && $booking['status'] === 'active' && empty($booking['is_paused'])) {
            $recorded = AdMarketplaceService::recordImpression($adId, $ip, $ua);
            $this->json(['success' => $recorded]);
            return;
        }

        $this->json(['error' => 'Advertisement not found.'], 404);
        return;
    }

    /**
     * Track Ad Click with origin verification, fraud deduplication, and bot defense
     */
    public function trackAdClick(string $id): void {
        if (!ctype_digit((string)$id) || (int)$id <= 0) {
            $this->json(['error' => 'Invalid advertisement identifier.'], 400);
            return;
        }

        if (!$this->validateAdBeaconOrigin()) {
            return;
        }

        if (!$this->validateCsrf()) {
            return;
        }

        $adId = (int)$id;

        // Discard bot / prefetch / subresource clicks silently without inflating counts
        if ($this->isBotUserAgent(true)) {
            $this->json(['success' => false, 'message' => 'Automated agent detected.'], 200);
            return;
        }

        $ip = RateLimiter::getClientIp();
        if (!RateLimiter::check('ad_click_post_global_' . $ip, 10, 60) || !RateLimiter::check('ad_click_' . $adId . '_' . $ip, 5, 60)) {
            error_log("[AdFraudGuard] Click POST burst rate limit hit for IP={$ip} ad={$adId}");
            $this->json(['error' => 'Rate limit exceeded.'], 429);
            return;
        }

        $type = trim((string)$this->input('type', ''));
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;
        if ($type === 'marketplace') {
            $recorded = AdMarketplaceService::recordClick($adId, $ip, $ua);
            $this->json(['success' => $recorded]);
            return;
        }

        $ad = AdMarketplaceService::findHouseAdById($adId);

        if (!$ad) {
            $booking = AdMarketplaceService::getBookingById($adId);
            if ($booking && $booking['status'] === 'active' && empty($booking['is_paused'])) {
                $recorded = AdMarketplaceService::recordClick($adId, $ip, $ua);
                $this->json(['success' => $recorded]);
                return;
            }
            $this->json(['error' => 'Advertisement not found.'], 404);
            return;
        }

        if (!$ad['is_active']) {
            $this->json(['error' => 'Advertisement is inactive.'], 400);
            return;
        }

        if (!$this->claimHouseAdActionWindow('clk', $adId, $ip)) {
            $this->json(['success' => false, 'duplicate' => true, 'link_url' => $ad['link_url']]);
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        AdMarketplaceService::incrementHouseAdClick($adId);
        $this->json(['success' => true, 'link_url' => $ad['link_url']]);
    }

    /**
     * Public Ad Click Redirect endpoint (Supports both house banners and marketplace promotions)
     */
    public function redirectAdClick(string $id): void {
        if (!ctype_digit((string)$id) || (int)$id <= 0) {
            $this->redirect(url('/'));
            return;
        }

        // Reject subresource traps like <img src="/ads/click/1">
        if (!empty($_SERVER['HTTP_SEC_FETCH_DEST'])) {
            $dest = strtolower(trim((string)$_SERVER['HTTP_SEC_FETCH_DEST']));
            if (in_array($dest, ['image', 'style', 'script', 'font', 'audio', 'video', 'track', 'manifest', 'object', 'embed'], true)) {
                http_response_code(403);
                echo 'Forbidden';
                return;
            }
        }

        $ip = RateLimiter::getClientIp();
        if (!RateLimiter::check('ad_click_redir_global_' . $ip, 30, 60)) {
            http_response_code(429);
            echo 'Too many requests.';
            return;
        }

        $adId = (int)$id;
        $type = trim((string)$this->input('type', ''));

        // Check marketplace booking first if requested or if not a house banner
        if ($type === 'marketplace') {
            $this->handleMarketplaceClick($adId);
            return;
        }

        $ad = AdMarketplaceService::findHouseAdById($adId);

        if (!$ad) {
            // Fallback: check if it's an ad_booking
            $this->handleMarketplaceClick($adId);
            return;
        }

        if (!$ad['is_active']) {
            $this->redirect(url('/'));
            return;
        }

        if (!$this->isBotUserAgent(true)) {
            if (RateLimiter::check('ad_clk_global_' . $ip, 10, 60) && $this->claimHouseAdActionWindow('clk', $adId, $ip)) {
                AdMarketplaceService::incrementHouseAdClick($adId);
            }
        }

        $target = $ad['link_url'] ?: '/jobs';
        $lower = strtolower($target);
        if (str_starts_with($lower, 'javascript:') || str_starts_with($lower, 'data:') || str_starts_with($lower, 'vbscript:')) {
            $this->redirect(url('/jobs'));
            return;
        }

        $this->redirectExternal($target);
    }

    private function handleMarketplaceClick(int $bookingId): void {
        $booking = AdMarketplaceService::getBookingById($bookingId);
        if (!$booking || $booking['status'] !== 'active' || !empty($booking['is_paused'])) {
            $this->redirect(url('/jobs'));
            return;
        }

        $ip = RateLimiter::getClientIp();
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;
        AdMarketplaceService::recordClick($bookingId, $ip, $ua);

        // 1. External or custom destination URL
        if (!empty($booking['destination_url'])) {
            $dest = trim($booking['destination_url']);
            $parsed = parse_url($dest);
            if ($parsed && isset($parsed['scheme']) && in_array(strtolower($parsed['scheme']), ['http', 'https'], true)) {
                $this->redirectExternal($dest);
                return;
            }
        }

        // 2. Company spotlight
        if ($booking['promoted_type'] === 'company_spotlight' && !empty($booking['company_slug'])) {
            $this->redirect(url('/companies/' . $booking['company_slug']));
            return;
        }

        // 3. Candidate boost profile
        if ($booking['promoted_type'] === 'candidate_profile') {
            $this->redirect(url('/recruiter/candidate/' . $booking['promoted_id']));
            return;
        }

        // 4. Sponsored job (Direct to exact job details)
        if ($booking['promoted_type'] === 'job') {
            if (!empty($booking['job_slug'])) {
                $this->redirect(url('/jobs/' . $booking['job_slug']));
                return;
            }
            if (!empty($booking['promoted_id'])) {
                $jobRow = (new Job())->find((int)$booking['promoted_id']);
                if ($jobRow) {
                    $this->redirect(url('/jobs/' . ($jobRow['slug'] ?: $jobRow['id'])));
                    return;
                }
            }
        }

        $this->redirect(url('/jobs'));
    }

    /**
     * API for job title, skill & company autocomplete suggestions
     * GET /api/jobs/suggestions?q=...
     */
    public function suggestions(): void {
        $q = trim((string)($this->input('q') ?? $this->input('search') ?? ''));
        if (strlen($q) < 1) {
            $this->json(['titles' => [], 'companies' => []]);
            return;
        }

        $viewerSeekerId = (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)) ? (int)Session::userId() : 0;
        if ($viewerSeekerId > 0) {
            // A05-BUG-08: Do not serve public cached suggestions containing blocked companies to logged-in seekers
            $data = (new Job())->getAutocompleteSuggestions($q, $viewerSeekerId);
            $this->json($data, 200, [
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0'
            ]);
            return;
        }

        $cacheKey = 'api:jobs:suggestions:' . md5(mb_strtolower($q));
        $data = class_exists('Cache') ? \Cache::remember($cacheKey, 300, static function() use ($q): array {
            return (new Job())->getAutocompleteSuggestions($q);
        }, ['jobs']) : null;

        if ($data === null) {
            $data = ['titles' => [], 'companies' => []];
        }

        $this->json($data, 200, [
            'Cache-Control' => 'public, max-age=300, stale-while-revalidate=600'
        ]);
    }
}

