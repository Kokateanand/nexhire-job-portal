<?php
/**
 * NexHire - Version 1 Job API Controller
 * Full RESTful lifecycle for Jobs (list, show, create, update, delete, categories).
 */

namespace App\Controllers\Api\v1;

use App\Controllers\Api\BaseApiController;
use Job;
use Throwable;

class JobApiController extends BaseApiController {

    /**
     * Search and list active jobs with pagination
     * GET /api/v1/jobs
     */
    public function index(): void {
        $page = max(1, (int)($this->input('page') ?? 1));
        $perPage = min(50, max(1, (int)($this->input('per_page') ?? 15)));

        $filters = [
            'search'         => $this->input('q') ?? $this->input('search') ?? $this->input('keyword'),
            'category_id'    => $this->input('category_id') ?? $this->input('category'),
            'state_id'       => $this->input('state_id') ?? $this->input('state'),
            'district_id'    => $this->input('district_id') ?? $this->input('district'),
            'work_type'      => $this->input('work_type') ?? $this->input('work_mode'),
            'job_type'       => $this->input('job_type') ?? $this->input('employment_type'),
            'salary_min'     => $this->input('salary_min') ?? $this->input('salary'),
            'experience_max' => $this->input('experience_max') ?? $this->input('experience'),
            'sort'           => $this->input('sort', 'latest'),
        ];
        $filters = array_filter($filters, fn($v) => $v !== null && $v !== '');
        $filters['sort'] = $filters['sort'] ?? 'latest';

        $authUser = $this->getAuthenticatedUser();
        $viewerSeekerId = ($authUser && ($authUser['role'] ?? '') === 'jobseeker') ? (int)($authUser['id'] ?? 0) : 0;
        if ($viewerSeekerId > 0) {
            $filters['viewer_seeker_id'] = $viewerSeekerId;
        }

        try {
            $buildPayload = fn(): array => $this->buildJobIndexPayload($page, $perPage, $filters);
            if ($viewerSeekerId > 0) {
                $payload = $buildPayload();
                $this->respondSuccess($payload['jobs'], 'Jobs retrieved successfully', $payload['meta']);
                return;
            }

            $cacheKey = 'api:v1:jobs:index:' . md5(serialize($filters) . "_p{$page}_l{$perPage}");
            $payload = class_exists('Cache')
                ? \Cache::remember($cacheKey, 60, $buildPayload, ['jobs', 'api'])
                : null;

            if ($payload === null) {
                $payload = $buildPayload();
            }

            $this->respondCached($payload['jobs'], 60, 'Jobs retrieved successfully', $payload['meta'], 120);
        } catch (Throwable $e) {
            $this->respondServerError('Failed to search jobs', $e);
        }
    }

    /**
     * Fetch active jobs slice and format standardized API summary items + pagination meta.
     *
     * @param array<string, mixed> $filters
     * @return array{jobs: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    private function buildJobIndexPayload(int $page, int $perPage, array $filters): array {
        $jobModel = new Job();
        $result = $jobModel->getActiveJobs($page, $perPage, $filters);
        $rawJobs = $result['jobs'] ?? [];
        $total = (int)($result['total'] ?? count($rawJobs));

        $prunedJobs = array_map(static fn(array $job): array => [
            'id'               => (int)$job['id'],
            'title'            => $job['title'],
            'slug'             => $job['slug'],
            'company_name'     => $job['company_name'] ?? '',
            'company_logo'     => $job['company_logo'] ?? '',
            'company_verified' => (bool)($job['company_verified'] ?? false),
            'category_name'    => $job['category_name'] ?? '',
            'work_type'        => $job['work_type'] ?? '',
            'job_type'         => $job['job_type'] ?? '',
            'salary_min'       => $job['salary_min'],
            'salary_max'       => $job['salary_max'],
            'experience_min'   => $job['experience_min'] ?? 0,
            'experience_max'   => $job['experience_max'] ?? null,
            'city'             => $job['city'] ?? '',
            'state'            => $job['state'] ?? '',
            'is_featured'      => (bool)($job['is_featured'] ?? false),
            'is_urgent'        => (bool)($job['is_urgent'] ?? false),
            'is_walk_in'       => (bool)($job['is_walk_in'] ?? false),
            'skills'           => $job['skills'] ?? ($job['skills_required'] ?? ''),
            'created_at'       => $job['created_at'],
            'deadline'         => $job['deadline'] ?? null,
        ], $rawJobs);

        $meta = $this->paginationMeta($total, $page, $perPage);
        $meta['filters'] = $filters;
        return ['jobs' => $prunedJobs, 'meta' => $meta];
    }

    /**
     * Enforce recruiter subscription job posting quota on publish/activation transitions.
     *
     * @param array<string, mixed>|null $existingJob
     */
    private function assertRecruiterSubscriptionQuotaForJob(int $userId, ?array $existingJob = null): bool {
        if (!class_exists('RecruiterSubscriptionService') && defined('APP_PATH') && file_exists(APP_PATH . '/Services/RecruiterSubscriptionService.php')) {
            require_once APP_PATH . '/Services/RecruiterSubscriptionService.php';
        }
        if (!class_exists('RecruiterSubscriptionService')) {
            return true;
        }
        $quota = \RecruiterSubscriptionService::getSubscriptionQuota($userId);
        if (($quota['limit_jobs'] ?? null) === null) {
            return true;
        }
        if (
            $existingJob !== null
            && !empty($quota['has_active_sub'])
            && !empty($quota['sub']['starts_at'])
            && !empty($existingJob['created_at'])
            && strtotime((string)$existingJob['created_at']) >= strtotime((string)$quota['sub']['starts_at'])
        ) {
            return true;
        }
        if ((int)($quota['used_jobs'] ?? 0) >= (int)$quota['limit_jobs']) {
            $planName = (string)($quota['plan_name'] ?? 'Free Starter');
            $limitJobs = (int)$quota['limit_jobs'];
            $this->respondForbidden("Your current plan ({$planName}) limit is {$limitJobs} job postings. Please upgrade your plan to publish or renew more jobs.");
            return false;
        }
        return true;
    }

    /**
     * Get a single job by ID
     * GET /api/v1/jobs/{id}
     */
    public function show(string|int $id): void {
        $jobId = (int)$id;
        if ($jobId <= 0) {
            $this->respondNotFound('Invalid job identifier');
            return;
        }

        try {
            $job = class_exists('Cache') ? \Cache::remember("api:v1:job:detail:{$jobId}", 120, function() use ($jobId) {
                $jobModel = new Job();
                $j = $jobModel->findById($jobId);
                return ($j && ($j['status'] ?? '') === 'active') ? $j : null;
            }, ['jobs', "job_{$jobId}", 'api']) : null;

            if (!$job) {
                $jobModel = new Job();
                $job = $jobModel->findById($jobId);
            }

            if (!$job) {
                $this->respondNotFound("Job #{$jobId} not found");
                return;
            }

            // Enforce live company, recruiter, deadline, and seeker block visibility dynamically
            $user = $this->getAuthenticatedUser();
            $isOwner = $user && (($user['role'] === 'admin') || ((int)($job['recruiter_id'] ?? 0) === (int)$user['id']));
            $deadlinePassed = !empty($job['deadline']) && strtotime((string)$job['deadline'] . ' 23:59:59') < time();
            $isPubliclyVisible = (($job['status'] ?? '') === 'active')
                && ((int)($job['company_is_active'] ?? 1) === 1)
                && !in_array($job['company_status'] ?? '', ['rejected', 'suspended', 'inactive', 'pending'], true)
                && (($job['company_document_status'] ?? '') !== 'rejected')
                && (($job['recruiter_status'] ?? 'active') === 'active')
                && !$deadlinePassed;

            if (!$isPubliclyVisible && !$isOwner) {
                $this->respondNotFound("Job #{$jobId} is no longer available");
                return;
            }

            if (!$isOwner && $user && ($user['role'] ?? '') === 'jobseeker' && !empty($job['company_id'])) {
                $blkStmt = getDB()->prepare('SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1');
                $blkStmt->execute([(int)$user['id'], (int)$job['company_id']]);
                if ($blkStmt->fetchColumn()) {
                    $this->respondNotFound("Job #{$jobId} is no longer available");
                    return;
                }
            }

            if ($user) {
                $this->respondSuccess($job, 'Job details retrieved');
                return;
            }

            $this->respondCached($job, 120, 'Job details retrieved', [], 240);
        } catch (Throwable $e) {
            $this->respondServerError('Failed to retrieve job', $e);
        }
    }

    /**
     * Create a new job listing
     * POST /api/v1/jobs
     */
    public function store(): void {
        $user = $this->requireAuthenticatedUser(['recruiter', 'admin']);
        if (!$this->requireAbility('jobs:write')) {
            return;
        }
        if ($user['role'] === 'admin' && class_exists('\AdminScopeService') && !\AdminScopeService::canAccessModule('jobs', (int)$user['id'])) {
            $this->respondForbidden('Your admin role does not have access to create jobs.');
            return;
        }
        $body = $this->getJsonBody();

        $errors = [];
        if (empty($body['title']) || strlen(trim($body['title'])) < 3) {
            $errors['title'] = 'Job title is required and must be at least 3 characters.';
        }
        if (empty($body['description']) || strlen(trim($body['description'])) < 20) {
            $errors['description'] = 'Job description is required and must be at least 20 characters.';
        }
        if (empty($body['category_id']) || (int)$body['category_id'] <= 0) {
            $errors['category_id'] = 'A valid category_id is required.';
        }

        if (!empty($errors)) {
            $this->respondValidationError($errors);
            return;
        }

        try {
            $jobModel = new Job();
            $companyModel = new \Company();
            $isKycApproved = true;

            // Security: Never trust client-supplied company_id for recruiters.
            // Enforce server-side ownership: recruiters can ONLY post under their own registered company.
            if ($user['role'] === 'admin') {
                $companyId = !empty($body['company_id']) ? (int)$body['company_id'] : null;
                if (!$companyId) {
                    $companyId = $companyModel->getDefaultCompanyId();
                }
            } else {
                $elig = $companyModel->checkRecruiterPostingEligibility((int)$user['id']);
                if (empty($elig['allowed'])) {
                    $this->respondForbidden((string)$elig['error']);
                    return;
                }
                $companyId = (int)$elig['company_id'];
                $isKycApproved = (bool)$elig['kyc_approved'];
            }

            // Security: Enforce status on the server. Non-admins cannot self-activate unapproved jobs.
            $initialStatus = 'active';
            if ($user['role'] !== 'admin') {
                if (!$isKycApproved) {
                    $initialStatus = 'draft';
                } elseif (function_exists('getSetting') && getSetting('require_job_approval', '1') === '1') {
                    $initialStatus = 'pending_review';
                } elseif (!empty($body['action']) && $body['action'] === 'draft') {
                    $initialStatus = 'draft';
                }

                if ($initialStatus !== 'draft' && !$this->assertRecruiterSubscriptionQuotaForJob((int)$user['id'])) {
                    return;
                }
            }

            $this->applyPayloadFieldAliases($body);
            $workType = $this->normalizeWorkType((string)($body['work_type'] ?? 'onsite')) ?? 'onsite';
            $jobType = $this->normalizeJobType((string)($body['job_type'] ?? 'full_time')) ?? 'full_time';

            // A11-BUG-04: Reject negative salary & past deadlines instead of silently clamping/accepting
            $salFloor = $this->getSalaryFloor();
            if (array_key_exists('salary_min', $body) && $body['salary_min'] !== null && $body['salary_min'] !== '') {
                if (!is_numeric($body['salary_min']) || (float)$body['salary_min'] < 0 || ($salFloor > 0 && (float)$body['salary_min'] < $salFloor)) {
                    $this->respondError("Invalid salary_min. Must be a positive number >= {$salFloor}.", 422);
                    return;
                }
            }
            if (array_key_exists('salary_max', $body) && $body['salary_max'] !== null && $body['salary_max'] !== '') {
                if (!is_numeric($body['salary_max']) || (float)$body['salary_max'] < 0 || ($salFloor > 0 && (float)$body['salary_max'] < $salFloor)) {
                    $this->respondError("Invalid salary_max. Must be a positive number >= {$salFloor}.", 422);
                    return;
                }
            }
            if (!empty($body['deadline'])) {
                $dl = trim((string)$body['deadline']);
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dl) || strtotime($dl) === false || $dl < date('Y-m-d')) {
                    $this->respondError('Deadline must be a valid date (YYYY-MM-DD) today or in the future.', 422);
                    return;
                }
            }

            [$sanitizedSalMin, $sanitizedSalMax] = $this->sanitizeSalaryPair(
                $body['salary_min'] ?? null,
                $body['salary_max'] ?? null
            );

            $categoryId = (int)$body['category_id'];
            $catChk = getDB()->prepare("SELECT id FROM job_categories WHERE id = ? AND is_active = 1 LIMIT 1");
            $catChk->execute([$categoryId]);
            if (!$catChk->fetchColumn()) {
                $this->respondError('Invalid or inactive category_id.', 422);
                return;
            }
            $cleanDesc = function_exists('sanitizeHtml') ? sanitizeHtml((string)$body['description']) : strip_tags((string)$body['description']);
            $cleanReq = isset($body['requirements'])
                ? (function_exists('sanitizeHtml') ? sanitizeHtml((string)$body['requirements']) : strip_tags((string)$body['requirements']))
                : null;

            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $body['title']))) . '-' . time() . '-' . rand(100, 999);
            $data = [
                'recruiter_id'        => $user['id'],
                'company_id'          => $companyId,
                'category_id'         => $categoryId,
                'title'               => trim(strip_tags((string)$body['title'])),
                'slug'                => $slug,
                'description'         => $cleanDesc,
                'requirements'        => $cleanReq,
                'job_type'            => $jobType,
                'work_type'           => $workType,
                'experience_min'      => $body['experience_min'] ?? null,
                'experience_max'      => $body['experience_max'] ?? null,
                'salary_min'          => $sanitizedSalMin,
                'salary_max'          => $sanitizedSalMax,
                'state_id'            => $body['state_id'] ?? null,
                'district_id'         => $body['district_id'] ?? null,
                'taluka_id'           => $body['taluka_id'] ?? null,
                'village_id'          => $body['village_id'] ?? null,
                'vacancies'           => max(1, (int)($body['vacancies'] ?? 1)),
                'deadline'            => $body['deadline'] ?? null,
                'status'              => $initialStatus,
            ];

            $newJobId = $jobModel->create($data);
            $createdJob = $jobModel->findById($newJobId);
            $this->invalidateJobApiCaches($newJobId, $createdJob['slug'] ?? null);

            $this->respondCreated($createdJob, 'Job listing created successfully');
        } catch (Throwable $e) {
            $this->respondServerError('Failed to create job listing', $e);
        }
    }

    /**
     * Update an existing job listing
     * PUT /api/v1/jobs/{id}
     */
    public function update(string|int $id): void {
        $user = $this->requireAuthenticatedUser(['recruiter', 'admin']);
        if (!$this->requireAbility('jobs:write')) {
            return;
        }
        $jobId = (int)$id;

        try {
            $jobModel = new Job();
            $job = $this->authorizeJobMutation($jobModel, $user, $jobId, 'update');
            if ($job === null) {
                return;
            }

            $body = $this->getJsonBody();
            $this->applyPayloadFieldAliases($body);

            $updatableFields = [
                'title', 'description', 'requirements', 'job_type', 'work_type',
                'experience_min', 'experience_max', 'salary_min', 'salary_max',
                'state_id', 'district_id', 'taluka_id', 'village_id',
                'vacancies', 'deadline', 'status', 'category_id'
            ];

            $updateData = [];
            foreach ($updatableFields as $field) {
                if (array_key_exists($field, $body)) {
                    $updateData[$field] = $body[$field];
                }
            }

            if (empty($updateData)) {
                $this->respondError('No valid update fields provided', 400);
                return;
            }

            $salFloor = $this->getSalaryFloor();
            if (array_key_exists('salary_min', $updateData) && $updateData['salary_min'] !== null && $updateData['salary_min'] !== '') {
                if (!is_numeric($updateData['salary_min']) || (float)$updateData['salary_min'] < 0 || ($salFloor > 0 && (float)$updateData['salary_min'] < $salFloor)) {
                    $this->respondError("Invalid salary_min. Must be a positive number >= {$salFloor}.", 422);
                    return;
                }
                $updateData['salary_min'] = (float)$updateData['salary_min'];
            }
            if (array_key_exists('salary_max', $updateData) && $updateData['salary_max'] !== null && $updateData['salary_max'] !== '') {
                if (!is_numeric($updateData['salary_max']) || (float)$updateData['salary_max'] < 0 || ($salFloor > 0 && (float)$updateData['salary_max'] < $salFloor)) {
                    $this->respondError("Invalid salary_max. Must be a positive number >= {$salFloor}.", 422);
                    return;
                }
                $minCmp = isset($updateData['salary_min']) && is_numeric($updateData['salary_min'])
                    ? (float)$updateData['salary_min']
                    : (is_numeric($job['salary_min'] ?? null) ? max($salFloor, (float)$job['salary_min']) : $salFloor);
                if ((float)$updateData['salary_max'] < $minCmp) {
                    $this->respondError('Invalid salary_max. Must be greater than or equal to salary_min.', 422);
                    return;
                }
                $updateData['salary_max'] = (float)$updateData['salary_max'];
            }
            if (array_key_exists('vacancies', $updateData)) {
                if (!is_numeric($updateData['vacancies']) || (int)$updateData['vacancies'] < 1) {
                    $this->respondError('Vacancies must be a positive integer >= 1.', 422);
                    return;
                }
                $updateData['vacancies'] = (int)$updateData['vacancies'];
            }
            if (array_key_exists('category_id', $updateData)) {
                $catIdUpd = (int)$updateData['category_id'];
                $catChkUpd = getDB()->prepare("SELECT id FROM job_categories WHERE id = ? AND is_active = 1 LIMIT 1");
                $catChkUpd->execute([$catIdUpd]);
                if ($catIdUpd <= 0 || !$catChkUpd->fetchColumn()) {
                    $this->respondError('Invalid or inactive category_id.', 422);
                    return;
                }
                $updateData['category_id'] = $catIdUpd;
            }
            if (array_key_exists('description', $updateData) && $updateData['description'] !== null) {
                $updateData['description'] = function_exists('sanitizeHtml') ? sanitizeHtml((string)$updateData['description']) : strip_tags((string)$updateData['description']);
            }
            if (array_key_exists('requirements', $updateData) && $updateData['requirements'] !== null) {
                $updateData['requirements'] = function_exists('sanitizeHtml') ? sanitizeHtml((string)$updateData['requirements']) : strip_tags((string)$updateData['requirements']);
            }

            if (isset($updateData['work_type'])) {
                $normalizedWorkType = $this->normalizeWorkType((string)$updateData['work_type']);
                if ($normalizedWorkType === null) {
                    $this->respondError('Invalid work_type value. Allowed: onsite, remote, hybrid.', 422);
                    return;
                }
                $updateData['work_type'] = $normalizedWorkType;
            }
            if (isset($updateData['job_type'])) {
                $normalizedJobType = $this->normalizeJobType((string)$updateData['job_type']);
                if ($normalizedJobType === null) {
                    $this->respondError('Invalid job_type value. Allowed: full_time, part_time, contract, internship, freelance.', 422);
                    return;
                }
                $updateData['job_type'] = $normalizedJobType;
            }

            // Security: Enforce status permissions on the server. Never trust the frontend.
            if ($user['role'] !== 'admin' && isset($updateData['status'])) {
                $requestedStatus = $updateData['status'];
                $currentStatus = $job['status'];

                $allowedRecruiterStatuses = ['active', 'paused', 'closed', 'draft'];
                if (!in_array($requestedStatus, $allowedRecruiterStatuses, true)) {
                    $this->respondForbidden("Forbidden: Non-administrators cannot set job status to '{$requestedStatus}'.");
                    return;
                }

                // If recruiter attempts to activate, verify the job was not in an unapproved state and enforce plan quota
                if ($requestedStatus === 'active') {
                    if (in_array($currentStatus, ['draft', 'pending_review', 'rejected', 'removed', 'expired'], true)) {
                        $this->respondForbidden("Forbidden: Cannot activate a job with status '{$currentStatus}'. It must be reviewed and approved by an administrator first.");
                        return;
                    }
                    if ($currentStatus !== 'active' && !$this->assertRecruiterSubscriptionQuotaForJob((int)$user['id'], $job)) {
                        return;
                    }
                }
            }

            // A12-BUG-04: Validate deadline format & non-past date on PUT
            if (array_key_exists('deadline', $updateData) && $updateData['deadline'] !== null && $updateData['deadline'] !== '') {
                $dl = trim((string)$updateData['deadline']);
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dl) || strtotime($dl) === false || $dl < date('Y-m-d')) {
                    $this->respondError('Deadline must be a valid date (YYYY-MM-DD) today or in the future.', 422);
                    return;
                }
                $updateData['deadline'] = $dl;
            }
            if (array_key_exists('title', $updateData)) {
                $updateData['title'] = trim(strip_tags((string)$updateData['title']));
            }

            // A12-BUG-01: Major edit on active job triggers admin re-review when require_job_approval is enabled
            $requireApproval = function_exists('getSetting') && getSetting('require_job_approval', '1') === '1';
            $isMajorChange = (array_key_exists('title', $updateData) && trim((string)$updateData['title']) !== trim((string)($job['title'] ?? '')))
                || (array_key_exists('category_id', $updateData) && (int)$updateData['category_id'] !== (int)($job['category_id'] ?? 0));
            if ($user['role'] !== 'admin' && ($job['status'] ?? '') === 'active' && $requireApproval && $isMajorChange && !isset($updateData['status'])) {
                $updateData['status'] = 'pending_review';
            }

            $jobModel->update($jobId, $updateData);

            // A12-BUG-02: Cascade status change to ad bookings / featured flag
            if (isset($updateData['status']) && $updateData['status'] !== ($job['status'] ?? '')) {
                if (\class_exists('AdMarketplaceService') || (defined('APP_PATH') && file_exists(APP_PATH . '/Services/AdMarketplaceService.php'))) {
                    require_once APP_PATH . '/Services/AdMarketplaceService.php';
                    \AdMarketplaceService::cascadeJobStateChange($jobId, (string)$updateData['status']);
                }
            }

            $updatedJob = $jobModel->findById($jobId);
            $this->invalidateJobApiCaches($jobId, $updatedJob['slug'] ?? null);

            $this->respondSuccess($updatedJob, 'Job listing updated successfully');
        } catch (Throwable $e) {
            $this->respondServerError('Failed to update job listing', $e);
        }
    }

    /**
     * Delete or close a job listing
     * DELETE /api/v1/jobs/{id}
     */
    public function destroy(string|int $id): void {
        $user = $this->requireAuthenticatedUser(['recruiter', 'admin']);
        if (!$this->requireAbility('jobs:delete')) {
            return;
        }
        $jobId = (int)$id;

        try {
            $jobModel = new Job();
            $job = $this->authorizeJobMutation($jobModel, $user, $jobId, 'delete', true);
            if ($job === null) {
                return;
            }

            // A12-BUG-02: Soft-delete consistently with web ('removed' + deleted_at) and cascade ad cancellation
            $jobModel->update($jobId, [
                'status'      => 'removed',
                'is_featured' => 0,
                'deleted_at'  => date('Y-m-d H:i:s'),
            ]);
            if (\class_exists('AdMarketplaceService') || (defined('APP_PATH') && file_exists(APP_PATH . '/Services/AdMarketplaceService.php'))) {
                require_once APP_PATH . '/Services/AdMarketplaceService.php';
                \AdMarketplaceService::cascadeJobStateChange($jobId, 'removed');
            }
            $this->invalidateJobApiCaches($jobId, $job['slug'] ?? null);

            $this->respondSuccess(['id' => $jobId, 'status' => 'removed'], 'Job listing removed successfully');
        } catch (Throwable $e) {
            $this->respondServerError('Failed to delete job listing', $e);
        }
    }

    /**
     * List job categories
     * GET /api/v1/jobs/categories
     */
    public function categories(): void {
        try {
            $fetchCategories = static fn(): array => (new \Category())->getActiveApiList();
            $categories = class_exists('Cache')
                ? \Cache::remember('api:v1:jobs:categories:all', 600, $fetchCategories, ['categories', 'jobs', 'api'])
                : $fetchCategories();

            $this->respondCached($categories, 600, 'Job categories retrieved', [], 1200);
        } catch (Throwable $e) {
            $this->respondServerError('Failed to fetch categories', $e);
        }
    }

    /**
     * Fetch a job row and verify admin scope or recruiter ownership for API mutations.
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed>|null
     */
    private function authorizeJobMutation(Job $jobModel, array $user, int $jobId, string $actionLabel, bool $useFind = false): ?array {
        $job = $useFind ? $jobModel->find($jobId) : $jobModel->findById($jobId);
        if (!$job) {
            $this->respondNotFound("Job #{$jobId} not found");
            return null;
        }

        $isAllowed = false;
        if ($user['role'] === 'admin') {
            $moduleOk = !class_exists('\AdminScopeService')
                || \AdminScopeService::canAccessModule('jobs', (int)$user['id']);
            $entityOk = !class_exists('\AdminScopeService')
                || \AdminScopeService::canAccessEntity('jobs', $jobId, (int)$user['id']);
            $isAllowed = $moduleOk && $entityOk;
        } elseif ((int)$job['recruiter_id'] === $user['id']) {
            $isAllowed = true;
        } elseif (!empty($job['company_id']) && class_exists('TeamAccessService')) {
            $isAllowed = \TeamAccessService::canAccessCompanyResource((int)$user['id'], (int)$job['recruiter_id'], (int)$job['company_id'], 'manage_jobs');
        }

        if (!$isAllowed) {
            $this->respondForbidden("You do not have permission to {$actionLabel} Job #{$jobId}");
            return null;
        }

        return $job;
    }

    /**
     * Map API v1 payload field aliases (min_salary, max_salary, application_deadline) in-place.
     *
     * @param array<string, mixed> $body
     */
    private function applyPayloadFieldAliases(array &$body): void {
        foreach ([
            'min_salary'           => 'salary_min',
            'max_salary'           => 'salary_max',
            'application_deadline' => 'deadline',
        ] as $alias => $canonical) {
            if (isset($body[$alias]) && !isset($body[$canonical])) {
                $body[$canonical] = $body[$alias];
            }
        }
    }

    private function getSalaryFloor(): float {
        return max(0.0, (float)(function_exists('getSetting') ? getSetting('min_job_salary', '10000') : 10000));
    }

    /**
     * @return array{0: ?float, 1: ?float}
     */
    private function sanitizeSalaryPair(mixed $rawMin, mixed $rawMax): array {
        $salFloor = $this->getSalaryFloor();
        $minVal = ($rawMin !== null && $rawMin !== '' && is_numeric($rawMin))
            ? max($salFloor, (float)$rawMin)
            : null;
        $maxVal = ($rawMax !== null && $rawMax !== '' && is_numeric($rawMax))
            ? max($minVal ?? $salFloor, (float)$rawMax)
            : null;
        return [$minVal, $maxVal];
    }

    private function invalidateJobApiCaches(int $jobId, ?string $slug): void {
        if (class_exists('\CacheInvalidator')) {
            \CacheInvalidator::onJobMutated($jobId, $slug);
        }
        if (class_exists('Cache')) {
            \Cache::forgetTag('jobs');
            \Cache::forgetTag('api');
        }
    }

    /**
     * Normalize client work_type input/aliases to a valid database enum value.
     */
    private function normalizeWorkType(string $raw): ?string {
        $value = strtolower(trim($raw));
        if (in_array($value, ['in_office', 'on_site', 'office'], true)) {
            $value = 'onsite';
        }
        return in_array($value, ['onsite', 'remote', 'hybrid'], true) ? $value : null;
    }

    /**
     * Normalize client job_type input to a valid database enum value.
     */
    private function normalizeJobType(string $raw): ?string {
        $value = strtolower(trim($raw));
        return in_array($value, ['full_time', 'part_time', 'contract', 'internship', 'freelance'], true) ? $value : null;
    }
}
