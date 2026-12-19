<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Notifications</h1>
        <p class="dashboard-subtitle">Stay updated on your application status, interview schedules, and platform activity.</p>
    </div>
    <form action="<?= url('/notifications/read-all') ?>" method="POST" id="pageMarkAllReadForm" style="margin:0; <?= empty($notifications) ? 'display:none;' : '' ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary btn-sm"><i class="fas fa-check-double"></i> Mark All as Read</button>
    </form>
</div>

<div class="dashboard-card" id="notificationsPageCard">
    <div class="empty-state" id="notifPageEmptyState" style="padding:60px 20px; <?= !empty($notifications) ? 'display:none;' : '' ?>">
        <div class="empty-state-icon"><i class="far fa-bell-slash"></i></div>
        <div class="empty-state-title">All caught up!</div>
        <p class="empty-state-text">You have no unread notifications at this time.</p>
    </div>
    <div class="notification-list nh-d-flex nh-flex-col nh-gap-12" id="notifPageList">
        <?php foreach ($notifications as $notif): ?>
            <div class="notification-item <?= !$notif['is_read'] ? 'unread' : '' ?>" id="page-notif-item-<?= (int)$notif['id'] ?>" style="background:rgba(255,255,255,<?= !$notif['is_read'] ? '0.06' : '0.02' ?>); border:1px solid <?= !$notif['is_read'] ? 'var(--primary-light)' : 'var(--border-color)' ?>; border-radius:12px; padding:16px; display:flex; justify-content:space-between; align-items:center; transition:0.3s; gap:16px">
                <div style="display:flex; gap:14px; align-items:start">
                    <div class="notif-icon-box" style="width:36px; height:36px; border-radius:50%; background:var(--bg-secondary); display:flex; align-items:center; justify-content:center; flex-shrink:0; color:<?= !$notif['is_read'] ? 'var(--primary)' : 'var(--text-muted)' ?>">
                        <i class="fas <?= e($notif['icon'] ?? 'fa-bell') ?>"></i>
                    </div>
                    <div>
                        <h4 style="font-size:14px; margin-bottom:4px; font-family:var(--font-display); font-weight:<?= !$notif['is_read'] ? '700' : '600' ?>"><?= e($notif['title']) ?></h4>
                        <p class="nh-fs-13 nh-c-muted nh-mb-6"><?= e($notif['message']) ?></p>
                        <span class="nh-fs-11 nh-c-muted"><?= timeAgo($notif['created_at']) ?></span>
                    </div>
                </div>
                
                <div class="nh-d-flex nh-gap-8 nh-ai-center nh-shrink-0">
                    <?php if (!empty($notif['link'])): ?>
                        <a href="<?= e($notif['link']) ?>" class="btn btn-ghost btn-sm nh-p-6-12 nh-fs-12">View details</a>
                    <?php endif; ?>
                    
                    <?php if (!$notif['is_read']): ?>
                        <form action="<?= e(url('/notifications/read/' . $notif['id'])) ?>" method="POST" class="notif-page-read-form nh-m-0" data-id="<?= (int)$notif['id'] ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-ghost btn-sm nh-p-6 nh-c-primary" title="Mark as Read" aria-label="Mark as Read">
                                <i class="fas fa-check"></i>
                            </button>
                        </form>
                    <?php endif; ?>

                    <form action="<?= e(url('/notifications/dismiss/' . $notif['id'])) ?>" method="POST" class="notif-page-dismiss-form nh-m-0" data-id="<?= (int)$notif['id'] ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-ghost btn-sm nh-p-6 nh-c-muted" title="Dismiss Notification" aria-label="Dismiss Notification">
                            <i class="fas fa-times"></i>
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    const list = document.getElementById('notifPageList');
    const empty = document.getElementById('notifPageEmptyState');
    const markAllForm = document.getElementById('pageMarkAllReadForm');
    if (!list) return;

    const getCsrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || <?= safeJson(csrf_token()) ?>;
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[m]));

    function checkEmptyState() {
        const count = list.querySelectorAll('.notification-item').length;
        if (empty) empty.style.display = count === 0 ? 'block' : 'none';
        if (markAllForm) markAllForm.style.display = count > 0 ? '' : 'none';
    }

    if (markAllForm) {
        markAllForm.addEventListener('submit', function(e) {
            e.preventDefault();
            fetch(markAllForm.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': getCsrf() },
                credentials: 'same-origin'
            })
            .then(r => r.json())
            .then(res => {
                if (res && res.success) {
                    list.querySelectorAll('.notification-item.unread').forEach(row => {
                        row.classList.remove('unread');
                        row.style.borderColor = 'var(--border-color)';
                        row.querySelector('.notif-page-read-form')?.remove();
                    });
                    if (window.NexHireRealtime) {
                        window.NexHireRealtime.updateNotificationBadges(0);
                        window.NexHireRealtime.notifyTabsSync();
                    }
                    if (typeof showToast === 'function') showToast('All notifications marked as read.', 'success');
                }
            })
            .catch(() => {});
        });
    }

    list.addEventListener('submit', function(e) {
        const readForm = e.target.closest('.notif-page-read-form');
        if (readForm) {
            e.preventDefault();
            const id = readForm.dataset.id;
            fetch(readForm.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': getCsrf() },
                credentials: 'same-origin'
            })
            .then(r => r.json())
            .then(res => {
                if (res && res.success) {
                    const row = document.getElementById('page-notif-item-' + id);
                    if (row) {
                        row.classList.remove('unread');
                        row.style.borderColor = 'var(--border-color)';
                    }
                    readForm.remove();
                    if (window.NexHireRealtime) window.NexHireRealtime.notifyTabsSync();
                }
            })
            .catch(() => {});
            return;
        }

        const dismissForm = e.target.closest('.notif-page-dismiss-form');
        if (dismissForm) {
            e.preventDefault();
            const id = dismissForm.dataset.id;
            const row = document.getElementById('page-notif-item-' + id);
            fetch(dismissForm.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': getCsrf() },
                credentials: 'same-origin'
            })
            .then(r => r.json())
            .then(res => {
                if (res && res.success) {
                    if (row) {
                        row.style.opacity = '0';
                        row.style.transform = 'translateX(20px)';
                        setTimeout(() => { row.remove(); checkEmptyState(); }, 220);
                    }
                    if (res.unread_count !== undefined && window.NexHireRealtime) {
                        window.NexHireRealtime.updateNotificationBadges(res.unread_count);
                        window.NexHireRealtime.notifyTabsSync();
                    }
                }
            })
            .catch(() => {});
        }
    });

    function onNewNotif(e) {
        const n = e.detail;
        if (!n || !n.id || document.getElementById('page-notif-item-' + n.id)) return;
        const safeLink = (n.link && !/^(javascript|data):/i.test(String(n.link).trim())) ? esc(n.link) : '';
        const item = document.createElement('div');
        item.className = 'notification-item unread live-card-highlight';
        item.id = 'page-notif-item-' + parseInt(n.id, 10);
        item.style.cssText = 'background:rgba(108,99,255,0.06); border:1px solid var(--primary-light); border-radius:12px; padding:16px; display:flex; justify-content:space-between; align-items:center; transition:0.3s; gap:16px;';
        item.innerHTML = `
            <div style="display:flex; gap:14px; align-items:start">
                <div class="notif-icon-box" style="width:36px; height:36px; border-radius:50%; background:var(--bg-secondary); display:flex; align-items:center; justify-content:center; flex-shrink:0; color:var(--primary)">
                    <i class="fas ${esc(n.icon || 'fa-bell')}"></i>
                </div>
                <div>
                    <h4 style="font-size:14px; margin-bottom:4px; font-family:var(--font-display); font-weight:700">${esc(n.title)}</h4>
                    <p style="font-size:13px; color:var(--text-muted); margin-bottom:6px">${esc(n.message)}</p>
                    <span style="font-size:11px; color:var(--text-muted)">${esc(n.time_ago || 'just now')}</span>
                </div>
            </div>
            <div style="display:flex; gap:8px; align-items:center; flex-shrink:0">
                ${safeLink ? `<a href="${safeLink}" class="btn btn-ghost btn-sm" style="padding:6px 12px; font-size:12px">View details</a>` : ''}
                <form action="<?= url('/notifications/read/') ?>${parseInt(n.id, 10)}" method="POST" class="notif-page-read-form" data-id="${parseInt(n.id, 10)}" style="margin:0">
                    <input type="hidden" name="_csrf_token" value="${getCsrf()}">
                    <button type="submit" class="btn btn-ghost btn-sm" style="padding:6px; color:var(--primary)" title="Mark as Read" aria-label="Mark as Read"><i class="fas fa-check"></i></button>
                </form>
                <form action="<?= url('/notifications/dismiss/') ?>${parseInt(n.id, 10)}" method="POST" class="notif-page-dismiss-form" data-id="${parseInt(n.id, 10)}" style="margin:0">
                    <input type="hidden" name="_csrf_token" value="${getCsrf()}">
                    <button type="submit" class="btn btn-ghost btn-sm" style="padding:6px; color:var(--text-muted)" title="Dismiss Notification" aria-label="Dismiss Notification"><i class="fas fa-times"></i></button>
                </form>
            </div>
        `;
        list.insertBefore(item, list.firstChild);
        checkEmptyState();
    }

    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener(window, 'nexhire:new_notification', onNewNotif);
    } else {
        window.addEventListener('nexhire:new_notification', onNewNotif);
    }
})();
</script>
