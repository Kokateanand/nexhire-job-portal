<?php
/**
 * NexHire - Recruiter Applicant Management Trait
 * Handles applicant viewing, Kanban pipeline, status transitions,
 * candidate notes, interview scheduling, feedback, and applicant CSV export.
 */
trait RecruiterApplicantTrait {

    public function allApplicants(): void {
        $this->requireRole(ROLE_RECRUITER);
        $recruiterId = Session::userId();

        $jobId = (int) ($this->input('job_id') ?? 0);
        if ($jobId > 0) {
            $this->redirect(url('/recruiter/applicants/' . $jobId));
            return;
        }

        $db = getDB();
        $cid = 0;
        if (class_exists('TeamAccessService') && TeamAccessService::isEnabled()) {
            $ctx = TeamAccessService::getMemberContext((int)$recruiterId);
            $cid = (int)($ctx['company_id'] ?? 0);
        }
        if ($cid > 0) {
            $stmt = $db->prepare("SELECT id FROM jobs WHERE (recruiter_id = :rid OR company_id = :cid) AND deleted_at IS NULL AND status != 'removed' ORDER BY id DESC LIMIT 1");
            $stmt->execute(['rid' => $recruiterId, 'cid' => $cid]);
        } else {
            $stmt = $db->prepare("SELECT id FROM jobs WHERE recruiter_id = :rid AND deleted_at IS NULL AND status != 'removed' ORDER BY id DESC LIMIT 1");
            $stmt->execute(['rid' => $recruiterId]);
        }
        $latest = $stmt->fetch();

        if ($latest && !empty($latest['id'])) {
            $this->redirect(url('/recruiter/applicants/' . $latest['id']));
            return;
        }

        $this->redirect(url('/recruiter/jobs'));
    }

    public function viewApplicants(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        $job = (new Job())->findById((int) $id);
        if (!$job || !TeamAccessService::canAccessCompanyResource((int)Session::userId(), (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_applicants')) {
            $this->redirect(url('/recruiter/jobs'));
            return;
        }
        
        $status = $this->input('status', '');
        $page = max(1, min(1000000, (int) ($this->input('page') ?? 1)));
        $applicants = (new Application())->getByJob((int) $id, $page, $status);
        $statusCounts = (new Application())->countByStatus((int) $id);
        
        $db = getDB();
        $answersStmt = $db->prepare("SELECT sa.*, sq.question_text, sq.question_type 
                                     FROM screening_answers sa
                                     JOIN screening_questions sq ON sa.question_id = sq.id
                                     WHERE sa.application_id IN (
                                         SELECT id FROM job_applications WHERE job_id = :job_id
                                     )");
        $answersStmt->execute(['job_id' => (int) $id]);
        $screeningAnswers = [];
        foreach ($answersStmt->fetchAll() as $ans) {
            $screeningAnswers[$ans['application_id']][] = $ans;
        }
        
        $this->view('recruiter.applicants', [
            'pageTitle' => 'Applicants - ' . $job['title'], 'job' => $job,
            'applicants' => $applicants, 'statusCounts' => $statusCounts,
            'screeningAnswers' => $screeningAnswers,
        ], 'dashboard');
    }

    public function applicationsKanban(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        $job = (new Job())->findById((int) $id);
        if (!$job || !TeamAccessService::canAccessCompanyResource((int)Session::userId(), (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_applicants')) {
            $this->redirect(url('/recruiter/jobs'));
            return;
        }
        
        $applicants = (new Application())->getAllByJob((int) $id);
        
        // Batch preload candidate data for all applicants to eliminate N+1 queries during card match scoring
        if (!empty($applicants) && class_exists('JobMatchService')) {
            $seekerIds = array_column($applicants, 'jobseeker_id');
            JobMatchService::preloadSeekers($seekerIds);
        }
        
        // Group applicants by status — full hiring lifecycle
        $grouped = [
            'applied' => [],
            'under_review' => [],
            'shortlisted' => [],
            'interview' => [],
            'offered' => [],
            'hired' => [],
            'joined' => [],
            'rejected' => []
        ];
        
        $withdrawnCount = 0;
        foreach ($applicants as $app) {
            $status = $app['status'];
            if ($status === 'withdrawn') {
                $withdrawnCount++;
                continue;
            }
            // Unify 'selected' to 'offered' in kanban board columns
            if ($status === 'selected') {
                $status = 'offered';
            }
            if (isset($grouped[$status])) {
                $grouped[$status][] = $app;
            } else {
                $grouped['applied'][] = $app;
            }
        }
        
        $this->view('recruiter.applications_kanban', [
            'pageTitle' => 'Kanban Pipeline - ' . $job['title'],
            'job' => $job,
            'grouped' => $grouped,
            'withdrawnCount' => $withdrawnCount
        ], 'dashboard');
    }
    
    public function updateApplicantStatus(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!Session::isLoggedIn()) return;
        if (!$this->validateCsrf()) return;
        $appId = (int) $this->input('application_id');
        $notes = $this->input('notes');
        
        // Allowlist valid statuses (includes full hiring lifecycle)
        $allowedStatuses = ['applied','under_review','shortlisted','interview','offered','selected','hired','joined','rejected','withdrawn'];
        $status = $this->input('status');
        if (!in_array($status, $allowedStatuses, true)) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Invalid status value.'], 400); return; }
            $this->flash('error', 'Invalid status value.'); $this->back(); return;
        }
        
        // IDOR protection: verify application belongs to this recruiter's job
        $app = (new Application())->findById($appId);
        if (!$app) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Application not found.'], 404); return; }
            $this->flash('error', 'Application not found.'); $this->back(); return;
        }
        $job = (new Job())->findById($app['job_id']);
        if (!$job || !TeamAccessService::canAccessCompanyResource((int)Session::userId(), (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_applicants')) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Access denied.'], 403); return; }
            $this->flash('error', 'Access denied.'); $this->back(); return;
        }
        
        $appService = new ApplicationService();
        $expectedStatus = trim((string)$this->input('expected_status', '')) ?: null;
        $updRes = $appService->updateStatus($appId, $status, (int)Session::userId(), (string)($notes ?? ''), null, null, false, $expectedStatus);
        if (!$updRes['success']) {
            if ($this->isAjax()) {
                $httpCode = str_contains((string)($updRes['error'] ?? ''), 'Status conflict:') ? 409 : 400;
                $this->json(['success' => false, 'error' => $updRes['error']], $httpCode);
                return;
            }
            $this->flash('error', $updRes['error']);
            $this->back();
            return;
        }
        
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Status updated successfully!']);
            return;
        }
        $this->flash('success', 'Status updated!'); $this->back();
    }

    public function getApplicantDetails(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!Session::isLoggedIn()) return;
        $appId = (int) $id;
        
        $appModel = new Application();
        $app = $appModel->findById($appId);
        if (!$app) {
            $this->json(['success' => false, 'error' => 'Application not found.'], 404);
            return;
        }
        
        $job = (new Job())->findById((int)$app['job_id']);
        if (!$job || !TeamAccessService::canAccessCompanyResource((int)Session::userId(), (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_applicants')) {
            $this->json(['success' => false, 'error' => 'Access denied.'], 403);
            return;
        }
        
        // Fetch seeker information
        $db = getDB();
        $seekerId = (int)$app['jobseeker_id'];
        $viewerId = (int) Session::userId();

        // Privacy Isolation: Verify candidate has not blocked this recruiter's company
        $recStmt = $db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
        $recStmt->execute([$viewerId]);
        $recComp = $recStmt->fetch(PDO::FETCH_ASSOC);
        $recCompanyId = $recComp ? (int)($recComp['company_id'] ?? 0) : 0;
        if ($recCompanyId > 0) {
            $blockStmt = $db->prepare("SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1");
            $blockStmt->execute([$seekerId, $recCompanyId]);
            if ($blockStmt->fetch()) {
                $this->json(['success' => false, 'error' => 'Access denied. Candidate has blocked this company.'], 403);
                return;
            }
        }
        
        $userStmt = $db->prepare("SELECT id, full_name, email, mobile, profile_photo FROM users WHERE id = ? AND deleted_at IS NULL");
        $userStmt->execute([$seekerId]);
        $user = User::decryptRecord($userStmt->fetch() ?: null);
        
        $profileModel = new Profile();
        $profile = $profileModel->getByUserId($seekerId);
        
        $skills = [];
        $education = [];
        $experience = [];
        
        if ($profile) {
            $skills = $profileModel->getSkills((int)$profile['id']);
            $education = $profileModel->getEducation((int)$profile['id']);
            $experience = $profileModel->getExperience((int)$profile['id']);
        }
        
        // Fetch screening questions and candidate answers
        $qaStmt = $db->prepare("
            SELECT q.question_text, q.question_type, a.answer_text 
            FROM screening_questions q
            LEFT JOIN screening_answers a ON q.id = a.question_id AND a.application_id = ?
            WHERE q.job_id = ?
            ORDER BY q.sort_order ASC, q.id ASC
        ");
        $qaStmt->execute([$appId, $job['id']]);
        $screeningQA = $qaStmt->fetchAll();
        
        // Compute ATS Match score
        $match = calculateJobMatchScore((int)$job['id'], $seekerId);
        
        // Fetch latest scheduled interview if any
        $intStmt = $db->prepare("SELECT * FROM interview_schedules WHERE application_id = ? ORDER BY id DESC LIMIT 1");
        $intStmt->execute([$appId]);
        $interviewSchedule = $intStmt->fetch();

        // Record profile view authoritatively with atomic deduplication
        require_once dirname(__DIR__, 2) . '/Services/ProfileViewService.php';
        ProfileViewService::recordView($seekerId, $viewerId, 'recruiter');
        
        $this->json([
            'success' => true,
            'application' => [
                'id' => $app['id'],
                'status' => $app['status'],
                'applied_at' => $app['applied_at'],
                'resume_path' => $app['resume_path'],
                'cover_letter' => $app['cover_letter'],
                'recruiter_notes' => $app['recruiter_notes'] ?? '',
                'rating' => (int)($app['rating'] ?? 0),
                'withdrawal_reason' => $app['withdrawal_reason'] ?? null,
                'withdrawn_at' => $app['withdrawn_at'] ?? null,
                'submission_screenshot_path' => !empty($app['submission_screenshot_path']) ? url('secure-document/screenshots/' . basename($app['submission_screenshot_path'])) : null
            ],
            'candidate' => [
                'full_name' => $user['full_name'] ?? 'N/A',
                'email' => $user['email'] ?? 'N/A',
                'mobile' => $user['mobile'] ?? 'N/A',
                'profile_photo' => $user['profile_photo'] ?? null,
                'headline' => $profile['profile_headline'] ?? 'Fresh Graduate',
                'summary' => $profile['profile_summary'] ?? 'No summary provided.',
                'current_designation' => $profile['current_designation'] ?? null,
                'current_company' => $profile['current_company'] ?? null,
                'total_experience_years' => $profile['total_experience_years'] ?? 0,
                'city' => $profile['city'] ?? null,
                'state' => $profile['state'] ?? null,
                'skills' => $skills,
                'education' => $education,
                'experience' => $experience
            ],
            'screening_qa' => $screeningQA,
            'ats_match' => $match,
            'interview' => $interviewSchedule ?: null
        ]);
    }
    
    public function saveApplicantNotes(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!Session::isLoggedIn()) return;
        if (!$this->validateCsrf()) return;
        
        $appId = (int) $this->input('application_id');
        $notes = $this->input('notes');
        $rating = $this->input('rating');
        
        $appModel = new Application();
        $app = $appModel->findById($appId);
        if (!$app) {
            $this->json(['success' => false, 'error' => 'Application not found.'], 404);
            return;
        }
        
        $job = (new Job())->findById((int)$app['job_id']);
        if (!$job || !TeamAccessService::canAccessCompanyResource((int)Session::userId(), (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_applicants')) {
            $this->json(['success' => false, 'error' => 'Access denied.'], 403);
            return;
        }
        
        $updateData = [];
        if ($notes !== null) {
            $updateData['recruiter_notes'] = (string)$notes;
        }
        if ($rating !== null && $rating !== '') {
            $ratingVal = max(0, min(5, (int)$rating));
            $updateData['rating'] = $ratingVal > 0 ? $ratingVal : null;
        }
        
        if (empty($updateData)) {
            $this->json(['success' => true, 'message' => 'No changes submitted.']);
            return;
        }
        
        $updated = $appModel->update($appId, $updateData);
        if ($updated) {
            if (!empty($updateData['recruiter_notes']) && !empty($job['company_id'])) {
                TeamAccessService::notifyMentionedTeammates(
                    (int)$job['company_id'],
                    (int)Session::userId(),
                    (string)$updateData['recruiter_notes'],
                    $appId,
                    (int)$job['id'],
                    (string)$job['title']
                );
            }
            logActivity('recruiter_evaluation_updated', "Updated evaluation notes/rating for application #{$appId}", 'job_applications', $appId);
            $this->json([
                'success' => true, 
                'message' => 'Evaluation saved successfully!',
                'rating' => isset($updateData['rating']) ? (int)$updateData['rating'] : (int)($app['rating'] ?? 0),
                'notes' => $updateData['recruiter_notes'] ?? ($app['recruiter_notes'] ?? '')
            ]);
        } else {
            $this->json(['success' => false, 'error' => 'Failed to update evaluation.'], 500);
        }
    }

    /**
     * Batch / Bulk actions for recruiter applicants (bulk status update, bulk rejection)
     */
    public function batchApplicantAction(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!Session::isLoggedIn()) return;
        if (!$this->validateCsrf()) return;

        $action = trim((string)$this->input('action', 'status_update'));
        $appIds = $this->input('application_ids');
        if (!is_array($appIds)) {
            $appIds = array_filter(array_map('intval', explode(',', (string)$appIds)));
        } else {
            $appIds = array_map('intval', $appIds);
        }
        $appIds = array_values(array_filter(array_unique($appIds), fn($id) => $id > 0));

        if (empty($appIds)) {
            $err = 'No applications selected.';
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => $err], 400); return; }
            $this->flash('error', $err); $this->back(); return;
        }

        $userId = (int)Session::userId();
        $targetStatus = trim((string)$this->input('status', ''));
        $notes = trim((string)$this->input('notes', ''));

        if ($action === 'reject') {
            $targetStatus = 'rejected';
        }

        $allowedStatuses = ['applied','under_review','shortlisted','interview','offered','selected','hired','joined','rejected'];
        if (!in_array($targetStatus, $allowedStatuses, true)) {
            $err = 'Invalid target status for batch action.';
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => $err], 400); return; }
            $this->flash('error', $err); $this->back(); return;
        }

        $appService = new ApplicationService();
        $appModel = new Application();
        $jobModel = new Job();

        $processed = 0;
        $succeeded = 0;
        $failed = 0;
        $errors = [];

        // Optimized batch query to prevent N+1 queries: eager load applications and jobs in 1 single prepared statement
        $db = getDB();
        $inPlaceholders = implode(',', array_fill(0, count($appIds), '?'));
        $batchStmt = $db->prepare("
            SELECT a.id, a.job_id, a.status, j.recruiter_id, j.company_id 
            FROM job_applications a 
            JOIN jobs j ON a.job_id = j.id 
            WHERE a.id IN ({$inPlaceholders})
        ");
        $batchStmt->execute($appIds);
        $appsById = [];
        while ($row = $batchStmt->fetch(PDO::FETCH_ASSOC)) {
            $appsById[(int)$row['id']] = $row;
        }

        foreach ($appIds as $appId) {
            $processed++;
            if (!isset($appsById[$appId])) {
                $failed++;
                $errors[] = "Application #{$appId} not found.";
                continue;
            }

            $appRecord = $appsById[$appId];
            if (!TeamAccessService::canAccessCompanyResource($userId, (int)$appRecord['recruiter_id'], (int)($appRecord['company_id'] ?? 0), 'manage_applicants')) {
                $failed++;
                $errors[] = "Access denied for application #{$appId}.";
                continue;
            }

            $res = $appService->updateStatus($appId, $targetStatus, $userId, $notes ?: "Batch update to {$targetStatus}");
            if ($res['success']) {
                $succeeded++;
            } else {
                $failed++;
                $errors[] = "Application #{$appId}: " . ($res['error'] ?? 'Update failed');
            }
        }

        logActivity('batch_applicant_action', "Batch {$targetStatus}: {$succeeded} succeeded, {$failed} failed", 'job_applications');

        $msg = "Batch action processed: {$succeeded} updated successfully" . ($failed > 0 ? ", {$failed} failed." : ".");
        if ($this->isAjax()) {
            $this->json([
                'success' => $succeeded > 0,
                'message' => $msg,
                'succeeded' => $succeeded,
                'failed' => $failed,
                'total' => $processed,
                'errors' => $errors
            ], $succeeded > 0 ? 200 : 400);
            return;
        }

        $this->flash($succeeded > 0 ? 'success' : 'error', $msg);
        $this->back();
    }
    
    public function interviews(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();
        $db = getDB();

        // Get recruiter's company_id
        $rpStmt = $db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ?");
        $rpStmt->execute([$userId]);
        $companyId = (int)($rpStmt->fetchColumn() ?: 0);

        // Fetch all interviews scheduled by this recruiter or for jobs of this company
        $stmt = $db->prepare("
            SELECT i.*,
                   ja.id as app_id, ja.status as app_status, ja.applied_at,
                   j.id as job_id, j.title as job_title, j.slug as job_slug,
                   u.id as candidate_id, u.full_name as candidate_name, u.email as candidate_email, u.mobile as candidate_mobile,
                   u.profile_photo as candidate_photo
            FROM interview_schedules i
            JOIN job_applications ja ON i.application_id = ja.id
            JOIN jobs j ON ja.job_id = j.id
            JOIN users u ON ja.jobseeker_id = u.id
            WHERE (i.scheduled_by = :uid1 OR j.recruiter_id = :uid2 OR (j.company_id = :cid AND :cid_check > 0))
              AND ja.deleted_at IS NULL AND j.deleted_at IS NULL AND u.deleted_at IS NULL
            ORDER BY i.interview_date ASC, i.interview_time ASC
        ");
        $stmt->execute([
            'uid1'      => $userId,
            'uid2'      => $userId,
            'cid'       => $companyId,
            'cid_check' => $companyId
        ]);
        $allInterviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($allInterviews as &$ivRow) {
            if (!empty($ivRow['candidate_mobile']) && is_string($ivRow['candidate_mobile'])) {
                $ivRow['candidate_mobile'] = \App\Core\Crypto::decryptField($ivRow['candidate_mobile'], 'users.mobile', false);
            }
        }
        unset($ivRow);

        $upcoming = [];
        $past = [];

        foreach ($allInterviews as $iv) {
            $schedDateTime = $iv['interview_date'] . ' ' . $iv['interview_time'];
            if (in_array($iv['status'], ['scheduled', 'rescheduled'], true) && $schedDateTime >= date('Y-m-d 00:00:00')) {
                $upcoming[] = $iv;
            } else {
                $past[] = $iv;
            }
        }

        $this->view('recruiter.interviews', [
            'pageTitle'  => 'Interview Schedules & Candidate Rooms',
            'upcoming'   => $upcoming,
            'past'       => $past,
            'totalCount' => count($allInterviews),
            'kycStatus'  => $this->getKycStatus()
        ], 'dashboard');
    }

    public function scheduleInterview(): void {
        $this->requireRole(ROLE_RECRUITER); if (!$this->validateCsrf()) return;
        
        if ($this->getKycStatus() !== 'approved') {
            $msg = 'Please complete your employer KYC verification to schedule candidate interviews.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $msg], 403);
                return;
            }
            $this->flash('error', $msg);
            $this->redirect(url('/recruiter/approval'));
            return;
        }

        $db = getDB();
        
        $appId = (int) $this->input('application_id');
        
        // IDOR protection: verify application belongs to this recruiter's job
        $app = (new Application())->findById($appId);
        if (!$app) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Application not found.'], 404); return; }
            $this->flash('error', 'Application not found.'); $this->back(); return;
        }
        $job = (new Job())->findById($app['job_id']);
        if (!$job || !TeamAccessService::canAccessCompanyResource((int)Session::userId(), (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'conduct_interviews')) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Access denied.'], 403); return; }
            $this->flash('error', 'Access denied.'); $this->back(); return;
        }
        
        $type = (string) $this->input('interview_type', 'in_app');
        $allowedTypes = ['in_app', 'online', 'offline', 'phone'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'in_app';
        }

        $meetingLink = trim((string)$this->input('meeting_link', ''));
        $location = trim((string)$this->input('location', ''));
        $date = trim((string)$this->input('interview_date', ''));
        $time = trim((string)$this->input('interview_time', ''));
        $notes = trim((string)$this->input('notes', ''));

        $interviewService = app(InterviewService::class);
        $res = $interviewService->schedule($appId, (int)Session::userId(), $date, $time, $type, $location, $meetingLink, $notes);

        if (!$res['success']) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $res['error']], 400);
                return;
            }
            $this->flash('error', $res['error']);
            $this->back();
            return;
        }

        if ($this->isAjax()) {
            $this->json([
                'success' => true,
                'message' => 'Interview scheduled successfully!',
                'interview' => [
                    'application_id' => $appId,
                    'date' => $date,
                    'time' => $time,
                    'type' => $type,
                    'meeting_link' => $res['meeting_link'] ?? '',
                    'room_token' => $res['room_token'] ?? null
                ]
            ]);
            return;
        }
        
        $this->flash('success', 'Interview scheduled!'); $this->back();
    }
    
    /**
     * Submit post-interview feedback and rating
     */
    public function interviewFeedback(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        $db = getDB();
        
        $scheduleId = (int) $this->input('schedule_id');
        $feedback = trim((string) $this->input('feedback', ''));
        $rawRating = (int) $this->input('rating', 0);
        $rawStatus = trim((string)($this->input('interview_status') ?: $this->input('status', 'completed')));
        $allowedIvStatuses = ['scheduled', 'rescheduled', 'completed', 'no_show', 'cancelled'];
        $status = in_array($rawStatus, $allowedIvStatuses, true) ? $rawStatus : 'completed';

        // Rating is optional when logging no_show/cancelled; only clamp 1..5 if supplied
        $rating = $rawRating > 0 ? max(1, min(5, $rawRating)) : 0;
        
        // Verify interview belongs to this recruiter or an authorized company teammate
        $stmt = $db->prepare("
            SELECT isch.*, ja.job_id, ja.jobseeker_id, j.title as job_title, j.recruiter_id as job_recruiter_id, j.company_id as job_company_id
            FROM interview_schedules isch 
            INNER JOIN job_applications ja ON isch.application_id = ja.id 
            INNER JOIN jobs j ON ja.job_id = j.id 
            WHERE isch.id = ?
        ");
        $stmt->execute([$scheduleId]);
        $interview = $stmt->fetch();
        $userId = (int)Session::userId();
        $canReviewInterview = $interview && (
            class_exists('TeamAccessService')
                ? TeamAccessService::canAccessCompanyResource($userId, (int)$interview['job_recruiter_id'], (int)($interview['job_company_id'] ?? 0), 'conduct_interviews')
                : ((int)$interview['job_recruiter_id'] === $userId)
        );

        if (!$canReviewInterview) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Interview not found.'], 404); return; }
            $this->flash('error', 'Interview not found.'); $this->back(); return;
        }
        
        // Update feedback & schedule status
        $clearTokenSql = ($status === 'cancelled') ? ', room_token = NULL' : '';
        $stmt = $db->prepare("UPDATE interview_schedules SET feedback = ?, status = ?{$clearTokenSql}, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$feedback, $status, $scheduleId]);
        if ($status === 'cancelled') {
            $db->prepare("UPDATE video_interviews SET status = 'cancelled', updated_at = NOW() WHERE interview_schedule_id = ?")->execute([$scheduleId]);
            if (!empty($interview['room_token']) && class_exists('Cache')) {
                Cache::forget('room_sched_status_' . $interview['room_token']);
            }
            try {
                if (class_exists('NotificationService') && !empty($interview['jobseeker_id'])) {
                    $cancelMsg = 'Your interview for "' . ($interview['job_title'] ?? 'this role') . '" has been cancelled.';
                    if ($feedback !== '') {
                        $cancelMsg .= ' Reason: ' . $feedback;
                    }
                    (new NotificationService())->send(
                        (int)$interview['jobseeker_id'],
                        'Interview Cancelled',
                        $cancelMsg,
                        'interview',
                        url('/seeker/interviews'),
                        'fa-calendar-times'
                    );
                }
            } catch (\Throwable $ne) {
                error_log('RecruiterApplicantTrait::interviewFeedback cancel notification error: ' . $ne->getMessage());
            }
        }

        // Synchronize with detailed feedback table when rating or evaluation notes were provided
        if ($rating > 0 || $feedback !== '') {
            $detailedPayload = [
                'notes' => $feedback,
            ];
            if ($rating > 0) {
                $detailedPayload['overall_score'] = $rating;
                $detailedPayload['overall_recommendation'] = ($rating >= 4 ? 'hire' : ($rating <= 2 ? 'no_hire' : 'neutral'));
            }
            (new InterviewService())->saveDetailedFeedback($scheduleId, $detailedPayload, [
                'author_role' => 'recruiter',
                'author_id'   => (int)Session::userId(),
                'author_name' => Session::get('user_name') ?: 'Recruiter'
            ]);
        }
        
        logActivity('interview_feedback', "Feedback submitted for interview #{$scheduleId} (rating: {$rating})", 'interview_schedules', $scheduleId);
        
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Feedback saved successfully.']);
            return;
        }
        $this->flash('success', 'Interview feedback saved!'); $this->back();
    }

    public function exportApplicants(string $jobId): void {
        $this->requireRole(ROLE_RECRUITER);
        
        if ($this->getKycStatus() !== 'approved') {
            $this->flash('error', 'Please complete your employer KYC verification to export applicant data.');
            $this->redirect(url('/recruiter/approval'));
            return;
        }

        $jobId = (int)$jobId;
        $job = (new Job())->findById($jobId);
        if (!$job || !TeamAccessService::canAccessCompanyResource((int)Session::userId(), (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_applicants')) {
            $this->flash('error', 'Job not found.');
            $this->redirect(url('/recruiter/jobs'));
            return;
        }

        $db = getDB();
        $stmt = $db->prepare("SELECT a.id, u.full_name, u.email, u.mobile, a.status, a.applied_at,
                                     jp.city, jp.total_experience_years, jp.profile_headline
                              FROM job_applications a
                              JOIN users u ON u.id = a.jobseeker_id
                              LEFT JOIN jobseeker_profiles jp ON jp.user_id = u.id
                              WHERE a.job_id = :jid AND a.deleted_at IS NULL AND u.deleted_at IS NULL ORDER BY a.applied_at DESC");
        $stmt->execute(['jid' => $jobId]);

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="applicants_job_' . $jobId . '_' . date('Ymd_His') . '.csv"');
            header('X-Accel-Buffering: no');
            header('Cache-Control: no-cache, no-store, must-revalidate');
        }

        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Application ID', 'Full Name', 'Email', 'Phone', 'Status', 'City', 'Experience (Years)', 'Headline', 'Applied At']);

        $sanitizeCsv = function(mixed $val): string {
            if ($val === null) return '';
            $str = str_replace(chr(0), '', (string)$val);
            // Defense against CSV / Spreadsheet Formula Injection (CWE-1236)
            if (preg_match('/^[\=\+\-\@\t\r]/', $str)) {
                $str = "'" . $str;
            }
            return $str;
        };

        // Stream row-by-row to prevent memory exhaustion on large applicant lists
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $decMob = !empty($row['mobile']) ? \App\Core\Crypto::decryptField((string)$row['mobile'], 'users.mobile', false) : '';
            fputcsv($out, [
                $row['id'],
                $sanitizeCsv($row['full_name'] ?? ''),
                $sanitizeCsv($row['email'] ?? ''),
                $sanitizeCsv($decMob !== '' ? $decMob : 'N/A'),
                statusLabel($row['status']),
                $sanitizeCsv($row['city'] ?? 'N/A'),
                $sanitizeCsv((string)($row['total_experience_years'] ?? '0')),
                $sanitizeCsv($row['profile_headline'] ?? 'N/A'),
                $row['applied_at']
            ]);
            fflush($out);
        }
        fclose($out);
        if (PHP_SAPI !== 'cli') {
            exit;
        }
    }
}
