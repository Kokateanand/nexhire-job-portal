<?php

namespace App\Services;

use App\Core\CacheInvalidator;
use Cache;
use Notification;
use PDO;

/**
 * In-app seeker/recruiter messaging repository & transactional business logic service.
 */
class MessagingService {

    /**
     * Load paginated inbox or archived conversations plus total unread message count.
     *
     * @return array{conversations: array<int, array<string, mixed>>, totalUnread: int}
     */
    public static function getInbox(int $userId, string $role, bool $isArchived, int $page, int $perPage): array {
        $db = getDB();
        $offset = ($page - 1) * $perPage;
        $isSeekerSide = ($role === ROLE_JOBSEEKER || $role === ROLE_ADMIN);

        $otherJoinCol = $isSeekerSide ? 'conv.recruiter_id' : 'conv.seeker_id';
        $ownerCol = $isSeekerSide ? 'conv.seeker_id' : 'conv.recruiter_id';
        $deletedCol = $isSeekerSide ? 'conv.seeker_deleted' : 'conv.recruiter_deleted';
        $archivedCol = $isSeekerSide ? 'conv.seeker_archived' : 'conv.recruiter_archived';

        $stmt = $db->prepare("
            SELECT conv.*, u.full_name as other_name, u.id as other_id, u.status as other_status,
                   j.title as job_title, rp.company_id,
                   (SELECT body FROM messages WHERE conversation_id = conv.id ORDER BY id DESC LIMIT 1) as last_message,
                   (SELECT COUNT(*) FROM messages WHERE conversation_id = conv.id AND is_read = 0 AND sender_id != :uid2) as unread_count
            FROM conversations conv
            JOIN users u ON u.id = {$otherJoinCol}
            LEFT JOIN recruiter_profiles rp ON rp.user_id = conv.recruiter_id
            LEFT JOIN jobs j ON j.id = conv.job_id
            WHERE {$ownerCol} = :uid
              AND {$deletedCol} = 0
              AND {$archivedCol} = :archived
            ORDER BY COALESCE(conv.last_message_at, conv.created_at) DESC, conv.id DESC
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':uid2', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':archived', $isArchived ? 1 : 0, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $conversations = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $unreadStmt = $db->prepare("
            SELECT COUNT(*) FROM messages m
            JOIN conversations conv ON m.conversation_id = conv.id
            WHERE {$ownerCol} = :uid AND {$deletedCol} = 0 AND m.is_read = 0 AND m.sender_id != :uid2
        ");
        $unreadStmt->execute(['uid' => $userId, 'uid2' => $userId]);
        $totalUnread = (int)$unreadStmt->fetchColumn();

        if (!empty($conversations)) {
            $seekerIds = [];
            $companyIds = [];
            foreach ($conversations as $c) {
                $sid = (int)($c['seeker_id'] ?? 0);
                $cid = (int)($c['company_id'] ?? 0);
                if ($sid > 0 && $cid > 0) {
                    $seekerIds[$sid] = true;
                    $companyIds[$cid] = true;
                }
            }

            $blockedMap = [];
            if (!empty($seekerIds)) {
                $sPlaceholders = implode(',', array_fill(0, count($seekerIds), '?'));
                $cPlaceholders = implode(',', array_fill(0, count($companyIds), '?'));
                $bStmt = $db->prepare("SELECT user_id, company_id FROM blocked_companies WHERE user_id IN ({$sPlaceholders}) AND company_id IN ({$cPlaceholders})");
                $bStmt->execute(array_merge(array_keys($seekerIds), array_keys($companyIds)));
                while ($bRow = $bStmt->fetch(PDO::FETCH_ASSOC)) {
                    $blockedMap[$bRow['user_id'] . '_' . $bRow['company_id']] = true;
                }
            }

            foreach ($conversations as &$conv) {
                $cid = (int)($conv['company_id'] ?? 0);
                $sid = (int)($conv['seeker_id'] ?? 0);
                $conv['is_blocked'] = isset($blockedMap[$sid . '_' . $cid]);
            }
            unset($conv);
        }

        return [
            'conversations' => $conversations,
            'totalUnread'   => $totalUnread,
        ];
    }

    /**
     * Authorize, mark incoming messages read, and load conversation details + paginated messages.
     *
     * @return array{
     *     conversation: array<string, mixed>,
     *     messages: array<int, array<string, mixed>>,
     *     hasMore: bool,
     *     nextCursor: int|null,
     *     isRecipientActive: bool,
     *     isBlocked: bool,
     *     sidebarConversations: array<int, array<string, mixed>>
     * }|null
     */
    public static function openConversation(int $convId, int $userId, string $role, int $beforeId, int $limit, bool $includeSidebar): ?array {
        $db = getDB();
        $convStmt = $db->prepare('
            SELECT conv.*, 
                   su.full_name as seeker_name, su.status as seeker_status, 
                   ru.full_name as recruiter_name, ru.status as recruiter_status, 
                   j.title as job_title, rp.company_id
            FROM conversations conv
            JOIN users su ON su.id = conv.seeker_id
            JOIN users ru ON ru.id = conv.recruiter_id
            LEFT JOIN recruiter_profiles rp ON rp.user_id = conv.recruiter_id
            LEFT JOIN jobs j ON j.id = conv.job_id
            WHERE conv.id = :cid 
              AND (
                  (conv.seeker_id = :uid AND conv.seeker_deleted = 0) OR 
                  (conv.recruiter_id = :uid2 AND conv.recruiter_deleted = 0)
              ) 
            LIMIT 1
        ');
        $convStmt->execute(['cid' => $convId, 'uid' => $userId, 'uid2' => $userId]);
        $conv = $convStmt->fetch(PDO::FETCH_ASSOC);

        if (!$conv) {
            return null;
        }

        $isRecipientActive = ($userId === (int)$conv['seeker_id'])
            ? (($conv['recruiter_status'] ?? '') === 'active')
            : (($conv['seeker_status'] ?? '') === 'active');

        $isCommunicationBlocked = false;
        $companyId = (int)($conv['company_id'] ?? 0);
        $seekerId = (int)($conv['seeker_id'] ?? 0);
        if ($companyId > 0 && $seekerId > 0) {
            $blk = $db->prepare('SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1');
            $blk->execute([$seekerId, $companyId]);
            $isCommunicationBlocked = (bool)$blk->fetch(PDO::FETCH_ASSOC);
        }

        $markStmt = $db->prepare('UPDATE messages SET is_read = 1 WHERE conversation_id = :cid AND sender_id != :uid AND is_read = 0');
        $markStmt->execute(['cid' => $convId, 'uid' => $userId]);
        if ($markStmt->rowCount() > 0 && class_exists('Cache')) {
            Cache::forget('notif_sync_fp_' . $userId);
        }

        if ($beforeId > 0) {
            $msgStmt = $db->prepare('
                SELECT m.*, u.full_name 
                FROM messages m 
                JOIN users u ON u.id = m.sender_id 
                WHERE m.conversation_id = :cid AND m.id < :bid 
                ORDER BY m.id DESC 
                LIMIT :limit
            ');
            $msgStmt->bindValue(':cid', $convId, PDO::PARAM_INT);
            $msgStmt->bindValue(':bid', $beforeId, PDO::PARAM_INT);
            $msgStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        } else {
            $msgStmt = $db->prepare('
                SELECT m.*, u.full_name 
                FROM messages m 
                JOIN users u ON u.id = m.sender_id 
                WHERE m.conversation_id = :cid 
                ORDER BY m.id DESC 
                LIMIT :limit
            ');
            $msgStmt->bindValue(':cid', $convId, PDO::PARAM_INT);
            $msgStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        }
        $msgStmt->execute();
        $rawMessages = $msgStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $messages = array_reverse($rawMessages);
        $nextCursor = !empty($rawMessages) ? (int)$rawMessages[count($rawMessages) - 1]['id'] : null;

        return [
            'conversation'         => $conv,
            'messages'             => $messages,
            'hasMore'              => count($rawMessages) >= $limit,
            'nextCursor'           => $nextCursor,
            'isRecipientActive'    => $isRecipientActive,
            'isBlocked'            => $isCommunicationBlocked,
            'sidebarConversations' => $includeSidebar ? self::getSidebarConversations($userId, $role, $db) : [],
        ];
    }

    /**
     * Poll incremental or cursor-paginated messages for AJAX UI refresh.
     *
     * @return array{
     *     messages: array<int, array<string, mixed>>,
     *     readUpToId: int,
     *     hasMore: bool,
     *     nextCursor: int|null
     * }|null
     */
    public static function pollApiMessages(int $convId, int $userId, int $afterId, int $beforeId, int $limit, bool $markRead): ?array {
        $db = getDB();
        $check = $db->prepare('
            SELECT id, seeker_id, recruiter_id FROM conversations 
            WHERE id = :cid AND (
                (seeker_id = :uid AND seeker_deleted = 0) OR 
                (recruiter_id = :uid2 AND recruiter_deleted = 0)
            ) LIMIT 1
        ');
        $check->execute(['cid' => $convId, 'uid' => $userId, 'uid2' => $userId]);
        $convRow = $check->fetch(PDO::FETCH_ASSOC);
        if (!$convRow) {
            return null;
        }

        $otherUserId = ($userId === (int)$convRow['seeker_id']) ? (int)$convRow['recruiter_id'] : (int)$convRow['seeker_id'];

        if ($markRead) {
            $markStmt = $db->prepare('UPDATE messages SET is_read = 1 WHERE conversation_id = :cid AND sender_id != :uid AND is_read = 0');
            $markStmt->execute(['cid' => $convId, 'uid' => $userId]);
            if ($markStmt->rowCount() > 0 && class_exists('Cache')) {
                Cache::forget('notif_sync_fp_' . $userId);
                if ($otherUserId > 0) {
                    Cache::forget('notif_sync_fp_' . $otherUserId);
                }
            }
        }

        if ($afterId > 0) {
            $msgStmt = $db->prepare('
                SELECT m.*, u.full_name 
                FROM messages m 
                JOIN users u ON u.id = m.sender_id 
                WHERE m.conversation_id = :cid AND m.id > :aid 
                ORDER BY m.id ASC 
                LIMIT :limit
            ');
            $msgStmt->bindValue(':cid', $convId, PDO::PARAM_INT);
            $msgStmt->bindValue(':aid', $afterId, PDO::PARAM_INT);
            $msgStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $msgStmt->execute();
            $messages = $msgStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $nextCursor = null;
            $hasMore = false;
        } elseif ($beforeId > 0) {
            $msgStmt = $db->prepare('
                SELECT m.*, u.full_name 
                FROM messages m 
                JOIN users u ON u.id = m.sender_id 
                WHERE m.conversation_id = :cid AND m.id < :bid 
                ORDER BY m.id DESC 
                LIMIT :limit
            ');
            $msgStmt->bindValue(':cid', $convId, PDO::PARAM_INT);
            $msgStmt->bindValue(':bid', $beforeId, PDO::PARAM_INT);
            $msgStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $msgStmt->execute();
            $rawMessages = $msgStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $messages = array_reverse($rawMessages);
            $hasMore = count($rawMessages) >= $limit;
            $nextCursor = !empty($rawMessages) ? (int)$rawMessages[count($rawMessages) - 1]['id'] : null;
        } else {
            $msgStmt = $db->prepare('
                SELECT m.*, u.full_name 
                FROM messages m 
                JOIN users u ON u.id = m.sender_id 
                WHERE m.conversation_id = :cid 
                ORDER BY m.id DESC 
                LIMIT :limit
            ');
            $msgStmt->bindValue(':cid', $convId, PDO::PARAM_INT);
            $msgStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $msgStmt->execute();
            $rawMessages = $msgStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $messages = array_reverse($rawMessages);
            $hasMore = count($rawMessages) >= $limit;
            $nextCursor = !empty($rawMessages) ? (int)$rawMessages[count($rawMessages) - 1]['id'] : null;
        }

        foreach ($messages as &$m) {
            $m['time_ago'] = timeAgo((string)$m['created_at']);
            $m['initials'] = getInitials((string)($m['full_name'] ?? 'U'));
        }
        unset($m);

        $readUpToStmt = $db->prepare('SELECT COALESCE(MAX(id), 0) FROM messages WHERE conversation_id = :cid AND sender_id = :uid AND is_read = 1');
        $readUpToStmt->execute(['cid' => $convId, 'uid' => $userId]);
        $readUpToId = (int)$readUpToStmt->fetchColumn();

        return [
            'messages'   => $messages,
            'readUpToId' => $readUpToId,
            'hasMore'    => $hasMore,
            'nextCursor' => $nextCursor,
        ];
    }

    /**
     * Authorize participant, enforce block/active rules, and persist message transactionally.
     *
     * @return array{
     *     status: 'denied'|'inactive'|'blocked'|'error'|'ok',
     *     msgId?: int,
     *     senderName?: string
     * }
     */
    public static function sendMessage(int $convId, int $userId, string $cleanBody, ?string $sessionUserName): array {
        $db = getDB();
        $check = $db->prepare('
            SELECT id, seeker_id, recruiter_id, seeker_deleted, recruiter_deleted 
            FROM conversations 
            WHERE id = :cid AND (
                (seeker_id = :uid AND seeker_deleted = 0) OR 
                (recruiter_id = :uid2 AND recruiter_deleted = 0)
            ) LIMIT 1
        ');
        $check->execute(['cid' => $convId, 'uid' => $userId, 'uid2' => $userId]);
        $conv = $check->fetch(PDO::FETCH_ASSOC);

        if (!$conv) {
            return ['status' => 'denied'];
        }

        $recipientId = ($userId === (int)$conv['seeker_id']) ? (int)$conv['recruiter_id'] : (int)$conv['seeker_id'];
        $recipStmt = $db->prepare('SELECT id, status FROM users WHERE id = :rid LIMIT 1');
        $recipStmt->execute(['rid' => $recipientId]);
        $recipient = $recipStmt->fetch(PDO::FETCH_ASSOC);

        if (!$recipient || ($recipient['status'] ?? '') !== 'active') {
            return ['status' => 'inactive'];
        }

        $recCompStmt = $db->prepare('SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1');
        $recCompStmt->execute([(int)$conv['recruiter_id']]);
        $recComp = $recCompStmt->fetch(PDO::FETCH_ASSOC);
        $companyId = $recComp ? (int)($recComp['company_id'] ?? 0) : 0;

        if ($companyId > 0) {
            $blk = $db->prepare('SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1');
            $blk->execute([(int)$conv['seeker_id'], $companyId]);
            if ($blk->fetch(PDO::FETCH_ASSOC)) {
                return ['status' => 'blocked'];
            }
        }

        $msgId = 0;
        $senderName = $sessionUserName ?: '';
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO messages (conversation_id, sender_id, body) VALUES (:cid, :uid, :body)')
               ->execute(['cid' => $convId, 'uid' => $userId, 'body' => $cleanBody]);
            $msgId = (int)$db->lastInsertId();

            $db->prepare('UPDATE conversations SET last_message_at = NOW(), seeker_deleted = 0, recruiter_deleted = 0 WHERE id = :cid')
               ->execute(['cid' => $convId]);

            $db->commit();
            CacheInvalidator::onMessageMutated($userId, $recipientId);

            if ($senderName === '') {
                $nameStmt = $db->prepare('SELECT full_name FROM users WHERE id = ?');
                $nameStmt->execute([$userId]);
                $senderName = (string)($nameStmt->fetchColumn() ?: 'Someone');
            }

            (new Notification())->send(
                $recipientId,
                'New Message from ' . $senderName,
                mb_strimwidth($cleanBody, 0, 120, '...'),
                'message',
                url('/messages/' . $convId),
                'fa-comments'
            );
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Failed to send message: ' . $e->getMessage());
            return ['status' => 'error'];
        }

        return [
            'status'     => 'ok',
            'msgId'      => $msgId,
            'senderName' => $senderName,
        ];
    }

    /**
     * Validate participants, relationship gating, and create or reopen a conversation with optional message.
     *
     * @return array{status: 'error'|'ok', message?: string, convId?: int}
     */
    public static function startConversation(
        int $userId,
        string $role,
        int $seekerId,
        int $recruiterId,
        ?int $jobId,
        string $cleanInitialBody,
        string $sessionUserName
    ): array {
        $db = getDB();

        $seekerStmt = $db->prepare('SELECT id, role, status FROM users WHERE id = :sid LIMIT 1');
        $seekerStmt->execute(['sid' => $seekerId]);
        $seeker = $seekerStmt->fetch(PDO::FETCH_ASSOC);

        $recruiterStmt = $db->prepare('SELECT id, role, status FROM users WHERE id = :rid LIMIT 1');
        $recruiterStmt->execute(['rid' => $recruiterId]);
        $recruiter = $recruiterStmt->fetch(PDO::FETCH_ASSOC);

        if (!$seeker || !$recruiter) {
            return ['status' => 'error', 'message' => 'Invalid conversation participants.'];
        }
        if (($seeker['status'] ?? '') !== 'active' || ($recruiter['status'] ?? '') !== 'active') {
            return ['status' => 'error', 'message' => 'Cannot start conversation with an inactive or suspended user.'];
        }
        if ($seeker['role'] !== ROLE_JOBSEEKER || $recruiter['role'] !== ROLE_RECRUITER) {
            return ['status' => 'error', 'message' => 'Conversations must be between an active jobseeker and an active recruiter.'];
        }

        $recCompStmt = $db->prepare('SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1');
        $recCompStmt->execute([$recruiterId]);
        $recComp = $recCompStmt->fetch(PDO::FETCH_ASSOC);
        $companyId = $recComp ? (int)($recComp['company_id'] ?? 0) : 0;

        if ($companyId > 0) {
            $blk = $db->prepare('SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1');
            $blk->execute([$seekerId, $companyId]);
            if ($blk->fetch(PDO::FETCH_ASSOC)) {
                return ['status' => 'error', 'message' => 'Cannot start conversation. Communication is blocked between these parties.'];
            }
        }

        if ($role !== ROLE_ADMIN) {
            $appQuery = '
                SELECT ja.id, ja.status, ja.job_id 
                FROM job_applications ja
                JOIN jobs j ON ja.job_id = j.id
                WHERE j.recruiter_id = :rid AND ja.jobseeker_id = :sid
            ';
            $appParams = ['rid' => $recruiterId, 'sid' => $seekerId];
            if ($jobId) {
                $appQuery .= ' AND ja.job_id = :jid';
                $appParams['jid'] = $jobId;
            }
            $relStmt = $db->prepare($appQuery);
            $relStmt->execute($appParams);
            $applications = $relStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            if (empty($applications)) {
                $msg = ($role === ROLE_RECRUITER)
                    ? 'You can only start conversations with candidates who have applied to your job postings.'
                    : 'You can only message recruiters for jobs you have submitted an application for.';
                return ['status' => 'error', 'message' => $msg];
            }

            $hasActiveOrHired = false;
            $hasWithdrawnOnly = true;
            $hasRejectedOnly = true;
            foreach ($applications as $app) {
                $st = $app['status'];
                if (in_array($st, ['applied', 'under_review', 'shortlisted', 'interview', 'hired', 'joined'], true)) {
                    $hasActiveOrHired = true;
                    $hasWithdrawnOnly = false;
                    $hasRejectedOnly = false;
                    break;
                }
                if ($st !== 'withdrawn') {
                    $hasWithdrawnOnly = false;
                }
                if ($st !== 'rejected') {
                    $hasRejectedOnly = false;
                }
            }

            if (!$hasActiveOrHired) {
                if ($hasWithdrawnOnly) {
                    return ['status' => 'error', 'message' => 'Cannot start conversation. The application has been withdrawn.'];
                }
                if ($hasRejectedOnly) {
                    return ['status' => 'error', 'message' => 'Cannot start conversation. The application was not selected.'];
                }
                return ['status' => 'error', 'message' => 'Cannot start conversation without an active application.'];
            }
        }

        $params = ['sid' => $seekerId, 'rid' => $recruiterId];
        $sql = 'SELECT id FROM conversations WHERE seeker_id = :sid AND recruiter_id = :rid';
        if ($jobId) {
            $sql .= ' AND job_id = :jid';
            $params['jid'] = $jobId;
        } else {
            $sql .= ' AND job_id IS NULL';
        }
        $existing = $db->prepare($sql . ' LIMIT 1');
        $existing->execute($params);
        $conv = $existing->fetch(PDO::FETCH_ASSOC);

        $db->beginTransaction();
        try {
            if ($conv) {
                $convId = (int)$conv['id'];
                if ($role === ROLE_RECRUITER) {
                    $db->prepare('UPDATE conversations SET recruiter_deleted = 0 WHERE id = ?')->execute([$convId]);
                } else {
                    $db->prepare('UPDATE conversations SET seeker_deleted = 0 WHERE id = ?')->execute([$convId]);
                }
            } else {
                $ins = $db->prepare('INSERT INTO conversations (seeker_id, recruiter_id, job_id, last_message_at, created_at) VALUES (:sid, :rid, :jid, NOW(), NOW())');
                $ins->execute(['sid' => $seekerId, 'rid' => $recruiterId, 'jid' => $jobId]);
                $convId = (int)$db->lastInsertId();
            }

            $notifiedRecipientId = null;
            if ($cleanInitialBody !== '') {
                $db->prepare('INSERT INTO messages (conversation_id, sender_id, body) VALUES (:cid, :uid, :body)')
                   ->execute(['cid' => $convId, 'uid' => $userId, 'body' => $cleanInitialBody]);
                $db->prepare('UPDATE conversations SET last_message_at = NOW(), seeker_deleted = 0, recruiter_deleted = 0 WHERE id = :cid')
                   ->execute(['cid' => $convId]);

                $recipientId = ($userId === $seekerId) ? $recruiterId : $seekerId;
                $notifiedRecipientId = $recipientId;
                (new Notification())->send(
                    $recipientId,
                    'New Message from ' . ($sessionUserName ?: 'Someone'),
                    mb_strimwidth($cleanInitialBody, 0, 120, '...'),
                    'message',
                    url('/messages/' . $convId),
                    'fa-comments'
                );
            }

            $db->commit();
            if ($notifiedRecipientId !== null) {
                CacheInvalidator::onMessageMutated($userId, $notifiedRecipientId);
            }
            return ['status' => 'ok', 'convId' => $convId];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Failed to start conversation: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Failed to start conversation. Please try again.'];
        }
    }

    /**
     * Toggle conversation archive flag for current participant; returns null if not found/unauthorized.
     */
    public static function toggleArchive(int $convId, int $userId): ?bool {
        $db = getDB();
        $check = $db->prepare('SELECT id, seeker_id, recruiter_id, seeker_archived, recruiter_archived FROM conversations WHERE id = ? LIMIT 1');
        $check->execute([$convId]);
        $conv = $check->fetch(PDO::FETCH_ASSOC);

        if (!$conv || ($userId !== (int)$conv['seeker_id'] && $userId !== (int)$conv['recruiter_id'])) {
            return null;
        }

        $isSeeker = ($userId === (int)$conv['seeker_id']);
        $newStatus = ($isSeeker ? (int)$conv['seeker_archived'] : (int)$conv['recruiter_archived']) === 1 ? 0 : 1;
        $col = $isSeeker ? 'seeker_archived' : 'recruiter_archived';
        $db->prepare("UPDATE conversations SET {$col} = ? WHERE id = ?")->execute([$newStatus, $convId]);

        return $newStatus === 1;
    }

    /**
     * Soft-delete conversation for current participant; returns false if not found/unauthorized.
     */
    public static function softDeleteConversation(int $convId, int $userId): bool {
        $db = getDB();
        $check = $db->prepare('SELECT id, seeker_id, recruiter_id FROM conversations WHERE id = ? LIMIT 1');
        $check->execute([$convId]);
        $conv = $check->fetch(PDO::FETCH_ASSOC);

        if (!$conv || ($userId !== (int)$conv['seeker_id'] && $userId !== (int)$conv['recruiter_id'])) {
            return false;
        }

        $col = ($userId === (int)$conv['seeker_id']) ? 'seeker_deleted' : 'recruiter_deleted';
        $db->prepare("UPDATE conversations SET {$col} = 1 WHERE id = ?")->execute([$convId]);
        return true;
    }

    /**
     * Fetch authorized conversation context with recruiter company_id for abuse reporting.
     *
     * @return array<string, mixed>|null
     */
    public static function getAuthorizedConversationForReport(int $convId, int $userId): ?array {
        $db = getDB();
        $check = $db->prepare('
            SELECT conv.*, rp.company_id 
            FROM conversations conv
            LEFT JOIN recruiter_profiles rp ON rp.user_id = conv.recruiter_id
            WHERE conv.id = ? LIMIT 1
        ');
        $check->execute([$convId]);
        $conv = $check->fetch(PDO::FETCH_ASSOC);

        if (!$conv || ($userId !== (int)$conv['seeker_id'] && $userId !== (int)$conv['recruiter_id'])) {
            return null;
        }

        return $conv;
    }

    /**
     * Load sidebar conversations list for a logged-in participant.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function getSidebarConversations(int $userId, string $role, PDO $db): array {
        $isSeekerSide = ($role === ROLE_JOBSEEKER || $role === ROLE_ADMIN);
        $otherJoinCol = $isSeekerSide ? 'conv.recruiter_id' : 'conv.seeker_id';
        $ownerCol = $isSeekerSide ? 'conv.seeker_id' : 'conv.recruiter_id';
        $deletedCol = $isSeekerSide ? 'conv.seeker_deleted' : 'conv.recruiter_deleted';

        $stmt = $db->prepare("
            SELECT conv.*, u.full_name as other_name, u.id as other_id, u.status as other_status, j.title as job_title,
                   (SELECT body FROM messages WHERE conversation_id = conv.id ORDER BY id DESC LIMIT 1) as last_message,
                   (SELECT COUNT(*) FROM messages WHERE conversation_id = conv.id AND is_read = 0 AND sender_id != :uid2) as unread_count
            FROM conversations conv 
            JOIN users u ON u.id = {$otherJoinCol}
            LEFT JOIN jobs j ON j.id = conv.job_id 
            WHERE {$ownerCol} = :uid AND {$deletedCol} = 0
            ORDER BY COALESCE(conv.last_message_at, conv.created_at) DESC, conv.id DESC
        ");
        $stmt->execute(['uid' => $userId, 'uid2' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
