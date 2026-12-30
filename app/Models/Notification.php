<?php
/**
 * NexHire - Notification Model
 */
class Notification extends Model {
    protected string $table = 'notifications';
    
    protected array $fillable = [
        'user_id',
        'title',
        'message',
        'type',
        'icon',
        'link',
        'is_read',
        'read_at',
    ];
    
    public function send(int $userId, string $title, string $message, string $type = 'system', string $link = '', string $icon = ''): int {
        // BUG-A18-02: Deduplicate identical unread notifications within a 60-second window
        if ($userId > 0) {
            $dedupParams = [
                'uid'     => $userId,
                'type'    => $type,
                'title'   => $title,
                'message' => $message,
            ];
            if ($link === '') {
                $linkClause = "(link IS NULL OR link = '')";
            } else {
                $linkClause = "link = :link";
                $dedupParams['link'] = $link;
            }
            $dedupStmt = $this->db->prepare(
                "SELECT id FROM {$this->table}
                 WHERE user_id = :uid
                   AND is_read = 0
                   AND type = :type
                   AND title = :title
                   AND message = :message
                   AND {$linkClause}
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                 ORDER BY id DESC
                 LIMIT 1"
            );
            $dedupStmt->execute($dedupParams);
            $existingId = $dedupStmt->fetchColumn();
            if ($existingId !== false && (int) $existingId > 0) {
                return (int) $existingId;
            }
        }

        $id = $this->create([
            'user_id' => $userId, 'title' => $title, 'message' => $message,
            'type' => $type, 'link' => $link, 'icon' => $icon ?: 'fa-bell',
        ]);
        if ($userId > 0 && class_exists('Cache')) {
            Cache::forget('notif_sync_fp_' . $userId);
        }
        if ($id > 0 && $userId > 0 && PHP_SAPI !== 'cli' && !defined('NEXHIRE_TESTING')) {
            try {
                if (class_exists('WebPushService') || file_exists(dirname(__DIR__) . '/Services/WebPushService.php')) {
                    require_once dirname(__DIR__) . '/Services/WebPushService.php';
                    WebPushService::sendToUser($userId, $title, $message, $link, $type);
                }
            } catch (\Throwable $e) {
                error_log('Notification WebPush dispatch skipped: ' . $e->getMessage());
            }
        }
        return (int) $id;
    }
    
    public function getForUser(int $userId, int $limit = 20): array {
        $limit = max(1, (int) $limit);
        $stmt = $this->db->prepare("SELECT id, user_id, title, message, type, icon, link, is_read, read_at, created_at FROM notifications WHERE user_id = :uid ORDER BY created_at DESC LIMIT :lim");
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
    
    public function unreadCount(int $userId): int {
        return $this->count("user_id = :uid AND is_read = 0", ['uid' => $userId]);
    }
    
    public function markRead(int $id, int $userId): bool {
        $ok = $this->execute(
            "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = :id AND user_id = :uid",
            ['id' => $id, 'uid' => $userId]
        );
        if ($userId > 0 && class_exists('Cache')) {
            Cache::forget('notif_sync_fp_' . $userId);
        }
        return $ok;
    }

    public function markAsRead(int $id, int $userId): bool {
        return $this->markRead($id, $userId);
    }
    
    public function markAllRead(int $userId): bool {
        $ok = $this->execute(
            "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = :uid AND is_read = 0",
            ['uid' => $userId]
        );
        if ($userId > 0 && class_exists('Cache')) {
            Cache::forget('notif_sync_fp_' . $userId);
        }
        return $ok;
    }

    public function markAllAsRead(int $userId): bool {
        return $this->markAllRead($userId);
    }
    
    /**
     * Send a notification to all active admin users.
     */
    public function sendToAdmins(string $title, string $message, string $type = 'system', string $link = '', string $icon = ''): void {
        $db = getDB();
        $admins = $db->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();
        foreach ($admins as $admin) {
            $this->send((int) $admin['id'], $title, $message, $type, $link, $icon);
        }
    }
}
