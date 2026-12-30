<?php
/**
 * NexHire — Community Controller
 * Professional communities: browse, join, post, reply, like
 */
class CommunityController extends Controller {

    /**
     * List all communities (public)
     */
    public function index(): void {
        if (!$this->requireModuleEnabled('module_communities_enabled', 'Communities')) return;
        $search = trim((string)($_GET['search'] ?? ''));
        $category = trim((string)($_GET['category'] ?? ''));

        $data = \App\Services\CommunityService::listCommunities(
            $search,
            $category,
            Session::isLoggedIn() ? (int)Session::userId() : null
        );

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $this->view('pages.communities', [
            'pageTitle'       => 'Professional Communities | ' . $siteName,
            'metaDescription' => 'Connect, collaborate, and share industry knowledge with verified professionals, developers, and recruiters across specialized career communities.',
            'metaKeywords'    => 'professional communities, developer communities, career networking India, tech discussions, job seeker groups, peer career advice',
            'communities'     => $data['communities'],
            'myMemberships'   => $data['myMemberships'],
            'search'          => $search,
            'category'        => $category,
        ]);
    }

    /**
     * Community detail / feed (public viewing, login to participate)
     */
    public function show(string $slug): void {
        if (!$this->requireModuleEnabled('module_communities_enabled', 'Communities')) return;
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 15;

        $feed = \App\Services\CommunityService::getCommunityFeed(
            $slug,
            $page,
            $perPage,
            Session::isLoggedIn() ? (int)Session::userId() : null
        );
        if ($feed === null) {
            http_response_code(404);
            $this->view('errors.404', ['pageTitle' => 'Community Not Found']);
            return;
        }

        $community = $feed['community'];
        $total = $feed['total'];
        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $this->view('pages.community-detail', [
            'pageTitle'       => $community['name'] . ' Community',
            'metaDescription' => 'Join discussions, ask questions, and network with members of the ' . ($community['name'] ?? 'Professional') . ' community on ' . $siteName . '.',
            'community'       => $community,
            'posts'           => $feed['posts'],
            'members'         => $feed['members'],
            'isMember'        => $feed['isMember'],
            'total'           => $total,
            'totalPages'      => ceil($total / $perPage),
            'currentPage'     => $page,
        ]);
    }

    /**
     * Join community
     */
    public function join(string $id): void {
        if (!$this->requireModuleEnabled('module_communities_enabled', 'Communities')) return;
        $this->requireAuth();
        if (!$this->validateCsrf()) return;

        $status = \App\Services\CommunityService::joinCommunity((int)$id, (int)Session::userId());
        if ($status === 'not_found') {
            $this->flash('error', 'Community not found.');
        } elseif ($status === 'joined') {
            $this->flash('success', 'You joined the community!');
        } else {
            $this->flash('info', 'You are already a member.');
        }
        $this->back();
    }

    /**
     * Leave community
     */
    public function leave(string $id): void {
        if (!$this->requireModuleEnabled('module_communities_enabled', 'Communities')) return;
        $this->requireAuth();
        if (!$this->validateCsrf()) return;

        \App\Services\CommunityService::leaveCommunity((int)$id, (int)Session::userId());
        $this->flash('success', 'You left the community.');
        $this->back();
    }

    /**
     * Create post in community (must be member)
     */
    public function createPost(): void {
        if (!$this->requireModuleEnabled('module_communities_enabled', 'Communities')) return;
        $this->requireAuth();
        if (!$this->validateCsrf()) return;

        $botCheck = CaptchaService::checkBotTraps('community_post', 2);
        if (!$botCheck['success']) {
            $this->flash('error', $botCheck['error']);
            $this->back();
            return;
        }
        $captchaToken = CaptchaService::extractTokenFromRequest();
        $verifyResult = CaptchaService::verify($captchaToken);
        if (!$verifyResult['success']) {
            $this->flash('error', $verifyResult['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->back();
            return;
        }

        $communityId = (int)$this->input('community_id');
        $content = trim((string)$this->input('content', ''));
        $title = trim((string)$this->input('title', ''));
        $postType = strtolower(trim((string)$this->input('post_type', 'discussion')));
        if (!in_array($postType, ['discussion', 'question', 'tip'], true)) {
            $postType = 'discussion';
        }

        if ($content === '') {
            $this->flash('error', 'Post content is required.');
            $this->back();
            return;
        }
        if (mb_strlen($title) > 255) {
            $this->flash('error', 'Post title cannot exceed 255 characters.');
            $this->back();
            return;
        }
        if (mb_strlen($content) > 10000) {
            $this->flash('error', 'Post content cannot exceed 10,000 characters.');
            $this->back();
            return;
        }

        $created = \App\Services\CommunityService::createPost(
            $communityId,
            (int)Session::userId(),
            $title !== '' ? $title : null,
            $content,
            $postType
        );
        if (!$created) {
            $this->flash('error', 'You must join the community first.');
            $this->back();
            return;
        }

        $this->flash('success', 'Post published!');
        $this->back();
    }

    /**
     * Reply to a post
     */
    public function reply(): void {
        if (!$this->requireModuleEnabled('module_communities_enabled', 'Communities')) return;
        $this->requireAuth();
        if (!$this->validateCsrf()) return;

        $botCheck = CaptchaService::checkBotTraps('community_reply', 2);
        if (!$botCheck['success']) {
            $this->flash('error', $botCheck['error']);
            $this->back();
            return;
        }
        $captchaToken = CaptchaService::extractTokenFromRequest();
        $verifyResult = CaptchaService::verify($captchaToken);
        if (!$verifyResult['success']) {
            $this->flash('error', $verifyResult['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->back();
            return;
        }

        $postId = (int)$this->input('post_id');
        $content = trim((string)$this->input('content', ''));
        if ($content === '') {
            $this->flash('error', 'Reply cannot be empty.');
            $this->back();
            return;
        }

        $replierName = (string)Session::get('user_name', 'Someone');
        $replyId = \App\Services\CommunityService::addReply($postId, (int)Session::userId(), $replierName, $content);
        if ($replyId === null) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Discussion post not found.'], 404);
                return;
            }
            $this->flash('error', 'Discussion post not found.');
            $this->back();
            return;
        }

        if ($this->isAjax()) {
            $this->json([
                'success' => true,
                'message' => 'Reply posted!',
                'reply'   => [
                    'id'        => $replyId,
                    'full_name' => Session::get('user_name', 'User'),
                    'user_role' => Session::get('user_role', 'member'),
                    'content'   => $content,
                    'time_ago'  => 'just now',
                ],
            ]);
            return;
        }

        $this->flash('success', 'Reply posted!');
        $this->back();
    }

    /**
     * Real-time incremental replies poll for live community discussions
     */
    public function pollReplies(string $id): void {
        if (!$this->requireModuleEnabled('module_communities_enabled', 'Communities')) return;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $postId = (int)$id;
        $afterId = max(0, (int)($this->input('after_id') ?? 0));
        $rows = \App\Services\CommunityService::pollReplies($postId, $afterId);

        $this->json([
            'success' => true,
            'replies' => $rows,
        ]);
    }

    /**
     * Like/unlike a post
     */
    public function likePost(string $id): void {
        if (!$this->requireModuleEnabled('module_communities_enabled', 'Communities')) return;
        $this->requireAuth();
        if (!$this->validateCsrf()) return;

        $liked = \App\Services\CommunityService::togglePostLike((int)$id, (int)Session::userId());
        if ($liked === null) {
            $this->json(['success' => false, 'error' => 'Discussion post not found.'], 404);
            return;
        }

        $this->json([
            'success' => true,
            'liked'   => $liked,
            'message' => $liked ? 'Post liked!' : 'Post unliked.',
        ]);
    }

    /**
     * View post with replies
     */
    public function viewPost(string $id): void {
        if (!$this->requireModuleEnabled('module_communities_enabled', 'Communities')) return;
        $detail = \App\Services\CommunityService::getPostDetail((int)$id);
        if ($detail === null) {
            http_response_code(404);
            $this->view('errors.404', ['pageTitle' => 'Post Not Found']);
            return;
        }

        $postData = $detail['post'];
        $rawSnippet = trim((string)preg_replace('/\s+/', ' ', strip_tags((string)($postData['content'] ?? ''))));
        $descSnippet = mb_strlen($rawSnippet) > 155 ? mb_substr($rawSnippet, 0, 152) . '...' : $rawSnippet;
        $metaDesc = ($postData['title'] ? $postData['title'] . ' - ' : '') . ($descSnippet ?: ('Join the discussion in ' . ($postData['community_name'] ?? 'Community') . ' on ' . getSetting('site_name', APP_NAME) . '.'));

        $this->view('pages.community-post', [
            'pageTitle'       => ($postData['title'] ?: 'Discussion') . ' | Community',
            'metaDescription' => $metaDesc,
            'post'            => $postData,
            'replies'         => $detail['replies'],
        ]);
    }
}
