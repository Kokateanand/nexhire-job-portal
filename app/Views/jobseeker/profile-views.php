<div class="dashboard-header" style="margin-bottom:30px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">👁️ Who Viewed My Profile</h1>
        <p class="nh-c-sec">See which recruiters and companies have viewed your profile.</p>
    </div>
</div>

<div id="profileViewsWrapper">
<?php if (empty($views)): ?>
<div class="glass-card" id="profileViewsEmpty" style="padding:60px;text-align:center">
    <i class="fas fa-eye-slash" style="font-size:50px;color:var(--text-muted);opacity:0.3;margin-bottom:16px;display:block"></i>
    <h3 class="nh-c-muted nh-mb-8">No Profile Views Yet</h3>
    <p class="nh-c-muted nh-fs-14">Complete your profile and make it visible to recruiters to get views.</p>
    <a href="<?= url('/seeker/profile') ?>" class="btn btn-primary nh-mt-16"><i class="fas fa-user-edit"></i> Update Profile</a>
</div>
<?php else: ?>
<div class="glass-card nh-p-20 nh-mb-20">
    <div class="nh-d-flex nh-gap-20 nh-ta-center nh-flex-wrap">
        <div class="nh-flex-min-120"><div id="pvTotalCount" style="font-size:28px;font-weight:800;color:var(--primary)"><?= (int)$totalViews ?></div><div class="nh-fs-12 nh-c-muted">Total Views</div></div>
        <div class="nh-flex-min-120"><div id="pvWeekCount" style="font-size:28px;font-weight:800;color:var(--accent)"><?= (int)$thisWeek ?></div><div class="nh-fs-12 nh-c-muted">This Week</div></div>
        <div class="nh-flex-min-120"><div id="pvUniqueCount" style="font-size:28px;font-weight:800;color:var(--warning)"><?= (int)$uniqueViewers ?></div><div class="nh-fs-12 nh-c-muted">Unique Viewers</div></div>
    </div>
</div>
<?php endif; ?>

<div id="profileViewsList">
<?php if (!empty($views)): foreach ($views as $v): ?>
<div class="glass-card nh-p-16 nh-mb-10 nh-d-flex nh-ai-center nh-gap-16">
    <div style="width:48px;height:48px;border-radius:50%;background:linear-gradient(135deg,var(--primary),var(--accent));display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:18px;flex-shrink:0"><?= e(strtoupper(substr($v['viewer_name'],0,1))) ?></div>
    <div class="nh-flex-1">
        <div class="nh-fw-700 nh-fs-15 nh-c-text"><?= e($v['viewer_name']) ?></div>
        <div class="nh-fs-12 nh-c-muted">
            <?php if ($v['company_name']): ?><span class="nh-c-primary"><i class="fas fa-building"></i> <?= e($v['company_name']) ?></span> · <?php endif; ?>
            <span><?= e(ucfirst($v['viewer_type'])) ?></span>
        </div>
    </div>
    <div class="nh-fs-12 nh-c-muted nh-ta-right"><?= timeAgo($v['viewed_at']) ?></div>
</div>
<?php endforeach; endif; ?>
</div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    const list = document.getElementById('profileViewsList');
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[m]));
    const onViewed = (e) => {
        const pv = e.detail;
        if (!pv || !list) return;
        const empty = document.getElementById('profileViewsEmpty');
        if (empty) empty.remove();
        ['pvTotalCount', 'pvWeekCount'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.textContent = String((parseInt(el.textContent || '0', 10) || 0) + 1);
        });
        const card = document.createElement('div');
        card.className = 'glass-card live-card-highlight';
        card.style.cssText = 'padding:16px;margin-bottom:10px;display:flex;align-items:center;gap:16px';
        card.innerHTML = `
            <div style="width:48px;height:48px;border-radius:50%;background:linear-gradient(135deg,var(--primary),var(--accent));display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:18px;flex-shrink:0">${esc((pv.viewer_name || 'R').charAt(0).toUpperCase())}</div>
            <div style="flex:1">
                <div style="font-weight:700;font-size:15px;color:var(--text-primary)">${esc(pv.viewer_name || 'Recruiter')}</div>
                <div style="font-size:12px;color:var(--text-muted)">
                    ${pv.company_name ? `<span style="color:var(--primary)"><i class="fas fa-building"></i> ${esc(pv.company_name)}</span> · ` : ''}<span>Recruiter</span>
                </div>
            </div>
            <div style="font-size:12px;color:var(--text-muted);text-align:right">${esc(pv.time_ago || 'just now')}</div>
        `;
        list.insertBefore(card, list.firstChild);
    };
    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener(window, 'nexhire:profile_viewed', onViewed);
    } else {
        window.addEventListener('nexhire:profile_viewed', onViewed);
    }
})();
</script>
