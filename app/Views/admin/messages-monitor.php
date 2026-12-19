<div class="dashboard-header" style="margin-bottom:30px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">💬 Messages Monitor</h1>
        <p class="nh-c-sec">Overview of all in-app conversations between users.</p>
    </div>
    <span id="msgMonitorLivePill" style="display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:rgba(16,185,129,0.12);color:#047857;font-size:12px;font-weight:700">
        <span style="width:7px;height:7px;border-radius:50%;background:#10b981;display:inline-block"></span>
        Live Monitor
    </span>
</div>

<div class="glass-card nh-p-24" id="messagesMonitorCard">
    <div class="table-responsive">
        <table class="table nh-w-100 nh-b-collapse nh-fs-13">
            <thead>
                <tr style="border-bottom:2px solid var(--border-color);text-align:left">
                    <th scope="col" class="nh-p-10-8">User 1</th>
                    <th scope="col" class="nh-p-10-8">User 2</th>
                    <th scope="col" class="nh-p-10-8">Messages</th>
                    <th scope="col" class="nh-p-10-8">Last Message</th>
                    <th scope="col" class="nh-p-10-8">Last Activity</th>
                </tr>
            </thead>
            <tbody id="messagesMonitorBody">
                <?php foreach ($conversations as $c): ?>
                <tr class="nh-bb-border">
                    <td class="nh-p-10-8"><strong><?= e($c['user1_name']) ?></strong><br><span class="nh-fs-11 nh-c-muted"><?= e($c['user1_email']) ?></span></td>
                    <td class="nh-p-10-8"><strong><?= e($c['user2_name']) ?></strong><br><span class="nh-fs-11 nh-c-muted"><?= e($c['user2_email']) ?></span></td>
                    <td class="nh-p-10-8"><span style="background:var(--primary);color:#fff;padding:2px 10px;border-radius:12px;font-size:12px;font-weight:700"><?= (int)$c['message_count'] ?></span></td>
                    <td class="nh-maxw-250" style="padding:10px 8px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--text-secondary)"><?= e(substr($c['last_message'] ?? '', 0, 80)) ?></td>
                    <td class="nh-p-10-8 nh-fs-12 nh-c-muted"><?= timeAgo($c['updated_at']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($conversations)): ?>
                <tr><td colspan="5" style="text-align:center;padding:40px;color:var(--text-muted)">No conversations yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<script nonce="<?= cspNonce() ?>">
(function() {
    var refreshTimer = null;
    function refreshMonitorTable() {
        var tbody = document.getElementById('messagesMonitorBody');
        if (!tbody) return;
        fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' })
            .then(function(r) { return r.ok ? r.text() : ''; })
            .then(function(html) {
                if (!html) return;
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextBody = doc.getElementById('messagesMonitorBody');
                if (nextBody && document.getElementById('messagesMonitorBody')) {
                    document.getElementById('messagesMonitorBody').innerHTML = nextBody.innerHTML;
                }
            })
            .catch(function() {});
    }
    function scheduleRefresh() {
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(refreshMonitorTable, 350);
    }
    var bind = typeof window.registerTabListener === 'function' ? window.registerTabListener : function(t, e, f) { t.addEventListener(e, f); };
    bind(window, 'nexhire:new_message', scheduleRefresh);
    bind(window, 'nexhire:new_activity_log', scheduleRefresh);
    bind(document, 'tab:unload', function() { clearTimeout(refreshTimer); });
})();
</script>
