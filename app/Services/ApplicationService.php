<?php
/**
 * NexHire - Application Service
 * Encapsulates the job application lifecycle: submission, duplicate check,
 * status transitions, withdrawal, metrics, notifications, and screening questions.
 */
class ApplicationService {

    protected Application $applicationModel;
    protected Job $jobModel;
    protected User $userModel;

    public function __construct() {
        $this->applicationModel = new Application();
        $this->jobModel = new Job();
        $this->userModel = new User();
    }

    /**
     * Resolve and verify physical resume file path on disk.
     * Prevents ghost applications with deleted or non-existent files and blocks path traversal.
     */
    public static function resolveResumeDiskPath(string $resumePath): ?string {
        $clean = str_replace('\\', '/', trim($resumePath));
        $clean = ltrim($clean, '/');
        if (str_contains($clean, '..') || str_contains($clean, "\0")) {
            return null;
        }

        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $normalizedRoot = str_replace('\\', '/', $root);

        // Candidate search paths on disk
        $candidates = [];
        if (defined('UPLOAD_PATH')) {
            $candidates[] = rtrim(UPLOAD_PATH, '/') . '/' . preg_replace('#^uploads/#i', '', $clean);
            $candidates[] = rtrim(UPLOAD_PATH, '/') . '/' . $clean;
        }
        if (defined('PUBLIC_PATH')) {
            $candidates[] = rtrim(PUBLIC_PATH, '/') . '/' . $clean;
            $candidates[] = rtrim(PUBLIC_PATH, '/') . '/uploads/' . preg_replace('#^uploads/#i', '', $clean);
        }
        $candidates[] = rtrim($root, '/') . '/' . $clean;
        $candidates[] = rtrim($root, '/') . '/public/' . $clean;
        $candidates[] = rtrim($root, '/') . '/public/uploads/' . preg_replace('#^uploads/#i', '', $clean);
        $candidates[] = rtrim($root, '/') . '/writable/' . $clean;
        $candidates[] = rtrim($root, '/') . '/writable/uploads/' . preg_replace('#^uploads/#i', '', $clean);
        $candidates[] = rtrim($root, '/') . '/writable/uploads/resumes/' . basename($clean);

        foreach ($candidates as $cand) {
            $real = realpath($cand);
            if ($real && is_file($real)) {
                $normalizedReal = str_replace('\\', '/', $real);
                if (str_starts_with($normalizedReal, $normalizedRoot)) {
                    return $cand;
                }
            }
        }
        return null;
    }

    /**
     * Submit a job application
     */
    public function apply(int $jobId, int $userId, ?string $resumePath = null, ?string $coverLetter = null, array $screeningAnswers = [], bool $isNewlyUploaded = false): array {
        if ($jobId <= 0) {
            return ['success' => false, 'error' => 'Invalid job ID.'];
        }

        $job = $this->jobModel->findById($jobId);
        if (!$job) {
            return ['success' => false, 'error' => 'Job posting not found.'];
        }

        // Job status verification
        if ($job['status'] !== 'active') {
            return ['success' => false, 'error' => 'Job posting is no longer active or accepting applications.'];
        }

        // Deadline verification
        if (!empty($job['deadline']) && strtotime($job['deadline']) < strtotime(date('Y-m-d'))) {
            return ['success' => false, 'error' => 'The application deadline for this job has passed.'];
        }

        // Company, recruiter owner, and blocked relationship verification
        $db = getDB();
        $companyName = (string)($job['company_name'] ?? 'the employer');
        if (!empty($job['company_id'])) {
            $compStmt = $db->prepare("SELECT name, is_active, deleted_at, company_document_status FROM companies WHERE id = ? LIMIT 1");
            $compStmt->execute([$job['company_id']]);
            $comp = $compStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$comp || !empty($comp['deleted_at']) || (int)$comp['is_active'] === 0 || ($comp['company_document_status'] ?? '') === 'rejected') {
                return ['success' => false, 'error' => 'This job posting is unavailable because the company profile was removed or deactivated.'];
            }
            if (!empty($comp['name'])) {
                $companyName = (string)$comp['name'];
            }

            // Relationship gating: Check if candidate has blocked this company
            $blkStmt = $db->prepare("SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1");
            $blkStmt->execute([$userId, (int)$job['company_id']]);
            if ($blkStmt->fetch()) {
                return ['success' => false, 'error' => 'You cannot apply for this position because you have blocked this employer.'];
            }
        }

        // Verify job's owning recruiter account is still active and not deleted
        if (!empty($job['recruiter_id'])) {
            $recStmt = $db->prepare("SELECT status, deleted_at FROM users WHERE id = ? LIMIT 1");
            $recStmt->execute([(int)$job['recruiter_id']]);
            $recUser = $recStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$recUser || !empty($recUser['deleted_at']) || ($recUser['status'] ?? '') !== 'active') {
                return ['success' => false, 'error' => 'This job posting is currently unavailable because the employer account is inactive.'];
            }
        }

        // Recruiter ownership restriction: recruiter cannot apply to their own job
        if ((int)($job['recruiter_id'] ?? 0) === $userId) {
            return ['success' => false, 'error' => 'Recruiters cannot apply to their own job postings.'];
        }

        // Candidate status check
        $applicant = $this->userModel->findById($userId);
        if (!$applicant || ($applicant['status'] ?? '') !== 'active') {
            return ['success' => false, 'error' => 'Your account is not eligible to submit job applications.'];
        }

        // Resume validation
        if ($resumePath === null || trim($resumePath) === '') {
            return ['success' => false, 'error' => 'Please upload or select a resume to apply.'];
        }
        $cleanResume = trim($resumePath);
        if (str_contains($cleanResume, '..') || str_contains($cleanResume, "\0")) {
            return ['success' => false, 'error' => 'Invalid resume file path provided.'];
        }
        $ext = strtolower(pathinfo($cleanResume, PATHINFO_EXTENSION));
        $allowedExts = ['pdf', 'doc', 'docx'];
        if (!in_array($ext, $allowedExts, true)) {
            return ['success' => false, 'error' => 'Invalid resume file format. Only PDF, DOC, and DOCX files are allowed.'];
        }

        // Physical file existence verification on disk
        $diskPath = self::resolveResumeDiskPath($cleanResume);
        if ($diskPath === null) {
            return ['success' => false, 'error' => 'The selected resume file could not be found on the server. Please upload a new resume.'];
        }

        // Magic-byte signature verification
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $diskPath);
            finfo_close($finfo);
            $validMimes = [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/octet-stream',
                'application/zip' // docx files are zipped xml
            ];
            if (!in_array($mime, $validMimes, true)) {
                return ['success' => false, 'error' => 'Security rejection: The resume file content does not match expected PDF or Word document format.'];
            }
        }

        // Resume ownership verification (A04-BUG-01): strict fail-closed allow-list.
        // Unless the file was freshly uploaded in this request, prove $userId owns it in
        // jobseeker_profiles, job_applications, or resume_parse_jobs (and never match another user's parse file).
        if (!$isNewlyUploaded) {
            $filenameOnly = basename($cleanResume);
            $likeSuffix = '%/' . $filenameOnly;
            $ownStmt = $db->prepare("
                SELECT user_id FROM jobseeker_profiles WHERE (resume_path = ? OR resume_path LIKE ? OR resume_path = ?) AND user_id = ?
                UNION
                SELECT jobseeker_id as user_id FROM job_applications WHERE (resume_path = ? OR resume_path LIKE ? OR resume_path = ?) AND jobseeker_id = ?
                UNION
                SELECT user_id FROM resume_parse_jobs WHERE (file_path = ? OR file_path LIKE ? OR file_path = ?) AND user_id = ?
                LIMIT 1
            ");
            $ownStmt->execute([
                $cleanResume, $likeSuffix, $filenameOnly, $userId,
                $cleanResume, $likeSuffix, $filenameOnly, $userId,
                $cleanResume, $likeSuffix, $filenameOnly, $userId,
            ]);
            if (!$ownStmt->fetch()) {
                return ['success' => false, 'error' => 'Unauthorized: You can only apply with a resume uploaded to your own account.'];
            }
        }

        // Screening questions validation
        $qStmt = $db->prepare("SELECT * FROM screening_questions WHERE job_id = ? ORDER BY sort_order ASC, id ASC");
        $qStmt->execute([$jobId]);
        $jobQuestions = $qStmt->fetchAll(\PDO::FETCH_ASSOC);
        $validQids = array_map('intval', array_column($jobQuestions, 'id'));

        // Validate that all submitted question IDs belong to this job
        foreach ($screeningAnswers as $qid => $ans) {
            if (!in_array((int)$qid, $validQids, true)) {
                return ['success' => false, 'error' => 'Invalid screening question submitted.'];
            }
        }

        // Validate that all required questions have non-empty answers and match question_type (A07-BUG-03)
        foreach ($jobQuestions as $q) {
            $ans = $screeningAnswers[$q['id']] ?? null;
            $ansText = is_array($ans) ? implode(', ', array_filter(array_map('strval', $ans), static fn($v) => trim($v) !== '')) : trim((string)($ans ?? ''));
            if (!empty($q['is_required']) && $ansText === '') {
                return ['success' => false, 'error' => 'Please answer all required screening questions: "' . $q['question_text'] . '"'];
            }
            if ($ansText !== '') {
                if (mb_strlen($ansText) > 2000) {
                    return ['success' => false, 'error' => 'Screening answer is too long (maximum 2000 characters): "' . $q['question_text'] . '"'];
                }
                $qType = strtolower((string)($q['question_type'] ?? 'text'));
                if ($qType === 'numeric' || $qType === 'number') {
                    if (!is_numeric($ansText)) {
                        return ['success' => false, 'error' => 'Please enter a valid number for: "' . $q['question_text'] . '"'];
                    }
                } elseif ($qType === 'yesno') {
                    if (!in_array(strtolower($ansText), ['yes', 'no'], true)) {
                        return ['success' => false, 'error' => 'Please answer Yes or No for: "' . $q['question_text'] . '"'];
                    }
                } elseif ($qType === 'choice') {
                    $rawOpts = $q['options'] ?? '';
                    $decodedOpts = is_array($rawOpts) ? $rawOpts : json_decode((string)$rawOpts, true);
                    if (!is_array($decodedOpts)) {
                        $decodedOpts = array_filter(array_map('trim', explode(',', (string)$rawOpts)));
                    }
                    $allowedChoices = array_map('strval', array_values($decodedOpts));
                    if (!empty($allowedChoices) && !in_array($ansText, $allowedChoices, true)) {
                        return ['success' => false, 'error' => 'Please select a valid option for: "' . $q['question_text'] . '"'];
                    }
                }
            }
        }

        // Check existing application status (detect duplicates and blocked reapplication after withdrawal)
        $existingAppStmt = $db->prepare("SELECT id, status FROM job_applications WHERE job_id = ? AND jobseeker_id = ? LIMIT 1");
        $existingAppStmt->execute([$jobId, $userId]);
        $existingApp = $existingAppStmt->fetch(\PDO::FETCH_ASSOC);
        if ($existingApp) {
            if ($existingApp['status'] === 'withdrawn') {
                return ['success' => false, 'error' => 'You have previously withdrawn your application for this job and cannot reapply.'];
            }
            return ['success' => false, 'error' => 'You have already applied for this job.'];
        }

        // Atomic Database Transaction across application record, screening answers, status history, and counter
        $startedTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        try {
            // 1. Insert application record with client snapshot
            $clientSnapshot = !empty($job['client_company_name']) ? trim($job['client_company_name']) : null;
            $appStmt = $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, resume_path, cover_letter, status, hiring_for_client_snapshot, applied_at) VALUES (?, ?, ?, ?, 'applied', ?, NOW())");
            $appStmt->execute([$jobId, $userId, $cleanResume, $coverLetter, $clientSnapshot]);
            $appId = (int)$db->lastInsertId();

            if ($appId <= 0) {
                throw new \RuntimeException("Failed to obtain application insert ID.");
            }

            // 2. Insert screening answers
            if (!empty($screeningAnswers)) {
                $ansStmt = $db->prepare("INSERT INTO screening_answers (application_id, question_id, answer_text, created_at) VALUES (?, ?, ?, NOW())");
                foreach ($screeningAnswers as $qid => $ans) {
                    $ansText = is_array($ans) ? implode(', ', $ans) : trim((string)$ans);
                    if ($ansText !== '') {
                        $ansStmt->execute([$appId, (int)$qid, $ansText]);
                    }
                }
            }

            // 3. Insert initial status history
            $histStmt = $db->prepare("INSERT INTO application_status_history (application_id, from_status, to_status, changed_by, notes, changed_at) VALUES (?, NULL, 'applied', ?, 'Initial application submitted', NOW())");
            $histStmt->execute([$appId, $userId]);

            // 4. Increment job application count
            $cntStmt = $db->prepare("UPDATE jobs SET applications_count = applications_count + 1 WHERE id = ?");
            $cntStmt->execute([$jobId]);

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }

            // 5. Verify application is actually persisted before showing success
            $verifyStmt = $db->prepare("SELECT id, status FROM job_applications WHERE id = ? LIMIT 1");
            $verifyStmt->execute([$appId]);
            $persistedApp = $verifyStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$persistedApp || $persistedApp['status'] !== 'applied') {
                return ['success' => false, 'error' => 'Failed to verify application persistence.'];
            }
        } catch (\PDOException $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            $msg = $e->getMessage();
            $code = (string)$e->getCode();
            $errInfoCode = (int)($e->errorInfo[1] ?? 0);
            if ($code === '23000' || str_contains($msg, 'Duplicate entry') || str_contains($msg, 'uk_job_seeker')) {
                return ['success' => false, 'error' => 'You have already applied for this job.'];
            }
            if ($code === '40001' || $errInfoCode === 1213 || str_contains($msg, 'Deadlock')) {
                try {
                    $chk = $db->prepare("SELECT id FROM job_applications WHERE job_id = ? AND jobseeker_id = ? LIMIT 1");
                    $chk->execute([$jobId, $userId]);
                    if ($chk->fetchColumn()) {
                        return ['success' => false, 'error' => 'You have already applied for this job.'];
                    }
                } catch (\Throwable $_chkEx) {}
                error_log("[ApplicationService::apply] Deadlock on job {$jobId} seeker {$userId}: " . $msg);
                return ['success' => false, 'error' => 'Your application could not be processed due to a simultaneous request. Please try again.'];
            }
            error_log("[ApplicationService::apply] DB error on job {$jobId} seeker {$userId}: " . $msg);
            return ['success' => false, 'error' => 'Unable to submit your application right now. Please try again shortly.'];
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            error_log("[ApplicationService::apply] Unexpected error on job {$jobId} seeker {$userId}: " . $e->getMessage());
            return ['success' => false, 'error' => 'Unable to submit your application right now. Please try again shortly.'];
        }

        // Post-commit notifications (fault-tolerant: notification/email errors must not fail application)
        try {
            if (!empty($job['recruiter_id'])) {
                $applicantName = $applicant['full_name'] ?? 'A candidate';
                if (class_exists('NotificationService')) {
                    (new NotificationService())->send(
                        (int)$job['recruiter_id'],
                        'New Job Application',
                        "{$applicantName} has applied for \"{$job['title']}\".",
                        'new_application',
                        url("/recruiter/applicants/{$jobId}"),
                        'fa-user-check'
                    );
                }
            }

            if (class_exists('NotificationService')) {
                (new NotificationService())->send(
                    $userId,
                    'Application Submitted',
                    "Your application for \"{$job['title']}\" at {$companyName} has been submitted.",
                    'application_submitted',
                    url('/seeker/applications'),
                    'fa-paper-plane'
                );
            }

            // Queue confirmation email to the job seeker (fault-tolerant)
            if (class_exists('Mailer') && !empty($applicant['email'])) {
                $appsUrl = (defined('BASE_URL') ? BASE_URL : 'http://localhost') . '/seeker/applications';
                $seekerEmail = (string)$applicant['email'];
                $seekerName = (string)($applicant['full_name'] ?? 'Candidate');
                $queuedId = Mailer::sendTemplate('application-confirmation', $seekerEmail, $seekerName, [
                    'applicant_name'   => $seekerName,
                    'job_title'        => (string)$job['title'],
                    'company_name'     => $companyName,
                    'applications_url' => $appsUrl,
                ]);
                if (!$queuedId) {
                    $brand = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
                    $safeTitle = htmlspecialchars((string)$job['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $safeComp = htmlspecialchars($companyName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $safeName = htmlspecialchars($seekerName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $safeUrl = htmlspecialchars($appsUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $htmlBody = "<p>Hi {$safeName},</p>"
                        . "<p>Your application for <strong>{$safeTitle}</strong> at <strong>{$safeComp}</strong> has been received and recorded.</p>"
                        . "<p>You can track updates anytime from your dashboard: <a href=\"{$safeUrl}\">My Applications</a>.</p>"
                        . "<p>Best regards,<br>{$brand}</p>";
                    Mailer::queue($seekerEmail, $seekerName, "Application Received: {$job['title']}", $htmlBody, 5, 'application-confirmation');
                }
            }
        } catch (\Throwable $e) {
            error_log("ApplicationService::apply - Notification dispatch failed: " . $e->getMessage());
        }

        try {
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onApplicationMutated($userId, (int)($job['recruiter_id'] ?? 0));
            }
            logActivity('application_submitted', "Applied for job #{$jobId} (\"{$job['title']}\")", 'job_application', $appId);
        } catch (\Throwable $e) {
            error_log("ApplicationService::apply - Activity logging failed: " . $e->getMessage());
        }

        return [
            'success' => true,
            'application_id' => $appId,
            'message' => 'Application submitted successfully!'
        ];
    }

    /**
     * Withdraw an active application
     */
    public function withdraw(int $applicationId, int $userId, string $reason = 'No longer interested', string $notes = ''): array {
        $db = getDB();
        $startedTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        try {
            // Lock application row FOR UPDATE to prevent race conditions
            $stmt = $db->prepare("SELECT * FROM job_applications WHERE id = ? FOR UPDATE");
            $stmt->execute([$applicationId]);
            $app = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$app || (int)$app['jobseeker_id'] !== $userId) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'Application not found.'];
            }

            // Explicit invalid transition checks
            if ($app['status'] === 'withdrawn') {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'This application has already been withdrawn.'];
            }

            if (in_array($app['status'], ['hired', 'joined'], true)) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'Invalid status transition: Hired candidates cannot withdraw their application.'];
            }

            if ($app['status'] === 'interview') {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'Invalid status transition: Applications with scheduled interviews cannot be withdrawn directly. Please contact the recruiter.'];
            }

            if ($app['status'] === 'rejected') {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'Invalid status transition: Rejected applications cannot be withdrawn.'];
            }

            $withdrawable = ['applied', 'under_review', 'shortlisted', 'interview_missed'];
            if (!in_array($app['status'], $withdrawable, true)) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'This application cannot be withdrawn at its current stage.'];
            }

            // Auto-cancel any active scheduled/rescheduled interview and revoke room token
            $db->prepare("
                UPDATE interview_schedules 
                SET status = 'cancelled', room_token = NULL 
                WHERE application_id = ? AND status IN ('scheduled', 'rescheduled')
            ")->execute([$applicationId]);

            $reasonClean = trim($reason) ?: 'No longer interested in this position';
            $withdrawnAt = date('Y-m-d H:i:s');
            $historyNote = !empty(trim($notes)) ? ($reasonClean . ' | Candidate note: ' . trim($notes)) : $reasonClean;

            // Atomic conditional update guarded by status (A07-BUG-06: never overwrite confidential recruiter_notes)
            $upStmt = $db->prepare("
                UPDATE job_applications 
                SET status = 'withdrawn', withdrawal_reason = ?, withdrawn_at = ? 
                WHERE id = ? AND status = ?
            ");
            $upStmt->execute([$reasonClean, $withdrawnAt, $applicationId, $app['status']]);

            if ($upStmt->rowCount() === 0) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'Application status was modified by another request.'];
            }

            // Status history transition (records optional candidate note without destroying recruiter_notes)
            $histStmt = $db->prepare("
                INSERT INTO application_status_history (application_id, from_status, to_status, changed_by, notes, changed_at)
                VALUES (?, ?, 'withdrawn', ?, ?, NOW())
            ");
            $histStmt->execute([$applicationId, $app['status'], $userId, $historyNote]);

            // Decrement application count on job atomically
            $cntStmt = $db->prepare("UPDATE jobs SET applications_count = IF(applications_count > 0, applications_count - 1, 0) WHERE id = ?");
            $cntStmt->execute([$app['job_id']]);

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            return ['success' => false, 'error' => 'Database error while withdrawing application: ' . $e->getMessage()];
        }

        // Notify recruiter (fault-tolerant)
        try {
            $job = $this->jobModel->findById((int)$app['job_id']);
            if ($job && !empty($job['recruiter_id'])) {
                $seeker = $this->userModel->findById($userId);
                $seekerName = $seeker['full_name'] ?? 'Candidate';
                if (class_exists('NotificationService')) {
                    (new NotificationService())->send(
                        (int)$job['recruiter_id'],
                        'Application Withdrawn',
                        "{$seekerName} withdrew their application for \"{$job['title']}\". Reason: {$reasonClean}",
                        'application_withdrawn',
                        url("/recruiter/applicants/{$app['job_id']}?status=withdrawn"),
                        'fa-user-minus'
                    );
                }
            }
        } catch (\Throwable $e) {
            error_log("ApplicationService::withdraw - Recruiter notification failed: " . $e->getMessage());
        }

        try {
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onApplicationMutated($userId, (int)($job['recruiter_id'] ?? 0));
            }
            logActivity('application_withdrawn', "Withdrew application #{$applicationId}. Reason: {$reasonClean}", 'job_application', $applicationId);
        } catch (\Throwable $e) {
            error_log("ApplicationService::withdraw - Activity logging failed: " . $e->getMessage());
        }

        return ['success' => true, 'message' => 'Application withdrawn successfully.'];
    }

    /**
     * Transition application status (Recruiter / Admin)
     */
    public function updateStatus(int $applicationId, string $toStatus, int $changedByUserId, string $notes = '', ?string $offeredSalary = null, ?string $rejectionReason = null, bool $isAuthorizedAdmin = false, ?string $expectedStatus = null): array {
        if ($toStatus === 'selected') {
            $toStatus = 'offered';
        }

        $validStatuses = ['applied', 'under_review', 'shortlisted', 'interview', 'interview_missed', 'offered', 'offer_rescinded', 'hired', 'joined', 'rejected', 'withdrawn'];
        if (!in_array($toStatus, $validStatuses, true)) {
            return ['success' => false, 'error' => "Invalid status: {$toStatus}"];
        }

        $db = getDB();
        $startedTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        try {
            // Lock application row FOR UPDATE to serialize concurrent status updates
            $stmt = $db->prepare("SELECT * FROM job_applications WHERE id = ? FOR UPDATE");
            $stmt->execute([$applicationId]);
            $app = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$app) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'Application not found.'];
            }

            $fromStatus = $app['status'];

            if ($expectedStatus !== null && $expectedStatus !== '') {
                $normExpected = ($expectedStatus === 'selected') ? 'offered' : $expectedStatus;
                $normFrom = ($fromStatus === 'selected') ? 'offered' : $fromStatus;
                if ($normFrom !== $normExpected) {
                    if ($startedTx && nhInTransaction($db)) $db->rollBack();
                    return ['success' => false, 'error' => "Status conflict: Application is currently '{$fromStatus}' (modified by another team member). Please refresh and retry."];
                }
            }

            if ($fromStatus === $toStatus) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => true, 'message' => 'Application status unchanged.'];
            }

            // IDOR & Authorization check: verify changedByUserId has authority (owner, company team member, or admin)
            // A08-BUG-08: Allow managing existing applications even if the parent job was archived/soft-deleted
            $job = $this->jobModel->withTrashed()->findById((int)$app['job_id']);
            $changedByUser = $this->userModel->findById($changedByUserId);
            $isAdmin = ($isAuthorizedAdmin || ($changedByUser && in_array($changedByUser['role'] ?? '', ['admin', 'superadmin'], true)));
            $isJobRecruiter = false;
            if ($job) {
                if ((int)$job['recruiter_id'] === $changedByUserId) {
                    $isJobRecruiter = true;
                } elseif (class_exists('TeamAccessService') && TeamAccessService::canAccessCompanyResource($changedByUserId, (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_applicants')) {
                    $isJobRecruiter = true;
                }
            }

            if (!$isAdmin && !$isJobRecruiter) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'Unauthorized: You do not have permission to update this application.'];
            }

            // STATE MACHINE TRANSITION MATRIX
            // 1. Withdrawn applications cannot be transitioned
            if ($fromStatus === 'withdrawn') {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => "Invalid status transition: Withdrawn applications cannot be transitioned to '{$toStatus}'."];
            }

            // 2. Hired applications cannot be transitioned to withdrawn or backwards
            if (in_array($fromStatus, ['hired', 'joined'], true) && $toStatus === 'withdrawn') {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => "Invalid status transition: Hired applications cannot be withdrawn."];
            }

            // 3. Withdrawn is exclusively a candidate action
            if ($toStatus === 'withdrawn') {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => "Invalid status transition: Applications can only be withdrawn by the candidate."];
            }

            if ($fromStatus === 'hired' && !in_array($toStatus, ['joined', 'rejected'], true)) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => "Invalid status transition: Hired applications can only progress to 'joined' or be marked 'rejected' with formal notice."];
            }

            if ($fromStatus === 'joined') {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => "Invalid status transition: Candidate has already joined. Status is final."];
            }

            // 3. Rejected -> Hired without proper authorization
            if ($fromStatus === 'rejected' && in_array($toStatus, ['hired', 'joined', 'offered'], true)) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => "Invalid status transition: Cannot transition directly from 'rejected' to '{$toStatus}' without proper authorization."];
            }

            // 4. Allowed transitions map
            $allowedTransitions = [
                'applied'          => ['under_review', 'shortlisted', 'interview', 'rejected'],
                'under_review'     => ['shortlisted', 'interview', 'rejected'],
                'shortlisted'      => ['interview', 'offered', 'hired', 'rejected'],
                'interview'        => ['shortlisted', 'interview_missed', 'offered', 'hired', 'rejected'],
                'interview_missed' => ['interview', 'rejected'],
                'offered'          => ['hired', 'offer_rescinded', 'rejected'],
                'offer_rescinded'  => ['shortlisted', 'rejected'],
                'hired'            => ['joined', 'rejected'],
                'rejected'         => ['under_review'],
            ];

            if (!isset($allowedTransitions[$fromStatus]) || !in_array($toStatus, $allowedTransitions[$fromStatus], true)) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => "Invalid status transition from '{$fromStatus}' to '{$toStatus}'."];
            }

            // Construct update query
            $now = date('Y-m-d H:i:s');
            $setClauses = ['status = ?'];
            $params = [$toStatus];

            if (!empty($notes)) {
                $setClauses[] = 'recruiter_notes = ?';
                $params[] = $notes;
            }
            if ($offeredSalary !== null) {
                $setClauses[] = 'offered_salary = ?';
                $params[] = $offeredSalary;
            }
            if ($rejectionReason !== null) {
                $setClauses[] = 'rejection_reason = ?';
                $params[] = $rejectionReason;
            }

            $statusTimestampCol = match ($toStatus) {
                'shortlisted' => 'shortlisted_at',
                'interview'   => 'interview_at',
                'offered'     => 'selected_at',
                'hired'       => 'hired_at',
                'joined'      => 'joined_at',
                default       => null,
            };
            if ($statusTimestampCol !== null) {
                $setClauses[] = "{$statusTimestampCol} = ?";
                $params[] = $now;
            }

            $params[] = $applicationId;
            $params[] = $fromStatus; // Optimistic locking check

            $setSql = implode(', ', $setClauses);
            $upStmt = $db->prepare("UPDATE job_applications SET {$setSql} WHERE id = ? AND status = ?");
            $upStmt->execute($params);

            if ($upStmt->rowCount() === 0) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'Concurrent status update detected. Please refresh and try again.'];
            }

            // Record history
            $histStmt = $db->prepare("
                INSERT INTO application_status_history (application_id, from_status, to_status, changed_by, notes, changed_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $histStmt->execute([$applicationId, $fromStatus, $toStatus, $changedByUserId, $notes]);

            // Record denormalized hiring record for admin reporting
            if ($toStatus === 'hired' || $toStatus === 'joined') {
                $existing = $db->prepare("SELECT id FROM hiring_records WHERE application_id = ?");
                $existing->execute([$applicationId]);
                if (!$existing->fetch()) {
                    $hrStmt = $db->prepare("
                        INSERT IGNORE INTO hiring_records 
                            (application_id, candidate_id, company_id, job_id, recruiter_id,
                             candidate_name, company_name, job_title,
                             applied_date, shortlisted_date, interview_date, selected_date, hired_date,
                             offered_salary, status)
                        SELECT a.id, a.jobseeker_id, j.company_id, j.id, j.recruiter_id,
                               COALESCE(u.full_name, 'Candidate'), COALESCE(c.name, 'Company'), j.title,
                               COALESCE(DATE(a.applied_at), CURDATE()), DATE(a.shortlisted_at), DATE(a.interview_at), DATE(a.selected_at), CURDATE(),
                               a.offered_salary, ?
                        FROM job_applications a
                        JOIN jobs j ON a.job_id = j.id
                        JOIN users u ON a.jobseeker_id = u.id
                        LEFT JOIN companies c ON j.company_id = c.id
                        WHERE a.id = ?
                    ");
                    $hrStmt->execute([$toStatus, $applicationId]);
                } else {
                    $db->prepare("UPDATE hiring_records SET status = ?, updated_at = NOW() WHERE application_id = ?")->execute([$toStatus, $applicationId]);
                }
            } elseif (in_array($toStatus, ['rejected', 'offer_rescinded', 'withdrawn'], true)) {
                // A08-BUG-09: Sync hiring_records when transitioning out of hired/joined
                $db->prepare("UPDATE hiring_records SET status = ?, updated_at = NOW() WHERE application_id = ?")->execute([$toStatus, $applicationId]);
            }

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            return ['success' => false, 'error' => 'Database error while updating status: ' . $e->getMessage()];
        }

        // Notify seeker (fault-tolerant)
        $jobTitle = $job['title'] ?? 'Job';
        $companyName = $job['company_name'] ?? 'the company';
        $statusLabel = function_exists('statusLabel') ? statusLabel($toStatus) : ucfirst($toStatus);

        try {
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onApplicationMutated((int)$app['jobseeker_id'], (int)($job['recruiter_id'] ?? 0));
            }
            if (class_exists('NotificationService')) {
                (new NotificationService())->send(
                    (int)$app['jobseeker_id'],
                    'Application Status Updated',
                    "Your application for \"{$jobTitle}\" at {$companyName} is now: {$statusLabel}.",
                    'application_status',
                    url('/seeker/applications'),
                    'fa-info-circle'
                );

                // If candidate is hired, notify the job's recruiter as well
                if (($toStatus === 'hired' || $toStatus === 'joined') && !empty($job['recruiter_id'])) {
                    (new NotificationService())->send(
                        (int)$job['recruiter_id'],
                        'Candidate Hired',
                        "A candidate has been marked as {$statusLabel} for \"{$jobTitle}\".",
                        'candidate_hired',
                        url('/recruiter/applicants/' . ($job['id'] ?? '')),
                        'fa-user-check'
                    );
                }
            }
        } catch (\Throwable $e) {
            error_log("ApplicationService::updateStatus - Notification failed: " . $e->getMessage());
        }

        // Send Email notification asynchronously (fault-tolerant)
        try {
            if (class_exists('EmailService')) {
                $seeker = $this->userModel->findById((int)$app['jobseeker_id']);
                if ($seeker && !empty($seeker['email'])) {
                    (new EmailService())->sendApplicationStatusEmail(
                        $seeker['email'],
                        $seeker['full_name'] ?? 'Candidate',
                        $jobTitle,
                        $statusLabel,
                        $companyName
                    );
                }
            }
        } catch (\Throwable $e) {
            error_log("ApplicationService::updateStatus - Email failed: " . $e->getMessage());
        }

        try {
            logActivity('application_status_updated', "Application #{$applicationId} updated to {$toStatus}", 'job_application', $applicationId);
        } catch (\Throwable $e) {
            error_log("ApplicationService::updateStatus - Activity logging failed: " . $e->getMessage());
        }

        return ['success' => true, 'message' => "Application status updated to {$statusLabel}."];
    }

    /**
     * Check if seeker has applied
     */
    public function hasApplied(int $jobId, int $userId): bool {
        return $this->applicationModel->hasApplied($jobId, $userId);
    }
}
