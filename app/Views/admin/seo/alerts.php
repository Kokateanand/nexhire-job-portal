<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Alerts &amp; Automation</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-bell nh-c-primary"></i> SEO Alerts, Anomaly Notifications &amp; Automation
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Automated background workflows, 404 spike detectors, indexation failure warnings, performance anomaly tracking, and scheduled maintenance jobs.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <form action="<?= url('/admin/seo/automation/run') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary" style="border-radius:10px; font-weight:700; padding:10px 18px;">
                <i class="fas fa-play"></i> Run Automation Workflows Now
            </button>
        </form>
    </div>
</div>

<!-- AUTOMATION JOBS STATUS -->
<div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; margin-bottom:24px;">
    <h3 style="margin:0 0 14px 0; font-size:16px; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
        <i class="fas fa-cogs nh-c-primary"></i> Scheduled Background Workflows (Hostinger Cron Safe)
    </h3>

    <div class="table-responsive">
        <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
            <thead>
                <tr class="nh-bb-border nh-ta-left nh-c-sec nh-fs-12 nh-tt-upper">
                    <th scope="col" class="nh-p-10-14">Automation Task</th>
                    <th scope="col" class="nh-p-10-14">Frequency</th>
                    <th scope="col" class="nh-p-10-14">Last Run Time</th>
                    <th scope="col" class="nh-p-10-14">Status</th>
                    <th scope="col" class="nh-p-10-14">Latest Output Summary</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($jobs as $job): ?>
                    <tr class="nh-bb-border">
                        <td class="nh-p-12-14 nh-fw-700 nh-c-text">
                            <?= e($job['job_name']) ?>
                        </td>
                        <td class="nh-p-12-14">
                            <span class="badge badge-info nh-fs-11"><?= e(ucfirst(e($job['frequency']))) ?></span>
                        </td>
                        <td class="nh-p-12-14 nh-c-muted nh-fs-12">
                            <?= !empty($job['last_run_at']) ? e(formatDateTime((string)$job['last_run_at'])) : 'Pending Initial Trigger' ?>
                        </td>
                        <td class="nh-p-12-14">
                            <?php
                            $statusBadge = match($job['status']) {
                                'success' => 'badge-success',
                                'running' => 'badge-primary',
                                'failed' => 'badge-danger',
                                default => 'badge-warning'
                            };
                            ?>
                            <span class="badge <?= e($statusBadge) ?> nh-fs-11"><?= e(ucfirst(e($job['status']))) ?></span>
                        </td>
                        <td class="nh-maxw-320" style="padding:12px 14px; color:var(--text-secondary); font-size:12px">
                            <?= e($job['result_summary'] ?? 'Ready') ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ALERTS LIST CARD -->
<div class="dashboard-card nh-p-0 nh-br-14 nh-ov-hidden">
    <div style="padding:18px 22px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div class="nh-d-flex nh-ai-center nh-gap-10">
            <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">
                Alert Notifications (<?= count($alerts) ?>)
            </h3>
            <?php if ($unreadCount > 0): ?>
                <span class="badge badge-danger nh-fs-11"><?= (int)$unreadCount ?> Unread</span>
            <?php endif; ?>
        </div>

        <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
            <a href="<?= url('/admin/seo/alerts') ?>" class="btn btn-sm btn-outline <?= empty($currentSeverity) && !$unreadOnly ? 'active' : '' ?>">All</a>
            <a href="<?= url('/admin/seo/alerts?unread=1') ?>" class="btn btn-sm btn-outline <?= $unreadOnly ? 'active' : '' ?>">Unread Only</a>
            <a href="<?= url('/admin/seo/alerts?severity=critical') ?>" class="btn btn-sm btn-outline <?= $currentSeverity === 'critical' ? 'active' : '' ?>" style="color:#b91c1c;">Critical</a>
            <a href="<?= url('/admin/seo/alerts?severity=warning') ?>" class="btn btn-sm btn-outline <?= $currentSeverity === 'warning' ? 'active' : '' ?> nh-c-amber-d">Warning</a>

            <?php if ($unreadCount > 0): ?>
                <form action="<?= url('/admin/seo/alerts/read-all') ?>" method="POST" class="nh-m-0 nh-d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-outline nh-fs-115 nh-br-6">
                        <i class="fas fa-check-double"></i> Mark All Read
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div style="padding:12px 20px;">
        <?php if (empty($alerts)): ?>
            <div style="text-align:center; padding:40px; color:var(--text-muted);">
                <i class="fas fa-check-circle" style="font-size:32px; color:#10b981; display:block; margin-bottom:8px;"></i>
                No SEO anomaly alerts reported for this filter!
            </div>
        <?php else: ?>
            <?php foreach ($alerts as $alt): ?>
                <div id="alert-item-<?= (int)$alt['id'] ?>" style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:flex-start; padding:16px; border-bottom:1px solid var(--border-color); gap:16px; <?= empty($alt['is_read']) ? 'background:rgba(var(--primary-rgb, 108, 99, 255), 0.04);' : '' ?>">
                    <div class="nh-d-flex nh-gap-14 nh-ai-start nh-flex-min-240">
                        <div style="font-size:20px; margin-top:2px; color:<?= $alt['severity'] === 'critical' ? '#b91c1c' : ($alt['severity'] === 'warning' ? '#b45309' : '#1d4ed8') ?>;">
                            <i class="<?= $alt['severity'] === 'critical' ? 'fas fa-exclamation-triangle' : ($alt['severity'] === 'warning' ? 'fas fa-exclamation-circle' : 'fas fa-info-circle') ?>"></i>
                        </div>
                        <div>
                            <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-4">
                                <strong class="nh-fs-14 nh-c-text"><?= e($alt['title']) ?></strong>
                                <span class="badge <?= $alt['severity'] === 'critical' ? 'badge-danger' : ($alt['severity'] === 'warning' ? 'badge-warning' : 'badge-info') ?> nh-fs-10">
                                    <?= e(strtoupper(e($alt['severity']))) ?>
                                </span>
                            </div>
                            <p style="margin:0 0 6px 0; font-size:13px; color:var(--text-secondary); line-height:1.5;">
                                <?= e($alt['message']) ?>
                            </p>
                            <span class="nh-fs-115 nh-c-muted">
                                <?= e(formatDateTime((string)$alt['created_at'])) ?>
                            </span>
                        </div>
                    </div>

                    <div class="nh-shrink-0">
                        <?php if (empty($alt['is_read'])): ?>
                            <button type="button" class="btn btn-sm btn-outline nh-fs-115 nh-p-4-10 nh-br-6 nh-ws-nowrap" data-csp-click="markAlertReadAjax" data-csp-arg0="<?= (int)$alt['id'] ?>" data-csp-arg0-type="number">
                                <i class="fas fa-check"></i> Mark Read
                            </button>
                        <?php else: ?>
                            <span class="nh-fs-11 nh-c-muted"><i class="fas fa-check"></i> Read</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    function getLiveCsrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
        return '<?= csrf_token() ?>';
    }

    function markAlertReadAjax(id) {
        var token = getLiveCsrf();
        fetch('<?= url('/admin/seo/alerts/read') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token
            },
            body: '<?= CSRF_TOKEN_NAME ?>=' + encodeURIComponent(token) + '&id=' + encodeURIComponent(id)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                var item = document.getElementById('alert-item-' + id);
                if (item) {
                    item.style.background = 'transparent';
                    var btn = item.querySelector('button');
                    if (btn) btn.outerHTML = '<span style="font-size:11px; color:var(--text-muted);"><i class="fas fa-check"></i> Read</span>';
                }
            }
        })
        .catch(function() {
            if (typeof window.showToast === 'function') {
                window.showToast('Network error updating alert.', 'error');
            }
        });
    }

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({ markAlertReadAjax: markAlertReadAjax });
    }
})();
</script>
