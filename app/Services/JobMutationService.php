<?php
declare(strict_types=1);

/**
 * Shared Job Mutation, Validation, Location Normalization & Soft-Delete Cascade Service.
 * Eliminates repeated job form parsing, validation, and soft-delete cascade code across Admin and Recruiter traits.
 */
class JobMutationService {

    /**
     * Validate common rich-text job field lengths, salary range, deadline, work type, and job type.
     *
     * @param callable $input Fn(string $key, mixed $default = null, bool $raw = false): mixed
     * @param array<string, mixed> $options Keys: check_lengths, check_non_negative_salary, validate_enums, default_work_type, default_job_type
     * @return array{ok: bool, error: string, deadline: ?string, work_type: string, job_type: string}
     */
    public static function validateJobFormInputs(callable $input, array $options = []): array {
        if (!empty($options['check_lengths'])) {
            $descVal = trim(strip_tags((string)$input('description', '')));
            if ($descVal !== '' && mb_strlen($descVal) < 20) {
                // A11-BUG-10: Match API v1 minimum description length
                return ['ok' => false, 'error' => 'Description must be at least 20 characters.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
            }
            $limits = [
                'description'      => [10000, 'Description'],
                'requirements'     => [5000,  'Requirements'],
                'responsibilities' => [5000,  'Responsibilities'],
                'benefits'         => [3000,  'Benefits'],
            ];
            foreach ($limits as $field => [$max, $label]) {
                if (mb_strlen((string)$input($field, '')) > $max) {
                    return ['ok' => false, 'error' => "{$label} cannot exceed " . number_format($max) . ' characters.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
                }
            }
        }

        $rawSalMin = $input('salary_min');
        $rawSalMax = $input('salary_max');
        $salFloor = max(0.0, (float)(function_exists('getSetting') ? getSetting('min_job_salary', 10000) : 10000));
        $salMaxCap = 100000000.0;
        if (!empty($options['check_non_negative_salary'])) {
            foreach ([$rawSalMin, $rawSalMax] as $val) {
                if ($val !== null && $val !== '') {
                    if (!is_numeric($val)) {
                        return ['ok' => false, 'error' => 'Salary must be a valid number.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
                    }
                    if ((float)$val < 0) {
                        return ['ok' => false, 'error' => 'Salary cannot be negative.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
                    }
                    // A11-BUG-07: Reject absurd numeric overflows before hitting DB
                    if ((float)$val > $salMaxCap) {
                        return ['ok' => false, 'error' => 'Salary exceeds the maximum allowed value.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
                    }
                    // A11-BUG-06: Reject below-floor salaries explicitly instead of silently clamping
                    if ($salFloor > 0 && (float)$val < $salFloor) {
                        return ['ok' => false, 'error' => 'Salary must be at least ' . number_format($salFloor) . '.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
                    }
                }
            }
        }
        if ($rawSalMin !== null && $rawSalMin !== '' && $rawSalMax !== null && $rawSalMax !== '') {
            if ((float)$rawSalMin > (float)$rawSalMax) {
                return ['ok' => false, 'error' => 'Minimum salary cannot exceed maximum salary.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
            }
        }

        // A11-BUG-06: Validate experience bounds explicitly instead of silently clamping
        $rawExpMin = $input('experience_min');
        $rawExpMax = $input('experience_max');
        if ($rawExpMin !== null && $rawExpMin !== '' && (!is_numeric($rawExpMin) || (float)$rawExpMin < 0 || (float)$rawExpMin > 70)) {
            return ['ok' => false, 'error' => 'Minimum experience must be between 0 and 70 years.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
        }
        if ($rawExpMax !== null && $rawExpMax !== '' && (!is_numeric($rawExpMax) || (float)$rawExpMax < 0 || (float)$rawExpMax > 70)) {
            return ['ok' => false, 'error' => 'Maximum experience must be between 0 and 70 years.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
        }
        if ($rawExpMin !== null && $rawExpMin !== '' && $rawExpMax !== null && $rawExpMax !== '' && (float)$rawExpMin > (float)$rawExpMax) {
            return ['ok' => false, 'error' => 'Minimum experience cannot exceed maximum experience.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
        }

        // Validate vacancies as a positive whole integer within [1, 10000] (BUG-A11-03 / BUG-A11-04)
        $rawVacancies = $input('vacancies', '1');
        if ($rawVacancies !== null && trim((string)$rawVacancies) !== '') {
            $vacStr = trim((string)$rawVacancies);
            if (!preg_match('/^\d+$/', $vacStr)) {
                return ['ok' => false, 'error' => 'Vacancies must be a whole number of at least 1.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
            }
            $vacInt = (int)$vacStr;
            if ($vacInt < 1 || $vacInt > 10000) {
                return ['ok' => false, 'error' => 'Vacancies must be between 1 and 10,000.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
            }
        }

        $rawDeadline = trim((string)$input('deadline', ''));
        $deadlineVal = null;
        if ($rawDeadline !== '') {
            $dTime = strtotime($rawDeadline);
            if ($dTime === false || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDeadline)) {
                return ['ok' => false, 'error' => 'Invalid deadline format. Please use YYYY-MM-DD.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
            }
            if ($dTime < strtotime(date('Y-m-d'))) {
                return ['ok' => false, 'error' => 'Application deadline cannot be in the past.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
            }
            $deadlineVal = $rawDeadline;
        }

        $workType = (string)($options['default_work_type'] ?? 'onsite');
        $jobType = (string)($options['default_job_type'] ?? 'full_time');
        if (!empty($options['validate_enums'])) {
            $rawWorkType = trim((string)$input('work_type', ''));
            if ($rawWorkType !== '' && !in_array($rawWorkType, ['onsite', 'remote', 'hybrid'], true)) {
                return ['ok' => false, 'error' => 'Invalid work type selected. Allowed: onsite, remote, hybrid.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
            }
            if ($rawWorkType !== '') {
                $workType = $rawWorkType;
            }

            $rawJobType = trim((string)$input('job_type', ''));
            if ($rawJobType !== '' && !in_array($rawJobType, ['full_time', 'part_time', 'contract', 'internship', 'freelance'], true)) {
                return ['ok' => false, 'error' => 'Invalid job type selected.', 'deadline' => null, 'work_type' => '', 'job_type' => ''];
            }
            if ($rawJobType !== '') {
                $jobType = $rawJobType;
            }
        }

        return ['ok' => true, 'error' => '', 'deadline' => $deadlineVal, 'work_type' => $workType, 'job_type' => $jobType];
    }

    /**
     * Extract normalized skills JSON and hierarchical location fields from job form inputs.
     *
     * @param callable $input
     * @return array{skills: ?string, state_id: ?int, district_id: ?int, taluka_id: ?int, village_id: ?int, location_text: string, pincode: string, city: ?string}
     */
    public static function extractLocationAndSkills(callable $input): array {
        $rawSkills = $input('skills_required');
        $skills = $rawSkills ? json_encode(array_map('trim', explode(',', (string)$rawSkills))) : null;

        $parseId = static function ($val): ?int {
            return ($val && is_numeric($val) && (int)$val > 0) ? (int)$val : null;
        };

        $stateId    = $parseId($input('job_state_id'));
        $districtId = $parseId($input('job_district_id'));
        $talukaId   = $parseId($input('job_taluka_id'));
        $villageId  = $parseId($input('job_village_id'));

        $customState    = trim((string)$input('job_state_custom', ''));
        $customDistrict = trim((string)$input('job_district_custom', ''));
        $customTaluka   = trim((string)$input('job_taluka_custom', ''));
        $customVillage  = trim((string)$input('job_village_custom', ''));
        $villageText    = trim((string)$input('job_village_text', '')) ?: $customVillage;

        $locationText = trim((string)$input('location_text', ''));
        if ($locationText === '') {
            $locationText = implode(', ', array_filter([$villageText, $customTaluka, $customDistrict, $customState]));
        }

        $pincode = preg_replace('/[^0-9]/', '', (string)$input('job_pincode', ''));
        $city = $villageText ?: ($customTaluka ?: null);

        return [
            'skills'        => $skills !== false ? $skills : null,
            'state_id'      => $stateId,
            'district_id'   => $districtId,
            'taluka_id'     => $talukaId,
            'village_id'    => $villageId,
            'location_text' => $locationText,
            'pincode'       => (string)$pincode,
            'city'          => $city,
        ];
    }

    /**
     * Soft-delete a job while preserving candidate applications and cascading ad/cache/notification/SEO updates.
     *
     * @param array<string, mixed> $job
     * @param array<string, mixed> $options Keys: invalidate_match, seo_target_full_job, log_with_apps, log_empty, log_action_apps, log_action_empty
     * @return bool True if job has existing active applications
     */
    public static function softDeleteAndCascade(Job $jobModel, int $jobId, array $job, array $options = []): bool {
        $db = getDB();
        $appCountStmt = $db->prepare("SELECT COUNT(*) FROM job_applications WHERE job_id = ? AND deleted_at IS NULL");
        $appCountStmt->execute([$jobId]);
        $hasApps = ((int)$appCountStmt->fetchColumn()) > 0;

        $jobModel->update($jobId, ['status' => 'removed']);
        $jobModel->delete($jobId);

        $svcDir = __DIR__;
        $coreDir = dirname(__DIR__) . '/Core';

        if (class_exists('AdMarketplaceService') || file_exists($svcDir . '/AdMarketplaceService.php')) {
            require_once $svcDir . '/AdMarketplaceService.php';
            AdMarketplaceService::cascadeJobStateChange($jobId, 'removed');
        }

        if ($hasApps && !empty($options['log_action_apps'])) {
            logActivity((string)$options['log_action_apps'], (string)($options['log_desc_apps'] ?? "Job #{$jobId} archived"), 'job', $jobId);
        } elseif (!$hasApps && !empty($options['log_action_empty'])) {
            logActivity((string)$options['log_action_empty'], (string)($options['log_desc_empty'] ?? "Job #{$jobId} deleted"), 'job', $jobId);
        }

        if (!empty($job['slug'])) {
            try {
                $db->prepare("DELETE FROM notifications WHERE link LIKE ?")->execute(['%/jobs/' . $job['slug']]);
            } catch (\Throwable $e) {
                error_log('[JobMutationService] Notification cleanup skipped for job #' . $jobId . ': ' . $e->getMessage());
            }
        }

        self::invalidateJobCaches($jobId, $job['slug'] ?? null);

        if (!empty($options['invalidate_match']) && class_exists('JobMatchService')) {
            JobMatchService::invalidateJob($jobId);
        }

        if (class_exists('SeoService')) {
            try {
                \SeoService::onJobChanged(!empty($options['seo_target_full_job']) ? $job : $jobId, 'delete');
            } catch (\Throwable $e) {
                error_log('[JobMutationService] SeoService::onJobChanged failed for job #' . $jobId . ': ' . $e->getMessage());
            }
        }

        return $hasApps;
    }

    /**
     * Invalidate job listing, category count, and homepage summary caches.
     */
    public static function invalidateJobCaches(int $jobId, ?string $slug = null): void {
        $coreDir = dirname(__DIR__) . '/Core';
        if (class_exists('CacheInvalidator') || file_exists($coreDir . '/CacheInvalidator.php')) {
            require_once $coreDir . '/CacheInvalidator.php';
            CacheInvalidator::onJobMutated($jobId, $slug);
        } elseif (class_exists('Cache')) {
            Cache::forget('active_categories_with_counts');
            Cache::forget('homepage_stats_summary');
        }
    }

    /**
     * Build the normalized job create/update field array from request inputs.
     *
     * @param callable $input Fn(string $key, mixed $default = null, bool $raw = false): mixed
     * @param callable $sanitizeSalary Fn(mixed $val, mixed $min = null): ?float
     * @param callable $sanitizeExp Fn(mixed $val, mixed $min = null): ?int
     * @param callable $sanitizeUrl Fn(string $url): ?string
     * @param array<string, mixed> $locData Result from extractLocationAndSkills()
     * @return array<string, mixed>
     */
    public static function buildJobWritePayload(
        callable $input,
        callable $sanitizeSalary,
        callable $sanitizeExp,
        callable $sanitizeUrl,
        array $locData,
        string $workType,
        string $jobType,
        ?string $clientCompanyName = null
    ): array {
        return [
            'client_company_name' => $clientCompanyName,
            'title'               => trim(strip_tags((string)$input('title'))),
            'description'         => $input('description', null, true),
            'requirements'        => $input('requirements', null, true),
            'responsibilities'    => $input('responsibilities', null, true),
            'category_id'         => $input('category_id') ?: null,
            'location_text'       => $locData['location_text'] ?: null,
            'city'                => $locData['city'] ?: null,
            'pincode'             => $locData['pincode'] ?: null,
            'state_id'            => $locData['state_id'],
            'district_id'         => $locData['district_id'],
            'taluka_id'           => $locData['taluka_id'],
            'village_id'          => $locData['village_id'],
            'salary_min'          => $sanitizeSalary($input('salary_min')),
            'salary_max'          => $sanitizeSalary($input('salary_max'), $input('salary_min')),
            'experience_min'      => $sanitizeExp($input('experience_min')),
            'experience_max'      => $sanitizeExp($input('experience_max'), $input('experience_min')),
            'work_type'           => $workType,
            'job_type'            => $jobType,
            'skills_required'     => $locData['skills'],
            'qualification'       => $input('qualification'),
            'vacancies'           => max(1, min(10000, (int)($input('vacancies', 1) ?: 1))),
            'deadline'            => $input('deadline') ?: null,
            'is_urgent'           => $input('is_urgent', 0) ? 1 : 0,
            'is_walk_in'          => $input('is_walk_in', 0) ? 1 : 0,
            'whatsapp_number'     => $input('whatsapp_number', ''),
            'benefits'            => $input('benefits', null, true),
            'apply_url'           => $sanitizeUrl((string)$input('apply_url', '')),
        ];
    }

    /**
     * Normalize submitted screening question rows with deduplication and type/options sanitization.
     *
     * @param array<int|string, mixed> $questions
     * @return array<int, array{id: int, text: string, type: string, options_json: ?string, is_required: int, sort_order: int}>
     */
    public static function normalizeScreeningQuestions(array $questions): array {
        $allowedTypes = ['text', 'choice', 'yes_no', 'yesno', 'numeric'];
        $seenQuestions = [];
        $normalized = [];
        $sortIndex = 0;

        foreach ($questions as $q) {
            if (!is_array($q)) {
                continue;
            }
            $text = trim((string)($q['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            // A11-BUG-03: Cap question length to prevent MySQL length exception / transaction rollback
            if (mb_strlen($text) > 250) {
                $text = mb_substr($text, 0, 250);
            }
            $normKey = strtolower($text);
            if (isset($seenQuestions[$normKey])) {
                continue;
            }
            $seenQuestions[$normKey] = true;

            $rawType = (string)($q['type'] ?? '');
            $type = in_array($rawType, $allowedTypes, true) ? $rawType : 'text';
            if ($type === 'yes_no') {
                $type = 'yesno';
            }

            $optionsArr = !empty($q['options'])
                ? array_values(array_filter(array_map('trim', explode(',', (string)$q['options']))))
                : null;
            $optionsJson = (!empty($optionsArr) && $type === 'choice') ? json_encode($optionsArr) : null;

            $normalized[] = [
                'id'           => isset($q['id']) && is_numeric($q['id']) ? (int)$q['id'] : 0,
                'text'         => $text,
                'type'         => $type,
                'options_json' => $optionsJson !== false ? $optionsJson : null,
                'is_required'  => !empty($q['required']) ? 1 : 0,
                'sort_order'   => $sortIndex++,
            ];
        }

        return $normalized;
    }

    /**
     * Insert or synchronize screening questions for a job and update has_screening flag.
     *
     * @param array<int|string, mixed> $questions
     */
    public static function syncScreeningQuestions(PDO $db, int $jobId, array $questions, bool $isUpdate = false): bool {
        $normalized = self::normalizeScreeningQuestions($questions);
        if (!$isUpdate) {
            if (empty($normalized)) {
                return false;
            }
            $qStmt = $db->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, options, is_required, sort_order) VALUES (:job_id, :text, :type, :options, :req, :sort)");
            foreach ($normalized as $item) {
                $qStmt->execute([
                    'job_id'  => $jobId,
                    'text'    => $item['text'],
                    'type'    => $item['type'],
                    'options' => $item['options_json'],
                    'req'     => $item['is_required'],
                    'sort'    => $item['sort_order'],
                ]);
            }
            $db->prepare("UPDATE jobs SET has_screening = 1 WHERE id = ?")->execute([$jobId]);
            return true;
        }

        $existingRows = $db->prepare("SELECT id FROM screening_questions WHERE job_id = ?");
        $existingRows->execute([$jobId]);
        $existingIds = array_map('intval', $existingRows->fetchAll(PDO::FETCH_COLUMN));

        $submittedIds = [];
        $updQ = $db->prepare("UPDATE screening_questions SET question_text = :text, question_type = :type, options = :options, is_required = :req, sort_order = :sort WHERE id = :qid AND job_id = :job_id");
        $insQ = $db->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, options, is_required, sort_order) VALUES (:job_id, :text, :type, :options, :req, :sort)");
        $hasScreening = false;

        foreach ($normalized as $item) {
            if ($item['id'] > 0 && in_array($item['id'], $existingIds, true)) {
                $updQ->execute([
                    'text'    => $item['text'],
                    'type'    => $item['type'],
                    'options' => $item['options_json'],
                    'req'     => $item['is_required'],
                    'sort'    => $item['sort_order'],
                    'qid'     => $item['id'],
                    'job_id'  => $jobId,
                ]);
                $submittedIds[] = $item['id'];
            } else {
                $insQ->execute([
                    'job_id'  => $jobId,
                    'text'    => $item['text'],
                    'type'    => $item['type'],
                    'options' => $item['options_json'],
                    'req'     => $item['is_required'],
                    'sort'    => $item['sort_order'],
                ]);
                $submittedIds[] = (int)$db->lastInsertId();
            }
            $hasScreening = true;
        }

        $toDelete = array_diff($existingIds, $submittedIds);
        if (!empty($toDelete)) {
            $placeholders = implode(',', array_fill(0, count($toDelete), '?'));
            $delStmt = $db->prepare("DELETE FROM screening_questions WHERE job_id = ? AND id IN ({$placeholders})");
            $delStmt->execute(array_merge([$jobId], array_values($toDelete)));
        }

        $db->prepare("UPDATE jobs SET has_screening = ? WHERE id = ?")->execute([$hasScreening ? 1 : 0, $jobId]);
        return $hasScreening;
    }

    /**
     * Fetch verified companies formatted for admin job creation dropdowns.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getVerifiedCompaniesForAdminDropdown(): array {
        $db = getDB();
        $stmt = $db->query("SELECT id, name AS company_name FROM companies WHERE is_verified = 1 ORDER BY name ASC");
        return $stmt ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
    }

    /**
     * Eagerly attach company_name and recruiter_name onto paginated job rows.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public static function attachCompanyAndRecruiterNames(array &$rows): void {
        if (empty($rows)) {
            return;
        }
        $companyIds = array_values(array_filter(array_unique(array_column($rows, 'company_id'))));
        $recruiterIds = array_values(array_filter(array_unique(array_column($rows, 'recruiter_id'))));
        $companiesById = [];
        $usersById = [];
        $db = getDB();

        if (!empty($companyIds)) {
            $inComp = implode(',', array_fill(0, count($companyIds), '?'));
            $compStmt = $db->prepare("SELECT id, name FROM companies WHERE id IN ($inComp)");
            $compStmt->execute($companyIds);
            while ($c = $compStmt->fetch(\PDO::FETCH_ASSOC)) {
                $companiesById[$c['id']] = $c['name'];
            }
        }

        if (!empty($recruiterIds)) {
            $inUsers = implode(',', array_fill(0, count($recruiterIds), '?'));
            $userStmt = $db->prepare("SELECT id, full_name FROM users WHERE id IN ($inUsers)");
            $userStmt->execute($recruiterIds);
            while ($u = $userStmt->fetch(\PDO::FETCH_ASSOC)) {
                $usersById[$u['id']] = $u['full_name'];
            }
        }

        foreach ($rows as &$j) {
            $j['company_name'] = $companiesById[$j['company_id']] ?? 'Unknown Company';
            $j['recruiter_name'] = $usersById[$j['recruiter_id']] ?? 'Unknown';
        }
        unset($j);
    }

    /**
     * Approve a pending/draft job inside a transaction, notify recruiter, audit, invalidate caches, and auto-index.
     *
     * @param array<string, mixed> $job
     * @return array{ok: bool, error?: string}
     */
    public static function approveJobByAdmin(Job $jobModel, int $jobId, array $job, int $adminUserId): array {
        $db = getDB();
        $db->beginTransaction();
        try {
            $jobModel->update($jobId, [
                'status'           => 'active',
                'approved_by'      => $adminUserId,
                'approved_at'      => date('Y-m-d H:i:s'),
                'rejection_reason' => null,
                'rejected_at'      => null
            ]);
            if (!empty($job['recruiter_id'])) {
                (new Notification())->send((int)$job['recruiter_id'], 'Job Approved', '"' . $job['title'] . '" has been approved and is now live!', 'system', url('/recruiter/jobs'), 'fa-check-circle');
            }
            \App\Services\AuditService::logAdminAction(
                'job_approved',
                "Job #{$jobId} (\"{$job['title']}\") approved by admin #" . $adminUserId,
                'job',
                $jobId,
                ['status' => $job['status']],
                ['status' => 'active', 'approved_by' => $adminUserId]
            );
            $db->commit();
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onJobMutated($jobId, $job['slug'] ?? null);
            }

            try {
                if (class_exists('SeoService') && !empty($job['slug'])) {
                    SeoService::autoIndexUrl(url('/jobs/' . $job['slug']), 'job', $job['title'] ?? 'Job Vacancy');
                }
            } catch (\Throwable $e) {
                error_log("[AdminJobTrait::approveJob]: AutoIndex failed: " . $e->getMessage());
            }
            return ['ok' => true];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Failed approving job #{$jobId}: " . $e->getMessage());
            return ['ok' => false, 'error' => 'Failed to approve job: ' . $e->getMessage()];
        }
    }

    /**
     * Reject a job listing inside a transaction, cascade ad pauses, notify recruiter & applicants, and audit.
     *
     * @param array<string, mixed> $job
     * @return array{ok: bool, error?: string}
     */
    public static function rejectJobByAdmin(Job $jobModel, int $jobId, array $job, string $reason, int $adminUserId): array {
        $db = getDB();
        $db->beginTransaction();
        try {
            $jobModel->update($jobId, [
                'status'           => 'rejected',
                'rejection_reason' => $reason,
                'rejected_at'      => date('Y-m-d H:i:s')
            ]);
            AdMarketplaceService::cascadeJobStateChange($jobId, 'rejected');

            if (!empty($job['recruiter_id'])) {
                (new Notification())->send(
                    (int)$job['recruiter_id'],
                    'Job Listing Rejected',
                    'Your job "' . $job['title'] . '" was rejected by admin. Reason: ' . $reason,
                    'system',
                    url('/recruiter/jobs'),
                    'fa-times-circle'
                );
            }

            $appsStmt = $db->prepare("SELECT jobseeker_id FROM job_applications WHERE job_id = ?");
            $appsStmt->execute([$jobId]);
            $candidateIds = $appsStmt->fetchAll(\PDO::FETCH_COLUMN);
            $notif = new Notification();
            foreach ($candidateIds as $cId) {
                $notif->send(
                    (int)$cId,
                    'Application Update',
                    'The job listing "' . $job['title'] . '" is no longer available.',
                    'system',
                    url('/seeker/applications'),
                    'fa-info-circle'
                );
            }

            \App\Services\AuditService::logAdminAction(
                'job_rejected',
                "Job #{$jobId} (\"{$job['title']}\") rejected by admin #" . $adminUserId . ". Reason: {$reason}",
                'job',
                $jobId,
                ['status' => $job['status']],
                ['status' => 'rejected', 'rejection_reason' => $reason]
            );
            $db->commit();
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onJobMutated($jobId, $job['slug'] ?? null);
            }
            return ['ok' => true];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Failed rejecting job #{$jobId}: " . $e->getMessage());
            return ['ok' => false, 'error' => 'Failed to reject job: ' . $e->getMessage()];
        }
    }

    /**
     * Resolve company and preferred active recruiter user ID for admin job posting.
     *
     * @return array<string, mixed>|null
     */
    public static function resolveCompanyWithRecruiterForAdminPost(int $companyId): ?array {
        $db = getDB();
        $compStmt = $db->prepare("
            SELECT c.id, COALESCE(u.id, 0) AS recruiter_user_id
            FROM companies c
            LEFT JOIN recruiter_profiles rp ON rp.company_id = c.id
            LEFT JOIN users u ON u.id = rp.user_id AND u.status != 'deleted'
            WHERE c.id = :cid
            ORDER BY (u.id IS NOT NULL) DESC, rp.id DESC
            LIMIT 1
        ");
        $compStmt->execute(['cid' => $companyId]);
        $row = $compStmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Check whether the company already received a job with this title within the past 24 hours.
     */
    public static function hasRecentCompanyDuplicateJob(int $companyId, string $cleanTitle): bool {
        $db = getDB();
        $dupStmt = $db->prepare("SELECT id FROM jobs WHERE company_id = ? AND title = ? AND created_at >= (NOW() - INTERVAL 24 HOUR) LIMIT 1");
        $dupStmt->execute([$companyId, $cleanTitle]);
        return (bool)$dupStmt->fetch();
    }
}
