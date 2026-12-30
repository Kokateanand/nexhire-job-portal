<?php

namespace App\Services;

use App\Core\Crypto;
use Cache;
use Notification;
use PDO;

/**
 * Real-time notification, messaging, KPI metrics, and SSE stream sync data service.
 */
class RealtimeSyncService {

    /**
     * Delete a user notification, invalidate sync cache, and return updated unread count.
     */
    public static function dismissNotification(int $notifId, int $userId): int {
        $db = getDB();
        $stmt = $db->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?');
        $stmt->execute([$notifId, $userId]);
        Cache::forget('notif_sync_fp_' . $userId);
        return (new Notification())->unreadCount($userId);
    }

    /**
     * Micro-cached (2s) notification and message fingerprint summary.
     *
     * @return array{max_notif_id: int, unread_count: int, max_msg_id: int, unread_msg_count: int}
     */
    public static function getFingerprint(int $userId): array {
        $fpCacheKey = 'notif_sync_fp_' . $userId;
        $result = Cache::remember($fpCacheKey, 2, static function () use ($userId): array {
            $db = getDB();
            $notifSummaryStmt = $db->prepare('
                SELECT 
                    COALESCE(MAX(id), 0) as max_id,
                    COUNT(CASE WHEN is_read = 0 THEN 1 END) as unread_count 
                FROM notifications 
                WHERE user_id = ?
            ');
            $notifSummaryStmt->execute([$userId]);
            $notifSummary = $notifSummaryStmt->fetch(PDO::FETCH_ASSOC) ?: ['max_id' => 0, 'unread_count' => 0];

            $msgSummaryStmt = $db->prepare('
                SELECT 
                    COALESCE(MAX(m.id), 0) as max_msg_id,
                    COUNT(CASE WHEN m.is_read = 0 AND m.sender_id != :uid THEN 1 END) as unread_msg_count
                FROM (
                    SELECT msg.id, msg.is_read, msg.sender_id
                    FROM conversations c
                    JOIN messages msg ON msg.conversation_id = c.id
                    WHERE c.seeker_id = :uid_s AND c.seeker_deleted = 0
                    UNION
                    SELECT msg.id, msg.is_read, msg.sender_id
                    FROM conversations c
                    JOIN messages msg ON msg.conversation_id = c.id
                    WHERE c.recruiter_id = :uid_r AND c.recruiter_deleted = 0
                ) m
            ');
            $msgSummaryStmt->execute([
                'uid'   => $userId,
                'uid_s' => $userId,
                'uid_r' => $userId,
            ]);
            $msgSummary = $msgSummaryStmt->fetch(PDO::FETCH_ASSOC) ?: ['max_msg_id' => 0, 'unread_msg_count' => 0];

            return [
                'max_notif_id'     => (int)($notifSummary['max_id'] ?? 0),
                'unread_count'     => (int)($notifSummary['unread_count'] ?? 0),
                'max_msg_id'       => (int)($msgSummary['max_msg_id'] ?? 0),
                'unread_msg_count' => (int)($msgSummary['unread_msg_count'] ?? 0),
            ];
        });

        return is_array($result) ? $result : [
            'max_notif_id'     => 0,
            'unread_count'     => 0,
            'max_msg_id'       => 0,
            'unread_msg_count' => 0,
        ];
    }

    /**
     * Evaluate live recruiter KYC state for real-time banner and notification updates.
     *
     * @return array<string, mixed>|null
     */
    public static function getRecruiterKycSnapshot(int $userId): ?array {
        $db = getDB();
        $kycLiveStmt = $db->prepare('
            SELECT rp.owner_document_status, rp.owner_document_notes, rp.account_type,
                   c.id as company_id, c.name as company_name, c.is_verified,
                   c.company_document_status, c.company_document_notes
            FROM recruiter_profiles rp
            LEFT JOIN companies c ON rp.company_id = c.id
            WHERE rp.user_id = ? LIMIT 1
        ');
        $kycLiveStmt->execute([$userId]);
        $kycRow = $kycLiveStmt->fetch(PDO::FETCH_ASSOC);
        if (!$kycRow) {
            return null;
        }

        $acctType = $kycRow['account_type'] ?? 'company';
        $needsComp = ($acctType !== 'individual');
        $ownerSt = $kycRow['owner_document_status'] ?: 'not_submitted';
        $compSt = (!empty($kycRow['is_verified']) && (int)$kycRow['is_verified'] === 1)
            ? 'approved'
            : ($kycRow['company_document_status'] ?: 'not_submitted');
        if ($compSt === 'verified') {
            $compSt = 'approved';
        }

        $doneSteps = ($ownerSt === 'approved' ? 1 : 0) + (($needsComp && $compSt === 'approved') ? 1 : 0);
        $totalSteps = $needsComp ? 2 : 1;

        if ($doneSteps >= $totalSteps) {
            $overallKyc = 'approved';
        } elseif ($ownerSt === 'rejected' || ($needsComp && $compSt === 'rejected')) {
            $overallKyc = 'rejected';
        } elseif ($ownerSt === 'changes_requested' || ($needsComp && $compSt === 'changes_requested')) {
            $overallKyc = 'changes_requested';
        } elseif ($ownerSt === 'pending' || ($needsComp && $compSt === 'pending')) {
            $overallKyc = 'pending';
        } else {
            $overallKyc = 'not_submitted';
        }

        return [
            'overall_status'   => $overallKyc,
            'owner_status'     => $ownerSt,
            'owner_notes'      => $kycRow['owner_document_notes'] ?? '',
            'company_status'   => $compSt,
            'company_notes'    => $kycRow['company_document_notes'] ?? '',
            'is_verified'      => ($overallKyc === 'approved'),
            'needs_company'    => $needsComp,
            'progress_percent' => round(($doneSteps / $totalSteps) * 100),
        ];
    }

    /**
     * Fetch notifications newer than $sinceNotifId or $sinceTime.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function fetchNewNotifications(int $userId, int $sinceNotifId, string $sinceTime): array {
        $db = getDB();
        $notifCols = 'id, user_id, title, message, type, icon, link, is_read, read_at, created_at';
        if ($sinceNotifId > 0) {
            $nStmt = $db->prepare("SELECT {$notifCols} FROM notifications WHERE user_id = ? AND id > ? ORDER BY id DESC LIMIT 10");
            $nStmt->execute([$userId, $sinceNotifId]);
        } else {
            $nStmt = $db->prepare("SELECT {$notifCols} FROM notifications WHERE user_id = ? AND created_at > ? ORDER BY id DESC LIMIT 10");
            $nStmt->execute([$userId, $sinceTime]);
        }
        $newNotifs = $nStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($newNotifs as &$n) {
            $n['time_ago'] = timeAgo((string)$n['created_at']);
        }
        unset($n);
        return $newNotifs;
    }

    /**
     * Collect role-specific KPI metrics and live timeline events for /sync.
     *
     * @param array<string, mixed>|null $recruiterKycState
     * @return array{events: array<int, array<string, mixed>>, metrics: array<string, mixed>}
     */
    public static function collectRolePayload(
        string $userRole,
        int $userId,
        string $sinceTime,
        int $contextJobId,
        bool $includeMetrics,
        ?array $recruiterKycState,
        bool $kycChanged
    ): array {
        $db = getDB();
        $events = [];
        $metrics = [];

        if ($userRole === ROLE_RECRUITER) {
            if ($includeMetrics) {
                $metrics = Cache::remember('rec_kpi_' . $userId, 15, static function () use ($db, $userId, $recruiterKycState): array {
                    $recMetricsStmt = $db->prepare("
                        SELECT 
                            COUNT(DISTINCT j.id) as total_jobs,
                            COUNT(DISTINCT CASE WHEN j.status = 'active' THEN j.id END) as active_jobs,
                            COUNT(DISTINCT CASE WHEN a.deleted_at IS NULL THEN a.id END) as total_apps
                        FROM jobs j
                        LEFT JOIN job_applications a ON j.id = a.job_id AND a.deleted_at IS NULL
                        WHERE j.recruiter_id = ? AND j.deleted_at IS NULL AND j.status != 'deleted'
                    ");
                    $recMetricsStmt->execute([$userId]);
                    $recM = $recMetricsStmt->fetch(PDO::FETCH_ASSOC) ?: ['total_jobs' => 0, 'active_jobs' => 0, 'total_apps' => 0];
                    $totalJobs = (int)($recM['total_jobs'] ?? 0);
                    $activeJobs = (int)($recM['active_jobs'] ?? 0);
                    $totalApps = (int)($recM['total_apps'] ?? 0);

                    $m = [
                        'total_jobs'          => $totalJobs,
                        'active_jobs'         => $activeJobs,
                        'total_apps'          => $totalApps,
                        'pending_paused_jobs' => max(0, $totalJobs - $activeJobs),
                    ];
                    if ($recruiterKycState) {
                        $m['kyc_status'] = $recruiterKycState['overall_status'];
                        $m['is_verified'] = $recruiterKycState['is_verified'];
                    }
                    return $m;
                });
                if (!is_array($metrics)) {
                    $metrics = [];
                }
            }

            if ($kycChanged && $recruiterKycState !== null) {
                $events[] = array_merge(['type' => 'kyc_updated'], $recruiterKycState);
                if ($recruiterKycState['overall_status'] === 'approved') {
                    $events[] = [
                        'type'       => 'company_verified',
                        'message'    => 'Your KYC and company account have been verified and approved!',
                        'kyc_status' => 'approved',
                    ];
                }
            }

            $appQuery = '
                SELECT a.id as application_id, a.job_id, a.jobseeker_id as candidate_id, a.status, a.applied_at,
                       j.title as job_title, u.full_name as candidate_name, u.email as candidate_email,
                       u.mobile as candidate_mobile, u.profile_photo,
                       p.current_company, p.current_designation, p.total_experience_years
                FROM job_applications a
                JOIN jobs j ON a.job_id = j.id
                JOIN users u ON a.jobseeker_id = u.id
                LEFT JOIN jobseeker_profiles p ON u.id = p.user_id
                WHERE j.recruiter_id = :rid 
                  AND j.deleted_at IS NULL AND a.deleted_at IS NULL AND u.deleted_at IS NULL
                  AND a.applied_at > :since
            ';
            $params = ['rid' => $userId, 'since' => $sinceTime];
            if ($contextJobId > 0) {
                $appQuery .= ' AND j.id = :jid';
                $params['jid'] = $contextJobId;
            }
            $appQuery .= ' ORDER BY a.applied_at DESC LIMIT 10';
            $appStmt = $db->prepare($appQuery);
            $appStmt->execute($params);
            foreach ($appStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $app) {
                $events[] = [
                    'type'             => 'new_application',
                    'application_id'   => (int)$app['application_id'],
                    'candidate_id'     => (int)$app['candidate_id'],
                    'job_id'           => (int)$app['job_id'],
                    'job_title'        => $app['job_title'],
                    'candidate_name'   => $app['candidate_name'],
                    'candidate_email'  => $app['candidate_email'],
                    'candidate_mobile' => !empty($app['candidate_mobile']) ? Crypto::decryptField((string)$app['candidate_mobile'], 'users.mobile', false) : $app['candidate_mobile'],
                    'profile_photo'    => $app['profile_photo'] ? asset('uploads/' . $app['profile_photo']) : null,
                    'initials'         => getInitials((string)$app['candidate_name']),
                    'designation'      => $app['current_designation'] ?: 'Fresh Graduate',
                    'company'          => $app['current_company'] ?: '',
                    'experience'       => $app['total_experience_years'] ?: '0',
                    'status'           => $app['status'],
                    'status_label'     => statusLabel((string)$app['status']),
                    'status_class'     => statusBadgeClass((string)$app['status']),
                    'applied_at'       => date('d M Y', (int)strtotime((string)$app['applied_at'])),
                    'time_ago'         => timeAgo((string)$app['applied_at']),
                    'details_url'      => url('/recruiter/applicants/' . $app['job_id']),
                ];
            }
        } elseif ($userRole === ROLE_JOBSEEKER) {
            if ($includeMetrics) {
                $metrics = Cache::remember('seeker_kpi_' . $userId, 15, static function () use ($db, $userId): array {
                    $seekerMetricsStmt = $db->prepare("
                        SELECT 
                            COUNT(*) as total_applied,
                            SUM(CASE WHEN status IN ('shortlisted', 'interview') THEN 1 ELSE 0 END) as shortlisted,
                            SUM(CASE WHEN status = 'under_review' THEN 1 ELSE 0 END) as under_review
                        FROM job_applications 
                        WHERE jobseeker_id = ? AND deleted_at IS NULL
                    ");
                    $seekerMetricsStmt->execute([$userId]);
                    $seekM = $seekerMetricsStmt->fetch(PDO::FETCH_ASSOC) ?: ['total_applied' => 0, 'shortlisted' => 0, 'under_review' => 0];
                    return [
                        'total_applied' => (int)($seekM['total_applied'] ?? 0),
                        'shortlisted'   => (int)($seekM['shortlisted'] ?? 0),
                        'under_review'  => (int)($seekM['under_review'] ?? 0),
                    ];
                });
                if (!is_array($metrics)) {
                    $metrics = [];
                }
            }

            $statusStmt = $db->prepare('
                SELECT h.id as history_id, h.application_id, h.to_status, h.changed_at,
                       j.id as job_id, j.title as job_title, c.name as company_name, c.logo_path as company_logo
                FROM application_status_history h
                JOIN job_applications a ON h.application_id = a.id
                JOIN jobs j ON a.job_id = j.id
                LEFT JOIN companies c ON j.company_id = c.id
                WHERE a.jobseeker_id = :sid AND a.deleted_at IS NULL AND h.changed_at > :since
                ORDER BY h.changed_at DESC LIMIT 10
            ');
            $statusStmt->execute(['sid' => $userId, 'since' => $sinceTime]);
            foreach ($statusStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $sc) {
                $events[] = [
                    'type'           => 'status_changed',
                    'application_id' => (int)$sc['application_id'],
                    'job_id'         => (int)$sc['job_id'],
                    'job_title'      => $sc['job_title'],
                    'company_name'   => $sc['company_name'] ?: 'Company',
                    'status'         => $sc['to_status'],
                    'status_label'   => statusLabel((string)$sc['to_status']),
                    'status_class'   => statusBadgeClass((string)$sc['to_status']),
                    'notes'          => '',
                    'changed_at'     => $sc['changed_at'],
                ];
            }

            $intStmt = $db->prepare('
                SELECT i.id as interview_id, i.application_id, i.interview_date, i.interview_time,
                       i.type as interview_type, i.location as interview_location, i.meeting_link, i.room_token,
                       i.notes as interview_notes, i.status as interview_status, i.created_at,
                       j.id as job_id, j.title as job_title, c.name as company_name
                FROM interview_schedules i
                JOIN job_applications a ON i.application_id = a.id
                JOIN jobs j ON a.job_id = j.id
                LEFT JOIN companies c ON j.company_id = c.id
                WHERE a.jobseeker_id = :sid AND i.created_at > :since
                ORDER BY i.created_at DESC LIMIT 5
            ');
            $intStmt->execute(['sid' => $userId, 'since' => $sinceTime]);
            foreach ($intStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $iv) {
                $events[] = [
                    'type'                 => 'interview_scheduled',
                    'interview_id'         => (int)$iv['interview_id'],
                    'application_id'       => (int)$iv['application_id'],
                    'job_id'               => (int)$iv['job_id'],
                    'job_title'            => $iv['job_title'],
                    'company_name'         => $iv['company_name'] ?: 'Company',
                    'date'                 => date('d M Y', (int)strtotime((string)$iv['interview_date'])),
                    'time'                 => date('h:i A', (int)strtotime((string)$iv['interview_time'])),
                    'interview_type'       => $iv['interview_type'],
                    'interview_type_label' => ucfirst(str_replace('_', ' ', (string)$iv['interview_type'])),
                    'location'             => $iv['interview_location'] ?: '',
                    'meeting_link'         => $iv['meeting_link'] ?: '',
                    'room_token'           => $iv['room_token'] ?: '',
                    'notes'                => $iv['interview_notes'] ?: '',
                ];
            }

            $pvStmt = $db->prepare('
                SELECT pv.id, pv.viewed_at, u.full_name as viewer_name, c.name as company_name
                FROM profile_views pv
                JOIN users u ON pv.viewer_id = u.id
                LEFT JOIN recruiter_profiles rp ON u.id = rp.user_id
                LEFT JOIN companies c ON rp.company_id = c.id
                WHERE pv.profile_user_id = :uid AND pv.viewed_at > :since
                ORDER BY pv.viewed_at DESC LIMIT 5
            ');
            $pvStmt->execute(['uid' => $userId, 'since' => $sinceTime]);
            foreach ($pvStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $pv) {
                $events[] = [
                    'type'         => 'profile_viewed',
                    'viewer_name'  => $pv['viewer_name'],
                    'company_name' => $pv['company_name'] ?: 'A Recruiter',
                    'viewed_at'    => $pv['viewed_at'],
                    'time_ago'     => timeAgo((string)$pv['viewed_at']),
                ];
            }
        } elseif ($userRole === ROLE_ADMIN) {
            if ($includeMetrics) {
                $metrics = Cache::remember('admin_kpi_metrics', 5, static function () use ($db): array {
                    $userStats = $db->query("
                        SELECT 
                            COUNT(*) as total_users,
                            SUM(CASE WHEN role = 'jobseeker' THEN 1 ELSE 0 END) as total_seekers,
                            SUM(CASE WHEN role = 'recruiter' THEN 1 ELSE 0 END) as total_recruiters
                        FROM users WHERE status != 'deleted'
                    ")->fetch(PDO::FETCH_ASSOC) ?: [];

                    $jobStats = $db->query("
                        SELECT 
                            COUNT(*) as total_jobs,
                            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_jobs,
                            SUM(CASE WHEN status = 'pending_review' THEN 1 ELSE 0 END) as pending_jobs
                        FROM jobs
                        WHERE deleted_at IS NULL AND status NOT IN ('deleted', 'removed')
                    ")->fetch(PDO::FETCH_ASSOC) ?: [];

                    return [
                        'total_users'      => (int)($userStats['total_users'] ?? 0),
                        'total_seekers'    => (int)($userStats['total_seekers'] ?? 0),
                        'total_recruiters' => (int)($userStats['total_recruiters'] ?? 0),
                        'total_jobs'       => (int)($jobStats['total_jobs'] ?? 0),
                        'active_jobs'      => (int)($jobStats['active_jobs'] ?? 0),
                        'pending_jobs'     => (int)($jobStats['pending_jobs'] ?? 0),
                        'total_apps'       => (int)$db->query('SELECT COUNT(*) FROM job_applications WHERE deleted_at IS NULL')->fetchColumn(),
                        'pending_kyc'      => (int)$db->query('SELECT COUNT(*) FROM companies WHERE is_verified = 0 AND deleted_at IS NULL')->fetchColumn(),
                        'open_fraud'       => (int)$db->query("SELECT COUNT(*) FROM fraud_reports WHERE status = 'open'")->fetchColumn(),
                        'total_hires'      => (int)$db->query("SELECT COUNT(*) FROM hiring_records WHERE status IN ('hired', 'joined')")->fetchColumn(),
                        'gross_revenue'    => (float)$db->query("SELECT COALESCE(SUM(amount), 0.00) FROM payments WHERE status IN ('paid', 'success', 'refunded', 'refund_pending', 'refund_failed')")->fetchColumn(),
                        'open_tickets'     => (int)$db->query("SELECT COUNT(*) FROM contact_messages WHERE status IN ('new', 'open')")->fetchColumn(),
                        'pending_ads'      => (int)$db->query("SELECT COUNT(*) FROM ad_bookings WHERE status = 'paid_pending_review'")->fetchColumn(),
                    ];
                });
                if (!is_array($metrics)) {
                    $metrics = [];
                }
            }

            $regStmt = $db->prepare('SELECT id, full_name, email, role, status, created_at FROM users WHERE created_at > :since ORDER BY id DESC LIMIT 10');
            $regStmt->execute(['since' => $sinceTime]);
            foreach ($regStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $nu) {
                $events[] = [
                    'type'         => 'user_registered',
                    'user_id'      => (int)$nu['id'],
                    'full_name'    => $nu['full_name'],
                    'email'        => $nu['email'],
                    'role'         => $nu['role'],
                    'role_label'   => ucfirst((string)$nu['role']),
                    'status'       => $nu['status'],
                    'status_label' => ucfirst((string)$nu['status']),
                    'status_class' => statusBadgeClass((string)$nu['status']),
                    'created_at'   => $nu['created_at'],
                    'time_ago'     => timeAgo((string)$nu['created_at']),
                ];
            }

            $actStmt = $db->prepare('
                SELECT l.id, l.user_id, l.action, l.description, l.ip_address, l.created_at,
                       u.full_name as user_name, u.email as user_email, u.role as user_role
                FROM activity_log l
                LEFT JOIN users u ON l.user_id = u.id
                WHERE l.created_at > :since
                ORDER BY l.id DESC LIMIT 15
            ');
            $actStmt->execute(['since' => $sinceTime]);
            foreach ($actStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $log) {
                $action = (string)$log['action'];
                $events[] = [
                    'type'             => 'new_activity_log',
                    'log_id'           => (int)$log['id'],
                    'user_id'          => (int)$log['user_id'],
                    'user_name'        => $log['user_name'] ?: 'System / Guest',
                    'user_email'       => $log['user_email'] ?: '',
                    'user_role'        => $log['user_role'] ?: '',
                    'action'           => $action,
                    'is_security_flag' => (str_contains($action, 'access_denied') || str_contains($action, 'blocked')),
                    'description'      => $log['description'],
                    'ip_address'       => $log['ip_address'],
                    'created_at'       => $log['created_at'],
                    'time_ago'         => timeAgo((string)$log['created_at']),
                ];

                if (in_array($action, ['owner_document_submitted', 'company_document_submitted'], true)) {
                    $events[] = [
                        'type'        => 'new_kyc_submission',
                        'user_id'     => (int)$log['user_id'],
                        'user_name'   => $log['user_name'] ?: 'A recruiter',
                        'description' => $log['description'],
                        'created_at'  => $log['created_at'],
                        'time_ago'    => timeAgo((string)$log['created_at']),
                    ];
                }
            }

            $jobStmt = $db->prepare('
                SELECT j.id, j.title, j.status, j.created_at, c.name as company_name
                FROM jobs j
                LEFT JOIN companies c ON j.company_id = c.id
                WHERE j.created_at > :since
                ORDER BY j.id DESC LIMIT 10
            ');
            $jobStmt->execute(['since' => $sinceTime]);
            foreach ($jobStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $nj) {
                $events[] = [
                    'type'         => 'new_job_posted',
                    'job_id'       => (int)$nj['id'],
                    'title'        => $nj['title'],
                    'company_name' => $nj['company_name'] ?: 'Company',
                    'status'       => $nj['status'],
                    'status_label' => statusLabel((string)$nj['status']),
                    'status_class' => statusBadgeClass((string)$nj['status']),
                    'created_at'   => $nj['created_at'],
                    'time_ago'     => timeAgo((string)$nj['created_at']),
                ];
            }

            $ticketStmt = $db->prepare('
                SELECT id, name, email, phone, subject, message, ticket_type, priority, status, created_at
                FROM contact_messages
                WHERE created_at > :since
                ORDER BY id DESC LIMIT 10
            ');
            $ticketStmt->execute(['since' => $sinceTime]);
            foreach ($ticketStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $nt) {
                $events[] = [
                    'type'        => 'new_contact_message',
                    'id'          => (int)$nt['id'],
                    'name'        => $nt['name'],
                    'email'       => $nt['email'],
                    'phone'       => $nt['phone'] ?? '',
                    'subject'     => $nt['subject'],
                    'message'     => $nt['message'],
                    'ticket_type' => $nt['ticket_type'] ?? 'inquiry',
                    'priority'    => $nt['priority'] ?? 'medium',
                    'status'      => $nt['status'] ?? 'new',
                    'created_at'  => date('d M Y H:i', (int)strtotime((string)$nt['created_at'])),
                    'time_ago'    => timeAgo((string)$nt['created_at']),
                ];
            }
        }

        return [
            'events'  => $events,
            'metrics' => $metrics,
        ];
    }

    /**
     * Fetch new conversation messages newer than $sinceMsgId.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function fetchNewMessages(int $userId, int $sinceMsgId): array {
        $db = getDB();
        $msgStmt = $db->prepare('
            SELECT id, conversation_id, sender_id, body, created_at, sender_name FROM (
                SELECT m.id, m.conversation_id, m.sender_id, m.body, m.created_at, u.full_name as sender_name
                FROM conversations c
                JOIN messages m ON m.conversation_id = c.id
                JOIN users u ON m.sender_id = u.id
                WHERE c.seeker_id = :uid_s AND m.sender_id != :uid_s2 AND m.id > :since_s
                UNION
                SELECT m.id, m.conversation_id, m.sender_id, m.body, m.created_at, u.full_name as sender_name
                FROM conversations c
                JOIN messages m ON m.conversation_id = c.id
                JOIN users u ON m.sender_id = u.id
                WHERE c.recruiter_id = :uid_r AND m.sender_id != :uid_r2 AND m.id > :since_r
            ) recent_msgs
            ORDER BY id DESC LIMIT 10
        ');
        $msgStmt->execute([
            'uid_s'   => $userId,
            'uid_s2'  => $userId,
            'since_s' => $sinceMsgId,
            'uid_r'   => $userId,
            'uid_r2'  => $userId,
            'since_r' => $sinceMsgId,
        ]);

        $events = [];
        foreach ($msgStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $nm) {
            $senderName = (string)($nm['sender_name'] ?: 'U');
            $body = (string)$nm['body'];
            $events[] = [
                'type'            => 'new_message',
                'message_id'      => (int)$nm['id'],
                'conversation_id' => (int)$nm['conversation_id'],
                'sender_id'       => (int)$nm['sender_id'],
                'sender_name'     => $senderName,
                'sender_initials' => getInitials($senderName),
                'body'            => mb_strimwidth($body, 0, 100, '...'),
                'full_body'       => $body,
                'created_at'      => $nm['created_at'],
                'time_ago'        => timeAgo((string)$nm['created_at']),
                'url'             => url('/messages/' . $nm['conversation_id']),
            ];
        }
        return $events;
    }

    /**
     * Prepare hoisted PDO statements for the SSE notification loop.
     *
     * @return array{status: \PDOStatement, fingerprint: \PDOStatement, items: \PDOStatement}
     */
    public static function prepareSseStatements(): array {
        $db = getDB();
        return [
            'status'      => $db->prepare('SELECT status FROM users WHERE id = ?'),
            'fingerprint' => $db->prepare('
                SELECT COALESCE(MAX(id), 0) as max_id,
                       COUNT(CASE WHEN is_read = 0 THEN 1 END) as unread_count
                FROM notifications WHERE user_id = ?
            '),
            'items'       => $db->prepare('
                SELECT id, user_id, title, message, type, icon, link, is_read, read_at, created_at FROM notifications 
                WHERE user_id = ? AND id > ? 
                ORDER BY id DESC LIMIT 5
            '),
        ];
    }

    /**
     * Execute one SSE poll cycle using hoisted statements.
     *
     * @param array{status: \PDOStatement, fingerprint: \PDOStatement, items: \PDOStatement} $stmts
     * @return array{suspended: bool, changed: bool, maxId: int, unreadCount: int, items: array<int, array<string, mixed>>}
     */
    public static function pollSseTick(array $stmts, int $userId, int $lastNotifId, int $lastUnreadCount): array {
        $stmts['status']->execute([$userId]);
        $userStatus = $stmts['status']->fetchColumn();
        if ($userStatus !== 'active') {
            return [
                'suspended'   => true,
                'changed'     => false,
                'maxId'       => $lastNotifId,
                'unreadCount' => $lastUnreadCount,
                'items'       => [],
            ];
        }

        $stmts['fingerprint']->execute([$userId]);
        $summary = $stmts['fingerprint']->fetch(PDO::FETCH_ASSOC) ?: ['max_id' => 0, 'unread_count' => 0];
        $currentMaxId = (int)$summary['max_id'];
        $currentUnread = (int)$summary['unread_count'];

        if ($currentMaxId <= $lastNotifId && $currentUnread === $lastUnreadCount) {
            return [
                'suspended'   => false,
                'changed'     => false,
                'maxId'       => $lastNotifId,
                'unreadCount' => $lastUnreadCount,
                'items'       => [],
            ];
        }

        $newItems = [];
        if ($currentMaxId > $lastNotifId) {
            $stmts['items']->execute([$userId, $lastNotifId]);
            $newItems = $stmts['items']->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($newItems as &$item) {
                $item['time_ago'] = timeAgo((string)$item['created_at']);
            }
            unset($item);
        }

        return [
            'suspended'   => false,
            'changed'     => true,
            'maxId'       => $currentMaxId,
            'unreadCount' => $currentUnread,
            'items'       => $newItems,
        ];
    }
}
