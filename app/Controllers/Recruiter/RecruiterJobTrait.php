<?php
/**
 * NexHire - Recruiter Job Management Trait
 * Handles job listing, creation, editing, update, toggle and deletion.
 */
require_once dirname(__DIR__) . '/Shared/SharedJobActionsTrait.php';

trait RecruiterJobTrait {
    use SharedJobActionsTrait;

    protected function prepareCreateJobFormContext(): ?array {
        $this->requireRole(ROLE_RECRUITER);
        if (!Session::isLoggedIn()) return null;
        if (class_exists('TeamAccessService') && !TeamAccessService::hasPermission((int)Session::userId(), 'manage_jobs')) {
            $this->flash('error', 'Your team role does not have permission to post or edit jobs.');
            $this->redirect(url('/recruiter/jobs'));
            return null;
        }

        $quota = $this->enforceJobPostingQuota();
        if ($quota === null) {
            return null;
        }

        $categories = (new Category())->getActive();
        $company = (new Company())->getByRecruiterId(Session::userId());
        if ($this->isCompanySuspendedOrInactive($company)) {
            $this->flash('error', 'Your company profile is currently deactivated or suspended. Please contact support to post jobs.');
            $this->redirect(url('/recruiter/dashboard'));
            return null;
        }
        $userMobile = Session::get('user_mobile') ?: ((new User())->find(Session::userId())['mobile'] ?? '');
        return [
            'view'   => 'recruiter.post-job',
            'layout' => 'dashboard',
            'data'   => [
                'pageTitle'  => 'Post a Job',
                'categories' => $categories,
                'company'    => $company,
                'userMobile' => $userMobile,
                'kycStatus'  => $this->getKycStatus(),
            ],
        ];
    }

    protected function authorizeJobDeletion(int $jobId, Job $jobModel): ?array {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return null;
        if (!Session::isLoggedIn()) return null;

        $job = $jobModel->findById($jobId);
        if (!$job || !TeamAccessService::canAccessCompanyResource((int)Session::userId(), (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_jobs')) {
            $this->flash('error', 'Job not found or access denied.');
            $this->redirect(url('/recruiter/jobs'));
            return null;
        }

        return [
            'job'           => $job,
            'support_ajax'  => false,
            'redirect'      => '/recruiter/jobs',
            'msg_with_apps' => 'Job removed and archived. Existing candidate applications remain intact.',
            'msg_empty'     => 'Job deleted successfully.',
            'cascade'       => [
                'invalidate_match'    => true,
                'seo_target_full_job' => true,
            ],
        ];
    }

    public function manageJobs(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!Session::isLoggedIn()) return;
        $userId = (int)Session::userId();
        $page = max(1, min(1000000, (int) ($this->input('page') ?? 1)));
        $jobs = (new Job())->getByRecruiter($userId, $page);
        $this->view('recruiter.manage-jobs', [
            'pageTitle' => 'Manage Jobs',
            'jobs'      => $jobs,
            'quota'     => $this->getSubscriptionQuota($userId),
            'kycStatus' => $this->getKycStatus(),
        ], 'dashboard');
    }

    private function buildControllerJobPayload(array $locData, string $workType, string $jobType, ?string $clientCompanyName): array {
        return JobMutationService::buildJobWritePayload(
            fn(string $k, $d = null, bool $raw = false) => $this->input($k, $d, $raw),
            fn($v, $min = null) => $this->sanitizeSalary($v, $min),
            fn($v, $min = null) => $this->sanitizeExp($v, $min),
            fn(string $u) => $this->sanitizeUrl($u),
            $locData,
            $workType,
            $jobType,
            $clientCompanyName
        );
    }

    /**
     * Authorize recruiter company access to an owned job for management/editing actions.
     *
     * @return array{model: Job, job: array<string, mixed>}|null
     */
    private function authorizeManagedJobAccess(int $jobId, bool $requireCsrf = true, string $notFoundMsg = 'Job not found or access denied.'): ?array {
        $this->requireRole(ROLE_RECRUITER);
        if ($requireCsrf && !$this->validateCsrf()) return null;
        if (!Session::isLoggedIn()) return null;

        $jobModel = new Job();
        $job = $jobModel->findById($jobId);
        if (!$job || !TeamAccessService::canAccessCompanyResource((int)Session::userId(), (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_jobs')) {
            $this->flash('error', $notFoundMsg);
            $this->redirect(url('/recruiter/jobs'));
            return null;
        }
        return ['model' => $jobModel, 'job' => $job];
    }

    /**
     * Check active subscription posting quota; redirect with flash message if exceeded.
     *
     * @return array<string, mixed>|null
     */
    private function enforceJobPostingQuota(): ?array {
        $userId = (int)Session::userId();
        if ($userId <= 0) {
            $this->redirect(url('/login'));
            return null;
        }
        $quota = $this->getSubscriptionQuota($userId);
        if ($quota['limit_jobs'] !== null && $quota['used_jobs'] >= $quota['limit_jobs']) {
            $this->flash('error', "Your current plan ({$quota['plan_name']}) limit is {$quota['limit_jobs']} job postings. You have already posted {$quota['used_jobs']} jobs. Please upgrade your plan to post more.");
            $this->redirect(url('/recruiter/plans'));
            return null;
        }
        return $quota;
    }

    private function isCompanySuspendedOrInactive(?array $company): bool {
        return $company !== null && (
            (isset($company['is_active']) && (int)$company['is_active'] === 0)
            || in_array($company['status'] ?? '', ['inactive', 'suspended'], true)
        );
    }

    /**
     * Enforce active/free posting quota before transitioning an existing non-active job to active or pending_review.
     *
     * @param array<string, mixed> $job
     */
    private function enforcePublishingQuotaOnTransition(array $job): bool {
        $userId = (int)Session::userId();
        if ($userId <= 0) {
            $this->redirect(url('/login'));
            return false;
        }
        $quota = $this->getSubscriptionQuota($userId);
        if ($quota['limit_jobs'] === null) {
            return true;
        }

        // Jobs created inside the current paid subscription period are already counted in used_jobs
        if (!empty($quota['has_active_sub']) && !empty($quota['sub']['starts_at']) && !empty($job['created_at'])) {
            if (strtotime((string)$job['created_at']) >= strtotime((string)$quota['sub']['starts_at'])) {
                return true;
            }
        }

        if ($quota['used_jobs'] >= $quota['limit_jobs']) {
            $this->flash('error', "Your current plan ({$quota['plan_name']}) limit is {$quota['limit_jobs']} job postings. Please upgrade your plan to publish or renew more jobs.");
            $this->redirect(url('/recruiter/plans'));
            return false;
        }
        return true;
    }

    /**
     * Validate job POST fields and extract normalized form, location, and client-company values.
     *
     * @return array{form: array<string, mixed>, loc: array<string, mixed>, client_company_name: ?string}|null
     */
    private function parseJobMutationRequest(string $defaultWorkType, string $defaultJobType, string $errorRedirectUrl): ?array {
        $validator = Validator::make($_POST)->required('title')->required('description')->required('category_id');
        if ($validator->fails()) {
            $validator->flashErrors();
            $firstErr = $validator->allErrors()[0];
            $firstErr = str_ireplace('Category id', 'Job category', $firstErr);
            $this->flash('error', $firstErr);
            $this->redirect(url($errorRedirectUrl));
            return null;
        }

        $inputFn = fn(string $k, $d = null, bool $raw = false) => $this->input($k, $d, $raw);
        $formCheck = JobMutationService::validateJobFormInputs($inputFn, [
            'check_lengths'             => true,
            'check_non_negative_salary' => true,
            'validate_enums'            => true,
            'default_work_type'         => $defaultWorkType,
            'default_job_type'          => $defaultJobType,
        ]);
        if (!$formCheck['ok']) {
            $this->flash('error', $formCheck['error']);
            $this->redirect(url($errorRedirectUrl));
            return null;
        }

        $locData = JobMutationService::extractLocationAndSkills($inputFn);
        $clientCompanyName = trim(strip_tags((string)$this->input('client_company_name', '')));

        return [
            'form'                => $formCheck,
            'loc'                 => $locData,
            'client_company_name' => $clientCompanyName === '' ? null : $clientCompanyName,
        ];
    }

    public function storeJob(): void {
        $this->requireRole(ROLE_RECRUITER); if (!$this->validateCsrf()) return;
        if (!Session::isLoggedIn()) return;
        if (class_exists('TeamAccessService') && !TeamAccessService::hasPermission((int)Session::userId(), 'manage_jobs')) {
            $this->flash('error', 'Your team role does not have permission to post or edit jobs.');
            $this->redirect(url('/recruiter/jobs'));
            return;
        }
        $db = getDB();

        // Enforce subscription posting limits (scoped to active subscription period)
        $quota = $this->enforceJobPostingQuota();
        if ($quota === null) {
            return;
        }

        $parsed = $this->parseJobMutationRequest('onsite', 'full_time', '/recruiter/jobs/create');
        if ($parsed === null) {
            return;
        }
        $workType = $parsed['form']['work_type'];
        $jobType = $parsed['form']['job_type'];
        $locData = $parsed['loc'];
        $clientCompanyName = $parsed['client_company_name'];

        $company = (new Company())->getByRecruiterId(Session::userId());
        if (!$company) { $this->flash('error', 'Please set up your company profile first.'); $this->redirect(url('/recruiter/company')); return; }
        if ($this->isCompanySuspendedOrInactive($company)) {
            $this->flash('error', 'Your company profile is currently deactivated or suspended. You cannot post jobs.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }

        $baseSlug = slugify($this->input('title'));
        $slug = $baseSlug . '-' . uniqid();
        $slugCheck = $db->prepare("SELECT 1 FROM jobs WHERE slug = ? LIMIT 1");
        $slugCheck->execute([$slug]);
        while ($slugCheck->fetch()) {
            $slug = $baseSlug . '-' . bin2hex(random_bytes(4));
            $slugCheck->execute([$slug]);
        }

        $isKycApproved = ($this->getKycStatus() === 'approved');
        $requireJobApproval = !function_exists('getSetting') || getSetting('require_job_approval', '1') === '1';

        if (!$isKycApproved) {
            $initialStatus = 'draft';
        } elseif ($this->input('action') === 'draft') {
            $initialStatus = 'draft';
        } elseif ($requireJobApproval) {
            $initialStatus = 'pending_review';
        } else {
            $initialStatus = 'active';
        }

        $db->beginTransaction();
        try {
            // Serialize concurrent job creation attempts for this user
            $db->prepare("SELECT id FROM users WHERE id = :uid FOR UPDATE")->execute(['uid' => Session::userId()]);

            // Guard against rapid duplicate double-click submissions:
            // Check if this recruiter just posted a job with the exact same title within the last 10 seconds
            $dupCheck = $db->prepare("
                SELECT id FROM jobs 
                WHERE recruiter_id = :uid AND title = :title AND created_at >= (NOW() - INTERVAL 10 SECOND)
                LIMIT 1
            ");
            $dupCheck->execute(['uid' => Session::userId(), 'title' => $this->input('title')]);
            $existingJobId = $dupCheck->fetchColumn();
            if ($existingJobId) {
                $db->commit();
                $this->flash('warning', 'Your job posting has already been received.');
                $this->redirect(url('/recruiter/jobs'));
                return;
            }

            // Re-verify quota inside transaction with row-level locking to prevent mid-posting expiry or quota races
            // Drafts do not consume paid posting slots (BUG-A11-02 / BUG-A17-09)
            $consumesQuota = ($initialStatus !== 'draft');
            if ($consumesQuota && !empty($quota['has_active_sub']) && !empty($quota['sub']['id'])) {
                $subLock = $db->prepare("SELECT id, user_id, jobs_posted, status, starts_at, ends_at FROM user_subscriptions WHERE id = :id FOR UPDATE");
                $subLock->execute(['id' => $quota['sub']['id']]);
                $curSub = $subLock->fetch();
                $subIsLive = $curSub && ($curSub['status'] ?? '') === 'active' && strtotime((string)($curSub['ends_at'] ?? '')) > time();
                if (!$subIsLive) {
                    $db->rollBack();
                    $this->flash('error', 'Your subscription plan expired while completing the form. Your draft is saved locally—please renew a plan and submit again.');
                    $this->redirect(url('/recruiter/plans'));
                    return;
                }
                if ($quota['limit_jobs'] !== null) {
                    $liveCntStmt = $db->prepare("SELECT COUNT(*) FROM jobs WHERE recruiter_id = :uid AND deleted_at IS NULL AND status NOT IN ('draft', 'rejected', 'removed') AND created_at > :starts_at");
                    $liveCntStmt->execute(['uid' => (int)($curSub['user_id'] ?? Session::userId()), 'starts_at' => $curSub['starts_at']]);
                    $liveUsed = (int)$liveCntStmt->fetchColumn();
                    if ($liveUsed >= $quota['limit_jobs']) {
                        $db->rollBack();
                        $this->flash('error', "Your plan posting limit has been reached. Please upgrade to post more jobs.");
                        $this->redirect(url('/recruiter/plans'));
                        return;
                    }
                }
            } elseif ($consumesQuota) {
                // Free tier: re-verify active/published jobs count inside locked transaction
                $freePlanStmt = $db->query("SELECT * FROM subscription_plans WHERE price = 0 AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
                $freePlan = $freePlanStmt->fetch();
                $freeLimit = $freePlan ? (($freePlan['job_post_limit'] === null) ? null : (int)$freePlan['job_post_limit']) : 3;
                if ($freeLimit !== null) {
                    $freeCountStmt = $db->prepare("SELECT COUNT(*) as c FROM jobs WHERE recruiter_id = :uid AND status IN ('active', 'published')");
                    $freeCountStmt->execute(['uid' => Session::userId()]);
                    if ((int)$freeCountStmt->fetch()['c'] >= $freeLimit) {
                        $db->rollBack();
                        $this->flash('error', "Your free plan posting limit ({$freeLimit} jobs) has been reached. Please upgrade your plan to post more.");
                        $this->redirect(url('/recruiter/plans'));
                        return;
                    }
                }
            }

            $jobPayload = array_merge(
                $this->buildControllerJobPayload($locData, $workType, $jobType, $clientCompanyName),
                [
                    'company_id'      => $company['id'],
                    'client_verified' => 0,
                    'recruiter_id'    => Session::userId(),
                    'slug'            => $slug,
                    'views_count'     => 0,
                    'status'          => $initialStatus,
                    'approved_at'     => ($initialStatus === 'active') ? date('Y-m-d H:i:s') : null,
                ]
            );
            $jobId = (new Job())->create($jobPayload);

            // Auto-persist company details & recruiter contact if previously empty
            $postedCompAddr = trim($this->input('company_address', ''));
            if (!empty($postedCompAddr) && empty($company['address'])) {
                $db->prepare("UPDATE companies SET address = :addr WHERE id = :cid")->execute([
                    'addr' => \App\Core\Crypto::encryptField($postedCompAddr, 'companies.address', false),
                    'cid'  => $company['id']
                ]);
            }
            $postedCompPhone = trim($this->input('contact_phone', ''));
            if (!empty($postedCompPhone)) {
                $encRpPhone = \App\Core\Crypto::encryptField($postedCompPhone, 'recruiter_profiles.phone', false);
                $db->prepare("UPDATE recruiter_profiles SET phone = COALESCE(NULLIF(phone, ''), :phone) WHERE user_id = :uid")->execute([
                    'phone' => $encRpPhone,
                    'uid'   => Session::userId()
                ]);
                $recUserRow = (new User())->findById((int)Session::userId());
                if ($recUserRow && empty($recUserRow['mobile'])) {
                    (new User())->update((int)Session::userId(), ['mobile' => $postedCompPhone]);
                }
            }
            $questions = $_POST['questions'] ?? [];
            if (!empty($questions) && is_array($questions) && $jobId) {
                JobMutationService::syncScreeningQuestions($db, (int)$jobId, $questions, false);
            }
            
            // Notify admins about new job posting
            if ($jobId) {
                $userName = Session::get('user_name', 'A recruiter');
                (new Notification())->sendToAdmins(
                    'New Job Posted',
                    $userName . ' posted a new job: "' . $this->input('title') . '"',
                    'new_job',
                    url('/admin/jobs'),
                    'fa-briefcase'
                );
            }
            
            // Increment active subscription jobs_posted counter ONLY for non-draft submissions (BUG-A11-02)
            if ($consumesQuota && !empty($quota['has_active_sub']) && !empty($quota['sub']['id'])) {
                if ($quota['limit_jobs'] !== null) {
                    $updSub = $db->prepare("UPDATE user_subscriptions SET jobs_posted = jobs_posted + 1 WHERE id = :id AND jobs_posted < :limit");
                    $updSub->execute(['id' => $quota['sub']['id'], 'limit' => $quota['limit_jobs']]);
                    if ($updSub->rowCount() === 0) {
                        $db->rollBack();
                        $this->flash('error', "Your plan posting limit has been reached. Please upgrade to post more jobs.");
                        $this->redirect(url('/recruiter/plans'));
                        return;
                    }
                } else {
                    $db->prepare("UPDATE user_subscriptions SET jobs_posted = jobs_posted + 1 WHERE id = ?")->execute([$quota['sub']['id']]);
                }
            }

            $db->commit();
            if ($jobId && class_exists('CacheInvalidator')) {
                CacheInvalidator::onJobMutated((int)$jobId);
            }
            if ($jobId && $initialStatus === 'active' && class_exists('JobAlertService')) {
                JobAlertService::dispatchJobAlerts((int)$jobId);
            }
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Failed to create job: " . $e->getMessage());
            $this->flash('error', 'An error occurred while posting the job. Please try again.');
            $this->redirect(url('/recruiter/jobs/create'));
            return;
        }

        JobMutationService::invalidateJobCaches((int) $jobId);
        if (class_exists('SeoService')) {
            try { \SeoService::onJobChanged((int)$jobId, 'create'); } catch (\Throwable $e) { error_log('[RecruiterJobTrait] SeoService::onJobChanged(create) failed for job #' . (int)$jobId . ': ' . $e->getMessage()); }
        }

        $isKycPending = $this->getKycStatus() !== 'approved';
        logActivity('job_posted', "Job posted: " . $this->input('title'), 'job', $jobId);
        if ($isKycPending) {
            $this->flash('warning', 'Job saved as draft. Complete company KYC verification to submit it for admin review!');
        } elseif ($initialStatus === 'draft') {
            $this->flash('success', 'Job saved as draft.');
        } elseif ($initialStatus === 'active') {
            $this->flash('success', 'Job published successfully and is live immediately!');
        } else {
            $this->flash('success', 'Job submitted for admin review! Once approved, it will become visible to candidates.');
        }
        $this->redirect(url('/recruiter/jobs'));
    }
    
    public function editJob(string $id): void {
        $ctx = $this->authorizeManagedJobAccess((int) $id, false, 'Job not found.');
        if ($ctx === null) return;
        $job = $ctx['job'];
        
        $db = getDB();
        $qStmt = $db->prepare("SELECT * FROM screening_questions WHERE job_id = ? ORDER BY sort_order ASC, id ASC");
        $qStmt->execute([(int) $id]);
        $screeningQuestions = $qStmt->fetchAll();
        
        $userMobile = Session::get('user_mobile') ?: ((new User())->find(Session::userId())['mobile'] ?? '');
        $this->view('recruiter.post-job', [
            'pageTitle' => 'Edit Job', 'job' => $job, 'isEdit' => true,
            'categories' => (new Category())->getActive(),
            'screeningQuestions' => $screeningQuestions,
            'company' => (new Company())->getByRecruiterId(Session::userId()),
            'userMobile' => $userMobile,
            'kycStatus' => $this->getKycStatus(),
        ], 'dashboard');
    }
    
    public function updateJob(string $id): void {
        $ctx = $this->authorizeManagedJobAccess((int) $id, true);
        if ($ctx === null) return;
        $jobModel = $ctx['model'];
        $job = $ctx['job'];

        $parsed = $this->parseJobMutationRequest(
            (string)($job['work_type'] ?? 'onsite'),
            (string)($job['job_type'] ?? 'full_time'),
            '/recruiter/jobs/edit/' . $id
        );
        if ($parsed === null) {
            return;
        }
        $updateWorkType = $parsed['form']['work_type'];
        $updateJobType = $parsed['form']['job_type'];
        $locData = $parsed['loc'];
        $clientCompanyName = $parsed['client_company_name'];

        $newStatus = $job['status'];
        $isMajorEdit = false;
        $isResubmitted = false;
        $isRenewed = false;
        $clearRejection = false;
        $shouldNotifyAdmins = false;
        $requireJobApproval = !function_exists('getSetting') || getSetting('require_job_approval', '1') === '1';

        if ($this->getKycStatus() !== 'approved') {
            $newStatus = 'draft';
        } elseif ($job['status'] === 'draft' && $this->input('action') !== 'draft') {
            if (!$this->enforcePublishingQuotaOnTransition($job)) {
                return;
            }
            $newStatus = $requireJobApproval ? 'pending_review' : 'active';
            $shouldNotifyAdmins = true;
        } elseif ($job['status'] === 'rejected' && $this->input('action') !== 'draft') {
            if (!$this->enforcePublishingQuotaOnTransition($job)) {
                return;
            }
            $newStatus = $requireJobApproval ? 'pending_review' : 'active';
            $clearRejection = true;
            $isResubmitted = true;
            $shouldNotifyAdmins = true;
        } elseif ($job['status'] === 'expired' && $this->input('action') !== 'draft') {
            if (empty($parsed['form']['deadline'])) {
                $this->flash('error', 'Please set a valid application deadline (today or future) to renew this expired job.');
                $this->redirect(url('/recruiter/jobs/edit/' . $id));
                return;
            }
            if (!$this->enforcePublishingQuotaOnTransition($job)) {
                return;
            }
            $newStatus = $requireJobApproval ? 'pending_review' : 'active';
            $isRenewed = true;
            $shouldNotifyAdmins = true;
        } elseif ($job['status'] === 'closed' && $this->input('action') !== 'draft') {
            if (!empty($parsed['form']['deadline']) && strtotime((string)$parsed['form']['deadline']) < strtotime(date('Y-m-d'))) {
                $this->flash('error', 'Please set a valid application deadline (today or future) to reopen this closed job.');
                $this->redirect(url('/recruiter/jobs/edit/' . $id));
                return;
            }
            if (!$this->enforcePublishingQuotaOnTransition($job)) {
                return;
            }
            $newStatus = $requireJobApproval ? 'pending_review' : 'active';
            $isRenewed = true;
            $shouldNotifyAdmins = true;
        } elseif ($job['status'] === 'active') {
            $cleanOldTitle = trim(strip_tags($job['title'] ?? ''));
            $cleanNewTitle = trim(strip_tags($this->input('title', '')));
            $oldCatId = (int)($job['category_id'] ?? 0);
            $newCatId = (int)($this->input('category_id') ?? 0);
            $oldClient = trim($job['client_company_name'] ?? '');
            $newClient = trim($clientCompanyName ?? '');

            // Re-trigger review if core job details changed when admin approval is required
            if ($cleanOldTitle !== $cleanNewTitle || $oldCatId !== $newCatId || $oldClient !== $newClient) {
                if ($requireJobApproval) {
                    $isMajorEdit = true;
                    $newStatus = 'pending_review';
                    $shouldNotifyAdmins = true;
                }
            }
        }

        $db = getDB();
        $db->beginTransaction();
        try {
            $updatePayload = array_merge(
                $this->buildControllerJobPayload($locData, $updateWorkType, $updateJobType, $clientCompanyName),
                ['status' => $newStatus]
            );
            if ($clearRejection) {
                $updatePayload['rejection_reason'] = null;
                $updatePayload['rejected_at'] = null;
            }
            if ($newStatus === 'active' && empty($job['approved_at'])) {
                $updatePayload['approved_at'] = date('Y-m-d H:i:s');
            }
            $jobModel->update((int) $id, $updatePayload);

            // Preserve existing screening questions & candidate screening_answers unless the editor explicitly submitted the questions section
            $questionsSubmitted = array_key_exists('questions_submitted', $_POST) || array_key_exists('questions', $_POST);
            if ($questionsSubmitted) {
                JobMutationService::syncScreeningQuestions($db, (int) $id, (array)($_POST['questions'] ?? []), true);
            } else {
                $cntStmt = $db->prepare("SELECT COUNT(*) FROM screening_questions WHERE job_id = ?");
                $cntStmt->execute([(int) $id]);
                $hasScreening = ((int)$cntStmt->fetchColumn()) > 0;
                $db->prepare("UPDATE jobs SET has_screening = :hs WHERE id = :id")->execute(['hs' => $hasScreening ? 1 : 0, 'id' => (int) $id]);
            }

            if ($newStatus !== 'active' && $job['status'] === 'active' && class_exists('AdMarketplaceService')) {
                AdMarketplaceService::cascadeJobStateChange((int)$id, $newStatus);
            }
            if ($shouldNotifyAdmins && $newStatus === 'pending_review') {
                $userName = Session::get('user_name', 'A recruiter');
                $notifTitle = $isResubmitted ? 'Rejected Job Resubmitted' : ($isRenewed ? 'Expired Job Renewed' : 'Job Submitted for Review');
                (new Notification())->sendToAdmins(
                    $notifTitle,
                    $userName . ' submitted "' . trim(strip_tags((string)$this->input('title', ''))) . '" for admin review.',
                    'new_job',
                    url('/admin/jobs'),
                    'fa-briefcase'
                );
            }

            $db->commit();
            if ((int) $id > 0 && class_exists('CacheInvalidator')) {
                CacheInvalidator::onJobMutated((int) $id);
            }
            if ((int) $id > 0 && $newStatus === 'active' && class_exists('JobAlertService')) {
                JobAlertService::dispatchJobAlerts((int) $id);
            }
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Failed to update job: " . $e->getMessage());
            $this->flash('error', 'An error occurred while updating the job. Please try again.');
            $this->redirect(url('/recruiter/jobs/edit/' . $id));
            return;
        }

        JobMutationService::invalidateJobCaches((int) $id, $job['slug'] ?? null);
        if (class_exists('JobMatchService')) {
            JobMatchService::invalidateJob((int) $id);
        }
        if (class_exists('SeoService')) {
            try { \SeoService::onJobChanged((int) $id, 'update'); } catch (\Throwable $e) { error_log('[RecruiterJobTrait] SeoService::onJobChanged(update) failed for job #' . (int)$id . ': ' . $e->getMessage()); }
        }

        if ($isMajorEdit) {
            $this->flash('info', 'Job updated. Because major details were modified, the job has been resubmitted for admin review before republishing.');
        } elseif ($isResubmitted) {
            $this->flash('success', $newStatus === 'pending_review' ? 'Job updated and resubmitted for admin review!' : 'Job updated and republished!');
        } elseif ($isRenewed) {
            $this->flash('success', $newStatus === 'pending_review' ? 'Expired job deadline extended and submitted for admin review!' : 'Expired job renewed and republished!');
        } elseif ($job['status'] === 'draft' && $newStatus !== 'draft') {
            $this->flash('success', $newStatus === 'pending_review' ? 'Draft submitted for admin review!' : 'Draft published and now live!');
        } else {
            $this->flash('success', 'Job updated successfully!');
        }
        $this->redirect(url('/recruiter/jobs'));
    }

    public function toggleJob(string $id): void {
        $ctx = $this->authorizeManagedJobAccess((int) $id, true);
        if ($ctx === null) return;
        $jobModel = $ctx['model'];
        $job = $ctx['job'];

        if ($this->getKycStatus() !== 'approved') {
            $this->flash('error', 'Please complete your company KYC verification to manage job visibility.');
            $this->redirect(url('/recruiter/jobs'));
            return;
        }

        // Strict state transitions: only active <-> paused allowed (A12-BUG-05: block closed)
        if (in_array($job['status'], ['draft', 'pending_review', 'rejected', 'removed', 'expired', 'closed'], true)) {
            $statusLabels = [
                'draft' => 'Draft jobs must be submitted and reviewed before they can be activated.',
                'pending_review' => 'This job is currently pending admin review.',
                'rejected' => 'This job was rejected by admin and cannot be published.',
                'removed' => 'This job has been removed.',
                'expired' => 'This job has expired. Please extend the application deadline first.',
                'closed' => 'This job is closed. Please duplicate or edit it to reopen.'
            ];
            $this->flash('error', $statusLabels[$job['status']]);
            $this->redirect(url('/recruiter/jobs'));
            return;
        }

        $newStatus = $job['status'] === 'active' ? 'paused' : 'active';
        if ($newStatus === 'active') {
            if (!empty($job['deadline']) && strtotime((string)$job['deadline']) < strtotime(date('Y-m-d'))) {
                $this->flash('error', 'This job\'s application deadline has passed. Please extend the application deadline before activating.');
                $this->redirect(url('/recruiter/jobs'));
                return;
            }
            if (!$this->enforcePublishingQuotaOnTransition($job)) {
                return;
            }
        }
        $jobModel->update((int) $id, ['status' => $newStatus]);
        if ($newStatus === 'active' && class_exists('JobAlertService')) {
            JobAlertService::dispatchJobAlerts((int) $id);
        }
        AdMarketplaceService::cascadeJobStateChange((int)$id, $newStatus);
        JobMutationService::invalidateJobCaches((int) $id, $job['slug'] ?? null);
        if (class_exists('SeoService')) {
            try { \SeoService::onJobChanged((int) $id, $newStatus === 'active' ? 'update' : 'delete'); } catch (\Throwable $e) { error_log('[RecruiterJobTrait] SeoService::onJobChanged(toggle) failed for job #' . (int)$id . ': ' . $e->getMessage()); }
        }
        $this->flash('success', "Job status changed to {$newStatus}.");
        $this->redirect(url('/recruiter/jobs'));
    }

    /**
     * Close an active or paused job posting without archiving/deleting it (A12-BUG-06).
     */
    public function closeJob(string $id): void {
        $ctx = $this->authorizeManagedJobAccess((int) $id, true);
        if ($ctx === null) return;
        $jobModel = $ctx['model'];
        $job = $ctx['job'];

        if (!in_array((string)($job['status'] ?? ''), ['active', 'paused'], true)) {
            $this->flash('error', 'Only active or paused jobs can be closed.');
            $this->redirect(url('/recruiter/jobs'));
            return;
        }

        $jobModel->update((int)$id, ['status' => 'closed', 'is_featured' => 0]);
        require_once dirname(__DIR__, 2) . '/Services/AdMarketplaceService.php';
        AdMarketplaceService::cascadeJobStateChange((int)$id, 'closed');
        JobMutationService::invalidateJobCaches((int)$id, $job['slug'] ?? null);
        if (class_exists('SeoService')) {
            try {
                \SeoService::onJobChanged((int)$id, 'delete');
            } catch (\Throwable $e) {
                error_log('[RecruiterJobTrait] SeoService::onJobChanged(close) failed for job #' . (int)$id . ': ' . $e->getMessage());
            }
        }
        $this->flash('success', 'Job has been closed and will no longer accept new applications.');
        $this->redirect(url('/recruiter/jobs'));
    }

    /**
     * Clone an existing job listing (including screening questions) into a safe draft copy.
     */
    public function duplicateJob(string $id): void {
        $ctx = $this->authorizeManagedJobAccess((int) $id, true);
        if ($ctx === null) return;
        $jobModel = $ctx['model'];
        $job = $ctx['job'];

        $company = (new Company())->getByRecruiterId(Session::userId());
        if ($this->isCompanySuspendedOrInactive($company)) {
            $this->flash('error', 'Your company profile is currently deactivated or suspended. You cannot duplicate jobs.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }
        $dupQuota = $this->getSubscriptionQuota((int)Session::userId());
        if (!empty($dupQuota['has_active_sub']) && $dupQuota['limit_jobs'] !== null && $dupQuota['used_jobs'] >= $dupQuota['limit_jobs']) {
            $this->flash('error', "Your current plan ({$dupQuota['plan_name']}) limit is {$dupQuota['limit_jobs']} job postings. Please upgrade your plan to duplicate more jobs.");
            $this->redirect(url('/recruiter/plans'));
            return;
        }

        $db = getDB();
        $db->beginTransaction();
        try {
            $baseTitle = 'Copy of ' . trim((string)($job['title'] ?? 'Untitled Job'));
            $copyTitle = mb_substr($baseTitle, 0, 190);
            $newSlug = slugify($copyTitle) . '-' . bin2hex(random_bytes(3));
            $deadline = !empty($job['deadline']) && strtotime((string)$job['deadline']) >= strtotime(date('Y-m-d'))
                ? (string)$job['deadline']
                : date('Y-m-d', strtotime('+30 days'));

            $payload = [
                'company_id'          => $job['company_id'],
                'client_company_name' => $job['client_company_name'] ?? null,
                'client_verified'     => 0,
                'recruiter_id'        => (int)Session::userId(),
                'title'               => $copyTitle,
                'slug'                => $newSlug,
                'description'         => $job['description'] ?? '',
                'source_type'         => 'manual',
                'requirements'        => $job['requirements'] ?? null,
                'responsibilities'    => $job['responsibilities'] ?? null,
                'category_id'         => $job['category_id'] ?? null,
                'location_text'       => $job['location_text'] ?? null,
                'city'                => $job['city'] ?? null,
                'pincode'             => $job['pincode'] ?? null,
                'state_id'            => $job['state_id'] ?? null,
                'district_id'         => $job['district_id'] ?? null,
                'taluka_id'           => $job['taluka_id'] ?? null,
                'village_id'          => $job['village_id'] ?? null,
                'salary_min'          => $job['salary_min'] ?? null,
                'salary_max'          => $job['salary_max'] ?? null,
                'salary_display'      => $job['salary_display'] ?? null,
                'experience_min'      => $job['experience_min'] ?? null,
                'experience_max'      => $job['experience_max'] ?? null,
                'work_type'           => $job['work_type'] ?? 'onsite',
                'job_type'            => $job['job_type'] ?? 'full_time',
                'skills_required'     => $job['skills_required'] ?? null,
                'qualification'       => $job['qualification'] ?? null,
                'vacancies'           => $job['vacancies'] ?? 1,
                'status'              => 'draft',
                'is_featured'         => 0,
                'is_urgent'           => (int)($job['is_urgent'] ?? 0),
                'is_walk_in'          => (int)($job['is_walk_in'] ?? 0),
                'has_screening'       => (int)($job['has_screening'] ?? 0),
                'benefits'            => $job['benefits'] ?? null,
                'whatsapp_number'     => $job['whatsapp_number'] ?? null,
                'apply_url'           => $job['apply_url'] ?? null,
                'deadline'            => $deadline,
                'views_count'         => 0,
                'applications_count'  => 0,
            ];

            $newJobId = $jobModel->create($payload);
            if ($newJobId > 0) {
                $sqStmt = $db->prepare("SELECT question_text, question_type, options, is_required, sort_order FROM screening_questions WHERE job_id = ? ORDER BY sort_order ASC, id ASC");
                $sqStmt->execute([(int)$id]);
                $sqRows = $sqStmt->fetchAll(\PDO::FETCH_ASSOC);
                if (!empty($sqRows)) {
                    $insSq = $db->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, options, is_required, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
                    foreach ($sqRows as $sq) {
                        $insSq->execute([
                            $newJobId,
                            $sq['question_text'],
                            $sq['question_type'] ?? 'text',
                            $sq['options'] ?? null,
                            (int)($sq['is_required'] ?? 1),
                            (int)($sq['sort_order'] ?? 0),
                        ]);
                    }
                }
            }
            $db->commit();
            if ($newJobId > 0) {
                logActivity('job_duplicated', "Duplicated job #{$id} to draft #{$newJobId}", 'job', $newJobId);
                $this->flash('success', 'Job duplicated as a draft! Review and publish when ready.');
                $this->redirect(url('/recruiter/jobs/edit/' . $newJobId));
                return;
            }
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('RecruiterJobTrait::duplicateJob failed: ' . $e->getMessage());
        }

        $this->flash('error', 'Failed to duplicate job listing. Please try again.');
        $this->redirect(url('/recruiter/jobs'));
    }
}
