<?php
class NotificationController extends Controller {
    public function index(): void {
        $this->requireAuth();
        $notifications = (new Notification())->getForUser(Session::userId(), 50);
        $this->view('notifications.index', ['pageTitle' => 'Notifications', 'notifications' => $notifications], 'dashboard');
    }
    
    public function unreadCount(): void {
        $this->requireAuth();
        $count = (new Notification())->unreadCount(Session::userId());
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $this->json(['count' => $count], 200, [
            'Cache-Control' => 'private, max-age=15, stale-while-revalidate=30'
        ]);
    }
    
    public function getRecent(): void {
        $this->requireAuth();
        $userId = Session::userId();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $notifications = (new Notification())->getForUser($userId, 10);
        $pruned = [];
        foreach ($notifications as $n) {
            $pruned[] = [
                'id'         => (int)$n['id'],
                'type'       => $n['type'] ?? 'info',
                'title'      => $n['title'] ?? '',
                'message'    => $n['message'] ?? '',
                'link'       => $n['link'] ?? '',
                'is_read'    => (bool)($n['is_read'] ?? false),
                'created_at' => $n['created_at'],
                'time_ago'   => timeAgo($n['created_at'])
            ];
        }
        $this->json(['notifications' => $pruned]);
    }
    
    public function markRead(string $id): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();
        (new Notification())->markRead((int) $id, $userId);
        Cache::forget('notif_sync_fp_' . $userId);
        if ($this->isAjax()) { $this->json(['success' => true, 'message' => 'Notification marked as read.']); return; }
        $this->flash('success', 'Notification marked as read.');
        $this->back();
    }
    
    public function markAllRead(): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();
        (new Notification())->markAllRead($userId);
        Cache::forget('notif_sync_fp_' . $userId);
        if ($this->isAjax()) { $this->json(['success' => true, 'message' => 'All notifications marked as read.']); return; }
        $this->flash('success', 'All notifications marked as read.');
        $this->redirect(url('/notifications'));
    }

    public function dismiss(string $id): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();
        $notifId = (int) $id;

        $count = \App\Services\RealtimeSyncService::dismissNotification($notifId, $userId);
        $this->json(['success' => true, 'unread_count' => $count, 'message' => 'Notification dismissed.']);
    }

    public function sync(): void {
        // Real-time sync must evaluate live account status/session_version without stale cache lag
        self::clearCachedCurrentUser();
        $this->requireAuth();
        if (!Session::isLoggedIn()) return;
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();
        $userRole = (string) (Session::userRole() ?: Session::get('user_role') ?: Session::get('role'));

        // 1. Live Session and Account Health Check
        $currentUser = $this->currentUser();

        if (!$currentUser || in_array($currentUser['status'], ['suspended', 'banned', 'deleted'], true)) {
            $this->json([
                'success' => false,
                'account_suspended' => true,
                'message' => 'Your account access has been revoked or suspended.'
            ], 403);
            return;
        }

        // Check if admin has disabled real-time sync globally
        if (getSetting('realtime_sync_enabled', '1') === '0') {
            $this->json([
                'success' => false,
                'realtime_disabled' => true,
                'message' => 'Real-time synchronization is temporarily disabled by administrator.'
            ]);
            return;
        }

        // Role synchronization check
        $roleChanged = false;
        if ($currentUser['role'] !== $userRole) {
            $roleChanged = true;
            Session::set('user_role', $currentUser['role']);
            Session::set('role', $currentUser['role']);
            $userRole = (string) $currentUser['role'];
        }

        // Release session lock so other requests from this user are NEVER blocked
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $sinceNotifId = max(0, (int) ($this->input('since_notif_id') ?? 0));
        $sinceMsgId = max(0, (int) ($this->input('since_msg_id') ?? 0));
        $clientUnreadNotifs = $this->input('last_unread_notifs');
        $clientUnreadMsgs = $this->input('last_unread_msgs');
        $lastKnownKyc = trim((string) ($this->input('last_known_kyc') ?? ''));
        $includeMetrics = in_array(strtolower((string)$this->input('include_metrics')), ['1', 'true'], true);
        $contextJobId = (int) ($this->input('job_id') ?? 0);

        $rawSinceTime = trim((string) $this->input('since_time', ''));
        $sinceTs = !empty($rawSinceTime) ? strtotime($rawSinceTime) : false;
        // Overlap by 2 seconds so 1-second MySQL DATETIME precision never misses same-second writes
        $sinceTime = $sinceTs !== false
            ? date('Y-m-d H:i:s', max(0, $sinceTs - 2))
            : date('Y-m-d H:i:s', time() - 30);

        // 1. Fast micro-cached indexed fingerprint lookup for notifications & messages (2s TTL, invalidated on writes)
        $fingerprint = \App\Services\RealtimeSyncService::getFingerprint($userId);
        $maxNotifId = $fingerprint['max_notif_id'];
        $unreadCount = $fingerprint['unread_count'];
        $maxMsgId = $fingerprint['max_msg_id'];
        $unreadMessagesCount = $fingerprint['unread_msg_count'];

        // Evaluate live recruiter KYC snapshot whenever recruiter sends last_known_kyc or requests metrics
        $recruiterKycState = null;
        $kycChanged = false;
        if ($userRole === ROLE_RECRUITER && ($lastKnownKyc !== '' || $includeMetrics)) {
            $recruiterKycState = \App\Services\RealtimeSyncService::getRecruiterKycSnapshot($userId);
            if ($recruiterKycState !== null && $lastKnownKyc !== '' && $lastKnownKyc !== $recruiterKycState['overall_status']) {
                $kycChanged = true;
            }
        }

        // FAST PATH: If nothing new, unread counts match client, and no heavy metrics/events requested, return immediately
        $isClientSynchronized = (
            !$includeMetrics &&
            !$roleChanged &&
            !$kycChanged &&
            $userRole !== ROLE_ADMIN &&
            $sinceNotifId >= $maxNotifId &&
            $sinceMsgId >= $maxMsgId &&
            ($clientUnreadNotifs === null || (int)$clientUnreadNotifs === $unreadCount) &&
            ($clientUnreadMsgs === null || (int)$clientUnreadMsgs === $unreadMessagesCount)
        );

        if ($isClientSynchronized) {
            $this->json([
                'success' => true,
                'changed' => false,
                'server_time' => date('Y-m-d H:i:s'),
                'highest_notif_id' => $maxNotifId,
                'highest_msg_id' => $maxMsgId,
                'unread_count' => $unreadCount,
                'unread_messages_count' => $unreadMessagesCount,
                'new_notifications' => [],
                'events' => [],
                'metrics' => null,
                'role_changed' => false,
                'user_role' => $userRole
            ]);
            return;
        }

        // 3. Fetch new notifications if newer exists
        $newNotifs = ($maxNotifId > $sinceNotifId || $sinceNotifId === 0)
            ? \App\Services\RealtimeSyncService::fetchNewNotifications($userId, $sinceNotifId, $sinceTime)
            : [];

        // 4. Role-specific real-time events & KPI metrics
        $rolePayload = \App\Services\RealtimeSyncService::collectRolePayload(
            $userRole,
            $userId,
            $sinceTime,
            $contextJobId,
            $includeMetrics,
            $recruiterKycState,
            $kycChanged
        );
        $events = $rolePayload['events'];
        $metrics = $rolePayload['metrics'];

        // 5. In-app messaging sync (Only query if max_msg_id indicates newer messages)
        if ($maxMsgId > $sinceMsgId) {
            $events = array_merge($events, \App\Services\RealtimeSyncService::fetchNewMessages($userId, $sinceMsgId));
        }

        $this->json([
            'success' => true,
            'server_time' => date('Y-m-d H:i:s'),
            'highest_notif_id' => $maxNotifId,
            'highest_msg_id' => $maxMsgId,
            'unread_count' => $unreadCount,
            'unread_messages_count' => $unreadMessagesCount,
            'kyc_status' => $recruiterKycState['overall_status'] ?? null,
            'new_notifications' => $newNotifs,
            'events' => $events,
            'metrics' => $metrics,
            'role_changed' => $roleChanged,
            'user_role' => $userRole
        ]);
    }

    /**
     * Server-Sent Events (SSE) stream endpoint for real-time notification updates
     * Eliminates high-frequency recurring polling HTTP handshakes
     */
    public function stream(): void {
        $this->requireAuth();
        $userId = (int) Session::userId();

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        // Disable output buffering and configure SSE headers
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');

        $lastNotifId = max(0, (int) ($this->input('last_notif_id') ?? 0));
        $lastUnreadCount = -1;

        // Send initial connected handshake
        echo "event: connected\n";
        echo "data: " . json_encode(['status' => 'connected', 'timestamp' => time()]) . "\n\n";
        flush();

        $startTime = time();
        $maxDuration = 25; // Reconnect every 25s to release PHP worker safely
        $stmts = \App\Services\RealtimeSyncService::prepareSseStatements();

        while (!connection_aborted() && (time() - $startTime) < $maxDuration) {
            $tick = \App\Services\RealtimeSyncService::pollSseTick($stmts, $userId, $lastNotifId, $lastUnreadCount);
            if ($tick['suspended']) {
                echo "event: error\n";
                echo "data: " . json_encode(['error' => 'account_suspended', 'message' => 'Account access revoked']) . "\n\n";
                flush();
                break;
            }

            if ($tick['changed']) {
                $lastNotifId = $tick['maxId'];
                $lastUnreadCount = $tick['unreadCount'];

                echo "event: notification\n";
                echo "data: " . json_encode([
                    'unread_count' => $tick['unreadCount'],
                    'highest_id' => $tick['maxId'],
                    'notifications' => $tick['items']
                ]) . "\n\n";
                flush();
            } else {
                // Heartbeat ping comment to keep connection alive
                echo ": ping\n\n";
                flush();
            }

            sleep(3);
        }

        exit(0);
    }

    /**
     * Return VAPID public key for browser PushManager subscription
     */
    public function pushVapidKey(): void {
        $this->requireAuth();
        if (class_exists('WebPushService') || file_exists(APP_PATH . '/Services/WebPushService.php')) {
            require_once APP_PATH . '/Services/WebPushService.php';
        }
        $enabled = class_exists('WebPushService') && WebPushService::isEnabled();
        $pubKey = $enabled ? WebPushService::getVapidPublicKey() : '';
        $this->json([
            'success'   => true,
            'enabled'   => $enabled && $pubKey !== '',
            'publicKey' => $pubKey,
        ]);
    }

    /**
     * Save or update authenticated user's browser Push subscription
     */
    public function pushSubscribe(): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        if (class_exists('WebPushService') || file_exists(APP_PATH . '/Services/WebPushService.php')) {
            require_once APP_PATH . '/Services/WebPushService.php';
        }
        if (!WebPushService::isEnabled()) {
            $this->json(['success' => false, 'error' => 'Web Push is disabled by administrator.'], 403);
            return;
        }
        $raw = (string)file_get_contents('php://input');
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }
        $res = WebPushService::saveSubscription(
            (int)Session::userId(),
            $payload,
            (string)($_SERVER['HTTP_USER_AGENT'] ?? '')
        );
        if (!empty($res['success']) && !empty($res['is_new'])) {
            try {
                [$welcomeTitle, $welcomeBody] = $this->resolveWelcomePushCopy();
                $res['welcome_copy'] = ['title' => $welcomeTitle, 'body' => $welcomeBody];
                $res['welcome'] = WebPushService::sendToUser(
                    (int)Session::userId(),
                    $welcomeTitle,
                    $welcomeBody,
                    url('/notifications'),
                    'info'
                );
            } catch (\Throwable $e) {
                error_log('[NotificationController::pushSubscribe Welcome Error] ' . $e->getMessage());
            }
        }
        $this->json($res, !empty($res['success']) ? 200 : 400);
    }

    /**
     * Resolve dynamic Admin-configured Web Push welcome title & body
     */
    private function resolveWelcomePushCopy(?string $titleOverride = null, ?string $bodyOverride = null): array {
        if (class_exists('WebPushService') || file_exists(APP_PATH . '/Services/WebPushService.php')) {
            require_once APP_PATH . '/Services/WebPushService.php';
        }
        if (class_exists('WebPushService')) {
            return WebPushService::getWelcomeCopy(['full_name' => (string)Session::get('user_name', '')], $titleOverride, $bodyOverride);
        }
        $siteName = function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : APP_NAME;
        return [$siteName . ' Push Alerts Active', 'Your browser is receiving real-time notifications from ' . $siteName . '.'];
    }

    /**
     * Remove authenticated user's browser Push subscription
     */
    public function pushUnsubscribe(): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        if (class_exists('WebPushService') || file_exists(APP_PATH . '/Services/WebPushService.php')) {
            require_once APP_PATH . '/Services/WebPushService.php';
        }
        $raw = (string)file_get_contents('php://input');
        $payload = json_decode($raw, true);
        $endpoint = trim((string)($payload['endpoint'] ?? $this->input('endpoint', '')));
        if ($endpoint !== '') {
            WebPushService::removeSubscription((int)Session::userId(), $endpoint);
        }
        $this->json(['success' => true]);
    }

    /**
     * Send test Web Push notification to current user's active devices
     */
    public function pushTest(): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        if (class_exists('WebPushService') || file_exists(APP_PATH . '/Services/WebPushService.php')) {
            require_once APP_PATH . '/Services/WebPushService.php';
        }
        $titleOverride = null;
        $bodyOverride  = null;
        if (Session::isRole(ROLE_ADMIN)) {
            $raw = (string)file_get_contents('php://input');
            $jsonIn = json_decode($raw, true);
            $t = trim((string)($jsonIn['title'] ?? $this->input('title', '')));
            $b = trim((string)($jsonIn['body']  ?? $this->input('body', '')));
            if ($t !== '') $titleOverride = mb_substr(strip_tags($t), 0, 140);
            if ($b !== '') $bodyOverride  = mb_substr(strip_tags($b), 0, 320);
        }

        [$welcomeTitle, $welcomeBody] = $this->resolveWelcomePushCopy($titleOverride, $bodyOverride);
        $res = WebPushService::sendToUser(
            (int)Session::userId(),
            $welcomeTitle,
            $welcomeBody,
            url('/notifications'),
            'info'
        );
        $sentCount = (int)($res['sent'] ?? 0);
        $msg = $sentCount > 0
            ? "Test push dispatched to {$sentCount} active subscription(s)."
            : (!empty($res['error']) ? (string)$res['error'] : 'No active browser push subscription found on your account yet. Click "Enable Push" in the bell menu first.');

        $this->json([
            'success'      => true,
            'message'      => $msg,
            'welcome_copy' => ['title' => $welcomeTitle, 'body' => $welcomeBody],
            'delivery'     => $res,
        ]);
    }
}


