<?php
/**
 * NexHire — Interview Call Room Controller
 */
class InterviewController extends Controller {
    
    public function __construct() {
        // Determine which panel token to validate (new GET param takes priority over session)
        $panelToken = trim($_GET['panel_token'] ?? '');
        $sessionToken = Session::get('guest_panel_token', '');
        $tokenToValidate = '';
        $isNewToken = false;

        if (!Session::has('user_id') && !empty($panelToken)) {
            $tokenToValidate = $panelToken;
            $isNewToken = true;
        } elseif (!empty($sessionToken)) {
            $tokenToValidate = $sessionToken;
        }

        // Single DB lookup for panel token validation (eliminates duplicate query)
        if (!empty($tokenToValidate)) {
            $panelResult = $this->lookupPanelToken($tokenToValidate);

            if ($panelResult === null && !$isNewToken) {
                // Existing session token is invalid — clear session
                $this->clearGuestPanelistSession();
            } elseif ($panelResult !== null) {
                $panelist = $panelResult;
                if (in_array($panelist['interview_status'] ?? '', ['completed', 'cancelled'], true)) {
                    $this->clearGuestPanelistSession();
                    if ($this->isAjax()) {
                        $this->json(['success' => false, 'message' => 'This interview has already concluded or has been cancelled.'], 403);
                        return;
                    }
                    $this->flash('error', 'This interview has already concluded or has been cancelled.');
                    $this->redirect(url('/login'));
                    return;
                }

                // Set/refresh guest panelist session scope
                if ($isNewToken) {
                    Session::set('guest_panel_token', $tokenToValidate);
                    Session::set('guest_panelist_id', (int)$panelResult['id']);
                    Session::set('guest_panelist_name', $panelResult['name']);
                    Session::set('guest_panelist_email', $panelResult['email']);
                    Session::set('guest_panelist_role', $panelResult['role_title']);
                    Session::set('is_guest_panelist', true);
                    return;
                }
            }
        }

        // Require user to be logged in or holding a valid guest panelist session
        if (!Session::has('user_id') && !Session::has('guest_panel_token')) {
            $reqUri = $_SERVER['REQUEST_URI'] ?? '';
            if ($this->isAjax() || strpos($reqUri, '/invite-panelist') !== false || strpos($reqUri, '/heartbeat') !== false || strpos($reqUri, '/notes') !== false || strpos($reqUri, '/ice-servers') !== false) {
                $this->json(['success' => false, 'message' => 'Please log in to join the interview.'], 401);
                return;
            }
            $this->flash('error', 'Please log in or provide a valid panel token to join the interview.');
            $this->redirect(url('/login'));
        }
    }

    /**
     * Lookup panelist by invite token — single shared DB query (uses idx_ip_invite_token index)
     * Delegated to InterviewService: SELECT p.* ... WHERE p.invite_token = ?
     */
    private function lookupPanelToken(string $token): ?array {
        return (new InterviewService())->lookupPanelToken($token);
    }

    /**
     * Clear all guest panelist session keys
     */
    private function clearGuestPanelistSession(): void {
        Session::remove('guest_panel_token');
        Session::delete('guest_panel_token');
        Session::remove('guest_panelist_id');
        Session::delete('guest_panelist_id');
        Session::remove('guest_panelist_name');
        Session::delete('guest_panelist_name');
        Session::remove('guest_panelist_email');
        Session::delete('guest_panelist_email');
        Session::remove('guest_panelist_role');
        Session::delete('guest_panelist_role');
        Session::remove('is_guest_panelist');
        Session::delete('is_guest_panelist');
    }
    
    /**
     * Resolve room details and verify seeker/recruiter/team/panelist authorization cleanly.
     */
    private function resolveRoomAccess(string $token, bool $markPanelJoined = false): array {
        $userId = Session::userId();
        $userRole = Session::userRole() ?: Session::get('user_role') ?: Session::get('role');
        $panelToken = trim((string)($_GET['panel_token'] ?? (Session::get('guest_panel_token') ?: '')));
        $currUser = ($userId && $userId > 0) ? $this->currentUser() : null;

        $ctx = (new InterviewService())->resolveRoomAccess(
            $token,
            $userId ? (int)$userId : null,
            $userRole ? (string)$userRole : null,
            $panelToken,
            $currUser,
            $markPanelJoined
        );

        if (!empty($ctx['inferredRole'])) {
            Session::set('user_role', $ctx['inferredRole']);
            Session::set('role', $ctx['inferredRole']);
        }
        return $ctx;
    }

    /**
     * Serve dynamic STUN & time-limited TURN ICE servers for an authorized interview participant.
     */
    public function iceServers(string $token): void {
        if (!preg_match('/^[a-f0-9]{16,64}$/i', $token)) {
            $this->json(['success' => false, 'message' => 'Invalid room token format.'], 400);
            return;
        }
        $ctx = $this->resolveRoomAccess($token, false);
        if (($ctx['status'] ?? 403) === 404) {
            $this->json(['success' => false, 'message' => 'Interview room not found.'], 404);
            return;
        }
        if ($ctx['status'] === 410) {
            $this->json(['success' => false, 'message' => 'Interview room has ended or expired.'], 410);
            return;
        }
        if ($ctx['status'] !== 200) {
            $this->json(['success' => false, 'message' => 'Unauthorized access to ICE configuration.'], 403);
            return;
        }
        $ivStatus = strtolower((string)($ctx['interview']['status'] ?? ''));
        if (in_array($ivStatus, ['completed', 'cancelled', 'no_show'], true)) {
            $this->json(['success' => false, 'message' => 'Interview room is no longer active.'], 410);
            return;
        }
        header('Cache-Control: no-store, private');
        $servers = InterviewService::getIceServers((int)($ctx['userId'] ?? 0));
        $this->json([
            'success'        => true,
            'iceServers'     => $servers,
            'turnConfigured' => InterviewService::isTurnConfigured(),
        ]);
    }

    /**
     * Display the In-app Video/Voice Call Room
     */
    public function room(string $token): void {
        if (getSetting('video_interview_enabled', '1') === '0') {
            $this->flash('warning', 'Video interview rooms are currently disabled by administrator.');
            $this->redirect(url('/dashboard'));
            return;
        }

        $ctx = $this->resolveRoomAccess($token, true);
        if (($ctx['status'] ?? 404) === 404) {
            $this->render404('Room Not Found');
            return;
        }
        if ($ctx['status'] === 410) {
            $interview = $ctx['interview'] ?? [];
            $isSeeker = !empty($ctx['isSeeker']);
            $reasonLabel = (($ctx['reason'] ?? '') === 'expired') ? 'Expired' : ucfirst((string)($interview['status'] ?? 'Ended'));
            http_response_code(410);
            $this->view('interview.ended', [
                'pageTitle'    => 'Interview ' . $reasonLabel,
                'interview'    => $interview,
                'isSeeker'     => $isSeeker,
                'endedReason'  => $ctx['reason'] ?? 'ended',
                'extraCss'     => ['interview-ended.css'],
            ], 'main');
            return;
        }
        if ($ctx['status'] !== 200) {
            if (Session::has('user_id')) {
                $this->render403('You are not authorized to join this interview room.');
                return;
            }
            $this->flash('error', 'You are not authorized to join this interview room.');
            $this->redirect(url('/login'));
            return;
        }

        $interview          = $ctx['interview'];
        $userId             = $ctx['userId'];
        $userRole           = $ctx['userRole'];
        $currUser           = $ctx['currUser'];
        $isSeeker           = $ctx['isSeeker'];
        $isLeadRecruiter    = $ctx['isLeadRecruiter'];
        $isInvitedPanelist  = $ctx['isInvitedPanelist'];
        $panelistRecord     = $ctx['panelistRecord'];
        $isAdmin            = $ctx['isAdmin'];
        $isRecruiterOrPanel = $ctx['isRecruiterOrPanel'];

        if ($isInvitedPanelist) {
            $currentUserName = $panelistRecord['name'] ?? ($currUser['full_name'] ?? Session::get('user_name', 'Panelist'));
            $currentUserRole = $panelistRecord['role_title'] ?? 'Panel Interviewer';
        } elseif ($isSeeker) {
            $currentUserName = $currUser['full_name'] ?? $interview['seeker_name'];
            $currentUserRole = 'Candidate';
        } elseif ($isLeadRecruiter) {
            $currentUserName = $currUser['full_name'] ?? $interview['recruiter_name'];
            $currentUserRole = 'Lead Recruiter';
        } elseif ($isAdmin) {
            $currentUserName = $currUser['full_name'] ?? 'Administrator';
            $currentUserRole = 'Admin Observer';
        } else {
            $currentUserName = $currUser['full_name'] ?? $interview['recruiter_name'];
            $currentUserRole = 'Panel Interviewer';
        }
        
        // If interview has ended or been completed, show the Google Meet style "Interview Ended" screen
        if (in_array($interview['status'], ['completed', 'cancelled', 'no_show'], true)) {
            $this->view('interview.ended', [
                'pageTitle' => 'Interview Concluded: ' . $interview['job_title'],
                'interview' => $interview,
                'isRecruiter' => $isRecruiterOrPanel,
                'isSeeker' => $isSeeker,
                'isRecruiterView' => $isRecruiterOrPanel,
                'isSeekerView' => $isSeeker,
                'currentUserName' => $currentUserName,
                'currentUserRole' => $currentUserRole,
                'userRole' => $userRole
            ], 'dashboard');
            return;
        }
        
        $ivService = new InterviewService();
        $profile = null;
        $candidateUser = null;
        $skills = [];
        $education = [];
        
        if ($isRecruiterOrPanel) {
            $candSnap = $ivService->getRoomCandidateSnapshot((int)$interview['jobseeker_id']);
            $candidateUser = $candSnap['candidateUser'];
            $profile = $candSnap['profile'];
            $skills = $candSnap['skills'];
            $education = $candSnap['education'];
        }
        
        // Persistent real-time meeting timer: record start timestamp when first participant enters
        $interview['started_at'] = $ivService->ensureStartedAtTimestamp(
            (int)$interview['id'],
            $interview['started_at'] ?? null
        );
        $startedAtTs = !empty($interview['started_at']) ? strtotime($interview['started_at']) : time();
        $elapsedSeconds = max(0, time() - $startedAtTs);
        
        $this->view('interview.room', [
            'pageTitle' => 'Interview Conference: ' . $interview['job_title'],
            'interview' => $interview,
            'isRecruiter' => $isRecruiterOrPanel,
            'isSeeker' => $isSeeker,
            'currentUserId' => $userId,
            'currentUserName' => $currentUserName,
            'currentUserRole' => $currentUserRole,
            'profile' => $profile,
            'candidateUser' => $candidateUser,
            'skills' => $skills,
            'education' => $education,
            'startedAtTs' => $startedAtTs,
            'elapsedSeconds' => $elapsedSeconds,
            'iceServers' => InterviewService::getIceServers((int)$userId),
            'disableLocationJs' => true,
            'disableDashboardJs' => true,
            'disableModernSelect' => true,
            'disableLazyloadJs' => true,
            'disableWidgets' => true,
        ], 'dashboard');
    }
    
    /**
     * Save recruiter feedback and change interview status
     */
    public function saveFeedback(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        
        $interviewId = (int) $id;
        $allowedInterviewStatuses = ['completed', 'no_show', 'cancelled'];
        $status = (string)$this->input('status');
        if (!in_array($status, $allowedInterviewStatuses, true)) {
            $this->flash('error', 'Invalid interview status.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }
        $feedback = (string)($this->input('feedback') ?? '');
        $appStatusChange = $this->input('app_status_update');

        $res = (new InterviewService())->saveRecruiterOutcome(
            $interviewId,
            (int)Session::userId(),
            $status,
            $feedback,
            is_string($appStatusChange) ? $appStatusChange : null
        );
        if (!$res['found']) {
            $this->flash('error', 'Interview schedule not found.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }
        
        $this->flash('success', 'Interview feedback logged successfully!');
        if (!empty($res['jobId'])) {
            $this->redirect(url('/recruiter/applicants/' . $res['jobId']));
        } else {
            $this->redirect(url('/recruiter/dashboard'));
        }
    }

    /**
     * Real-time Room Presence Heartbeat for Multi-User Conference Mesh
     * Updates caller presence and returns all active participants in the room
     */
    public function heartbeat(string $token): void {
        if (!$this->validateCsrf()) return;

        if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $token)) {
            $this->json(['success' => false, 'message' => 'Invalid room token format.'], 400);
            return;
        }

        if (!RateLimiter::check('room_hb_' . $token . '_' . RateLimiter::getClientIp(), 60, 60)) {
            $this->json(['success' => false, 'message' => 'Too many heartbeat requests.'], 429);
            return;
        }

        $userId = Session::userId();
        $userRole = Session::get('user_role');
        $panelToken = trim((string)($this->input('panel_token') ?? (Session::get('guest_panel_token') ?: '')));

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        
        $peerId = trim((string)$this->input('peer_id', ''));
        $name = trim((string)($this->input('participant_name') ?? $this->input('name') ?? 'Participant'));
        $role = trim((string)($this->input('participant_role') ?? $this->input('role') ?? 'Attendee'));
        $cam = (int) $this->input('is_camera_on', 0);
        $mic = (int) $this->input('is_mic_on', 1);
        $screen = (int) $this->input('is_sharing_screen', 0);

        $res = (new InterviewService())->processRoomHeartbeat(
            $token,
            $panelToken,
            $userId ? (int)$userId : null,
            $userRole ? (string)$userRole : null,
            $peerId,
            $name,
            $role,
            $cam,
            $mic,
            $screen
        );
        if ((int)$res['status'] !== 200) {
            $this->json(['success' => false, 'message' => $res['message'] ?? 'Request failed.'], (int)$res['status']);
            return;
        }

        $this->json([
            'success'      => true,
            'participants' => $res['participants'] ?? [],
            'count'        => (int)($res['count'] ?? 0)
        ]);
    }

    /**
     * Cleanly remove participant on room leave
     */
    public function leave(string $token): void {
        if (!$this->validateCsrf()) return;
        if (!preg_match('/^[a-f0-9]{16,64}$/i', $token)) {
            $this->json(['success' => false, 'message' => 'Invalid room token format.'], 400);
            return;
        }
        $ctx = $this->resolveRoomAccess($token, false);
        if (($ctx['status'] ?? 403) !== 200) {
            $code = ($ctx['status'] ?? 403) === 404 ? 404 : (($ctx['status'] ?? 403) === 410 ? 410 : 403);
            $this->json(['success' => false, 'message' => 'Unauthorized to modify this interview room.'], $code);
            return;
        }
        $peerId = trim((string)$this->input('peer_id', ''));
        $isHost = !empty($ctx['isLeadRecruiter']) || !empty($ctx['isCompanyRecruiter']) || !empty($ctx['isAdmin']);
        if ($peerId !== '') {
            $allowed = $isHost;
            if (!$allowed) {
                $uid = (int)($ctx['userId'] ?? 0);
                $db = getDB();
                $pChk = $db->prepare("SELECT user_id FROM interview_room_participants WHERE room_token = ? AND peer_id = ? LIMIT 1");
                $pChk->execute([$token, $peerId]);
                $pOwner = $pChk->fetchColumn();
                $allowed = ($pOwner !== false && $uid > 0 && (int)$pOwner === $uid) || ($pOwner !== false && $uid === 0 && !empty($ctx['isInvitedPanelist']));
            }
            if (!$allowed) {
                $this->json(['success' => false, 'message' => 'Only hosts can remove other participants.'], 403);
                return;
            }
            (new InterviewService())->removeRoomParticipant($token, $peerId);
        }
        if (Session::has('is_guest_panelist') || Session::has('guest_panel_token')) {
            $this->clearGuestPanelistSession();
        }
        $this->json(['success' => true, 'message' => 'Left interview room successfully.']);
    }

    /**
     * Save recruiter evaluation scratchpad notes during interview
     */
    public function saveNotes(string $token): void {
        if (!$this->validateCsrf()) return;
        $userId = Session::userId();
        $userRole = Session::get('user_role');
        $guestPanelToken = Session::has('guest_panel_token') ? (string)Session::get('guest_panel_token', '') : '';
        $notes = trim((string)$this->input('notes', ''));

        $res = (new InterviewService())->saveEvaluationNotes(
            $token,
            $userId ? (int)$userId : null,
            $userRole ? (string)$userRole : null,
            $guestPanelToken,
            $notes
        );
        $this->json(['success' => ((int)$res['status'] === 200), 'message' => $res['message']], (int)$res['status']);
    }

    /**
     * Host invites co-interviewer / panelist (HR, Technical Lead, etc.)
     */
    public function invitePanelist(string $token): void {
        if (!$this->validateCsrf()) return;
        $userId = Session::userId();
        $userRole = Session::get('user_role');

        $panelEmail = filter_var(trim((string)$this->input('email', '')), FILTER_VALIDATE_EMAIL);
        $panelName = trim((string)$this->input('name', ''));
        $panelRole = trim((string)$this->input('role', 'HR Interviewer'));

        if (!$panelEmail) {
            $this->json(['success' => false, 'message' => 'A valid email address is required.'], 422);
            return;
        }
        if ($panelName === '') {
            $panelName = explode('@', $panelEmail)[0];
        }

        $allowedRoles = ['HR Manager', 'HR Interviewer', 'Technical Lead', 'Technical Interviewer', 'Hiring Manager', 'Co-Interviewer', 'Panel Interviewer'];
        if (!in_array($panelRole, $allowedRoles, true)) {
            $panelRole = 'Panel Interviewer';
        }

        $res = (new InterviewService())->createPanelistRoomInvite(
            $token,
            $userId ? (int)$userId : null,
            $userRole ? (string)$userRole : null,
            $panelEmail,
            $panelName,
            $panelRole
        );
        if ((int)$res['status'] !== 200) {
            $this->json(['success' => false, 'message' => $res['message'] ?? 'Failed to invite panelist.'], (int)$res['status']);
            return;
        }

        $interview = (array)$res['interview'];
        $inviteToken = (string)$res['inviteToken'];
        $panelJoinLink = url('/interview/room/' . $token . '?panel_token=' . $inviteToken);

        // Send Email Invitation with .ics Calendar Invite attached
        $hostName = Session::get('user_name') ?: $interview['recruiter_name'];
        $compName = $interview['company_name'] ?? (function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME);

        if (class_exists('CalendarInviteService') || file_exists(APP_PATH . '/Services/CalendarInviteService.php')) {
            require_once APP_PATH . '/Services/CalendarInviteService.php';
        }
        $calData = [
            'id'               => (int)$interview['id'],
            'interview_date'   => $interview['interview_date'],
            'interview_time'   => $interview['interview_time'],
            'duration_minutes' => (int)($interview['duration_minutes'] ?? 45),
            'type'             => $interview['type'],
            'location'         => $interview['location'] ?? '',
            'meeting_link'     => $panelJoinLink,
            'room_token'       => $token,
            'notes'            => "Interviewing {$interview['seeker_name']} for {$interview['job_title']}. Panel link: {$panelJoinLink}",
            'job_title'        => $interview['job_title'],
            'company_name'     => $compName,
            'candidate_name'   => $interview['seeker_name'],
            'seeker_name'      => $interview['seeker_name'],
            'recruiter_name'   => $panelName,
            'recruiter_email'  => $panelEmail,
        ];
        $gcalUrl = class_exists('CalendarInviteService') ? CalendarInviteService::buildGoogleCalendarUrl($calData) : '';
        $icsAttachments = [];
        $brandPrefix = function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal';
        if (class_exists('CalendarInviteService') && CalendarInviteService::isIcsAttachmentEnabled()) {
            $icsAttachments[] = [
                'filename' => "{$brandPrefix}-interview-{$interview['id']}-panel.ics",
                'content'  => CalendarInviteService::buildIcsContent($calData, 'REQUEST'),
                'mime'     => 'text/calendar; charset=UTF-8; method=REQUEST',
            ];
        }

        Mailer::sendTemplate('interview_panel_invitation', $panelEmail, $panelName, [
            'name'                => $panelName,
            'panelist_name'       => $panelName,
            'role_title'          => $panelRole,
            'host_name'           => $hostName,
            'candidate_name'      => $interview['seeker_name'],
            'job_title'           => $interview['job_title'],
            'company'             => $compName,
            'company_name'        => $compName,
            'date'                => date('d M Y (l)', strtotime($interview['interview_date'])),
            'time'                => date('h:i A', strtotime($interview['interview_time'])),
            'panel_join_url'      => $panelJoinLink,
            'panel_join_link'     => $panelJoinLink,
            'google_calendar_url' => $gcalUrl,
        ], 1, $icsAttachments);

        $this->json([
            'success' => true,
            'message' => "Invitation successfully sent to {$panelName} ({$panelEmail}) as {$panelRole}!",
            'panel_join_link' => $panelJoinLink,
            'panelist' => [
                'name' => $panelName,
                'email' => $panelEmail,
                'role' => $panelRole
            ]
        ]);
    }

    /**
     * Serve downloadable RFC 5545 .ics calendar file for Candidate, Recruiter, or Invited Panelist
     */
    public function downloadCalendar(string $token): void {
        $tokenOrId = $token;
        if (class_exists('CalendarInviteService') || file_exists(APP_PATH . '/Services/CalendarInviteService.php')) {
            require_once APP_PATH . '/Services/CalendarInviteService.php';
        }
        if (class_exists('CalendarInviteService') && !CalendarInviteService::isEnabled()) {
            $this->flash('info', 'Calendar invites are currently disabled by administrator.');
            $this->back();
            return;
        }

        $userId = Session::userId();
        $userRole = Session::userRole();
        $panelToken = trim((string)($_GET['panel_token'] ?? Session::get('guest_panel_token', '')));
        if (!$userId && $panelToken === '') {
            $this->requireAuth();
            return;
        }

        $res = (new InterviewService())->getAuthorizedCalendarInterview(
            $tokenOrId,
            $userId ? (int)$userId : null,
            $userRole ? (string)$userRole : null,
            $panelToken
        );
        if ((int)$res['status'] === 404) {
            http_response_code(404);
            exit('Interview not found.');
        }
        if ((int)$res['status'] === 403) {
            http_response_code(403);
            exit('Unauthorized access to calendar invite.');
        }

        $interview = (array)$res['interview'];

        $icsMethod = (strtolower((string)($interview['status'] ?? '')) === 'cancelled') ? 'CANCEL' : 'REQUEST';
        $ics = CalendarInviteService::buildIcsContent($interview, $icsMethod);
        $brandPrefix = function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal';
        $filename = $brandPrefix . '-interview-' . (int)$interview['id'] . '.ics';

        if (!headers_sent()) {
            header('Content-Type: text/calendar; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Content-Type-Options: nosniff');
        }
        echo $ics;
        exit;
    }

    /**
     * Host permanently ends the meeting for everyone
     */
    public function endMeeting(string $token): void {
        if (!$this->validateCsrf()) return;
        $userId = Session::userId();
        $userRole = Session::get('user_role');
        $feedback = trim((string)$this->input('feedback', ''));
        $appStatus = (string)$this->input('app_status_update', 'under_review');
        if (!in_array($appStatus, ['under_review', 'selected', 'rejected'], true)) {
            $appStatus = 'under_review';
        }

        $res = (new InterviewService())->concludeMeeting(
            $token,
            $userId ? (int)$userId : null,
            $userRole ? (string)$userRole : null,
            $feedback,
            $appStatus
        );
        if ((int)$res['status'] !== 200) {
            $this->json(['success' => false, 'message' => $res['message']], (int)$res['status']);
            return;
        }
        
        $this->json([
            'success'  => true,
            'message'  => $res['message'],
            'redirect' => url('/interview/room/' . $token)
        ]);
    }

    /**
     * Submit detailed multi-role feedback
     */
    public function submitDetailedFeedback(string $id): void {
        if (!$this->validateCsrf()) return;
        $interviewId = (int)$id;
        $userId = Session::userId();
        $userRole = Session::get('user_role') ?: 'guest';
        $userName = Session::get('user_name') ?: 'Participant';
        $panelToken = trim($this->input('panel_token') ?? (Session::get('guest_panel_token') ?: ''));

        // Determine author role
        $role = $this->input('author_role');
        if (empty($role)) {
            if (Session::has('guest_panel_token') || !empty($panelToken)) {
                $role = 'panelist';
            } elseif ($userRole === ROLE_JOBSEEKER) {
                $role = 'candidate';
            } else {
                $role = 'recruiter';
            }
        }

        $authorContext = [
            'author_role' => $role,
            'author_id'   => $userId,
            'author_name' => $userName,
            'panel_token' => $panelToken
        ];

        $data = [
            'technical_score'        => $this->input('technical_score'),
            'communication_score'    => $this->input('communication_score'),
            'problem_solving_score'  => $this->input('problem_solving_score'),
            'overall_score'          => $this->input('overall_score', 3),
            'overall_recommendation' => $this->input('overall_recommendation', 'neutral'),
            'notes'                  => $this->input('notes', '')
        ];

        $res = (new InterviewService())->saveDetailedFeedback($interviewId, $data, $authorContext);

        if (!$res['success']) {
            $statusCode = $res['code'] ?? 400;
            if ($this->isAjax()) {
                $this->json(['success' => false, 'message' => $res['error']], $statusCode);
                return;
            }
            $this->flash('error', $res['error']);
            $this->back();
            return;
        }

        if ($this->isAjax()) {
            $this->json([
                'success'     => true,
                'message'     => $res['message'],
                'feedback_id' => $res['feedback_id'],
                'action'      => $res['action']
            ]);
            return;
        }

        $this->flash('success', $res['message']);
        $this->back();
    }

    /**
     * View feedback with candidate confidentiality redaction
     */
    public function viewFeedback(string $id): void {
        $interviewId = (int)$id;
        $userId = Session::userId() ?: 0;
        $userRole = Session::get('user_role') ?: 'guest';
        $panelToken = trim($_GET['panel_token'] ?? (Session::get('guest_panel_token') ?: ''));

        $res = (new InterviewService())->getInterviewFeedback($interviewId, $userId, $userRole, $panelToken);

        if (!$res['success']) {
            $this->json(['success' => false, 'message' => $res['error']], $res['code'] ?? 400);
            return;
        }

        $this->json($res);
    }

    /**
     * Delete feedback action
     */
    public function deleteFeedbackAction(string $id): void {
        if (!$this->validateCsrf()) return;
        $feedbackId = (int)$id;
        $userId = Session::userId() ?: 0;
        $userRole = Session::get('user_role') ?: 'guest';
        $panelToken = trim($this->input('panel_token') ?? (Session::get('guest_panel_token') ?: ''));

        $res = (new InterviewService())->deleteFeedback($feedbackId, $userId, $userRole, $panelToken);

        if (!$res['success']) {
            $statusCode = $res['code'] ?? 400;
            if ($this->isAjax()) {
                $this->json(['success' => false, 'message' => $res['error']], $statusCode);
                return;
            }
            $this->flash('error', $res['error']);
            $this->back();
            return;
        }

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => $res['message']]);
            return;
        }

        $this->flash('success', $res['message']);
        $this->back();
    }

    /**
     * Reschedule an active interview session (Recruiter / Admin)
     */
    public function reschedule(string $id): void {
        $this->requireRole(ROLE_RECRUITER, ROLE_ADMIN);
        if (!$this->validateCsrf()) return;

        $interviewId = (int)$id;
        $newDate = trim((string)$this->input('interview_date', ''));
        $newTime = trim((string)$this->input('interview_time', ''));
        $duration = $this->input('duration_minutes');
        $durationVal = ($duration !== null && $duration !== '') ? (int)$duration : null;
        $reason = trim((string)$this->input('reason', ''));
        $isAdmin = Session::isRole(ROLE_ADMIN);

        $res = (new InterviewService())->reschedule(
            $interviewId,
            (int)Session::userId(),
            $newDate,
            $newTime,
            $durationVal,
            $reason,
            $isAdmin
        );

        if ($this->isAjax()) {
            $this->json($res, !empty($res['success']) ? 200 : ($res['code'] ?? 400));
            return;
        }
        $this->flash(!empty($res['success']) ? 'success' : 'error', (string)($res['message'] ?? $res['error'] ?? 'Reschedule update processed.'));
        $this->back();
    }

    public function cancel(string $id): void {
        $this->requireRole(ROLE_RECRUITER, ROLE_ADMIN);
        if (!$this->validateCsrf()) return;

        $interviewId = (int)$id;
        $reason = trim((string)$this->input('reason', ''));
        $isAdmin = Session::isRole(ROLE_ADMIN);

        $res = (new InterviewService())->cancel(
            $interviewId,
            (int)Session::userId(),
            $reason,
            $isAdmin
        );

        if ($this->isAjax()) {
            $this->json($res, !empty($res['success']) ? 200 : ($res['code'] ?? 400));
            return;
        }
        $this->flash(!empty($res['success']) ? 'success' : 'error', (string)($res['message'] ?? $res['error'] ?? 'Interview cancellation processed.'));
        $this->back();
    }
}
