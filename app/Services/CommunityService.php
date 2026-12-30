<?php

namespace App\Services;

use Notification;
use PDO;

/**
 * Community discussions, memberships, posts, replies, and likes service.
 */
class CommunityService {

    /**
     * List active communities with optional search/category filter plus current user's memberships.
     *
     * @return array{communities: array<int, array<string, mixed>>, myMemberships: array<int, int|string>}
     */
    public static function listCommunities(string $search, string $category, ?int $userId): array {
        $db = getDB();
        $conditions = ['c.is_active = 1'];
        $params = [];
        if ($search !== '') {
            $conditions[] = '(c.name LIKE :s OR c.description LIKE :s2)';
            $params['s'] = "%{$search}%";
            $params['s2'] = "%{$search}%";
        }
        if ($category !== '') {
            $conditions[] = 'c.category = :cat';
            $params['cat'] = $category;
        }
        $where = implode(' AND ', $conditions);

        $stmt = $db->prepare("
            SELECT c.*, 
                   (SELECT COUNT(*) FROM community_members WHERE community_id = c.id) as member_count,
                   (SELECT COUNT(*) FROM community_posts WHERE community_id = c.id AND status = 'active') as post_count
            FROM communities c WHERE {$where} ORDER BY member_count DESC, c.created_at ASC
        ");
        $stmt->execute($params);
        $communities = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $myMemberships = [];
        if ($userId !== null && $userId > 0) {
            $mStmt = $db->prepare('SELECT community_id FROM community_members WHERE user_id = :uid');
            $mStmt->execute(['uid' => $userId]);
            $myMemberships = array_column($mStmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'community_id');
        }

        return [
            'communities'   => $communities,
            'myMemberships' => $myMemberships,
        ];
    }

    /**
     * Load community detail page dataset (community, paginated posts, members, total, membership flag).
     *
     * @return array{
     *     community: array<string, mixed>,
     *     posts: array<int, array<string, mixed>>,
     *     members: array<int, array<string, mixed>>,
     *     total: int,
     *     isMember: bool
     * }|null
     */
    public static function getCommunityFeed(string $slug, int $page, int $perPage, ?int $userId): ?array {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT c.*, 
                   (SELECT COUNT(*) FROM community_members WHERE community_id = c.id) as member_count
            FROM communities c WHERE c.slug = :slug AND c.is_active = 1 LIMIT 1
        ");
        $stmt->execute(['slug' => $slug]);
        $community = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$community) {
            return null;
        }

        $offset = ($page - 1) * $perPage;
        $postsStmt = $db->prepare("
            SELECT cp.*, u.full_name, u.role as user_role,
                   (SELECT COUNT(*) FROM community_replies WHERE post_id = cp.id AND status = 'active') as reply_count
            FROM community_posts cp
            JOIN users u ON cp.user_id = u.id
            WHERE cp.community_id = :cid AND cp.status = 'active'
            ORDER BY cp.is_pinned DESC, cp.created_at DESC
            LIMIT :lim OFFSET :off
        ");
        $postsStmt->bindValue(':cid', (int)$community['id'], PDO::PARAM_INT);
        $postsStmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $postsStmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $postsStmt->execute();
        $posts = $postsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $totalPostsStmt = $db->prepare("SELECT COUNT(*) as c FROM community_posts WHERE community_id = :cid AND status = 'active'");
        $totalPostsStmt->execute(['cid' => (int)$community['id']]);
        $totalRow = $totalPostsStmt->fetch(PDO::FETCH_ASSOC);
        $total = (int)($totalRow['c'] ?? 0);

        $isMember = false;
        if ($userId !== null && $userId > 0) {
            $mStmt = $db->prepare('SELECT id FROM community_members WHERE community_id = :cid AND user_id = :uid LIMIT 1');
            $mStmt->execute(['cid' => (int)$community['id'], 'uid' => $userId]);
            $isMember = (bool)$mStmt->fetch(PDO::FETCH_ASSOC);
        }

        $membersStmt = $db->prepare('SELECT cm.*, u.full_name, u.role FROM community_members cm JOIN users u ON cm.user_id = u.id WHERE cm.community_id = :cid ORDER BY cm.joined_at DESC LIMIT 12');
        $membersStmt->execute(['cid' => (int)$community['id']]);
        $members = $membersStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'community' => $community,
            'posts'     => $posts,
            'members'   => $members,
            'total'     => $total,
            'isMember'  => $isMember,
        ];
    }

    /**
     * Join an active community; returns 'not_found'|'already_member'|'joined'.
     */
    public static function joinCommunity(int $commId, int $userId): string {
        if ($commId <= 0) {
            return 'not_found';
        }
        $db = getDB();
        $chk = $db->prepare('SELECT id FROM communities WHERE id = :cid AND is_active = 1 LIMIT 1');
        $chk->execute(['cid' => $commId]);
        if (!$chk->fetch(PDO::FETCH_ASSOC)) {
            return 'not_found';
        }

        try {
            $db->prepare('INSERT INTO community_members (community_id, user_id) VALUES (:cid, :uid)')
               ->execute(['cid' => $commId, 'uid' => $userId]);
            $db->prepare('UPDATE communities SET member_count = member_count + 1 WHERE id = :id')
               ->execute(['id' => $commId]);
            return 'joined';
        } catch (\Throwable $e) {
            return 'already_member';
        }
    }

    /**
     * Leave a community and update cached member_count.
     */
    public static function leaveCommunity(int $commId, int $userId): void {
        $db = getDB();
        $del = $db->prepare('DELETE FROM community_members WHERE community_id = :cid AND user_id = :uid');
        $del->execute(['cid' => $commId, 'uid' => $userId]);
        if ($del->rowCount() > 0) {
            $db->prepare('UPDATE communities SET member_count = GREATEST(0, member_count - 1) WHERE id = :id')
               ->execute(['id' => $commId]);
        }
    }

    /**
     * Publish a community discussion post for an existing member; returns false if user is not a member.
     */
    public static function createPost(int $communityId, int $userId, ?string $title, string $content, string $postType): bool {
        $db = getDB();
        $mem = $db->prepare('SELECT cm.id FROM community_members cm JOIN communities c ON cm.community_id = c.id WHERE cm.community_id = :cid AND cm.user_id = :uid AND c.is_active = 1 LIMIT 1');
        $mem->execute(['cid' => $communityId, 'uid' => $userId]);
        if (!$mem->fetch(PDO::FETCH_ASSOC)) {
            return false;
        }

        $db->prepare('INSERT INTO community_posts (community_id, user_id, title, content, post_type) VALUES (:cid, :uid, :title, :content, :type)')
           ->execute([
               'cid'     => $communityId,
               'uid'     => $userId,
               'title'   => $title,
               'content' => $content,
               'type'    => $postType,
           ]);
        $db->prepare('UPDATE communities SET post_count = post_count + 1 WHERE id = :id')
           ->execute(['id' => $communityId]);

        return true;
    }

    /**
     * Create a reply on an active post and notify the post owner if different from replier.
     */
    public static function addReply(int $postId, int $userId, string $replierName, string $content): ?int {
        if ($postId <= 0) {
            return null;
        }
        $db = getDB();
        $pChk = $db->prepare("SELECT cp.id FROM community_posts cp JOIN communities c ON cp.community_id = c.id WHERE cp.id = :pid AND cp.status = 'active' AND c.is_active = 1 LIMIT 1");
        $pChk->execute(['pid' => $postId]);
        if (!$pChk->fetch(PDO::FETCH_ASSOC)) {
            return null;
        }

        $db->prepare('INSERT INTO community_replies (post_id, user_id, content) VALUES (:pid, :uid, :content)')
           ->execute(['pid' => $postId, 'uid' => $userId, 'content' => $content]);
        $replyId = (int)$db->lastInsertId();
        $db->prepare('UPDATE community_posts SET replies_count = replies_count + 1 WHERE id = :id')
           ->execute(['id' => $postId]);

        try {
            $ownerStmt = $db->prepare('SELECT cp.user_id, cp.title, c.slug FROM community_posts cp JOIN communities c ON cp.community_id = c.id WHERE cp.id = ? LIMIT 1');
            $ownerStmt->execute([$postId]);
            $postRow = $ownerStmt->fetch(PDO::FETCH_ASSOC);
            if ($postRow && (int)$postRow['user_id'] !== $userId && class_exists('Notification')) {
                (new Notification())->send(
                    (int)$postRow['user_id'],
                    'New Community Reply',
                    $replierName . ' replied to your post' . (!empty($postRow['title']) ? ' "' . mb_strimwidth((string)$postRow['title'], 0, 50, '...') . '"' : ''),
                    'community_reply',
                    url('/communities/post/' . $postId),
                    'fa-comments'
                );
            }
        } catch (\Throwable $e) {
            error_log('Community reply notify error: ' . $e->getMessage());
        }

        return $replyId;
    }

    /**
     * Fetch incremental replies after a given reply ID for polling.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function pollReplies(int $postId, int $afterId): array {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT cr.id, cr.post_id, cr.user_id, cr.content, cr.created_at, u.full_name, u.role as user_role
            FROM community_replies cr
            JOIN community_posts cp ON cr.post_id = cp.id
            JOIN communities c ON cp.community_id = c.id
            JOIN users u ON cr.user_id = u.id
            WHERE cr.post_id = :pid AND cr.status = 'active' AND cp.status = 'active' AND c.is_active = 1 AND cr.id > :aid
            ORDER BY cr.id ASC
            LIMIT 30
        ");
        $stmt->execute(['pid' => $postId, 'aid' => $afterId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['time_ago'] = timeAgo((string)$r['created_at']);
        }
        unset($r);
        return $rows;
    }

    /**
     * Toggle post like for a user; returns null when post is missing/inactive or bool liked status.
     */
    public static function togglePostLike(int $postId, int $userId): ?bool {
        if ($postId <= 0) {
            return null;
        }
        $db = getDB();
        $pChk = $db->prepare("SELECT cp.id FROM community_posts cp JOIN communities c ON cp.community_id = c.id WHERE cp.id = :pid AND cp.status = 'active' AND c.is_active = 1 LIMIT 1");
        $pChk->execute(['pid' => $postId]);
        if (!$pChk->fetch(PDO::FETCH_ASSOC)) {
            return null;
        }

        $existing = $db->prepare('SELECT id FROM community_likes WHERE user_id = :uid AND post_id = :pid LIMIT 1');
        $existing->execute(['uid' => $userId, 'pid' => $postId]);

        if ($existing->fetch(PDO::FETCH_ASSOC)) {
            $db->prepare('DELETE FROM community_likes WHERE user_id = :uid AND post_id = :pid')
               ->execute(['uid' => $userId, 'pid' => $postId]);
            $db->prepare('UPDATE community_posts SET likes_count = GREATEST(0, likes_count - 1) WHERE id = :id')
               ->execute(['id' => $postId]);
            return false;
        }

        $db->prepare('INSERT INTO community_likes (user_id, post_id) VALUES (:uid, :pid)')
           ->execute(['uid' => $userId, 'pid' => $postId]);
        $db->prepare('UPDATE community_posts SET likes_count = likes_count + 1 WHERE id = :id')
           ->execute(['id' => $postId]);
        return true;
    }

    /**
     * Load a single active post with its ordered active replies.
     *
     * @return array{post: array<string, mixed>, replies: array<int, array<string, mixed>>}|null
     */
    public static function getPostDetail(int $postId): ?array {
        $db = getDB();
        $post = $db->prepare("
            SELECT cp.*, u.full_name, u.role as user_role, c.name as community_name, c.slug as community_slug
            FROM community_posts cp
            JOIN users u ON cp.user_id = u.id
            JOIN communities c ON cp.community_id = c.id
            WHERE cp.id = :id AND cp.status = 'active' AND c.is_active = 1 LIMIT 1
        ");
        $post->execute(['id' => $postId]);
        $postData = $post->fetch(PDO::FETCH_ASSOC);
        if (!$postData) {
            return null;
        }

        $replies = $db->prepare("
            SELECT cr.*, u.full_name, u.role as user_role
            FROM community_replies cr
            JOIN users u ON cr.user_id = u.id
            WHERE cr.post_id = :pid AND cr.status = 'active'
            ORDER BY cr.created_at ASC
        ");
        $replies->execute(['pid' => $postId]);

        return [
            'post'    => $postData,
            'replies' => $replies->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ];
    }
}
