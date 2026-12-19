<div style="padding-top:calc(var(--header-height) + 40px)">
<div class="container container-narrow">
    <a href="<?= e(url('/communities/' . $post['community_slug'])) ?>" class="auth-back mb-2"><i class="fas fa-arrow-left"></i> Back to <?= e($post['community_name']) ?></a>

    <!-- Post -->
    <div class="glass-card fade-in-up nh-p-28 nh-mb-24">
        <div class="nh-d-flex nh-gap-14 nh-mb-16">
            <div style="width:48px;height:48px;border-radius:50%;background:var(--primary);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:18px;flex-shrink:0"><?= e(strtoupper(substr($post['full_name'],0,1))) ?></div>
            <div>
                <div class="nh-fw-700 nh-fs-15 nh-c-text"><?= e($post['full_name']) ?> <span class="nh-fs-12 nh-c-muted nh-fw-400">· <?= e(ucfirst($post['user_role'])) ?></span></div>
                <div class="nh-fs-12 nh-c-muted"><?= timeAgo($post['created_at']) ?> · <?= e(ucfirst($post['post_type'])) ?></div>
            </div>
        </div>

        <?php if ($post['title']): ?><h1 style="font-size:1.5rem;margin-bottom:12px;font-family:var(--font-heading)"><?= e($post['title']) ?></h1><?php endif; ?>
        <div style="font-size:15px;color:var(--text-secondary);line-height:1.8;margin-bottom:16px"><?= nl2br(e($post['content'])) ?></div>

        <div style="display:flex;gap:16px;padding-top:14px;border-top:1px solid var(--border-color);font-size:14px;color:var(--text-muted)">
            <span><i class="fas fa-heart"></i> <?= (int)$post['likes_count'] ?> likes</span>
            <span><i class="fas fa-comment"></i> <span id="communityReplyCount"><?= count($replies) ?></span> replies</span>
        </div>
    </div>

    <!-- Reply Form -->
    <?php if (Session::isLoggedIn()): ?>
    <div class="glass-card fade-in-up nh-p-20 nh-mb-24">
        <div id="communityReplyAlert" style="display:none; margin-bottom:12px; padding:10px 14px; border-radius:10px; font-size:13px;"></div>
        <form method="POST" action="<?= url('/communities/reply') ?>" id="communityReplyForm">
            <?= csrf_field() ?>
            <input type="hidden" name="post_id" value="<?= (int)$post['id'] ?>">
            <div class="form-group nh-mb-10"><label for="communityReplyInput" class="sr-only">Write a reply</label><textarea name="content" id="communityReplyInput" class="form-control" style="height:80px;font-size:14px" placeholder="Write a reply..." required></textarea></div>
            <?= CaptchaService::renderWidget('community_reply') ?>
            <button type="submit" id="communityReplySubmitBtn" class="btn btn-primary btn-sm"><i class="fas fa-reply"></i> Reply</button>
        </form>
    </div>
    <?php else: ?>
    <div class="glass-card fade-in-up" style="padding:20px;margin-bottom:24px;position:relative;overflow:hidden;border:1px dashed var(--primary)">
        <div style="filter:blur(1px);opacity:0.6;pointer-events:none">
            <div class="form-group nh-mb-10"><textarea disabled aria-label="Reply preview (login required)" class="form-control" style="height:60px;font-size:14px" placeholder="Write a reply..."></textarea></div>
            <button type="button" disabled class="btn btn-primary btn-sm"><i class="fas fa-reply"></i> Reply</button>
        </div>
        <div style="position:absolute;top:0;left:0;width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;background:var(--bg-input);cursor:pointer;z-index:2" data-csp-click="showAuthPromptModal" data-csp-arg0="Reply to Discussion" data-csp-arg1="Sign in or create a free account to join the discussion and share your thoughts.">
            <span class="premium-pill" style="font-weight:700;font-size:13px;padding:6px 14px;background:var(--primary);color:#fff;border:1px solid rgba(255,255,255,0.2);box-shadow:0 4px 15px rgba(108,99,255,0.4)"><i class="fas fa-reply"></i> Write a Reply (Login Required)</span>
        </div>
    </div>
    <?php endif; ?>

    <!-- Replies -->
    <div id="communityRepliesContainer">
    <?php $lastReplyId = 0; foreach ($replies as $r): if ((int)$r['id'] > $lastReplyId) $lastReplyId = (int)$r['id']; ?>
    <div class="glass-card fade-in-up" data-reply-id="<?= (int)$r['id'] ?>" style="padding:18px;margin-bottom:10px;margin-left:30px;border-left:3px solid var(--primary)">
        <div class="nh-d-flex nh-gap-10 nh-mb-10">
            <div style="width:34px;height:34px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;color:#000;font-weight:700;font-size:13px;flex-shrink:0"><?= e(strtoupper(substr($r['full_name'],0,1))) ?></div>
            <div>
                <div class="nh-fw-700 nh-fs-13 nh-c-text"><?= e($r['full_name']) ?> <span class="nh-fs-11 nh-c-muted nh-fw-400"><?= e(ucfirst($r['user_role'])) ?></span></div>
                <div class="nh-fs-11 nh-c-muted"><?= timeAgo($r['created_at']) ?></div>
            </div>
        </div>
        <p class="nh-fs-14 nh-c-sec nh-lh-17"><?= nl2br(e($r['content'])) ?></p>
    </div>
    <?php endforeach; ?>
    </div>

    <?php if (empty($replies)): ?>
    <div id="communityNoReplies" style="text-align:center;padding:30px;color:var(--text-muted)">No replies yet. Be the first to respond!</div>
    <?php endif; ?>
</div>
</div>
<div style="height:60px"></div>

<script nonce="<?= cspNonce() ?>">
(function() {
    const postId = <?= (int)$post['id'] ?>;
    let highestReplyId = <?= (int)$lastReplyId ?>;
    const container = document.getElementById('communityRepliesContainer');
    const countEl = document.getElementById('communityReplyCount');
    const emptyEl = document.getElementById('communityNoReplies');
    const form = document.getElementById('communityReplyForm');
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[m]));

    function appendReplyCard(r) {
        if (!container || !r) return;
        const rid = parseInt(r.id || '0', 10);
        if (rid > 0 && container.querySelector('[data-reply-id="' + rid + '"]')) return;
        if (rid > highestReplyId) highestReplyId = rid;
        if (emptyEl) emptyEl.remove();

        const roleLabel = r.user_role ? (r.user_role.charAt(0).toUpperCase() + r.user_role.slice(1)) : 'Member';
        const div = document.createElement('div');
        div.className = 'glass-card live-card-highlight';
        if (rid > 0) div.setAttribute('data-reply-id', String(rid));
        div.style.cssText = 'padding:18px;margin-bottom:10px;margin-left:30px;border-left:3px solid var(--primary)';
        div.innerHTML = `
            <div style="display:flex;gap:10px;margin-bottom:10px">
                <div style="width:34px;height:34px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;color:#000;font-weight:700;font-size:13px;flex-shrink:0">${esc((r.full_name || 'U').charAt(0).toUpperCase())}</div>
                <div>
                    <div style="font-weight:700;font-size:13px;color:var(--text-primary)">${esc(r.full_name)} <span style="font-size:11px;color:var(--text-muted);font-weight:400">${esc(roleLabel)}</span></div>
                    <div style="font-size:11px;color:var(--text-muted)">${esc(r.time_ago || 'just now')}</div>
                </div>
            </div>
            <p style="font-size:14px;color:var(--text-secondary);line-height:1.7">${esc(r.content).replace(/\r\n|\n|\r/g, '<br>')}</p>
        `;
        container.appendChild(div);
        if (countEl) countEl.textContent = String((parseInt(countEl.textContent || '0', 10) || 0) + 1);
    }

    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const btn = document.getElementById('communityReplySubmitBtn');
            const alertEl = document.getElementById('communityReplyAlert');
            const input = document.getElementById('communityReplyInput');
            if (btn) btn.disabled = true;
            if (alertEl) alertEl.style.display = 'none';

            fetch(form.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
                credentials: 'same-origin'
            })
            .then(r => r.json())
            .then(data => {
                if (btn) btn.disabled = false;
                if (data && data.success && data.reply) {
                    appendReplyCard(data.reply);
                    if (input) input.value = '';
                    if (typeof window.nexhireResetCaptchas === 'function') window.nexhireResetCaptchas();
                    if (typeof showToast === 'function') showToast('Reply posted!', 'success');
                } else {
                    if (alertEl) {
                        alertEl.textContent = (data && (data.error || data.message)) || 'Unable to post reply.';
                        alertEl.style.background = 'rgba(239,68,68,0.1)';
                        alertEl.style.color = '#ef4444';
                        alertEl.style.display = 'block';
                    }
                }
            })
            .catch(() => {
                if (btn) btn.disabled = false;
            });
        });
    }

    setInterval(function() {
        if (document.hidden) return;
        fetch('<?= url('/api/communities/post/' . (int)$post['id'] . '/replies') ?>?after_id=' + highestReplyId, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(r => r.json())
        .then(data => {
            if (data && data.success && Array.isArray(data.replies)) {
                data.replies.forEach(appendReplyCard);
            }
        })
        .catch(() => {});
    }, 5000);
})();
</script>
