<?php
/**
 * NexHire - Chatbot Feedback & Support Ticket Service
 *
 * Encapsulates persistence and authorization checks for chatbot feedback
 * ratings and contact/support tickets.
 */

require_once dirname(__DIR__) . '/Models/User.php';

class ChatbotSupportService {

    private PDO $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? getDB();
    }

    /**
     * Save thumbs-up/thumbs-down feedback for a chatbot reply.
     */
    public function recordFeedback(
        ?int $userId,
        string $role,
        string $userMessage,
        string $botReply,
        string $rating,
        string $ipAddress
    ): void {
        if ($userId !== null && $userId > 0) {
            $user = (new User())->find($userId);
            if (!$user) {
                $userId = null;
            }
        } else {
            $userId = null;
        }

        $this->db->prepare(
            "INSERT INTO chatbot_feedback (user_id, role, user_message, bot_reply, rating, ip_address)
             VALUES (:uid, :role, :msg, :reply, :rating, :ip)"
        )->execute([
            'uid'    => $userId,
            'role'   => $role !== '' ? $role : 'guest',
            'msg'    => $userMessage,
            'reply'  => $botReply,
            'rating' => $rating,
            'ip'     => $ipAddress,
        ]);
    }

    /**
     * Fetch authenticated user's email and full name for support ticket creation.
     *
     * @return array{email: string, full_name: string}|null
     */
    public function getAuthenticatedContact(int $userId): ?array {
        $user = (new User())->find($userId);
        if (!$user) {
            return null;
        }

        return [
            'email'     => (string)($user['email'] ?? ''),
            'full_name' => (string)($user['full_name'] ?? ''),
        ];
    }

    /**
     * Create a support ticket after checking 5-minute duplicate submission window.
     *
     * @return array{success: bool, duplicate?: bool, ticket_id?: int, error?: string}
     */
    public function createSupportTicket(
        string $name,
        string $email,
        string $subject,
        string $messageText,
        string $type,
        string $priority,
        string $ipAddress
    ): array {
        $dupStmt = $this->db->prepare(
            "SELECT id FROM contact_messages
             WHERE email = :email AND subject = :sub AND created_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
             LIMIT 1"
        );
        $dupStmt->execute(['email' => $email, 'sub' => $subject]);
        if ($dupStmt->fetch()) {
            return [
                'success'   => false,
                'duplicate' => true,
                'error'     => 'A support ticket with this subject was recently submitted. Please wait before submitting again.',
            ];
        }

        $this->db->prepare(
            "INSERT INTO contact_messages (name, email, subject, message, ticket_type, priority, ip_address)
             VALUES (:name, :email, :subject, :message, :type, :priority, :ip)"
        )->execute([
            'name'     => $name,
            'email'    => $email,
            'subject'  => $subject,
            'message'  => $messageText,
            'type'     => $type,
            'priority' => $priority,
            'ip'       => $ipAddress,
        ]);

        return [
            'success'   => true,
            'ticket_id' => (int)$this->db->lastInsertId(),
        ];
    }

    /**
     * Fetch a support ticket and verify viewer ownership (or admin privilege).
     *
     * @return array{success: bool, code: int, ticket?: array<string, mixed>, error?: string}
     */
    public function getTicketForViewer(int $ticketId, int $viewerUserId, bool $isAdmin): array {
        $stmt = $this->db->prepare(
            "SELECT id, name, email, subject, message, ticket_type, priority, status, admin_reply, created_at, replied_at
             FROM contact_messages
             WHERE id = :id
             LIMIT 1"
        );
        $stmt->execute(['id' => $ticketId]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$ticket) {
            return ['success' => false, 'code' => 404, 'error' => 'Support ticket not found.'];
        }

        if (!$isAdmin) {
            $viewer = (new User())->find($viewerUserId);
            $currentUserEmail = (string)($viewer['email'] ?? '');
            if ($currentUserEmail === '' || strtolower($currentUserEmail) !== strtolower((string)$ticket['email'])) {
                return [
                    'success' => false,
                    'code'    => 403,
                    'error'   => 'Unauthorized. You do not have permission to view this ticket.',
                ];
            }
        }

        return [
            'success' => true,
            'code'    => 200,
            'ticket'  => $ticket,
        ];
    }
}
