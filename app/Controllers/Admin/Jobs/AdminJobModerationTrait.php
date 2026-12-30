<?php
/**
 * Trait AdminJobModerationTrait
 * Job listing, approval, rejection, editing, featuring, and deletion.
 */
require_once dirname(__DIR__, 2) . '/Shared/SharedJobActionsTrait.php';

trait AdminJobModerationTrait {
    use SharedJobActionsTrait;

    protected function prepareCreateJobFormContext(): ?array {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('jobs')) {
            return null;
        }
        $categories = (new Category())->getActive();
        $companies = JobMutationService::getVerifiedCompaniesForAdminDropdown();
        return [
            'view'   => 'admin.post-job',
            'layout' => 'dashboard',
            'data'   => [
                'pageTitle'  => 'Post a Job (Admin)',
                'categories' => $categories,
                'companies'  => $companies,
            ],
        ];
    }

    protected function authorizeJobDeletion(int $jobId, Job $jobModel): ?array {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('jobs')) {
            return null;
        }
        if (!$this->validateCsrf()) {
            return null;
        }
        if (!AdminScopeService::assertEntityAccess('jobs', $jobId)) {
            return null;
        }
        $job = $jobModel->findById($jobId);
        if (!$job) {
            if ($this->isAjax()) {
                $this->json(['error' => 'Job not found.'], 404);
                return null;
            }
            $this->flash('error', 'Job not found.');
            $this->back();
            return null;
        }
        return [
            'job'           => $job,
            'support_ajax'  => true,
            'redirect'      => null,
            'msg_with_apps' => 'Job listing archived and removed from public view. Existing applicant records preserved.',
            'msg_empty'     => 'Job listing deleted successfully!',
            'cascade'       => [
                'invalidate_match'    => false,
                'seo_target_full_job' => false,
                'log_action_apps'     => 'job_archived_by_admin',
                'log_desc_apps'       => "Job #{$jobId} soft-deleted by admin (has existing applicants)",
                'log_action_empty'    => 'job_deleted',
                'log_desc_empty'      => "Job #{$jobId} soft-deleted by admin",
            ],
        ];
    }

    public function jobs(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('jobs')) {
            return;
        }
        $page = max(1, (int) ($this->input('page') ?? 1));
        $perPage = max(10, min(100, (int) ($this->input('per_page') ?? 25)));
        $status = trim((string)$this->input('status', ''));
        $search = trim((string)$this->input('search', ''));
        $categoryId = (int) $this->input('category_id', 0);
        $dateFrom = trim((string)$this->input('date_from', ''));
        $dateTo = trim((string)$this->input('date_to', ''));

        // Normalize inverted date range
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            $tmp = $dateFrom; $dateFrom = $dateTo; $dateTo = $tmp;
        }

        $conditions = [];
        $params = [];

        if ($status !== '') {
            $conditions[] = "status = :status";
            $params['status'] = $status;
        }

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $conditions[] = "(title LIKE :q OR slug LIKE :q2)";
            $params['q'] = "%{$escaped}%";
            $params['q2'] = "%{$escaped}%";
        }

        if ($categoryId > 0) {
            $conditions[] = "category_id = :cat_id";
            $params['cat_id'] = $categoryId;
        }

        if ($dateFrom !== '') {
            $conditions[] = "created_at >= :dfrom";
            $params['dfrom'] = strlen($dateFrom) === 10 ? $dateFrom . ' 00:00:00' : $dateFrom;
        }

        if ($dateTo !== '') {
            $conditions[] = "created_at <= :dto";
            $params['dto'] = strlen($dateTo) === 10 ? $dateTo . ' 23:59:59' : $dateTo;
        }

        // Apply admin scope (e.g. company tenant or regional isolation)
        AdminScopeService::applyScope('jobs', $conditions, $params, '');

        $jobModel = new Job();
        $condition = implode(' AND ', $conditions);
        $jobs = $jobModel->paginate($page, $perPage, $condition, $params, 'created_at DESC');
        
        // Eager-load company and recruiter records to prevent N+1 queries in view
        if (!empty($jobs['data'])) {
            JobMutationService::attachCompanyAndRecruiterNames($jobs['data']);
        }

        $categories = (new Category())->getActive();
        $queryParams = [
            'status'      => $status,
            'search'      => $search,
            'category_id' => $categoryId,
            'date_from'   => $dateFrom,
            'date_to'     => $dateTo,
            'per_page'    => $perPage
        ];
        $this->view('admin.jobs', [
            'pageTitle'     => 'Job Management', 
            'jobs'          => $jobs, 
            'currentStatus' => $status,
            'search'        => $search,
            'categoryId'    => $categoryId,
            'dateFrom'      => $dateFrom,
            'dateTo'        => $dateTo,
            'categories'    => $categories,
            'perPage'       => $perPage,
            'queryParams'   => $queryParams,
        ], 'dashboard');
    }

    /**
     * Authorize admin job module + entity access, validate CSRF, and fetch the job record.
     *
     * @return array{model: Job, job: array<string, mixed>, id: int}|null
     */
    private function authorizeAndLoadModerationJob(string $id, bool $supportAjax = true): ?array {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('jobs')) return null;
        if (!$this->validateCsrf()) return null;
        $jobId = (int) $id;
        if (!AdminScopeService::assertEntityAccess('jobs', $jobId)) return null;
        $jobModel = new Job();
        $job = $jobModel->findById($jobId);
        if (!$job) {
            $this->respondAdminJobResult(false, 'Job not found.', 404, [], $supportAjax);
            return null;
        }
        return ['model' => $jobModel, 'job' => $job, 'id' => $jobId];
    }

    /**
     * Unified JSON vs flash+back response helper for admin job moderation actions.
     *
     * @param array<string, mixed> $ajaxExtra
     */
    private function respondAdminJobResult(
        bool $success,
        string $message,
        int $httpStatus = 200,
        array $ajaxExtra = [],
        bool $supportAjax = true,
        string $errorKey = 'message'
    ): void {
        if ($supportAjax && $this->isAjax()) {
            if ($success) {
                $this->json(array_merge(['success' => true, 'message' => $message], $ajaxExtra));
            } else {
                $payload = ['success' => false, $errorKey => $message];
                if ($errorKey !== 'message') {
                    unset($payload['success']);
                }
                $this->json($payload, $httpStatus);
            }
            return;
        }
        $this->flash($success ? 'success' : 'error', $message);
        $this->back();
    }

    public function approveJob(string $id): void {
        $ctx = $this->authorizeAndLoadModerationJob($id, true);
        if ($ctx === null) return;
        $jobModel = $ctx['model'];
        $job = $ctx['job'];
        $jobId = $ctx['id'];

        // Security invariant: Recruiter must be active
        if (!empty($job['recruiter_status']) && in_array($job['recruiter_status'], ['suspended', 'banned'], true)) {
            $this->respondAdminJobResult(false, 'Cannot approve job: The recruiter account is suspended or banned.', 400, [], true);
            return;
        }

        // Security invariant: Associated company KYC must not be rejected
        if (!empty($job['company_document_status']) && $job['company_document_status'] === 'rejected') {
            $this->respondAdminJobResult(false, 'Cannot approve job: The associated company verification document has been rejected.', 400, [], true);
            return;
        }

        $res = JobMutationService::approveJobByAdmin($jobModel, $jobId, $job, (int)Session::userId());
        if (empty($res['ok'])) {
            $this->respondAdminJobResult(false, $res['error'] ?? 'Failed to approve job.', 500, [], true);
            return;
        }

        if (class_exists('JobAlertService')) {
            JobAlertService::dispatchJobAlerts($jobId);
        }

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Job approved successfully and is now public!']);
            return;
        }
        $this->flash('success', 'Job approved!');
        $this->back();
    }

    public function rejectJob(string $id): void {
        $ctx = $this->authorizeAndLoadModerationJob($id, true);
        if ($ctx === null) return;
        $jobModel = $ctx['model'];
        $job = $ctx['job'];
        $jobId = $ctx['id'];

        $reason = trim((string)($this->input('rejection_reason') ?? $this->input('reason') ?? ''));
        if ($reason === '') {
            $reason = 'The job posting does not comply with our platform quality or trust standards.';
        }

        $res = JobMutationService::rejectJobByAdmin($jobModel, $jobId, $job, $reason, (int)Session::userId());
        if (empty($res['ok'])) {
            $this->respondAdminJobResult(false, $res['error'] ?? 'Failed to reject job.', 500, [], true);
            return;
        }

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Job rejected successfully.']);
            return;
        }
        $this->flash('success', 'Job rejected.');
        $this->back();
    }

    public function closeJob(string $id): void {
        $ctx = $this->authorizeAndLoadModerationJob($id, true);
        if ($ctx === null) return;
        $jobModel = $ctx['model'];
        $job = $ctx['job'];
        $jobId = $ctx['id'];
        $jobModel->update($jobId, ['status' => 'closed']);
        if (class_exists('Job')) {
            \Job::invalidateJobCaches();
        }
        \App\Services\AuditService::logAdminAction(
            'job_closed',
            "Job #{$jobId} (\"" . ($job['title'] ?? '') . "\") closed by admin #" . Session::userId(),
            'job',
            $jobId,
            ['status' => $job['status'] ?? 'active'],
            ['status' => 'closed']
        );
        $this->respondAdminJobResult(true, 'Job listing closed successfully.', 200, [], true);
    }

    public function featureJob(string $id): void {
        $ctx = $this->authorizeAndLoadModerationJob($id, true);
        if ($ctx === null) return;
        $job = $ctx['job'];
        $jobId = $ctx['id'];
        $newFeatured = $job['is_featured'] ? 0 : 1;
        $ctx['model']->update($jobId, ['is_featured' => $newFeatured]);
        if (class_exists('Job')) {
            \Job::invalidateJobCaches();
        }
        \App\Services\AuditService::logAdminAction(
            'job_featured_toggled',
            "Job #{$jobId} (\"{$job['title']}\") featured status set to {$newFeatured}",
            'job',
            $jobId,
            ['is_featured' => (int)$job['is_featured']],
            ['is_featured' => $newFeatured]
        );
        $msg = $newFeatured ? 'Job featured!' : 'Job unfeatured.';
        $this->respondAdminJobResult(true, $msg, 200, ['is_featured' => $newFeatured], true);
    }

    public function updateJobDirectly(string $id): void {
        $ctx = $this->authorizeAndLoadModerationJob($id, false);
        if ($ctx === null) return;
        $jobModel = $ctx['model'];
        $job = $ctx['job'];
        $jobId = $ctx['id'];
        if (!$this->assertOptimisticLock(getDB(), 'jobs', $jobId, '/admin/jobs', 'job listing', true)) return;

        $skills = $this->input('skills_required') ? json_encode(array_map('trim', explode(',', $this->input('skills_required')))) : null;
        $applyUrl = $this->sanitizeUrl($this->input('apply_url', ''));
        $formCheck = JobMutationService::validateJobFormInputs(
            fn(string $k, $d = null, bool $raw = false) => $this->input($k, $d, $raw)
        );
        if (!$formCheck['ok']) {
            $this->respondAdminJobResult(false, $formCheck['error'], 400, [], true, 'error');
            return;
        }
        $deadlineVal = $formCheck['deadline'];

        $rawTitle = (string)$this->input('title');
        $cleanTitle = trim(strip_tags($rawTitle));
        $allowedStatuses = ['active', 'pending_review', 'draft', 'paused', 'expired', 'rejected', 'closed'];
        $statusInput = strtolower(trim((string)$this->input('status', $job['status'] ?? 'draft')));
        if (!in_array($statusInput, $allowedStatuses, true)) {
            $this->respondAdminJobResult(false, 'Invalid job status selected.', 400, [], true, 'error');
            return;
        }

        $jobModel->update((int) $id, [
            'title' => $cleanTitle ?: $job['title'],
            'category_id' => $this->input('category_id') ?: null,
            'location_text' => $this->input('location_text') ?: null,
            'city'          => $this->input('city') ?: null,
            'pincode'       => $this->input('pincode') ? preg_replace('/[^0-9]/', '', $this->input('pincode')) : null,
            'apply_url' => $applyUrl,
            'job_type' => $this->input('job_type'),
            'work_type' => $this->input('work_type'),
            'salary_min' => $this->sanitizeSalary($this->input('salary_min')),
            'salary_max' => $this->sanitizeSalary($this->input('salary_max'), $this->input('salary_min')),
            'experience_min' => $this->sanitizeExp($this->input('experience_min')),
            'experience_max' => $this->sanitizeExp($this->input('experience_max'), $this->input('experience_min')),
            'status' => $statusInput,
            'is_featured' => $this->input('is_featured', 0) ? 1 : 0,
            'is_urgent' => $this->input('is_urgent', 0) ? 1 : 0,
            'is_walk_in' => $this->input('is_walk_in', 0) ? 1 : 0,
            'skills_required' => $skills,
            'qualification' => $this->input('qualification'),
            'vacancies' => $this->input('vacancies', 1),
            'deadline' => $deadlineVal,
        ]);
        
        logActivity('job_edited_by_admin', "Job #{$id} edited by admin", 'job', (int) $id);
        if (class_exists('CacheInvalidator')) {
            \CacheInvalidator::onJobMutated((int) $id, $job['slug'] ?? null);
        }
        if (class_exists('Job')) {
            \Job::invalidateJobCaches();
        }
        if (class_exists('SeoService')) {
            try { \SeoService::onJobChanged((int)$id, 'update'); } catch (\Throwable $e) { error_log('[AdminJobModerationTrait] SeoService::onJobChanged failed for job #' . (int)$id . ': ' . $e->getMessage()); }
        }
        $this->respondAdminJobResult(true, 'Job listing updated successfully!', 200, [], true);
    }

    /**
     * Store admin-posted job
     * POST /admin/jobs/store
     */
    public function storeAdminJob(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('jobs')) return;
        if (!$this->validateCsrf()) return;

        $validator = Validator::make($_POST)->required('title')->required('description')->required('category_id')->required('company_id');
        if ($validator->fails()) {
            $validator->flashErrors();
            $this->flash('error', $validator->allErrors()[0]);
            $this->redirect(url('/admin/jobs/create'));
            return;
        }

        $companyId = (int) $this->input('company_id');
        if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;

        $comp = JobMutationService::resolveCompanyWithRecruiterForAdminPost($companyId);
        if (!$comp) {
            $this->flash('error', 'Selected company not found.');
            $this->redirect(url('/admin/jobs/create'));
            return;
        }

        $rawTitle = (string)$this->input('title');
        $cleanTitle = trim(strip_tags($rawTitle));
        if ($cleanTitle === '') {
            $this->flash('error', 'Job title cannot be empty.');
            $this->redirect(url('/admin/jobs/create'));
            return;
        }

        // Duplicate job guard: prevent identical job for same company within 24 hours
        if (JobMutationService::hasRecentCompanyDuplicateJob($companyId, $cleanTitle)) {
            $this->flash('error', 'A job with this title was already posted for this company in the last 24 hours.');
            $this->redirect(url('/admin/jobs/create'));
            return;
        }

        $slug = slugify($cleanTitle) . '-' . uniqid();
        $inputFn = fn(string $k, $d = null, bool $raw = false) => $this->input($k, $d, $raw);
        $locData = JobMutationService::extractLocationAndSkills($inputFn);
        $applyUrl = $this->sanitizeUrl($this->input('apply_url', ''));

        $formCheck = JobMutationService::validateJobFormInputs($inputFn, [
            'check_lengths'             => true,
            'check_non_negative_salary' => true,
            'validate_enums'            => true,
        ]);
        if (!$formCheck['ok']) {
            $this->flash('error', $formCheck['error']);
            $this->redirect(url('/admin/jobs/create'));
            return;
        }
        $deadlineVal = $formCheck['deadline'];

        $adminJobPayload = array_merge(
            JobMutationService::buildJobWritePayload(
                $inputFn,
                fn($v, $min = null) => $this->sanitizeSalary($v, $min),
                fn($v, $min = null) => $this->sanitizeExp($v, $min),
                fn(string $u) => $this->sanitizeUrl($u),
                $locData,
                (string)$this->input('work_type', 'onsite'),
                (string)$this->input('job_type', 'full_time'),
                null
            ),
            [
                'company_id'   => $companyId,
                'recruiter_id' => $comp['recruiter_user_id'] ?: Session::userId(),
                'title'        => $cleanTitle,
                'slug'         => $slug,
                'deadline'     => $deadlineVal,
                'apply_url'    => $applyUrl ?: null,
                'status'       => 'active',
                'approved_by'  => Session::userId(),
                'approved_at'  => date('Y-m-d H:i:s'),
                'views_count'  => 0,
            ]
        );
        unset($adminJobPayload['client_company_name']);
        $jobId = (new Job())->create($adminJobPayload);

        logActivity('job_posted_by_admin', "Admin posted job #{$jobId}: " . $this->input('title'), 'job', $jobId);

        if ($jobId && class_exists('JobAlertService')) {
            JobAlertService::dispatchJobAlerts((int)$jobId);
        }

        // Auto-Index newly posted active job across search engines & refresh sitemap
        try {
            if (class_exists('SeoService')) {
                \SeoService::onJobChanged((int)$jobId, 'create');
                \SeoService::autoIndexUrl(url('/jobs/' . $slug), 'job', $this->input('title'));
            }
        } catch (\Throwable $e) {
            error_log("[AdminJobTrait::createJob]: AutoIndex failed: " . $e->getMessage());
        }

        $this->flash('success', 'Job posted successfully! It is live and active immediately.');
        $this->redirect(url('/admin/jobs'));
    }

    public function toggleJobStatus(string $id): void {
        $ctx = $this->authorizeAndLoadModerationJob($id, false);
        if ($ctx === null) return;
        $jobModel = $ctx['model'];
        $job = $ctx['job'];
        $newStatus = $job['status'] === 'active' ? 'paused' : 'active';
        $jobModel->update((int) $id, ['status' => $newStatus]);
        if ($newStatus === 'active' && class_exists('JobAlertService')) {
            JobAlertService::dispatchJobAlerts((int) $id);
        }
        \App\Services\AuditService::logAdminAction(
            'job_status_toggled',
            "Job #{$id} (\"{$job['title']}\") status changed to {$newStatus}",
            'job',
            (int) $id,
            ['status' => $job['status']],
            ['status' => $newStatus]
        );
        $this->flash('success', 'Job status updated to ' . ucfirst($newStatus) . '!'); $this->back();
    }

}
