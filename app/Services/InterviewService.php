<?php
/**
 * NexHire - Interview Service
 * Domain service managing WebRTC room tokens, panelist invitations,
 * scheduling, feedback logs, and active session status.
 */
require_once __DIR__ . '/Interview/InterviewRoomTrait.php';

class InterviewService {
    use InterviewRoomTrait;

    protected PDO $db;

    public function __construct() {
        $this->db = getDB();
    }

    private static function hasColumn(PDO $db, string $table, string $column): bool {
        static $cache = [];
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        try {
            $stmt = $db->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
            $stmt->execute([$table, $column]);
            return $cache[$key] = (bool)$stmt->fetchColumn();
        } catch (\Throwable $e) {
            return $cache[$key] = false;
        }
    }

    /**
     * Generate secure room token
     */
    public function generateRoomToken(int $interviewId, int $userId): string {
        return bin2hex(random_bytes(24));
    }

    /**
     * Build dynamic STUN & TURN ICE server configuration for WebRTC PeerJS calls.
     * Supports static TURN credentials as well as Coturn RFC time-limited HMAC-SHA1 secrets.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getIceServers(int $userId = 0): array {
        $servers = [];

        $rawStun = function_exists('getSetting') ? getSetting('stun_urls', '') : '';
        if ($rawStun === '' && function_exists('env')) {
            $rawStun = (string)env('STUN_URLS', '');
        }
        $stunCandidates = array_filter(array_map('trim', preg_split('/[\r\n,]+/', $rawStun) ?: []));
        if (empty($stunCandidates)) {
            $stunCandidates = [
                'stun:stun.l.google.com:19302',
                'stun:stun1.l.google.com:19302',
                'stun:global.stun.twilio.com:3478',
            ];
        }
        foreach ($stunCandidates as $stunUrl) {
            if (preg_match('#^stuns?:[a-z0-9.\-:?=&]+$#i', $stunUrl)) {
                $servers[] = ['urls' => $stunUrl];
            }
        }

        $turnEnabledRaw = function_exists('getSetting') ? getSetting('webrtc_turn_enabled', '1') : '1';
        if ($turnEnabledRaw === '1' || strtolower($turnEnabledRaw) === 'true') {
            $rawTurn = function_exists('getSetting') ? getSetting('turn_urls', '') : '';
            if ($rawTurn === '' && function_exists('env')) {
                $rawTurn = (string)env('TURN_URLS', '');
            }
            $turnUrls = [];
            foreach (preg_split('/[\r\n,]+/', $rawTurn) ?: [] as $candidate) {
                $u = trim($candidate);
                if ($u !== '' && preg_match('#^turns?:[^\s"\']+$#i', $u)) {
                    $turnUrls[] = $u;
                }
            }

            if (!empty($turnUrls)) {
                $staticSecret = function_exists('getSetting') ? getSetting('turn_static_secret', '') : '';
                if ($staticSecret === '' && function_exists('env')) {
                    $staticSecret = (string)env('TURN_STATIC_SECRET', '');
                }

                $entry = [
                    'urls' => count($turnUrls) === 1 ? $turnUrls[0] : $turnUrls,
                ];

                if ($staticSecret !== '') {
                    $ttlRaw = function_exists('getSetting') ? getSetting('turn_ttl', '3600') : '3600';
                    $ttl = max(300, min(86400, (int)($ttlRaw ?: 3600)));
                    $expiry = time() + $ttl;
                    $actorId = $userId > 0 ? $userId : random_int(10000, 99999);
                    $ephemeralUser = $expiry . ':' . $actorId;
                    $entry['username'] = $ephemeralUser;
                    $entry['credential'] = base64_encode(hash_hmac('sha1', $ephemeralUser, $staticSecret, true));
                } else {
                    $turnUser = function_exists('getSetting') ? getSetting('turn_username', '') : '';
                    if ($turnUser === '' && function_exists('env')) {
                        $turnUser = (string)env('TURN_USERNAME', '');
                    }
                    $turnCred = function_exists('getSetting') ? getSetting('turn_credential', '') : '';
                    if ($turnCred === '' && function_exists('env')) {
                        $turnCred = (string)env('TURN_CREDENTIAL', '');
                    }
                    if ($turnUser !== '') {
                        $entry['username'] = $turnUser;
                    }
                    if ($turnCred !== '') {
                        $entry['credential'] = $turnCred;
                    }
                }
                $servers[] = $entry;
            }
        }

        if (empty($servers)) {
            $servers[] = ['urls' => 'stun:stun.l.google.com:19302'];
        }

        return $servers;
    }

    /**
     * Check whether an external WebRTC TURN relay server is configured and enabled.
     */
    public static function isTurnConfigured(): bool {
        foreach (self::getIceServers(0) as $srv) {
            $urls = $srv['urls'] ?? [];
            $list = is_array($urls) ? $urls : [$urls];
            foreach ($list as $u) {
                if (is_string($u) && str_starts_with(strtolower($u), 'turn')) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Look up panelist by invite token (uses idx_ip_invite_token index)
     */
    public function lookupPanelToken(string $token): ?array {
        $cleanToken = trim($token);
        if (empty($cleanToken)) {
            return null;
        }

        try {
            $stmt = $this->db->prepare("
                SELECT p.*, i.room_token, i.status as interview_status 
                FROM interview_panelists p 
                JOIN interview_schedules i ON p.interview_id = i.id 
                WHERE p.invite_token = :tok LIMIT 1
            ");
            $stmt->execute(['tok' => $cleanToken]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            return $res ?: null;
        } catch (\Throwable $e) {
            error_log("InterviewService::lookupPanelToken error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Schedule an interview session for an application
     */
    public function schedule(int $appId, int $recruiterId, string $date, string $time, string $type, string $location = '', string $meetingLink = '', string $notes = '', ?int $durationMinutes = null): array {
        if (empty($date) || empty($time)) {
            return ['success' => false, 'error' => 'Please specify both interview date and time.'];
        }

        $cleanDate = trim($date);
        $cleanTime = trim($time);

        // Strict date format check (YYYY-MM-DD)
        $dateParts = explode('-', $cleanDate);
        if (count($dateParts) !== 3 || !checkdate((int)$dateParts[1], (int)$dateParts[2], (int)$dateParts[0])) {
            return ['success' => false, 'error' => 'Invalid interview date format. Please use YYYY-MM-DD.'];
        }

        $dtString = "{$cleanDate} {$cleanTime}";
        $timestamp = strtotime($dtString);
        if ($timestamp === false) {
            return ['success' => false, 'error' => 'Invalid interview date or time format.'];
        }

        // Strict past-date check (with 60-second grace window for network lag)
        if ($timestamp < time() - 60) {
            return ['success' => false, 'error' => 'Interview date and time cannot be in the past.'];
        }

        // Validate application exists
        $app = (new Application())->findById($appId);
        if (!$app) {
            return ['success' => false, 'error' => 'Application not found.'];
        }

        // Application status & eligibility gating
        $appStatus = strtolower($app['status'] ?? '');
        if ($appStatus === 'rejected') {
            return ['success' => false, 'error' => 'Cannot schedule interview for a rejected candidate.'];
        }
        if ($appStatus === 'withdrawn') {
            return ['success' => false, 'error' => 'Cannot schedule interview for a withdrawn application.'];
        }
        if (in_array($appStatus, ['hired', 'joined'], true)) {
            return ['success' => false, 'error' => 'Candidate has already been hired for this position.'];
        }

        // Recruiter authorization & job ownership check
        $job = (new Job())->findById((int)$app['job_id']);
        if (!$job) {
            return ['success' => false, 'error' => 'Associated job posting not found.'];
        }
        $isJobOwner = ((int)$job['recruiter_id'] === $recruiterId);
        $isCompanyRecruiter = false;
        if (!$isJobOwner && !empty($job['company_id'])) {
            $recComp = $this->db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
            $recComp->execute([$recruiterId]);
            $cRow = $recComp->fetch();
            if ($cRow && !empty($cRow['company_id']) && (int)$cRow['company_id'] === (int)$job['company_id']) {
                $isCompanyRecruiter = true;
            }
        }
        $isAdmin = (class_exists('Session') && Session::get('user_role') === ROLE_ADMIN);
        if (!$isJobOwner && !$isCompanyRecruiter && !$isAdmin) {
            return ['success' => false, 'error' => 'Unauthorized: You do not have permission to schedule interviews for this application.'];
        }

        // Prevent duplicate active schedule for this application
        $existingActive = $this->db->prepare("
            SELECT id, interview_date, interview_time 
            FROM interview_schedules 
            WHERE application_id = :aid AND status IN ('scheduled', 'rescheduled') 
            LIMIT 1
        ");
        $existingActive->execute(['aid' => $appId]);
        if ($existingActive->fetch()) {
            return ['success' => false, 'error' => 'An active interview is already scheduled for this candidate.'];
        }

        $seekerId = (int)$app['jobseeker_id'];
        $normalizedDt = date('Y-m-d H:i:s', $timestamp);

        if ($type === 'in_person') {
            $type = 'offline';
        }
        $validTypes = ['in_app', 'online', 'phone', 'offline'];
        if (!in_array($type, $validTypes, true)) {
            $type = 'in_app';
        }

        $roomToken = null;
        if ($type === 'in_app') {
            $roomToken = $this->generateRoomToken($appId, $recruiterId);
            $meetingLink = url('/interview/room/' . $roomToken);
        } elseif ($type === 'online') {
            // A14-BUG-01 + BUG-A13-04: Require valid http(s) meeting link for online interviews
            $meetingLink = trim((string)$meetingLink);
            if ($meetingLink === '' || !preg_match('#^https?://#i', $meetingLink) || !filter_var($meetingLink, FILTER_VALIDATE_URL)) {
                return ['success' => false, 'error' => 'Please provide a valid http:// or https:// meeting link for online interviews.'];
            }
        } elseif ($type === 'offline') {
            $location = trim((string)$location);
            if ($location === '') {
                return ['success' => false, 'error' => 'Please provide an interview location for offline interviews.'];
            }
        }

        $startedTx = false;
        try {
            if (!$this->db->inTransaction()) {
                $this->db->beginTransaction();
                $startedTx = true;
            }

            // Lock application row to serialize concurrent requests and verify eligibility
            $lockStmt = $this->db->prepare("SELECT id, status FROM job_applications WHERE id = :aid FOR UPDATE");
            $lockStmt->execute(['aid' => $appId]);
            $lockedApp = $lockStmt->fetch();
            if (!$lockedApp || in_array(strtolower($lockedApp['status']), ['rejected', 'withdrawn', 'hired', 'joined'], true)) {
                if ($startedTx && nhInTransaction($this->db)) {
                    $this->db->rollBack();
                }
                return ['success' => false, 'error' => 'Application is not in an eligible state for scheduling.'];
            }

            // Secondary duplicate check inside serialized transaction
            $dupCheck = $this->db->prepare("
                SELECT id FROM interview_schedules 
                WHERE application_id = :aid AND status IN ('scheduled', 'rescheduled') 
                LIMIT 1 FOR UPDATE
            ");
            $dupCheck->execute(['aid' => $appId]);
            if ($dupCheck->fetch()) {
                if ($startedTx && nhInTransaction($this->db)) {
                    $this->db->rollBack();
                }
                return ['success' => false, 'error' => 'An active interview is already scheduled for this candidate.'];
            }

            $durVal = ($durationMinutes !== null)
                ? max(15, min(240, $durationMinutes))
                : (isset($_POST['duration_minutes']) && is_numeric($_POST['duration_minutes'])
                    ? max(15, min(240, (int)$_POST['duration_minutes']))
                    : 45);

            // Perform recruiter & candidate slot collision checks INSIDE locked transaction (preventing double-booking race)
            $collisionError = $this->checkSlotCollisionsInTx($recruiterId, $seekerId, $cleanDate, $normalizedDt, $durVal);
            if ($collisionError !== null) {
                if ($startedTx && nhInTransaction($this->db)) {
                    $this->db->rollBack();
                }
                return ['success' => false, 'error' => $collisionError];
            }

            $stmt = $this->db->prepare("
                INSERT INTO interview_schedules 
                (application_id, scheduled_by, interview_date, interview_time, duration_minutes, type, location, meeting_link, room_token, notes, status) 
                VALUES (:aid, :uid, :date, :time, :dur, :type, :loc, :link, :token, :notes, 'scheduled')
            ");
            $stmt->execute([
                'aid'   => $appId,
                'uid'   => $recruiterId,
                'date'  => $cleanDate,
                'time'  => $cleanTime,
                'dur'   => $durVal,
                'type'  => $type,
                'loc'   => $location,
                'link'  => $meetingLink,
                'token' => $roomToken,
                'notes' => $notes,
            ]);
            $scheduleId = (int)$this->db->lastInsertId();

            if (class_exists('ApplicationService')) {
                (new ApplicationService())->updateStatus($appId, 'interview', $recruiterId, 'Interview scheduled on ' . date('d M Y', strtotime($cleanDate)) . ' at ' . date('h:i A', strtotime($cleanTime)));
            } elseif (class_exists('Application')) {
                (new Application())->updateStatus($appId, 'interview', 'Interview scheduled on ' . date('d M Y', strtotime($cleanDate)) . ' at ' . date('h:i A', strtotime($cleanTime)));
            }

            if ($startedTx && nhInTransaction($this->db)) {
                $this->db->commit();
            }

            // Notifications and Email dispatch wrapped in isolated try-catch
            try {
                if (class_exists('Job')) {
                    $job = (new Job())->findById((int)$app['job_id']);
                    if ($job) {
                        $formattedDate = date('d M Y', strtotime($cleanDate));
                        $formattedTime = date('h:i A', strtotime($cleanTime));

                        if (class_exists('NotificationService')) {
                            (new NotificationService())->send(
                                $seekerId,
                                'Interview Scheduled',
                                'An interview is scheduled for "' . $job['title'] . '" on ' . $formattedDate . ' at ' . $formattedTime,
                                'interview',
                                url('/seeker/applications'),
                                'fa-calendar-alt'
                            );
                        }

                        if (class_exists('User')) {
                            $seeker = (new User())->findById($seekerId);
                            if ($seeker) {
                                $compName = 'Company';
                                if (class_exists('Company') && !empty($job['company_id'])) {
                                    $company = (new Company())->findById((int)$job['company_id']);
                                    $compName = $company['name'] ?? 'Company';
                                }

                                $brandName = function_exists('siteBrandName') ? siteBrandName() : 'Portal';
                                $brandSlug = function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal';
                                $formatLabels = [
                                    'in_app'  => "In-App Video Conference ({$brandName} Meet)",
                                    'online'  => 'Online Video Call',
                                    'phone'   => 'Telephone Screening',
                                    'offline' => 'In-Person / On-Site',
                                ];
                                $formatLabel = $formatLabels[$type];

                                $recruiterUser = (new User())->findById($recruiterId);

                                if (class_exists('CalendarInviteService') || file_exists(__DIR__ . '/CalendarInviteService.php')) {
                                    require_once __DIR__ . '/CalendarInviteService.php';
                                }
                                $durationMins = $durVal;
                                $calendarPayload = [
                                    'id'               => $scheduleId,
                                    'interview_date'   => $cleanDate,
                                    'interview_time'   => $cleanTime,
                                    'duration_minutes' => $durationMins,
                                    'type'             => $type,
                                    'location'         => $location,
                                    'meeting_link'     => $meetingLink,
                                    'room_token'       => $roomToken,
                                    'notes'            => $notes,
                                    'job_title'        => $job['title'],
                                    'company_name'     => $compName,
                                    'seeker_name'      => $seeker['full_name'],
                                    'seeker_email'     => $seeker['email'],
                                    'recruiter_name'   => $recruiterUser['full_name'] ?? 'Hiring Team',
                                    'recruiter_email'  => $recruiterUser['email'] ?? '',
                                ];
                                $gcalUrl = class_exists('CalendarInviteService') ? CalendarInviteService::buildGoogleCalendarUrl($calendarPayload) : '';
                                $icsAttachments = [];
                                if (class_exists('CalendarInviteService') && CalendarInviteService::isIcsAttachmentEnabled()) {
                                    $icsAttachments[] = [
                                        'filename' => "{$brandSlug}-interview-{$scheduleId}.ics",
                                        'content'  => CalendarInviteService::buildIcsContent($calendarPayload, 'REQUEST'),
                                        'mime'     => 'text/calendar; charset=UTF-8; method=REQUEST',
                                    ];
                                }

                                if (class_exists('Mailer')) {
                                    Mailer::sendTemplate('interview_scheduled', $seeker['email'], $seeker['full_name'], [
                                        'name'                => $seeker['full_name'],
                                        'seeker_name'         => $seeker['full_name'],
                                        'job_title'           => $job['title'],
                                        'company'             => $compName,
                                        'company_name'        => $compName,
                                        'date'                => date('d M Y (l)', strtotime($cleanDate)),
                                        'time'                => $formattedTime,
                                        'type'                => $formatLabel,
                                        'meeting_link'        => $meetingLink ?: ($location ?: url('/seeker/interviews')),
                                        'google_calendar_url' => $gcalUrl,
                                        'notes'               => !empty($notes) ? $notes : 'Please be prepared 5 minutes prior to the scheduled time with a working camera and microphone.',
                                    ], 1, $icsAttachments);

                                    // Also dispatch calendar invite copy to scheduling recruiter
                                    if (!empty($recruiterUser['email']) && !empty($icsAttachments)) {
                                        Mailer::sendTemplate('interview_scheduled', $recruiterUser['email'], $recruiterUser['full_name'] ?? 'Recruiter', [
                                            'name'                => $recruiterUser['full_name'] ?? 'Recruiter',
                                            'seeker_name'         => ($recruiterUser['full_name'] ?? 'Recruiter') . " (Host — Candidate: {$seeker['full_name']})",
                                            'job_title'           => $job['title'],
                                            'company'             => $compName,
                                            'company_name'        => $compName,
                                            'date'                => date('d M Y (l)', strtotime($cleanDate)),
                                            'time'                => $formattedTime,
                                            'type'                => $formatLabel,
                                            'meeting_link'        => $meetingLink ?: ($location ?: url('/recruiter/interviews')),
                                            'google_calendar_url' => $gcalUrl,
                                            'notes'               => "Calendar invite saved for your interview with {$seeker['full_name']}.",
                                        ], 2, $icsAttachments);
                                    }
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable $dispatchEx) {
                error_log('InterviewService::schedule notification dispatch error: ' . $dispatchEx->getMessage());
            }

            return [
                'success'      => true,
                'schedule_id'  => $scheduleId,
                'room_token'   => $roomToken,
                'meeting_link' => $meetingLink
            ];
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($this->db)) {
                $this->db->rollBack();
            }
            error_log('InterviewService::schedule failed: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Failed to schedule interview due to a database error: ' . $e->getMessage()];
        }
    }

    /**
     * Invite a panelist to an interview
     */
    public function invitePanelist(int $interviewId, string $name, string $email, string $roleTitle, int $invitedByUserId): array {
        // Fetch interview details from interview_schedules
        $ivStmt = $this->db->prepare("
            SELECT s.*, j.title as job_title, j.recruiter_id, c.name as company_name,
                   u_seek.full_name as seeker_name, u_seek.email as seeker_email,
                   u_rec.full_name as recruiter_name, u_rec.email as recruiter_email
            FROM interview_schedules s 
            JOIN job_applications a ON s.application_id = a.id 
            JOIN jobs j ON a.job_id = j.id 
            LEFT JOIN companies c ON j.company_id = c.id
            LEFT JOIN users u_seek ON a.jobseeker_id = u_seek.id
            LEFT JOIN users u_rec ON s.scheduled_by = u_rec.id
            WHERE s.id = :id 
            LIMIT 1
        ");
        $ivStmt->execute(['id' => $interviewId]);
        $interview = $ivStmt->fetch(PDO::FETCH_ASSOC);

        if (!$interview) {
            return ['success' => false, 'error' => 'Interview schedule not found.'];
        }

        $roomToken = $interview['room_token'] ?? '';
        if (empty($roomToken)) {
            $roomToken = $this->generateRoomToken((int)$interview['application_id'], $invitedByUserId);
            $this->db->prepare("UPDATE interview_schedules SET room_token = ? WHERE id = ?")->execute([$roomToken, $interviewId]);
        }

        $token = bin2hex(random_bytes(32));

        $stmt = $this->db->prepare("
            INSERT INTO interview_panelists (
                interview_id, room_token, name, email, role_title, invite_token, invited_by, status, invited_at
            ) VALUES (
                :iid, :rtok, :name, :email, :role, :tok, :by, 'invited', NOW()
            )
        ");

        $stmt->execute([
            'iid'   => $interviewId,
            'rtok'  => $roomToken,
            'name'  => trim($name),
            'email' => strtolower(trim($email)),
            'role'  => trim($roleTitle),
            'tok'   => $token,
            'by'    => $invitedByUserId
        ]);

        $panelistId = (int)$this->db->lastInsertId();
        $roomUrl = url("/interview/room/{$roomToken}?panel_token={$token}");

        // Send email invitation asynchronously with RFC 5545 .ics calendar invite
        try {
            if (class_exists('CalendarInviteService') || file_exists(__DIR__ . '/CalendarInviteService.php')) {
                require_once __DIR__ . '/CalendarInviteService.php';
            }
            $icsAttachments = [];
            $gcalUrl = '';
            if (class_exists('CalendarInviteService') && !empty($interview['interview_date']) && !empty($interview['interview_time'])) {
                $calPayload = [
                    'id'               => $interviewId,
                    'interview_date'   => $interview['interview_date'],
                    'interview_time'   => $interview['interview_time'],
                    'duration_minutes' => CalendarInviteService::getDefaultDurationMinutes(),
                    'type'             => $interview['type'] ?? 'in_app',
                    'location'         => $interview['location'] ?? '',
                    'meeting_link'     => $roomUrl,
                    'room_token'       => $roomToken,
                    'notes'            => "Panel Interviewer ({$roleTitle}) for candidate " . ($interview['seeker_name'] ?? 'Candidate'),
                    'job_title'        => $interview['job_title'] ?? 'Scheduled Position',
                    'company_name'     => $interview['company_name'] ?? 'Company',
                    'seeker_name'      => $name,
                    'seeker_email'     => $email,
                    'recruiter_name'   => $interview['recruiter_name'] ?? 'Hiring Team',
                    'recruiter_email'  => $interview['recruiter_email'] ?? '',
                ];
                if (CalendarInviteService::isGoogleButtonEnabled()) {
                    $gcalUrl = CalendarInviteService::buildGoogleCalendarUrl($calPayload);
                }
                if (CalendarInviteService::isIcsAttachmentEnabled()) {
                    $brandSlug = function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal';
                    $icsAttachments[] = [
                        'filename' => "{$brandSlug}-interview-{$interviewId}.ics",
                        'content'  => CalendarInviteService::buildIcsContent($calPayload, 'REQUEST'),
                        'mime'     => 'text/calendar; charset=UTF-8; method=REQUEST',
                    ];
                }
            }

            if (class_exists('EmailService')) {
                (new EmailService())->sendInterviewInvitationEmail(
                    $email,
                    $name,
                    $interview['job_title'] ?? 'Scheduled Position',
                    ($interview['interview_date'] ?? 'Soon') . ' ' . ($interview['interview_time'] ?? ''),
                    $roomUrl,
                    $icsAttachments,
                    $gcalUrl
                );
            }
        } catch (\Throwable $e) {
            error_log('InterviewService::invitePanelist email failed: ' . $e->getMessage());
        }

        return [
            'success'     => true,
            'panelist_id' => $panelistId,
            'token'       => $token,
            'room_token'  => $roomToken,
            'room_url'    => $roomUrl
        ];
    }

    /**
     * Update interview status
     */
    public function updateStatus(int $interviewId, string $status, int $userId = 0, ?string $feedback = null): bool {
        $valid = ['scheduled', 'in_progress', 'completed', 'no_show', 'cancelled'];
        if (!in_array($status, $valid, true)) {
            return false;
        }

        try {
            $sql = "UPDATE interview_schedules SET status = :st, updated_at = NOW()";
            if ($status === 'cancelled') {
                $sql .= ", room_token = NULL";
            }
            $params = ['st' => $status, 'id' => $interviewId];
            if ($feedback !== null) {
                $sql .= ", feedback = :fb";
                $params['fb'] = $feedback;
            }
            $sql .= " WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $ok = $stmt->execute($params);
            if ($ok && in_array($status, ['cancelled', 'completed', 'no_show'], true)) {
                $tkStmt = $this->db->prepare("SELECT room_token FROM interview_schedules WHERE id = ? LIMIT 1");
                $tkStmt->execute([$interviewId]);
                $tk = (string)($tkStmt->fetchColumn() ?: '');
                if ($tk !== '' && class_exists('Cache')) {
                    \Cache::forget('room_sched_status_' . $tk);
                }
            }
            return $ok;
        } catch (\Throwable $e) {
            error_log("InterviewService::updateStatus error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Legacy Save interviewer feedback (backward compatibility)
     */
    public function saveFeedback(int $interviewId, int $authorId, array $feedback): bool {
        $res = $this->saveDetailedFeedback($interviewId, $feedback, [
            'author_id'   => $authorId,
            'author_role' => 'recruiter',
            'author_name' => 'Recruiter'
        ]);
        return $res['success'];
    }

    /**
     * Save structured multi-role interview feedback with atomic upsert
     */
    public function saveDetailedFeedback(int $interviewId, array $data, array $authorContext): array {
        // Validate interview exists
        $ivStmt = $this->db->prepare("
            SELECT s.*, a.jobseeker_id, j.company_id, j.recruiter_id 
            FROM interview_schedules s
            JOIN job_applications a ON s.application_id = a.id
            JOIN jobs j ON a.job_id = j.id
            WHERE s.id = :id
            LIMIT 1
        ");
        $ivStmt->execute(['id' => $interviewId]);
        $interview = $ivStmt->fetch(PDO::FETCH_ASSOC);

        if (!$interview) {
            return ['success' => false, 'error' => 'Interview schedule not found.', 'code' => 404];
        }

        $authorRole = $authorContext['author_role'] ?? 'recruiter';
        $authorId = !empty($authorContext['author_id']) ? (int)$authorContext['author_id'] : null;
        $authorName = trim($authorContext['author_name'] ?? 'Interviewer');
        $panelistId = !empty($authorContext['panelist_id']) ? (int)$authorContext['panelist_id'] : null;

        // Verify authorization based on role
        if ($authorRole === 'recruiter') {
            $isLeadRecruiter = ($authorId && $authorId === (int)$interview['scheduled_by']);
            $isJobOwner = ($authorId && $authorId === (int)$interview['recruiter_id']);
            $isCompanyRecruiter = false;
            if ($authorId) {
                $recComp = $this->db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
                $recComp->execute([$authorId]);
                $cRow = $recComp->fetch();
                if ($cRow && !empty($cRow['company_id']) && (int)$cRow['company_id'] === (int)$interview['company_id']) {
                    $isCompanyRecruiter = true;
                }
            }
            $isAdmin = (class_exists('Session') && Session::get('user_role') === ROLE_ADMIN);
            if (!$isLeadRecruiter && !$isJobOwner && !$isCompanyRecruiter && !$isAdmin) {
                return ['success' => false, 'error' => 'Unauthorized: Only the hiring team can submit recruiter feedback.', 'code' => 403];
            }
            $isConfidential = 1;
        } elseif ($authorRole === 'panelist') {
            // Verify panelist invitation
            $panelToken = $authorContext['panel_token'] ?? '';
            $panStmt = $this->db->prepare("
                SELECT id, name FROM interview_panelists 
                WHERE interview_id = :iid AND (id = :pid OR invite_token = :tok) 
                LIMIT 1
            ");
            $panStmt->execute([
                'iid' => $interviewId,
                'pid' => $panelistId ?: 0,
                'tok' => $panelToken
            ]);
            $panelist = $panStmt->fetch(PDO::FETCH_ASSOC);
            if (!$panelist) {
                return ['success' => false, 'error' => 'Unauthorized: Invalid or uninvited panelist.', 'code' => 403];
            }
            $panelistId = (int)$panelist['id'];
            $authorName = $panelist['name'] ?? $authorName;
            $isConfidential = 1;
        } elseif ($authorRole === 'candidate') {
            // Candidate feedback
            if (!$authorId || $authorId !== (int)$interview['jobseeker_id']) {
                return ['success' => false, 'error' => 'Unauthorized: Only the candidate can submit candidate feedback.', 'code' => 403];
            }
            $isConfidential = 0; // Candidate experience feedback is shared/public
        } else {
            return ['success' => false, 'error' => 'Invalid author role specified.', 'code' => 400];
        }

        // Validate scores
        $techScore = isset($data['technical_score']) ? max(1, min(5, (int)$data['technical_score'])) : null;
        $commScore = isset($data['communication_score']) ? max(1, min(5, (int)$data['communication_score'])) : null;
        $probScore = isset($data['problem_solving_score']) ? max(1, min(5, (int)$data['problem_solving_score'])) : null;
        $overallScore = isset($data['overall_score']) ? max(1, min(5, (int)$data['overall_score'])) : 3;

        $allowedRec = ['strong_hire', 'hire', 'neutral', 'no_hire', 'strong_no_hire'];
        $overallRec = $data['overall_recommendation'] ?? 'neutral';
        if (!in_array($overallRec, $allowedRec, true)) {
            $overallRec = 'neutral';
        }

        $notes = trim($data['notes'] ?? '');

        // Check if existing record exists for this author to update (idempotency)
        $existingId = null;
        if ($authorRole === 'panelist' && $panelistId) {
            $chkStmt = $this->db->prepare("SELECT id FROM interview_feedback WHERE interview_id = :iid AND panelist_id = :pid LIMIT 1");
            $chkStmt->execute(['iid' => $interviewId, 'pid' => $panelistId]);
            $existingId = $chkStmt->fetchColumn();
        } elseif ($authorId) {
            $chkStmt = $this->db->prepare("SELECT id FROM interview_feedback WHERE interview_id = :iid AND author_id = :aid AND author_role = :role LIMIT 1");
            $chkStmt->execute(['iid' => $interviewId, 'aid' => $authorId, 'role' => $authorRole]);
            $existingId = $chkStmt->fetchColumn();
        }

        if ($existingId) {
            // Atomic update (Edit existing feedback)
            $upd = $this->db->prepare("
                UPDATE interview_feedback SET 
                    technical_score = :tech,
                    communication_score = :comm,
                    problem_solving_score = :prob,
                    overall_score = :overall,
                    overall_recommendation = :rec,
                    notes = :notes,
                    is_confidential = :conf,
                    updated_at = NOW()
                WHERE id = :id
            ");
            $upd->execute([
                'tech'    => $techScore,
                'comm'    => $commScore,
                'prob'    => $probScore,
                'overall' => $overallScore,
                'rec'     => $overallRec,
                'notes'   => $notes,
                'conf'    => $isConfidential,
                'id'      => $existingId
            ]);
            return [
                'success'     => true,
                'feedback_id' => (int)$existingId,
                'action'      => 'updated',
                'message'     => 'Interview feedback updated successfully.'
            ];
        }

        // Insert new feedback record
        $ins = $this->db->prepare("
            INSERT INTO interview_feedback (
                interview_id, author_id, author_role, author_name, panelist_id,
                technical_score, communication_score, problem_solving_score,
                overall_score, overall_recommendation, notes, is_confidential,
                created_at, updated_at
            ) VALUES (
                :iid, :aid, :role, :name, :pid,
                :tech, :comm, :prob,
                :overall, :rec, :notes, :conf,
                NOW(), NOW()
            )
        ");
        $ins->execute([
            'iid'     => $interviewId,
            'aid'     => $authorId,
            'role'    => $authorRole,
            'name'    => $authorName,
            'pid'     => $panelistId,
            'tech'    => $techScore,
            'comm'    => $commScore,
            'prob'    => $probScore,
            'overall' => $overallScore,
            'rec'     => $overallRec,
            'notes'   => $notes,
            'conf'    => $isConfidential
        ]);

        $feedbackId = (int)$this->db->lastInsertId();

        // If lead recruiter, also synchronize legacy feedback column on interview_schedules
        if ($authorRole === 'recruiter') {
            $this->db->prepare("UPDATE interview_schedules SET feedback = :fb WHERE id = :id")
                     ->execute(['fb' => $notes, 'id' => $interviewId]);
        }

        return [
            'success'     => true,
            'feedback_id' => $feedbackId,
            'action'      => 'created',
            'message'     => 'Interview feedback submitted successfully.'
        ];
    }

    /**
     * Get interview feedback with strict confidentiality enforcement
     * Candidates CANNOT view confidential interviewer notes or scores!
     */
    public function getInterviewFeedback(int $interviewId, int $viewerUserId, string $viewerRole, ?string $panelToken = null): array {
        // Fetch interview details
        $ivStmt = $this->db->prepare("
            SELECT s.*, a.jobseeker_id, j.company_id, j.recruiter_id 
            FROM interview_schedules s
            JOIN job_applications a ON s.application_id = a.id
            JOIN jobs j ON a.job_id = j.id
            WHERE s.id = :id
            LIMIT 1
        ");
        $ivStmt->execute(['id' => $interviewId]);
        $interview = $ivStmt->fetch(PDO::FETCH_ASSOC);

        if (!$interview) {
            return ['success' => false, 'error' => 'Interview schedule not found.', 'code' => 404];
        }

        // Determine permissions
        $isSeeker = ($viewerUserId > 0 && $viewerUserId === (int)$interview['jobseeker_id']);
        $isLeadRecruiter = ($viewerUserId > 0 && $viewerUserId === (int)$interview['scheduled_by']);
        $isAdmin = ($viewerRole === ROLE_ADMIN);
        $isCompanyRecruiter = false;

        if ($viewerUserId > 0 && $viewerRole === ROLE_RECRUITER) {
            $recComp = $this->db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
            $recComp->execute([$viewerUserId]);
            $cRow = $recComp->fetch();
            if ($cRow && !empty($cRow['company_id']) && (int)$cRow['company_id'] === (int)$interview['company_id']) {
                $isCompanyRecruiter = true;
            }
        }

        $isPanelist = false;
        $panelistId = null;
        if (!empty($panelToken)) {
            $panStmt = $this->db->prepare("SELECT id FROM interview_panelists WHERE interview_id = ? AND invite_token = ? LIMIT 1");
            $panStmt->execute([$interviewId, $panelToken]);
            $pRow = $panStmt->fetch();
            if ($pRow) {
                $isPanelist = true;
                $panelistId = (int)$pRow['id'];
            }
        }

        $canViewConfidential = ($isLeadRecruiter || $isCompanyRecruiter || $isAdmin || $isPanelist);

        if (!$isSeeker && !$canViewConfidential) {
            return ['success' => false, 'error' => 'Unauthorized: Access denied.', 'code' => 403];
        }

        // Fetch feedback items
        $stmt = $this->db->prepare("SELECT * FROM interview_feedback WHERE interview_id = :iid ORDER BY created_at ASC");
        $stmt->execute(['iid' => $interviewId]);
        $allFeedback = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $sanitizedList = [];
        foreach ($allFeedback as $fb) {
            // Candidate privacy filter: Omit confidential interviewer evaluations!
            if ($isSeeker && (int)$fb['is_confidential'] === 1) {
                // If candidate authored it, they can see it, otherwise redact
                if ($fb['author_role'] !== 'candidate') {
                    continue; // Completely hidden from candidate
                }
            }

            $sanitizedList[] = [
                'id'                     => (int)$fb['id'],
                'author_role'            => $fb['author_role'],
                'author_name'            => $fb['author_name'],
                'technical_score'        => $fb['technical_score'] !== null ? (int)$fb['technical_score'] : null,
                'communication_score'    => $fb['communication_score'] !== null ? (int)$fb['communication_score'] : null,
                'problem_solving_score'  => $fb['problem_solving_score'] !== null ? (int)$fb['problem_solving_score'] : null,
                'overall_score'          => (int)$fb['overall_score'],
                'overall_recommendation' => $fb['overall_recommendation'],
                'notes'                  => $fb['notes'],
                'is_confidential'        => (int)$fb['is_confidential'],
                'created_at'             => $fb['created_at'],
                'updated_at'             => $fb['updated_at']
            ];
        }

        return [
            'success'  => true,
            'feedback' => $sanitizedList,
            'count'    => count($sanitizedList)
        ];
    }

    /**
     * Delete interview feedback with author and recruiter ownership validation
     */
    public function deleteFeedback(int $feedbackId, int $userId, string $role, ?string $panelToken = null): array {
        $stmt = $this->db->prepare("
            SELECT f.*, s.scheduled_by, j.recruiter_id, j.company_id
            FROM interview_feedback f
            JOIN interview_schedules s ON f.interview_id = s.id
            JOIN job_applications a ON s.application_id = a.id
            JOIN jobs j ON a.job_id = j.id
            WHERE f.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $feedbackId]);
        $fb = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$fb) {
            return ['success' => false, 'error' => 'Feedback record not found.', 'code' => 404];
        }

        $isAdmin = ($role === ROLE_ADMIN);
        $isLeadRecruiter = ($userId > 0 && $userId === (int)$fb['scheduled_by']);
        $isAuthor = ($userId > 0 && (int)$fb['author_id'] === $userId);
        
        $isPanelistAuthor = false;
        if (!empty($panelToken) && !empty($fb['panelist_id'])) {
            $panStmt = $this->db->prepare("SELECT id FROM interview_panelists WHERE id = ? AND invite_token = ? LIMIT 1");
            $panStmt->execute([$fb['panelist_id'], $panelToken]);
            if ($panStmt->fetch()) {
                $isPanelistAuthor = true;
            }
        }

        // Candidates can only delete their own candidate feedback; cannot delete interviewer feedback
        if ($fb['author_role'] !== 'candidate' && $role === ROLE_JOBSEEKER) {
            return ['success' => false, 'error' => 'Unauthorized: Candidates cannot delete interviewer feedback.', 'code' => 403];
        }

        if (!$isAdmin && !$isLeadRecruiter && !$isAuthor && !$isPanelistAuthor) {
            return ['success' => false, 'error' => 'Unauthorized: You do not have permission to delete this feedback.', 'code' => 403];
        }

        $delStmt = $this->db->prepare("DELETE FROM interview_feedback WHERE id = :id");
        $delStmt->execute(['id' => $feedbackId]);

        return ['success' => true, 'message' => 'Feedback deleted successfully.'];
    }

    /**
     * Check recruiter and candidate time-slot collisions inside an active DB transaction.
     */
    private function checkSlotCollisionsInTx(
        int $recruiterId,
        int $seekerId,
        string $cleanDate,
        string $normalizedDt,
        int $bufferMinutes = 45,
        ?int $excludeInterviewId = null
    ): ?string {
        $exSql = ($excludeInterviewId !== null && $excludeInterviewId > 0) ? ' AND id != :ex_id ' : '';
        $recParams = [
            'recruiter_id' => $recruiterId,
            'idate'        => $cleanDate,
            'dt'           => $normalizedDt,
            'buf'          => max(15, $bufferMinutes),
        ];
        if ($exSql !== '') {
            $recParams['ex_id'] = $excludeInterviewId;
        }
        $collStmt = $this->db->prepare("
            SELECT id FROM interview_schedules
            WHERE scheduled_by = :recruiter_id
              AND interview_date = :idate
              AND status IN ('scheduled', 'rescheduled')
              {$exSql}
              AND ABS(TIMESTAMPDIFF(MINUTE, CONCAT(interview_date, ' ', interview_time), :dt)) < :buf
            LIMIT 1 FOR UPDATE
        ");
        $collStmt->execute($recParams);
        if ($collStmt->fetch()) {
            return 'Calendar collision: You already have an interview scheduled around this time slot.';
        }

        $exSqlS = ($excludeInterviewId !== null && $excludeInterviewId > 0) ? ' AND s.id != :ex_id ' : '';
        $candParams = [
            'seeker_id' => $seekerId,
            'idate'     => $cleanDate,
            'dt'        => $normalizedDt,
            'buf'       => max(15, $bufferMinutes),
        ];
        if ($exSqlS !== '') {
            $candParams['ex_id'] = $excludeInterviewId;
        }
        $candCollStmt = $this->db->prepare("
            SELECT s.id
            FROM interview_schedules s
            JOIN job_applications a ON s.application_id = a.id
            WHERE a.jobseeker_id = :seeker_id
              AND s.interview_date = :idate
              AND s.status IN ('scheduled', 'rescheduled')
              {$exSqlS}
              AND ABS(TIMESTAMPDIFF(MINUTE, CONCAT(s.interview_date, ' ', s.interview_time), :dt)) < :buf
            LIMIT 1 FOR UPDATE
        ");
        $candCollStmt->execute($candParams);
        if ($candCollStmt->fetch()) {
            return 'Calendar collision: The candidate already has an interview scheduled around this time slot.';
        }

        return null;
    }

    /**
     * Reschedule an active interview atomically with collision checks, audit trail, and updated notifications.
     */
    public function reschedule(
        int $interviewId,
        int $actorUserId,
        string $newDate,
        string $newTime,
        ?int $durationMinutes = null,
        string $reason = '',
        bool $isAdmin = false
    ): array {
        $cleanDate = trim($newDate);
        $cleanTime = trim($newTime);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanDate) || empty($cleanTime)) {
            return ['success' => false, 'error' => 'Valid interview date and time are required.'];
        }
        $ts = strtotime($cleanDate . ' ' . $cleanTime);
        if ($ts === false || $ts < (time() - 60)) {
            return ['success' => false, 'error' => 'Rescheduled interview time must be in the future.'];
        }
        $normalizedTime = date('H:i:s', $ts);
        $normalizedDt = date('Y-m-d H:i:s', $ts);

        $startedTx = false;
        try {
            if (!$this->db->inTransaction()) {
                $this->db->beginTransaction();
                $startedTx = true;
            }

            $lockStmt = $this->db->prepare("
                SELECT i.*, a.jobseeker_id, a.job_id, j.recruiter_id, j.company_id, j.title AS job_title
                FROM interview_schedules i
                JOIN job_applications a ON i.application_id = a.id
                JOIN jobs j ON a.job_id = j.id
                WHERE i.id = :id
                LIMIT 1 FOR UPDATE
            ");
            $lockStmt->execute(['id' => $interviewId]);
            $iv = $lockStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$iv) {
                if ($startedTx && nhInTransaction($this->db)) $this->db->rollBack();
                return ['success' => false, 'error' => 'Interview schedule not found.', 'code' => 404];
            }

            $hasAccess = $isAdmin
                || ((int)$iv['scheduled_by'] === $actorUserId)
                || ((int)$iv['recruiter_id'] === $actorUserId)
                || (class_exists('TeamAccessService') && TeamAccessService::canAccessCompanyResource($actorUserId, (int)$iv['recruiter_id'], (int)($iv['company_id'] ?? 0), 'manage_applicants'));
            if (!$hasAccess) {
                if ($startedTx && nhInTransaction($this->db)) $this->db->rollBack();
                return ['success' => false, 'error' => 'Unauthorized to reschedule this interview.', 'code' => 403];
            }

            if (in_array($iv['status'], ['completed', 'cancelled', 'no_show'], true)) {
                if ($startedTx && nhInTransaction($this->db)) $this->db->rollBack();
                return ['success' => false, 'error' => "Cannot reschedule an interview with status '{$iv['status']}'."];
            }

            $dur = $durationMinutes !== null ? max(15, min(240, $durationMinutes)) : (int)($iv['duration_minutes'] ?: 45);
            $collErr = $this->checkSlotCollisionsInTx(
                (int)$iv['scheduled_by'],
                (int)$iv['jobseeker_id'],
                $cleanDate,
                $normalizedDt,
                $dur,
                $interviewId
            );
            if ($collErr !== null) {
                if ($startedTx && nhInTransaction($this->db)) $this->db->rollBack();
                return ['success' => false, 'error' => $collErr];
            }

            $notesUpdated = trim((string)($iv['notes'] ?? ''));
            if ($reason !== '') {
                $notesUpdated = trim($notesUpdated . "\n[Rescheduled]: " . $reason);
            }

            $hasInternalNotes = self::hasColumn($this->db, 'interview_schedules', 'internal_notes');
            $hasCalSeq = self::hasColumn($this->db, 'interview_schedules', 'calendar_sequence');
            $setParts = [
                'interview_date = :d',
                'interview_time = :t',
                'duration_minutes = :dur',
                "status = 'rescheduled'",
                'notes = :notes',
                'updated_at = NOW()',
            ];
            $execParams = [
                'd'     => $cleanDate,
                't'     => $normalizedTime,
                'dur'   => $dur,
                'notes' => $notesUpdated !== '' ? $notesUpdated : null,
                'id'    => $interviewId,
            ];
            if ($hasInternalNotes) {
                $setParts[] = 'internal_notes = :internal_notes';
                $execParams['internal_notes'] = $notesUpdated !== '' ? $notesUpdated : null;
            }
            if ($hasCalSeq) {
                $setParts[] = 'calendar_sequence = calendar_sequence + 1';
            }
            $upd = $this->db->prepare("UPDATE interview_schedules SET " . implode(', ', $setParts) . " WHERE id = :id");
            $upd->execute($execParams);

            if ($startedTx && nhInTransaction($this->db)) {
                $this->db->commit();
            }

            if (!empty($iv['room_token']) && class_exists('Cache')) {
                Cache::forget('room_sched_status_' . $iv['room_token']);
            }
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($this->db)) $this->db->rollBack();
            error_log("[InterviewService::reschedule] interview #{$interviewId}: " . $e->getMessage());
            return ['success' => false, 'error' => 'Failed to reschedule interview. Please try again.'];
        }

        // Post-commit candidate notification & email update (fault-tolerant)
        try {
            $niceDate = date('d M Y', $ts);
            $niceTime = date('h:i A', $ts);
            if (class_exists('NotificationService')) {
                (new NotificationService())->send(
                    (int)$iv['jobseeker_id'],
                    'Interview Rescheduled',
                    "Your interview for \"{$iv['job_title']}\" has been moved to {$niceDate} at {$niceTime}.",
                    'interview',
                    !empty($iv['room_token']) ? url('/interview/room/' . $iv['room_token']) : url('/seeker/interviews'),
                    'fa-calendar-alt'
                );
            }
        } catch (\Throwable $ne) {
            error_log('InterviewService::reschedule notification error: ' . $ne->getMessage());
        }

        return [
            'success'      => true,
            'interview_id' => $interviewId,
            'status'       => 'rescheduled',
            'date'         => $cleanDate,
            'time'         => $normalizedTime,
            'message'      => 'Interview rescheduled successfully.',
        ];
    }

    /**
     * Cancel an upcoming interview, invalidate its video room token, and notify the candidate.
     */
    public function cancel(
        int $interviewId,
        int $actorUserId,
        string $reason = '',
        bool $isAdmin = false
    ): array {
        if ($interviewId <= 0) {
            return ['success' => false, 'error' => 'Invalid interview schedule ID.', 'code' => 400];
        }

        $startedTx = false;
        try {
            if (!$this->db->inTransaction()) {
                $this->db->beginTransaction();
                $startedTx = true;
            }

            $lockStmt = $this->db->prepare("
                SELECT i.*, a.jobseeker_id, a.job_id, j.recruiter_id, j.company_id, j.title AS job_title
                FROM interview_schedules i
                JOIN job_applications a ON i.application_id = a.id
                JOIN jobs j ON a.job_id = j.id
                WHERE i.id = :id
                LIMIT 1 FOR UPDATE
            ");
            $lockStmt->execute(['id' => $interviewId]);
            $iv = $lockStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$iv) {
                if ($startedTx && nhInTransaction($this->db)) $this->db->rollBack();
                return ['success' => false, 'error' => 'Interview schedule not found.', 'code' => 404];
            }

            $hasAccess = $isAdmin
                || ((int)$iv['scheduled_by'] === $actorUserId)
                || ((int)$iv['recruiter_id'] === $actorUserId)
                || (class_exists('TeamAccessService') && TeamAccessService::canAccessCompanyResource($actorUserId, (int)$iv['recruiter_id'], (int)($iv['company_id'] ?? 0), 'conduct_interviews'));
            if (!$hasAccess) {
                if ($startedTx && nhInTransaction($this->db)) $this->db->rollBack();
                return ['success' => false, 'error' => 'Unauthorized to cancel this interview.', 'code' => 403];
            }

            if (in_array($iv['status'], ['completed', 'cancelled'], true)) {
                if ($startedTx && nhInTransaction($this->db)) $this->db->rollBack();
                return ['success' => false, 'error' => "Cannot cancel an interview that is already '{$iv['status']}'."];
            }

            $cleanReason = trim($reason);
            $hasCalSeqCancel = self::hasColumn($this->db, 'interview_schedules', 'calendar_sequence');
            $cancelSets = [
                "status = 'cancelled'",
                'room_token = NULL',
                "feedback = COALESCE(NULLIF(:fb, ''), feedback)",
                'updated_at = NOW()',
            ];
            if ($hasCalSeqCancel) {
                $cancelSets[] = 'calendar_sequence = calendar_sequence + 1';
            }
            $upd = $this->db->prepare("UPDATE interview_schedules SET " . implode(', ', $cancelSets) . " WHERE id = :id");
            $upd->execute([
                'fb' => $cleanReason,
                'id' => $interviewId,
            ]);

            $this->db->prepare("UPDATE video_interviews SET status = 'cancelled', updated_at = NOW() WHERE interview_schedule_id = ?")
                ->execute([$interviewId]);

            if ($startedTx && nhInTransaction($this->db)) {
                $this->db->commit();
            }

            if (!empty($iv['room_token']) && class_exists('Cache')) {
                Cache::forget('room_sched_status_' . $iv['room_token']);
            }
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($this->db)) $this->db->rollBack();
            error_log("[InterviewService::cancel] interview #{$interviewId}: " . $e->getMessage());
            return ['success' => false, 'error' => 'Failed to cancel interview. Please try again.'];
        }

        try {
            if (class_exists('NotificationService')) {
                $msg = "Your interview for \"{$iv['job_title']}\" has been cancelled by the recruiter.";
                if ($cleanReason !== '') {
                    $msg .= " Reason: {$cleanReason}";
                }
                (new NotificationService())->send(
                    (int)$iv['jobseeker_id'],
                    'Interview Cancelled',
                    $msg,
                    'interview',
                    url('/seeker/interviews'),
                    'fa-calendar-times'
                );
            }
        } catch (\Throwable $ne) {
            error_log('InterviewService::cancel notification error: ' . $ne->getMessage());
        }

        return [
            'success'      => true,
            'interview_id' => $interviewId,
            'status'       => 'cancelled',
            'message'      => 'Interview cancelled and candidate notified.',
        ];
    }

    /**
     * Fetch randomized mock interview questions filtered by optional company and type.
     *
     * @return array<int, array{question: string, hint: string, type: string}>
     */
    public function getMockInterviewQuestions(int $companyId = 0, string $type = 'technical', int $limit = 5): array {
        $sql = "SELECT question, answer_hint, question_type FROM interview_questions WHERE 1=1";
        $where = [];
        $params = [];

        if ($companyId > 0) {
            $where[] = "company_id = :cid";
            $params['cid'] = $companyId;
        }
        if ($type !== 'mixed') {
            $where[] = "question_type = :qtype";
            $params['qtype'] = $type;
        }
        if (!empty($where)) {
            $sql .= " AND " . implode(" AND ", $where);
        }

        // Fast indexed candidate retrieval avoiding MySQL full-table ORDER BY RAND() filesort
        $sql .= " ORDER BY id DESC LIMIT 30";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $dbQuestions = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!empty($dbQuestions)) {
            shuffle($dbQuestions);
            $dbQuestions = array_slice($dbQuestions, 0, max(1, $limit));
        }

        $questions = [];
        foreach ($dbQuestions as $dbQ) {
            $questions[] = [
                'question' => (string)$dbQ['question'],
                'hint'     => (string)($dbQ['answer_hint'] ?? ''),
                'type'     => (string)$dbQ['question_type'],
            ];
        }
        return $questions;
    }

    /**
     * Fetch all scheduled interviews for a candidate grouped into upcoming and past buckets.
     *
     * @return array{upcoming: array<int, array<string, mixed>>, past: array<int, array<string, mixed>>, totalCount: int}
     */
    public function getSeekerInterviews(int $seekerId): array {
        $stmt = $this->db->prepare("
            SELECT i.*,
                   ja.id AS app_id, ja.status AS app_status, ja.applied_at,
                   j.id AS job_id, j.title AS job_title, j.slug AS job_slug, j.work_type,
                   c.id AS company_id, c.name AS company_name, c.logo_path AS company_logo, c.slug AS company_slug,
                   u.full_name AS recruiter_name, u.email AS recruiter_email
            FROM interview_schedules i
            JOIN job_applications ja ON i.application_id = ja.id
            JOIN jobs j ON ja.job_id = j.id
            LEFT JOIN companies c ON j.company_id = c.id
            LEFT JOIN users u ON i.scheduled_by = u.id
            WHERE ja.jobseeker_id = :seeker_id
            ORDER BY i.interview_date ASC, i.interview_time ASC
        ");
        $stmt->execute(['seeker_id' => $seekerId]);
        $allInterviews = $stmt->fetchAll(\PDO::FETCH_ASSOC);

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

        return [
            'upcoming'   => $upcoming,
            'past'       => $past,
            'totalCount' => count($allInterviews),
        ];
    }
}

