<?php
/**
 * NexHire - Notification Service
 * Domain service managing in-app notifications, unread counters,
 * user preferences, and real-time SSE dispatching.
 */
class NotificationService {

    protected Notification $notificationModel;
    protected PDO $db;

    public function __construct() {
        $this->notificationModel = new Notification();
        $this->db = getDB();
    }

    /**
     * Send in-app notification with preference check
     */
    public function send(int $userId, string $title, string $message, string $type = 'info', string $actionUrl = '', string $icon = 'fa-bell'): int {
        // Verify user preferences allow this notification type
        if (!$this->isPreferenceEnabled($userId, $type)) {
            return 0;
        }

        $id = $this->notificationModel->send($userId, $title, $message, $type, $actionUrl, $icon);

        // Notify real-time SSE channel via Redis / cache if configured
        if ($id > 0 && class_exists('RedisClient')) {
            try {
                if (RedisClient::isAvailable()) {
                    RedisClient::publish("user_notifications_{$userId}", json_encode([
                        'id'         => $id,
                        'title'      => $title,
                        'message'    => $message,
                        'type'       => $type,
                        'action_url' => $actionUrl,
                        'created_at' => date('Y-m-d H:i:s')
                    ]));
                }
            } catch (\Throwable $e) {
                error_log("NotificationService: Redis publish error: " . $e->getMessage());
            }
        }

        return $id;
    }

    /**
     * Mark single notification as read
     */
    public function markAsRead(int $id, int $userId): bool {
        return $this->notificationModel->markAsRead($id, $userId);
    }

    /**
     * Mark all notifications for user as read
     */
    public function markAllAsRead(int $userId): bool {
        return $this->notificationModel->markAllAsRead($userId);
    }

    /**
     * Get count of unread notifications
     */
    public function getUnreadCount(int $userId): int {
        return $this->notificationModel->unreadCount($userId);
    }

    /**
     * Get paginated notifications for user
     */
    public function getUserNotifications(int $userId, int $page = 1, int $limit = 20): array {
        return $this->notificationModel->getForUser($userId, $limit);
    }

    /**
     * Check if user has opted-in for notification category using real profile preference JSON
     */
    public function isPreferenceEnabled(int $userId, string $notificationType): bool {
        try {
            $stmt = $this->db->prepare("
                SELECT u.role,
                       jp.notification_preferences AS jp_prefs,
                       rp.notification_preferences AS rp_prefs
                FROM users u
                LEFT JOIN jobseeker_profiles jp ON jp.user_id = u.id
                LEFT JOIN recruiter_profiles rp ON rp.user_id = u.id
                WHERE u.id = :uid
                LIMIT 1
            ");
            $stmt->execute(['uid' => $userId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                return true;
            }

            $role = strtolower((string)($row['role'] ?? ''));
            $rawPrefs = ($role === 'recruiter')
                ? ($row['rp_prefs'] ?? $row['jp_prefs'] ?? '')
                : ($row['jp_prefs'] ?? $row['rp_prefs'] ?? '');

            if (!is_string($rawPrefs) || trim($rawPrefs) === '') {
                return true;
            }

            $decoded = json_decode($rawPrefs, true);
            if (!is_array($decoded)) {
                return true;
            }

            $type = strtolower(trim($notificationType));
            if (array_key_exists($type, $decoded)) {
                return !empty($decoded[$type]);
            }

            $prefKey = match ($type) {
                'new_application', 'application', 'application_received', 'applicant'
                    => ($role === 'recruiter' ? 'email_new_application' : 'email_apps'),
                'application_submitted', 'application_status', 'application_update', 'shortlisted', 'rejected', 'interview', 'interview_scheduled', 'hired'
                    => 'email_apps',
                'job_alert', 'job_match', 'jobs', 'job_recommendation'
                    => 'email_jobs',
                'marketing', 'newsletter', 'promo', 'promotions', 'recommendation'
                    => 'email_marketing',
                'daily_digest', 'digest', 'weekly_digest'
                    => 'email_daily_digest',
                default => null,
            };

            if ($prefKey === null) {
                return true;
            }
            if (array_key_exists($prefKey, $decoded)) {
                return !empty($decoded[$prefKey]);
            }
            // Marketing preferences opt-in only when explicitly enabled
            if ($prefKey === 'email_marketing') {
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            error_log("NotificationService::isPreferenceEnabled error for user {$userId}: " . $e->getMessage());
            return true;
        }
    }
}
