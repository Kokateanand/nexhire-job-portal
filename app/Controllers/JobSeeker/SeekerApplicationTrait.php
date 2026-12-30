<?php
/**
 * NexHire - Job Seeker Application & Saved Jobs Trait
 * Handles applications listing, applying, external apply, withdrawal, and saved jobs.
 */
trait SeekerApplicationTrait {

    public function applications(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $page = max(1, min(1000000, (int) ($this->input('page') ?? 1)));
        $appModel = new Application();
        $apps = $appModel->getBySeeker(Session::userId(), $page);
        $this->view('jobseeker.applications', ['pageTitle' => 'My Applications', 'applications' => $apps], 'dashboard');
    }


    public function withdrawApplication(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!Session::isLoggedIn()) return;
        if (!$this->validateCsrf()) return;
        
        $appId = (int) $id;
        $reason = trim((string)$this->input('withdrawal_reason', 'No longer interested in this position'));
        $notes = trim((string)$this->input('withdrawal_notes', ''));

        $service = new ApplicationService();
        $res = $service->withdraw($appId, (int)Session::userId(), $reason, $notes);

        if (!$res['success']) {
            $this->flash('error', $res['error']);
        } else {
            $this->flash('success', $res['message']);
        }
        $this->redirect(url('/seeker/applications'));
    }


    public function applyJob(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!Session::isLoggedIn()) return;
        if (!$this->validateCsrf()) return;
        if (!RateLimiter::acquireConcurrencySlot('upload', 6)) {
            RateLimiter::respond503(3, 'Application upload queue is temporarily busy. Please retry in a moment.');
            return;
        }

        // Bot traps & Anti-Bot CAPTCHA Verification BEFORE applying or calling AI cover letter generator
        $botCheck = CaptchaService::checkBotTraps('job_apply', 2);
        if (!$botCheck['success']) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $botCheck['error']], 400);
                return;
            }
            $this->flash('error', $botCheck['error']);
            $this->back();
            return;
        }
        $verifyResult = CaptchaService::verify(CaptchaService::extractTokenFromRequest());
        if (!$verifyResult['success']) {
            $err = $verifyResult['error'] ?? 'Security verification failed. Please complete the CAPTCHA.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], 400);
                return;
            }
            $this->flash('error', $err);
            $this->back();
            return;
        }
        
        // Rate limit job applications per user (A07-BUG-11) to avoid blocking legitimate users behind shared NAT/campus IPs
        $applyRateKey = 'apply_job_u_' . (int)Session::userId();
        if (!RateLimiter::check($applyRateKey, 10, 60) || !RateLimiter::check('apply_job_ip_' . RateLimiter::getClientIp(), 60, 60)) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Too many job applications. Please wait a minute before applying again.'], 429);
                return;
            }
            $this->flash('error', 'Too many job applications. Please wait a minute before applying again.');
            $this->back();
            return;
        }
        
        $jobId = (int) $id;
        $userId = Session::userId();

        $eligibility = $this->validateSeekerJobEligibility($jobId, $userId);
        if (!$eligibility['success']) {
            $this->respondWith(false, (string) ($eligibility['error'] ?? 'Job posting is not available.'), [], null, (int) ($eligibility['status'] ?? 400));
            return;
        }
        $job = $eligibility['job'];
        $jobModel = new Job();

        $existingStatus = $this->getExistingApplicationStatus($jobId, $userId);
        if ($existingStatus !== null) {
            $dupMsg = $existingStatus === 'withdrawn'
                ? 'You have previously withdrawn your application for this job and cannot reapply.'
                : 'You have already applied for this job.';
            $this->respondWith(false, $dupMsg, [], null, 400);
            return;
        }
        
        $profileModel = new Profile();
        $profile = $profileModel->getByUserId($userId);
        $resumePath = $profile['resume_path'] ?? null;
        
        // Check if an existing candidate resume was selected via input
        $selectedResume = trim((string)$this->input('resume_path', ''));
        if (!empty($selectedResume)) {
            $resumePath = $selectedResume;
        }

        // Handle direct resume upload in modal
        /** @var string|null $newlyUploadedResumePath */
        $newlyUploadedResumePath = null;
        $cleanupUploadedResume = static function() use (&$newlyUploadedResumePath): void {
            if (!empty($newlyUploadedResumePath)) {
                FileManager::delete($newlyUploadedResumePath);
                $newlyUploadedResumePath = null;
            }
        };
        $uploadedResume = $this->file('resume');
        if ($uploadedResume && !empty($uploadedResume['name'])) {
            if ($uploadedResume['error'] === UPLOAD_ERR_OK) {
                $maxResume = function_exists('getMaxResumeBytes') ? getMaxResumeBytes() : MAX_RESUME_SIZE;
                $uploadResult = uploadFile($uploadedResume, 'resumes', ALLOWED_RESUME_TYPES, $maxResume);
                if ($uploadResult['success']) {
                    $resumePath = $uploadResult['path'];
                    $newlyUploadedResumePath = $uploadResult['path'];
                } else {
                    $this->respondWith(false, 'Resume upload failed: ' . $uploadResult['error'], [], null, 400);
                    return;
                }
            } else {
                $maxMb = function_exists('getMaxResumeMb') ? getMaxResumeMb() : 5;
                $errText = match ($uploadedResume['error']) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Resume file size exceeds the allowed limit (max {$maxMb}MB).",
                    UPLOAD_ERR_PARTIAL => 'Resume file was only partially uploaded. Please try again.',
                    default => 'Resume file upload failed with code: ' . $uploadedResume['error']
                };
                $this->respondWith(false, $errText, [], null, 400);
                return;
            }
        }
        
        if (empty($resumePath)) {
            $this->respondWith(false, 'Please upload or select a resume to apply.', [], null, 400);
            return;
        }

        // Verify that selected or stored profile resume physically exists on disk
        if (!ApplicationService::resolveResumeDiskPath($resumePath)) {
            $cleanupUploadedResume();
            $diskErr = 'The selected resume file could not be found on the server. Please upload a new resume.';
            $this->respondWith(false, $diskErr, [], null, 400);
            return;
        }
        
        $coverLetter = $this->input('cover_letter');
        
        // Auto-generate contextual cover letter if Quick Apply or cover letter is empty
        // Decoupled from synchronous external AI calls for sub-10ms atomic application submission
        if ($this->input('quick_apply') == '1' || empty(trim($coverLetter ?? ''))) {
            try {
                // If an AI service is requested or configured, attempt generation with fallback
                if ($this->input('use_ai') == '1' && class_exists('AiService')) {
                    $aiRes = (new AiService())->generateCoverLetter(['name' => Session::get('user_name', 'Applicant')], $job ?: []);
                    if (!empty($aiRes['cover_letter'])) {
                        $coverLetter = $aiRes['cover_letter'];
                    }
                }
            } catch (\Throwable $e) {
                error_log("SeekerApplicationTrait::applyJob - AI generation error (graceful fallback): " . $e->getMessage());
            }

            // Deterministic local template fallback ensures Quick Apply proceeds without external AI availability
            if (empty(trim($coverLetter ?? ''))) {
                if ($job) {
                    $jobTitle = $job['title'] ?? 'Software Engineer';
                    $compName = 'Company';
                    if (!empty($job['company_id'])) {
                        $compRow = (new Company())->find((int)$job['company_id']);
                        $compName = $compRow['name'] ?? 'Company';
                    }
                    
                    $skillsText = 'professional skills';
                    if ($profile) {
                        $skillsList = array_column($profileModel->getSkills((int)$profile['id']), 'skill_name');
                        if (!empty($skillsList)) {
                            $skillsText = implode(', ', array_slice($skillsList, 0, 5));
                        }
                    }
                    
                    $seekerName = Session::get('user_name', 'Applicant');
                    $expYearsVal = isset($profile['total_experience_years']) ? (float)$profile['total_experience_years'] : null;
                    $seekerCity = trim((string)($profile['city'] ?? ''));
                    $locPhrase = $seekerCity !== '' ? " based in {$seekerCity}" : '';
                    if ($expYearsVal !== null && $expYearsVal <= 0.5) {
                        $introPhrase = "As an eager fresher{$locPhrase} with strong foundation in {$skillsText}, ";
                    } elseif ($expYearsVal !== null && $expYearsVal > 0.5) {
                        $expLabel = rtrim(rtrim(number_format($expYearsVal, 1), '0'), '.');
                        $introPhrase = "With {$expLabel} years of experience{$locPhrase} and core skills in {$skillsText}, ";
                    } else {
                        $introPhrase = "With my experience and background{$locPhrase} in {$skillsText}, ";
                    }
                    $coverLetter = "Dear Hiring Manager,\n\n"
                        . "I am writing to express my strong interest in the {$jobTitle} position at {$compName}. "
                        . $introPhrase
                        . "I am confident I can contribute effectively to your team.\n\n"
                        . "I look forward to discussing how my skills and background align with your requirements.\n\n"
                        . "Sincerely,\n{$seekerName}";
                }
            }
        }
        
        $questions = $jobModel->getScreeningQuestions($jobId);
        
        $submittedAnswers = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];
        
        // Validate required questions (A07-BUG-01: safely normalize array answers before trim)
        foreach ($questions as $q) {
            $rawAns = $submittedAnswers[$q['id']] ?? null;
            $ansText = is_array($rawAns)
                ? implode(', ', array_filter(array_map('strval', $rawAns), static fn($v) => trim($v) !== ''))
                : trim((string)($rawAns ?? ''));
            if ($q['is_required'] && $ansText === '') {
                $cleanupUploadedResume();
                if ($this->isAjax()) {
                    $this->json(['success' => false, 'error' => 'Please answer all required screening questions: "' . $q['question_text'] . '"'], 400);
                    return;
                }
                $this->flash('error', 'Please answer all required screening questions: "' . $q['question_text'] . '"');
                $this->back(); return;
            }
        }
        
        $appService = new ApplicationService();
        $applyRes = $appService->apply($jobId, $userId, $resumePath, $coverLetter, $submittedAnswers, !empty($newlyUploadedResumePath));
        if (!$applyRes['success']) {
            $cleanupUploadedResume();
            $this->respondWith(false, $applyRes['error'], [], null, 400);
            return;
        }
        $appId = $applyRes['application_id'];

        // Update default profile resume ONLY after application insert commits (prevents orphan references)
        if (!empty($newlyUploadedResumePath) && ($this->input('update_profile_resume') === '1' || $this->input('update_profile_resume') === 'true')) {
            $profileModel->createOrUpdate($userId, [
                'resume_path'          => $newlyUploadedResumePath,
                'resume_original_name' => mb_substr((string)$uploadedResume['name'], 0, 255),
            ]);
        }

        // Record marketing campaign conversion
        if (class_exists('UtmTrackingService')) {
            UtmTrackingService::recordConversion('job_application', (string)$appId, (int)$userId);
        }
        
        if ($job) {
            // Send email to recruiter (fault-tolerant: email failure must not abort application)
            try {
                if (!empty($job['recruiter_id'])) {
                    $recruiter = (new User())->find((int)$job['recruiter_id']);
                    
                    if ($recruiter) {
                        Mailer::sendTemplate('new_application', $recruiter['email'], $recruiter['full_name'], [
                            'recruiter_name' => $recruiter['full_name'],
                            'applicant_name' => Session::get('user_name'),
                            'job_title' => $job['title'],
                            'applicant_url' => (defined('BASE_URL') ? BASE_URL : 'http://localhost') . '/recruiter/applicants/' . $jobId
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                error_log("SeekerApplicationTrait::applyJob - Recruiter email error: " . $e->getMessage());
            }
            
            // ATS Webhook Integration (SSRF-Hardened, HTTPS-Enforced, HMAC-Signed)
            $webhookEnabled = getSetting('ats_webhook_enabled', '0');
            $webhookUrl = getSetting('ats_webhook_url', '');
            if ($webhookEnabled === '1' && !empty($webhookUrl) && function_exists('isSafeRemoteUrl')) {
                $error = null;
                if (!isSafeRemoteUrl($webhookUrl, true, $error)) {
                    error_log("Job application ATS webhook blocked by security filter: {$webhookUrl} ({$error})");
                } else {
                    $seeker = (new User())->findById($userId);
                    $seekerProfile = (new Profile())->getByUserId($userId);
                    $payload = [
                        'event' => 'job_application',
                        'application_id' => $appId,
                        'applied_at' => date('Y-m-d H:i:s'),
                        'job' => [
                            'id' => $jobId,
                            'title' => $job['title'] ?? '',
                            'company_name' => $job['company_name'] ?? 'Company'
                        ],
                        'candidate' => [
                            'id' => $userId,
                            'name' => $seeker['full_name'] ?? '',
                            'email' => $seeker['email'] ?? '',
                            'phone' => $seeker['mobile'] ?? '',
                            'headline' => $seekerProfile['profile_headline'] ?? '',
                        ],
                        'cover_letter' => $coverLetter ?? ''
                    ];
                    
                    try {
                        $ssrfErr = null;
                        if (!isSafeRemoteUrl($webhookUrl, false, $ssrfErr)) {
                            error_log("SeekerApplicationTrait: Blocked unsafe ATS webhook URL {$webhookUrl}: {$ssrfErr}");
                        } else {
                            $jsonPayload = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                            $appKey = (defined('APP_KEY') && !empty(APP_KEY)) ? APP_KEY : (function_exists('env') ? (string)env('APP_KEY', '') : '');
                            $webhookSecret = getSetting('ats_webhook_secret', $appKey);
                            if (empty($webhookSecret)) {
                                $webhookSecret = hash('sha256', (defined('DB_NAME') ? DB_NAME : 'nexhire') . 'ats_webhook');
                            }
                            $timestamp = time();
                            $signature = hash_hmac('sha256', $timestamp . '.' . $jsonPayload, $webhookSecret);
                            
                            safeHttpRequest(
                                $webhookUrl,
                                'POST',
                                [
                                    'Content-Type: application/json',
                                    'X-NexHire-Signature-256: ' . $signature,
                                    'X-NexHire-Timestamp: ' . $timestamp,
                                    'User-Agent: NexHire-ATS-Webhook/2.0'
                                ],
                                $jsonPayload,
                                4,
                                2
                            );
                        }
                    } catch (\Throwable $e) {
                        error_log("Job application ATS webhook dispatch error: " . $e->getMessage());
                    }
                }
            }
        }
        
        // Notify admin about new application (fault-tolerant)
        if ($job) {
            try {
                (new Notification())->sendToAdmins(
                    'New Job Application',
                    Session::get('user_name', 'A job seeker') . ' applied for "' . ($job['title'] ?? 'a job') . '"',
                    'new_application',
                    url('/admin/jobs'),
                    'fa-file-alt'
                );
            } catch (\Throwable $e) {
                error_log("SeekerApplicationTrait::applyJob - Admin notification error: " . $e->getMessage());
            }
        }
        
        logActivity('job_applied', "Applied for job #{$jobId}", 'application', $appId);
        $this->respondWith(true, 'Application submitted successfully!', ['application_id' => $appId], url('/seeker/applications'));
    }


    public function savedJobs(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $page = max(1, (int) ($this->input('page') ?? 1));
        $perPage = max(5, min(100, (int) ($this->input('per_page') ?? 10)));
        $savedModel = new SavedJob();
        $saved = $savedModel->getSavedByUser(Session::userId(), $page, $perPage);
        $this->view('jobseeker.saved-jobs', [
            'pageTitle'   => 'Saved Jobs',
            'extraCss'    => ['jobs-cards.css'],
            'savedJobs'   => $saved,
            'perPage'     => $perPage,
            'queryParams' => ['per_page' => $perPage]
        ], 'dashboard');
    }


    /**
     * Fetch the seeker's existing application status for a job, if any.
     */
    private function getExistingApplicationStatus(int $jobId, int $userId): ?string {
        $db = getDB();
        $stmt = $db->prepare("SELECT status FROM job_applications WHERE job_id = ? AND jobseeker_id = ? LIMIT 1");
        $stmt->execute([$jobId, $userId]);
        $status = $stmt->fetchColumn();
        return $status === false ? null : (string) $status;
    }

    /**
     * Validate that a job posting exists, is actively open, belongs to an active
     * company/recruiter, and is not from a company blocked by the seeker.
     *
     * @return array{success: bool, status?: int, error?: string, job?: array<string, mixed>}
     */
    private function validateSeekerJobEligibility(int $jobId, int $userId, string $inactiveMessage = 'This job posting has expired or is no longer accepting applications.'): array {
        if ($jobId <= 0) {
            return ['success' => false, 'status' => 404, 'error' => 'Job posting not found.'];
        }

        $job = (new Job())->findById($jobId);
        if (!$job || !empty($job['deleted_at'])) {
            return ['success' => false, 'status' => 404, 'error' => 'Job posting not found.'];
        }

        if (($job['status'] ?? '') !== 'active' || (!empty($job['deadline']) && strtotime((string) $job['deadline']) < strtotime(date('Y-m-d')))) {
            return ['success' => false, 'status' => 400, 'error' => $inactiveMessage, 'job' => $job];
        }

        if ((int) ($job['recruiter_id'] ?? 0) === $userId) {
            return ['success' => false, 'status' => 403, 'error' => 'Recruiters cannot apply to their own job postings.', 'job' => $job];
        }

        $db = getDB();
        $companyId = (int) ($job['company_id'] ?? 0);
        if ($companyId > 0) {
            $compStmt = $db->prepare("SELECT is_active, deleted_at, company_document_status FROM companies WHERE id = ? LIMIT 1");
            $compStmt->execute([$companyId]);
            $comp = $compStmt->fetch(\PDO::FETCH_ASSOC);
            if (
                !$comp
                || !empty($comp['deleted_at'])
                || (int) ($comp['is_active'] ?? 0) === 0
                || ($comp['company_document_status'] ?? '') === 'rejected'
            ) {
                return ['success' => false, 'status' => 400, 'error' => 'This company is no longer active.', 'job' => $job];
            }

            $blkStmt = $db->prepare("SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1");
            $blkStmt->execute([$userId, $companyId]);
            if ($blkStmt->fetchColumn()) {
                return ['success' => false, 'status' => 400, 'error' => 'You have blocked this company. Unblock the company in your profile settings to continue.', 'job' => $job];
            }
        }

        $recruiterId = (int) ($job['recruiter_id'] ?? 0);
        if ($recruiterId > 0) {
            $recStmt = $db->prepare("SELECT status, deleted_at FROM users WHERE id = ? LIMIT 1");
            $recStmt->execute([$recruiterId]);
            $recUser = $recStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$recUser || !empty($recUser['deleted_at']) || ($recUser['status'] ?? '') !== 'active') {
                return ['success' => false, 'status' => 400, 'error' => 'This job posting is currently unavailable.', 'job' => $job];
            }
        }

        return ['success' => true, 'job' => $job];
    }

    public function saveJob(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        $jobId = (int) $id;
        $userId = Session::userId();
        $eligibility = $this->validateSeekerJobEligibility(
            $jobId,
            $userId,
            'This job posting has expired or is no longer active and cannot be saved.'
        );
        if (!$eligibility['success']) {
            $this->respondWith(false, $eligibility['error'], [], null, (int) ($eligibility['status'] ?? 400));
            return;
        }
        (new SavedJob())->saveJob($userId, $jobId);
        if ($this->isAjax()) { $this->json(['success' => true, 'message' => 'Job saved successfully!']); return; }
        $this->flash('success', 'Job saved!'); $this->back();
    }


    public function unsaveJob(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        (new SavedJob())->unsaveJob(Session::userId(), (int) $id);
        if ($this->isAjax()) { $this->json(['success' => true, 'message' => 'Job removed from saved.']); return; }
        $this->flash('success', 'Job removed from saved.'); $this->back();
    }


    public function applyExternal(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $jobId = (int) $id;
        $userId = Session::userId();

        $eligibility = $this->validateSeekerJobEligibility($jobId, $userId);
        if (!$eligibility['success']) {
            $err = (string) ($eligibility['error'] ?? 'Job posting is not available.');
            $status = (int) ($eligibility['status'] ?? 400);
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], $status);
                return;
            }
            $this->flash('error', $err);
            $slug = (string) ($eligibility['job']['slug'] ?? '');
            $this->redirect($slug !== '' ? url('/jobs/' . $slug) : url('/seeker/dashboard'));
            return;
        }

        $job = $eligibility['job'];
        $applyUrl = trim((string) ($job['apply_url'] ?? ''));
        if ($applyUrl === '') {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Job posting not found or does not support external applications.'], 404);
                return;
            }
            $this->flash('error', 'Job posting not found or does not support external applications.');
            $this->redirect(url('/seeker/dashboard'));
            return;
        }

        // Validate apply_url is a safe HTTP/HTTPS URL BEFORE recording any application
        if (!filter_var($applyUrl, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $applyUrl)) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'External application URL is invalid.'], 400);
                return;
            }
            $this->flash('error', 'External application URL is invalid.');
            $this->redirect(url('/jobs/' . ($job['slug'] ?? '')));
            return;
        }

        $existingStatus = $this->getExistingApplicationStatus($jobId, $userId);
        if ($existingStatus === 'withdrawn') {
            $withdrawnErr = 'You have previously withdrawn your application for this job and cannot reapply.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $withdrawnErr], 400);
                return;
            }
            $this->flash('error', $withdrawnErr);
            $this->redirect(url('/jobs/' . ($job['slug'] ?? '')));
            return;
        }

        if ($existingStatus === null) {
            $profileModel = new Profile();
            $profile = $profileModel->getByUserId($userId);
            $resumePath = !empty($profile['resume_path']) ? (string)$profile['resume_path'] : null;

            // A07-BUG-08: Only create a job_applications row when a resume exists (no NULL-resume ghost apps)
            // Route through ApplicationService::apply() for confirmation email & notification parity (BUG-A08-05)
            if ($resumePath !== null) {
                $appSvc = new ApplicationService();
                $appSvc->apply($jobId, $userId, $resumePath, 'Applied externally via Company Site.', []);
            }
            logActivity('external_apply_click', "Clicked external apply link for job: " . $job['title'], 'job', $jobId);
        }

        if ($this->isAjax()) {
            $this->json([
                'success'   => true,
                'message'   => 'Application recorded successfully.',
                'apply_url' => $applyUrl
            ]);
            return;
        }

        $this->redirect($applyUrl);
    }


    public function uploadScreenshot(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        
        $appId = (int) $this->input('application_id');
        if (!$appId) {
            $this->json(['success' => false, 'error' => 'Application ID is required'], 400);
            return;
        }
        
        $appModel = new Application();
        $app = $appModel->findOwnedBySeeker($appId, (int)Session::userId());
        
        if (!$app) {
            $this->json(['success' => false, 'error' => 'Application not found'], 404);
            return;
        }
        // A07-BUG-05: Block proof uploads on withdrawn or rejected applications
        if (in_array((string)($app['status'] ?? ''), ['withdrawn', 'rejected'], true)) {
            $this->json(['success' => false, 'error' => 'Cannot upload proof for a withdrawn or rejected application.'], 409);
            return;
        }
        
        $file = $this->file('screenshot');
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            $this->json(['success' => false, 'error' => 'Valid screenshot image file is required'], 400);
            return;
        }
        
        $maxImage = function_exists('getMaxImageBytes') ? getMaxImageBytes() : MAX_IMAGE_SIZE;
        $result = uploadFile($file, 'screenshots', ALLOWED_IMAGE_TYPES, $maxImage);
        if (!$result['success']) {
            $this->json(['success' => false, 'error' => 'Upload failed: ' . $result['error']], 400);
            return;
        }
        
        $appModel->updateSubmissionScreenshot($appId, (string)$result['path']);
        
        logActivity('application_screenshot_uploaded', "Uploaded screenshot for application #{$appId}", 'job_applications', $appId);
        
        $this->json([
            'success' => true,
            'message' => 'Screenshot uploaded successfully!',
            'path' => url('secure-document/screenshots/' . basename($result['path']))
        ]);
    }


}
