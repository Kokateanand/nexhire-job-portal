<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <h1 class="dashboard-title">Platform Activity & Security Audit Log</h1>
        <p class="dashboard-subtitle">Monitor all system actions, authentication events, and 403 Access Denied occurrences.</p>
    </div>
    <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
        <a href="<?= url('/admin/activity-log') ?>" class="btn btn-secondary btn-sm"><i class="fas fa-sync-alt"></i> Refresh Logs</a>
        <div class="report-export-btn-group nh-d-iflex nh-gap-6 nh-ai-center nh-flex-wrap">
            <a href="<?= e(url('/admin/activity-log/export?type=activity&format=csv' . (!empty($filter) ? '&filter=' . urlencode($filter) : '') . (!empty($search) ? '&q=' . urlencode($search) : ''))) ?>" class="btn btn-outline btn-sm"><i class="fas fa-file-csv"></i> CSV</a>
            <a href="<?= e(url('/admin/activity-log/export?type=activity&format=xlsx' . (!empty($filter) ? '&filter=' . urlencode($filter) : '') . (!empty($search) ? '&q=' . urlencode($search) : ''))) ?>" class="btn btn-outline btn-sm" style="border-color:#047857; color:#047857;"><i class="fas fa-file-excel"></i> Excel</a>
            <a href="<?= e(url('/admin/activity-log/export?type=activity&format=pdf' . (!empty($filter) ? '&filter=' . urlencode($filter) : '') . (!empty($search) ? '&q=' . urlencode($search) : ''))) ?>" class="btn btn-outline btn-sm" style="border-color:#b91c1c; color:#b91c1c;"><i class="fas fa-file-pdf"></i> PDF</a>
            <a href="<?= e(url('/admin/activity-log/export?type=activity&format=print' . (!empty($filter) ? '&filter=' . urlencode($filter) : '') . (!empty($search) ? '&q=' . urlencode($search) : ''))) ?>" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Print</a>
        </div>
    </div>
</div>

<!-- Filter Tabs and Search Bar -->
<div class="dashboard-card nh-mb-20 nh-p-16-20">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16">
        <!-- Filter Tabs -->
        <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
            <a href="<?= e(url('/admin/activity-log?filter=all' . (!empty($search) ? '&q=' . urlencode($search) : ''))) ?>" 
               class="btn <?= ($filter === 'all' || empty($filter)) ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                <i class="fas fa-list"></i> All Activities
            </a>
            <a href="<?= e(url('/admin/activity-log?filter=admin' . (!empty($search) ? '&q=' . urlencode($search) : ''))) ?>" 
               class="btn <?= ($filter === 'admin') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                <i class="fas fa-user-shield"></i> Admin Actions
                <?php if (!empty($adminCount)): ?>
                    <span style="background:rgba(0,0,0,0.2); padding:2px 7px; border-radius:10px; font-size:11px; margin-left:4px; font-weight:700;">
                        <?= (int)$adminCount ?>
                    </span>
                <?php endif; ?>
            </a>
            <a href="<?= e(url('/admin/activity-log?filter=billing' . (!empty($search) ? '&q=' . urlencode($search) : ''))) ?>" 
               class="btn <?= ($filter === 'billing') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                <i class="fas fa-file-invoice-dollar"></i> Billing Actions
                <?php if (!empty($billingCount)): ?>
                    <span style="background:rgba(0,0,0,0.2); padding:2px 7px; border-radius:10px; font-size:11px; margin-left:4px; font-weight:700;">
                        <?= (int)$billingCount ?>
                    </span>
                <?php endif; ?>
            </a>
            <a href="<?= e(url('/admin/activity-log?filter=security' . (!empty($search) ? '&q=' . urlencode($search) : ''))) ?>" 
               class="btn <?= ($filter === 'security' || $filter === '403') ? 'btn-danger' : 'btn-secondary' ?> btn-sm"
               style="<?= ($filter === 'security' || $filter === '403') ? 'background:#ef4444; border-color:#ef4444; color:#fff;' : '' ?>">
                <i class="fas fa-shield-alt"></i> ⚠️ Security & 403 Denials 
                <?php if (!empty($secCount)): ?>
                    <span style="background:rgba(0,0,0,0.2); padding:2px 7px; border-radius:10px; font-size:11px; margin-left:4px; font-weight:700;">
                        <?= (int)$secCount ?>
                    </span>
                <?php endif; ?>
            </a>
            <a href="<?= e(url('/admin/activity-log?filter=auth' . (!empty($search) ? '&q=' . urlencode($search) : ''))) ?>" 
               class="btn <?= ($filter === 'auth') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                <i class="fas fa-key"></i> Authentication
            </a>
        </div>

        <!-- Search Input Form -->
        <form action="<?= url('/admin/activity-log') ?>" method="GET" class="nh-d-flex nh-gap-8 nh-flex-wrap nh-m-0">
            <?php if (!empty($filter) && $filter !== 'all'): ?>
                <input type="hidden" name="filter" value="<?= e($filter) ?>">
            <?php endif; ?>
            <label for="activityLogSearch" class="sr-only">Search activity logs</label>
            <input id="activityLogSearch" type="text" name="q" value="<?= e($search) ?>" placeholder="Search user, action, URL, IP..." 
                   class="nh-flex-min-220" style="padding:7px 14px; border:1px solid var(--border-color); border-radius:8px; font-size:13px; background:var(--bg-primary); color:var(--text-primary);">
            <button type="submit" class="btn btn-secondary btn-sm" aria-label="Search"><i class="fas fa-search"></i></button>
            <?php if (!empty($search)): ?>
                <a href="<?= e(url('/admin/activity-log?filter=' . urlencode($filter))) ?>" class="btn btn-secondary btn-sm" title="Clear Search"><i class="fas fa-times"></i></a>
            <?php endif; ?>
        </form>
    </div>
</div>

<div class="dashboard-card">
    <?php if (empty($logs)): ?>
        <div class="empty-state" style="padding:60px 20px; text-align:center;">
            <div class="empty-state-icon" style="font-size:3rem; margin-bottom:12px; color:var(--text-muted);"><i class="fas fa-history"></i></div>
            <div class="empty-state-title nh-fs-18 nh-fw-700 nh-mb-6">No activity logs recorded</div>
            <p class="nh-maxw-400" style="color:var(--text-muted); font-size:14px; margin:0 auto 16px">
                <?= !empty($search) ? 'No log records matched your search query.' : 'There are currently no audited events for this view.' ?>
            </p>
            <?php if (!empty($search) || ($filter !== 'all' && !empty($filter))): ?>
                <a href="<?= url('/admin/activity-log') ?>" class="btn btn-primary btn-sm">Reset Filters</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="nh-ovx-auto">
            <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr class="nh-bb-border nh-c-muted nh-fs-13">
                        <th scope="col" class="nh-p-14-16">Timestamp</th>
                        <th scope="col" class="nh-p-14-16">User / Actor</th>
                        <th scope="col" class="nh-p-14-16">Action</th>
                        <th scope="col" class="nh-p-14-16">Details & Requested URL</th>
                        <th scope="col" class="nh-p-14-16">IP Address</th>
                        <th scope="col" class="nh-p-14-16 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="admin-activity-logs-tbody">
                    <?php foreach ($logs as $log): 
                        $is403 = str_starts_with($log['action'], 'access_denied');
                        $isFail = str_contains($log['action'], 'failed') || str_contains($log['action'], 'blocked');
                        $isSuccess = str_contains($log['action'], 'success') || in_array($log['action'], ['login', 'account_activated']);
                    ?>
                        <tr style="border-bottom:1px solid var(--border-color); <?= $is403 ? 'background:rgba(239, 68, 68, 0.04);' : '' ?>">
                            <!-- Timestamp -->
                            <td class="nh-p-14-16 nh-fs-13 nh-ws-nowrap">
                                <div class="nh-fw-600"><?= e(function_exists('formatDate') ? formatDate((string)$log['created_at']) : date('d M Y', strtotime($log['created_at']))) ?></div>
                                <div class="nh-c-muted nh-fs-12 nh-ff-mono"><?= e(function_exists('formatTime') ? formatTime((string)$log['created_at']) : date('H:i:s', strtotime($log['created_at']))) ?></div>
                            </td>

                            <!-- User / Actor -->
                            <td class="nh-p-14-16">
                                <?php if (!empty($log['user_id'])): ?>
                                    <div class="nh-d-flex nh-ai-center nh-gap-8">
                                        <a href="<?= e(url('/admin/users/' . $log['user_id'])) ?>" class="nh-fw-700 nh-c-primary-l nh-td-none">
                                            <?= e($log['display_actor_name'] ?? $log['full_name'] ?? 'User #' . $log['user_id']) ?>
                                        </a>
                                        <?php if (!empty($log['user_role'])): ?>
                                            <span class="badge nh-fs-10 nh-tt-upper nh-bg-sec nh-b-border">
                                                <?= e($log['user_role']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($log['user_email'])): ?>
                                        <div class="nh-fs-11 nh-c-muted"><a href="mailto:<?= e($log['user_email']) ?>" class="nh-c-inherit nh-td-none"><?= e($log['user_email']) ?></a></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="nh-fw-600 nh-c-text nh-fs-13">
                                        <i class="fas fa-user-secret"></i> <?= e($log['display_actor_name'] ?? 'System / Guest') ?>
                                    </div>
                                    <?php if (!empty($log['user_email'])): ?>
                                        <div class="nh-fs-11 nh-c-muted"><?= e($log['user_email']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($log['user_role'])): ?>
                                        <span class="badge nh-fs-10 nh-tt-upper nh-bg-sec nh-b-border">
                                            <?= e($log['user_role']) ?>
                                        </span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>

                            <!-- Action Badge -->
                            <td class="nh-p-14-16">
                                <?php if ($is403): ?>
                                    <span class="badge" style="background:#b91c1c; color:#fff; font-weight:800; font-size:11px; padding:4px 9px; letter-spacing:0.5px;">
                                        <i class="fas fa-ban"></i> 403 DENIED
                                    </span>
                                <?php elseif ($isFail): ?>
                                    <span class="badge" style="background:#b45309; color:#fff; font-weight:700; font-size:11px; padding:4px 8px;">
                                        <i class="fas fa-exclamation-triangle"></i> <?= e($log['action']) ?>
                                    </span>
                                <?php elseif ($isSuccess): ?>
                                    <span class="badge" style="background:#047857; color:#fff; font-weight:700; font-size:11px; padding:4px 8px;">
                                        <i class="fas fa-check"></i> <?= e($log['action']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge nh-bg-sec nh-b-border nh-ff-mono nh-fs-11">
                                        <?= e($log['action']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Description / Details -->
                            <td class="nh-maxw-420" style="padding:14px 16px; font-size:13px">
                                <div style="<?= $is403 ? 'color:#b91c1c; font-weight:500;' : '' ?>">
                                    <?= e($log['description']) ?>
                                </div>
                                <?php if (!empty($log['entity_type'])): ?>
                                    <div class="nh-mt-4 nh-d-flex nh-gap-6 nh-ai-center nh-flex-wrap">
                                        <span class="badge nh-fs-10 nh-bg-sec nh-b-border nh-c-muted">
                                            <?= e($log['entity_type']) ?><?= !empty($log['entity_id']) ? ' #' . e($log['entity_id']) : '' ?>
                                        </span>
                                        <?php if (!empty($log['category'])): ?>
                                            <span class="badge" style="font-size:10px; background:rgba(59, 130, 246, 0.1); color:#1d4ed8; border:1px solid rgba(59, 130, 246, 0.2); text-transform:uppercase;">
                                                <?= e($log['category']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php
                                $oldVals = !empty($log['old_values']) ? json_decode($log['old_values'], true) : null;
                                $newVals = !empty($log['new_values']) ? json_decode($log['new_values'], true) : null;
                                if ($oldVals || $newVals):
                                ?>
                                    <details style="margin-top:6px; font-size:11px; background:var(--bg-secondary); border:1px solid var(--border-color); border-radius:6px; padding:6px 10px;">
                                        <summary class="nh-cur-pointer nh-fw-600 nh-c-primary-l">
                                            <i class="fas fa-exchange-alt"></i> View Change Diff (Old vs New)
                                        </summary>
                                        <div class="nh-mt-6 nh-ovx-auto nh-maxw-420">
                                            <table class="nh-w-100 nh-fs-11 nh-b-collapse">
                                                <thead>
                                                    <tr class="nh-bb-border nh-ta-left nh-c-muted">
                                                        <th scope="col" style="padding:4px 6px;">Field</th>
                                                        <th scope="col" style="padding:4px 6px; color:#b91c1c;">Previous Value</th>
                                                        <th scope="col" style="padding:4px 6px; color:#047857;">New Value</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php
                                                    $allKeys = array_unique(array_merge(
                                                        is_array($oldVals) ? array_keys($oldVals) : [],
                                                        is_array($newVals) ? array_keys($newVals) : []
                                                    ));
                                                    foreach ($allKeys as $k):
                                                        $ov = is_array($oldVals) && array_key_exists($k, $oldVals) ? (is_array($oldVals[$k]) ? json_encode($oldVals[$k]) : (string)$oldVals[$k]) : '—';
                                                        $nv = is_array($newVals) && array_key_exists($k, $newVals) ? (is_array($newVals[$k]) ? json_encode($newVals[$k]) : (string)$newVals[$k]) : '—';
                                                    ?>
                                                        <tr style="border-bottom:1px dashed var(--border-color);">
                                                            <td style="padding:4px 6px; font-family:monospace; font-weight:600;"><?= e($k) ?></td>
                                                            <td style="padding:4px 6px; color:#b91c1c; font-family:monospace;"><?= e($ov) ?></td>
                                                            <td style="padding:4px 6px; color:#047857; font-family:monospace;"><?= e($nv) ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </td>

                            <!-- IP Address -->
                            <td class="nh-p-14-16 nh-fs-12 nh-c-muted nh-ff-mono nh-ws-nowrap">
                                <?= e($log['ip_address'] ?: '—') ?>
                            </td>

                            <!-- Actions -->
                            <td class="nh-p-14-16 nh-ta-right nh-ws-nowrap">
                                <?php if (!empty($log['user_id'])): ?>
                                    <a href="<?= e(url('/admin/users/' . $log['user_id'])) ?>" class="btn btn-secondary btn-sm nh-fs-12 nh-p-4-10" title="Inspect User Profile & Manage Role">
                                        <i class="fas fa-user-cog"></i> Inspect User
                                    </a>
                                <?php else: ?>
                                    <span class="nh-c-muted nh-fs-12">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): 
            $paginationUrl = url('/admin/activity-log?filter=' . urlencode($filter) . (!empty($search) ? '&q=' . urlencode($search) : '') . '&page=');
        ?>
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mt-20 nh-p-16 nh-bt-border nh-flex-wrap nh-gap-12">
                <span class="nh-c-muted nh-fs-14">
                    Showing page <strong><?= (int)$page ?></strong> of <strong><?= (int)$totalPages ?></strong> (<?= number_format($total) ?> total logs)
                </span>
                <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
                    <?php if ($page > 1): ?>
                        <a href="<?= e($paginationUrl) . ((int)$page - 1) ?>" class="btn btn-secondary btn-sm"><i class="fas fa-chevron-left"></i> Previous</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled><i class="fas fa-chevron-left"></i> Previous</button>
                    <?php endif; ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <a href="<?= e($paginationUrl) . ((int)$page + 1) ?>" class="btn btn-secondary btn-sm">Next <i class="fas fa-chevron-right"></i></a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Next <i class="fas fa-chevron-right"></i></button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    var bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Listen for new activity log in real time (with duplicate guard & PJAX teardown)
    bindTab(window, 'nexhire:new_activity_log', function(e) {
        const log = e.detail;
        if (!log) return;
        const logDomId = log.log_id ? ('activity-log-row-' + log.log_id) : '';
        if (logDomId && document.getElementById(logDomId)) return;

        const tbody = document.getElementById('admin-activity-logs-tbody');
        if (!tbody) return;

        const is403 = (log.action || '').startsWith('access_denied');
        const isFail = (log.action || '').includes('failed') || (log.action || '').includes('blocked');
        const isSuccess = (log.action || '').includes('success') || ['login', 'account_activated'].includes(log.action);

        let badgeHtml = '';
        if (is403) {
            badgeHtml = `<span class="badge" style="background:#b91c1c; color:#fff; font-weight:800; font-size:11px; padding:4px 9px; letter-spacing:0.5px;"><i class="fas fa-ban"></i> 403 DENIED</span>`;
        } else if (isFail) {
            badgeHtml = `<span class="badge" style="background:#b45309; color:#fff; font-weight:700; font-size:11px; padding:4px 8px;"><i class="fas fa-exclamation-triangle"></i> ${escapeHtml(log.action)}</span>`;
        } else if (isSuccess) {
            badgeHtml = `<span class="badge" style="background:#047857; color:#fff; font-weight:700; font-size:11px; padding:4px 8px;"><i class="fas fa-check"></i> ${escapeHtml(log.action)}</span>`;
        } else {
            badgeHtml = `<span class="badge" style="background:var(--bg-secondary); border:1px solid var(--border-color); font-family:monospace; font-size:11px;">${escapeHtml(log.action)}</span>`;
        }

        const userHtml = log.user_id ? `
            <div style="display:flex; align-items:center; gap:8px;">
                <a href="<?= url('/admin/users/') ?>/${log.user_id}" style="font-weight:700; color:var(--primary-light); text-decoration:none;">
                    ${escapeHtml(log.user_name || 'User #' + log.user_id)}
                </a>
                ${log.user_role ? `<span class="badge" style="font-size:10px; text-transform:uppercase; background:var(--bg-secondary); border:1px solid var(--border-color);">${escapeHtml(log.user_role)}</span>` : ''}
            </div>
            ${log.user_email ? `<div style="font-size:11px; color:var(--text-muted);"><a href="mailto:${escapeHtml(log.user_email)}" style="color:inherit; text-decoration:none;">${escapeHtml(log.user_email)}</a></div>` : ''}
        ` : `<span style="color:var(--text-muted); font-size:13px;"><i class="fas fa-user-secret"></i> System / Guest</span>`;

        const actionBtnHtml = log.user_id ? `
            <a href="<?= url('/admin/users/') ?>/${log.user_id}" class="btn btn-secondary btn-sm" style="font-size:12px; padding:4px 10px;" title="Inspect User Profile">
                <i class="fas fa-user-cog"></i> Inspect User
            </a>
        ` : `<span style="color:var(--text-muted); font-size:12px;">—</span>`;

        const tr = document.createElement('tr');
        if (logDomId) tr.id = logDomId;
        tr.className = 'live-card-highlight';
        tr.style.borderBottom = '1px solid var(--border-color)';
        if (is403) tr.style.background = 'rgba(239, 68, 68, 0.04)';

        tr.innerHTML = `
            <td style="padding:14px 16px; font-size:13px; white-space:nowrap;">
                <div style="font-weight:600;">Today</div>
                <div style="color:var(--text-muted); font-size:12px; font-family:monospace;">just now</div>
            </td>
            <td style="padding:14px 16px;">${userHtml}</td>
            <td style="padding:14px 16px;">${badgeHtml}</td>
            <td class="nh-maxw-380" style="padding:14px 16px; font-size:13px">
                <div style="${is403 ? 'color:#b91c1c; font-weight:500;' : ''}">${escapeHtml(log.description || '')}</div>
            </td>
            <td style="padding:14px 16px; font-size:12px; color:var(--text-muted); font-family:monospace; white-space:nowrap;">
                ${escapeHtml(log.ip_address || '—')}
            </td>
            <td style="padding:14px 16px; text-align:right; white-space:nowrap;">${actionBtnHtml}</td>
        `;

        tbody.insertBefore(tr, tbody.firstChild);
    });
})();
</script>

