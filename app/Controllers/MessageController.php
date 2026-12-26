<?php
/**
 * NexHire - Message Controller
 * Phase 3.6 - In-app Messaging between Seeker & Recruiter
 * Hardened with Relationship Gating, Anti-Spam, XSS Sanitization,
 * Inbox Archiving & Deletion, and Strict IDOR Access Controls.
 */
class MessageController extends Controller {

    public function index(): void {
        $this->requireAuth();
        $userId = (int) Session::userId();
        $role = (string) Session::get('user_role');
        $filter = (string) $this->input('filter', 'inbox');
        $isArchived = ($filter === 'archived');

        $page = max(1, (int)$this->input('page', 1));
        $perPage = min(100, max(1, (int)$this->input('per_page', 50)));

        $inbox = \App\Services\MessagingService::getInbox($userId, $role, $isArchived, $page, $perPage);
        $conversations = $inbox['conversations'];
        $totalUnread = $inbox['totalUnread'];

        if ($this->isAjax()) {
            $this->json([
                'success'       => true,
                'conversations' => $conversations,
                'total_unread'  => $totalUnread,
                'filter'        => $filter,
                'page'          => $page,
                'per_page'      => $perPage
            ]);
            return;
        }

        $this->view('shared.messages', [
            'pageTitle'     => 'Messages',
            'conversations' => $conversations,
            'activeConvId'  => null,
            'messages'      => [],
            'totalUnread'   => $totalUnread,
            'currentFilter' => $filter,
        ], 'dashboard');
    }

    public function conversation(string $convId): void {
        $this->requireAuth();
        $userId = (int) Session::userId();
        $convId = (int) $convId;

        if ($convId <= 0) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Invalid conversation ID.'], 404);
                return;
            }
            $this->flash('error', 'Conversation not found.');
            $this->redirect(url('/messages'));
            return;
        }

        $beforeId = max(0, (int)($this->input('before_id') ?? 0));
        $limit = min(100, max(1, (int)($this->input('limit', 100))));
        $isAjax = $this->isAjax();

        $data = \App\Services\MessagingService::openConversation(
            $convId,
            $userId,
            (string) Session::get('user_role'),
            $beforeId,
            $limit,
            !$isAjax
        );

        if ($data === null) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Conversation not found.'], 404);
                return;
            }
            $this->flash('error', 'Conversation not found.');
            $this->redirect(url('/messages'));
            return;
        }

        if ($isAjax) {
            $this->json([
                'success'             => true,
                'conversation'        => $data['conversation'],
                'messages'            => $data['messages'],
                'has_more'            => $data['hasMore'],
                'next_cursor'         => $data['nextCursor'],
                'is_recipient_active' => $data['isRecipientActive'],
                'is_blocked'          => $data['isBlocked']
            ]);
            return;
        }

        $this->view('shared.messages', [
            'pageTitle'              => 'Messages',
            'conversations'          => $data['sidebarConversations'],
            'activeConvId'           => $convId,
            'activeConv'             => $data['conversation'],
            'messages'               => $data['messages'],
            'isRecipientActive'      => $data['isRecipientActive'],
            'isCommunicationBlocked' => $data['isBlocked'],
            'currentFilter'          => (string)$this->input('filter', 'inbox'),
        ], 'dashboard');
    }

    /**
     * AJAX JSON Cursor Pagination & Live Differential Poll Endpoint
     */
    public function apiMessages(string $convId): void {
        $this->requireAuth();
        $userId = (int) Session::userId();
        $convId = (int) $convId;

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if ($convId <= 0) {
            $this->json(['success' => false, 'error' => 'Invalid conversation ID.'], 404);
            return;
        }

        $afterId = max(0, (int)($this->input('after_id') ?? 0));
        $beforeId = max(0, (int)($this->input('before_id') ?? 0));
        $limit = min(100, max(1, (int)($this->input('limit', 50))));
        $markRead = in_array(strtolower((string)$this->input('mark_read')), ['1', 'true'], true);

        $data = \App\Services\MessagingService::pollApiMessages($convId, $userId, $afterId, $beforeId, $limit, $markRead);
        if ($data === null) {
            $this->json(['success' => false, 'error' => 'Conversation not found or access denied.'], 403);
            return;
        }

        $this->json([
            'success'         => true,
            'conversation_id' => $convId,
            'messages'        => $data['messages'],
            'read_up_to_id'   => $data['readUpToId'],
            'has_more'        => $data['hasMore'],
            'next_cursor'     => $data['nextCursor']
        ]);
    }

    public function send(): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();
        $convId = (int) $this->input('conversation_id');

        $rawBody = (string)($_POST['body'] ?? $_GET['body'] ?? '');
        $trimmedBody = trim($rawBody);

        if ($trimmedBody === '') {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Message cannot be empty.'], 400);
                return;
            }
            $this->flash('error', 'Message cannot be empty.');
            $this->back();
            return;
        }

        if (mb_strlen($trimmedBody) > 5000) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Message cannot exceed 5,000 characters.'], 422);
                return;
            }
            $this->flash('error', 'Message cannot exceed 5,000 characters.');
            $this->redirect(url('/messages/' . $convId));
            return;
        }

        $noScript = (string)preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $trimmedBody);
        $noScript = (string)preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $noScript);
        $cleanBody = trim(strip_tags($noScript));
        if ($cleanBody === '') {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Message cannot be empty.'], 400);
                return;
            }
            $this->flash('error', 'Message cannot be empty.');
            $this->back();
            return;
        }

        if (class_exists('RateLimiter') && !RateLimiter::check('send_message_' . $userId, 30, 60)) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'You are sending messages too quickly. Please wait a moment.'], 429);
                return;
            }
            $this->flash('error', 'You are sending messages too quickly. Please wait a moment.');
            $this->redirect(url('/messages/' . $convId));
            return;
        }

        $dedupKey = 'msg_dedup_' . $userId . '_' . md5($convId . '_' . $cleanBody);
        if (class_exists('Cache') && Cache::has($dedupKey)) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Duplicate message detected. Please wait a moment.'], 429);
                return;
            }
            $this->flash('error', 'Duplicate message detected. Please wait a moment.');
            $this->redirect(url('/messages/' . $convId));
            return;
        }
        if (class_exists('Cache')) {
            Cache::set($dedupKey, true, 3);
        }

        if (class_exists('TrustSafetyScanner')) {
            $safetyScan = TrustSafetyScanner::scan($cleanBody);
            if ($safetyScan['flagged'] && $safetyScan['risk_level'] === 'high') {
                $errMsg = 'Message blocked: Platform rules strictly prohibit requesting payments, fees, or security deposits from candidates.';
                if ($this->isAjax()) {
                    $this->json(['success' => false, 'error' => $errMsg], 400);
                    return;
                }
                $this->flash('error', $errMsg);
                $this->redirect(url('/messages/' . $convId));
                return;
            }
        }

        $sendRes = \App\Services\MessagingService::sendMessage(
            $convId,
            $userId,
            $cleanBody,
            Session::get('user_name') ? (string)Session::get('user_name') : null
        );

        if ($sendRes['status'] === 'denied') {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Access denied or conversation not found.'], 403);
                return;
            }
            $this->flash('error', 'Access denied.');
            $this->redirect(url('/messages'));
            return;
        }
        if ($sendRes['status'] === 'inactive') {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Unable to send message. The recipient account is inactive or suspended.'], 403);
                return;
            }
            $this->flash('error', 'Unable to send message. The recipient account is inactive or suspended.');
            $this->redirect(url('/messages/' . $convId));
            return;
        }
        if ($sendRes['status'] === 'blocked') {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Cannot send message. Communication is blocked between these parties.'], 403);
                return;
            }
            $this->flash('error', 'Cannot send message. Communication is blocked between these parties.');
            $this->redirect(url('/messages/' . $convId));
            return;
        }
        if ($sendRes['status'] === 'error') {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Failed to send message. Please try again.'], 500);
                return;
            }
            $this->flash('error', 'Failed to send message. Please try again.');
            $this->redirect(url('/messages/' . $convId));
            return;
        }

        if ($this->isAjax()) {
            $this->json([
                'success' => true,
                'message' => 'Message sent successfully.',
                'data'    => [
                    'id'              => (int)($sendRes['msgId'] ?? 0),
                    'conversation_id' => $convId,
                    'body'            => $cleanBody,
                    'sender_id'       => $userId,
                    'sender_name'     => (string)($sendRes['senderName'] ?? ''),
                    'time_ago'        => 'just now',
                    'created_at'      => date('Y-m-d H:i:s')
                ]
            ]);
            return;
        }

        $this->flash('success', 'Message sent successfully.');
        $this->redirect(url('/messages/' . $convId));
    }

    public function startConversation(): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();
        $role = (string) Session::get('user_role');

        if (class_exists('RateLimiter') && !RateLimiter::check('start_conv_' . $userId, 30, 3600)) {
            $this->flash('error', 'You have reached the maximum number of new conversations allowed per hour.');
            $this->redirect(url('/messages'));
            return;
        }

        if ($role === ROLE_RECRUITER) {
            $seekerId = (int)$this->input('seeker_id');
            $recruiterId = $userId;
        } else {
            $seekerId = $userId;
            $recruiterId = (int)$this->input('recruiter_id');
        }
        $jobId = $this->input('job_id') ? (int)$this->input('job_id') : null;

        if (!$seekerId || !$recruiterId || $seekerId === $recruiterId) {
            $this->flash('error', 'Invalid conversation participants.');
            $this->redirect(url('/messages'));
            return;
        }

        $rawBody = (string)($_POST['body'] ?? $_GET['body'] ?? '');
        $trimmedBody = trim($rawBody);
        $cleanBody = '';
        if ($trimmedBody !== '') {
            $noScript = (string)preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $trimmedBody);
            $noScript = (string)preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $noScript);
            $cleanBody = trim(strip_tags($noScript));
        }

        $res = \App\Services\MessagingService::startConversation(
            $userId,
            $role,
            $seekerId,
            $recruiterId,
            $jobId,
            $cleanBody,
            (string)(Session::get('user_name') ?: 'Someone')
        );

        if ($res['status'] !== 'ok') {
            $this->flash('error', (string)($res['message'] ?? 'Failed to start conversation. Please try again.'));
            $this->redirect(url('/messages'));
            return;
        }

        $this->flash('success', 'Conversation started successfully.');
        $this->redirect(url('/messages/' . (int)($res['convId'] ?? 0)));
    }

    /**
     * Toggle Archive State for Authenticated User
     */
    public function archiveConversation(string $convId): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();
        $convId = (int) $convId;

        $isArchived = \App\Services\MessagingService::toggleArchive($convId, $userId);
        if ($isArchived === null) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Conversation not found.'], 404);
                return;
            }
            $this->flash('error', 'Conversation not found.');
            $this->redirect(url('/messages'));
            return;
        }

        $label = $isArchived ? 'archived' : 'unarchived';
        if ($this->isAjax()) {
            $this->json(['success' => true, 'archived' => $isArchived, 'message' => "Conversation {$label}."]);
            return;
        }
        $this->flash('success', "Conversation {$label} successfully.");
        $this->redirect(url('/messages'));
    }

    /**
     * Soft-Delete Conversation for Authenticated User
     */
    public function deleteConversation(string $convId): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();
        $convId = (int) $convId;

        if (!\App\Services\MessagingService::softDeleteConversation($convId, $userId)) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Conversation not found.'], 404);
                return;
            }
            $this->flash('error', 'Conversation not found.');
            $this->redirect(url('/messages'));
            return;
        }

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Conversation deleted successfully.']);
            return;
        }
        $this->flash('success', 'Conversation deleted successfully.');
        $this->redirect(url('/messages'));
    }

    public function reportConversation(string $convId): void {
        $this->requireAuth();
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();
        $convId = (int) $convId;

        if (!RateLimiter::check('report_conv_' . $userId, 5, 60)) {
            $this->json(['error' => 'Too many reports submitted. Please wait a moment.'], 429);
            return;
        }

        $conv = \App\Services\MessagingService::getAuthorizedConversationForReport($convId, $userId);
        if ($conv === null) {
            $this->json(['error' => 'Conversation not found.'], 404);
            return;
        }

        $reason = trim((string)$this->input('reason', ''));
        $details = trim((string)$this->input('details', ''));
        if (empty($reason)) {
            $this->json(['error' => 'Please provide a reason for the report.'], 400);
            return;
        }

        $isSeeker = ($userId === (int)$conv['seeker_id']);
        $reportedUserId = $isSeeker ? (int)$conv['recruiter_id'] : (int)$conv['seeker_id'];
        $reportedCompanyId = !empty($conv['company_id']) ? (int)$conv['company_id'] : null;
        $reportedJobId = !empty($conv['job_id']) ? (int)$conv['job_id'] : null;

        $catMap = [
            'money' => 'money_demand',
            'fee' => 'money_demand',
            'scam' => 'money_demand',
            'harassment' => 'harassment',
            'abusive' => 'harassment',
            'spam' => 'spam',
            'impersonation' => 'impersonation',
        ];
        $category = 'other';
        $reasonLower = strtolower($reason);
        foreach ($catMap as $key => $cat) {
            if (str_contains($reasonLower, $key)) {
                $category = $cat;
                break;
            }
        }

        $reportResult = FraudReportService::fileReport([
            'reporter_id'         => $userId,
            'target_type'         => 'message',
            'target_id'           => $convId,
            'reported_user_id'    => $reportedUserId,
            'reported_company_id' => $reportedCompanyId,
            'reported_job_id'     => $reportedJobId,
            'category'            => $category,
            'description'         => "Reason: {$reason}\n\nDetails: {$details}\nConversation ID: {$convId}",
            'evidence_path'       => null
        ]);

        $ref = $reportResult['reference'] ?? 'FR-' . $convId;
        $this->json([
            'success'   => true,
            'reference' => $ref,
            'message'   => "Thank you for reporting. Your tracking reference is {$ref}. Our safety team has been alerted."
        ]);
    }
}
