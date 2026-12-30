<?php
/**
 * NexHire - Interview Room Presence, Access Control & Session Lifecycle Trait
 * Extracted from InterviewController to keep SQL and transactions in InterviewService.
 */
trait InterviewRoomTrait {

    /**
     * Resolve room details and verify seeker/recruiter/team/panelist authorization.
     *
     * @param array<string, mixed>|null $currUser
     * @return array<string, mixed>
     */
    public function resolveRoomAccess(
        string $token,
        ?int $userId,
        ?string $userRole,
        string $panelToken,
        ?array $currUser,
        bool $markPanelJoined = false
    ): array {
        $stmt = $this->db->prepare('
            SELECT i.*, a.job_id, a.jobseeker_id, a.status as app_status, a.resume_path,
                   j.title as job_title, j.company_id, c.name as company_name, c.logo_path as company_logo,
                   u_seek.full_name as seeker_name, u_seek.email as seeker_email,
                   u_rec.full_name as recruiter_name
            FROM interview_schedules i
            JOIN job_applications a ON i.application_id = a.id
            JOIN jobs j ON a.job_id = j.id
            LEFT JOIN companies c ON j.company_id = c.id
            JOIN users u_seek ON a.jobseeker_id = u_seek.id
            JOIN users u_rec ON i.scheduled_by = u_rec.id
            WHERE i.room_token = :token LIMIT 1
        ');
        $stmt->execute(['token' => $token]);
        $interview = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$interview) {
            return ['status' => 404];
        }

        $isSeeker = ($userId !== null && $userId === (int)$interview['jobseeker_id']);
        $isLeadRecruiter = ($userId !== null && $userId === (int)$interview['scheduled_by']);
        $panelistRecord = null;

        if ($panelToken !== '') {
            $panStmt = $this->db->prepare('SELECT * FROM interview_panelists WHERE room_token = ? AND invite_token = ? LIMIT 1');
            $panStmt->execute([$token, $panelToken]);
            $panelistRecord = $panStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($panelistRecord && $markPanelJoined) {
                $this->db->prepare("UPDATE interview_panelists SET status = 'joined', joined_at = NOW() WHERE id = ?")
                         ->execute([(int)$panelistRecord['id']]);
            }
        } elseif ($currUser && !empty($currUser['email'])) {
            $panStmt = $this->db->prepare('SELECT * FROM interview_panelists WHERE room_token = ? AND email = ? LIMIT 1');
            $panStmt->execute([$token, $currUser['email']]);
            $panelistRecord = $panStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $isInvitedPanelist = !empty($panelistRecord);

        $inferredRole = null;
        if (!$userRole && $currUser && !empty($currUser['role'])) {
            $userRole = (string)$currUser['role'];
            $inferredRole = $userRole;
        }
        if (!$userRole) {
            $userRole = $isInvitedPanelist ? 'panelist' : ($isSeeker ? ROLE_JOBSEEKER : 'guest');
        }

        $isAdmin = ($userRole === ROLE_ADMIN);
        $isCompanyRecruiter = false;
        if ($userRole === ROLE_RECRUITER && $userId !== null && $userId > 0) {
            if (class_exists('TeamAccessService')) {
                $isCompanyRecruiter = TeamAccessService::canAccessCompanyResource(
                    $userId,
                    (int)$interview['scheduled_by'],
                    (int)($interview['company_id'] ?? 0),
                    'conduct_interviews'
                );
            } else {
                $isCompanyRecruiter = $this->isRecruiterInCompany($userId, (int)($interview['company_id'] ?? 0));
            }
        }

        $isRecruiterOrPanel = $isLeadRecruiter || $isCompanyRecruiter || $isAdmin || $isInvitedPanelist;
        if (!$isSeeker && !$isRecruiterOrPanel) {
            return ['status' => 403];
        }

        // Reject closed/expired room tokens (scheduled end time + 24h grace window)
        $roomStatus = strtolower((string)($interview['status'] ?? ''));
        if (in_array($roomStatus, ['completed', 'cancelled', 'no_show'], true)) {
            return ['status' => 410, 'interview' => $interview, 'reason' => 'ended'];
        }
        if (!empty($interview['interview_date']) && !empty($interview['interview_time'])) {
            $durMins = max(15, (int)($interview['duration_minutes'] ?? 45));
            $scheduledEnd = strtotime((string)$interview['interview_date'] . ' ' . (string)$interview['interview_time']);
            if ($scheduledEnd !== false && ($scheduledEnd + ($durMins * 60) + 86400) < time()) {
                return ['status' => 410, 'interview' => $interview, 'reason' => 'expired'];
            }
        }

        return [
            'status'             => 200,
            'interview'          => $interview,
            'userId'             => $userId,
            'userRole'           => $userRole,
            'inferredRole'       => $inferredRole,
            'currUser'           => $currUser,
            'isSeeker'           => $isSeeker,
            'isLeadRecruiter'    => $isLeadRecruiter,
            'isInvitedPanelist'  => $isInvitedPanelist,
            'panelistRecord'     => $panelistRecord,
            'isAdmin'            => $isAdmin,
            'isRecruiterOrPanel' => $isRecruiterOrPanel,
        ];
    }

    /**
     * Load decrypted candidate user, profile, skills, and education details for interviewers.
     *
     * @return array{
     *     candidateUser: array<string, mixed>|null,
     *     profile: array<string, mixed>|null,
     *     skills: array<int, array<string, mixed>>,
     *     education: array<int, array<string, mixed>>
     * }
     */
    public function getRoomCandidateSnapshot(int $jobseekerId): array {
        $uCandStmt = $this->db->prepare('SELECT id, full_name, email, mobile, profile_photo FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $uCandStmt->execute([$jobseekerId]);
        $candidateUser = \App\Core\Crypto::decryptRow($uCandStmt->fetch(PDO::FETCH_ASSOC) ?: null, ['mobile' => 'users.mobile'], false);

        $profStmt = $this->db->prepare('SELECT * FROM jobseeker_profiles WHERE user_id = :uid LIMIT 1');
        $profStmt->execute(['uid' => $jobseekerId]);
        $profile = \App\Core\Crypto::decryptRow($profStmt->fetch(PDO::FETCH_ASSOC) ?: null, [
            'date_of_birth' => 'jobseeker_profiles.date_of_birth',
            'address'       => 'jobseeker_profiles.address',
        ], false);

        $skills = [];
        $education = [];
        if ($profile && !empty($profile['id'])) {
            $skStmt = $this->db->prepare('SELECT skill_name, proficiency_level FROM jobseeker_skills WHERE profile_id = ? ORDER BY id ASC');
            $skStmt->execute([(int)$profile['id']]);
            $skills = $skStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $edStmt = $this->db->prepare('SELECT degree, field_of_study, institution, year_of_passing, percentage FROM jobseeker_education WHERE profile_id = ? ORDER BY year_of_passing DESC');
            $edStmt->execute([(int)$profile['id']]);
            $education = $edStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        return [
            'candidateUser' => $candidateUser,
            'profile'       => $profile,
            'skills'        => $skills,
            'education'     => $education,
        ];
    }

    /**
     * Set started_at timestamp on first room join when unset and return the active timestamp string.
     */
    public function ensureStartedAtTimestamp(int $interviewId, ?string $currentStartedAt): string {
        if (!empty($currentStartedAt)) {
            return $currentStartedAt;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->prepare('UPDATE interview_schedules SET started_at = ? WHERE id = ? AND started_at IS NULL')
                 ->execute([$now, $interviewId]);
        return $now;
    }

    /**
     * Persist recruiter feedback status update, sync application state, log activity, and resolve redirect job ID.
     *
     * @return array{found: bool, jobId?: int|null}
     */
    public function saveRecruiterOutcome(
        int $interviewId,
        int $userId,
        string $status,
        string $feedback,
        ?string $appStatusChange
    ): array {
        $stmt = $this->db->prepare('SELECT * FROM interview_schedules WHERE id = :id AND scheduled_by = :uid LIMIT 1');
        $stmt->execute(['id' => $interviewId, 'uid' => $userId]);
        $interview = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$interview) {
            return ['found' => false];
        }

        $this->updateStatus($interviewId, $status, $userId, $feedback);

        $appStatus = 'interview';
        if ($status === 'completed') {
            if (in_array($appStatusChange, ['selected', 'rejected', 'under_review'], true)) {
                $appStatus = (string)$appStatusChange;
            }
        } elseif ($status === 'cancelled') {
            $appStatus = 'under_review';
        }

        (new Application())->updateStatus((int)$interview['application_id'], $appStatus, $feedback);

        $this->db->prepare("
            INSERT INTO activity_log (user_id, action, description, created_at) 
            VALUES (:uid, 'interview_completed', :desc, NOW())
        ")->execute([
            'uid'  => $userId,
            'desc' => "Logged feedback for interview ID {$interviewId} (Status: {$status})",
        ]);

        $appInfoStmt = $this->db->prepare('SELECT job_id FROM job_applications WHERE id = ?');
        $appInfoStmt->execute([(int)$interview['application_id']]);
        $appInfo = $appInfoStmt->fetch(PDO::FETCH_ASSOC);

        return [
            'found' => true,
            'jobId' => $appInfo ? (int)$appInfo['job_id'] : null,
        ];
    }

    /**
     * Validate room presence authorization, upsert caller heartbeat, and list active peers.
     *
     * @return array{status: int, message?: string, participants?: array<int, array<string, mixed>>, count?: int}
     */
    public function processRoomHeartbeat(
        string $token,
        string $panelToken,
        ?int $userId,
        ?string $userRole,
        string $peerId,
        string $name,
        string $role,
        int $cam,
        int $mic,
        int $screen
    ): array {
        $db = $this->db;
        $interview = Cache::remember('room_sched_status_' . $token, 15, static function () use ($db, $token) {
            $chkStmt = $db->prepare('
                SELECT i.id, i.status, i.scheduled_by, a.jobseeker_id, j.company_id, j.recruiter_id
                FROM interview_schedules i
                JOIN job_applications a ON i.application_id = a.id
                JOIN jobs j ON a.job_id = j.id
                WHERE i.room_token = ? LIMIT 1
            ');
            $chkStmt->execute([$token]);
            return $chkStmt->fetch(PDO::FETCH_ASSOC) ?: false;
        });

        if (!is_array($interview) || in_array($interview['status'], ['completed', 'cancelled', 'no_show'], true)) {
            return ['status' => 404, 'message' => 'Interview room is closed or does not exist.'];
        }

        $isSeeker = ($userId !== null && $userId > 0 && $userId === (int)$interview['jobseeker_id']);
        $isLeadRecruiter = ($userId !== null && $userId > 0 && $userId === (int)$interview['scheduled_by']);
        $isJobOwner = ($userId !== null && $userId > 0 && $userId === (int)$interview['recruiter_id']);
        $isAdmin = ($userRole === ROLE_ADMIN);
        $isCompanyRecruiter = ($userRole === ROLE_RECRUITER && $userId !== null && $userId > 0)
            ? $this->isRecruiterInCompany($userId, (int)($interview['company_id'] ?? 0))
            : false;

        $isPanelist = false;
        if ($panelToken !== '') {
            $panStmt = $db->prepare('SELECT id FROM interview_panelists WHERE room_token = ? AND invite_token = ? LIMIT 1');
            $panStmt->execute([$token, $panelToken]);
            $isPanelist = (bool)$panStmt->fetch(PDO::FETCH_ASSOC);
        }

        if (!$isSeeker && !$isLeadRecruiter && !$isJobOwner && !$isCompanyRecruiter && !$isAdmin && !$isPanelist) {
            return ['status' => 403, 'message' => 'Unauthorized: You are not an authorized participant of this interview.'];
        }

        // Sanitize client-supplied participant display metadata against stored DOM XSS
        $name = mb_substr(trim(strip_tags($name)), 0, 80) ?: 'Participant';
        $role = mb_substr(trim(strip_tags($role)), 0, 40) ?: 'Attendee';

        if ($peerId === '') {
            return ['status' => 400, 'message' => 'peer_id is required'];
        }

        $stmt = $db->prepare('
            INSERT INTO interview_room_participants 
            (room_token, peer_id, user_id, participant_name, participant_role, is_camera_on, is_mic_on, is_sharing_screen, joined_at, last_seen)
            VALUES (:token, :peer, :uid, :name, :role, :cam, :mic, :screen, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
            participant_name = VALUES(participant_name),
            participant_role = VALUES(participant_role),
            is_camera_on = VALUES(is_camera_on),
            is_mic_on = VALUES(is_mic_on),
            is_sharing_screen = VALUES(is_sharing_screen),
            last_seen = NOW()
        ');
        $stmt->execute([
            'token'  => $token,
            'peer'   => $peerId,
            'uid'    => ($userId && $userId > 0) ? $userId : null,
            'name'   => $name,
            'role'   => $role,
            'cam'    => $cam,
            'mic'    => $mic,
            'screen' => $screen,
        ]);

        $pStmt = $db->prepare('
            SELECT peer_id, user_id, participant_name, participant_role, is_camera_on, is_mic_on, is_sharing_screen, joined_at
            FROM interview_room_participants
            WHERE room_token = :token AND last_seen >= (NOW() - INTERVAL 15 SECOND)
            ORDER BY joined_at ASC
        ');
        $pStmt->execute(['token' => $token]);
        $activeParticipants = $pStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if (mt_rand(1, 10) === 1) {
            $db->prepare('DELETE FROM interview_room_participants WHERE room_token = :token AND last_seen < (NOW() - INTERVAL 25 SECOND)')
               ->execute(['token' => $token]);
        }

        return [
            'status'       => 200,
            'participants' => $activeParticipants,
            'count'        => count($activeParticipants),
        ];
    }

    /**
     * Remove a peer from active conference participants on exit.
     */
    public function removeRoomParticipant(string $token, string $peerId): void {
        if ($peerId === '') {
            return;
        }
        $this->db->prepare('DELETE FROM interview_room_participants WHERE room_token = :token AND peer_id = :peer')
                 ->execute(['token' => $token, 'peer' => $peerId]);
    }

    /**
     * Verify host/company/panelist permissions and save evaluation notes for an interview room.
     *
     * @return array{status: int, message: string}
     */
    public function saveEvaluationNotes(
        string $token,
        ?int $userId,
        ?string $userRole,
        string $guestPanelToken,
        string $notes
    ): array {
        $stmt = $this->db->prepare('
            SELECT i.*, j.company_id
            FROM interview_schedules i
            JOIN job_applications a ON i.application_id = a.id
            JOIN jobs j ON a.job_id = j.id
            WHERE i.room_token = ? LIMIT 1
        ');
        $stmt->execute([$token]);
        $interview = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$interview) {
            return ['status' => 404, 'message' => 'Interview session not found.'];
        }

        $isLeadRecruiter = ($userId !== null && $userId > 0 && $userId === (int)$interview['scheduled_by']);
        $isAdmin = ($userRole === ROLE_ADMIN);
        $isCompanyRecruiter = ($userRole === ROLE_RECRUITER && $userId !== null && $userId > 0)
            ? $this->isRecruiterInCompany($userId, (int)($interview['company_id'] ?? 0))
            : false;

        $isPanelist = false;
        if ($guestPanelToken !== '') {
            $panStmt = $this->db->prepare('SELECT id FROM interview_panelists WHERE room_token = ? AND invite_token = ? LIMIT 1');
            $panStmt->execute([$token, $guestPanelToken]);
            $isPanelist = (bool)$panStmt->fetch(PDO::FETCH_ASSOC);
        }

        if (!$isLeadRecruiter && !$isCompanyRecruiter && !$isAdmin && !$isPanelist) {
            return ['status' => 403, 'message' => 'Unauthorized: Only the hiring team can edit interview evaluation notes.'];
        }

        $this->db->prepare('UPDATE interview_schedules SET notes = :notes, updated_at = NOW() WHERE room_token = :token')
                 ->execute(['notes' => $notes, 'token' => $token]);

        return ['status' => 200, 'message' => 'Evaluation notes saved successfully!'];
    }

    /**
     * Verify host/team authorization and insert a panelist invitation transactionally.
     *
     * @return array{status: int, message?: string, interview?: array<string, mixed>, inviteToken?: string}
     */
    public function createPanelistRoomInvite(
        string $token,
        ?int $userId,
        ?string $userRole,
        string $panelEmail,
        string $panelName,
        string $panelRole
    ): array {
        $stmt = $this->db->prepare('
            SELECT i.*, j.company_id, j.title as job_title, c.name as company_name,
                   u_rec.full_name as recruiter_name, u_seek.full_name as seeker_name
            FROM interview_schedules i
            JOIN job_applications a ON i.application_id = a.id
            JOIN jobs j ON a.job_id = j.id
            LEFT JOIN companies c ON j.company_id = c.id
            JOIN users u_seek ON a.jobseeker_id = u_seek.id
            JOIN users u_rec ON i.scheduled_by = u_rec.id
            WHERE i.room_token = ? LIMIT 1
        ');
        $stmt->execute([$token]);
        $interview = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$interview) {
            return ['status' => 404, 'message' => 'Interview session not found.'];
        }

        $isLeadRecruiter = ($userId !== null && $userId === (int)$interview['scheduled_by']);
        $isAdmin = ($userRole === ROLE_ADMIN);
        $isCompanyRecruiter = ($userRole === ROLE_RECRUITER && $userId !== null && $userId > 0)
            ? $this->isRecruiterInCompany($userId, (int)($interview['company_id'] ?? 0))
            : false;

        if (!$isLeadRecruiter && !$isCompanyRecruiter && !$isAdmin) {
            return ['status' => 403, 'message' => 'Only the host or hiring team can invite panelists.'];
        }

        $inviteToken = bin2hex(random_bytes(24));

        $this->db->beginTransaction();
        try {
            $ins = $this->db->prepare("
                INSERT INTO interview_panelists 
                (interview_id, room_token, email, name, role_title, invite_token, invited_by, status, invited_at)
                VALUES (:iid, :token, :email, :name, :role, :itoken, :by, 'invited', NOW())
            ");
            $ins->execute([
                'iid'    => (int)$interview['id'],
                'token'  => $token,
                'email'  => $panelEmail,
                'name'   => $panelName,
                'role'   => $panelRole,
                'itoken' => $inviteToken,
                'by'     => ($userId && $userId > 0) ? $userId : (int)$interview['scheduled_by'],
            ]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Failed recording interview panelist: ' . $e->getMessage());
            return ['status' => 500, 'message' => 'Failed to record panelist invitation.'];
        }

        return [
            'status'      => 200,
            'interview'   => $interview,
            'inviteToken' => $inviteToken,
        ];
    }

    /**
     * Authorize and fetch full interview details for RFC 5545 .ics calendar generation.
     *
     * @return array{status: int, interview?: array<string, mixed>}
     */
    public function getAuthorizedCalendarInterview(
        string $tokenOrId,
        ?int $userId,
        ?string $userRole,
        string $panelToken
    ): array {
        $isIdLookup = str_starts_with($tokenOrId, 'id-') && ctype_digit(substr($tokenOrId, 3));
        $whereSql = $isIdLookup ? 'i.id = :val' : 'i.room_token = :val';
        $paramVal = $isIdLookup ? (int)substr($tokenOrId, 3) : $tokenOrId;

        $stmt = $this->db->prepare("
            SELECT i.*, a.job_id, a.jobseeker_id,
                   j.title as job_title, j.company_id, c.name as company_name,
                   u_seek.full_name as seeker_name, u_seek.email as seeker_email,
                   u_rec.full_name as recruiter_name, u_rec.email as recruiter_email
            FROM interview_schedules i
            JOIN job_applications a ON i.application_id = a.id
            JOIN jobs j ON a.job_id = j.id
            LEFT JOIN companies c ON j.company_id = c.id
            JOIN users u_seek ON a.jobseeker_id = u_seek.id
            JOIN users u_rec ON i.scheduled_by = u_rec.id
            WHERE {$whereSql} LIMIT 1
        ");
        $stmt->execute(['val' => $paramVal]);
        $interview = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$interview) {
            return ['status' => 404];
        }

        $isSeeker = ($userId !== null && $userId === (int)$interview['jobseeker_id']);
        $isLeadRecruiter = ($userId !== null && $userId === (int)$interview['scheduled_by']);
        $isAdmin = ($userRole === ROLE_ADMIN);

        $isCompanyRecruiter = false;
        if ($userRole === ROLE_RECRUITER && $userId !== null) {
            if (class_exists('TeamAccessService') && TeamAccessService::canAccessCompanyResource($userId, (int)$interview['scheduled_by'], (int)($interview['company_id'] ?? 0), 'conduct_interviews')) {
                $isCompanyRecruiter = true;
            } else {
                $isCompanyRecruiter = $this->isRecruiterInCompany($userId, (int)($interview['company_id'] ?? 0));
            }
        }

        $isPanelist = false;
        if ($panelToken !== '' && !empty($interview['room_token'])) {
            $pStmt = $this->db->prepare('SELECT id FROM interview_panelists WHERE room_token = ? AND invite_token = ? LIMIT 1');
            $pStmt->execute([(string)$interview['room_token'], $panelToken]);
            $isPanelist = (bool)$pStmt->fetchColumn();
        }

        if (!$isSeeker && !$isLeadRecruiter && !$isCompanyRecruiter && !$isAdmin && !$isPanelist) {
            return ['status' => 403];
        }

        return [
            'status'    => 200,
            'interview' => $interview,
        ];
    }

    /**
     * Authorize host and conclude interview meeting transactionally.
     *
     * @return array{status: int, message: string}
     */
    public function concludeMeeting(
        string $token,
        ?int $userId,
        ?string $userRole,
        string $feedback,
        string $appStatus
    ): array {
        $stmt = $this->db->prepare('
            SELECT i.*, j.company_id, a.id as app_id
            FROM interview_schedules i
            JOIN job_applications a ON i.application_id = a.id
            JOIN jobs j ON a.job_id = j.id
            WHERE i.room_token = ? LIMIT 1
        ');
        $stmt->execute([$token]);
        $interview = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$interview) {
            return ['status' => 404, 'message' => 'Interview schedule not found.'];
        }

        $isLeadRecruiter = ($userId !== null && $userId === (int)$interview['scheduled_by']);
        $isAdmin = ($userRole === ROLE_ADMIN);
        $isCompanyRecruiter = ($userRole === ROLE_RECRUITER && $userId !== null)
            ? $this->isRecruiterInCompany($userId, (int)($interview['company_id'] ?? 0))
            : false;

        if (!$isLeadRecruiter && !$isCompanyRecruiter && !$isAdmin) {
            return ['status' => 403, 'message' => 'Unauthorized. Only the meeting host can end the meeting.'];
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare("
                UPDATE interview_schedules 
                SET status = 'completed', feedback = :feedback, updated_at = NOW() 
                WHERE id = :id
            ")->execute([
                'feedback' => $feedback !== '' ? $feedback : ($interview['notes'] ?? 'Interview concluded by host.'),
                'id'       => (int)$interview['id'],
            ]);

            if (class_exists('Application')) {
                (new Application())->updateStatus((int)$interview['application_id'], $appStatus, $feedback);
            } else {
                $this->db->prepare('UPDATE job_applications SET status = ?, updated_at = NOW() WHERE id = ?')
                         ->execute([$appStatus, (int)$interview['application_id']]);
            }

            $this->db->prepare('DELETE FROM interview_room_participants WHERE room_token = ?')->execute([$token]);

            $this->db->prepare("
                INSERT INTO activity_log (user_id, action, description, created_at) 
                VALUES (:uid, 'interview_concluded', :desc, NOW())
            ")->execute([
                'uid'  => $userId,
                'desc' => "Concluded interview room {$token} for application {$interview['application_id']}",
            ]);

            $this->db->commit();
            Cache::forget('room_sched_status_' . $token);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Failed ending interview meeting: ' . $e->getMessage());
            return ['status' => 500, 'message' => 'Failed to conclude interview session.'];
        }

        return ['status' => 200, 'message' => 'Interview ended for everyone.'];
    }

    private function isRecruiterInCompany(int $userId, int $companyId): bool {
        if ($userId <= 0 || $companyId <= 0) {
            return false;
        }
        $recComp = $this->db->prepare('SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1');
        $recComp->execute([$userId]);
        $cRow = $recComp->fetch(PDO::FETCH_ASSOC);
        return $cRow && !empty($cRow['company_id']) && (int)$cRow['company_id'] === $companyId;
    }
}
