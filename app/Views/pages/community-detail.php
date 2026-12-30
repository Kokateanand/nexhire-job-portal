<div style="padding-top:calc(var(--header-height) + 40px)">
<div class="container">
    <a href="<?= url('/communities') ?>" class="auth-back mb-2"><i class="fas fa-arrow-left"></i> All Communities</a>

    <!-- Community Header -->
    <div class="glass-card fade-in-up" style="padding:0;overflow:hidden;margin-bottom:30px">
        <?php
        $bannerBg = trim((string)($community['cover_color'] ?? '#4f46e5'));
        if (strcasecmp($bannerBg, '#6c63ff') === 0 || strcasecmp($bannerBg, 'var(--primary)') === 0) {
            $bannerBg = '#4f46e5';
        }
        ?>
        <div style="background:linear-gradient(135deg, rgba(15, 23, 42, 0.72), rgba(15, 23, 42, 0.56)), <?= e($bannerBg) ?>;padding:40px;display:flex;align-items:center;gap:24px;flex-wrap:wrap">
            <div style="width:80px;height:80px;border-radius:20px;background:rgba(255,255,255,0.2);backdrop-filter:blur(10px);display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden">
                <?php if (!empty($community['image_path'])): ?>
                    <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $community['image_path'])) ?>" alt="<?= e($community['name']) ?> banner" width="80" height="80" class="nh-w-100 nh-h-100 nh-obj-cover">
                <?php else: ?>
                    <i class="fas <?= e($community['icon']) ?> nh-fs-36 nh-c-white"></i>
                <?php endif; ?>
            </div>
            <div class="nh-flex-1 nh-c-white">
                <h1 style="font-size:1.8rem;margin-bottom:6px;color:#fff"><?= e($community['name']) ?></h1>
                <p class="nh-c-white nh-fs-14 nh-mb-8"><?= e($community['description']) ?></p>
                <div style="display:flex;gap:20px;font-size:13px;color:#f1f5f9">
                    <span><i class="fas fa-users"></i> <?= number_format($community['member_count']) ?> members</span>
                    <span><i class="fas fa-comments"></i> <?= (int)$total ?> posts</span>
                </div>
            </div>
            <div>
                <?php if (Session::isLoggedIn()): ?>
                    <?php if ($isMember): ?>
                    <form method="POST" action="<?= e(url('/communities/leave/' . $community['id'])) ?>"><?= csrf_field() ?><button type="submit" class="btn" style="background:rgba(255,255,255,0.2);color:#fff;border:1px solid rgba(255,255,255,0.3)"><i class="fas fa-sign-out-alt"></i> Leave</button></form>
                    <?php else: ?>
                    <form method="POST" action="<?= e(url('/communities/join/' . $community['id'])) ?>"><?= csrf_field() ?><button type="submit" class="btn" style="background:#fff;color:#4338ca;font-weight:700"><i class="fas fa-plus"></i> Join Community</button></form>
                    <?php endif; ?>
                <?php else: ?>
                <button type="button" class="btn" data-csp-click="showAuthPromptModal" data-csp-arg0="Join Community" data-csp-arg1="To join this community, post discussions, upvote ideas, and network with members, please log in or sign up." style="background:#fff;color:#4338ca;font-weight:700">Join Community</button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="grid responsive-split-sidebar nh-split-sidebar-320 nh-gap-30">
        <!-- Feed -->
        <div>
            <!-- New Post Form -->
            <?php if (!Session::isLoggedIn()): ?>
            <div class="glass-card fade-in-up" style="padding:20px;margin-bottom:24px;position:relative;overflow:hidden;border:1px dashed var(--primary)">
                <div style="filter:blur(1px);opacity:0.6;pointer-events:none">
                    <div class="form-group nh-mb-10"><input type="text" disabled aria-label="Post title preview (login required)" class="form-control nh-fs-14" placeholder="Post title (optional)"></div>
                    <div class="form-group nh-mb-10"><textarea disabled aria-label="Post content preview (login required)" class="form-control" style="height:80px;font-size:14px" placeholder="Share something with the community..."></textarea></div>
                    <div class="nh-d-flex nh-jc-between nh-ai-center">
                        <select disabled aria-label="Post category preview (login required)" class="form-control nh-maxw-150 nh-w-auto nh-fs-13"><option>💬 Discussion</option></select>
                        <button type="button" disabled class="btn btn-primary btn-sm"><i class="fas fa-paper-plane"></i> Post</button>
                    </div>
                </div>
                <div style="position:absolute;top:0;left:0;width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;background:var(--bg-input);cursor:pointer;z-index:2" data-csp-click="showAuthPromptModal" data-csp-arg0="Create a Post" data-csp-arg1="Sign in or register a free account to share insights, tips, or ask questions with the community.">
                    <span class="premium-pill" style="font-weight:700;font-size:13px;padding:8px 16px;background:var(--primary);color:#fff;border:1px solid rgba(255,255,255,0.2);box-shadow:0 4px 15px rgba(108,99,255,0.4)"><i class="fas fa-pen"></i> Write a Post (Login Required)</span>
                </div>
            </div>
            <?php elseif (!$isMember): ?>
            <div class="glass-card fade-in-up" style="padding:20px;margin-bottom:24px;border:1px dashed var(--border-color);text-align:center">
                <p class="nh-c-sec nh-fs-14 nh-mb-10"><i class="fas fa-info-circle"></i> You must join this community to write a post.</p>
                <form method="POST" action="<?= e(url('/communities/join/' . $community['id'])) ?>"><?= csrf_field() ?><button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Join Community</button></form>
            </div>
            <?php else: ?>
            <div class="glass-card fade-in-up nh-p-20 nh-mb-24">
                <form method="POST" action="<?= url('/communities/post') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="community_id" value="<?= (int)$community['id'] ?>">
                    <div class="form-group nh-mb-10"><label for="communityPostTitle" class="sr-only">Post title (optional)</label><input id="communityPostTitle" type="text" name="title" class="form-control nh-fs-14" placeholder="Post title (optional)"></div>
                    <div class="form-group nh-mb-10"><label for="communityPostContent" class="sr-only">Post content</label><textarea id="communityPostContent" name="content" class="form-control" style="height:80px;font-size:14px" placeholder="Share something with the community..." required></textarea></div>
                    <?= CaptchaService::renderWidget('community_post') ?>
                    <div class="nh-d-flex nh-jc-between nh-ai-center">
                        <label for="communityPostType" class="sr-only">Post category</label>
                        <select id="communityPostType" name="post_type" class="form-control nh-maxw-150 nh-w-auto nh-fs-13"><option value="discussion">💬 Discussion</option><option value="question">❓ Question</option><option value="tip">💡 Tip</option></select>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane"></i> Post</button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Posts -->
            <?php foreach ($posts as $p): ?>
            <div class="glass-card fade-in-up nh-p-20 nh-mb-14">
                <?php if ($p['is_pinned']): ?><div class="nh-fs-11 nh-c-warning nh-fw-700 nh-mb-6"><i class="fas fa-thumbtack"></i> PINNED</div><?php endif; ?>
                
                <div class="nh-d-flex nh-gap-12 nh-mb-12">
                    <div style="width:40px;height:40px;border-radius:50%;background:var(--primary);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:15px;flex-shrink:0"><?= e(strtoupper(substr($p['full_name'],0,1))) ?></div>
                    <div>
                        <div class="nh-fw-700 nh-fs-14 nh-c-text"><?= e($p['full_name']) ?> <span class="nh-fs-11 nh-c-muted nh-fw-400"><?= e(ucfirst($p['user_role'])) ?></span></div>
                        <div class="nh-fs-11 nh-c-muted"><?= timeAgo($p['created_at']) ?> · <?= ['discussion'=>'💬','question'=>'❓','tip'=>'💡','announcement'=>'📢'][$p['post_type']] ?? '' ?> <?= e(ucfirst($p['post_type'])) ?></div>
                    </div>
                </div>

                <?php if ($p['title']): ?><h2 class="nh-fs-16 nh-mb-8 nh-c-text"><?= e($p['title']) ?></h2><?php endif; ?>
                <p class="nh-fs-14 nh-c-sec nh-lh-17 nh-mb-14"><?= nl2br(e(substr($p['content'], 0, 500))) ?></p>

                <div class="nh-d-flex nh-gap-16 nh-pt-10 nh-bt-border">
                    <button type="button" class="btn btn-ghost btn-sm nh-fs-13" data-csp-click="likePost" data-csp-arg0="<?= (int)$p['id'] ?>" data-csp-arg0-type="number" data-csp-arg1-type="this"><i class="fas fa-heart"></i> <?= (int)$p['likes_count'] ?></button>
                    <a href="<?= e(url('/communities/post/' . $p['id'])) ?>" class="btn btn-ghost btn-sm nh-fs-13"><i class="fas fa-comment"></i> <?= (int)$p['reply_count'] ?> replies</a>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if (empty($posts)): ?>
            <div style="text-align:center;padding:50px;color:var(--text-muted)">
                <i class="fas fa-comments" style="font-size:40px;margin-bottom:12px;display:block;opacity:0.3"></i>
                <?php if (!empty($totalPages) && (int)($currentPage ?? 1) > (int)$totalPages): ?>
                    <p>Page <?= (int)$currentPage ?> is beyond the <?= (int)$totalPages ?> available page(s).</p>
                    <a href="?page=1" class="btn btn-primary btn-sm mt-2">Back to Page 1</a>
                <?php else: ?>
                    <p>No posts yet. Be the first to post!</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="nh-d-flex nh-gap-8 nh-jc-center nh-mt-20">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a href="?page=<?= (int)$i ?>" class="btn <?= $i === $currentPage ? 'btn-primary' : 'btn-ghost' ?> btn-sm"><?= (int)$i ?></a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Sidebar -->
        <aside>
            <div class="glass-card" style="padding:20px;position:sticky;top:calc(var(--header-height)+20px)">
                <h2 style="margin-bottom:16px;font-size:1rem;"><i class="fas fa-users"></i> Recent Members</h2>
                <?php foreach ($members as $m): ?>
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-10">
                    <div style="width:32px;height:32px;border-radius:50%;background:var(--primary);display:flex;align-items:center;justify-content:center;color:#fff;font-size:12px;font-weight:700"><?= e(strtoupper(substr($m['full_name'],0,1))) ?></div>
                    <div><div class="nh-fs-13 nh-fw-600 nh-c-text"><?= e($m['full_name']) ?></div><div class="nh-fs-11 nh-c-muted"><?= e(ucfirst($m['role'])) ?></div></div>
                </div>
                <?php endforeach; ?>
            </div>
        </aside>
    </div>
</div>
</div>
<div style="height:60px"></div>

<script nonce="<?= cspNonce() ?>">
function likePost(id, btn) {
    if (!window.isLoggedIn) {
        showAuthPromptModal('Like Discussion Post', 'Sign in to like discussion posts and show appreciation for helpful insights shared by community members.');
        return;
    }
    fetch('<?= url('/communities/like/') ?>' + id, { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded'}, body:'csrf_token=<?= csrf_token() ?>' })
    .then(r => r.json().then(d => ({ ok: r.ok, d }))).then(({ ok, d }) => {
        if (!ok || !d || !d.success) {
            if (typeof window.showToast === 'function') {
                window.showToast((d && d.error) ? d.error : 'Unable to update like right now.', 'error');
            }
            return;
        }
        const cnt = Math.max(0, (parseInt(btn.textContent, 10) || 0) + (d.liked ? 1 : -1));
        btn.innerHTML = '<i class="fas fa-heart" style="' + (d.liked?'color:var(--danger)':'') + '"></i> ' + cnt;
        if (typeof window.showToast === 'function') {
            window.showToast(d.message || (d.liked ? 'Post liked!' : 'Post unliked.'), d.liked ? 'success' : 'info');
        }
    });
}
if (window.NexHireActions) {
    window.NexHireActions.register({ likePost: likePost });
}
</script>
